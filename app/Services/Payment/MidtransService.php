<?php

namespace App\Services\Payment;

use App\Models\Subscription;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Midtrans Snap (Fase 3C): buat transaksi -> redirect_url pembayaran.
 * Kebenaran pembayaran HANYA dari webhook notification bertanda tangan
 * (MidtransWebhookController), tidak pernah dari redirect browser.
 */
class MidtransService
{
    public function configured(): bool
    {
        return filled(config('paas.midtrans.server_key'))
            && filled(config('paas.midtrans.client_key'));
    }

    public function baseUrl(): string
    {
        return config('paas.midtrans.is_production')
            ? 'https://app.midtrans.com'
            : 'https://app.sandbox.midtrans.com';
    }

    public function orderIdFor(Subscription $subscription): string
    {
        return 'GLSUB'.$subscription->id.'-'.now()->format('YmdHis');
    }

    /**
     * @return array{token:string, redirect_url:string, order_id:string}
     */
    public function createSnapTransaction(Subscription $subscription): array
    {
        $subscription->loadMissing(['plan', 'user']);
        $plan = $subscription->plan;
        $orderId = $this->orderIdFor($subscription);

        $subscription->update(['payment_ref' => $orderId]);

        $response = Http::timeout(30)
            ->withBasicAuth((string) config('paas.midtrans.server_key'), '')
            ->acceptJson()
            ->post($this->baseUrl().'/snap/v1/transactions', [
                'transaction_details' => [
                    'order_id' => $orderId,
                    'gross_amount' => (int) $plan->price_monthly_idr,
                ],
                'item_details' => [[
                    'id' => $plan->slug,
                    'price' => (int) $plan->price_monthly_idr,
                    'quantity' => 1,
                    'name' => 'GilangLab Hosting - Plan '.$plan->name.' (1 bulan)',
                ]],
                'customer_details' => [
                    'first_name' => $subscription->user->name,
                    'email' => $subscription->user->email,
                ],
            ]);

        if (! $response->successful() || empty($response->json('token')) || empty($response->json('redirect_url'))) {
            throw new RuntimeException(
                'Midtrans menolak transaksi (HTTP '.$response->status().'): '.substr($response->body(), 0, 300)
            );
        }

        return [
            'token' => (string) $response->json('token'),
            'redirect_url' => (string) $response->json('redirect_url'),
            'order_id' => $orderId,
        ];
    }

    /**
     * Verifikasi signature_key notifikasi: SHA512(order_id+status_code+gross_amount+server_key).
     */
    public function validNotificationSignature(array $payload): bool
    {
        $serverKey = (string) config('paas.midtrans.server_key');
        if ($serverKey === '') {
            return false;
        }

        $expected = hash('sha512',
            ($payload['order_id'] ?? '').($payload['status_code'] ?? '').($payload['gross_amount'] ?? '').$serverKey
        );

        return isset($payload['signature_key'])
            && hash_equals($expected, strtolower((string) $payload['signature_key']));
    }
}

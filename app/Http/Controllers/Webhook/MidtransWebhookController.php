<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Services\Payment\MidtransService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Notifikasi pembayaran Midtrans (Fase 3C).
 * Satu-satunya sumber kebenaran status bayar: signature_key diverifikasi
 * (SHA512) sebelum ada perubahan state. Selalu balas 200 untuk payload
 * valid agar Midtrans tidak retry tanpa akhir; signature salah -> 403.
 */
class MidtransWebhookController extends Controller
{
    public function __invoke(Request $request, MidtransService $midtrans): JsonResponse
    {
        $payload = $request->json()->all();

        if (! $midtrans->validNotificationSignature($payload)) {
            Log::warning('Webhook Midtrans: signature tidak valid', [
                'order_id' => $payload['order_id'] ?? null,
            ]);

            return response()->json(['error' => 'invalid signature'], 403);
        }

        $subscription = Subscription::where('payment_ref', $payload['order_id'] ?? '')->first();

        if ($subscription === null) {
            return response()->json(['error' => 'order tidak ditemukan'], 404);
        }

        $status = (string) ($payload['transaction_status'] ?? '');

        if ($status === 'settlement' || $status === 'capture') {
            $fraud = (string) ($payload['fraud_status'] ?? 'accept');
            if ($fraud === 'accept') {
                $this->activate($subscription);
            }
        } elseif (in_array($status, ['deny', 'cancel', 'expire'], true)) {
            if ($subscription->status !== 'active') {
                $subscription->update(['status' => 'cancelled']);
            }
        }
        // pending / lain-lain: tidak ada perubahan (tetap pending).

        return response()->json(['status' => 'ok', 'subscription_status' => $subscription->fresh()->status]);
    }

    private function activate(Subscription $subscription): void
    {
        // Idempotent: notifikasi yang sama diproses dua kali tidak
        // memperpanjang masa aktif dua kali.
        if ($subscription->status === 'active' && $subscription->expires_at !== null && $subscription->expires_at->isFuture()) {
            return;
        }

        $now = now();
        $base = $subscription->expires_at && $subscription->expires_at->isFuture()
            ? $subscription->expires_at
            : $now;

        $subscription->update([
            'status' => 'active',
            'started_at' => $subscription->started_at ?? $now,
            'expires_at' => $base->copy()->addMonth(),
        ]);
    }
}

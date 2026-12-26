<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Payment\MidtransService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function __construct(private readonly MidtransService $midtrans) {}

    public function index(Request $request): View
    {
        $subscriptions = $request->user()->subscriptions()
            ->with('plan')
            ->latest()
            ->get();

        return view('subscriptions.index', compact('subscriptions'));
    }

    /**
     * Client meminta langganan (status pending). Aktivasi manual oleh admin
     * (PRD bag. 4 catatan; payment gateway masuk Fase 3).
     * Keputusan: satu user hanya boleh punya satu subscription pending/aktif.
     */
    public function store(Request $request, Plan $plan): RedirectResponse
    {
        abort_unless($plan->is_active, 404);

        $hasOpen = $request->user()->subscriptions()
            ->whereIn('status', ['pending', 'active'])
            ->exists();

        if ($hasOpen) {
            return back()->with('error', 'Kamu masih punya langganan pending/aktif. Selesaikan atau tunggu berakhir dulu.');
        }

        $subscription = Subscription::create([
            'user_id' => $request->user()->id,
            'plan_id' => $plan->id,
            'status' => 'pending',
        ]);

        // Bila Midtrans terkonfigurasi: langsung ke halaman bayar Snap.
        // Aktivasi terjadi lewat webhook bertanda tangan, bukan redirect ini.
        // Tanpa konfigurasi: alur manual lama (admin approve) tetap berlaku.
        if ($this->midtrans->configured()) {
            try {
                $snap = $this->midtrans->createSnapTransaction($subscription);

                return redirect()->away($snap['redirect_url']);
            } catch (\Throwable $e) {
                return back()->with('error', 'Gagal membuat transaksi pembayaran: '.$e->getMessage());
            }
        }

        return redirect()->route('subscriptions.index')
            ->with('status', 'Permintaan langganan plan '.$plan->name.' dikirim. Menunggu aktivasi admin.');
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function index(): View
    {
        $subscriptions = Subscription::with(['user', 'plan'])
            ->latest()
            ->get();
        $allocatedRamMb = Subscription::allocatedRamMb();
        $ramBudgetMb = (int) config('paas.ram_budget_mb', 2200);

        return view('admin.subscriptions.index', compact('subscriptions', 'allocatedRamMb', 'ramBudgetMb'));
    }

    public function approve(Subscription $subscription): RedirectResponse
    {
        // Satu-satunya pagar slot RAM: aktivasi ditolak bila plan tidak muat budget.
        if (! Subscription::planFitsBudget($subscription->plan)) {
            return back()->with('error', 'Slot RAM server tidak mencukupi untuk plan '.$subscription->plan->name.'.');
        }

        $subscription->update([
            'status' => 'active',
            'started_at' => now(),
            'expires_at' => now()->addMonth(),
        ]);

        return back()->with('status', 'Langganan '.$subscription->user->email.' diaktifkan.');
    }

    public function suspend(Subscription $subscription): RedirectResponse
    {
        $subscription->update(['status' => 'suspended']);

        return back()->with('status', 'Langganan disuspend.');
    }

    public function extend(Subscription $subscription): RedirectResponse
    {
        $base = $subscription->expires_at && $subscription->expires_at->isFuture()
            ? $subscription->expires_at
            : now();

        $subscription->update([
            'status' => 'active',
            'expires_at' => $base->copy()->addMonth(),
        ]);

        return back()->with('status', 'Masa aktif diperpanjang 1 bulan.');
    }
}

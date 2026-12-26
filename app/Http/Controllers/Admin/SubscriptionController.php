<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Services\Caddy\CaddyRouteManager;
use App\Services\Docker\DockerProxyClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function __construct(
        private readonly DockerProxyClient $docker,
        private readonly CaddyRouteManager $caddy,
    ) {}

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

        $this->restoreSuspendedProjects($subscription);

        return back()->with('status', 'Masa aktif diperpanjang 1 bulan.');
    }

    /**
     * Subscription yang diaktifkan kembali (extend/manual) menghidupkan
     * lagi project-nya: container start + route tenant & custom domain aktif.
     */
    private function restoreSuspendedProjects(Subscription $subscription): void
    {
        foreach ($subscription->projects()->where('status', 'suspended')->with('domains')->get() as $project) {
            try {
                $this->docker->startContainer($project->container_name);
            } catch (\Throwable $e) {
                Log::warning('Start container saat unsuspend gagal', ['project' => $project->slug, 'error' => $e->getMessage()]);
            }

            try {
                $this->caddy->registerTenantRoute($project);
                foreach ($project->domains->where('type', 'custom')->where('status', 'active') as $domain) {
                    $this->caddy->registerCustomDomainRoute($domain->domain, $project->container_name.':8080');
                }
            } catch (\Throwable $e) {
                Log::warning('Restore route saat unsuspend gagal', ['project' => $project->slug, 'error' => $e->getMessage()]);
            }

            $project->update(['status' => 'running']);
        }
    }
}

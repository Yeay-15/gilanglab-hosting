<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Services\Caddy\CaddyRouteManager;
use App\Services\Docker\DockerProxyClient;
use App\Services\Docker\Exceptions\DockerProxyException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Auto-suspend langganan kedaluwarsa (Fase 3C, PRD bag. 6.1):
 * container project di-stop dan route diganti halaman Suspended;
 * subscription + project berubah status suspended.
 */
class SuspendExpiredSubscriptions extends Command
{
    protected $signature = 'paas:suspend-expired-subscriptions';

    protected $description = 'Suspend subscription & project yang masa aktifnya habis';

    public function handle(DockerProxyClient $docker, CaddyRouteManager $caddy): int
    {
        $expired = Subscription::where('status', 'active')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->with('projects.domains')
            ->get();

        foreach ($expired as $subscription) {
            foreach ($subscription->projects as $project) {
                try {
                    $docker->stopContainer($project->container_name);
                } catch (DockerProxyException) {
                    // Container mungkin sudah mati/terhapus — suspend tetap lanjut.
                }

                foreach ($project->domains as $domain) {
                    if ($domain->status !== 'active') {
                        continue;
                    }
                    try {
                        $caddy->registerSuspendedHost($domain->domain);
                    } catch (Throwable $e) {
                        Log::warning('Gagal pasang route suspended', [
                            'host' => $domain->domain, 'error' => $e->getMessage(),
                        ]);
                    }
                }

                $project->update(['status' => 'suspended']);
            }

            $subscription->update(['status' => 'suspended']);
        }

        $this->info("Subscription kedaluwarsa disuspend: {$expired->count()}");

        return self::SUCCESS;
    }
}

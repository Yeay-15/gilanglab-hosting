<?php

namespace App\Services\FileManager;

use App\Models\Project;
use App\Services\Caddy\CaddyRouteManager;
use App\Services\Docker\DockerProxyClient;
use App\Services\Docker\Exceptions\DockerProxyException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * File manager on-demand per project (Fase 3B, PRD bag. 6.6):
 * container filebrowser ephemeral yang hanya memount
 * shared/storage/app tenant tsb, didaftarkan ke Caddy sebagai
 * fm-{slug}.gilanglab.web.id, dan DIMATIKAN setelah idle 15 menit
 * (dibersihkan command paas:cleanup-filemanagers via scheduler).
 * Aktivitas dicatat di cache setiap kali panel memintanya.
 */
class FileManagerService
{
    public const IDLE_MINUTES = 15;

    public function __construct(
        private readonly DockerProxyClient $docker,
        private readonly CaddyRouteManager $caddy,
    ) {}

    public function containerName(Project $project): string
    {
        return 'files_'.$project->id;
    }

    public function host(Project $project): string
    {
        return 'fm-'.$project->slug.'.gilanglab.web.id';
    }

    /**
     * Pastikan container filebrowser jalan; kembalikan host-nya.
     */
    public function ensureRunning(Project $project): string
    {
        if (! $this->isRunning($project)) {
            $this->start($project);
        }

        $this->touch($project);

        return $this->host($project);
    }

    public function stop(Project $project): void
    {
        try {
            $this->caddy->removeHostRoute($this->host($project));
        } catch (\Throwable) {
            // Route mungkin sudah tidak ada; tetap lanjut matikan container.
        }

        try {
            $this->docker->removeContainer($this->containerName($project), true);
        } catch (DockerProxyException) {
            // Container sudah tidak ada — tujuan akhir tetap tercapai.
        }

        Cache::forget($this->cacheKey($project));
    }

    /**
     * Matikan file manager yang idle melewati batas; dipanggil scheduler.
     * Mengembalikan jumlah yang dimatikan.
     */
    public function cleanupIdle(): int
    {
        $cleaned = 0;

        foreach (Project::all() as $project) {
            $last = Cache::get($this->cacheKey($project));
            if ($last === null) {
                continue;
            }

            $lastSeen = $last instanceof \DateTimeInterface
                ? Carbon::instance(\DateTime::createFromInterface($last))
                : Carbon::parse((string) $last);

            if ($lastSeen->lt(now()->subMinutes(self::IDLE_MINUTES))) {
                $this->stop($project);
                $cleaned++;
            }
        }

        return $cleaned;
    }

    private function isRunning(Project $project): bool
    {
        try {
            $inspect = $this->docker->inspectContainer($this->containerName($project));
        } catch (DockerProxyException) {
            return false;
        }

        return (bool) ($inspect['State']['Running'] ?? false);
    }

    private function start(Project $project): void
    {
        $root = $this->tenantRoot();
        $appDir = $root.'/tenants/'.$project->id.'/shared/storage/app';
        if (! is_dir($appDir)) {
            mkdir($appDir, 0755, true);
        }

        try {
            $this->docker->createNetwork($project->network_name, $project->networkSubnet());
        } catch (DockerProxyException $e) {
            if ($e->statusCode !== 409) {
                throw $e;
            }
        }

        $this->docker->startLongRunning(
            $this->containerName($project),
            [
                'Image' => 'filebrowser/filebrowser:latest',
                // Port 8080: user di dalam image filebrowser bukan root,
                // tidak bisa bind port 80 (terbukti di siklus manual sesi #45).
                'Cmd' => ['--root', '/srv', '--database', '/tmp/filebrowser.db', '--noauth', '--port', '8080'],
                'HostConfig' => [
                    'Memory' => 128 * 1024 * 1024,
                    'MemorySwap' => 128 * 1024 * 1024,
                    'NanoCpus' => 250_000_000,
                    'PidsLimit' => 100,
                    'SecurityOpt' => ['no-new-privileges:true'],
                    'Binds' => [$appDir.':/srv:rw'],
                    'RestartPolicy' => ['Name' => 'no'],
                ],
                'NetworkingConfig' => [
                    'EndpointsConfig' => [$project->network_name => new \stdClass],
                ],
            ],
            (int) $project->id,
        );

        $this->caddy->attachCaddyToTenantNetwork($project);
        $this->caddy->registerCustomDomainRoute($this->host($project), $this->containerName($project).':8080');
    }

    private function touch(Project $project): void
    {
        Cache::put($this->cacheKey($project), now()->toIso8601String(), now()->addHours(2));
    }

    private function cacheKey(Project $project): string
    {
        return 'filemanager:last:'.$project->id;
    }

    private function tenantRoot(): string
    {
        return rtrim((string) config('paas.tenant_root', '/srv/paas'), '/');
    }
}

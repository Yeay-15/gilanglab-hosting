<?php

namespace App\Services\Deploy;

use App\Models\Deployment;
use App\Models\Project;
use App\Services\Caddy\CaddyRouteManager;
use App\Services\Docker\DockerProxyClient;
use App\Services\Docker\Exceptions\DockerProxyException;
use App\Services\Environment\TenantEnvFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Pipeline deploy per PRD bag. 6.3 (Stage 1G):
 * clone (Process array args) -> shared symlink -> builder composer ->
 * artisan builder -> symlink current atomik -> recreate container ->
 * route Caddy -> health check LEWAT Caddy -> commit/rollback.
 * Fase 1: repo public https (deploy key SSH = Fase 2). Node fallback juga Fase 2.
 */
class GitDeployService
{
    public function __construct(
        private readonly DockerProxyClient $docker,
        private readonly CaddyRouteManager $caddy,
        private readonly TenantEnvFactory $envFactory,
    ) {}

    public function deploy(Project $project, string $triggeredBy = 'manual'): Deployment
    {
        $deployment = $project->deployments()->create([
            'triggered_by' => $triggeredBy,
            'status' => 'queued',
        ]);

        $logPath = $this->tenantRoot().'/logs/deploys/'.$deployment->id.'.log';
        $deployment->update([
            'status' => 'running',
            'started_at' => now(),
            'log_path' => $logPath,
        ]);

        $previousTarget = null;

        try {
            $this->ensureDirectories($logPath);
            $this->log($deployment, 'Deploy project '.$project->slug.' dimulai.');

            $previousTarget = $this->currentTarget($project);

            $timestamp = now()->format('YmdHis');
            $releaseName = $timestamp;
            $releasePath = $this->releasePath($project, $releaseName);
            $deployment->update(['release_path' => $releasePath]);

            $this->cloneRepository($project, $releasePath, $deployment);
            $this->assertValidLaravelApp($releasePath);

            $commitSha = $this->currentCommitSha($releasePath);
            if ($commitSha) {
                $deployment->update(['commit_sha' => $commitSha]);
            }

            $this->prepareSharedStorage($project, $releasePath);
            $this->runComposerInstall($project, $releasePath, $deployment);
            $this->runNodeBuildIfNeeded($project, $releasePath, $deployment);
            $this->runArtisanSteps($project, $releasePath, $deployment);

            $this->switchCurrentSymlink($project, $releasePath);
            $this->log($deployment, 'Symlink current -> '.$releasePath);

            $this->recreateTenantContainer($project);
            $this->log($deployment, 'Container tenant dibuat & distart.');

            $this->caddy->registerTenantRoute($project);
            $this->log($deployment, 'Route Caddy terdaftar.');

            $this->healthCheck($project, $deployment);

            $project->domains()->firstOrCreate(
                ['domain' => $project->slug.'.gilanglab.web.id'],
                ['type' => 'subdomain', 'is_primary' => true],
            );
            $project->domains()->where('type', 'subdomain')
                ->update(['status' => 'active']);

            $project->update([
                'status' => 'running',
                'active_release_id' => $deployment->id,
                'last_deployed_at' => now(),
            ]);
            $deployment->update([
                'status' => 'success',
                'exit_code' => 0,
                'finished_at' => now(),
            ]);
            $this->log($deployment, 'Deploy sukses.');

            $this->pruneOldReleases($project);

            return $deployment->fresh();
        } catch (Throwable $e) {
            $this->log($deployment, 'DEPLOY GAGAL: '.$e->getMessage());
            Log::error('Deploy gagal', ['project_id' => $project->id, 'deployment_id' => $deployment->id, 'error' => $e->getMessage()]);

            $deployment->update([
                'status' => 'failed',
                'exit_code' => 1,
                'finished_at' => now(),
            ]);

            if ($previousTarget !== null) {
                $this->rollback($project, $previousTarget, $deployment);
            } else {
                $project->update(['status' => 'failed']);
            }

            return $deployment->fresh();
        }
    }

    // ------------------------------------------------------------------
    // Steps
    // ------------------------------------------------------------------

    private function cloneRepository(Project $project, string $releasePath, Deployment $deployment): void
    {
        // Clone via Process array args (ADR-07); nice/ionice melindungi HDD.
        // Repo private/SSH: deploy key ditulis ke file sementara 0600 dan
        // DIHAPUS SEGERA setelah clone (Fase 2A, HANDOFF bag. 7).
        $this->log($deployment, 'git clone --depth 1 --branch '.$project->git_branch.' '.$project->git_repo_url);

        $needsSsh = $project->is_private_repo || str_starts_with($project->git_repo_url, 'git@');
        $tempDir = null;
        $env = ['GIT_TERMINAL_PROMPT' => '0'];

        try {
            if ($needsSsh) {
                $privateKey = $project->deploy_key_private_encrypted; // cast mengembalikan plaintext
                if (empty($privateKey)) {
                    throw new \RuntimeException('Deploy key SSH belum dibuat untuk project private ini.');
                }

                $tempDir = sys_get_temp_dir().'/gilanglab-deploy-'.bin2hex(random_bytes(8));
                mkdir($tempDir, 0700, true);
                $keyFile = $tempDir.'/id_ed25519';
                $knownHostsFile = $tempDir.'/known_hosts';
                file_put_contents($keyFile, $privateKey);
                chmod($keyFile, 0600);
                file_put_contents($knownHostsFile, '');

                $env['GIT_SSH_COMMAND'] = 'ssh -i '.$keyFile
                    .' -o IdentitiesOnly=yes -o BatchMode=yes'
                    .' -o StrictHostKeyChecking=accept-new'
                    .' -o UserKnownHostsFile='.$knownHostsFile;
            }

            $process = new Process([
                'nice', '-n', '19', 'ionice', '-c3',
                'git', 'clone', '--depth', '1', '--branch', $project->git_branch,
                $project->git_repo_url, $releasePath,
            ], $this->tenantRoot(), $env, null, 300);

            $process->run();

            $this->log($deployment, trim($process->getOutput().$process->getErrorOutput()));

            if (! $process->isSuccessful()) {
                throw new \RuntimeException('git clone gagal (exit '.$process->getExitCode().').');
            }
        } finally {
            if ($tempDir !== null && is_dir($tempDir)) {
                foreach (glob($tempDir.'/*') ?: [] as $file) {
                    if (is_file($file)) {
                        unlink($file);
                    }
                }
                rmdir($tempDir);
            }
        }
    }

    private function assertValidLaravelApp(string $releasePath): void
    {
        foreach (['artisan', 'composer.json'] as $required) {
            if (! file_exists($releasePath.'/'.$required)) {
                throw new \RuntimeException('File wajib tidak ditemukan di repo: '.$required.' (bukan aplikasi Laravel?).');
            }
        }
    }

    private function currentCommitSha(string $releasePath): ?string
    {
        $process = new Process(['git', '-C', $releasePath, 'rev-parse', 'HEAD'], null, ['GIT_TERMINAL_PROMPT' => '0'], null, 30);
        $process->run();

        $sha = trim($process->getOutput());

        return $process->isSuccessful() && $sha !== '' ? substr($sha, 0, 40) : null;
    }

    private function prepareSharedStorage(Project $project, string $releasePath): void
    {
        $sharedStorage = $this->sharedPath($project, 'storage');

        foreach ([
            'app/public',
            'framework/cache/data',
            'framework/sessions',
            'framework/views',
            'logs',
        ] as $dir) {
            if (! is_dir($sharedStorage.'/'.$dir)) {
                mkdir($sharedStorage.'/'.$dir, 0755, true);
            }
        }

        // Placeholder mountpoint: bind file .env ke dalam bind ro
        // /var/www/html gagal di crun bila target tidak ada di release
        // (terbukti di siklus manual sesi #32). File kosong ini tertutup
        // mount shared/.env saat container jalan.
        if (! file_exists($releasePath.'/.env')) {
            file_put_contents($releasePath.'/.env', '');
        }
        if (! is_dir($releasePath.'/storage')) {
            mkdir($releasePath.'/storage', 0755, true);
        }

        // .env bersama ditulis ulang setiap deploy dari env_encrypted;
        // kunci terkunci selalu ditegakkan dari data project (defense in depth).
        $envFile = $this->sharedPath($project, '.env');
        $env = $this->envFactory->applyLocked($project->env_encrypted ?? [], $project);
        file_put_contents($envFile, $this->envFactory->render($env)."\n");
        chmod($envFile, 0600);
    }

    // Catatan: shared/.env & shared/storage TIDAK di-symlink ke release —
    // symlink absolut host tidak resolve di dalam container (release adalah
    // satu-satunya bind mount). Sebagai gantinya kedua path di-bind mount
    // menimpa /var/www/html/.env & /var/www/html/storage pada spec tenant
    // dan builder artisan (DockerProxyClient::buildTenantSpec). Folder
    // storage/.env bawaan repo tertutup mount tersebut.

    private function runComposerInstall(Project $project, string $releasePath, Deployment $deployment): void
    {
        $this->log($deployment, 'composer install di builder container...');

        $result = $this->docker->runEphemeral(
            'paas-builder-composer-'.$deployment->id,
            [
                'Image' => 'composer:2',
                'Entrypoint' => ['sh'],
                'Cmd' => ['-c',
                    'git config --global --safe.directory /app && '
                    .'composer install --no-dev --optimize-autoloader --prefer-dist --no-interaction --ignore-platform-req=ext-gd'],
                'HostConfig' => [
                    'Memory' => 512 * 1024 * 1024,
                    'NanoCpus' => 750_000_000,
                    'Binds' => [$releasePath.':/app:rw'],
                ],
            ],
            (int) $project->id,
        );

        $this->log($deployment, trim($result['logs']));

        if ($result['exit_code'] !== 0) {
            throw new \RuntimeException('composer install gagal (exit '.$result['exit_code'].').');
        }
    }

    /**
     * Fallback builder Node (Fase 2D): hanya bila manifest Vite belum ada di
     * repo dan ada package.json. Jalur utama tetap manifest dari repo (PRD 6.3).
     */
    private function runNodeBuildIfNeeded(Project $project, string $releasePath, Deployment $deployment): void
    {
        if (file_exists($releasePath.'/public/build/manifest.json')) {
            $this->log($deployment, 'public/build/manifest.json sudah ada di repo, build Node dilewati.');

            return;
        }

        if (! file_exists($releasePath.'/package.json')) {
            $this->log($deployment, 'Tidak ada package.json, build Node dilewati.');

            return;
        }

        $this->log($deployment, 'Build frontend dengan node:22-alpine...');

        $script = 'if [ -f package-lock.json ]; then npm ci --no-audit --no-fund; else npm install --no-audit --no-fund; fi && npm run build';

        $result = $this->docker->runEphemeral(
            'paas-builder-node-'.$deployment->id,
            [
                'Image' => 'node:22-alpine',
                'Entrypoint' => ['nice', '-n', '19', 'sh'],
                'Cmd' => ['-c', $script],
                'WorkingDir' => '/app',
                'HostConfig' => [
                    'Memory' => 512 * 1024 * 1024,
                    'NanoCpus' => 750_000_000,
                    'Binds' => [$releasePath.':/app:rw'],
                ],
            ],
            (int) $project->id,
        );

        $this->log($deployment, trim($result['logs']));

        if ($result['exit_code'] !== 0) {
            throw new \RuntimeException('Build Node gagal (exit '.$result['exit_code'].').');
        }
    }

    /**
     * Rollback 1-klik ke deployment sukses sebelumnya (Fase 2D):
     * switch symlink current + recreate container + route Caddy.
     * Mencatat deployment baru triggered_by=rollback.
     */
    public function rollbackTo(Project $project, Deployment $target): Deployment
    {
        if (empty($target->release_path) || ! is_dir($target->release_path)) {
            throw new \InvalidArgumentException('Release tujuan rollback tidak ditemukan di server.');
        }

        $deployment = $project->deployments()->create([
            'triggered_by' => 'rollback',
            'status' => 'running',
            'commit_sha' => $target->commit_sha,
            'release_path' => $target->release_path,
            'started_at' => now(),
            'log_path' => $this->tenantRoot().'/logs/deploys/rollback-'.$target->id.'-'.now()->timestamp.'.log',
        ]);

        try {
            $this->ensureDirectories($deployment->log_path);
            $this->log($deployment, 'Rollback ke deployment #'.$target->id.' ('.$target->release_path.').');

            $this->switchCurrentSymlink($project, $target->release_path);
            // Compiled Blade views ada di shared storage dan bisa lebih baru
            // dari source rilis lama — tanpa ini rollback menyajikan view
            // rilis terakhir (terbukti di siklus manual sesi #40).
            $this->clearCompiledViews($project);
            $this->recreateTenantContainer($project);
            $this->caddy->registerTenantRoute($project);

            $project->update([
                'status' => 'running',
                'active_release_id' => $deployment->id,
                'last_deployed_at' => now(),
            ]);
            $deployment->update(['status' => 'success', 'exit_code' => 0, 'finished_at' => now()]);
            $this->log($deployment, 'Rollback selesai.');

            return $deployment->fresh();
        } catch (Throwable $e) {
            $deployment->update(['status' => 'failed', 'exit_code' => 1, 'finished_at' => now()]);
            $this->log($deployment, 'ROLLBACK GAGAL: '.$e->getMessage());

            throw $e;
        }
    }

    private function clearCompiledViews(Project $project): void
    {
        $viewsDir = $this->sharedPath($project, 'storage/framework/views');

        foreach (glob($viewsDir.'/*.php') ?: [] as $compiled) {
            unlink($compiled);
        }
    }

    private function runArtisanSteps(Project $project, string $releasePath, Deployment $deployment): void
    {
        $this->log($deployment, 'artisan migrate + cache di builder container...');

        $script = 'php artisan migrate --force'
            .' && php artisan config:cache'
            .' && php artisan route:cache'
            .' && php artisan view:cache'
            .' && php artisan storage:link';

        $result = $this->docker->runEphemeral(
            'paas-builder-artisan-'.$deployment->id,
            [
                'Image' => 'gilanglab/laravel-tenant:'.$project->php_version,
                'Entrypoint' => ['nice', '-n', '19', 'ionice', '-c3', 'sh'],
                'Cmd' => ['-c', $script],
                'WorkingDir' => '/var/www/html',
                'Env' => $this->envList($project),
                'HostConfig' => [
                    'Memory' => 512 * 1024 * 1024,
                    'NanoCpus' => 750_000_000,
                    'SecurityOpt' => ['no-new-privileges:true'],
                    'Binds' => [
                        $releasePath.':/var/www/html:rw',
                        $this->sharedPath($project, '.env').':/var/www/html/.env:ro',
                        $this->sharedPath($project, 'storage').':/var/www/html/storage:rw',
                    ],
                ],
                'NetworkingConfig' => [
                    'EndpointsConfig' => ['paas_db_net' => new \stdClass],
                ],
            ],
            (int) $project->id,
        );

        $this->log($deployment, trim($result['logs']));

        if ($result['exit_code'] !== 0) {
            throw new \RuntimeException('Langkah artisan gagal (exit '.$result['exit_code'].').');
        }
    }

    private function recreateTenantContainer(Project $project): void
    {
        try {
            $this->docker->removeContainer($project->container_name, true);
        } catch (DockerProxyException) {
            // Container belum ada — normal saat deploy pertama.
        }

        try {
            $this->docker->createNetwork($project->network_name, $project->networkSubnet());
        } catch (DockerProxyException $e) {
            if ($e->statusCode !== 409) {
                throw $e;
            }
        }

        $id = $this->docker->createContainer(
            $project->container_name,
            $this->docker->buildTenantSpec($project->loadMissing('subscription.plan')),
            (int) $project->id,
        );
        $this->docker->startContainer($id);
    }

    private function healthCheck(Project $project, Deployment $deployment): void
    {
        $base = rtrim((string) config('paas.caddy_http_url', 'http://caddy:8088'), '/');
        $host = $project->slug.'.gilanglab.web.id';
        $lastError = 'tidak ada respons';

        for ($attempt = 1; $attempt <= 15; $attempt++) {
            try {
                $response = Http::timeout(5)
                    ->withHeaders(['Host' => $host])
                    ->get($base.'/');

                if ($response->successful()) {
                    $this->log($deployment, "Health check OK pada percobaan {$attempt} (HTTP {$response->status()}).");

                    return;
                }
                $lastError = 'HTTP '.$response->status();
            } catch (Throwable $e) {
                $lastError = $e->getMessage();
            }
            sleep(1);
        }

        throw new \RuntimeException('Health check gagal setelah 15 percobaan: '.$lastError);
    }

    private function rollback(Project $project, string $previousTarget, Deployment $deployment): void
    {
        try {
            $this->log($deployment, 'Rollback symlink current -> '.$previousTarget);
            $this->switchCurrentSymlink($project, $previousTarget);
            $this->recreateTenantContainer($project);
            $project->update(['status' => 'running']);
            $this->caddy->registerTenantRoute($project);
        } catch (Throwable $e) {
            $this->log($deployment, 'ROLLBACK GAGAL: '.$e->getMessage());
            $project->update(['status' => 'failed']);
        }
    }

    // ------------------------------------------------------------------
    // Symlink & releases
    // ------------------------------------------------------------------

    private function switchCurrentSymlink(Project $project, string $targetPath): void
    {
        $tenantDir = $this->tenantPath($project);
        $tmpLink = $tenantDir.'/current.tmp.'.getmypid();
        $current = $tenantDir.'/current';

        if (file_exists($tmpLink) || is_link($tmpLink)) {
            unlink($tmpLink);
        }

        symlink($targetPath, $tmpLink);
        rename($tmpLink, $current);
    }

    private function currentTarget(Project $project): ?string
    {
        $current = $this->tenantPath($project).'/current';

        return is_link($current) ? readlink($current) : null;
    }

    private function pruneOldReleases(Project $project): void
    {
        $releasesDir = $this->tenantPath($project).'/releases';
        if (! is_dir($releasesDir)) {
            return;
        }

        $dirs = array_values(array_filter(glob($releasesDir.'/*'), 'is_dir'));
        rsort($dirs); // timestamp di nama folder: terbaru dulu

        // current + 2 rilis sebelumnya dipertahankan.
        foreach (array_slice($dirs, 3) as $old) {
            $this->removeDirectory($old);
        }
    }

    // ------------------------------------------------------------------
    // Paths & helpers
    // ------------------------------------------------------------------

    private function tenantRoot(): string
    {
        return rtrim((string) config('paas.tenant_root', '/srv/paas'), '/');
    }

    private function tenantPath(Project $project): string
    {
        return $this->tenantRoot().'/tenants/'.$project->id;
    }

    private function releasePath(Project $project, string $releaseName): string
    {
        return $this->tenantPath($project).'/releases/'.$releaseName;
    }

    private function sharedPath(Project $project, string $relative): string
    {
        return $this->tenantPath($project).'/shared/'.$relative;
    }

    private function ensureDirectories(string $logPath): void
    {
        foreach (array_unique([
            dirname($logPath),
            $this->tenantRoot().'/tenants',
        ]) as $dir) {
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function envList(Project $project): array
    {
        $list = [];
        foreach ((array) ($project->env_encrypted ?? []) as $key => $value) {
            $list[] = $key.'='.$value;
        }

        return $list;
    }

    private function removeDirectory(string $path): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $file) {
            if ($file->isDir() && ! $file->isLink()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }

        rmdir($path);
    }

    private function log(Deployment $deployment, string $message): void
    {
        if ($message === '') {
            return;
        }

        $line = '['.now()->toDateTimeString().'] '.$message."\n";
        file_put_contents($deployment->log_path, $line, FILE_APPEND);
        Log::info('[deploy '.$deployment->id.'] '.$message);
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Jobs\DeployProjectJob;
use App\Jobs\RunBackupJob;
use App\Models\Deployment;
use App\Models\Project;
use App\Models\Subscription;
use App\Services\Backup\R2BackupService;
use App\Services\Database\TenantDatabaseProvisioner;
use App\Services\Deploy\DeployKeyGenerator;
use App\Services\Deploy\GitDeployService;
use App\Services\Docker\DockerProxyClient;
use App\Services\Docker\Exceptions\DockerProxyException;
use App\Services\Environment\TenantEnvFactory;
use App\Services\FileManager\FileManagerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class ProjectController extends Controller
{
    public function __construct(
        private readonly TenantDatabaseProvisioner $provisioner,
        private readonly TenantEnvFactory $envFactory,
        private readonly DockerProxyClient $docker,
        private readonly DeployKeyGenerator $deployKeys,
        private readonly GitDeployService $deployer,
        private readonly FileManagerService $fileManager,
        private readonly R2BackupService $backups,
    ) {}

    public function index(Request $request): View
    {
        $projects = $request->user()->isAdmin()
            ? Project::with('user')->latest()->get()
            : $request->user()->projects()->latest()->get();

        return view('projects.index', compact('projects'));
    }

    public function create(Request $request): View|RedirectResponse
    {
        $subscription = $this->activeSubscription($request);

        if ($subscription === null) {
            return redirect()->route('plans.index')
                ->with('error', 'Aktifkan langganan dulu sebelum membuat project.');
        }

        return view('projects.create', compact('subscription'));
    }

    public function store(StoreProjectRequest $request): RedirectResponse
    {
        $subscription = $this->activeSubscription($request);

        if ($subscription === null) {
            return redirect()->route('plans.index')
                ->with('error', 'Aktifkan langganan dulu sebelum membuat project.');
        }

        if ($subscription->projects()->count() >= $subscription->plan->max_projects) {
            return back()->withInput()
                ->with('error', 'Kuota project plan '.$subscription->plan->name.' sudah penuh.');
        }

        $validated = $request->validated();
        $suffix = Str::lower(Str::random(4));
        $plainPassword = Str::random(24);

        $isPrivate = str_starts_with($validated['git_repo_url'], 'git@')
            || $request->boolean('is_private_repo');
        // Deploy key dibuat di awal agar project private langsung punya
        // pasangan kunci; kegagalan generate membatalkan pembuatan.
        $keys = $isPrivate
            ? $this->deployKeys->generate($validated['slug'].'@gilanglab')
            : null;

        $project = Project::create([
            'user_id' => $request->user()->id,
            'subscription_id' => $subscription->id,
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'php_version' => $validated['php_version'],
            'git_repo_url' => $validated['git_repo_url'],
            'git_branch' => $validated['git_branch'],
            'is_private_repo' => $isPrivate,
            'deploy_key_public' => $keys['public'] ?? null,
            'deploy_key_private_encrypted' => $keys['private'] ?? null,
            'webhook_secret_encrypted' => Str::random(40),
            // Placeholder unik: nama final berbasis id baru bisa dibuat
            // setelah insert (kolom NOT NULL + unik).
            'container_name' => 'tenant_tmp_'.Str::random(12),
            'network_name' => 'tenant_tmp_'.Str::random(12),
            'db_name' => 'tenant_0_'.$suffix,
            'db_user' => 'u_0_'.$suffix,
            'status' => 'draft',
        ]);

        // Nama turunan dari id (butuh id final dulu).
        $project->update([
            'container_name' => 'tenant_'.$project->id.'_app',
            'network_name' => 'tenant_'.$project->id.'_net',
            'db_name' => 'tenant_'.$project->id.'_'.$suffix,
            'db_user' => 'u_'.$project->id.'_'.$suffix,
            'db_password_encrypted' => $plainPassword,
        ]);

        try {
            $this->provisioner->provision($project, $plainPassword);
        } catch (Throwable $e) {
            Log::error('Provisioning project gagal', ['project_id' => $project->id, 'error' => $e->getMessage()]);
            $project->delete();

            return back()->withInput()
                ->with('error', 'Gagal membuat database tenant: '.$e->getMessage());
        }

        $project->update([
            'env_encrypted' => $this->envFactory->applyLocked(
                $this->envFactory->makeInitial($project, $plainPassword),
                $project,
            ),
        ]);

        $project->domains()->create([
            'domain' => $project->slug.'.gilanglab.web.id',
            'type' => 'subdomain',
            'status' => 'pending_dns',
            'is_primary' => true,
        ]);

        return redirect()->route('projects.show', $project)
            ->with('status', 'Project dibuat. Database tenant sudah diprovisioning.');
    }

    public function show(Request $request, Project $project): View
    {
        $this->authorizeAccess($request, $project);
        $project->load('domains', 'user');

        $envText = $this->envFactory->render($project->env_encrypted ?? []);
        $deployments = $project->deployments()->take(10)->get();

        return view('projects.show', compact('project', 'envText', 'deployments'));
    }

    public function update(UpdateProjectRequest $request, Project $project): RedirectResponse
    {
        $this->authorizeAccess($request, $project);
        $project->update($request->validated());

        return back()->with('status', 'Project diperbarui. Perubahan branch berlaku pada deploy berikutnya.');
    }

    public function updateEnv(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeAccess($request, $project);
        $request->validate(['env' => ['required', 'string']]);

        try {
            $parsed = $this->envFactory->parse($request->input('env'));
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $project->update([
            'env_encrypted' => $this->envFactory->applyLocked($parsed, $project, $project->env_encrypted ?? []),
        ]);

        return back()->with('status', 'Environment tersimpan. Berlaku setelah container di-restart/deploy.');
    }

    public function deploy(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeAccess($request, $project);

        DeployProjectJob::dispatch($project->id)
            ->onQueue('deploys');

        return back()->with('status', 'Deploy antre (queue deploys). Status akan berubah saat worker memproses.');
    }

    /**
     * Status container + statistik RAM/CPU untuk polling dashboard (Stage 1H).
     * Container tidak ada / tidak jalan dikembalikan sebagai running=false
     * (200) agar UI polling tidak spam error.
     */
    public function stats(Request $request, Project $project): JsonResponse
    {
        $this->authorizeAccess($request, $project);

        try {
            $inspect = $this->docker->inspectContainer($project->container_name);
        } catch (DockerProxyException) {
            return response()->json(['running' => false, 'health' => 'missing']);
        }

        $state = $inspect['State'] ?? [];
        $running = (bool) ($state['Running'] ?? false);

        if (! $running) {
            return response()->json([
                'running' => false,
                'health' => $state['Health']['Status'] ?? 'stopped',
            ]);
        }

        try {
            $stats = $this->docker->containerStats($project->container_name);
        } catch (DockerProxyException) {
            return response()->json(['running' => true, 'health' => $state['Health']['Status'] ?? 'running']);
        }

        return response()->json([
            'running' => true,
            'health' => $state['Health']['Status'] ?? 'running',
            'memory_used_bytes' => (int) ($stats['memory_stats']['usage'] ?? 0),
            'memory_limit_bytes' => (int) ($stats['memory_stats']['limit'] ?? 0),
            'disk_used_mb' => $project->disk_used_mb,
            'cpu_percent' => $this->cpuPercent($stats),
        ]);
    }

    public function deploymentLog(Request $request, Project $project, Deployment $deployment): Response
    {
        $this->authorizeAccess($request, $project);
        abort_unless($deployment->project_id === $project->id, 404);
        abort_unless($deployment->log_path && is_file($deployment->log_path), 404);

        $content = (string) file_get_contents($deployment->log_path);

        // Kirim maks. 512 KB terakhir agar polling/log viewer tetap ringan.
        if (strlen($content) > 512 * 1024) {
            $content = substr($content, -512 * 1024);
            $newline = strpos($content, "\n");
            if ($newline !== false) {
                $content = substr($content, $newline + 1);
            }
        }

        return response($content, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public function restart(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeAccess($request, $project);

        try {
            $this->docker->restartContainer($project->container_name);
            $project->update(['status' => 'running']);

            return back()->with('status', 'Container direstart.');
        } catch (DockerProxyException $e) {
            return back()->with('error', 'Restart gagal: '.$e->getMessage());
        }
    }

    public function stop(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeAccess($request, $project);

        try {
            $this->docker->stopContainer($project->container_name);
            $project->update(['status' => 'stopped']);

            return back()->with('status', 'Container distop.');
        } catch (DockerProxyException $e) {
            return back()->with('error', 'Stop gagal: '.$e->getMessage());
        }
    }

    public function start(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeAccess($request, $project);

        try {
            $this->docker->startContainer($project->container_name);
            $project->update(['status' => 'running']);

            return back()->with('status', 'Container dijalankan.');
        } catch (DockerProxyException $e) {
            return back()->with('error', 'Start gagal (container belum ada? Deploy dulu): '.$e->getMessage());
        }
    }

    private function cpuPercent(array $stats): float
    {
        $cpu = $stats['cpu_stats'] ?? [];
        $pre = $stats['precpu_stats'] ?? [];

        $cpuDelta = (int) ($cpu['cpu_usage']['total_usage'] ?? 0) - (int) ($pre['cpu_usage']['total_usage'] ?? 0);
        $systemDelta = (int) ($cpu['system_cpu_usage'] ?? 0) - (int) ($pre['system_cpu_usage'] ?? 0);
        $onlineCpus = (int) ($cpu['online_cpus'] ?? 1);

        if ($systemDelta <= 0 || $onlineCpus < 1) {
            return 0.0;
        }

        return round(($cpuDelta / $systemDelta) * $onlineCpus * 100, 2);
    }

    /**
     * (Re)generate deploy key SSH. Public key ditampilkan untuk ditempel
     * sebagai Deploy Key read-only di GitHub/GitLab; private key hanya
     * tersimpan terenkripsi (cast) dan tidak pernah ditampilkan.
     */
    public function generateDeployKey(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeAccess($request, $project);

        try {
            $keys = $this->deployKeys->generate($project->slug.'@gilanglab');
        } catch (Throwable $e) {
            return back()->with('error', 'Gagal membuat deploy key: '.$e->getMessage());
        }

        $project->update([
            'deploy_key_public' => $keys['public'],
            'deploy_key_private_encrypted' => $keys['private'],
            'is_private_repo' => true,
        ]);

        return back()->with('status', 'Deploy key baru dibuat. Tempel public key di bawah sebagai Deploy Key read-only pada repo Git kamu, lalu Deploy.');
    }

    /**
     * (Re)generate webhook secret GitHub (Fase 2B). Secret lama langsung
     * tidak berlaku — webhook di GitHub harus diupdate setelah rotate.
     */
    public function rotateWebhookSecret(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeAccess($request, $project);

        $project->update(['webhook_secret_encrypted' => Str::random(40)]);

        return back()->with('status', 'Webhook secret baru dibuat. Update secret di pengaturan webhook GitHub repo kamu.');
    }

    public function rollback(Request $request, Project $project, Deployment $deployment): RedirectResponse
    {
        $this->authorizeAccess($request, $project);
        abort_unless($deployment->project_id === $project->id, 404);

        try {
            $this->deployer->rollbackTo($project, $deployment);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return back()->with('error', 'Rollback gagal: '.$e->getMessage());
        }

        return back()->with('status', 'Rollback selesai ke deployment #'.$deployment->id.'.');
    }

    /**
     * Tail 200 baris terakhir storage/logs/laravel.log milik tenant (Fase 2D).
     */
    public function appLog(Request $request, Project $project): Response
    {
        $this->authorizeAccess($request, $project);

        $tenantRoot = rtrim((string) config('paas.tenant_root', '/srv/paas'), '/');
        $path = $tenantRoot.'/tenants/'.$project->id.'/shared/storage/logs/laravel.log';
        abort_unless(is_file($path), 404);

        $lines = file($path) ?: [];
        $tail = implode('', array_slice($lines, -200));

        return response($tail, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public function backup(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeAccess($request, $project);

        RunBackupJob::dispatch($project->id)->onQueue('backups');

        return back()->with('status', 'Backup database antre (queue backups).');
    }

    /**
     * Buka file manager on-demand (Fase 3B): pastikan container jalan
     * lalu redirect ke host fm-{slug}. Otentikasi panel cukup sebagai
     * gerbang — filebrowser jalan --noauth hanya di network tenant
     * yang hanya bisa dicapai lewat route Caddy ini.
     */
    public function fileManager(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeAccess($request, $project);

        try {
            $host = $this->fileManager->ensureRunning($project);
        } catch (Throwable $e) {
            return back()->with('error', 'File manager gagal dibuka: '.$e->getMessage());
        }

        return redirect()->away('https://'.$host);
    }

    public function stopFileManager(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeAccess($request, $project);
        $this->fileManager->stop($project);

        return back()->with('status', 'File manager dimatikan.');
    }

    /**
     * Export dump DB langsung sebagai unduhan (Fase 3B).
     */
    public function exportDb(Request $request, Project $project): mixed
    {
        $this->authorizeAccess($request, $project);

        try {
            $path = $this->backups->exportToTemp($project);
        } catch (Throwable $e) {
            return back()->with('error', 'Export DB gagal: '.$e->getMessage());
        }

        $filename = $project->slug.'-'.now()->format('YmdHis').'.sql.gz';

        return response()->download($path, $filename)->deleteFileAfterSend(true);
    }

    public function destroy(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeAccess($request, $project);

        try {
            $this->fileManager->stop($project);
        } catch (Throwable $e) {
            Log::error('Stop file manager saat hapus project gagal', [
                'project_id' => $project->id, 'error' => $e->getMessage(),
            ]);
        }

        try {
            $this->provisioner->drop($project);
        } catch (Throwable $e) {
            Log::error('Drop database tenant gagal (project tetap dihapus)', [
                'project_id' => $project->id, 'error' => $e->getMessage(),
            ]);
        }

        $project->delete();

        return redirect()->route('projects.index')->with('status', 'Project dihapus.');
    }

    private function activeSubscription(Request $request): ?Subscription
    {
        return $request->user()->subscriptions()
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->latest('id')
            ->first();
    }

    private function authorizeAccess(Request $request, Project $project): void
    {
        abort_unless($request->user()->isAdmin() || $project->user_id === $request->user()->id, 403);
    }
}

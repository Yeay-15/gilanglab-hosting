<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Jobs\DeployProjectJob;
use App\Models\Project;
use App\Models\Subscription;
use App\Services\Database\TenantDatabaseProvisioner;
use App\Services\Environment\TenantEnvFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class ProjectController extends Controller
{
    public function __construct(
        private readonly TenantDatabaseProvisioner $provisioner,
        private readonly TenantEnvFactory $envFactory,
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

        $project = Project::create([
            'user_id' => $request->user()->id,
            'subscription_id' => $subscription->id,
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'php_version' => $validated['php_version'],
            'git_repo_url' => $validated['git_repo_url'],
            'git_branch' => $validated['git_branch'],
            'is_private_repo' => str_starts_with($validated['git_repo_url'], 'git@')
                || $request->boolean('is_private_repo'),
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

        return view('projects.show', compact('project', 'envText'));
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

    public function destroy(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeAccess($request, $project);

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

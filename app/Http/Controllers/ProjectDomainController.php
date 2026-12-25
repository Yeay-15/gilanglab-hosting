<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectDomain;
use App\Services\Domain\DomainVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProjectDomainController extends Controller
{
    public function __construct(
        private readonly DomainVerificationService $domains,
    ) {}

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeAccess($request, $project);

        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:253'],
        ]);

        try {
            $this->domains->createCustomDomain($project, $validated['domain']);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Domain ditambahkan. Pasang TXT record verifikasi, lalu klik Verifikasi DNS.');
    }

    public function verify(Request $request, Project $project, ProjectDomain $domain): RedirectResponse
    {
        $this->authorizeAccess($request, $project);
        abort_unless($domain->project_id === $project->id && $domain->type === 'custom', 404);

        try {
            $verified = $this->domains->verify($domain);
        } catch (Throwable $e) {
            Log::error('Verifikasi domain gagal', ['domain' => $domain->domain, 'error' => $e->getMessage()]);

            return back()->with('error', 'Verifikasi gagal: '.$e->getMessage());
        }

        return $verified
            ? back()->with('status', 'Domain '.$domain->domain.' terverifikasi & aktif.')
            : back()->with('error', 'TXT record belum terbaca / token tidak cocok. Pastikan record sudah dipasang, lalu coba lagi.');
    }

    public function destroy(Request $request, Project $project, ProjectDomain $domain): RedirectResponse
    {
        $this->authorizeAccess($request, $project);
        abort_unless($domain->project_id === $project->id && $domain->type === 'custom', 404);

        try {
            $this->domains->removeCustomDomain($domain);
        } catch (Throwable $e) {
            Log::error('Hapus custom domain gagal di Caddy', ['domain' => $domain->domain, 'error' => $e->getMessage()]);
            $domain->delete();
        }

        return back()->with('status', 'Custom domain dihapus.');
    }

    private function authorizeAccess(Request $request, Project $project): void
    {
        abort_unless($request->user()->isAdmin() || $project->user_id === $request->user()->id, 403);
    }
}

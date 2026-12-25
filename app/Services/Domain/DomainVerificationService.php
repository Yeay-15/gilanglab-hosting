<?php

namespace App\Services\Domain;

use App\Models\Project;
use App\Models\ProjectDomain;
use App\Services\Caddy\CaddyRouteManager;
use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Custom domain milik client (PRD bag. 6.5, Fase 2C):
 * 1) client submit domain -> token TXT dibuat (status pending_dns)
 * 2) client memasang TXT _gilanglab-verify.{domain} = token di DNS-nya
 * 3) verifikasi: token ditemukan -> status active + route Caddy didaftarkan
 *    (route TIDAK PERNAH didaftarkan sebelum active — anti domain hijacking)
 * Kuota custom domain mengikuti plan (allow_custom_domain/max_custom_domains).
 */
class DomainVerificationService
{
    /** @var Closure(string): array */
    private readonly Closure $txtResolver;

    public function __construct(
        private readonly CaddyRouteManager $caddy,
        ?Closure $txtResolver = null,
    ) {
        $this->txtResolver = $txtResolver ?? function (string $host): array {
            $records = @dns_get_record($host, DNS_TXT);

            return is_array($records) ? $records : [];
        };
    }

    public function createCustomDomain(Project $project, string $domain): ProjectDomain
    {
        $domain = Str::lower(trim($domain));

        $this->assertValidDomain($domain);
        $this->assertNotSystemDomain($project, $domain);
        $this->assertDomainAvailable($domain);
        $this->assertWithinPlanQuota($project);

        return $project->domains()->create([
            'domain' => $domain,
            'type' => 'custom',
            'verification_token' => Str::random(32),
            'status' => 'pending_dns',
            'is_primary' => false,
        ]);
    }

    /**
     * Cek TXT record; cocok -> active + daftarkan route Caddy.
     * Tidak cocok -> status verifying (pernah dicoba, belum terbaca).
     */
    public function verify(ProjectDomain $domain): bool
    {
        $host = '_gilanglab-verify.'.$domain->domain;
        $txtValues = array_map(
            fn ($r) => trim((string) ($r['txt'] ?? ''), '"'),
            ($this->txtResolver)($host),
        );

        $token = (string) $domain->verification_token;

        if (! in_array($token, $txtValues, true) && ! $this->containsToken($txtValues, $token)) {
            $domain->update(['status' => 'verifying']);

            return false;
        }

        $domain->update(['status' => 'active']);

        $project = $domain->project;
        $this->caddy->attachCaddyToTenantNetwork($project);
        $this->caddy->registerCustomDomainRoute($domain->domain, $project->container_name.':8080');

        return true;
    }

    public function removeCustomDomain(ProjectDomain $domain): void
    {
        if ($domain->status === 'active') {
            $this->caddy->removeHostRoute($domain->domain);
        }

        $domain->delete();
    }

    private function containsToken(array $values, string $token): bool
    {
        foreach ($values as $value) {
            if (hash_equals($token, trim((string) $value))) {
                return true;
            }
        }

        return false;
    }

    private function assertValidDomain(string $domain): void
    {
        $label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';

        if (! preg_match('/^(?=.{1,253}$)(?:'.$label.'\.)+[a-z]{2,}$/', $domain)) {
            throw new InvalidArgumentException('Format domain tidak valid.');
        }
    }

    private function assertNotSystemDomain(Project $project, string $domain): void
    {
        $systemDomains = [
            'gilanglab.web.id',
            'panel.gilanglab.web.id',
            $project->slug.'.gilanglab.web.id',
        ];

        if (in_array($domain, $systemDomains, true) || str_ends_with($domain, '.gilanglab.web.id')) {
            throw new InvalidArgumentException('Domain *.gilanglab.web.id dikelola sistem, bukan custom domain.');
        }
    }

    private function assertDomainAvailable(string $domain): void
    {
        if (ProjectDomain::where('domain', $domain)->exists()) {
            throw new InvalidArgumentException('Domain sudah terdaftar di project lain.');
        }
    }

    private function assertWithinPlanQuota(Project $project): void
    {
        $plan = $project->subscription?->plan;

        if ($plan === null) {
            return; // project tanpa subscription (admin/test): kuota tidak ditegakkan
        }

        if (! $plan->allow_custom_domain) {
            throw new InvalidArgumentException('Plan '.$plan->name.' tidak mengizinkan custom domain.');
        }

        $current = $project->domains()->where('type', 'custom')->count();

        if ($current >= $plan->max_custom_domains) {
            throw new InvalidArgumentException('Kuota custom domain plan '.$plan->name.' sudah penuh (maks. '.$plan->max_custom_domains.').');
        }
    }
}

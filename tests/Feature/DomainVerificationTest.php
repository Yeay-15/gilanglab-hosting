<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Project;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Caddy\CaddyRouteManager;
use App\Services\Domain\DomainVerificationService;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class DomainVerificationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Project $project;

    private MockInterface $caddy;

    /** @var array<string, list<string>> */
    private array $txtRecords = [];

    private DomainVerificationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlanSeeder::class);

        $this->owner = User::factory()->create();
        $this->project = $this->makeProject('standard');
        $this->caddy = Mockery::mock(CaddyRouteManager::class);

        $this->service = new DomainVerificationService(
            $this->caddy,
            fn (string $host) => array_map(
                fn (string $v) => ['txt' => $v],
                $this->txtRecords[$host] ?? [],
            ),
        );
        $this->app->instance(DomainVerificationService::class, $this->service);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Mockery::close();
    }

    private function makeProject(string $planSlug, string $slug = 'toko-uji', int $n = 1): Project
    {
        $user = $slug === 'toko-uji' ? $this->owner ?? User::factory()->create() : User::factory()->create();
        $plan = Plan::where('slug', $planSlug)->first();
        $sub = Subscription::create([
            'user_id' => $user->id, 'plan_id' => $plan->id, 'status' => 'active',
            'started_at' => now(), 'expires_at' => now()->addMonth(),
        ]);

        return Project::create([
            'user_id' => $user->id, 'subscription_id' => $sub->id,
            'name' => 'Toko Uji', 'slug' => $slug, 'php_version' => '8.3',
            'git_repo_url' => 'https://github.com/example/toko.git', 'git_branch' => 'main',
            'container_name' => 'tenant_'.$n.'_app', 'network_name' => 'tenant_'.$n.'_net',
            'db_name' => 'tenant_'.$n.'_abcd', 'db_user' => 'u_'.$n.'_abcd',
        ]);
    }

    public function test_create_custom_domain_generates_token_and_pending_status(): void
    {
        $domain = $this->service->createCustomDomain($this->project, 'TokoKamu.COM');

        $this->assertSame('tokokamu.com', $domain->domain);
        $this->assertSame('pending_dns', $domain->status);
        $this->assertNotEmpty($domain->verification_token);
        $this->assertSame(32, strlen($domain->verification_token));
    }

    public function test_verify_with_matching_txt_activates_and_registers_route(): void
    {
        $domain = $this->service->createCustomDomain($this->project, 'tokokamu.com');
        $this->txtRecords['_gilanglab-verify.tokokamu.com'] = ['"'.$domain->verification_token.'"'];

        $this->caddy->shouldReceive('attachCaddyToTenantNetwork')
            ->once()
            ->with(Mockery::on(fn (Project $p) => $p->id === $this->project->id));
        $this->caddy->shouldReceive('registerCustomDomainRoute')
            ->once()
            ->with('tokokamu.com', 'tenant_1_app:8080');

        $this->assertTrue($this->service->verify($domain));
        $this->assertSame('active', $domain->fresh()->status);
    }

    public function test_verify_with_wrong_token_marks_verifying_without_route(): void
    {
        $domain = $this->service->createCustomDomain($this->project, 'tokokamu.com');
        $this->txtRecords['_gilanglab-verify.tokokamu.com'] = ['token-salah'];

        $this->caddy->shouldNotReceive('registerCustomDomainRoute');
        $this->caddy->shouldNotReceive('attachCaddyToTenantNetwork');

        $this->assertFalse($this->service->verify($domain));
        $this->assertSame('verifying', $domain->fresh()->status);
    }

    public function test_plan_quota_and_unallowed_plan_are_enforced(): void
    {
        // Standard: maks 1 custom domain.
        $this->service->createCustomDomain($this->project, 'satu.com');

        try {
            $this->service->createCustomDomain($this->project, 'dua.com');
            $this->fail('Kuota custom domain seharusnya menolak domain kedua.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        // Starter: tidak diizinkan sama sekali.
        $starterProject = $this->makeProject('starter', 'toko-starter', 2);

        $this->expectException(InvalidArgumentException::class);
        $this->service->createCustomDomain($starterProject, 'starterku.com');
    }

    public function test_invalid_and_system_domains_are_rejected(): void
    {
        foreach (['localhost', '-jelek.com', 'salah..com', '192.168.1.1', 'panel.gilanglab.web.id', 'sub.gilanglab.web.id'] as $bad) {
            try {
                $this->service->createCustomDomain($this->project, $bad);
                $this->fail("Domain seharusnya ditolak: {$bad}");
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_endpoints_create_verify_and_delete_via_http(): void
    {
        $this->actingAs($this->owner)
            ->post(route('projects.domains.store', $this->project), ['domain' => 'tokokamu.com'])
            ->assertRedirect();

        $domain = $this->project->domains()->where('type', 'custom')->firstOrFail();
        $this->txtRecords['_gilanglab-verify.tokokamu.com'] = [$domain->verification_token];

        $this->caddy->shouldReceive('attachCaddyToTenantNetwork')->once();
        $this->caddy->shouldReceive('registerCustomDomainRoute')->once();
        $this->caddy->shouldReceive('removeHostRoute')->once()->with('tokokamu.com');

        $this->actingAs($this->owner)
            ->post(route('projects.domains.verify', [$this->project, $domain]))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame('active', $domain->fresh()->status);

        $this->actingAs($this->owner)
            ->delete(route('projects.domains.destroy', [$this->project, $domain]))
            ->assertRedirect();

        $this->assertDatabaseMissing('project_domains', ['id' => $domain->id]);
    }

    public function test_other_user_cannot_manage_domains(): void
    {
        $other = User::factory()->create();

        $this->actingAs($other)
            ->post(route('projects.domains.store', $this->project), ['domain' => 'jahat.com'])
            ->assertForbidden();
    }
}

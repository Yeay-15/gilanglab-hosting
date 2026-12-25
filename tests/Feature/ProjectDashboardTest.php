<?php

namespace Tests\Feature;

use App\Models\Deployment;
use App\Models\Project;
use App\Models\User;
use App\Services\Caddy\CaddyRouteManager;
use App\Services\Docker\DockerProxyClient;
use App\Services\Docker\Exceptions\DockerProxyException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class ProjectDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Project $project;

    private MockInterface $docker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->project = Project::create([
            'user_id' => $this->owner->id,
            'name' => 'Toko Uji',
            'slug' => 'toko-uji',
            'php_version' => '8.3',
            'git_repo_url' => 'https://github.com/example/toko-uji.git',
            'git_branch' => 'main',
            'container_name' => 'tenant_1_app',
            'network_name' => 'tenant_1_net',
            'db_name' => 'tenant_1_abcd',
            'db_user' => 'u_1_abcd',
            'status' => 'running',
            'disk_used_mb' => 42,
        ]);

        $this->docker = Mockery::mock(DockerProxyClient::class);
        $this->app->instance(DockerProxyClient::class, $this->docker);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Mockery::close();
    }

    public function test_stats_reports_missing_container_as_not_running(): void
    {
        $this->docker->shouldReceive('inspectContainer')
            ->once()
            ->with('tenant_1_app')
            ->andThrow(new DockerProxyException('no such container', 404));

        $this->actingAs($this->owner)
            ->getJson(route('projects.stats', $this->project))
            ->assertOk()
            ->assertJson(['running' => false, 'health' => 'missing']);
    }

    public function test_stats_computes_memory_and_cpu_percent(): void
    {
        $this->docker->shouldReceive('inspectContainer')
            ->once()
            ->andReturn(['State' => ['Running' => true, 'Health' => ['Status' => 'healthy']]]);
        $this->docker->shouldReceive('containerStats')
            ->once()
            ->andReturn([
                'memory_stats' => ['usage' => 50 * 1024 * 1024, 'limit' => 256 * 1024 * 1024],
                'cpu_stats' => [
                    'cpu_usage' => ['total_usage' => 2000],
                    'system_cpu_usage' => 10000,
                    'online_cpus' => 2,
                ],
                'precpu_stats' => [
                    'cpu_usage' => ['total_usage' => 1000],
                    'system_cpu_usage' => 5000,
                ],
            ]);

        $this->actingAs($this->owner)
            ->getJson(route('projects.stats', $this->project))
            ->assertOk()
            ->assertJsonPath('running', true)
            ->assertJsonPath('health', 'healthy')
            ->assertJsonPath('memory_used_bytes', 50 * 1024 * 1024)
            ->assertJsonPath('memory_limit_bytes', 256 * 1024 * 1024)
            ->assertJsonPath('disk_used_mb', 42)
            // (2000-1000)/(10000-5000) * 2 * 100 = 40%
            ->assertJsonPath('cpu_percent', 40);
    }

    public function test_stop_and_restart_update_project_status(): void
    {
        $this->docker->shouldReceive('stopContainer')->once()->with('tenant_1_app');
        $this->actingAs($this->owner)
            ->post(route('projects.stop', $this->project))
            ->assertRedirect();
        $this->assertSame('stopped', $this->project->fresh()->status);

        $this->docker->shouldReceive('restartContainer')->once()->with('tenant_1_app');
        $this->actingAs($this->owner)
            ->post(route('projects.restart', $this->project))
            ->assertRedirect();
        $this->assertSame('running', $this->project->fresh()->status);
    }

    public function test_start_failure_flashes_error_and_keeps_status(): void
    {
        $this->docker->shouldReceive('startContainer')
            ->once()
            ->andThrow(new DockerProxyException('no such container', 404));

        $this->actingAs($this->owner)
            ->post(route('projects.start', $this->project))
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_deployment_log_endpoint_serves_owner_and_404_for_foreign_deployment(): void
    {
        $logPath = storage_path('framework/testing/deploy-'.uniqid().'.log');
        File::put($logPath, "baris satu\nbaris dua\n");

        $deployment = Deployment::create([
            'project_id' => $this->project->id,
            'triggered_by' => 'manual',
            'status' => 'success',
            'log_path' => $logPath,
        ]);

        try {
            $this->actingAs($this->owner)
                ->get(route('projects.deployments.log', [$this->project, $deployment]))
                ->assertOk()
                ->assertSee('baris dua');

            // Deployment milik project lain di URL project ini -> 404.
            $otherProject = Project::create([
                'user_id' => $this->owner->id,
                'name' => 'Lain', 'slug' => 'lain',
                'php_version' => '8.3',
                'git_repo_url' => 'https://github.com/example/lain.git',
                'git_branch' => 'main',
                'container_name' => 'tenant_2_app', 'network_name' => 'tenant_2_net',
                'db_name' => 'tenant_2_abcd', 'db_user' => 'u_2_abcd',
            ]);

            $this->actingAs($this->owner)
                ->get(route('projects.deployments.log', [$otherProject, $deployment]))
                ->assertNotFound();
        } finally {
            File::delete($logPath);
        }
    }

    public function test_app_log_tails_last_lines_for_owner_only(): void
    {
        $root = storage_path('framework/testing/paas-applog-'.uniqid());
        config(['paas.tenant_root' => $root]);
        $logDir = $root.'/tenants/'.$this->project->id.'/shared/storage/logs';
        File::ensureDirectoryExists($logDir);
        $lines = [];
        for ($i = 1; $i <= 250; $i++) {
            $lines[] = "line-{$i}";
        }
        File::put($logDir.'/laravel.log', implode("\n", $lines)."\n");

        try {
            $resp = $this->actingAs($this->owner)
                ->get(route('projects.app-log', $this->project))
                ->assertOk();
            $body = $resp->getContent();
            $this->assertStringContainsString('line-250', $body);
            $this->assertStringNotContainsString("line-1\n", $body);

            $other = User::factory()->create();
            $this->actingAs($other)
                ->get(route('projects.app-log', $this->project))
                ->assertForbidden();
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_rollback_endpoint_restores_target_release(): void
    {
        $root = storage_path('framework/testing/paas-rollback-'.uniqid());
        config(['paas.tenant_root' => $root]);
        $tenantDir = $root.'/tenants/'.$this->project->id;
        $release = $tenantDir.'/releases/20260101000000';
        File::ensureDirectoryExists($release.'/public');
        File::put($release.'/public/index.php', '<?php echo "x";');
        File::ensureDirectoryExists($tenantDir.'/shared');
        symlink($release, $tenantDir.'/current');

        $target = Deployment::create([
            'project_id' => $this->project->id,
            'triggered_by' => 'manual',
            'status' => 'success',
            'release_path' => $release,
        ]);

        $caddy = Mockery::mock(CaddyRouteManager::class);
        $this->app->instance(CaddyRouteManager::class, $caddy);
        $this->docker->shouldReceive('removeContainer')->once();
        $this->docker->shouldReceive('createNetwork')->once()->andReturn('net1');
        $this->docker->shouldReceive('buildTenantSpec')->once()->andReturn(['Image' => 'gilanglab/laravel-tenant:8.3']);
        $this->docker->shouldReceive('createContainer')->once()->andReturn('cidR');
        $this->docker->shouldReceive('startContainer')->once();
        $caddy->shouldReceive('registerTenantRoute')->once();

        try {
            $this->actingAs($this->owner)
                ->post(route('projects.rollback', [$this->project, $target]))
                ->assertRedirect();

            $this->assertSame($release, readlink($tenantDir.'/current'));
            $this->assertDatabaseHas('deployments', [
                'project_id' => $this->project->id,
                'triggered_by' => 'rollback',
                'status' => 'success',
            ]);
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_other_user_cannot_access_stats_or_control(): void
    {
        $other = User::factory()->create();

        $this->actingAs($other)
            ->getJson(route('projects.stats', $this->project))
            ->assertForbidden();

        $this->actingAs($other)
            ->post(route('projects.stop', $this->project))
            ->assertForbidden();
    }
}

<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Docker\DockerProxyClient;
use App\Services\Docker\Exceptions\DockerProxyException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class AdminMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private MockInterface $docker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => 'admin'])->save();

        $this->docker = Mockery::mock(DockerProxyClient::class);
        $this->app->instance(DockerProxyClient::class, $this->docker);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Mockery::close();
    }

    public function test_data_endpoint_returns_containers_server_and_audit_for_admin(): void
    {
        $this->docker->shouldReceive('listContainers')->once()->andReturn([
            [
                'Names' => ['/paas_portal'],
                'Image' => 'gilanglab/portal:8.3',
                'State' => 'running',
                'Status' => 'Up 2 hours (healthy)',
            ],
            [
                'Names' => ['/tenant_1_app'],
                'Image' => 'gilanglab/laravel-tenant:8.3',
                'State' => 'exited',
                'Status' => 'Exited (0) 3 days ago',
            ],
        ]);
        $this->docker->shouldReceive('containerStats')->once()
            ->with('paas_portal')
            ->andReturn(['memory_stats' => ['usage' => 42 * 1024 * 1024, 'limit' => 160 * 1024 * 1024]]);

        AuditLog::create([
            'user_id' => $this->admin->id,
            'action' => 'project.created',
        ]);

        $this->actingAs($this->admin)
            ->getJson(route('admin.monitoring.data'))
            ->assertOk()
            ->assertJsonPath('containers.0.name', 'paas_portal')
            ->assertJsonPath('containers.0.state', 'running')
            ->assertJsonPath('containers.0.memory_used_bytes', 42 * 1024 * 1024)
            ->assertJsonPath('containers.1.memory_used_bytes', null)
            ->assertJsonPath('audit_logs.0.action', 'project.created')
            ->assertJsonPath('audit_logs.0.actor', $this->admin->email);
    }

    public function test_server_stats_shape_from_real_proc_and_df(): void
    {
        $this->docker->shouldReceive('listContainers')->once()->andReturn([]);

        $response = $this->actingAs($this->admin)
            ->getJson(route('admin.monitoring.data'))
            ->assertOk();

        $this->assertGreaterThan(0, $response->json('server.memory_total_kb'));
        $this->assertArrayHasKey('swap_total_kb', $response->json('server'));
        $this->assertArrayHasKey('disk', $response->json('server'));
        $this->assertGreaterThan(0, $response->json('server.uptime_seconds'));
    }

    public function test_docker_failure_yields_empty_containers_but_ok_response(): void
    {
        $this->docker->shouldReceive('listContainers')->once()
            ->andThrow(new DockerProxyException('proxy down', 500));

        $this->actingAs($this->admin)
            ->getJson(route('admin.monitoring.data'))
            ->assertOk()
            ->assertJsonPath('containers', []);
    }

    public function test_client_is_forbidden(): void
    {
        $client = User::factory()->create();

        $this->actingAs($client)
            ->get(route('admin.monitoring'))
            ->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.monitoring'))
            ->assertRedirect(route('login'));
    }

    public function test_monitoring_page_renders_for_admin(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.monitoring'))
            ->assertOk()
            ->assertSee('Monitoring Server');
    }
}

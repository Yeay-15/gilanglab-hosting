<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use App\Services\Backup\R2BackupService;
use App\Services\Caddy\CaddyRouteManager;
use App\Services\Docker\DockerProxyClient;
use App\Services\Docker\Exceptions\DockerProxyException;
use App\Services\FileManager\FileManagerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class FileManagerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Project $project;

    private MockInterface $docker;

    private MockInterface $caddy;

    private FileManagerService $service;

    private string $tenantRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantRoot = storage_path('framework/testing/paas-fm-'.uniqid());
        config(['paas.tenant_root' => $this->tenantRoot]);
        File::ensureDirectoryExists($this->tenantRoot.'/tenants/1/shared/storage/app');
        File::put($this->tenantRoot.'/tenants/1/shared/storage/app/halo.txt', 'halo');

        $this->owner = User::factory()->create();
        $this->project = Project::create([
            'user_id' => $this->owner->id, 'name' => 'Toko Uji', 'slug' => 'toko-uji',
            'php_version' => '8.3', 'git_repo_url' => 'https://github.com/example/toko.git',
            'git_branch' => 'main', 'container_name' => 'tenant_1_app',
            'network_name' => 'tenant_1_net', 'db_name' => 'tenant_1_abcd', 'db_user' => 'u_1_abcd',
        ]);

        $this->docker = Mockery::mock(DockerProxyClient::class);
        $this->caddy = Mockery::mock(CaddyRouteManager::class);
        $this->service = new FileManagerService($this->docker, $this->caddy);
        $this->app->instance(FileManagerService::class, $this->service);
        $this->app->instance(DockerProxyClient::class, $this->docker);
        $this->app->instance(CaddyRouteManager::class, $this->caddy);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tenantRoot);
        parent::tearDown();
        Mockery::close();
    }

    public function test_ensure_running_starts_container_and_registers_route_when_missing(): void
    {
        $this->docker->shouldReceive('inspectContainer')->once()
            ->andThrow(new DockerProxyException('no such container', 404));
        $this->docker->shouldReceive('createNetwork')
            ->once()
            ->with('tenant_1_net', Mockery::pattern('#^10\.77\.128\.\d+/28$#'))
            ->andReturn('net1');
        $this->docker->shouldReceive('startLongRunning')
            ->once()
            ->with(
                'files_1',
                Mockery::on(fn ($p) => ($p['Image'] ?? '') === 'filebrowser/filebrowser:latest'
                    && str_contains($p['HostConfig']['Binds'][0] ?? '', '/tenants/1/shared/storage/app:/srv:rw')
                    && in_array('--noauth', $p['Cmd'] ?? [], true)),
                1,
            )
            ->andReturn('cid1');
        $this->caddy->shouldReceive('attachCaddyToTenantNetwork')->once();
        $this->caddy->shouldReceive('registerCustomDomainRoute')
            ->once()
            ->with('fm-toko-uji.gilanglab.web.id', 'files_1:8080');

        $host = $this->service->ensureRunning($this->project);

        $this->assertSame('fm-toko-uji.gilanglab.web.id', $host);
        $this->assertNotNull(Cache::get('filemanager:last:1'));
    }

    public function test_ensure_running_reuses_running_container(): void
    {
        $this->docker->shouldReceive('inspectContainer')->once()
            ->andReturn(['State' => ['Running' => true]]);
        $this->docker->shouldNotReceive('startLongRunning');
        $this->docker->shouldNotReceive('createNetwork');

        $this->service->ensureRunning($this->project);

        $this->assertNotNull(Cache::get('filemanager:last:1'));
    }

    public function test_stop_removes_route_and_container(): void
    {
        Cache::put('filemanager:last:1', now()->toIso8601String(), 3600);
        $this->caddy->shouldReceive('removeHostRoute')->once()->with('fm-toko-uji.gilanglab.web.id');
        $this->docker->shouldReceive('removeContainer')->once()->with('files_1', true);

        $this->service->stop($this->project);

        $this->assertNull(Cache::get('filemanager:last:1'));
    }

    public function test_cleanup_idle_stops_only_expired_filemanager(): void
    {
        Cache::put('filemanager:last:1', now()->subMinutes(16)->toIso8601String(), 3600);

        $this->caddy->shouldReceive('removeHostRoute')->once();
        $this->docker->shouldReceive('removeContainer')->once();

        $this->assertSame(1, $this->service->cleanupIdle());
        $this->assertNull(Cache::get('filemanager:last:1'));
    }

    public function test_http_filemanager_redirects_away_and_stop_endpoint_works(): void
    {
        $this->docker->shouldReceive('inspectContainer')->once()
            ->andReturn(['State' => ['Running' => true]]);

        $this->actingAs($this->owner)
            ->get(route('projects.filemanager', $this->project))
            ->assertRedirect('https://fm-toko-uji.gilanglab.web.id');

        $this->caddy->shouldReceive('removeHostRoute')->once();
        $this->docker->shouldReceive('removeContainer')->once();

        $this->actingAs($this->owner)
            ->post(route('projects.filemanager.stop', $this->project))
            ->assertRedirect();
    }

    public function test_export_db_downloads_gzip_dump(): void
    {
        $fake = new class extends R2BackupService
        {
            protected function dumpToGzip(Project $project, string $destGz): void
            {
                file_put_contents($destGz, gzencode("-- dump export {$project->db_name}\n"));
            }
        };
        $this->app->instance(R2BackupService::class, $fake);

        $response = $this->actingAs($this->owner)
            ->post(route('projects.export-db', $this->project));

        $response->assertOk();
        $this->assertStringContainsString('toko-uji-', $response->headers->get('Content-Disposition') ?? '');
        $this->assertStringContainsString('.sql.gz', $response->headers->get('Content-Disposition') ?? '');

        $path = $fake->exportToTemp($this->project);
        $this->assertStringContainsString('dump export', gzdecode((string) file_get_contents($path)));
        File::delete($path);
    }

    public function test_other_user_cannot_open_filemanager_or_export(): void
    {
        $other = User::factory()->create();

        $this->actingAs($other)
            ->get(route('projects.filemanager', $this->project))
            ->assertForbidden();

        $this->actingAs($other)
            ->post(route('projects.export-db', $this->project))
            ->assertForbidden();
    }
}

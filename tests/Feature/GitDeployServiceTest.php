<?php

namespace Tests\Feature;

use App\Jobs\DeployProjectJob;
use App\Models\Plan;
use App\Models\Project;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Caddy\CaddyRouteManager;
use App\Services\Deploy\DeployKeyGenerator;
use App\Services\Deploy\GitDeployService;
use App\Services\Docker\DockerProxyClient;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Mockery;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class GitDeployServiceTest extends TestCase
{
    use RefreshDatabase;

    private string $tenantRoot;

    private string $bareRepo;

    private Project $project;

    /** @var list<string> */
    private array $fixturePaths = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlanSeeder::class);

        $suffix = uniqid();
        $this->tenantRoot = storage_path('framework/testing/paas-'.$suffix);
        $this->bareRepo = $this->makeFixtureRepo($suffix, withArtisan: true);

        config(['paas.tenant_root' => $this->tenantRoot]);
        config(['paas.caddy_http_url' => 'http://caddy:8088']);

        $user = User::factory()->create();
        $plan = Plan::where('slug', 'starter')->first();
        $subscription = Subscription::create([
            'user_id' => $user->id, 'plan_id' => $plan->id, 'status' => 'active',
            'started_at' => now(), 'expires_at' => now()->addMonth(),
        ]);

        $this->project = Project::create([
            'user_id' => $user->id,
            'subscription_id' => $subscription->id,
            'name' => 'Toko Uji',
            'slug' => 'toko-uji',
            'php_version' => '8.3',
            'git_repo_url' => $this->bareRepo,
            'git_branch' => 'main',
            'container_name' => 'tenant_tmp_x',
            'network_name' => 'tenant_tmp_x',
            'db_name' => 'tenant_0_abcd',
            'db_user' => 'u_0_abcd',
            'env_encrypted' => ['APP_NAME' => 'Toko Uji', 'APP_KEY' => 'base64:abc'],
        ]);
        $this->project->update([
            'container_name' => 'tenant_'.$this->project->id.'_app',
            'network_name' => 'tenant_'.$this->project->id.'_net',
            'db_name' => 'tenant_'.$this->project->id.'_abcd',
            'db_user' => 'u_'.$this->project->id.'_abcd',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tenantRoot);
        // Hapus hanya direktori fixture yang dibuat test ini,
        // JANGAN dirname() karena menyapu .gitignore placeholder testing/.
        foreach ($this->fixturePaths as $path) {
            File::deleteDirectory($path);
        }
        // Rollback transaksi RefreshDatabase dulu agar kegagalan mock di
        // satu test tidak meracuni test berikutnya.
        parent::tearDown();
        Mockery::close();
    }

    private function makeFixtureRepo(string $suffix, bool $withArtisan, bool $withNodeBuild = false): string
    {
        $src = storage_path('framework/testing/fixture-src-'.$suffix);
        $bare = storage_path('framework/testing/fixture-'.$suffix.'.git');
        $this->fixturePaths[] = $src;
        $this->fixturePaths[] = $bare;
        File::ensureDirectoryExists($src.'/public');
        File::put($src.'/composer.json', json_encode(['name' => 'test/app', 'require' => new \stdClass]));
        File::put($src.'/public/index.php', '<?php echo json_encode(["ok"=>true]);');
        if ($withArtisan) {
            File::put($src.'/artisan', "#!/usr/bin/env php\n<?php // stub\n");
        }
        if ($withNodeBuild) {
            File::put($src.'/package.json', json_encode([
                'name' => 'fixture-app',
                'scripts' => ['build' => 'node build.mjs'],
            ]));
            File::put($src.'/build.mjs', 'import {mkdirSync, writeFileSync} from "fs"; mkdirSync("public/build", {recursive:true}); writeFileSync("public/build/manifest.json", "{}");');
        }

        foreach ([
            ['git', 'init', '-b', 'main', $src],
            ['git', '-C', $src, 'config', 'user.email', 'test@example.com'],
            ['git', '-C', $src, 'config', 'user.name', 'Test'],
            ['git', '-C', $src, 'add', '-A'],
            ['git', '-C', $src, 'commit', '-m', 'fixture'],
            ['git', 'clone', '--bare', $src, $bare],
        ] as $cmd) {
            $p = new Process($cmd, null, null, null, 60);
            $p->run();
            $this->assertTrue($p->isSuccessful(), implode(' ', $cmd).': '.$p->getErrorOutput());
        }

        return $bare;
    }

    private function serviceWithMocks(): array
    {
        $docker = Mockery::mock(DockerProxyClient::class);
        $caddy = Mockery::mock(CaddyRouteManager::class);
        $this->app->instance(DockerProxyClient::class, $docker);
        $this->app->instance(CaddyRouteManager::class, $caddy);

        return [$docker, $caddy, app(GitDeployService::class)];
    }

    private function expectSuccessfulBuilders($docker): void
    {
        $docker->shouldReceive('runEphemeral')
            ->once()
            ->with(Mockery::pattern('/composer/'), Mockery::on(fn ($p) => ($p['Image'] ?? '') === 'composer:2'
                && str_contains(implode(' ', (array) ($p['Cmd'] ?? [])), '--safe.directory /app')
                && str_contains(implode(' ', (array) ($p['Cmd'] ?? [])), '--ignore-platform-req=ext-gd')), Mockery::type('int'))
            ->andReturn(['exit_code' => 0, 'logs' => 'composer ok', 'container_id' => 'b1']);
        $docker->shouldReceive('runEphemeral')
            ->once()
            ->with(Mockery::pattern('/artisan/'), Mockery::on(fn ($p) => ($p['Image'] ?? '') === 'gilanglab/laravel-tenant:8.3'), Mockery::type('int'))
            ->andReturn(['exit_code' => 0, 'logs' => 'artisan ok', 'container_id' => 'b2']);
    }

    public function test_deploy_success_switches_current_and_links_shared(): void
    {
        [$docker, $caddy, $service] = $this->serviceWithMocks();
        $this->expectSuccessfulBuilders($docker);

        $docker->shouldReceive('removeContainer')->once();
        $docker->shouldReceive('createNetwork')->once()->andReturn('net1');
        $docker->shouldReceive('buildTenantSpec')->once()->andReturn(['Image' => 'gilanglab/laravel-tenant:8.3']);
        $docker->shouldReceive('createContainer')->once()->andReturn('cid1');
        $docker->shouldReceive('startContainer')->once()->with('cid1');
        $caddy->shouldReceive('registerTenantRoute')->once();

        Http::fake(['caddy:8088/*' => Http::response('ok', 200)]);

        $deployment = $service->deploy($this->project->fresh());

        $this->assertSame('success', $deployment->status);
        $this->assertNotNull($deployment->commit_sha);
        $this->assertSame(40, strlen($deployment->commit_sha));

        $tenantDir = $this->tenantRoot.'/tenants/'.$this->project->id;
        $this->assertDirectoryExists($tenantDir.'/releases');
        $this->assertTrue(is_link($tenantDir.'/current'));
        $this->assertDirectoryExists($tenantDir.'/current/public');
        $this->assertDirectoryExists($tenantDir.'/shared/storage/framework/views');
        $this->assertFileExists($tenantDir.'/current/.env', 'Placeholder .env harus ada sebagai mountpoint bind');
        $this->assertStringContainsString('DB_DATABASE=tenant_'.$this->project->id.'_abcd', File::get($tenantDir.'/shared/.env'));
        $this->assertStringContainsString('Deploy sukses', File::get($deployment->log_path));

        $this->assertSame('running', $this->project->fresh()->status);
        $this->assertDatabaseHas('project_domains', ['project_id' => $this->project->id, 'status' => 'active']);
    }

    public function test_deploy_fails_fast_when_repo_is_not_laravel_app(): void
    {
        $this->project->update(['git_repo_url' => $this->makeFixtureRepo(uniqid(), withArtisan: false)]);

        [$docker, $caddy, $service] = $this->serviceWithMocks();
        $docker->shouldNotReceive('runEphemeral');
        $caddy->shouldNotReceive('registerTenantRoute');
        Http::fake(['caddy:8088/*' => Http::response('ok', 200)]);

        $deployment = $service->deploy($this->project->fresh());

        $this->assertSame('failed', $deployment->status);
        $this->assertSame('failed', $this->project->fresh()->status);
        $this->assertStringContainsString('bukan aplikasi Laravel', File::get($deployment->log_path));
        $this->assertFalse(is_link($this->tenantRoot.'/tenants/'.$this->project->id.'/current'));
    }

    public function test_health_check_failure_rolls_back_current_symlink(): void
    {
        // Rilis lama yang sudah aktif sebelum deploy gagal ini.
        $tenantDir = $this->tenantRoot.'/tenants/'.$this->project->id;
        $oldRelease = $tenantDir.'/releases/20260101000000';
        File::ensureDirectoryExists($oldRelease.'/public');
        File::put($oldRelease.'/public/index.php', '<?php echo "old";');
        File::ensureDirectoryExists($tenantDir.'/shared');
        symlink($oldRelease, $tenantDir.'/current');

        [$docker, $caddy, $service] = $this->serviceWithMocks();
        $this->expectSuccessfulBuilders($docker);

        // Deploy pertama (gagal di health check) + rollback sama-sama
        // me-recreate container: remove/create/start masing-masing 2x.
        $docker->shouldReceive('removeContainer')->twice();
        $docker->shouldReceive('createNetwork')->twice()->andReturn('net1');
        $docker->shouldReceive('buildTenantSpec')->twice()->andReturn(['Image' => 'gilanglab/laravel-tenant:8.3']);
        $docker->shouldReceive('createContainer')->twice()->andReturn('cidX');
        $docker->shouldReceive('startContainer')->twice();
        $caddy->shouldReceive('registerTenantRoute')->twice();

        Http::fake(['caddy:8088/*' => Http::response('down', 500)]);

        $deployment = $service->deploy($this->project->fresh());

        $this->assertSame('failed', $deployment->status);
        $this->assertSame($oldRelease, readlink($tenantDir.'/current'), 'current harus kembali ke rilis lama');
        $this->assertStringContainsString('Rollback', File::get($deployment->log_path));
    }

    public function test_private_project_deploy_removes_temp_ssh_key_after_clone(): void
    {
        $keys = app(DeployKeyGenerator::class)->generate('toko-uji@gilanglab');
        $this->project->update([
            'is_private_repo' => true,
            'deploy_key_public' => $keys['public'],
            'deploy_key_private_encrypted' => $keys['private'],
        ]);

        [$docker, $caddy, $service] = $this->serviceWithMocks();
        $this->expectSuccessfulBuilders($docker);
        $docker->shouldReceive('removeContainer')->once();
        $docker->shouldReceive('createNetwork')->once()->andReturn('net1');
        $docker->shouldReceive('buildTenantSpec')->once()->andReturn(['Image' => 'gilanglab/laravel-tenant:8.3']);
        $docker->shouldReceive('createContainer')->once()->andReturn('cid1');
        $docker->shouldReceive('startContainer')->once();
        $caddy->shouldReceive('registerTenantRoute')->once();
        Http::fake(['caddy:8088/*' => Http::response('ok', 200)]);

        $before = glob(sys_get_temp_dir().'/gilanglab-deploy-*') ?: [];
        $deployment = $service->deploy($this->project->fresh());
        $after = glob(sys_get_temp_dir().'/gilanglab-deploy-*') ?: [];

        $this->assertSame('success', $deployment->status);
        $this->assertSame(count($before), count($after), 'File deploy key sementara harus dihapus setelah clone.');
    }

    public function test_node_fallback_builds_when_manifest_missing(): void
    {
        $this->project->update(['git_repo_url' => $this->makeFixtureRepo(uniqid(), withArtisan: true, withNodeBuild: true)]);

        [$docker, $caddy, $service] = $this->serviceWithMocks();
        $docker->shouldReceive('runEphemeral')
            ->once()
            ->with(Mockery::pattern('/composer/'), Mockery::on(fn ($p) => ($p['Image'] ?? '') === 'composer:2'), Mockery::type('int'))
            ->andReturn(['exit_code' => 0, 'logs' => 'composer ok', 'container_id' => 'b1']);
        $docker->shouldReceive('runEphemeral')
            ->once()
            ->with(Mockery::pattern('/node/'), Mockery::on(fn ($p) => ($p['Image'] ?? '') === 'node:22-alpine'), Mockery::type('int'))
            ->andReturnUsing(function ($name, $payload) {
                // Tirukan build.mjs: manifest ditulis ke bind /app.
                $source = explode(':', $payload['HostConfig']['Binds'][0], 2)[0];
                File::ensureDirectoryExists($source.'/public/build');
                File::put($source.'/public/build/manifest.json', '{}');

                return ['exit_code' => 0, 'logs' => 'node ok', 'container_id' => 'b2'];
            });
        $docker->shouldReceive('runEphemeral')
            ->once()
            ->with(Mockery::pattern('/artisan/'), Mockery::on(fn ($p) => ($p['Image'] ?? '') === 'gilanglab/laravel-tenant:8.3'), Mockery::type('int'))
            ->andReturn(['exit_code' => 0, 'logs' => 'artisan ok', 'container_id' => 'b3']);
        $docker->shouldReceive('removeContainer')->once();
        $docker->shouldReceive('createNetwork')->once()->andReturn('net1');
        $docker->shouldReceive('buildTenantSpec')->once()->andReturn(['Image' => 'gilanglab/laravel-tenant:8.3']);
        $docker->shouldReceive('createContainer')->once()->andReturn('cid1');
        $docker->shouldReceive('startContainer')->once();
        $caddy->shouldReceive('registerTenantRoute')->once();
        Http::fake(['caddy:8088/*' => Http::response('ok', 200)]);

        $deployment = $service->deploy($this->project->fresh());

        $this->assertSame('success', $deployment->status);
        $this->assertFileExists($deployment->release_path.'/public/build/manifest.json');
    }

    public function test_rollback_switches_current_and_recreates_container(): void
    {
        $tenantDir = $this->tenantRoot.'/tenants/'.$this->project->id;
        $oldRelease = $tenantDir.'/releases/20260101000000';
        File::ensureDirectoryExists($oldRelease.'/public');
        File::put($oldRelease.'/public/index.php', '<?php echo "old";');
        File::ensureDirectoryExists($tenantDir.'/shared');
        symlink($oldRelease, $tenantDir.'/current');

        $target = $this->project->deployments()->create([
            'triggered_by' => 'manual',
            'status' => 'success',
            'commit_sha' => 'abc123',
            'release_path' => $oldRelease,
        ]);

        // Compiled view dari rilis lain di shared storage harus dibersihkan
        // saat rollback agar tidak menyajikan view basi.
        $viewsDir = $tenantDir.'/shared/storage/framework/views';
        File::ensureDirectoryExists($viewsDir);
        File::put($viewsDir.'/stale.php', 'compiled-lama');

        [$docker, $caddy, $service] = $this->serviceWithMocks();
        $docker->shouldReceive('removeContainer')->once();
        $docker->shouldReceive('createNetwork')->once()->andReturn('net1');
        $docker->shouldReceive('buildTenantSpec')->once()->andReturn(['Image' => 'gilanglab/laravel-tenant:8.3']);
        $docker->shouldReceive('createContainer')->once()->andReturn('cidR');
        $docker->shouldReceive('startContainer')->once()->with('cidR');
        $caddy->shouldReceive('registerTenantRoute')->once();

        $rollback = $service->rollbackTo($this->project->fresh(), $target);

        $this->assertSame('rollback', $rollback->triggered_by);
        $this->assertSame('success', $rollback->status);
        $this->assertSame('abc123', $rollback->commit_sha);
        $this->assertSame($oldRelease, readlink($tenantDir.'/current'));
        $this->assertSame($rollback->id, $this->project->fresh()->active_release_id);
        $this->assertFileDoesNotExist($viewsDir.'/stale.php');
    }

    public function test_job_dispatch_sync_runs_service_once(): void
    {
        $service = Mockery::mock(GitDeployService::class);
        $service->shouldReceive('deploy')->once()
            ->with(Mockery::on(fn (Project $p) => $p->id === $this->project->id), 'manual');
        $this->app->instance(GitDeployService::class, $service);

        dispatch_sync(new DeployProjectJob($this->project->id));

        $this->addToAssertionCount(1);
    }
}

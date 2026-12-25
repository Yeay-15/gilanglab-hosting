<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\Project;
use App\Models\User;
use App\Services\Backup\R2BackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class R2BackupServiceTest extends TestCase
{
    use RefreshDatabase;

    private string $tenantRoot;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantRoot = storage_path('framework/testing/paas-backup-'.uniqid());
        config(['paas.tenant_root' => $this->tenantRoot]);
        config(['paas.backup_retention_days' => 14]);
        config([
            'paas.r2.account_id' => '',
            'paas.r2.access_key_id' => '',
            'paas.r2.secret_access_key' => '',
            'paas.r2.bucket' => 'gilanglab-backups',
            'paas.telegram.bot_token' => '',
            'paas.telegram.chat_id' => '',
        ]);

        $user = User::factory()->create();
        $this->project = Project::create([
            'user_id' => $user->id, 'name' => 'Toko Uji', 'slug' => 'toko-uji',
            'php_version' => '8.3', 'git_repo_url' => 'https://github.com/example/toko.git',
            'git_branch' => 'main', 'container_name' => 'tenant_1_app',
            'network_name' => 'tenant_1_net', 'db_name' => 'tenant_1_abcd', 'db_user' => 'u_1_abcd',
            'db_password_encrypted' => 'password-db-tenant',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tenantRoot);
        parent::tearDown();
    }

    private function fakeService(): R2BackupService
    {
        return new class extends R2BackupService
        {
            protected function dumpToGzip(Project $project, string $destGz): void
            {
                file_put_contents($destGz, gzencode("-- dump palsu {$project->db_name}\n"));
            }
        };
    }

    public function test_backup_without_r2_config_saves_locally(): void
    {
        $backup = $this->fakeService()->backupProject($this->project);

        $this->assertSame('success', $backup->status);
        $this->assertSame('local', $backup->storage_driver);
        $this->assertGreaterThan(0, $backup->size_bytes);

        $path = $this->tenantRoot.'/'.$backup->object_key;
        $this->assertFileExists($path);
        $this->assertStringStartsWith("\x1f\x8b", (string) file_get_contents($path));
    }

    public function test_backup_uploads_to_r2_with_signed_request_when_configured(): void
    {
        config([
            'paas.r2.account_id' => 'acc123',
            'paas.r2.access_key_id' => 'AKIDEXAMPLE',
            'paas.r2.secret_access_key' => 'secret-example',
        ]);
        Http::fake(['acc123.r2.cloudflarestorage.com/*' => Http::response('', 200)]);

        $backup = $this->fakeService()->backupProject($this->project);

        $this->assertSame('r2', $backup->storage_driver);
        $this->assertMatchesRegularExpression('#^backups/toko-uji/\d+\.sql\.gz$#', $backup->object_key);

        Http::assertSent(function (Request $request) {
            return $request->method() === 'PUT'
                && str_contains($request->url(), 'acc123.r2.cloudflarestorage.com/gilanglab-backups/backups/toko-uji/')
                && str_contains($request->header('Authorization')[0] ?? '', 'Credential=AKIDEXAMPLE/')
                && str_contains($request->header('Authorization')[0] ?? '', 'SignedHeaders=host;x-amz-content-sha256;x-amz-date')
                && ($request->header('X-Amz-Content-Sha256')[0] ?? '') !== '';
        });
    }

    public function test_r2_upload_failure_falls_back_to_local(): void
    {
        config([
            'paas.r2.account_id' => 'acc123',
            'paas.r2.access_key_id' => 'AKIDEXAMPLE',
            'paas.r2.secret_access_key' => 'secret-example',
        ]);
        Http::fake([
            'acc123.r2.cloudflarestorage.com/*' => Http::response(['message' => 'boom'], 500),
            'api.telegram.org/*' => Http::response(['ok' => true]),
        ]);
        config(['paas.telegram.bot_token' => 'tok', 'paas.telegram.chat_id' => '42']);

        $backup = $this->fakeService()->backupProject($this->project);

        $this->assertSame('local', $backup->storage_driver);
        $this->assertSame('success', $backup->status);
        $this->assertFileExists($this->tenantRoot.'/'.$backup->object_key);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'api.telegram.org/bottok/sendMessage'));
    }

    public function test_prune_expired_deletes_old_local_backups(): void
    {
        $service = $this->fakeService();
        $old = $service->backupProject($this->project);
        $oldPath = $this->tenantRoot.'/'.$old->object_key;
        $this->assertFileExists($oldPath);

        $old->forceFill(['created_at' => now()->subDays(20)])->save();

        $this->assertSame(1, $service->pruneExpired());
        $this->assertFileDoesNotExist($oldPath);
        $this->assertSame(0, Backup::count());
    }

    public function test_daily_command_backs_up_all_projects(): void
    {
        $this->app->instance(R2BackupService::class, $this->fakeService());

        $this->artisan('paas:backup-daily')->assertSuccessful();

        $this->assertDatabaseHas('backups', [
            'project_id' => $this->project->id,
            'status' => 'success',
            'storage_driver' => 'local',
        ]);
    }
}

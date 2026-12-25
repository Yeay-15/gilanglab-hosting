<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class TrackDiskUsageTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_updates_disk_used_mb_from_tenant_directory(): void
    {
        $root = storage_path('framework/testing/paas-disk-'.uniqid());
        config(['paas.tenant_root' => $root]);

        $user = User::factory()->create();
        $withDir = Project::create([
            'user_id' => $user->id, 'name' => 'Ada', 'slug' => 'ada-dir',
            'php_version' => '8.3', 'git_repo_url' => 'https://github.com/example/a.git',
            'git_branch' => 'main', 'container_name' => 'tenant_1_app',
            'network_name' => 'tenant_1_net', 'db_name' => 'tenant_1_abcd', 'db_user' => 'u_1_abcd',
        ]);
        $withoutDir = Project::create([
            'user_id' => $user->id, 'name' => 'Tanpa', 'slug' => 'tanpa-dir',
            'php_version' => '8.3', 'git_repo_url' => 'https://github.com/example/b.git',
            'git_branch' => 'main', 'container_name' => 'tenant_2_app',
            'network_name' => 'tenant_2_net', 'db_name' => 'tenant_2_abcd', 'db_user' => 'u_2_abcd',
        ]);

        $dir = $root.'/tenants/'.$withDir->id.'/shared/storage';
        File::ensureDirectoryExists($dir);
        File::put($dir.'/big.bin', str_repeat('x', (int) (1.6 * 1024 * 1024)));

        try {
            $this->artisan('paas:track-disk-usage')->assertSuccessful();

            $used = $withDir->fresh()->disk_used_mb;
            $this->assertGreaterThanOrEqual(1, $used);
            $this->assertLessThan(5, $used);
            $this->assertSame(0, $withoutDir->fresh()->disk_used_mb);
        } finally {
            File::deleteDirectory($root);
        }
    }
}

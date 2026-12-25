<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Project;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Database\TenantDatabaseProvisioner;
use App\Services\Deploy\DeployKeyGenerator;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class DeployKeyTest extends TestCase
{
    use RefreshDatabase;

    public function test_generator_creates_ed25519_keypair_and_cleans_temp_files(): void
    {
        $before = glob(sys_get_temp_dir().'/gilanglab-keys-*') ?: [];

        $keys = app(DeployKeyGenerator::class)->generate('toko-uji@gilanglab');

        $this->assertStringStartsWith('ssh-ed25519 ', $keys['public']);
        $this->assertStringContainsString('toko-uji@gilanglab', $keys['public']);
        $this->assertStringContainsString('BEGIN OPENSSH PRIVATE KEY', $keys['private']);

        $after = glob(sys_get_temp_dir().'/gilanglab-keys-*') ?: [];
        $this->assertSame(count($before), count($after), 'Direktori temp deploy key harus dibersihkan.');
    }

    public function test_store_private_project_generates_and_encrypts_deploy_key(): void
    {
        $this->seed(PlanSeeder::class);

        $user = User::factory()->create();
        $plan = Plan::where('slug', 'starter')->first();
        Subscription::create([
            'user_id' => $user->id, 'plan_id' => $plan->id, 'status' => 'active',
            'started_at' => now(), 'expires_at' => now()->addMonth(),
        ]);

        $provisioner = Mockery::mock(TenantDatabaseProvisioner::class);
        $provisioner->shouldReceive('provision')->once();
        $this->app->instance(TenantDatabaseProvisioner::class, $provisioner);

        $this->actingAs($user)->post(route('projects.store'), [
            'name' => 'Repo Private',
            'slug' => 'repo-private',
            'php_version' => '8.3',
            'git_repo_url' => 'git@github.com:example/repo-private.git',
            'git_branch' => 'main',
        ])->assertRedirect();

        $project = Project::where('slug', 'repo-private')->firstOrFail();
        $this->assertTrue($project->is_private_repo);
        $this->assertStringStartsWith('ssh-ed25519 ', $project->deploy_key_public);
        $this->assertStringContainsString('BEGIN OPENSSH PRIVATE KEY', $project->deploy_key_private_encrypted);

        $raw = DB::table('projects')->where('id', $project->id)->first();
        $this->assertStringNotContainsString('BEGIN OPENSSH', $raw->deploy_key_private_encrypted);
    }

    public function test_generate_deploy_key_endpoint_and_isolation(): void
    {
        $owner = User::factory()->create();
        $project = Project::create([
            'user_id' => $owner->id,
            'name' => 'Publik', 'slug' => 'publik',
            'php_version' => '8.3',
            'git_repo_url' => 'https://github.com/example/publik.git',
            'git_branch' => 'main',
            'container_name' => 'tenant_1_app', 'network_name' => 'tenant_1_net',
            'db_name' => 'tenant_1_abcd', 'db_user' => 'u_1_abcd',
        ]);

        $this->actingAs($owner)
            ->post(route('projects.deploy-key', $project))
            ->assertRedirect();

        $fresh = $project->fresh();
        $this->assertStringStartsWith('ssh-ed25519 ', $fresh->deploy_key_public);
        $this->assertTrue($fresh->is_private_repo);

        $other = User::factory()->create();
        $this->actingAs($other)
            ->post(route('projects.deploy-key', $project))
            ->assertForbidden();
    }
}

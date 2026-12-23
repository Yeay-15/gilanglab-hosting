<?php

namespace Tests\Feature;

use App\Http\Requests\StoreProjectRequest;
use App\Models\Plan;
use App\Models\Project;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Database\TenantDatabaseProvisioner;
use App\Services\Environment\TenantEnvFactory;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class ProjectProvisioningTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private Subscription $subscription;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlanSeeder::class);
        $this->client = User::factory()->create();
        $plan = Plan::where('slug', 'starter')->first();
        $this->subscription = Subscription::create([
            'user_id' => $this->client->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'started_at' => now(),
            'expires_at' => now()->addMonth(),
        ]);
    }

    private function fakeProvisioner(): MockInterface
    {
        $mock = Mockery::mock(TenantDatabaseProvisioner::class);
        $this->app->instance(TenantDatabaseProvisioner::class, $mock);

        return $mock;
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Toko Uji',
            'slug' => 'toko-uji',
            'php_version' => '8.3',
            'git_repo_url' => 'https://github.com/example/toko-uji.git',
            'git_branch' => 'main',
        ], $overrides);
    }

    public function test_store_requires_active_subscription(): void
    {
        $this->subscription->update(['status' => 'suspended']);
        $this->fakeProvisioner()->shouldNotReceive('provision');

        $this->actingAs($this->client)
            ->post(route('projects.store'), $this->validPayload())
            ->assertRedirect(route('plans.index'));

        $this->assertSame(0, Project::count());
    }

    public function test_store_provisions_project_env_and_subdomain(): void
    {
        $this->fakeProvisioner()
            ->shouldReceive('provision')
            ->once()
            ->with(Mockery::on(fn (Project $p) => (bool) preg_match('/^tenant_\d+_[a-z0-9]{4}$/', $p->db_name)
                && (bool) preg_match('/^u_\d+_[a-z0-9]{4}$/', $p->db_user)),
                Mockery::on(fn (string $pw) => (bool) preg_match('/^[A-Za-z0-9]{24}$/', $pw)));

        $this->actingAs($this->client)
            ->post(route('projects.store'), $this->validPayload())
            ->assertRedirect();
        // Redirect ke halaman project yang baru dibuat.
        $project = Project::where('slug', 'toko-uji')->firstOrFail();
        $this->assertNotNull($project);

        $this->assertSame('tenant_'.$project->id.'_app', $project->container_name);
        $this->assertSame('draft', $project->status);
        $this->assertDatabaseHas('project_domains', [
            'project_id' => $project->id,
            'domain' => 'toko-uji.gilanglab.web.id',
            'type' => 'subdomain',
        ]);

        $env = $project->env_encrypted;
        $this->assertSame($project->db_name, $env['DB_DATABASE']);
        $this->assertSame('paas_shared_db', $env['DB_HOST']);
        $this->assertSame('https://toko-uji.gilanglab.web.id', $env['APP_URL']);
        $this->assertNotEmpty($env['APP_KEY']);

        $raw = DB::table('projects')->where('id', $project->id)->first();
        $this->assertStringNotContainsString($env['DB_PASSWORD'], $raw->db_password_encrypted);
    }

    public function test_reserved_and_duplicate_slugs_are_rejected(): void
    {
        $rules = (new StoreProjectRequest)->rules();

        $reserved = Validator::make($this->validPayload(['slug' => 'panel']), $rules);
        $this->assertTrue($reserved->errors()->has('slug'));

        Project::create([
            'user_id' => $this->client->id,
            'name' => 'Lain', 'slug' => 'toko-uji', 'php_version' => '8.3',
            'git_repo_url' => 'https://github.com/example/lain.git', 'git_branch' => 'main',
            'container_name' => 'tenant_9_app', 'network_name' => 'tenant_9_net',
            'db_name' => 'tenant_9_abcd', 'db_user' => 'u_9_abcd',
        ]);

        $duplicate = Validator::make($this->validPayload(), $rules);
        $this->assertTrue($duplicate->errors()->has('slug'));
    }

    public function test_git_url_allowlist(): void
    {
        $rules = (new StoreProjectRequest)->rules();

        foreach ([
            'file:///etc/passwd',
            'ext::sh -c id',
            'https://192.168.1.25/repo.git',
            'https://evil.example.com/repo.git',
            'https://github.com/onlyowner',
            'git@evil.example.com:owner/repo.git',
        ] as $bad) {
            $v = Validator::make($this->validPayload(['git_repo_url' => $bad]), $rules);
            $this->assertTrue($v->errors()->has('git_repo_url'), "Seharusnya ditolak: {$bad}");
        }

        foreach ([
            'https://github.com/example/toko-uji',
            'https://github.com/example/toko-uji.git',
            'https://gitlab.com/example/toko-uji.git',
            'git@github.com:example/toko-uji.git',
            'git@gitlab.com:example/toko-uji.git',
        ] as $good) {
            $v = Validator::make($this->validPayload(['git_repo_url' => $good]), $rules);
            $this->assertFalse($v->errors()->has('git_repo_url'), "Seharusnya diterima: {$good}");
        }
    }

    public function test_env_update_overwrites_locked_keys(): void
    {
        $this->fakeProvisioner()->shouldReceive('provision')->once();
        $this->actingAs($this->client)->post(route('projects.store'), $this->validPayload());
        $project = Project::where('slug', 'toko-uji')->firstOrFail();

        $this->actingAs($this->client)
            ->put(route('projects.env.update', $project), ['env' => "APP_NAME=Baru\nDB_HOST=evil.example.com\nDB_DATABASE=hacked\nCUSTOM_KEY=nilai\n"])
            ->assertRedirect();

        $env = $project->fresh()->env_encrypted;
        $this->assertSame('paas_shared_db', $env['DB_HOST']);
        $this->assertSame($project->db_name, $env['DB_DATABASE']);
        $this->assertSame('nilai', $env['CUSTOM_KEY']);
        $this->assertNotEmpty($env['APP_KEY']);
    }

    public function test_env_factory_render_quotes_values_containing_spaces(): void
    {
        $factory = new TenantEnvFactory;

        $rendered = $factory->render(['APP_NAME' => 'Manual Deploy', 'PLAIN' => 'simple']);
        $this->assertStringContainsString('APP_NAME="Manual Deploy"', $rendered);
        $this->assertStringContainsString('PLAIN=simple', $rendered);

        $parsed = $factory->parse($rendered);
        $this->assertSame('Manual Deploy', $parsed['APP_NAME']);
        $this->assertSame('simple', $parsed['PLAIN']);
    }

    public function test_other_user_cannot_view_project_and_owner_can_destroy(): void
    {
        $this->fakeProvisioner()->shouldReceive('provision')->once();
        $this->actingAs($this->client)->post(route('projects.store'), $this->validPayload());
        $project = Project::where('slug', 'toko-uji')->firstOrFail();

        $other = User::factory()->create();
        $this->actingAs($other)->get(route('projects.show', $project))->assertForbidden();

        $mock = $this->fakeProvisioner();
        $mock->shouldReceive('drop')->once();
        $this->actingAs($this->client)
            ->delete(route('projects.destroy', $project))
            ->assertRedirect(route('projects.index'));
        $this->assertSame(0, Project::count());

        Mockery::close();
    }
}

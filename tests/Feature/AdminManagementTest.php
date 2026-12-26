<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Project;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlanSeeder::class);

        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => 'admin'])->save();

        $this->client = User::factory()->create();
    }

    private function planPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Business',
            'slug' => 'business',
            'price_monthly_idr' => 99000,
            'ram_limit_mb' => 640,
            'cpu_limit' => 1.25,
            'disk_quota_mb' => 15360,
            'max_projects' => 2,
            'allow_custom_domain' => '1',
            'max_custom_domains' => 3,
            'allow_webhook' => '1',
            'is_active' => '1',
        ], $overrides);
    }

    public function test_admin_can_view_plan_and_user_management_pages(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.plans.index'))
            ->assertOk()
            ->assertSee('Tambah Plan')
            ->assertSee('Edit');

        $this->actingAs($this->admin)
            ->get(route('admin.plans.create'))
            ->assertOk()
            ->assertSee('Tambah Plan Baru');

        $this->actingAs($this->admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee($this->client->email)
            ->assertSee('Admin — User');
    }

    public function test_client_cannot_manage_plans_or_users(): void
    {
        $this->actingAs($this->client)->get(route('admin.plans.create'))->assertForbidden();
        $this->actingAs($this->client)->post(route('admin.plans.store'), $this->planPayload())->assertForbidden();
        $this->actingAs($this->client)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($this->client)->patch(route('admin.users.update', $this->admin), [
            'role' => 'client', 'status' => 'active',
        ])->assertForbidden();
    }

    public function test_admin_can_create_update_and_delete_plan(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.plans.store'), $this->planPayload())
            ->assertRedirect(route('admin.plans.index'));

        $plan = Plan::where('slug', 'business')->firstOrFail();
        $this->assertSame(640, $plan->ram_limit_mb);
        $this->assertTrue($plan->allow_custom_domain);
        $this->assertSame(3, $plan->max_custom_domains);

        $this->actingAs($this->admin)
            ->get(route('admin.plans.edit', $plan))
            ->assertOk()
            ->assertSee('Edit Plan');

        $this->actingAs($this->admin)
            ->put(route('admin.plans.update', $plan), $this->planPayload([
                'name' => 'Business Plus',
                'price_monthly_idr' => 120000,
                'allow_custom_domain' => '0',
                'is_active' => '0',
            ]))
            ->assertRedirect(route('admin.plans.index'));

        $plan->refresh();
        $this->assertSame('Business Plus', $plan->name);
        $this->assertSame(120000, $plan->price_monthly_idr);
        $this->assertFalse($plan->allow_custom_domain);
        $this->assertSame(0, $plan->max_custom_domains);
        $this->assertFalse($plan->is_active);

        $this->actingAs($this->admin)
            ->delete(route('admin.plans.destroy', $plan))
            ->assertRedirect(route('admin.plans.index'));

        $this->assertDatabaseMissing('plans', ['id' => $plan->id]);
    }

    public function test_plan_slug_must_be_unique_on_create(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.plans.store'), $this->planPayload(['slug' => 'starter']))
            ->assertSessionHasErrors('slug');
    }

    public function test_plan_with_subscriptions_cannot_be_deleted(): void
    {
        $starter = Plan::where('slug', 'starter')->firstOrFail();
        Subscription::create([
            'user_id' => $this->client->id,
            'plan_id' => $starter->id,
            'status' => 'pending',
        ]);

        $this->actingAs($this->admin)
            ->delete(route('admin.plans.destroy', $starter))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('plans', ['id' => $starter->id]);
    }

    public function test_admin_can_change_user_role_and_suspend_reactivate(): void
    {
        $this->actingAs($this->admin)
            ->patch(route('admin.users.update', $this->client), ['role' => 'admin', 'status' => 'active'])
            ->assertSessionHas('status');
        $this->assertSame('admin', $this->client->fresh()->role);

        $this->actingAs($this->admin)
            ->patch(route('admin.users.update', $this->client), ['role' => 'client', 'status' => 'suspended'])
            ->assertSessionHas('status');
        $this->assertSame('client', $this->client->fresh()->role);
        $this->assertSame('suspended', $this->client->fresh()->status);

        $this->actingAs($this->admin)
            ->patch(route('admin.users.update', $this->client), ['role' => 'client', 'status' => 'active'])
            ->assertSessionHas('status');
        $this->assertSame('active', $this->client->fresh()->status);
    }

    public function test_admin_cannot_change_or_delete_own_account(): void
    {
        $this->actingAs($this->admin)
            ->patch(route('admin.users.update', $this->admin), ['role' => 'client', 'status' => 'active'])
            ->assertSessionHas('error');
        $this->assertSame('admin', $this->admin->fresh()->role);

        $this->actingAs($this->admin)
            ->delete(route('admin.users.destroy', $this->admin))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $this->admin->id]);
    }

    public function test_admin_can_delete_user_without_projects_or_subscriptions(): void
    {
        $this->actingAs($this->admin)
            ->delete(route('admin.users.destroy', $this->client))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('users', ['id' => $this->client->id]);
    }

    public function test_user_with_projects_cannot_be_deleted(): void
    {
        $plan = Plan::where('slug', 'starter')->firstOrFail();
        $subscription = Subscription::create([
            'user_id' => $this->client->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'started_at' => now(),
            'expires_at' => now()->addMonth(),
        ]);
        Project::create([
            'user_id' => $this->client->id,
            'subscription_id' => $subscription->id,
            'name' => 'Demo',
            'slug' => 'demo',
            'php_version' => '8.3',
            'git_repo_url' => 'https://github.com/example/demo.git',
            'git_branch' => 'main',
            'container_name' => 'tenant_demo_app',
            'network_name' => 'paas_tenants',
            'db_name' => 'tenant_demo',
            'db_user' => 'tenant_demo',
            'db_password_encrypted' => 'secret',
        ]);

        $this->actingAs($this->admin)
            ->delete(route('admin.users.destroy', $this->client))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('users', ['id' => $this->client->id]);
    }

    public function test_suspended_user_cannot_login_and_is_logged_out(): void
    {
        $this->client->forceFill(['status' => 'suspended'])->save();

        $this->post(route('login'), [
            'email' => $this->client->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        $this->actingAs($this->client)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }
}

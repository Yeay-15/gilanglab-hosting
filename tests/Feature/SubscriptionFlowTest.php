<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlanSeeder::class);
        $this->client = User::factory()->create();
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => 'admin'])->save();
    }

    public function test_catalog_shows_seeded_plans(): void
    {
        $this->actingAs($this->client)
            ->get(route('plans.index'))
            ->assertOk()
            ->assertSee('Starter')
            ->assertSee('Standard')
            ->assertSee('Pro');
    }

    public function test_client_request_creates_pending_subscription(): void
    {
        $plan = Plan::where('slug', 'starter')->first();

        $this->actingAs($this->client)
            ->post(route('plans.subscribe', $plan))
            ->assertRedirect(route('subscriptions.index'));

        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $this->client->id,
            'plan_id' => $plan->id,
            'status' => 'pending',
        ]);
    }

    public function test_second_open_subscription_request_is_blocked(): void
    {
        $starter = Plan::where('slug', 'starter')->first();
        $standard = Plan::where('slug', 'standard')->first();

        $this->actingAs($this->client)->post(route('plans.subscribe', $starter));
        $this->actingAs($this->client)
            ->post(route('plans.subscribe', $standard))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(1, Subscription::count());
    }

    public function test_admin_approve_activates_with_one_month_period(): void
    {
        $plan = Plan::where('slug', 'starter')->first();
        $subscription = Subscription::create([
            'user_id' => $this->client->id,
            'plan_id' => $plan->id,
            'status' => 'pending',
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.subscriptions.approve', $subscription))
            ->assertRedirect();

        $fresh = $subscription->fresh();
        $this->assertSame('active', $fresh->status);
        $this->assertTrue($fresh->started_at->isToday());
        $this->assertTrue($fresh->expires_at->isSameDay(now()->addMonth()));
    }

    public function test_approve_is_blocked_when_ram_budget_exceeded(): void
    {
        config(['paas.ram_budget_mb' => 300]);

        $starter = Plan::where('slug', 'starter')->first();
        $standard = Plan::where('slug', 'standard')->first();

        // User pertama memakan 256 MB (muat di budget 300).
        Subscription::create([
            'user_id' => $this->client->id, 'plan_id' => $starter->id,
            'status' => 'active', 'started_at' => now(), 'expires_at' => now()->addMonth(),
        ]);

        // Standard butuh 384 MB: 256 + 384 > 300, harus ditolak.
        $other = User::factory()->create();
        $pending = Subscription::create([
            'user_id' => $other->id, 'plan_id' => $standard->id, 'status' => 'pending',
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.subscriptions.approve', $pending))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('pending', $pending->fresh()->status);
    }

    public function test_client_cannot_access_admin_subscription_list(): void
    {
        $this->actingAs($this->client)
            ->get(route('admin.subscriptions.index'))
            ->assertForbidden();
    }

    public function test_admin_extend_adds_one_month_from_expiry(): void
    {
        $plan = Plan::where('slug', 'starter')->first();
        $subscription = Subscription::create([
            'user_id' => $this->client->id, 'plan_id' => $plan->id,
            'status' => 'active', 'started_at' => now()->subMonth(),
            'expires_at' => now()->addDays(10),
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.subscriptions.extend', $subscription))
            ->assertRedirect();

        $this->assertTrue($subscription->fresh()->expires_at->isSameDay(now()->addDays(10)->addMonth()));
    }
}

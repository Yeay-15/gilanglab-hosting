<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Project;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Caddy\CaddyRouteManager;
use App\Services\Docker\DockerProxyClient;
use App\Services\Payment\MidtransService;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Mockery;
use Tests\TestCase;

class MidtransPaymentTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER_KEY = 'SB-test-server-key-123';

    private User $user;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlanSeeder::class);
        $this->user = User::factory()->create();
        $this->plan = Plan::where('slug', 'starter')->first();

        config([
            'paas.midtrans.server_key' => self::SERVER_KEY,
            'paas.midtrans.client_key' => 'SB-test-client-key',
            'paas.midtrans.is_production' => false,
        ]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Mockery::close();
    }

    private function makeSubscription(array $attrs = []): Subscription
    {
        return Subscription::create(array_merge([
            'user_id' => $this->user->id,
            'plan_id' => $this->plan->id,
            'status' => 'pending',
            'payment_ref' => 'GLSUB99-20261226010000',
        ], $attrs));
    }

    private function notificationPayload(Subscription $sub, string $transactionStatus = 'settlement', ?string $signature = null): array
    {
        $payload = [
            'order_id' => $sub->payment_ref,
            'status_code' => '200',
            'gross_amount' => number_format((float) $this->plan->price_monthly_idr, 2, '.', ''),
            'transaction_status' => $transactionStatus,
            'payment_type' => 'credit_card',
        ];
        $payload['signature_key'] = $signature ?? hash('sha512',
            $payload['order_id'].$payload['status_code'].$payload['gross_amount'].self::SERVER_KEY);

        return $payload;
    }

    private function postNotification(array $payload): TestResponse
    {
        return $this->call('POST', '/webhooks/midtrans/notification', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode($payload));
    }

    public function test_snap_transaction_created_against_sandbox_with_order_payment_ref(): void
    {
        Http::fake([
            'app.sandbox.midtrans.com/*' => Http::response([
                'token' => 'snap-token-123',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v3/redirection/token-uuid',
            ], 201),
        ]);

        $sub = $this->makeSubscription(['payment_ref' => null]);
        $result = app(MidtransService::class)->createSnapTransaction($sub);

        $this->assertSame('snap-token-123', $result['token']);
        $this->assertStringStartsWith('GLSUB'.$sub->id.'-', $result['order_id']);
        $this->assertSame($result['order_id'], $sub->fresh()->payment_ref);

        Http::assertSent(function (Request $r) {
            return str_contains($r->url(), 'app.sandbox.midtrans.com/snap/v1/transactions')
                && $r->method() === 'POST'
                && ($r['transaction_details']['gross_amount'] ?? null) === (int) $this->plan->price_monthly_idr
                && str_contains($r->header('Authorization')[0] ?? '', 'Basic '.base64_encode(self::SERVER_KEY.':'));
        });
    }

    public function test_subscribe_redirects_to_snap_when_midtrans_configured(): void
    {
        Http::fake([
            'app.sandbox.midtrans.com/*' => Http::response(['token' => 'tok', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v3/redirection/abc'], 201),
        ]);

        $this->actingAs($this->user)
            ->post(route('plans.subscribe', $this->plan))
            ->assertRedirect('https://app.sandbox.midtrans.com/snap/v3/redirection/abc');

        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $this->user->id, 'status' => 'pending',
        ]);
        $this->assertNotNull(Subscription::first()->payment_ref);
    }

    public function test_valid_settlement_webhook_activates_subscription(): void
    {
        $sub = $this->makeSubscription();

        $this->postNotification($this->notificationPayload($sub))
            ->assertOk()
            ->assertJsonPath('status', 'ok');

        $fresh = $sub->fresh();
        $this->assertSame('active', $fresh->status);
        $this->assertTrue($fresh->started_at->isToday());
        $this->assertTrue($fresh->expires_at->isSameDay(now()->addMonth()));
    }

    public function test_duplicate_settlement_webhook_does_not_extend_twice(): void
    {
        $sub = $this->makeSubscription();
        $payload = $this->notificationPayload($sub);

        $this->postNotification($payload)->assertOk();
        $firstExpiry = $sub->fresh()->expires_at->copy();

        $this->postNotification($payload)->assertOk();

        $this->assertTrue($firstExpiry->equalTo($sub->fresh()->expires_at));
    }

    public function test_invalid_signature_webhook_is_rejected(): void
    {
        $sub = $this->makeSubscription();

        $this->postNotification($this->notificationPayload($sub, signature: 'deadbeef'))
            ->assertStatus(403);

        $this->assertSame('pending', $sub->fresh()->status);
    }

    public function test_deny_webhook_cancels_pending_subscription(): void
    {
        $sub = $this->makeSubscription();

        $this->postNotification($this->notificationPayload($sub, transactionStatus: 'deny'))
            ->assertOk();

        $this->assertSame('cancelled', $sub->fresh()->status);
    }

    public function test_pending_webhook_leaves_subscription_pending(): void
    {
        $sub = $this->makeSubscription();

        $this->postNotification($this->notificationPayload($sub, transactionStatus: 'pending'))
            ->assertOk();

        $this->assertSame('pending', $sub->fresh()->status);
    }

    public function test_suspend_expired_command_stops_container_and_sets_suspended_pages(): void
    {
        $sub = $this->makeSubscription([
            'status' => 'active',
            'started_at' => now()->subMonths(2),
            'expires_at' => now()->subDay(),
        ]);
        $project = Project::create([
            'user_id' => $this->user->id, 'subscription_id' => $sub->id,
            'name' => 'Expired', 'slug' => 'expired-app', 'php_version' => '8.3',
            'git_repo_url' => 'https://github.com/example/x.git', 'git_branch' => 'main',
            'container_name' => 'tenant_5_app', 'network_name' => 'tenant_5_net',
            'db_name' => 'tenant_5_abcd', 'db_user' => 'u_5_abcd', 'status' => 'running',
        ]);
        $project->domains()->create([
            'domain' => 'expired-app.gilanglab.web.id', 'type' => 'subdomain',
            'status' => 'active', 'is_primary' => true,
        ]);
        $project->domains()->create([
            'domain' => 'tokokamu.com', 'type' => 'custom',
            'status' => 'active', 'is_primary' => false,
        ]);

        $docker = Mockery::mock(DockerProxyClient::class);
        $docker->shouldReceive('stopContainer')->once()->with('tenant_5_app');
        $caddy = Mockery::mock(CaddyRouteManager::class);
        $caddy->shouldReceive('registerSuspendedHost')->once()->with('expired-app.gilanglab.web.id');
        $caddy->shouldReceive('registerSuspendedHost')->once()->with('tokokamu.com');
        $this->app->instance(DockerProxyClient::class, $docker);
        $this->app->instance(CaddyRouteManager::class, $caddy);

        $this->artisan('paas:suspend-expired-subscriptions')->assertSuccessful();

        $this->assertSame('suspended', $sub->fresh()->status);
        $this->assertSame('suspended', $project->fresh()->status);
    }
}

<?php

namespace Tests\Feature;

use App\Jobs\DeployProjectJob;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class GithubWebhookTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private string $secret = 'test-webhook-secret-1234567890';

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create();
        $this->project = Project::create([
            'user_id' => $user->id,
            'name' => 'Toko Uji',
            'slug' => 'toko-uji',
            'php_version' => '8.3',
            'git_repo_url' => 'https://github.com/example/toko-uji.git',
            'git_branch' => 'main',
            'container_name' => 'tenant_1_app',
            'network_name' => 'tenant_1_net',
            'db_name' => 'tenant_1_abcd',
            'db_user' => 'u_1_abcd',
            'webhook_secret_encrypted' => $this->secret,
        ]);
    }

    private function signedPost(array $payload, string $event = 'push', ?string $secret = null): TestResponse
    {
        $raw = json_encode($payload);
        $signature = 'sha256='.hash_hmac('sha256', $raw, $secret ?? $this->secret);

        return $this->call(
            'POST',
            '/webhooks/github/'.$this->project->slug,
            [], [], [],
            [
                'HTTP_X-HUB-SIGNATURE-256' => $signature,
                'HTTP_X-GITHUB-EVENT' => $event,
                'CONTENT_TYPE' => 'application/json',
            ],
            $raw,
        );
    }

    public function test_valid_push_signature_queues_deploy_with_webhook_trigger(): void
    {
        Queue::fake();

        $this->signedPost(['ref' => 'refs/heads/main'])
            ->assertStatus(202)
            ->assertJson(['queued' => true]);

        Queue::assertPushedOn('deploys', DeployProjectJob::class, function ($job) {
            return $job->projectId === $this->project->id && $job->triggeredBy === 'webhook';
        });
    }

    public function test_invalid_signature_is_rejected_without_queueing(): void
    {
        Queue::fake();

        $this->signedPost(['ref' => 'refs/heads/main'], secret: 'salah-secret')
            ->assertStatus(403);

        Queue::assertNothingPushed();
    }

    public function test_missing_signature_is_rejected(): void
    {
        Queue::fake();
        $raw = json_encode(['ref' => 'refs/heads/main']);

        $this->call('POST', '/webhooks/github/'.$this->project->slug, [], [], [], [
            'HTTP_X-GITHUB-EVENT' => 'push',
            'CONTENT_TYPE' => 'application/json',
        ], $raw)->assertStatus(403);

        Queue::assertNothingPushed();
    }

    public function test_non_push_event_is_ignored(): void
    {
        Queue::fake();

        $this->signedPost(['ref' => 'refs/heads/main'], event: 'issues')
            ->assertStatus(202)
            ->assertJson(['ignored' => true]);

        Queue::assertNothingPushed();
    }

    public function test_push_to_other_branch_is_ignored(): void
    {
        Queue::fake();

        $this->signedPost(['ref' => 'refs/heads/develop'])
            ->assertStatus(202)
            ->assertJson(['ignored' => true]);

        Queue::assertNothingPushed();
    }

    public function test_ping_event_returns_pong(): void
    {
        Queue::fake();

        $this->signedPost(['zen' => 'ok'], event: 'ping')
            ->assertOk()
            ->assertJson(['pong' => true]);

        Queue::assertNothingPushed();
    }

    public function test_unknown_project_slug_returns_404(): void
    {
        Queue::fake();
        $raw = json_encode(['ref' => 'refs/heads/main']);
        $signature = 'sha256='.hash_hmac('sha256', $raw, $this->secret);

        $this->call('POST', '/webhooks/github/tidak-ada', [], [], [], [
            'HTTP_X-HUB-SIGNATURE-256' => $signature,
            'HTTP_X-GITHUB-EVENT' => 'push',
            'CONTENT_TYPE' => 'application/json',
        ], $raw)->assertNotFound();

        Queue::assertNothingPushed();
    }

    public function test_rotate_webhook_secret_changes_secret_for_owner_only(): void
    {
        $other = User::factory()->create();
        $this->actingAs($other)
            ->post(route('projects.webhook-secret', $this->project))
            ->assertForbidden();

        $this->actingAs(User::find($this->project->user_id))
            ->post(route('projects.webhook-secret', $this->project))
            ->assertRedirect();

        $fresh = $this->project->fresh();
        $this->assertNotSame($this->secret, $fresh->webhook_secret_encrypted);
        $this->assertNotEmpty($fresh->webhook_secret_encrypted);
    }
}

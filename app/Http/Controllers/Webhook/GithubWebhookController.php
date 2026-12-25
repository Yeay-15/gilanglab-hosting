<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Jobs\DeployProjectJob;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Webhook GitHub (PRD bag. 6.4, Fase 2B):
 * POST /webhooks/github/{project:slug}
 * - Verifikasi X-Hub-Signature-256 = sha256 HMAC atas raw body
 *   dengan webhook secret project (hash_equals), gagal -> 403.
 * - Hanya event push ke branch yang cocok; selain itu 202 ignored.
 * - Sukses: balas 202 lalu enqueue DeployProjectJob (triggered_by=webhook).
 */
class GithubWebhookController extends Controller
{
    public function __invoke(Request $request, Project $project): JsonResponse
    {
        $secret = $project->webhook_secret_encrypted;

        if (empty($secret) || ! $this->validSignature($request, $secret)) {
            // Diagnostik tanpa membocorkan secret: cukup panjang + hash isi.
            Log::warning('Webhook signature invalid', [
                'project' => $project->slug,
                'content_len' => strlen($request->getContent()),
                'content_sha256' => hash('sha256', $request->getContent()),
                'header_prefix' => substr((string) $request->header('X-Hub-Signature-256', ''), 0, 16),
                'expected_prefix' => empty($secret) ? '(empty-secret)' : substr('sha256='.hash_hmac('sha256', $request->getContent(), $secret), 0, 16),
                'secret_len' => strlen((string) $secret),
            ]);

            return response()->json(['error' => 'invalid signature'], 403);
        }

        $event = $request->header('X-GitHub-Event');

        if ($event === 'ping') {
            return response()->json(['pong' => true]);
        }

        if ($event !== 'push') {
            return response()->json(['ignored' => true, 'reason' => 'event bukan push'], 202);
        }

        $payload = json_decode($request->getContent(), true) ?: [];
        $expectedRef = 'refs/heads/'.$project->git_branch;

        if (($payload['ref'] ?? null) !== $expectedRef) {
            return response()->json(['ignored' => true, 'reason' => 'branch tidak cocok'], 202);
        }

        DeployProjectJob::dispatch($project->id, 'webhook')->onQueue('deploys');

        return response()->json(['queued' => true, 'project' => $project->slug], 202);
    }

    private function validSignature(Request $request, string $secret): bool
    {
        $signature = (string) $request->header('X-Hub-Signature-256', '');
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        return $signature !== '' && hash_equals($expected, $signature);
    }
}

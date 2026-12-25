<?php

namespace App\Jobs;

use App\Models\Project;
use App\Services\Deploy\GitDeployService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Deploy serial di queue `deploys` (PRD bag. 6.3): satu worker,
 * concurrency 1, atomic lock per project agar dua deploy tidak balapan.
 */
class DeployProjectJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(
        public readonly int $projectId,
        public readonly string $triggeredBy = 'manual',
    ) {}

    public function handle(GitDeployService $service): void
    {
        $project = Project::with('subscription.plan')->findOrFail($this->projectId);

        $lock = Cache::lock('deploy-project-'.$project->id, $this->timeout);

        try {
            $lock->block(30);
        } catch (Throwable $e) {
            Log::error('Lock deploy timeout untuk project '.$project->id.': '.$e->getMessage());

            return;
        }

        try {
            $service->deploy($project, $this->triggeredBy);
        } finally {
            $lock->release();
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::error('DeployProjectJob gagal total untuk project '.$this->projectId.': '.$exception->getMessage());
    }
}

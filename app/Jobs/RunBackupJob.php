<?php

namespace App\Jobs;

use App\Models\Project;
use App\Services\Backup\R2BackupService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RunBackupJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public readonly int $projectId) {}

    public function handle(R2BackupService $service): void
    {
        $project = Project::findOrFail($this->projectId);
        $service->backupProject($project);
    }
}

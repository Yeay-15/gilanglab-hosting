<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\Backup\R2BackupService;
use Illuminate\Console\Command;
use Throwable;

class RunDailyBackups extends Command
{
    protected $signature = 'paas:backup-daily';

    protected $description = 'Backup semua DB tenant (R2/local fallback) + prune kedaluwarsa';

    public function handle(R2BackupService $service): int
    {
        $projects = Project::whereNotNull('db_name')->get();
        $success = 0;
        $failed = 0;

        foreach ($projects as $project) {
            try {
                $service->backupProject($project);
                $success++;
            } catch (Throwable $e) {
                $failed++;
                $this->warn("Backup gagal {$project->slug}: {$e->getMessage()}");
            }
        }

        $pruned = $service->pruneExpired();

        $this->info("Backup selesai: {$success} sukses, {$failed} gagal, {$pruned} kedaluwarsa dihapus.");

        if ($failed > 0) {
            $service->notify("Backup harian selesai dengan {$failed} kegagalan dari {$projects->count()} project.");
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}

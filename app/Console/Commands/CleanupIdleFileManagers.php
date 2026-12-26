<?php

namespace App\Console\Commands;

use App\Services\FileManager\FileManagerService;
use Illuminate\Console\Command;

class CleanupIdleFileManagers extends Command
{
    protected $signature = 'paas:cleanup-filemanagers';

    protected $description = 'Matikan container file manager yang idle lebih dari 15 menit';

    public function handle(FileManagerService $service): int
    {
        $cleaned = $service->cleanupIdle();
        $this->info("File manager dibersihkan: {$cleaned}");

        return self::SUCCESS;
    }
}

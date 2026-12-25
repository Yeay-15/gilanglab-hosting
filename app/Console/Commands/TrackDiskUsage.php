<?php

namespace App\Console\Commands;

use App\Models\Project;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Tracking disk usage per tenant (Fase 2D): `du -sb` folder tenant
 * (releases + shared) dibandingkan kuota plan. Dijadwalkan tiap 15 menit
 * (routes/console.php) — tidak pernah per page load demi HDD.
 * Catatan: ukuran DB tenant di paas_shared_db tidak ikut terhitung di sini
 * (volume DB bersama); angka ini murni filesystem tenant.
 */
class TrackDiskUsage extends Command
{
    protected $signature = 'paas:track-disk-usage';

    protected $description = 'Hitung disk usage tiap tenant (du -sb) ke projects.disk_used_mb';

    public function handle(): int
    {
        $root = rtrim((string) config('paas.tenant_root', '/srv/paas'), '/');
        $updated = 0;

        foreach (Project::all() as $project) {
            $dir = $root.'/tenants/'.$project->id;

            if (! is_dir($dir)) {
                continue;
            }

            try {
                $process = new Process(['du', '-sb', $dir], null, null, null, 120);
                $process->run();

                if (! $process->isSuccessful()) {
                    Log::warning('du gagal untuk project '.$project->id.': '.$process->getErrorOutput());

                    continue;
                }

                $bytes = (int) strtok(trim($process->getOutput()), " \t");
                $project->update(['disk_used_mb' => (int) round($bytes / 1048576)]);
                $updated++;
            } catch (Throwable $e) {
                Log::warning('Track disk usage gagal project '.$project->id.': '.$e->getMessage());
            }
        }

        $this->info("Disk usage diperbarui untuk {$updated} project.");

        return self::SUCCESS;
    }
}

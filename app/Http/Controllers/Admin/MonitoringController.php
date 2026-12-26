<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Docker\DockerProxyClient;
use App\Services\Docker\Exceptions\DockerProxyException;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Monitoring admin terpadu (Fase 3D): status semua container via socket
 * proxy, memori/swap/disk server, dan audit log terbaru. Data JSON di-poll
 * halaman admin tiap 3 detik (tanpa daemon berat, PRD bag. 6.6).
 */
class MonitoringController extends Controller
{
    public function __construct(private readonly DockerProxyClient $docker) {}

    public function index(): View
    {
        return view('admin.monitoring');
    }

    public function data(): JsonResponse
    {
        return response()->json([
            'containers' => $this->containers(),
            'server' => $this->serverStats(),
            'audit_logs' => $this->auditLogs(),
        ]);
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function containers(): array
    {
        try {
            $list = $this->docker->listContainers(true);
        } catch (DockerProxyException) {
            return [];
        }

        return array_map(function (array $c) {
            $name = ltrim((string) ($c['Names'][0] ?? '?'), '/');
            $running = ($c['State'] ?? '') === 'running';
            $memoryUsed = null;
            $memoryLimit = null;

            if ($running) {
                try {
                    $stats = $this->docker->containerStats($name);
                    $memoryUsed = (int) ($stats['memory_stats']['usage'] ?? 0);
                    $memoryLimit = (int) ($stats['memory_stats']['limit'] ?? 0);
                } catch (DockerProxyException) {
                    // Stats gagal sesaat tidak boleh menggagalkan seluruh daftar.
                }
            }

            return [
                'name' => $name,
                'image' => $c['Image'] ?? '',
                'state' => $c['State'] ?? 'unknown',
                'status' => $c['Status'] ?? '',
                'memory_used_bytes' => $memoryUsed,
                'memory_limit_bytes' => $memoryLimit,
            ];
        }, $list);
    }

    /**
     * @return array<string,mixed>
     */
    private function serverStats(): array
    {
        $mem = $this->parseMeminfo();

        return [
            'memory_total_kb' => $mem['MemTotal'] ?? 0,
            'memory_available_kb' => $mem['MemAvailable'] ?? 0,
            'swap_total_kb' => $mem['SwapTotal'] ?? 0,
            'swap_free_kb' => $mem['SwapFree'] ?? 0,
            'disk' => $this->diskStats(),
            'uptime_seconds' => (int) (float) strtok((string) @file_get_contents('/proc/uptime'), ' '),
        ];
    }

    /**
     * @return array<string,int>
     */
    private function parseMeminfo(): array
    {
        $out = [];
        foreach ((array) @file('/proc/meminfo') as $line) {
            if (preg_match('/^(\w+):\s+(\d+)/', $line, $m)) {
                $out[$m[1]] = (int) $m[2];
            }
        }

        return $out;
    }

    /**
     * @return array<string,mixed>
     */
    private function diskStats(): array
    {
        try {
            $process = new Process(['df', '-P', '/'], null, null, null, 30);
            $process->run();
            $lines = array_values(array_filter(array_map('trim', explode("\n", $process->getOutput()))));

            if (count($lines) >= 2) {
                $cols = preg_split('/\s+/', $lines[1]) ?: [];

                return [
                    'filesystem' => $cols[0] ?? '',
                    'total_kb' => (int) ($cols[1] ?? 0),
                    'used_kb' => (int) ($cols[2] ?? 0),
                    'available_kb' => (int) ($cols[3] ?? 0),
                    'used_percent' => (int) rtrim($cols[4] ?? '0', '%'),
                ];
            }
        } catch (Throwable) {
            // df tidak tersedia — halaman tetap tampil tanpa blok disk.
        }

        return [];
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function auditLogs(): array
    {
        return AuditLog::with(['user:id,name,email', 'project:id,name,slug'])
            ->latest()
            ->take(20)
            ->get()
            ->map(fn (AuditLog $log) => [
                'action' => $log->action,
                'actor' => $log->user?->email,
                'project' => $log->project?->slug,
                'created_at' => $log->created_at?->toDateTimeString(),
            ])
            ->all();
    }
}

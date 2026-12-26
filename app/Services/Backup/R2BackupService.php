<?php

namespace App\Services\Backup;

use App\Models\Backup;
use App\Models\Project;
use App\Services\Environment\TenantEnvFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Backup harian tenant ke Cloudflare R2 (S3-compatible) — Fase 3A, PRD 6.7.
 * - Dump memakai kredensial tenant sendiri (user tenant hanya punya akses
 *   ke DB-nya) via MYSQL_PWD env, bukan argv.
 * - R2 ditulis dengan AWS Signature V4 manual (tanpa dependensi SDK).
 * - Bila R2 belum dikonfigurasi/gagal: simpan lokal di
 *   {tenant_root}/backups/{id}/ sebagai fallback + notifikasi Telegram.
 * - Retensi: objek & row backup lebih tua dari masa retensi dihapus.
 */
class R2BackupService
{
    public function backupProject(Project $project): Backup
    {
        $timestamp = now()->format('YmdHis');
        $key = "backups/{$project->slug}/{$timestamp}.sql.gz";

        $backup = $project->backups()->create([
            'type' => 'db',
            'storage_driver' => 'local',
            'object_key' => $this->localRelativeKey($project, $timestamp),
            'size_bytes' => 0,
            'status' => 'running',
        ]);

        $tempGz = $this->tempPath('gilanglab-backup-'.$project->id.'-'.$timestamp.'.sql.gz');

        try {
            $this->dumpToGzip($project, $tempGz);
            $size = (int) filesize($tempGz);

            $driver = 'local';
            $objectKey = $backup->object_key;

            if ($this->r2Configured()) {
                try {
                    $this->uploadObject($tempGz, $key);
                    $driver = 'r2';
                    $objectKey = $key;
                } catch (\Throwable $e) {
                    Log::warning('Upload R2 gagal, fallback lokal', ['project' => $project->slug, 'error' => $e->getMessage()]);
                    $this->notify("Backup R2 gagal untuk {$project->slug}: {$e->getMessage()} — tersimpan lokal.");
                }
            }

            if ($driver === 'local') {
                $dest = $this->tenantRoot().'/'.$objectKey;
                if (! is_dir(dirname($dest))) {
                    mkdir(dirname($dest), 0755, true);
                }
                copy($tempGz, $dest);
            }

            $backup->update([
                'storage_driver' => $driver,
                'object_key' => $objectKey,
                'size_bytes' => $size,
                'status' => 'success',
            ]);

            return $backup->fresh();
        } catch (\Throwable $e) {
            $backup->update(['status' => 'failed']);
            $this->notify("Backup gagal untuk {$project->slug}: {$e->getMessage()}");

            throw $e;
        } finally {
            if (is_file($tempGz)) {
                unlink($tempGz);
            }
        }
    }

    /**
     * Dump DB tenant ke file gzip sementara untuk diunduh (export manual Fase 3B).
     * Pemanggil bertanggung jawab menghapus file hasil (download()->deleteFileAfterSend).
     */
    public function exportToTemp(Project $project): string
    {
        $path = $this->tempPath('gilanglab-export-'.$project->id.'-'.now()->format('YmdHis').'.sql.gz');
        $this->dumpToGzip($project, $path);

        return $path;
    }

    /**
     * Unduh objek backup ke file temp lokal (untuk restore/uji pulih).
     * Pemanggil bertanggung jawab menghapus file hasil.
     */
    public function downloadToTemp(Backup $backup): string
    {
        if ($backup->storage_driver === 'r2') {
            if (! $this->r2Configured()) {
                throw new RuntimeException('R2 belum dikonfigurasi, tidak bisa mengunduh backup.');
            }
            $path = $this->tempPath('gilanglab-restore-'.$backup->id.'.sql.gz');
            $this->downloadObject($backup->object_key, $path);

            return $path;
        }

        $path = $this->tenantRoot().'/'.$backup->object_key;
        if (! is_file($path)) {
            throw new RuntimeException('File backup lokal tidak ditemukan: '.$path);
        }

        return $path;
    }

    /**
     * Hapus backup melewati masa retensi dari storage + tabel.
     * Mengembalikan jumlah yang dihapus.
     */
    public function pruneExpired(): int
    {
        $cutoff = now()->subDays($this->retentionDays());
        $deleted = 0;

        foreach (Backup::where('created_at', '<', $cutoff)->get() as $backup) {
            try {
                if ($backup->storage_driver === 'r2' && $this->r2Configured()) {
                    $this->deleteObject($backup->object_key);
                } else {
                    $local = $this->tenantRoot().'/'.$backup->object_key;
                    if (is_file($local)) {
                        unlink($local);
                    }
                }
                $backup->delete();
                $deleted++;
            } catch (\Throwable $e) {
                Log::warning('Prune backup gagal', ['backup_id' => $backup->id, 'error' => $e->getMessage()]);
            }
        }

        return $deleted;
    }

    public function notify(string $message): void
    {
        $token = (string) config('paas.telegram.bot_token', '');
        $chatId = (string) config('paas.telegram.chat_id', '');

        if ($token === '' || $chatId === '') {
            Log::info('[telegram][disabled] '.$message);

            return;
        }

        try {
            Http::timeout(15)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text' => $message,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Notifikasi Telegram gagal: '.$e->getMessage());
        }
    }

    // ------------------------------------------------------------------
    // Dump (protected agar mudah di-override/di-test)
    // ------------------------------------------------------------------

    protected function dumpToGzip(Project $project, string $destGz): void
    {
        $sqlTmp = $destGz.'.tmp.sql';
        $stderr = '';

        $dump = new Process([
            'mysqldump',
            '-h', TenantEnvFactory::TENANT_DB_HOST,
            '-P', '3306',
            '-u', $project->db_user,
            '--single-transaction', '--quick', '--no-tablespaces',
            $project->db_name,
        ], null, ['MYSQL_PWD' => (string) $project->db_password_encrypted], null, 600);

        $handle = fopen($sqlTmp, 'w');
        $dump->run(function ($type, $data) use ($handle, &$stderr) {
            if ($type === Process::OUT) {
                fwrite($handle, $data);
            } else {
                $stderr .= $data;
            }
        });
        fclose($handle);

        if (! $dump->isSuccessful()) {
            if (is_file($sqlTmp)) {
                unlink($sqlTmp);
            }
            throw new RuntimeException('mysqldump gagal (exit '.$dump->getExitCode().'): '.trim(substr($stderr, -500)));
        }

        $gzip = new Process(['gzip', '-f', '-c', $sqlTmp], null, null, null, 600);
        $out = fopen($destGz, 'w');
        $gzip->run(function ($type, $data) use ($out, &$stderr) {
            if ($type === Process::OUT) {
                fwrite($out, $data);
            } else {
                $stderr .= $data;
            }
        });
        fclose($out);
        unlink($sqlTmp);

        if (! $gzip->isSuccessful()) {
            throw new RuntimeException('gzip gagal (exit '.$gzip->getExitCode().').');
        }
    }

    // ------------------------------------------------------------------
    // R2 (S3-compatible, Signature V4 manual)
    // ------------------------------------------------------------------

    public function r2Configured(): bool
    {
        return filled(config('paas.r2.account_id'))
            && filled(config('paas.r2.access_key_id'))
            && filled(config('paas.r2.secret_access_key'));
    }

    protected function uploadObject(string $localPath, string $key): void
    {
        $body = (string) file_get_contents($localPath);
        $hash = hash('sha256', $body);

        $response = Http::timeout(600)
            ->withHeaders($this->signedHeaders('PUT', $key, $hash))
            ->withBody($body, 'application/gzip')
            ->send('PUT', $this->objectUrl($key));

        if (! $response->successful()) {
            throw new RuntimeException('R2 PUT gagal (HTTP '.$response->status().'): '.substr($response->body(), 0, 300));
        }
    }

    protected function downloadObject(string $key, string $destPath): void
    {
        $response = Http::timeout(600)
            ->withHeaders($this->signedHeaders('GET', $key, hash('sha256', '')))
            ->withOptions(['sink' => $destPath])
            ->send('GET', $this->objectUrl($key));

        if (! $response->successful()) {
            throw new RuntimeException('R2 GET gagal (HTTP '.$response->status().'): '.substr($response->body(), 0, 300));
        }
    }

    protected function deleteObject(string $key): void
    {
        $response = Http::timeout(60)
            ->withHeaders($this->signedHeaders('DELETE', $key, hash('sha256', '')))
            ->send('DELETE', $this->objectUrl($key));

        if (! $response->successful() && $response->status() !== 404) {
            throw new RuntimeException('R2 DELETE gagal (HTTP '.$response->status().').');
        }
    }

    /**
     * @return array<string,string>
     */
    protected function signedHeaders(string $method, string $key, string $payloadHash): array
    {
        $accountId = (string) config('paas.r2.account_id');
        $accessKey = (string) config('paas.r2.access_key_id');
        $secret = (string) config('paas.r2.secret_access_key');
        $bucket = (string) config('paas.r2.bucket', 'gilanglab-backups');
        $host = "{$accountId}.r2.cloudflarestorage.com";

        $now = now('UTC');
        $amzDate = $now->format('Ymd\THis\Z');
        $dateStamp = $now->format('Ymd');

        $canonicalUri = '/'.$bucket.'/'.implode('/', array_map('rawurlencode', explode('/', $key)));
        $canonicalHeaders = "host:{$host}\nx-amz-content-sha256:{$payloadHash}\nx-amz-date:{$amzDate}\n";
        $signedHeaders = 'host;x-amz-content-sha256;x-amz-date';

        $canonicalRequest = implode("\n", [$method, $canonicalUri, '', $canonicalHeaders, $signedHeaders, $payloadHash]);
        $scope = "{$dateStamp}/auto/s3/aws4_request";
        $stringToSign = implode("\n", ['AWS4-HMAC-SHA256', $amzDate, $scope, hash('sha256', $canonicalRequest)]);

        $kDate = hash_hmac('sha256', $dateStamp, 'AWS4'.$secret, true);
        $kRegion = hash_hmac('sha256', 'auto', $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);

        return [
            'Host' => $host,
            'X-Amz-Date' => $amzDate,
            'X-Amz-Content-Sha256' => $payloadHash,
            'Authorization' => 'AWS4-HMAC-SHA256 Credential='.$accessKey.'/'.$scope.', SignedHeaders='.$signedHeaders.', Signature='.$signature,
        ];
    }

    private function objectUrl(string $key): string
    {
        $accountId = (string) config('paas.r2.account_id');
        $bucket = (string) config('paas.r2.bucket', 'gilanglab-backups');
        $encodedKey = implode('/', array_map('rawurlencode', explode('/', $key)));

        return "https://{$accountId}.r2.cloudflarestorage.com/{$bucket}/{$encodedKey}";
    }

    // ------------------------------------------------------------------

    private function retentionDays(): int
    {
        return max(1, (int) config('paas.backup_retention_days', 14));
    }

    private function tenantRoot(): string
    {
        return rtrim((string) config('paas.tenant_root', '/srv/paas'), '/');
    }

    private function localRelativeKey(Project $project, string $timestamp): string
    {
        return "backups/{$project->id}/{$timestamp}.sql.gz";
    }

    private function tempPath(string $name): string
    {
        return sys_get_temp_dir().'/'.$name;
    }
}

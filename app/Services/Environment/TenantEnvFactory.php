<?php

namespace App\Services\Environment;

use App\Models\Project;
use InvalidArgumentException;

/**
 * Template .env tenant (PRD bag. 6.2/6.6). Nilai infra terkunci selalu
 * ditimpa dari data project saat simpan — client tidak bisa mengubahnya
 * lewat editor (keputusan Stage 1D).
 */
class TenantEnvFactory
{
    /** @var list<string> */
    public const LOCKED_KEYS = [
        'APP_URL',
        'DB_CONNECTION',
        'DB_HOST',
        'DB_PORT',
        'DB_DATABASE',
        'DB_USERNAME',
        'DB_PASSWORD',
    ];

    public const TENANT_DB_HOST = 'paas_shared_db';

    /**
     * @return array<string,string>
     */
    public function makeInitial(Project $project, string $plainDbPassword): array
    {
        return [
            'APP_NAME' => $project->name,
            'APP_ENV' => 'production',
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_DEBUG' => 'false',
            'APP_URL' => 'https://'.$project->slug.'.gilanglab.web.id',
            'LOG_CHANNEL' => 'stack',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => self::TENANT_DB_HOST,
            'DB_PORT' => '3306',
            'DB_DATABASE' => $project->db_name,
            'DB_USERNAME' => $project->db_user,
            'DB_PASSWORD' => $plainDbPassword,
            'SESSION_DRIVER' => 'database',
            'CACHE_STORE' => 'database',
            'QUEUE_CONNECTION' => 'database',
        ];
    }

    /**
     * Timpa kunci terkunci dengan nilai sistem; isi APP_KEY lama bila hilang.
     *
     * @param  array<string,string>  $env
     * @param  array<string,string>  $previous
     * @return array<string,string>
     */
    public function applyLocked(array $env, Project $project, array $previous = []): array
    {
        $env['APP_URL'] = 'https://'.$project->slug.'.gilanglab.web.id';
        $env['DB_CONNECTION'] = 'mysql';
        $env['DB_HOST'] = self::TENANT_DB_HOST;
        $env['DB_PORT'] = '3306';
        $env['DB_DATABASE'] = $project->db_name;
        $env['DB_USERNAME'] = $project->db_user;
        // Cast `encrypted` mengembalikan plaintext saat dibaca dari model.
        $env['DB_PASSWORD'] = (string) $project->db_password_encrypted;

        if (empty($env['APP_KEY']) && ! empty($previous['APP_KEY'])) {
            $env['APP_KEY'] = $previous['APP_KEY'];
        }

        return $env;
    }

    /**
     * Parse format KEY=VALUE per baris. Komentar (#) & baris kosong dilewati.
     *
     * @return array<string,string>
     */
    public function parse(string $raw): array
    {
        $env = [];

        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (! preg_match('/^([A-Z_][A-Z0-9_]*)=(.*)$/', $line, $m)) {
                throw new InvalidArgumentException('Baris env tidak valid: '.$line);
            }

            $value = $m[2];

            // Nilai ber-quote (ditulis render() untuk nilai berisi spasi):
            // lepas quote luarnya dan kembalikan escape.
            if (strlen($value) >= 2 && $value[0] === '"' && str_ends_with($value, '"')) {
                $value = stripcslashes(substr($value, 1, -1));
            }

            $env[$m[1]] = $value;
        }

        return $env;
    }

    /**
     * Render array env menjadi teks KEY=VALUE (untuk textarea editor).
     *
     * @param  array<string,string>  $env
     */
    public function render(array $env): string
    {
        $lines = [];
        foreach ($env as $key => $value) {
            // Nilai berisi spasi/karakter khusus wajib di-quote, kalau tidak
            // dotenv menolak seluruh file (terbukti: APP_NAME berisi spasi).
            if (preg_match('/[\s#\'"]/', (string) $value)) {
                $value = '"'.addcslashes((string) $value, '"\\').'"';
            }
            $lines[] = $key.'='.$value;
        }

        return implode("\n", $lines);
    }
}

<?php

namespace App\Services\Database;

use App\Models\Project;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Provisioning database tenant di paas_shared_db (ADR-03) memakai akun
 * khusus paas_provisioner (koneksi `provisioner`, Stage 1D opsi 1):
 * hak CREATE USER global + ALL pada pola tenant_* saja — BUKAN root,
 * BUKAN akun portal (paas_portal hanya pemilik paas_system.*).
 *
 * Semua identifier divalidasi regex ketat sebelum di-quote; password
 * tenant wajib alfanumerik (hasil Str::random) sehingga aman di-quote.
 */
class TenantDatabaseProvisioner
{
    private const DB_NAME_PATTERN = '/^tenant_\d+_[a-z0-9]{4}$/';

    private const DB_USER_PATTERN = '/^u_\d+_[a-z0-9]{4}$/';

    public function provision(Project $project, string $plainPassword): void
    {
        $this->assertValidIdentifiers($project, $plainPassword);
        $this->assertAlphaNumericPassword($plainPassword);

        $connection = DB::connection('provisioner');
        $db = $project->db_name;
        $user = $project->db_user;

        $connection->statement("CREATE DATABASE IF NOT EXISTS `{$db}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $connection->statement("CREATE USER IF NOT EXISTS '{$user}'@'%' IDENTIFIED BY '{$plainPassword}'");
        $connection->statement("GRANT ALL PRIVILEGES ON `{$db}`.* TO '{$user}'@'%'");
        // Tanpa FLUSH PRIVILEGES: hanya perlu setelah DML langsung ke tabel
        // grant; CREATE/GRANT berlaku seketika (dan FLUSH butuh RELOAD).
    }

    public function drop(Project $project): void
    {
        $this->assertValidIdentifiers($project, null, true);

        $connection = DB::connection('provisioner');

        $connection->statement("DROP USER IF EXISTS '{$project->db_user}'@'%'");
        $connection->statement("DROP DATABASE IF EXISTS `{$project->db_name}`");
    }

    public function databaseExists(string $dbName): bool
    {
        if (! preg_match(self::DB_NAME_PATTERN, $dbName)) {
            return false;
        }

        $row = DB::connection('provisioner')->selectOne(
            'SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?',
            [$dbName]
        );

        return $row !== null;
    }

    private function assertValidIdentifiers(Project $project, ?string $password, bool $allowMissingPassword = false): void
    {
        if (! preg_match(self::DB_NAME_PATTERN, (string) $project->db_name)) {
            throw new InvalidArgumentException('db_name tenant tidak valid: '.$project->db_name);
        }

        if (! preg_match(self::DB_USER_PATTERN, (string) $project->db_user)) {
            throw new InvalidArgumentException('db_user tenant tidak valid: '.$project->db_user);
        }

        if (! $allowMissingPassword && ($password === null || $password === '')) {
            throw new InvalidArgumentException('Password tenant kosong.');
        }
    }

    private function assertAlphaNumericPassword(string $password): void
    {
        if (! preg_match('/^[A-Za-z0-9]{20,64}$/', $password)) {
            throw new InvalidArgumentException('Password tenant harus alfanumerik 20-64 karakter.');
        }
    }
}

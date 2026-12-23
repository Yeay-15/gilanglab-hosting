<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Services\Database\TenantDatabaseProvisioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use Tests\TestCase;

/**
 * Integrasi provisioning sungguhan ke MariaDB dev (koneksi `provisioner`).
 * Di suite sqlite biasa test ini langsung skip bila MySQL tidak terjangkau.
 */
class TenantProvisionerIntegrationTest extends TestCase
{
    public function test_provision_creates_usable_tenant_database_and_drop_removes_it(): void
    {
        // Koneksi provisioner sengaja tanpa database default (config/database.php),
        // jadi override DB_DATABASE=:memory: dari phpunit tidak berpengaruh.
        DB::purge('provisioner');

        try {
            DB::connection('provisioner')->getPdo();
        } catch (\Throwable) {
            $this->markTestSkipped('Koneksi provisioner (MySQL) tidak tersedia di environment ini.');
        }

        $provisioner = app(TenantDatabaseProvisioner::class);
        $project = new Project([
            'db_name' => 'tenant_9999_ab12',
            'db_user' => 'u_9999_ab12',
        ]);
        $password = Str::random(24);

        try {
            $provisioner->provision($project, $password);
            $this->assertTrue($provisioner->databaseExists('tenant_9999_ab12'));

            // Login sebagai user tenant: hanya boleh ke DB tenant-nya.
            $cfg = config('database.connections.provisioner');
            $pdo = new PDO(
                "mysql:host={$cfg['host']};port={$cfg['port']};dbname=tenant_9999_ab12;charset=utf8mb4",
                'u_9999_ab12',
                $password,
            );
            $pdo->exec('CREATE TABLE probe (id INT PRIMARY KEY)');
            $pdo->exec('DROP TABLE probe');

            $this->assertTrue(true);
        } finally {
            $provisioner->drop($project);
        }

        $this->assertFalse($provisioner->databaseExists('tenant_9999_ab12'));
    }
}

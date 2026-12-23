<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectDomain;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectConstraintsTest extends TestCase
{
    use RefreshDatabase;

    private function makeProject(User $user, array $overrides = []): Project
    {
        return Project::create(array_merge([
            'user_id' => $user->id,
            'name' => 'Toko Uji',
            'slug' => 'toko-uji',
            'git_repo_url' => 'https://github.com/example/toko-uji.git',
            'container_name' => 'tenant_1_app',
            'network_name' => 'tenant_1_net',
            'db_name' => 'tenant_1_abcd',
            'db_user' => 'u_1_abcd',
        ], $overrides));
    }

    public function test_project_slug_and_container_name_are_unique(): void
    {
        $user = User::factory()->create();
        $this->makeProject($user);

        try {
            $this->makeProject($user, [
                'slug' => 'toko-lain',
                'container_name' => 'tenant_1_app', // duplikat
                'network_name' => 'tenant_2_net',
                'db_name' => 'tenant_2_abcd',
                'db_user' => 'u_2_abcd',
            ]);
            $this->fail('container_name duplikat seharusnya gagal');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        $this->expectException(QueryException::class);
        $this->makeProject($user); // slug + semua nama duplikat
    }

    public function test_project_domain_is_unique_across_projects(): void
    {
        $user = User::factory()->create();
        $project = $this->makeProject($user);
        ProjectDomain::create([
            'project_id' => $project->id,
            'domain' => 'toko-uji.gilanglab.web.id',
            'type' => 'subdomain',
            'is_primary' => true,
        ]);

        $this->expectException(QueryException::class);
        ProjectDomain::create([
            'project_id' => $project->id,
            'domain' => 'toko-uji.gilanglab.web.id',
            'type' => 'subdomain',
        ]);
    }

    public function test_encrypted_casts_roundtrip(): void
    {
        $user = User::factory()->create();
        $project = $this->makeProject($user, [
            'db_password_encrypted' => 'super-secret-password',
            'env_encrypted' => ['APP_NAME' => 'Toko Uji', 'FOO' => 'bar'],
        ]);

        $fresh = Project::find($project->id);
        $this->assertSame('super-secret-password', $fresh->db_password_encrypted);
        $this->assertSame(['APP_NAME' => 'Toko Uji', 'FOO' => 'bar'], $fresh->env_encrypted);

        // Nilai mentah di DB tidak boleh berupa plaintext.
        $raw = DB::table('projects')->where('id', $project->id)->first();
        $this->assertStringNotContainsString('super-secret-password', $raw->db_password_encrypted);
        $this->assertStringNotContainsString('APP_NAME', $raw->env_encrypted);
    }
}

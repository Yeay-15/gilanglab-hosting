<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        // role tidak fillable: set langsung lewat jalur eksplisit.
        $user->forceFill(['role' => $role])->save();

        return $user->fresh();
    }

    public function test_guest_is_redirected_to_login_from_admin(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_client_gets_forbidden_on_admin(): void
    {
        $client = $this->makeUser('client');

        $this->actingAs($client)
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_admin_can_access_admin_dashboard(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk();
    }

    public function test_new_registered_user_defaults_to_client_role(): void
    {
        $this->post(route('register'), [
            'name' => 'Client Baru',
            'email' => 'client-baru@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('users', [
            'email' => 'client-baru@example.com',
            'role' => 'client',
        ]);
    }
}

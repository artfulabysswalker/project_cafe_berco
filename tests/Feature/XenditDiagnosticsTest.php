<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Endpoint diagnostik /xendit/test tidak boleh terbuka publik (BUG-05):
 * tamu diarahkan ke login, non-admin dapat 403, admin boleh di environment
 * non-produksi.
 */
class XenditDiagnosticsTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $roleName): User
    {
        $role = Role::firstOrCreate(['role_name' => $roleName]);

        return User::factory()->create([
            'id_role' => $role->id_role,
            'is_guest' => false,
        ]);
    }

    public function test_guest_is_redirected_from_xendit_diagnostic(): void
    {
        $this->get('/xendit/test')
            ->assertRedirect(route('login'));
    }

    public function test_non_admin_cannot_access_xendit_diagnostic(): void
    {
        $this->actingAs($this->userWithRole('Cashier'))
            ->get('/xendit/test')
            ->assertForbidden();
    }

    public function test_admin_can_access_xendit_diagnostic_outside_production(): void
    {
        $this->actingAs($this->userWithRole('Admin'))
            ->get('/xendit/test')
            ->assertOk()
            ->assertJsonStructure(['status', 'message', 'config']);
    }

    public function test_xendit_diagnostic_returns_404_in_production(): void
    {
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->actingAs($this->userWithRole('Admin'))
                ->get('/xendit/test')
                ->assertNotFound();
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }
}
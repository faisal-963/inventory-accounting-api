<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Admin endpoints for managing users and their roles (permission users.manage). */
class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->withRole('admin')->create();
        Sanctum::actingAs($this->admin);
    }

    #[Test]
    public function an_admin_creates_a_user_with_roles_who_can_then_log_in(): void
    {
        $this->postJson('/api/users', [
            'name' => 'New Storekeeper',
            'email' => 'new@example.com',
            'password' => 'secret123',
            'roles' => ['storekeeper'],
        ])->assertCreated()
            ->assertJsonPath('data.roles.0.name', 'storekeeper')
            ->assertJsonMissingPath('data.password');

        $this->postJson('/api/login', ['email' => 'new@example.com', 'password' => 'secret123'])->assertOk();
    }

    #[Test]
    public function creating_a_user_validates_password_strength_unknown_roles_and_duplicate_email(): void
    {
        $this->postJson('/api/users', [
            'name' => 'X',
            'email' => $this->admin->email,
            'password' => 'short',
            'roles' => ['superuser'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password', 'roles.0']);
    }

    #[Test]
    public function an_admin_changes_a_users_roles(): void
    {
        $user = User::factory()->withRole('viewer')->create();

        $this->patchJson("/api/users/{$user->id}", ['roles' => ['accountant']])
            ->assertOk()
            ->assertJsonPath('data.roles', [['name' => 'accountant', 'label' => 'Accountant']]);

        $this->assertTrue($user->refreshGrants()->hasPermission('journal.view'));
    }

    #[Test]
    public function deactivating_a_user_revokes_all_their_tokens(): void
    {
        $user = User::factory()->withRole('viewer')->create();
        $user->createToken('phone');
        $user->createToken('laptop');

        $this->patchJson("/api/users/{$user->id}", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertSame(0, PersonalAccessToken::where('tokenable_id', $user->id)->count());
    }

    #[Test]
    public function an_admin_cannot_lock_themselves_out(): void
    {
        $this->patchJson("/api/users/{$this->admin->id}", ['is_active' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_active' => 'You cannot deactivate your own account.']);

        $this->patchJson("/api/users/{$this->admin->id}", ['roles' => ['viewer']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['roles' => 'You cannot remove your own admin role.']);
    }

    #[Test]
    public function roles_endpoint_lists_each_role_with_its_grants(): void
    {
        $this->getJson('/api/roles')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'admin')
            ->assertJsonPath('data.0.grants', ['*']);
    }

    #[Test]
    public function a_password_reset_by_an_admin_ends_the_users_existing_sessions(): void
    {
        $user = User::factory()->withRole('viewer')->create();
        $user->createToken('laptop');

        $this->patchJson("/api/users/{$user->id}", ['password' => 'fresh-secret-9'])->assertOk();

        $this->assertSame(0, $user->tokens()->count());
    }
}

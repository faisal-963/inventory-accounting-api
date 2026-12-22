<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Token authentication with Laravel Sanctum: POST /api/login issues a bearer
 * token; every other endpoint requires one (auth:sanctum).
 */
class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public static function protectedRoutes(): array
    {
        return [
            'list products' => ['GET', '/api/products'],
            'create product' => ['POST', '/api/products'],
            'product batches' => ['GET', '/api/products/ANY-SKU/batches'],
            'list warehouses' => ['GET', '/api/warehouses'],
            'list movements' => ['GET', '/api/stock/movements'],
            'receive stock' => ['POST', '/api/stock/receipts'],
            'issue stock' => ['POST', '/api/stock/issues'],
            'transfer stock' => ['POST', '/api/stock/transfers'],
            'adjust stock' => ['POST', '/api/stock/adjustments'],
            'journal entries' => ['GET', '/api/journal-entries'],
            'inventory valuation' => ['GET', '/api/reports/inventory-valuation'],
            'trial balance' => ['GET', '/api/reports/trial-balance'],
            'logout' => ['POST', '/api/logout'],
            'current user' => ['GET', '/api/me'],
            'list users' => ['GET', '/api/users'],
            'create user' => ['POST', '/api/users'],
            'update user' => ['PATCH', '/api/users/1'],
            'list roles' => ['GET', '/api/roles'],
        ];
    }

    #[Test]
    #[DataProvider('protectedRoutes')]
    public function protected_routes_return_401_without_a_token(string $method, string $uri): void
    {
        $this->json($method, $uri)
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    #[Test]
    public function a_client_that_does_not_ask_for_json_also_gets_401(): void
    {
        // e.g. `curl http://localhost/api/products` without an Accept header.
        // Regression: Laravel's default guest redirect to route('login') caused a 500 here.
        $this->get('/api/products')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    #[Test]
    public function login_returns_a_bearer_token_for_valid_credentials(): void
    {
        User::factory()->withRole('viewer')->create(['email' => 'demo@example.com', 'password' => 'password']);

        $response = $this->postJson('/api/login', [
            'email' => 'demo@example.com',
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonStructure(['token', 'expires_at']);

        $this->assertSame(1, PersonalAccessToken::count());
    }

    #[Test]
    public function the_issued_token_gives_access_to_protected_routes(): void
    {
        User::factory()->withRole('viewer')->create(['email' => 'demo@example.com', 'password' => 'password']);

        $token = $this->postJson('/api/login', ['email' => 'demo@example.com', 'password' => 'password'])
            ->json('token');

        $this->withToken($token)
            ->getJson('/api/warehouses')
            ->assertOk();
    }

    #[Test]
    public function login_with_a_wrong_password_returns_422_and_no_token(): void
    {
        User::factory()->withRole('viewer')->create(['email' => 'demo@example.com', 'password' => 'password']);

        $this->postJson('/api/login', ['email' => 'demo@example.com', 'password' => 'wrong-password'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email')
            ->assertJsonMissingPath('token');

        $this->assertSame(0, PersonalAccessToken::count());
    }

    #[Test]
    public function login_with_an_unknown_email_returns_422(): void
    {
        $this->postJson('/api/login', ['email' => 'nobody@example.com', 'password' => 'password'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    #[Test]
    public function logout_revokes_the_current_token(): void
    {
        User::factory()->withRole('viewer')->create(['email' => 'demo@example.com', 'password' => 'password']);
        $token = $this->postJson('/api/login', ['email' => 'demo@example.com', 'password' => 'password'])
            ->json('token');

        $this->withToken($token)->postJson('/api/logout')->assertOk();

        $this->assertSame(0, PersonalAccessToken::count());
    }

    #[Test]
    public function a_deactivated_user_cannot_log_in(): void
    {
        User::factory()->withRole('admin')->inactive()->create(['email' => 'demo@example.com', 'password' => 'password']);

        $this->postJson('/api/login', ['email' => 'demo@example.com', 'password' => 'password'])
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'This account has been deactivated.');

        $this->assertSame(0, PersonalAccessToken::count());
    }

    #[Test]
    public function an_existing_token_stops_working_once_the_user_is_deactivated(): void
    {
        $user = User::factory()->withRole('admin')->create(['email' => 'demo@example.com', 'password' => 'password']);
        $token = $this->postJson('/api/login', ['email' => 'demo@example.com', 'password' => 'password'])->json('token');

        $user->update(['is_active' => false]);

        $this->withToken($token)->getJson('/api/products')
            ->assertForbidden()
            ->assertJsonPath('message', 'This account has been deactivated.');
        $this->assertSame(0, PersonalAccessToken::count(), 'The token is revoked on first use after deactivation.');
    }

    #[Test]
    public function tokens_expire_after_the_configured_lifetime(): void
    {
        config(['sanctum.expiration' => 60]);
        User::factory()->withRole('viewer')->create(['email' => 'demo@example.com', 'password' => 'password']);
        $token = $this->postJson('/api/login', ['email' => 'demo@example.com', 'password' => 'password'])->json('token');

        $this->withToken($token)->getJson('/api/me')->assertOk();

        $this->travel(61)->minutes();
        $this->app['auth']->forgetGuards(); // a new request in real life: no cached user

        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }
}

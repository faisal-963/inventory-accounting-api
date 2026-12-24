<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Role-based access: which role may call which endpoint.
 *
 * The matrix sends a request with an empty body. An allowed request reaches the
 * controller (200, or 422 from validation for writes); a denied one stops at the
 * "can:" middleware with 403 before any validation runs.
 */
class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ChartOfAccountsSeeder::class, RolesAndPermissionsSeeder::class]);
    }

    private const ENDPOINTS = [
        'list categories' => ['GET', '/api/categories'],
        'create category' => ['POST', '/api/categories'],
        'list products' => ['GET', '/api/products'],
        'create product' => ['POST', '/api/products'],
        'list warehouses' => ['GET', '/api/warehouses'],
        'create warehouse' => ['POST', '/api/warehouses'],
        'list suppliers' => ['GET', '/api/suppliers'],
        'create supplier' => ['POST', '/api/suppliers'],
        'list purchase orders' => ['GET', '/api/purchase-orders'],
        'create purchase order' => ['POST', '/api/purchase-orders'],
        'list accounts' => ['GET', '/api/accounts'],
        'create account' => ['POST', '/api/accounts'],
        'list movements' => ['GET', '/api/stock/movements'],
        'receive' => ['POST', '/api/stock/receipts'],
        'issue' => ['POST', '/api/stock/issues'],
        'transfer' => ['POST', '/api/stock/transfers'],
        'adjust' => ['POST', '/api/stock/adjustments'],
        'journal' => ['GET', '/api/journal-entries'],
        'valuation' => ['GET', '/api/reports/inventory-valuation'],
        'trial balance' => ['GET', '/api/reports/trial-balance'],
        'low stock' => ['GET', '/api/reports/low-stock'],
        'buying needs' => ['GET', '/api/reports/buying-needs'],
        'abc' => ['GET', '/api/reports/abc'],
        'stock ageing' => ['GET', '/api/reports/stock-ageing'],
        'value by month' => ['GET', '/api/reports/value-by-month'],
        'list users' => ['GET', '/api/users'],
        'list roles' => ['GET', '/api/roles'],
    ];

    /** Endpoints each role may use; everything else must be 403. */
    private const ALLOWED = [
        'admin' => '*',
        'storekeeper' => [
            'list categories', 'create category', 'list products', 'create product', 'list warehouses',
            'list suppliers', 'list purchase orders', 'list movements', 'receive', 'issue', 'transfer',
        ],
        'accountant' => [
            'list categories', 'list products', 'list warehouses', 'list suppliers', 'create supplier',
            'list accounts', 'create account', 'list movements', 'adjust', 'journal', 'valuation',
            'trial balance', 'low stock', 'list purchase orders', 'create purchase order', 'buying needs', 'abc', 'stock ageing', 'value by month',
        ],
        'viewer' => [
            'list categories', 'list products', 'list warehouses', 'list suppliers', 'list accounts',
            'list movements', 'valuation', 'trial balance', 'low stock', 'list purchase orders', 'buying needs', 'abc', 'stock ageing', 'value by month',
        ],
    ];

    public static function matrix(): iterable
    {
        foreach (self::ALLOWED as $role => $allowed) {
            foreach (self::ENDPOINTS as $name => [$method, $uri]) {
                $isAllowed = $allowed === '*' || in_array($name, $allowed, true);
                yield "{$role} ".($isAllowed ? 'may' : 'may not')." {$name}" => [$role, $method, $uri, $isAllowed];
            }
        }
    }

    #[Test]
    #[DataProvider('matrix')]
    public function each_role_can_reach_only_its_endpoints(string $role, string $method, string $uri, bool $allowed): void
    {
        Sanctum::actingAs(User::factory()->withRole($role)->create());

        $status = $this->json($method, $uri)->status();

        if ($allowed) {
            $this->assertContains($status, [200, 422], "{$role} should be allowed {$method} {$uri}, got {$status}.");
        } else {
            $this->assertSame(403, $status, "{$role} should be denied {$method} {$uri}.");
        }
    }

    #[Test]
    public function a_user_without_any_role_is_denied_everything(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/products')->assertForbidden();
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.permissions', []);
    }

    #[Test]
    public function wildcard_grants_cover_every_permission_under_the_prefix(): void
    {
        $accountant = User::factory()->withRole('accountant')->create(); // granted "reports.*"

        $this->assertTrue($accountant->hasPermission('reports.view'));
        $this->assertTrue($accountant->hasPermission('reports.anything.deeper'));
        $this->assertFalse($accountant->hasPermission('reportsx.view'));
        $this->assertFalse($accountant->hasPermission('stock.issue'));

        $admin = User::factory()->withRole('admin')->create(); // granted "*"
        $this->assertTrue($admin->hasPermission('users.manage'));
    }

    #[Test]
    public function me_returns_roles_and_expanded_permissions(): void
    {
        Sanctum::actingAs(User::factory()->withRole('storekeeper')->create(['name' => 'Sami']));

        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.name', 'Sami')
            ->assertJsonPath('data.roles.0.name', 'storekeeper')
            ->assertJsonPath('data.permissions', [
                'products.view', 'products.manage', 'warehouses.view', 'suppliers.view',
                'purchases.view', 'stock.view', 'stock.receive', 'stock.issue', 'stock.transfer',
            ]);
    }

    #[Test]
    public function a_user_with_two_roles_gets_the_union_of_their_permissions(): void
    {
        $user = User::factory()->withRole('storekeeper')->withRole('accountant')->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/stock/receipts')->assertUnprocessable(); // storekeeper part
        $this->getJson('/api/journal-entries')->assertOk();         // accountant part
        $this->getJson('/api/users')->assertForbidden();            // neither
    }
}

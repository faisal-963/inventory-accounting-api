<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /** One demo account per role; the password for all of them is "password". */
    public const DEMO_USERS = [
        'demo@example.com' => ['Demo Admin', 'admin'],
        'storekeeper@example.com' => ['Sami Storekeeper', 'storekeeper'],
        'accountant@example.com' => ['Lina Accountant', 'accountant'],
        'viewer@example.com' => ['Omar Viewer', 'viewer'],
    ];

    public function run(): void
    {
        $this->call([ChartOfAccountsSeeder::class, RolesAndPermissionsSeeder::class]);

        foreach (self::DEMO_USERS as $email => [$name, $role]) {
            $user = User::firstOrCreate(['email' => $email], ['name' => $name, 'password' => 'password']);
            $user->roles()->syncWithoutDetaching(Role::where('name', $role)->pluck('id'));
        }

        Warehouse::firstOrCreate(['code' => 'MAIN'], ['name' => 'Main Warehouse']);
        Warehouse::firstOrCreate(['code' => 'WS2'], ['name' => 'Workshop Store']);

        $category = fn (string $name) => Category::firstOrCreate(['name' => $name])->id;

        Supplier::firstOrCreate(['code' => 'SUP-001'], ['name' => 'Northline Profiles', 'phone' => '+1 555 0101', 'email' => 'sales@northline.example']);
        Supplier::firstOrCreate(['code' => 'SUP-002'], ['name' => 'ClearView Glass', 'phone' => '+1 555 0102', 'email' => 'orders@clearview.example']);

        Product::firstOrCreate(['sku' => 'PRF-6000-WH'], ['name' => 'Window frame profile 6m, white', 'unit' => 'bar', 'category_id' => $category('Profiles'), 'reorder_level' => 30]);
        Product::firstOrCreate(['sku' => 'GLS-4MM'], ['name' => 'Clear glass 4mm', 'unit' => 'm2', 'category_id' => $category('Glass'), 'reorder_level' => 10]);
        Product::firstOrCreate(['sku' => 'HNG-STD'], ['name' => 'Standard hinge', 'unit' => 'pcs', 'category_id' => $category('Hardware'), 'reorder_level' => 25]);
    }
}

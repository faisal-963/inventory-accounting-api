<?php

namespace Database\Seeders;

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

        Supplier::firstOrCreate(['code' => 'SUP-001'], ['name' => 'Northline Profiles', 'phone' => '+1 555 0101', 'email' => 'sales@northline.example']);
        Supplier::firstOrCreate(['code' => 'SUP-002'], ['name' => 'ClearView Glass', 'phone' => '+1 555 0102', 'email' => 'orders@clearview.example']);
        Supplier::firstOrCreate(['code' => 'SUP-003'], ['name' => 'Ironbridge Hardware', 'phone' => '+1 555 0103', 'email' => 'hello@ironbridge.example']);

        $this->call(DemoMovementsSeeder::class); // the products and their movements
    }
}

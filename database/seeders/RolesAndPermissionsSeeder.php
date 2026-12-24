<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * The default roles. Grants can be exact ("stock.issue") or wildcards ("stock.*", "*").
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public const ROLES = [
        'admin' => ['Administrator', ['*']],
        'storekeeper' => ['Storekeeper', [
            'products.*', 'warehouses.view', 'suppliers.view', 'purchases.view', 'stock.view',
            'stock.receive', 'stock.issue', 'stock.transfer',
        ]],
        'accountant' => ['Accountant', [
            'products.view', 'warehouses.view', 'suppliers.*', 'purchases.*', 'accounts.*', 'stock.view',
            'stock.adjust', 'journal.view', 'reports.*',
        ]],
        'viewer' => ['Viewer (read only)', [
            'products.view', 'warehouses.view', 'suppliers.view', 'purchases.view', 'accounts.view', 'stock.view', 'reports.view',
        ]],
    ];

    public function run(): void
    {
        foreach (self::ROLES as $name => [$label, $grants]) {
            $role = Role::updateOrCreate(['name' => $name], ['label' => $label]);

            $ids = collect($grants)->map(fn (string $grant) => Permission::firstOrCreate(['name' => $grant])->id);
            $role->permissions()->sync($ids);
        }
    }
}

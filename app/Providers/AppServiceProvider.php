<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Store and expose "stock_movement" instead of the PHP class name as journal_entries.source_type.
        Relation::enforceMorphMap([
            'stock_movement' => StockMovement::class,
            'user' => User::class, // Sanctum tokens are morphed to the user
        ]);

        // Each permission is a Gate ability, so routes can use ->can('stock.issue')
        // and code can use Gate::allows() / $user->can(). Inactive users get nothing.
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user) => $user->is_active && $user->hasPermission($permission->value));
        }
    }
}

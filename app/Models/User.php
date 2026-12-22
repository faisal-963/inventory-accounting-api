<?php

namespace App\Models;

use App\Enums\Permission as PermissionName;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /** Same default as the column, so a freshly created user is active before it is reloaded. */
    protected $attributes = ['is_active' => true];

    /** Granted permission names, loaded once per request. */
    private ?Collection $grants = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    public function hasRole(string $name): bool
    {
        return $this->roles->contains('name', $name);
    }

    /**
     * True when any of the user's roles grants the permission, either exactly or
     * through a wildcard: "stock.issue" is covered by "stock.issue", "stock.*" or "*".
     */
    public function hasPermission(string $permission): bool
    {
        $grants = $this->grants();

        if ($grants->contains('*') || $grants->contains($permission)) {
            return true;
        }

        // Walk up the hierarchy: "a.b.c" → "a.b.*" → "a.*".
        $segments = explode('.', $permission);
        while (array_pop($segments) !== null && $segments) {
            if ($grants->contains(implode('.', $segments).'.*')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Wildcards expanded to the concrete permissions the API checks.
     * Used by GET /api/me so the dashboard can hide what the user may not do.
     *
     * @return list<string>
     */
    public function effectivePermissions(): array
    {
        return array_values(array_filter(PermissionName::names(), fn (string $p) => $this->hasPermission($p)));
    }

    /** Forget cached grants, e.g. after roles changed. */
    public function refreshGrants(): static
    {
        $this->grants = null;
        $this->unsetRelation('roles');

        return $this;
    }

    private function grants(): Collection
    {
        return $this->grants ??= $this->roles()
            ->with('permissions:id,name')
            ->get()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('name'))
            ->unique()
            ->values();
    }
}

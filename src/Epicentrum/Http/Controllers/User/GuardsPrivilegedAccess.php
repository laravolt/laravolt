<?php

declare(strict_types=1);

namespace Laravolt\Epicentrum\Http\Controllers\User;

use Illuminate\Database\Eloquent\Model;
use Laravolt\Platform\Enums\Permission;

/**
 * Keeps a user manager from reaching permissions of Laravolt itself ('*',
 * roles, settings, ...) that they do not have. Permissions of the application
 * are not limited: handing out roles is what a user manager does.
 */
trait GuardsPrivilegedAccess
{
    /**
     * @param  mixed  $roles  the value given to roles()->sync()
     */
    protected function guardRoles(mixed $roles): void
    {
        // Like sync(): the key is the id when the value is an array.
        $ids = collect($roles)->map(fn ($value, $key) => is_array($value) ? $key : $value)->filter()->values();

        $this->guardPermissionsOf(app('laravolt.epicentrum.role')->newQuery()->with('permissions')->findMany($ids->all()));
    }

    protected function guardTarget(Model $user): void
    {
        $this->guardPermissionsOf($user->roles()->with('permissions')->get());
    }

    private function guardPermissionsOf(iterable $roles): void
    {
        $actor = auth()->user();

        if ($actor?->hasPermission(Permission::ANY)) {
            return;
        }

        $missing = collect($roles)
            ->flatMap(fn (Model $role) => $role->permissions->pluck('name'))
            ->filter(fn ($name) => $name === Permission::ANY || str_starts_with((string) $name, 'laravolt::'))
            ->reject(fn ($name) => (bool) $actor?->hasPermission($name));

        abort_unless($missing->isEmpty(), 403);
    }
}

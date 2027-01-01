<?php

declare(strict_types=1);

namespace Laravolt\Epicentrum\Http\Controllers\User;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Laravolt\Platform\Enums\Permission;

/**
 * Keeps a user or role manager from reaching permissions of Laravolt itself
 * ('*', roles, settings, ...) that they do not have. Permissions of the
 * application are not limited: handing them out is what these managers do.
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

    protected function guardRole(Model $role): void
    {
        $this->guardPermissionsOf([$role->load('permissions')]);
    }

    /**
     * Save a role, and undo it when the role got permissions its editor does
     * not have. Looks at the saved role, so every way to name a permission
     * (id, name, ...) is covered.
     *
     * @param  Closure(): mixed  $save
     * @param  Closure(mixed): ?Model  $find  reads the saved role again, given the result of $save
     */
    protected function guardRoleChange(Closure $save, Closure $find): void
    {
        // Read first: saving may change the permissions of the editor.
        $held = $this->heldPermissions();

        $role = app('laravolt.epicentrum.role')->getConnection()->transaction(function () use ($save, $find, $held) {
            $role = $find($save());

            // A role that cannot be read again cannot be checked either.
            abort_if($role === null && ! in_array(Permission::ANY, $held, true), 403);
            $this->abortOnMissing($role === null ? [] : [$role->load('permissions')], $held);

            return $role;
        });

        // Saving clears these too, but before the commit: another request may
        // have cached the old permissions in between.
        $this->forgetPermissionsOf($role === null ? [] : $this->userKeysOf($role));
    }

    /**
     * @return array<int, int|string>
     */
    protected function userKeysOf(Model $role): array
    {
        return $role->users()->get()->map(fn (Model $user) => $user->getKey())->all();
    }

    /**
     * @param  iterable<int, int|string>  $userKeys
     */
    protected function forgetPermissionsOf(iterable $userKeys): void
    {
        foreach ($userKeys as $key) {
            Cache::forget("users.{$key}.permissions");
        }
    }

    private function guardPermissionsOf(iterable $roles): void
    {
        $this->abortOnMissing($roles, $this->heldPermissions());
    }

    /**
     * @return array<int, string>
     */
    private function heldPermissions(): array
    {
        return collect(auth()->user()?->permissions())->pluck('name')->all();
    }

    /**
     * @param  array<int, string>  $held
     */
    private function abortOnMissing(iterable $roles, array $held): void
    {
        if (in_array(Permission::ANY, $held, true)) {
            return;
        }

        $missing = collect($roles)
            ->flatMap(fn (Model $role) => $role->permissions->pluck('name'))
            ->filter(fn ($name) => $name === Permission::ANY || str_starts_with((string) $name, 'laravolt::'))
            ->diff($held);

        abort_unless($missing->isEmpty(), 403);
    }
}

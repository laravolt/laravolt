<?php

declare(strict_types=1);

namespace Laravolt\Platform\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Acl
{
    /**
     * All of the registered permissions.
     *
     * @var array
     */
    protected $permissions = [];

    public function permissions(): array
    {
        return $this->permissions;
    }

    public function clearPermissions(): self
    {
        $this->permissions = [];

        return $this;
    }

    public function registerPermission($permission): self
    {
        $this->permissions = array_unique(array_merge($this->permissions, (array) $permission));

        return $this;
    }

    public function syncPermission($refresh = false): Collection
    {
        $items = DB::transaction(function () {
            $items = collect();
            foreach ($this->permissions() as $name) {
                $permission = app(config('laravolt.epicentrum.models.permission'))->firstOrNew(['name' => $name]);
                $status = 'No Change';

                if (! $permission->exists) {
                    $permission->save();
                    $status = 'New';
                }

                $items->push(['id' => $permission->getKey(), 'name' => $name, 'status' => $status]);
            }

            // delete unused permissions
            $permissions = $this->permissions();
            $permissions[] = '*';
            $unusedPermissions = app(config('laravolt.epicentrum.models.permission'))
                ->whereNotIn('name', $permissions)
                ->get();

            foreach ($unusedPermissions as $permission) {
                $items->push(['id' => $permission->getKey(), 'name' => $permission->name, 'status' => 'Deleted']);
                $permission->delete();
            }

            $items = $items->sortBy('name');

            return $items;
        });

        // Never empty the table: the roles would lose their permissions.
        if ($refresh) {
            $this->forgetCachedPermissions();
        }

        return $items;
    }

    /**
     * Make every user load their permissions again.
     */
    private function forgetCachedPermissions(): void
    {
        $user = app(config('laravolt.epicentrum.models.user'));
        $key = $user->getKeyName();

        $user->newQueryWithoutScopes()->toBase()->select($key)->chunkById(1000, function ($users) use ($key): void {
            foreach ($users as $row) {
                Cache::forget("users.{$row->{$key}}.permissions");
            }
        }, $key);
    }
}

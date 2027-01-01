<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\Platform;

use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Cache;
use Laravolt\Epicentrum\Repositories\RoleRepository;
use Laravolt\Epicentrum\Repositories\RoleRepositoryInterface;
use Laravolt\Platform\Enums\Permission;
use Laravolt\Platform\Models\Role;
use Laravolt\Platform\Models\User;
use Laravolt\Platform\Providers\PlatformServiceProvider;
use Laravolt\Tests\AppTestCase;

class RoleManagerTest extends AppTestCase
{
    private Role $adminRole;

    private Role $staffRole;

    private User $admin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(VerifyCsrfToken::class);
        Cache::flush();

        $this->adminRole = $this->role('admin', ['*']);
        $this->staffRole = $this->role('role-manager', [Permission::MANAGE_ROLE]);
        $this->admin = $this->person('admin', $this->adminRole);
        $this->staff = $this->person('staff', $this->staffRole);

        // Gates are made for the permissions that exist when the application starts.
        app(config('laravolt.epicentrum.models.permission'))->newQuery()->firstOrCreate(['name' => Permission::MANAGE_USER]);
        $provider = $this->app->getProvider(PlatformServiceProvider::class);
        (fn () => $this->bootAcl(app(GateContract::class)))->call($provider);
    }

    public function test_a_role_manager_cannot_give_their_own_role_laravolt_permissions(): void
    {
        foreach (['*', 'id', Permission::MANAGE_USER] as $permission) {
            $this->actingAs($this->fresh($this->staff))->get(route('epicentrum::users.index'))->assertForbidden();

            $value = $permission === 'id' ? $this->adminRole->permissions->first()->getKey() : $permission;
            $this->actingAs($this->fresh($this->staff))->put(route('epicentrum::roles.update', $this->staffRole->getKey()), [
                'name' => 'role-manager', 'permissions' => [$value],
            ])->assertForbidden();

            $this->assertSame([Permission::MANAGE_ROLE], $this->permissionsOf($this->staffRole), "permission: {$permission}");
            $this->actingAs($this->fresh($this->staff))->get(route('epicentrum::users.index'))->assertForbidden();
        }
    }

    public function test_a_role_manager_cannot_change_or_delete_the_administrator_role(): void
    {
        $this->actingAs($this->fresh($this->staff))->put(route('epicentrum::roles.update', $this->adminRole->getKey()), [
            'name' => 'admin', 'permissions' => [],
        ])->assertForbidden();
        $this->assertSame(['*'], $this->permissionsOf($this->adminRole));

        $this->actingAs($this->fresh($this->staff))->delete(route('epicentrum::roles.destroy', $this->adminRole->getKey()))->assertForbidden();
        $this->assertTrue(Role::query()->whereKey($this->adminRole->getKey())->exists());
    }

    public function test_a_role_manager_cannot_create_a_role_with_every_permission(): void
    {
        $this->actingAs($this->fresh($this->staff))->post(route('epicentrum::roles.store'), [
            'name' => 'new', 'permissions' => ['*'],
        ])->assertForbidden();

        $this->assertFalse(Role::query()->where('name', 'new')->exists());
    }

    public function test_a_role_manager_still_works_with_permissions_of_the_application(): void
    {
        $this->actingAs($this->fresh($this->staff))->post(route('epicentrum::roles.store'), [
            'name' => 'editor', 'permissions' => ['0', 'posts.edit', Permission::MANAGE_ROLE],
        ])->assertRedirect();
        $role = Role::query()->where('name', 'editor')->firstOrFail();
        $this->assertSame([Permission::MANAGE_ROLE, 'posts.edit'], $this->permissionsOf($role));

        $this->actingAs($this->fresh($this->staff))->put(route('epicentrum::roles.update', $role->getKey()), [
            'name' => 'writer', 'permissions' => ['posts.write'],
        ])->assertRedirect();
        $this->assertSame('writer', $role->fresh()->name);
        $this->assertSame(['posts.write'], $this->permissionsOf($role));

        $this->actingAs($this->fresh($this->staff))->delete(route('epicentrum::roles.destroy', $role->getKey()))->assertRedirect();
        $this->assertFalse(Role::query()->where('name', 'writer')->exists());
    }

    public function test_an_administrator_can_give_every_permission(): void
    {
        $this->actingAs($this->fresh($this->admin))->put(route('epicentrum::roles.update', $this->staffRole->getKey()), [
            'name' => 'role-manager', 'permissions' => ['*'],
        ])->assertRedirect();

        $this->assertSame(['*'], $this->permissionsOf($this->staffRole));
    }

    public function test_cached_permissions_are_cleared_again_after_the_role_is_committed(): void
    {
        $this->staffRole->addPermission(Permission::MANAGE_USER);
        $this->assertTrue($this->fresh($this->staff)->hasPermission(Permission::MANAGE_USER));

        // Another request caches the old permissions while the role is being saved.
        $key = "users.{$this->staff->getKey()}.permissions";
        $old = Cache::get($key);
        $this->assertCount(2, $old);
        app()->bind(RoleRepositoryInterface::class, fn () => new class($key, $old) extends RoleRepository
        {
            public function __construct(private string $key, private $old)
            {
                parent::__construct();
            }

            public function update($id, array $attributes)
            {
                return tap(parent::update($id, $attributes), fn () => Cache::put($this->key, $this->old, 3600));
            }
        });

        $this->actingAs($this->fresh($this->admin))->put(route('epicentrum::roles.update', $this->staffRole->getKey()), [
            'name' => 'role-manager', 'permissions' => [Permission::MANAGE_ROLE],
        ])->assertRedirect();

        $this->assertFalse($this->fresh($this->staff)->hasPermission(Permission::MANAGE_USER));
        $this->actingAs($this->fresh($this->staff))->get(route('epicentrum::users.index'))->assertForbidden();
    }

    public function test_cached_permissions_of_the_users_of_a_deleted_role_are_cleared(): void
    {
        $editor = $this->role('editor', ['posts.edit']);
        $member = $this->person('member', $editor);
        $this->assertTrue($this->fresh($member)->hasPermission('posts.edit'));

        $this->actingAs($this->fresh($this->staff))->delete(route('epicentrum::roles.destroy', $editor->getKey()))->assertRedirect();

        $this->assertFalse(Role::query()->whereKey($editor->getKey())->exists());
        $this->assertFalse($this->fresh($member)->hasPermission('posts.edit'));
    }

    public function test_the_saved_role_is_checked_when_the_repository_returns_something_else(): void
    {
        foreach ([false, true] as $renames) {
            app()->bind(RoleRepositoryInterface::class, fn () => new class($renames) extends RoleRepository
            {
                public function __construct(private bool $renames)
                {
                    parent::__construct();
                }

                public function create(array $attributes)
                {
                    parent::create($this->renames ? ['name' => 'renamed'] + $attributes : $attributes);

                    return true;
                }

                public function update($id, array $attributes)
                {
                    parent::update($id, $attributes);

                    return true;
                }
            });

            $this->actingAs($this->fresh($this->staff))->post(route('epicentrum::roles.store'), [
                'name' => 'new', 'permissions' => ['*'],
            ])->assertForbidden();
            $this->assertFalse(Role::query()->whereIn('name', ['new', 'renamed'])->exists(), "renames: {$renames}");

            $this->actingAs($this->fresh($this->staff))->put(route('epicentrum::roles.update', $this->staffRole->getKey()), [
                'name' => 'role-manager', 'permissions' => ['*'],
            ])->assertForbidden();
            $this->assertSame([Permission::MANAGE_ROLE], $this->permissionsOf($this->staffRole), "renames: {$renames}");

            $this->actingAs($this->fresh($this->admin))->post(route('epicentrum::roles.store'), [
                'name' => 'new', 'permissions' => ['*'],
            ])->assertRedirect();
            $this->assertTrue(Role::query()->whereIn('name', ['new', 'renamed'])->exists(), "renames: {$renames}");

            Role::query()->whereIn('name', ['new', 'renamed'])->delete();
            app()->forgetInstance(RoleRepositoryInterface::class);
        }
    }

    public function test_update_and_delete_act_on_the_role_that_was_checked(): void
    {
        $plain = Role::query()->create(['name' => 'plain']);
        app()->bind(RoleRepositoryInterface::class, fn () => new class($plain) extends RoleRepository
        {
            public function __construct(private Role $plain)
            {
                parent::__construct();
            }

            public function findById($id)
            {
                return $this->plain;
            }

            public function update($id, array $attributes)
            {
                $role = Role::query()->findOrFail($id);
                $role->syncPermission($attributes['permissions'] ?? []);

                return $role;
            }
        });

        $this->actingAs($this->fresh($this->staff))->put(route('epicentrum::roles.update', $this->adminRole->getKey()), [
            'name' => 'admin', 'permissions' => ['posts.edit'],
        ]);
        $this->actingAs($this->fresh($this->staff))->delete(route('epicentrum::roles.destroy', $this->adminRole->getKey()));

        $this->assertSame(['*'], $this->permissionsOf($this->adminRole));
        $this->assertTrue(Role::query()->whereKey($this->adminRole->getKey())->exists());
        $this->assertFalse(Role::query()->whereKey($plain->getKey())->exists());
    }

    private function role(string $name, array $permissions): Role
    {
        $role = Role::query()->create(['name' => $name]);
        $role->syncPermission($permissions);

        return $role;
    }

    private function person(string $name, Role $role): User
    {
        return tap(User::query()->forceCreate([
            'name' => $name, 'email' => $name.'@example.test', 'password' => 'first-password', 'status' => 'ACTIVE', 'timezone' => 'UTC',
        ]), fn (User $user) => $user->assignRole($role));
    }

    private function fresh(User $user): User
    {
        return User::query()->findOrFail($user->getKey());
    }

    private function permissionsOf(Role $role): array
    {
        return $role->permissions()->pluck('name')->sort()->values()->all();
    }
}

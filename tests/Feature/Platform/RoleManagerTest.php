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

        $this->adminRole = $this->role('admin', ['*']);
        $this->staffRole = $this->role('role-manager', [Permission::MANAGE_ROLE]);
        $this->admin = $this->user('admin', $this->adminRole);
        $this->staff = $this->user('staff', $this->staffRole);

        // Gates are made for the permissions that exist when the application starts.
        app(config('laravolt.epicentrum.models.permission'))->newQuery()->firstOrCreate(['name' => Permission::MANAGE_USER]);
        $provider = $this->app->getProvider(PlatformServiceProvider::class);
        (fn () => $this->bootAcl(app(GateContract::class)))->call($provider);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function privilegedPermissions(): array
    {
        return [
            'all permissions by name' => ['*'],
            'all permissions by id' => ['id'],
            'another Laravolt permission' => [Permission::MANAGE_USER],
        ];
    }

    /**
     * @dataProvider privilegedPermissions
     */
    public function test_a_role_manager_cannot_give_their_own_role_a_laravolt_permission_they_lack(string $kind): void
    {
        $permission = $kind === 'id' ? $this->adminRole->permissions()->firstOrFail()->getKey() : $kind;

        $this->actingAs($this->fresh($this->staff))->put(route('epicentrum::roles.update', $this->staffRole->getKey()), [
            'name' => 'role-manager', 'permissions' => [$permission],
        ])->assertForbidden();

        $this->assertSame([Permission::MANAGE_ROLE], $this->permissionsOf($this->staffRole));
        $this->actingAs($this->fresh($this->staff))->get(route('epicentrum::users.index'))->assertForbidden();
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

    public function test_the_cached_permissions_are_cleared_again_after_a_role_is_saved(): void
    {
        $this->staffRole->addPermission(Permission::MANAGE_USER);
        $this->assertTrue($this->fresh($this->staff)->hasPermission(Permission::MANAGE_USER));

        // Another request caches the old permissions while the role is saved, after the clear that saving makes.
        $key = "users.{$this->staff->getKey()}.permissions";
        $old = Cache::get($key);
        $this->assertCount(2, $old);
        $this->app->bind(RoleRepositoryInterface::class, fn () => new class($key, $old) extends RoleRepository
        {
            private string $key;

            private $old;

            public function __construct(string $key, $old)
            {
                parent::__construct();
                $this->key = $key;
                $this->old = $old;
            }

            public function update($id, array $attributes)
            {
                $role = parent::update($id, $attributes);
                Cache::put($this->key, $this->old, 3600);

                return $role;
            }
        });

        $this->actingAs($this->fresh($this->admin))->put(route('epicentrum::roles.update', $this->staffRole->getKey()), [
            'name' => 'role-manager', 'permissions' => [Permission::MANAGE_ROLE],
        ])->assertRedirect();

        $this->assertFalse($this->fresh($this->staff)->hasPermission(Permission::MANAGE_USER));
        $this->actingAs($this->fresh($this->staff))->get(route('epicentrum::users.index'))->assertForbidden();
    }

    public function test_the_cached_permissions_are_cleared_again_after_a_role_is_deleted(): void
    {
        $extra = $this->role('extra', [Permission::MANAGE_USER]);
        $this->staff->assignRole($extra);
        $this->assertTrue($this->fresh($this->staff)->hasPermission(Permission::MANAGE_USER));

        $key = "users.{$this->staff->getKey()}.permissions";
        $old = Cache::get($key);
        $this->assertCount(2, $old);
        $this->app->bind(RoleRepositoryInterface::class, fn () => new class($key, $old) extends RoleRepository
        {
            private string $key;

            private $old;

            public function __construct(string $key, $old)
            {
                parent::__construct();
                $this->key = $key;
                $this->old = $old;
            }

            public function delete($id)
            {
                $deleted = parent::delete($id);
                Cache::put($this->key, $this->old, 3600);

                return $deleted;
            }
        });

        $this->actingAs($this->fresh($this->admin))->delete(route('epicentrum::roles.destroy', $extra->getKey()))->assertRedirect();

        $this->assertFalse($this->fresh($this->staff)->hasPermission(Permission::MANAGE_USER));
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function repositoriesThatReturnOtherRoles(): array
    {
        return ['returns the value as saved' => [false], 'returns a role under another name' => [true]];
    }

    /**
     * @dataProvider repositoriesThatReturnOtherRoles
     */
    public function test_the_saved_role_is_checked_when_the_repository_returns_something_else(bool $renames): void
    {
        $this->app->bind(RoleRepositoryInterface::class, fn () => new class($renames) extends RoleRepository
        {
            private bool $renames;

            public function __construct(bool $renames)
            {
                parent::__construct();
                $this->renames = $renames;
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

        $this->actingAs($this->fresh($this->staff))->post(route('epicentrum::roles.store'), ['name' => 'new', 'permissions' => ['*']])->assertForbidden();
        $this->assertFalse(Role::query()->whereIn('name', ['new', 'renamed'])->exists());

        $this->actingAs($this->fresh($this->staff))->put(route('epicentrum::roles.update', $this->staffRole->getKey()), [
            'name' => 'role-manager', 'permissions' => ['*'],
        ])->assertForbidden();
        $this->assertSame([Permission::MANAGE_ROLE], $this->permissionsOf($this->staffRole));

        $this->actingAs($this->fresh($this->admin))->post(route('epicentrum::roles.store'), ['name' => 'new', 'permissions' => ['*']])->assertRedirect();
        $this->assertTrue(Role::query()->whereIn('name', ['new', 'renamed'])->exists());
    }

    public function test_the_role_that_was_checked_is_the_one_that_is_changed_and_deleted(): void
    {
        // The repository reads a different role than the one asked for.
        $plain = $this->role('plain', []);
        $this->app->bind(RoleRepositoryInterface::class, fn () => new class($plain) extends RoleRepository
        {
            private Role $plain;

            public function __construct(Role $plain)
            {
                parent::__construct();
                $this->plain = $plain;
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

    public function test_an_administrator_is_not_limited_when_they_delete_a_role(): void
    {
        $this->actingAs($this->fresh($this->admin))->delete(route('epicentrum::roles.destroy', $this->staffRole->getKey()))->assertRedirect();

        $this->assertFalse(Role::query()->whereKey($this->staffRole->getKey())->exists());
    }

    private function role(string $name, array $permissions): Role
    {
        $role = Role::query()->create(['name' => $name]);
        $role->syncPermission($permissions);

        return $role;
    }

    private function user(string $name, Role $role): User
    {
        $user = User::query()->forceCreate([
            'name' => $name, 'email' => $name.'@example.test', 'password' => 'first-password', 'status' => 'ACTIVE', 'timezone' => 'UTC',
        ]);
        $user->assignRole($role);

        return $user;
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

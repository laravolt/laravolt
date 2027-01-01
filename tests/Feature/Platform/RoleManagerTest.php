<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\Platform;

use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravolt\Epicentrum\Repositories\RoleRepository;
use Laravolt\Epicentrum\Repositories\RoleRepositoryInterface;
use Laravolt\Platform\Enums\Permission;
use Laravolt\Platform\Models\Role;
use Laravolt\Platform\Models\User;
use Laravolt\Platform\Providers\PlatformServiceProvider;
use Laravolt\Tests\AppTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class RoleManagerTest extends AppTestCase
{
    private Role $adminRole;

    private Role $staffRole;

    private RoleManagerUser $admin;

    private RoleManagerUser $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(VerifyCsrfToken::class);
        config(['auth.providers.users.model' => RoleManagerUser::class, 'laravolt.epicentrum.models.user' => RoleManagerUser::class]);
        Cache::flush();

        $this->adminRole = $this->role('admin', ['*']);
        $this->staffRole = $this->role('role-manager', [Permission::MANAGE_ROLE]);
        $this->admin = $this->user('admin', $this->adminRole);
        $this->staff = $this->user('staff', $this->staffRole);

        // Gates are made for the permissions that exist when the application starts.
        config('laravolt.epicentrum.models.permission')::query()->firstOrCreate(['name' => Permission::MANAGE_USER]);
        $provider = $this->app->getProvider(PlatformServiceProvider::class);
        (fn () => $this->bootAcl(app(GateContract::class)))->call($provider);
    }

    public static function laravoltPermissions(): array
    {
        return [
            'all permissions by name' => ['*'],
            'all permissions by id' => ['by-id'],
            'user manager permission by name' => [Permission::MANAGE_USER],
        ];
    }

    #[DataProvider('laravoltPermissions')]
    public function test_a_role_manager_cannot_give_their_own_role_a_laravolt_permission_they_lack(string $permission): void
    {
        $value = $permission === 'by-id' ? $this->adminRole->permissions()->first()->getKey() : $permission;

        $this->actingAs($this->fresh($this->staff))->put(route('epicentrum::roles.update', $this->staffRole->getKey()), [
            'name' => 'role-manager', 'permissions' => [$value],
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
            'name' => 'editor', 'permissions' => ['posts.edit', Permission::MANAGE_ROLE],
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

    public function test_an_administrator_may_give_every_permission(): void
    {
        $this->actingAs($this->fresh($this->admin))->put(route('epicentrum::roles.update', $this->staffRole->getKey()), [
            'name' => 'role-manager', 'permissions' => ['*'],
        ])->assertRedirect();

        $this->assertSame(['*'], $this->permissionsOf($this->staffRole));
    }

    public function test_the_cached_permissions_are_cleared_again_after_the_role_is_saved(): void
    {
        $this->staffRole->addPermission(Permission::MANAGE_USER);
        $this->assertTrue($this->fresh($this->staff)->can(Permission::MANAGE_USER));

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

        $this->assertFalse($this->fresh($this->staff)->can(Permission::MANAGE_USER));
        $this->actingAs($this->fresh($this->staff))->get(route('epicentrum::users.index'))->assertForbidden();
    }

    public function test_a_deleted_role_stops_working_even_when_the_permissions_were_cached_during_the_delete(): void
    {
        // The migrations cascade the pivot rows of a deleted role; SQLite needs the pragma for that, as in 8.x.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = ON');
        }

        $extra = $this->role('extra', ['posts.edit', Permission::MANAGE_USER]);
        $extra->users()->attach($this->staff);
        $this->assertTrue($this->fresh($this->staff)->can(Permission::MANAGE_USER));

        // Another request caches the old permissions while the role is being deleted.
        $key = "users.{$this->staff->getKey()}.permissions";
        $old = Cache::get($key);
        app()->bind(RoleRepositoryInterface::class, fn () => new class($key, $old) extends RoleRepository
        {
            public function __construct(private string $key, private $old)
            {
                parent::__construct();
            }

            public function delete($id)
            {
                return tap(parent::delete($id), fn () => Cache::put($this->key, $this->old, 3600));
            }
        });

        $this->actingAs($this->fresh($this->admin))->delete(route('epicentrum::roles.destroy', $extra->getKey()))->assertRedirect();

        $this->assertFalse(Role::query()->whereKey($extra->getKey())->exists());
        $this->assertFalse($this->fresh($this->staff)->can(Permission::MANAGE_USER));
    }

    public static function savedRoleChecks(): array
    {
        return ['repository returns the role' => [false], 'repository returns something else' => [true]];
    }

    #[DataProvider('savedRoleChecks')]
    public function test_the_saved_role_is_checked_when_the_repository_returns_something_else(bool $renames): void
    {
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

        $this->assertFalse(Role::query()->whereIn('name', ['new', 'renamed'])->exists());

        $this->actingAs($this->fresh($this->staff))->put(route('epicentrum::roles.update', $this->staffRole->getKey()), [
            'name' => 'role-manager', 'permissions' => ['*'],
        ])->assertForbidden();

        $this->assertSame([Permission::MANAGE_ROLE], $this->permissionsOf($this->staffRole));

        $this->actingAs($this->fresh($this->admin))->post(route('epicentrum::roles.store'), [
            'name' => 'new', 'permissions' => ['*'],
        ])->assertRedirect();

        $this->assertTrue(Role::query()->whereIn('name', ['new', 'renamed'])->exists());
    }

    public function test_update_and_destroy_change_and_delete_the_same_role_that_was_checked(): void
    {
        $plain = $this->role('plain', []);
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
        ])->assertRedirect();
        $this->actingAs($this->fresh($this->staff))->delete(route('epicentrum::roles.destroy', $this->adminRole->getKey()))->assertRedirect();

        $this->assertSame(['*'], $this->permissionsOf($this->adminRole));
        $this->assertTrue(Role::query()->whereKey($this->adminRole->getKey())->exists());
        $this->assertFalse(Role::query()->whereKey($plain->getKey())->exists());
    }

    private function role(string $name, array $permissions): Role
    {
        $role = Role::query()->create(['name' => $name]);
        foreach ($permissions as $permission) {
            $role->addPermission($permission);
        }

        return $role;
    }

    private function user(string $name, Role $role): RoleManagerUser
    {
        $user = new RoleManagerUser(['name' => $name, 'email' => $name.'@example.test', 'status' => 'ACTIVE', 'timezone' => 'UTC']);
        $user->forceFill(['password' => Hash::make('first-password')])->save();
        $user->roles()->attach($role);

        return $user;
    }

    private function fresh(RoleManagerUser $user): RoleManagerUser
    {
        return RoleManagerUser::query()->findOrFail($user->getKey());
    }

    private function permissionsOf(Role $role): array
    {
        return $role->permissions()->pluck('name')->sort()->values()->all();
    }
}

class RoleManagerUser extends User
{
    protected $table = 'users';

    protected $fillable = ['name', 'email', 'username', 'password', 'status', 'timezone'];

    public function getForeignKey()
    {
        return 'user_id';
    }
}

<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravolt\Epicentrum\Repositories\RoleRepository;
use Laravolt\Epicentrum\Repositories\RoleRepositoryInterface;
use Laravolt\Platform\Enums\Permission;
use Laravolt\Platform\Models\Role;
use Laravolt\Platform\Models\User;
use Laravolt\Platform\Providers\PlatformServiceProvider;

beforeEach(function (): void {
    $this->withoutMiddleware(ValidateCsrfToken::class);

    $this->adminRole = Role::query()->create(['name' => 'admin']);
    $this->adminRole->syncPermission(['*']);
    $this->staffRole = Role::query()->create(['name' => 'role-manager']);
    $this->staffRole->syncPermission([Permission::MANAGE_ROLE]);

    $make = fn (string $name, Role $role) => tap(User::query()->forceCreate([
        'name' => $name, 'email' => $name.'@example.test', 'password' => 'first-password', 'status' => 'ACTIVE', 'timezone' => 'UTC',
    ]), fn (User $user) => $user->assignRole($role));

    $this->admin = $make('admin', $this->adminRole);
    $this->staff = $make('staff', $this->staffRole);
    // Gates are made for the permissions that exist when the application starts.
    app(config('laravolt.epicentrum.models.permission'))->newQuery()->firstOrCreate(['name' => Permission::MANAGE_USER]);
    $provider = app()->getProvider(PlatformServiceProvider::class);
    (fn () => $this->bootAcl(app(Gate::class)))->call($provider);
});

$permissionsOf = fn (Role $role): array => $role->permissions()->pluck('name')->sort()->values()->all();
$fresh = fn (User $user): User => User::query()->findOrFail($user->getKey());

it('does not let a role manager give their own role every permission', function (string $permission) use ($permissionsOf, $fresh): void {
    $this->actingAs($fresh($this->staff))->get(route('epicentrum::users.index'))->assertForbidden();

    $this->actingAs($fresh($this->staff))->put(route('epicentrum::roles.update', $this->staffRole->getKey()), [
        'name' => 'role-manager', 'permissions' => [$permission === 'id' ? $this->adminRole->permissions->first()->getKey() : $permission],
    ])->assertForbidden();

    expect($permissionsOf($this->staffRole))->toBe([Permission::MANAGE_ROLE]);
    $this->actingAs($fresh($this->staff))->get(route('epicentrum::users.index'))->assertForbidden();
})->with(['*', 'id', Permission::MANAGE_USER]);

it('does not let a role manager change or delete the administrator role', function () use ($permissionsOf, $fresh): void {
    $this->actingAs($fresh($this->staff))->put(route('epicentrum::roles.update', $this->adminRole->getKey()), [
        'name' => 'admin', 'permissions' => [],
    ])->assertForbidden();
    expect($permissionsOf($this->adminRole))->toBe(['*']);

    $this->actingAs($fresh($this->staff))->delete(route('epicentrum::roles.destroy', $this->adminRole->getKey()))->assertForbidden();
    expect(Role::query()->whereKey($this->adminRole->getKey())->exists())->toBeTrue();
});

it('does not let a role manager create a role with every permission', function () use ($fresh): void {
    $this->actingAs($fresh($this->staff))->post(route('epicentrum::roles.store'), ['name' => 'new', 'permissions' => ['*']])->assertForbidden();

    expect(Role::query()->where('name', 'new')->exists())->toBeFalse();
});

it('still lets a role manager work with permissions of the application', function () use ($permissionsOf, $fresh): void {
    $this->actingAs($fresh($this->staff))->post(route('epicentrum::roles.store'), ['name' => 'editor', 'permissions' => ['0', 'posts.edit', Permission::MANAGE_ROLE]])->assertRedirect();
    $role = Role::query()->where('name', 'editor')->firstOrFail();
    expect($permissionsOf($role))->toBe([Permission::MANAGE_ROLE, 'posts.edit']);

    $this->actingAs($fresh($this->staff))->put(route('epicentrum::roles.update', $role->getKey()), ['name' => 'writer', 'permissions' => ['posts.write']])->assertRedirect();
    expect($role->fresh()->name)->toBe('writer')->and($permissionsOf($role))->toBe(['posts.write']);

    $this->actingAs($fresh($this->staff))->delete(route('epicentrum::roles.destroy', $role->getKey()))->assertRedirect();
    expect(Role::query()->where('name', 'writer')->exists())->toBeFalse();
});

it('lets an administrator give every permission', function () use ($permissionsOf, $fresh): void {
    $this->actingAs($fresh($this->admin))->put(route('epicentrum::roles.update', $this->staffRole->getKey()), ['name' => 'role-manager', 'permissions' => ['*']])->assertRedirect();

    expect($permissionsOf($this->staffRole))->toBe(['*']);
});

it('clears the cached permissions again after the role is committed', function () use ($fresh): void {
    $this->staffRole->addPermission(Permission::MANAGE_USER);
    expect($fresh($this->staff)->can(Permission::MANAGE_USER))->toBeTrue();

    // Another request that caches the old permissions while the role is saved.
    $key = "users.{$this->staff->getKey()}.permissions";
    $old = Cache::get($key);
    expect($old)->toHaveCount(2);
    app()->bind(RoleRepositoryInterface::class, fn () => new class($key, $old) extends RoleRepository
    {
        public function __construct(private string $key, private array $old)
        {
            parent::__construct();
        }

        public function update($id, array $attributes)
        {
            return tap(parent::update($id, $attributes), fn () => Cache::put($this->key, $this->old, 3600));
        }
    });

    $this->actingAs($fresh($this->admin))->put(route('epicentrum::roles.update', $this->staffRole->getKey()), [
        'name' => 'role-manager', 'permissions' => [Permission::MANAGE_ROLE],
    ])->assertRedirect();

    expect($fresh($this->staff)->can(Permission::MANAGE_USER))->toBeFalse();
    $this->actingAs($fresh($this->staff))->get(route('epicentrum::users.index'))->assertForbidden();
});

it('checks the saved role when the repository of the application returns something else', function (bool $renames) use ($permissionsOf, $fresh): void {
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

    $this->actingAs($fresh($this->staff))->post(route('epicentrum::roles.store'), ['name' => 'new', 'permissions' => ['*']])->assertForbidden();
    expect(Role::query()->whereIn('name', ['new', 'renamed'])->exists())->toBeFalse();

    $this->actingAs($fresh($this->staff))->put(route('epicentrum::roles.update', $this->staffRole->getKey()), ['name' => 'role-manager', 'permissions' => ['*']])->assertForbidden();
    expect($permissionsOf($this->staffRole))->toBe([Permission::MANAGE_ROLE]);

    $this->actingAs($fresh($this->admin))->post(route('epicentrum::roles.store'), ['name' => 'new', 'permissions' => ['*']])->assertRedirect();
    expect(Role::query()->whereIn('name', ['new', 'renamed'])->exists())->toBeTrue();
})->with([false, true]);

it('changes and deletes the same role that was checked', function () use ($permissionsOf, $fresh): void {
    // A repository that reads and writes different roles for the same value.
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

    $this->actingAs($fresh($this->staff))->put(route('epicentrum::roles.update', $this->adminRole->getKey()), ['name' => 'admin', 'permissions' => ['posts.edit']]);
    $this->actingAs($fresh($this->staff))->delete(route('epicentrum::roles.destroy', $this->adminRole->getKey()));

    expect($permissionsOf($this->adminRole))->toBe(['*'])
        ->and(Role::query()->whereKey($this->adminRole->getKey())->exists())->toBeTrue()
        ->and(Role::query()->whereKey($plain->getKey())->exists())->toBeFalse();
});

it('clears the cached permissions of the users of a deleted role', function () use ($fresh): void {
    // RefreshDatabase runs inside a transaction, where SQLite skips the cascade
    // that removes the links of the role, so the check is on the cache itself.
    $extra = Role::query()->create(['name' => 'extra']);
    $extra->addPermission(Permission::MANAGE_USER);
    $this->staff->assignRole($extra);
    expect($fresh($this->staff)->can(Permission::MANAGE_USER))->toBeTrue();
    expect(Cache::has("users.{$this->staff->getKey()}.permissions"))->toBeTrue();

    $this->actingAs($fresh($this->admin))->delete(route('epicentrum::roles.destroy', $extra->getKey()))->assertRedirect();

    expect(Role::query()->whereKey($extra->getKey())->exists())->toBeFalse()
        ->and(Cache::has("users.{$this->staff->getKey()}.permissions"))->toBeFalse();
});

it('saves the role when the sessions of its users cannot be deleted', function () use ($permissionsOf, $fresh): void {
    DB::table('sessions')->insert(['id' => 'one', 'user_id' => $this->staff->getKey(), 'payload' => '', 'last_activity' => 0]);
    DB::statement("CREATE TRIGGER keep_sessions BEFORE DELETE ON sessions BEGIN SELECT RAISE(ABORT, 'no'); END");
    $rolledBack = 0;
    Event::listen(TransactionRolledBack::class, function () use (&$rolledBack): void {
        $rolledBack++;
    });

    $this->actingAs($fresh($this->admin))->put(route('epicentrum::roles.update', $this->staffRole->getKey()), [
        'name' => 'role-manager', 'permissions' => ['posts.edit'],
    ])->assertRedirect();

    // Only the delete is undone. PostgreSQL needs that before the next query.
    expect($rolledBack)->toBe(1)->and($permissionsOf($this->staffRole))->toBe(['posts.edit']);
});

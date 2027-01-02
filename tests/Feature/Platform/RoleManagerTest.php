<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Laravolt\Epicentrum\Repositories\RoleRepository;
use Laravolt\Epicentrum\Repositories\RoleRepositoryInterface;
use Laravolt\Platform\Enums\Permission;
use Laravolt\Platform\Models\Role;
use Laravolt\Platform\Models\User;
use Laravolt\Platform\Providers\PlatformServiceProvider;
use Laravolt\Platform\Services\AccessControlInvalidator;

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

it('deletes the sessions of the users after the role is saved', function () use ($permissionsOf, $fresh): void {
    DB::table('sessions')->insert(['id' => 'one', 'user_id' => $this->staff->getKey(), 'payload' => '', 'last_activity' => 0]);
    DB::statement("CREATE TRIGGER keep_sessions BEFORE DELETE ON sessions BEGIN SELECT RAISE(ABORT, 'no'); END");
    $outside = DB::transactionLevel();
    $levels = [];
    DB::connection()->beforeExecuting(function (string $query) use (&$levels): void {
        if (str_starts_with($query, 'delete from "sessions"')) {
            $levels[] = DB::transactionLevel();
        }
    });
    $save = fn (User $user, string $permission) => $this->actingAs($fresh($user))->put(route('epicentrum::roles.update', $this->staffRole->getKey()), [
        'name' => 'role-manager', 'permissions' => [$permission],
    ]);

    // A change that is refused does not sign anyone out.
    $save($this->staff, '*')->assertForbidden();
    expect($levels)->toBe([]);

    // A failed delete inside the transaction would undo the role on SQL Server.
    $save($this->admin, 'posts.edit')->assertRedirect();
    expect($levels)->toBe([$outside])->and($permissionsOf($this->staffRole))->toBe(['posts.edit']);

    DB::statement('DROP TRIGGER keep_sessions');
    $save($this->admin, 'posts.write')->assertRedirect();
    expect(DB::table('sessions')->count())->toBe(0);
})->skip(fn () => DB::getDriverName() !== 'sqlite', 'The trigger is for SQLite. DatabaseDriverTest covers the others.');

it('waits for the transaction of the role, also when sessions have their own connection', function (bool $own): void {
    if ($own) {
        config(['database.connections.own' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'session.connection' => 'own']);
        Schema::connection('own')->create('sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('user_id')->nullable();
            $table->string('payload');
            $table->integer('last_activity');
        });
    }
    $sessions = DB::connection($own ? 'own' : null)->table('sessions');
    $sessions->insert(['id' => 'one', 'user_id' => $this->staff->getKey(), 'payload' => '', 'last_activity' => 0]);

    // Undone: nobody is signed out.
    DB::beginTransaction();
    $this->staffRole->syncPermission(['posts.edit']);
    DB::rollBack();
    expect($sessions->count())->toBe(1);

    // Saved: signed out after the commit, not before.
    DB::transaction(function () use ($sessions): void {
        $this->staffRole->syncPermission(['posts.write']);
        expect($sessions->count())->toBe(1);
    });
    expect($sessions->count())->toBe(0);

    // Without a transaction: at once.
    $sessions->insert(['id' => 'two', 'user_id' => $this->staff->getKey(), 'payload' => '', 'last_activity' => 0]);
    $this->staffRole->syncPermission(['posts.read']);
    expect($sessions->count())->toBe(0);
})->with(['same connection' => false, 'own connection' => true]);

it('does not wait for the transaction of another connection', function (): void {
    config(['database.connections.own' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
    $own = DB::connection('own');
    $sessions = DB::table('sessions');
    $insert = fn () => $sessions->insert(['id' => 'one', 'user_id' => $this->staff->getKey(), 'payload' => '', 'last_activity' => 0]);

    // Only the other connection has a transaction: at once.
    $insert();
    $own->beginTransaction();
    $this->staffRole->syncPermission(['posts.edit']);
    expect($sessions->count())->toBe(0);
    $own->rollBack();

    // Both have one: the one of the role counts, also when the other is undone.
    foreach (['commit', 'rollBack'] as $end) {
        $insert();
        DB::beginTransaction();
        $own->beginTransaction();
        $this->staffRole->syncPermission(['posts.'.$end]);
        $own->{$end}();
        expect($sessions->count())->toBe(1);
        DB::commit();
        expect($sessions->count())->toBe(0);
    }
});

it('leaves a trace in the log when it cannot delete the sessions', function (): void {
    DB::table('sessions')->insert(['id' => 'one', 'user_id' => $this->staff->getKey(), 'payload' => '', 'last_activity' => 0]);
    Log::spy();
    $this->staffRole->syncPermission(['posts.edit']);
    Log::shouldNotHaveReceived('warning');

    config(['laravolt.epicentrum.models.role' => 'App\\Missing']);
    app(AccessControlInvalidator::class)->invalidateUser($this->staff);

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context['exception'] instanceof Throwable);
});

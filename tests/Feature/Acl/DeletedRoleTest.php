<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Laravolt\Platform\Enums\Permission;
use Laravolt\Platform\Models\Role;
use Laravolt\Platform\Models\User;
use Laravolt\Tests\PackageTest;

// Without RefreshDatabase: SQLite skips ON DELETE CASCADE inside its transaction.
uses(PackageTest::class);

// A database server keeps the tables for the next test.
afterEach(fn () => DB::getDriverName() === 'sqlite' || Schema::dropAllTables());

test('users lose the permissions of a role when it is deleted', function () {
    Cache::flush();
    Schema::enableForeignKeyConstraints();

    foreach ([Permission::MANAGE_USER, Permission::MANAGE_ROLE] as $name) {
        Gate::define($name, fn (User $user) => $user->hasPermission($name));
    }

    $user = fn (string $name, string $permission) => tap(
        User::query()->forceCreate(['name' => $name, 'email' => "{$name}@example.com", 'password' => 'secret']),
        fn (User $user) => $user->assignRole(Role::query()->create(['name' => $name])->addPermission($permission))
    );
    $admin = $user('admin', Permission::MANAGE_ROLE);
    $operator = $user('operator', Permission::MANAGE_USER);
    // A role can only be deleted by someone who has its permissions of Laravolt.
    Role::query()->where('name', 'admin')->firstOrFail()->addPermission(Permission::MANAGE_USER);
    $create = fn (string $name) => $this->actingAs(User::query()->findOrFail($operator->getKey()))
        ->post(route('epicentrum::users.store'), [
            'name' => $name, 'email' => "{$name}@example.com", 'password' => 'secret123', 'status' => 'ACTIVE',
        ]);

    $create('before')->assertRedirect();
    expect(User::query()->where('email', 'before@example.com')->exists())->toBeTrue();

    $this->actingAs(User::query()->findOrFail($admin->getKey()))
        ->delete(route('epicentrum::roles.destroy', Role::query()->where('name', 'operator')->value('id')))
        ->assertRedirect();

    $create('after')->assertForbidden();
    expect(User::query()->where('email', 'after@example.com')->exists())->toBeFalse();
});

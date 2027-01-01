<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\Platform;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravolt\Platform\Enums\Permission;
use Laravolt\Platform\Models\Role;
use Laravolt\Platform\Models\User;
use Laravolt\Platform\Providers\PlatformServiceProvider;
use Laravolt\Tests\PackageTest;
use PHPUnit\Framework\Attributes\DataProvider;

/** Saves roles on a database server (databases.yml), without a transaction around the test. */
class DatabaseDriverTest extends PackageTest
{
    private Role $adminRole;

    private Role $staffRole;

    private User $admin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() === 'sqlite') {
            $this->markTestSkipped('Needs a database server.');
        }

        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->adminRole = tap(Role::query()->create(['name' => 'admin']))->syncPermission(['*']);
        $this->staffRole = tap(Role::query()->create(['name' => 'role-manager']))->syncPermission([Permission::MANAGE_ROLE]);
        $make = fn (string $name, Role $role) => tap(User::query()->forceCreate([
            'name' => $name, 'email' => $name.'@example.test', 'password' => 'first-password', 'status' => 'ACTIVE', 'timezone' => 'UTC',
        ]), fn (User $user) => $user->assignRole($role));
        $this->admin = $make('admin', $this->adminRole);
        $this->staff = $make('staff', $this->staffRole);
        (fn () => $this->bootAcl(app(Gate::class)))->call(app()->getProvider(PlatformServiceProvider::class));
    }

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            parent::tearDown();

            return;
        }

        while (DB::transactionLevel() > 0) {
            try {
                DB::rollBack();
            } catch (\Throwable) {
                break;
            }
        }
        DB::purge();
        Schema::dropAllTables();
        parent::tearDown();
    }

    /** The table of Laravolt, or the one of Laravel whose user_id is a number. */
    private function sessions(bool $match): void
    {
        if (! $match) {
            Schema::drop('sessions');
            Schema::create('sessions', function (Blueprint $table): void {
                $table->string('id')->primary();
                $table->foreignId('user_id')->nullable()->index();
                $table->longText('payload');
                $table->integer('last_activity')->index();
            });
        }
        DB::table('sessions')->insert(['id' => 'one', 'user_id' => $match ? $this->staff->getKey() : 1, 'payload' => '-', 'last_activity' => $match ? 'x' : 1]);
    }

    public static function tables(): array
    {
        return ['same type' => [true], 'other type' => [false]];
    }

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }

    private function permissions(Role $role): array
    {
        return $role->permissions()->pluck('name')->sort()->values()->all();
    }

    private function as(User $user): static
    {
        return $this->actingAs(User::query()->findOrFail($user->getKey()));
    }

    #[DataProvider('tables')]
    public function test_an_administrator_saves_a_role(bool $match): void
    {
        $this->sessions($match);
        $response = $this->as($this->admin)->put(route('epicentrum::roles.update', $this->staffRole->getKey()), ['name' => 'renamed', 'permissions' => ['posts.edit']]);
        DB::purge();
        $this->assertSame([['posts.edit'], 'renamed', $match ? 0 : 1], [$this->permissions($this->staffRole), Role::query()->find($this->staffRole->getKey())->name, DB::table('sessions')->count()]);
        $response->assertStatus(302);
    }

    #[DataProvider('tables')]
    public function test_a_denied_change_is_undone(bool $match): void
    {
        $this->sessions($match);
        $response = $this->as($this->staff)->put(route('epicentrum::roles.update', $this->staffRole->getKey()), ['name' => 'renamed', 'permissions' => ['*']]);
        DB::purge();
        $this->assertSame([[Permission::MANAGE_ROLE], 'role-manager', 1], [$this->permissions($this->staffRole), Role::query()->find($this->staffRole->getKey())->name, DB::table('sessions')->count()]);
        $response->assertStatus(403);
    }

    #[DataProvider('tables')]
    public function test_an_administrator_deletes_a_role(bool $match): void
    {
        $this->sessions($match);
        $response = $this->as($this->admin)->delete(route('epicentrum::roles.destroy', $this->staffRole->getKey()));
        DB::purge();
        $this->assertNull(Role::query()->find($this->staffRole->getKey()));
        $this->assertSame($match ? 0 : 1, DB::table('sessions')->count());
        $response->assertStatus(302);
    }

    #[DataProvider('tables')]
    public function test_sessions_on_their_own_connection(bool $match): void
    {
        $this->sessions($match);
        config(['database.connections.own' => config('database.connections.'.config('database.default')), 'session.connection' => 'own']);
        $response = $this->as($this->admin)->put(route('epicentrum::roles.update', $this->staffRole->getKey()), ['name' => 'renamed', 'permissions' => ['posts.edit']]);
        DB::purge('own');
        DB::purge();
        $this->assertSame([['posts.edit'], 'renamed', $match ? 0 : 1], [$this->permissions($this->staffRole), Role::query()->find($this->staffRole->getKey())->name, DB::table('sessions')->count()]);
        $response->assertStatus(302);
    }

    #[DataProvider('tables')]
    public function test_without_a_transaction_and_when_undone(bool $match): void
    {
        $this->sessions($match);
        DB::beginTransaction();
        $this->staffRole->syncPermission(['posts.undone']);
        DB::rollBack();
        $this->assertSame([[Permission::MANAGE_ROLE], 1], [$this->permissions($this->staffRole), DB::table('sessions')->count()]);

        $this->staffRole->syncPermission(['posts.edit']);
        DB::purge();
        $this->assertSame([['posts.edit'], $match ? 0 : 1], [$this->permissions($this->staffRole), DB::table('sessions')->count()]);
    }

    #[DataProvider('tables')]
    public function test_another_connection_has_a_transaction(bool $match): void
    {
        $this->sessions($match);
        config(['database.connections.own' => config('database.connections.'.config('database.default'))]);
        DB::transaction(function (): void {
            DB::connection('own')->beginTransaction();
            $this->staffRole->syncPermission(['posts.edit']);
            DB::connection('own')->commit();
            $this->staffRole->update(['name' => 'renamed']);
        });
        DB::purge('own');
        DB::purge();
        $this->assertSame([['posts.edit'], 'renamed', $match ? 0 : 1], [$this->permissions($this->staffRole), Role::query()->find($this->staffRole->getKey())->name, DB::table('sessions')->count()]);
    }
}

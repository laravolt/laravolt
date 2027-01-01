<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Hash;
use Laravolt\Platform\Enums\Permission;
use Laravolt\Platform\Models\Role;
use Laravolt\Platform\Models\User;
use Laravolt\Platform\Providers\PlatformServiceProvider;

class ManagedUser extends User
{
    protected $table = 'users';

    protected $fillable = ['name', 'email', 'username', 'password', 'status', 'timezone'];

    public function getForeignKey(): string
    {
        return 'user_id';
    }
}

beforeEach(function (): void {
    $this->withoutMiddleware(ValidateCsrfToken::class);

    config([
        'auth.providers.users.model' => ManagedUser::class,
        'laravolt.epicentrum.models.user' => ManagedUser::class,
    ]);
    $this->adminRole = Role::query()->create(['name' => 'admin']);
    $this->adminRole->syncPermission(['*']);
    $this->staffRole = Role::query()->create(['name' => 'user-manager']);
    $this->staffRole->syncPermission([Permission::MANAGE_USER]);
    $this->plainRole = Role::query()->create(['name' => 'member']);

    $make = fn (string $name): ManagedUser => ManagedUser::query()->forceCreate([
        'name' => $name,
        'email' => $name.'@example.test',
        'password' => 'first-password',
        'status' => 'ACTIVE',
        'timezone' => 'UTC',
    ]);

    $this->admin = $make('admin')->assignRole($this->adminRole);
    $this->staff = $make('staff')->assignRole($this->staffRole);
    $this->member = $make('member');
    $provider = app()->getProvider(PlatformServiceProvider::class);
    (fn () => $this->bootAcl(app(Gate::class)))->call($provider);
});

it('lets a user manager edit a member and give a role of the application', function (): void {
    $this->actingAs($this->staff)->get(route('epicentrum::roles.index'))->assertForbidden();

    $this->actingAs($this->staff)->put(route('epicentrum::account.update', $this->member->getKey()), [
        'name' => 'New Name',
        'email' => $this->member->email,
        'status' => 'ACTIVE',
        'timezone' => 'UTC',
        'roles' => [$this->plainRole->getKey()],
    ])->assertRedirect();

    $member = ManagedUser::query()->findOrFail($this->member->getKey());
    expect($member->name)->toBe('New Name')
        ->and($member->hasRole('member'))->toBeTrue();
});

it('keeps the roles of a user manager within their own permissions', function (): void {
    $this->actingAs($this->staff)->put(route('epicentrum::account.update', $this->staff->getKey()), [
        'name' => $this->staff->name,
        'email' => $this->staff->email,
        'status' => 'ACTIVE',
        'timezone' => 'UTC',
        'roles' => [$this->staffRole->getKey(), $this->adminRole->getKey()],
    ]);

    $staff = ManagedUser::query()->findOrFail($this->staff->getKey());
    expect($staff->hasPermission('*'))->toBeFalse();

    $this->actingAs($staff)->get(route('epicentrum::roles.index'))->assertForbidden();
});

it('keeps the roles of a new account within the permissions of its creator', function (): void {
    $this->actingAs($this->staff)->post(route('epicentrum::users.store'), [
        'name' => 'New Account',
        'email' => 'new@example.test',
        'password' => 'new-password',
        'status' => 'ACTIVE',
        'timezone' => 'UTC',
        'roles' => [$this->adminRole->getKey()],
    ]);

    $created = ManagedUser::query()->where('email', 'new@example.test')->first();
    expect((bool) $created?->hasPermission('*'))->toBeFalse();
});

it('keeps the account of an administrator for administrators', function (): void {
    $this->actingAs($this->staff)->put(route('epicentrum::account.update', $this->admin->getKey()), [
        'name' => $this->admin->name,
        'email' => $this->admin->email,
        'status' => 'ACTIVE',
        'timezone' => 'UTC',
        'roles' => [$this->adminRole->getKey()],
        'password' => 'other-password',
    ]);

    $admin = ManagedUser::query()->findOrFail($this->admin->getKey());
    expect(Hash::check('other-password', $admin->password))->toBeFalse();
});

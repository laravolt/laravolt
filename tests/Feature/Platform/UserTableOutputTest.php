<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravolt\Platform\Enums\Permission;
use Laravolt\Platform\Models\Role;
use Laravolt\Platform\Models\User;
use Laravolt\Platform\Providers\PlatformServiceProvider;
use Laravolt\Tests\PackageTest;

uses(PackageTest::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutMiddleware(ValidateCsrfToken::class);
    app()->singleton(BladeUI\Icons\IconsManifest::class, fn () => new BladeUI\Icons\IconsManifest(
        new Illuminate\Filesystem\Filesystem,
        sys_get_temp_dir().'/blade-icons.php',
    ));
    foreach ([
        BladeUI\Icons\BladeIconsServiceProvider::class,
        Laravolt\Support\SupportServiceProvider::class,
        Laravolt\Suitable\ServiceProvider::class,
        Laravolt\SemanticForm\ServiceProvider::class,
        Laravolt\Avatar\ServiceProvider::class,
    ] as $provider) {
        app()->register($provider);
    }
    foreach (['my::profile.edit', 'my::password.edit', 'auth::logout'] as $name) {
        if (! Route::has($name)) {
            Route::get('test/'.md5($name), fn () => '')->name($name);
        }
    }
    Route::getRoutes()->refreshNameLookups();
    class_exists('Form') || class_alias(Laravolt\SemanticForm\Facade::class, 'Form');

    $adminRole = Role::query()->create(['name' => 'admin']);
    $adminRole->syncPermission(['*']);
    $staffRole = Role::query()->create(['name' => 'user-manager']);
    $staffRole->syncPermission([Permission::MANAGE_USER]);

    $make = fn (string $name, ?Role $role = null) => tap(User::query()->forceCreate([
        'name' => $name, 'email' => $name.'@example.test', 'password' => 'first-password', 'status' => 'ACTIVE', 'timezone' => 'UTC',
    ]), fn (User $user) => $role && $user->assignRole($role));

    $this->admin = $make('admin', $adminRole);
    $this->staff = $make('staff', $staffRole);
    $this->member = $make('member');
    $provider = app()->getProvider(PlatformServiceProvider::class);
    (fn () => $this->bootAcl(app(Gate::class)))->call($provider);
});

$fresh = fn (User $user): User => User::query()->findOrFail($user->getKey());
$markup = '<img src=x data-canary="1">';

it('accepts only the listed statuses for an account', function () use ($fresh, $markup): void {
    $this->actingAs($fresh($this->staff))->put(route('epicentrum::account.update', $this->member->getKey()), [
        'name' => 'member', 'email' => 'member@example.test', 'status' => $markup, 'timezone' => 'UTC',
    ])->assertSessionHasErrors('status');
    expect($fresh($this->member)->status)->toBe('ACTIVE');

    $this->actingAs($fresh($this->staff))->post(route('epicentrum::users.store'), [
        'name' => 'new', 'email' => 'new@example.test', 'password' => 'first-password', 'status' => $markup, 'timezone' => 'UTC',
    ])->assertSessionHasErrors('status');
    expect(User::query()->where('email', 'new@example.test')->exists())->toBeFalse();
});

it('shows stored text as text on the pages of the administrator', function (string $column) use ($fresh, $markup): void {
    $role = Role::query()->create(['name' => $column === 'role' ? $markup.'role' : 'plain']);
    $role->syncPermission([$column === 'permission' ? $markup.'permission' : 'plain']);
    $this->member->assignRole($role);
    if (in_array($column, ['name', 'email', 'status', 'timezone'], true)) {
        $this->member->forceFill([$column => $markup.$column])->save();
    }

    $pages = [
        route('epicentrum::users.index'),
        route('epicentrum::account.edit', $this->member->getKey()), route('epicentrum::password.edit', $this->member->getKey()),
        route('epicentrum::roles.index'), route('epicentrum::roles.create'), route('epicentrum::roles.edit', $role->getKey()),
        route('epicentrum::permissions.edit'),
    ];
    $raw = [];
    foreach ($pages as $page) {
        $html = (string) $this->actingAs($fresh($this->admin))->get($page)->assertOk()->getContent();
        if (str_contains($html, $markup)) {
            $raw[] = parse_url($page, PHP_URL_PATH);
        }
    }

    expect($raw)->toBe([]);
})->with(['name', 'email', 'status', 'timezone', 'role', 'permission']);

it('keeps an account without a listed status editable', function (?string $status) use ($fresh): void {
    $this->member->forceFill(['status' => $status])->save();
    $update = fn (array $data) => $this->actingAs($fresh($this->staff))->put(route('epicentrum::account.update', $this->member->getKey()), $data + [
        'name' => 'renamed', 'email' => 'renamed@example.test', 'timezone' => 'UTC',
    ]);

    $this->actingAs($fresh($this->staff))->get(route('epicentrum::users.index'))->assertOk()->assertSee('member@example.test');
    $html = (string) $this->actingAs($fresh($this->staff))->get(route('epicentrum::account.edit', $this->member->getKey()))->assertOk()->getContent();
    preg_match('/<select[^>]*name="status".*?<\/select>/s', $html, $select);
    preg_match('/<option value="([^"]*)"/', $select[0], $first);
    expect($first[1])->toBe((string) $status);

    $update(['status' => $status])->assertSessionHasNoErrors();
    expect($fresh($this->member)->only('name', 'email', 'status'))->toBe(['name' => 'renamed', 'email' => 'renamed@example.test', 'status' => $status]);

    $update(['status' => 'OTHER'])->assertSessionHasErrors(['status' => 'The status must be one of: PENDING, ACTIVE, BLOCKED.']);
    expect($fresh($this->member)->status)->toBe($status);

    $update(['status' => 'BLOCKED'])->assertSessionHasNoErrors();
    expect($fresh($this->member)->status)->toBe('BLOCKED');
})->with([null, 'RETIRED']);

it('keeps an account without a status editable when the form does not send one', function () use ($fresh): void {
    $this->member->forceFill(['status' => null])->save();
    $this->actingAs($fresh($this->staff))->put(route('epicentrum::account.update', $this->member->getKey()), [
        'name' => 'renamed', 'email' => 'member@example.test', 'timezone' => 'UTC',
    ])->assertSessionHasNoErrors();

    expect($fresh($this->member)->only('name', 'status'))->toBe(['name' => 'renamed', 'status' => null]);
});

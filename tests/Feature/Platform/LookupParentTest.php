<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Laravolt\Platform\Enums\Permission;
use Laravolt\Platform\Models\User;

beforeEach(function (): void {
    config([
        'laravolt.lookup.collections' => [
            'religion' => ['label' => 'Religion', 'data' => ['permission' => 'manage-religion']],
            'official' => ['label' => 'Official', 'data' => ['permission' => 'manage-official']],
        ],
    ]);
    app()->singleton(BladeUI\Icons\IconsManifest::class, fn () => new BladeUI\Icons\IconsManifest(
        new Illuminate\Filesystem\Filesystem,
        sys_get_temp_dir().'/blade-icons.php',
    ));

    foreach ([
        BladeUI\Icons\BladeIconsServiceProvider::class,
        Laravolt\Support\SupportServiceProvider::class,
        Laravolt\Suitable\ServiceProvider::class,
        Laravolt\SemanticForm\ServiceProvider::class,
        Laravolt\Lookup\ServiceProvider::class,
    ] as $provider) {
        app()->register($provider);
    }
    foreach (['my::profile.edit', 'my::password.edit', 'auth::logout'] as $name) {
        if (! Route::has($name)) {
            Route::get('test/'.md5($name), fn () => '')->name($name);
        }
    }
    Route::getRoutes()->refreshNameLookups();

    if (! Schema::hasTable('platform_lookup')) {
        $dir = dirname((new ReflectionClass(Laravolt\Lookup\ServiceProvider::class))->getFileName(), 2);
        (require $dir.'/database/migrations/2019_10_29_090945_create_table_lookup.php')->up();
    }
    Gate::define(Permission::MANAGE_LOOKUP, fn () => true);
    Gate::define('manage-religion', fn () => true);
    Gate::define('manage-official', fn () => false);

    $this->actingAs(User::query()->forceCreate([
        'name' => 'Religion', 'email' => 'religion@example.test', 'password' => 'secret',
    ]));
    $this->withoutMiddleware(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
});

it('only accepts a parent from the parent collection', function (): void {
    DB::table('platform_lookup')->insert([
        ['category' => 'official', 'lookup_key' => 'P1', 'lookup_value' => 'Hidden'],
        ['category' => 'religion', 'lookup_key' => 'A1', 'lookup_value' => 'sample'],
    ]);
    $id = DB::table('platform_lookup')->where('lookup_key', 'A1')->value('id');
    $this->put(route('lookup::lookup.update', $id), [
        'lookup_key' => 'A1',
        'lookup_value' => 'sample',
        'parent_key' => 'P1',
    ]);
    $answer = function (string $search): array {
        $r = $this->get(route('lookup::lookup.index', ['religion', 'search' => $search]));

        return ['status' => $r->status(), 'listed' => str_contains((string) $r->getContent(), 'sample')];
    };

    $other = $answer('zzzz');
    expect($other['status'])->toBe(200)
        ->and($answer('hidd'))->toBe($other);
});

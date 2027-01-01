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

    foreach ([
        Laravolt\Support\SupportServiceProvider::class,
        Laravolt\Suitable\ServiceProvider::class,
        Laravolt\SemanticForm\ServiceProvider::class,
        Laravolt\Lookup\ServiceProvider::class,
    ] as $provider) {
        app()->register($provider);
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

it('refuses a collection without permission', function (): void {
    $this->post(route('lookup::lookup.store', 'official'), [
        'lookup' => [['lookup_key' => 'x', 'lookup_value' => 'x']],
    ])->assertForbidden();
});

it('saves every row in the collection of the page', function (): void {
    $this->post(route('lookup::lookup.store', 'religion'), [
        'lookup' => [
            'parent_key' => [
                'lookup_key' => 'extra',
                'lookup_value' => 'Extra',
                'category' => 'official',
            ],
        ],
    ]);

    expect(DB::table('platform_lookup')->where('category', 'official')->count())->toBe(0);
});

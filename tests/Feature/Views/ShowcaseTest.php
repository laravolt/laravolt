<?php

declare(strict_types=1);

use BladeUI\Icons\BladeIconsServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravolt\Avatar\ServiceProvider as AvatarServiceProvider;
use Laravolt\Platform\Models\User;
use Laravolt\SemanticForm\ServiceProvider as FormServiceProvider;
use Laravolt\Suitable\AutoFilter;
use Laravolt\Suitable\AutoSort;
use Laravolt\Suitable\ServiceProvider as SuitableServiceProvider;
use Laravolt\Support\SupportServiceProvider;
use Laravolt\Tests\PackageTest;

class ShowcaseUser extends User
{
    use AutoFilter;
    use AutoSort;

    protected $table = 'users';

    public function getForeignKey()
    {
        return 'user_id';
    }
}

abstract class ShowcaseTestCase extends PackageTest
{
    protected function getPackageProviders($app)
    {
        return [
            BladeIconsServiceProvider::class,
            AvatarServiceProvider::class,
            ...parent::getPackageProviders($app),
            SupportServiceProvider::class,
            FormServiceProvider::class,
            SuitableServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);
        $app['config']->set('laravolt.epicentrum.models.user', ShowcaseUser::class);
        $app['config']->set('auth.providers.users.model', ShowcaseUser::class);
    }
}

uses(ShowcaseTestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->person = ShowcaseUser::query()->forceCreate(['name' => 'Real Person', 'email' => 'real@example.org', 'password' => 'secret', 'status' => 'ACTIVE']);
    foreach (['my::profile.edit', 'my::password.edit', 'auth::logout', 'auth::login.show', 'login'] as $i => $name) {
        Route::has($name) || Route::get("showcase-route-{$i}", fn () => '')->name($name);
    }
    Route::getRoutes()->refreshNameLookups();
});

test('guests do not see the showcase', function () {
    $this->get('/platform/preline?per_page=100')
        ->assertRedirect()
        ->assertDontSee('real@example.org');
});

test('the showcase only shows sample people', function () {
    ShowcaseUser::query()->forceCreate(['name' => 'Other Person', 'email' => 'other@example.org', 'password' => 'secret', 'status' => 'ACTIVE']);

    $this->actingAs($this->person)
        ->get('/platform/preline?per_page=100')
        ->assertOk()
        ->assertSee('budi@example.com')
        ->assertDontSee('other@example.org')
        ->assertDontSee('Other Person');
});

test('the form playground does not offer the users of the application', function () {
    ShowcaseUser::query()->forceCreate(['name' => 'Other Person', 'email' => 'other@example.org', 'password' => 'secret', 'status' => 'ACTIVE']);

    $this->actingAs($this->person)
        ->get('/platform/playground/form')
        ->assertOk()
        ->assertDontSee('other@example.org');
});

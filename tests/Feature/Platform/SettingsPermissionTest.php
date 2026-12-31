<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\Platform;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Laravolt\Platform\Enums\Permission;
use Laravolt\Platform\Models\User;
use Laravolt\Tests\AppTestCase;

class SettingsPermissionTest extends AppTestCase
{
    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);
        $app['config']->set('setting.driver', 'memory');
    }

    public function test_the_settings_routes_require_the_manage_settings_permission(): void
    {
        foreach (['platform::settings.edit', 'platform::settings.update'] as $name) {
            $this->assertContains('can:'.Permission::MANAGE_SETTINGS, Route::getRoutes()->getByName($name)->gatherMiddleware());
        }
    }

    public function test_only_holders_of_the_permission_change_the_settings(): void
    {
        $this->withoutMiddleware(['Illuminate\Foundation\Http\Middleware\VerifyCsrfToken', 'Illuminate\Foundation\Http\Middleware\PreventRequestForgery']);
        config(['laravolt.platform.settings' => [['type' => 'text', 'name' => 'brand_name', 'label' => 'Name']]]);
        $user = User::query()->forceCreate(['name' => 'Member', 'email' => 'member@example.test', 'password' => 'secret', 'status' => 'ACTIVE']);

        $this->actingAs($user)->put(route('platform::settings.update'), ['brand_name' => 'Changed'])->assertForbidden();
        $this->actingAs($user)->get(route('platform::settings.edit'))->assertForbidden();
        $this->assertNotSame('Changed', setting('laravolt.ui.brand_name'));

        Gate::define(Permission::MANAGE_SETTINGS, fn () => true);

        $this->actingAs($user)->put(route('platform::settings.update'), ['brand_name' => 'Changed'])->assertRedirect();
        $this->assertSame('Changed', setting('laravolt.ui.brand_name'));
    }
}

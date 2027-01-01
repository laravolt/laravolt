<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Laravolt\Tests\AppTestCase;

/**
 * The component samples use sample data.
 */
class ShowcaseTest extends AppTestCase
{
    protected function getPackageProviders($app)
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/composer.json'), true);

        return array_values(array_unique(array_merge(
            [\BladeUI\Icons\BladeIconsServiceProvider::class, \Laravolt\Avatar\ServiceProvider::class],
            parent::getPackageProviders($app),
            $composer['extra']['laravel']['providers']
        )));
    }

    public function test_samples_only_show_sample_people(): void
    {
        DB::table('users')->insert([
            'id' => 1, 'name' => 'Real Person', 'email' => 'real@example.org', 'password' => 'secret',
        ]);

        // A member without any permission.
        $model = config('auth.providers.users.model');
        $this->actingAs($model::query()->forceCreate([
            'name' => 'Member', 'email' => 'member@example.org', 'password' => 'secret',
        ]));

        $html = View::make('laravolt::playground.components.table')->render();

        $this->assertStringContainsString('budi@example.com', $html);
        $this->assertStringNotContainsString('real@example.org', $html);
        $this->assertStringNotContainsString('Real Person', $html);

        $form = (string) file_get_contents(View::getFinder()->find('laravolt::playground.components.form'));
        $this->assertStringContainsString('dropdownDB', $form);
        $this->assertStringNotContainsString('from users', $form);
    }

    public function test_guests_cannot_open_the_samples(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            if (str_contains((string) $route->getName(), 'playground.') || $route->getName() === 'platform::preline.showcase') {
                $this->assertContains('auth', $route->gatherMiddleware(), $route->uri());
            }
        }
    }
}

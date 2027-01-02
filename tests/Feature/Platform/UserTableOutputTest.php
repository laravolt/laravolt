<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\Platform;

use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Laravolt\Platform\Enums\Permission;
use Laravolt\Platform\Models\Role;
use Laravolt\Platform\Models\User;
use Laravolt\Platform\Providers\PlatformServiceProvider;
use Laravolt\Tests\AppTestCase;

class UserTableOutputTest extends AppTestCase
{
    private const MARKUP = '<img src=x data-canary="1">';

    private User $admin;

    private User $staff;

    private User $member;

    protected function getPackageProviders($app)
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/composer.json'), true);

        return array_values(array_unique(array_merge(
            [\BladeUI\Icons\BladeIconsServiceProvider::class, \Laravolt\Avatar\ServiceProvider::class],
            parent::getPackageProviders($app),
            $composer['extra']['laravel']['providers']
        )));
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->withoutMix();
        Cache::flush();
        $composer = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/composer.json'), true);
        $aliases = $composer['extra']['laravel']['aliases'] ?? [];
        foreach ($aliases as $alias => $class) {
            class_exists($alias) || class_alias($class, $alias);
        }
        foreach (['my::profile.edit', 'my::password.edit', 'auth::logout'] as $name) {
            if (! Route::has($name)) {
                Route::get('test/'.md5($name), fn () => '')->name($name);
            }
        }
        Route::getRoutes()->refreshNameLookups();

        $adminRole = Role::query()->create(['name' => 'admin']);
        $adminRole->syncPermission(['*']);
        $staffRole = Role::query()->create(['name' => 'user-manager']);
        $staffRole->syncPermission([Permission::MANAGE_USER]);
        $this->admin = $this->person('admin', $adminRole);
        $this->staff = $this->person('staff', $staffRole);
        $this->member = $this->person('member');

        $provider = $this->app->getProvider(PlatformServiceProvider::class);
        (fn () => $this->bootAcl(app(GateContract::class)))->call($provider);
    }

    public function test_only_the_listed_statuses_are_accepted_for_an_account(): void
    {
        $this->as($this->staff)->put(route('epicentrum::account.update', $this->member->getKey()), [
            'name' => 'member', 'email' => 'member@example.test', 'status' => self::MARKUP, 'timezone' => 'UTC',
        ])->assertSessionHasErrors('status');
        $this->assertSame('ACTIVE', $this->fresh($this->member)->status);

        $this->as($this->staff)->post(route('epicentrum::users.store'), [
            'name' => 'new', 'email' => 'new@example.test', 'password' => 'first-password', 'status' => self::MARKUP, 'timezone' => 'UTC',
        ])->assertSessionHasErrors('status');
        $this->assertFalse(User::query()->where('email', 'new@example.test')->exists());
    }

    /**
     * @dataProvider columns
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('columns')]
    public function test_stored_text_is_shown_as_text_on_the_pages_of_the_administrator(string $column): void
    {
        $role = Role::query()->create(['name' => $column === 'role' ? self::MARKUP.'role' : 'plain']);
        $role->syncPermission([$column === 'permission' ? self::MARKUP.'permission' : 'plain']);
        $this->member->assignRole($role);
        if (in_array($column, ['name', 'email', 'status', 'timezone'], true)) {
            $this->member->forceFill([$column => self::MARKUP.$column])->save();
        }

        $raw = [];
        foreach ([
            route('epicentrum::users.index'), route('epicentrum::users.create'),
            route('epicentrum::account.edit', $this->member->getKey()), route('epicentrum::password.edit', $this->member->getKey()),
            route('epicentrum::roles.index'), route('epicentrum::roles.create'), route('epicentrum::roles.edit', $role->getKey()),
            route('epicentrum::permissions.edit'),
        ] as $page) {
            $html = (string) $this->as($this->admin)->get($page)->assertOk()->getContent();
            if (strpos($html, self::MARKUP) !== false) {
                $raw[] = parse_url($page, PHP_URL_PATH);
            }
        }

        $this->assertSame([], $raw);
    }

    public static function columns(): array
    {
        return [['name'], ['email'], ['status'], ['timezone'], ['role'], ['permission']];
    }

    public function test_the_delete_confirmation_only_shows_the_name(): void
    {
        foreach (['show', 'edit', 'destroy'] as $action) {
            Route::get("test/items/{item}/{$action}", fn () => '')->name("items.{$action}");
        }
        Route::getRoutes()->refreshNameLookups();

        foreach (['${run()}', '`+run()+`', '"+run()+"', "'+run()+'", '</script>', 'Ana "A" O\'Neil & Co'] as $name) {
            $this->as($this->admin);
            $this->member->name = $name;
            $html = (string) \Laravolt\Suitable\Columns\RestfulButton::make('items')->cell($this->member, collect(), null);

            $this->assertSame(1, preg_match('/onsubmit="return confirm\(([^"]*)\)"/', $html, $matches), $html);
            $this->assertSame(
                trans('suitable::suitable.delete_confirmation_auto', ['item' => $name]),
                json_decode(html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'))
            );
        }
    }

    public function test_a_panel_shows_its_title_as_text_and_its_title_slot_as_markup(): void
    {
        $folder = sys_get_temp_dir().'/laravolt-panel-'.getmypid();
        @mkdir($folder);
        file_put_contents($folder.'/panel.blade.php', '<x-volt-panel :title="$title">a</x-volt-panel>');
        file_put_contents($folder.'/static.blade.php', '<x-volt-panel title="Edit {{ $title }}">a</x-volt-panel>');
        file_put_contents($folder.'/slot.blade.php', "<x-volt-panel>\n<x-slot name=\"title\"><b>{{ \$title }}</b></x-slot>\na\n</x-volt-panel>");
        $render = fn (string $view, string $title) => view()->file("{$folder}/{$view}.blade.php", ['title' => $title])->render();

        foreach (['panel', 'static', 'slot'] as $view) {
            $this->assertStringNotContainsString('<img', $render($view, self::MARKUP), $view);
            $this->assertStringContainsString('Ana &amp; O&#039;Neil', $render($view, 'Ana & O\'Neil'), $view);
        }
        $this->assertStringContainsString('<b>Ana</b>', $render('slot', 'Ana'));

        array_map('unlink', glob($folder.'/*'));
        rmdir($folder);
    }

    public function test_an_account_without_a_listed_status_stays_editable(): void
    {
        foreach ([null, 'RETIRED'] as $status) {
            $this->member = $this->fresh($this->member);
            $this->member->forceFill(['name' => 'member', 'email' => 'member@example.test', 'status' => $status])->save();
            $update = fn (array $data) => $this->as($this->staff)->put(route('epicentrum::account.update', $this->member->getKey()), $data + [
                'name' => 'renamed', 'email' => 'renamed@example.test', 'timezone' => 'UTC',
            ]);

            $this->as($this->staff)->get(route('epicentrum::users.index'))->assertOk()->assertSee('member@example.test');
            $html = (string) $this->as($this->staff)->get(route('epicentrum::account.edit', $this->member->getKey()))->assertOk()->getContent();
            preg_match('/<select[^>]*name="status".*?<\/select>/s', $html, $select);
            preg_match('/<option value="([^"]*)"/', $select[0], $first);
            $this->assertSame((string) $status, $first[1]);

            $update(['status' => $status])->assertSessionHasNoErrors();
            $this->assertSame(['name' => 'renamed', 'email' => 'renamed@example.test', 'status' => $status], $this->fresh($this->member)->only('name', 'email', 'status'));

            $update(['status' => 'OTHER'])->assertSessionHasErrors(['status' => 'The status must be one of: PENDING, ACTIVE, BLOCKED.']);
            $this->assertSame($status, $this->fresh($this->member)->status);

            $update(['status' => 'BLOCKED'])->assertSessionHasNoErrors();
            $this->assertSame('BLOCKED', $this->fresh($this->member)->status);
        }

        $this->member = $this->fresh($this->member);
        $this->member->forceFill(['status' => null])->save();
        $this->as($this->staff)->put(route('epicentrum::account.update', $this->member->getKey()), [
            'name' => 'again', 'email' => 'renamed@example.test', 'timezone' => 'UTC',
        ])->assertSessionHasNoErrors();
        $this->assertSame(['name' => 'again', 'status' => null], $this->fresh($this->member)->only('name', 'status'));
    }

    private function as(User $user): self
    {
        return $this->actingAs($this->fresh($user));
    }

    private function fresh(User $user): User
    {
        return User::query()->findOrFail($user->getKey());
    }

    private function person(string $name, ?Role $role = null): User
    {
        $user = User::query()->forceCreate([
            'name' => $name, 'email' => $name.'@example.test', 'password' => 'first-password', 'status' => 'ACTIVE', 'timezone' => 'UTC',
        ]);
        if ($role !== null) {
            $user->assignRole($role);
        }

        return $user;
    }
}

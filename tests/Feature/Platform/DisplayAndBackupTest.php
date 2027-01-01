<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\Platform;

use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Laravolt\DatabaseMonitor\Jobs\BackupDatabaseJob;
use Laravolt\DatabaseMonitor\ServiceProvider as DatabaseMonitorServiceProvider;
use Laravolt\Platform\Enums\Permission;
use Laravolt\Platform\Models\Role;
use Laravolt\Platform\Models\User;
use Laravolt\Platform\Providers\PlatformServiceProvider;
use Laravolt\SemanticForm\Elements\CheckboxGroup;
use Laravolt\SemanticForm\Elements\Redactor;
use Laravolt\SemanticForm\Elements\Select;
use Laravolt\SemanticForm\Elements\Uploader;
use Laravolt\Tests\AppTestCase;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;

/**
 * Stored values are shown as text, and backups need the permission of their menu entry.
 */
class DisplayAndBackupTest extends AppTestCase
{
    private string $root;

    /** What an application loads through package discovery. */
    private function discovered(string $what): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__, 3).'/composer.json'), true)['extra']['laravel'][$what] ?? [];
    }

    protected function getPackageProviders($app)
    {
        return array_values(array_unique(array_merge(
            [\BladeUI\Icons\BladeIconsServiceProvider::class, \Laravolt\Avatar\ServiceProvider::class],
            parent::getPackageProviders($app),
            $this->discovered('providers')
        )));
    }

    protected function getPackageAliases($app)
    {
        return $this->discovered('aliases');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        Cache::flush();

        $this->root = sys_get_temp_dir().'/laravolt-backup-'.uniqid();
        mkdir($this->root);
        file_put_contents($this->root.'/backup.sql', 'the whole database');
        config(['filesystems.disks.backups' => ['driver' => 'local', 'root' => $this->root]]);

        // The feature is off by default.
        config(['laravolt.platform.features.database-monitor' => true]);
        $this->app->register(DatabaseMonitorServiceProvider::class, true);
        config(['laravolt.database-monitor.disk' => 'backups']);
        // The pages of an application that the menu links to.
        foreach (['my::profile.edit', 'my::password.edit', 'auth::logout', 'auth::login.show', 'login', 'home'] as $i => $name) {
            Route::has($name) || Route::any('/page-'.$i, fn () => '')->name($name);
        }
        $this->app->make('router')->getRoutes()->refreshNameLookups();
        $this->withoutMix();
    }

    protected function tearDown(): void
    {
        @unlink($this->root.'/backup.sql');
        @rmdir($this->root);
        parent::tearDown();
    }

    private function person(string $name, array $permissions = []): User
    {
        $user = User::query()->forceCreate(['name' => $name, 'email' => $name.'@example.test', 'password' => 'secret', 'status' => 'ACTIVE', 'timezone' => 'UTC']);
        if ($permissions !== []) {
            $role = Role::query()->create(['name' => $name]);
            $role->syncPermission($permissions);
            $user->assignRole($role);
        }

        return $user;
    }

    /** Gates are made for the permissions that exist when the application starts. */
    private function gates(): void
    {
        $provider = $this->app->getProvider(PlatformServiceProvider::class);
        (fn () => $this->bootAcl(app(GateContract::class)))->call($provider);
    }

    public function test_the_display_table_shows_stored_values_as_text(): void
    {
        $value = '<img src=x onerror=run()>';
        app('laravolt.asset.group.default')->registerCollection('redactor', []);
        $html = (string) form()->make([
            'name' => ['type' => 'text', 'label' => 'Name'],
            'note' => ['type' => 'textarea', 'label' => 'Note'],
            'born' => ['type' => 'date', 'label' => 'Born'],
            'start' => ['type' => 'datepicker', 'label' => 'Start'],
            'body' => ['type' => 'redactor', 'label' => 'Body'],
            'person' => ['type' => 'dropdownDB', 'label' => 'Person', 'query' => 'select id, name from users'],
        ])->bindValues(array_fill_keys(['name', 'note', 'born', 'start', 'body'], $value) + ['person' => $this->person($value)->getKey()])->display();

        $this->assertSame(5, substr_count($html, '&lt;img src=x onerror=run()&gt;'), $html);
        $this->assertDoesNotMatchRegularExpression('/<[^>]*onerror/i', $html);
    }

    public function test_labels_and_files_are_shown_as_text(): void
    {
        $tag = '<i onclick=run()>Label</i>';
        $shown = [
            (new Select('status', ['a' => $tag]))->value('a')->displayValue(),
            (new Uploader('files'))->value(['https://example.test/1/<i onclick=run()>.pdf'])->displayValue(),
        ];
        $group = new CheckboxGroup('tags', ['a' => 'A']);
        (fn () => $this->value = [$tag])->call($group);
        $shown[] = $group->displayValue();

        foreach ($shown as $html) {
            $this->assertStringContainsString('&lt;i onclick=run()', (string) $html);
            $this->assertStringNotContainsString('<i onclick', (string) $html);
        }
        $this->assertStringEndsWith('</a></div></div>', $shown[1]);
    }

    public function test_line_breaks_and_normal_text_stay(): void
    {
        $html = (string) form()->make(['note' => ['type' => 'textarea', 'label' => 'Note']])->bindValues(['note' => "Budi & Ani\n100"])->display();

        $this->assertStringContainsString("Budi &amp; Ani<br />\n100", $html);
    }

    public function test_rich_text_is_shown_completely_and_without_scripts(): void
    {
        $html = (string) (new Redactor('body'))->value(
            '<p onclick="run()">Hello <strong>there</strong></p><script>run()</script><a href="javascript:run()">link</a><p>&lt;b&gt; '.str_repeat('word ', 5000).'END</p>'
        )->displayValue();

        $this->assertDoesNotMatchRegularExpression('/<script|<[^>]*(onclick|javascript:)|<b>/i', $html);
        $this->assertStringContainsString('END', $html);
        $this->assertStringNotContainsString('run()', $html);
        $this->assertStringContainsString(class_exists(HtmlSanitizer::class) ? '<strong>there</strong>' : "Hello there<br />\n", $html);
    }

    public function test_backups_need_the_permission(): void
    {
        $member = $this->person('member');
        $keeper = $this->person('keeper', [Permission::MANAGE_DB]);
        $this->gates();
        Bus::fake();

        $this->actingAs($member)->get(route('database-monitor::backup.index'))->assertForbidden()->assertDontSee('backup.sql');
        $this->actingAs($member)->post(route('database-monitor::backup.store'))->assertForbidden();
        Bus::assertNotDispatched(BackupDatabaseJob::class);

        $this->actingAs($keeper)->get(route('database-monitor::backup.index'))->assertOk()->assertSee('backup.sql');
        $this->actingAs($keeper)->post(route('database-monitor::backup.store'))->assertRedirect();
        Bus::assertDispatched(BackupDatabaseJob::class);
    }

    public function test_a_file_link_only_works_for_the_user_who_got_it(): void
    {
        $keeper = $this->person('keeper', [Permission::MANAGE_DB]);
        $member = $this->person('member');
        $this->actingAs($keeper);
        $key = app('laravolt.file-manager')->encode('backups::backup.sql');

        $this->get(route('file-manager::file.download', ['key' => $key]))->assertOk();
        $this->actingAs($member)->get(route('file-manager::file.download', ['key' => $key]))->assertNotFound();
        $this->actingAs($member)->delete(route('file-manager::file.destroy', $key))->assertNotFound();
        $this->assertFileExists($this->root.'/backup.sql');
        $this->actingAs($member)->get(route('file-manager::file.download', ['key' => 'garbage']))->assertNotFound();

        $this->actingAs($keeper)->delete(route('file-manager::file.destroy', $key))->assertRedirect();
        $this->assertFileDoesNotExist($this->root.'/backup.sql');
    }
}

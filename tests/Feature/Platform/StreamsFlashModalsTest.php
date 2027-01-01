<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\Platform;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\HtmlString;
use Laravolt\Lookup\Models\Lookup;
use Laravolt\Lookup\Requests\Lookup\Update;
use Laravolt\Middleware\DetectFlashMessage;
use Laravolt\Platform\Models\User;
use Laravolt\Platform\Services\Flash;
use Laravolt\Tests\AppTestCase;
use Laravolt\Ui\ModalBag;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Livewire\Livewire;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

class StreamsFlashModalsTest extends AppTestCase
{
    protected function getPackageProviders($app)
    {
        return array_values(array_unique(array_merge(parent::getPackageProviders($app), [
            \BladeUI\Icons\BladeIconsServiceProvider::class,
            \Laravolt\Suitable\ServiceProvider::class,
            \Laravolt\SemanticForm\ServiceProvider::class,
            \Laravolt\Avatar\ServiceProvider::class,
            \Laravolt\Lookup\ServiceProvider::class,
            \Spatie\MediaLibrary\MediaLibraryServiceProvider::class,
            \Laravolt\Media\ServiceProvider::class,
        ])));
    }

    public function test_messages_are_shown_as_text(): void
    {
        Route::middleware(['web', DetectFlashMessage::class])->get('/page', fn () => response('<main></main>'));
        Route::middleware('web')->get('/go', fn () => redirect('/page')->withSuccess('File <b>text</b> deleted'));
        Route::middleware('web')->get('/fail', fn () => redirect('/page')->withErrors(['a' => 'The <b>x</b> is required.', 'b' => 'Second <b>y</b>.']));

        foreach (['/go', '/fail'] as $path) {
            $html = $this->followingRedirects()->get($path)->assertOk()->getContent();
            $this->assertStringContainsString('&lt;b&gt;', $html, $path);
            $this->assertStringNotContainsString('<b>', $html, $path);
        }

        app(Flash::class)->success(new HtmlString('<b>saved</b>'));
        $this->assertSame('<b>saved</b>', collect(session('laravolt_flash'))->last()['message']);
    }

    public function test_only_the_modals_of_the_application_open(): void
    {
        $this->user('other');
        $this->actingAs($this->user('member'));

        foreach ([
            fn ($page) => $page->call('openModal', 'volt-user-table'),
            fn ($page) => $page->set('activeModal', 'x')->set('modals', ['x' => ['name' => 'volt-user-table']]),
        ] as $open) {
            try {
                $page = $open(Livewire::test(ModalBag::class));
                $html = method_exists($page, 'html') ? $page->html() : (string) $page->lastRenderedDom;
            } catch (Throwable $e) {
                $html = '';
            }
            $this->assertStringNotContainsString('other@example.test', $html);
        }
    }

    public function test_the_parent_of_a_lookup_is_in_the_parent_collection(): void
    {
        $this->artisan('migrate', ['--path' => dirname(__DIR__, 3).'/packages/lookup/database/migrations', '--realpath' => true])->run();
        config(['laravolt.lookup.collections' => ['city' => ['label' => 'City', 'parent' => 'province'], 'province' => ['label' => 'Province'], 'official' => ['label' => 'Official']]]);
        DB::table('platform_lookup')->insert([
            ['category' => 'city', 'lookup_key' => 'C1', 'lookup_value' => 'City'],
            ['category' => 'province', 'lookup_key' => 'P1', 'lookup_value' => 'Province'],
            ['category' => 'official', 'lookup_key' => 'O1', 'lookup_value' => 'Official'],
        ]);
        $city = Lookup::query()->where('lookup_key', 'C1')->first();
        $passes = function (?string $parent) use ($city): bool {
            $route = Route::put('/city', fn () => '')->bind(request());
            $route->setParameter('lookup', $city);
            request()->setRouteResolver(fn () => $route);

            return Validator::make(['lookup_key' => 'C1', 'lookup_value' => 'City', 'parent_key' => $parent], (new Update)->rules())->passes();
        };

        $this->assertTrue($passes('P1'));
        $this->assertTrue($passes(null));
        $this->assertFalse($passes('O1'));
    }

    public function test_media_is_streamed_to_its_owner_only(): void
    {
        if (! Route::has('media::stream')) {
            $this->markTestSkipped('This version has no stream route.');
        }
        if (! Schema::hasTable('media')) {
            (include dirname(__DIR__, 3).'/vendor/spatie/laravel-medialibrary/database/migrations/create_media_table.php.stub')->up();
        }
        $root = sys_get_temp_dir().'/media-stream-'.bin2hex(random_bytes(6));
        $adapter = new LocalFilesystemAdapter($root);
        config(['filesystems.disks.s3' => ['driver' => 's3', 'bucket' => 'test']]);
        Storage::set('s3', new FilesystemAdapter(new Filesystem($adapter), $adapter, []));
        [$owner, $other] = [$this->user('owner'), $this->user('other')];
        $media = (new Media)->forceFill([
            'model_type' => $owner->getMorphClass(), 'model_id' => $owner->getKey(), 'collection_name' => 'default', 'name' => 'file', 'file_name' => 'file.pdf',
            'mime_type' => 'application/pdf', 'disk' => 's3', 'conversions_disk' => 's3', 'size' => 11, 'manipulations' => [], 'custom_properties' => [], 'generated_conversions' => [], 'responsive_images' => [],
        ]);
        $media->save();
        Storage::disk('s3')->put($media->getPathRelativeToRoot(), 'THE CONTENT');
        Route::get('/login', fn () => 'login')->name('login');
        Route::getRoutes()->refreshNameLookups();
        $url = '/media/stream/'.$media->getKey();

        $this->get($url)->assertRedirect('/login');
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->assertSame('THE CONTENT', $this->actingAs($owner)->get($url)->assertOk()->streamedContent());

        Gate::define('view', fn ($user, $media) => $user->name === 'other');
        $this->actingAs($other)->get($url)->assertOk();
        (new \Illuminate\Filesystem\Filesystem)->deleteDirectory($root);
    }

    private function user(string $name): User
    {
        return tap((new User)->forceFill(['name' => $name, 'email' => $name.'@example.test', 'password' => Hash::make('secret'), 'status' => 'ACTIVE', 'timezone' => 'UTC']))->save();
    }
}

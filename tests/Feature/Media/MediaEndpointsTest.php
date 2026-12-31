<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\Media;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravolt\Media\ServiceProvider;
use Laravolt\Platform\Models\User;
use Laravolt\Tests\Bootstrap;
use Orchestra\Testbench\TestCase;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\MediaLibraryServiceProvider;

/**
 * What the media endpoints accept, and who may delete through them.
 */
class MediaEndpointsTest extends TestCase
{
    use Bootstrap {
        getPackageProviders as bootstrapPackageProviders;
        setUp as bootstrapSetUp;
    }

    private const HTML = "<!DOCTYPE html>\n<html><body><script>alert(1)</script></body></html>";

    private const SVG = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>';

    private string $scratch;

    protected function setUp(): void
    {
        $this->bootstrapSetUp();
        if (! Schema::hasTable('media')) {
            $stub = __DIR__.'/../../../vendor/spatie/laravel-medialibrary/database/migrations/create_media_table.php.stub';
            $migration = class_exists('CreateMediaTable', false) ? null : include $stub;
            (is_object($migration) ? $migration : new \CreateMediaTable)->up();
        }
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class);
        $this->withoutMiddleware('Illuminate\Foundation\Http\Middleware\PreventRequestForgery');
        Storage::fake('public');
        $this->scratch = sys_get_temp_dir().'/media-endpoints-'.bin2hex(random_bytes(6));
        File::makeDirectory($this->scratch);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->scratch);
        File::deleteDirectory(storage_path('app/chunks'));
        parent::tearDown();
    }

    protected function getPackageProviders($app)
    {
        // 6.17 - 6.19 assemble chunks with this package.
        $chunks = '\Pion\Laravel\ChunkUpload\Providers\ChunkUploadServiceProvider';

        return array_values(array_unique(array_merge(
            class_exists($chunks) ? [$chunks] : [],
            [\Akaunting\Setting\Provider::class, \Lavary\Menu\ServiceProvider::class],
            $this->bootstrapPackageProviders($app),
            [MediaLibraryServiceProvider::class, ServiceProvider::class]
        )));
    }

    public function test_it_refuses_files_that_run_as_code(): void
    {
        $this->actingAs($this->user('owner'));

        foreach ($this->handlers() as $handler) {
            foreach ([
                'page.html' => self::HTML, 'page.HTM' => self::HTML, 'page.xhtml' => self::HTML, 'page.shtml' => self::HTML,
                'logo.svg' => self::SVG, 'logo.svgz' => gzencode(self::SVG), 'feed.xml' => '<a/>', 'style.xsl' => '<a/>',
                'app.js' => 'alert(1)', 'map.kml' => '<a/>', 'shell.php' => '<?php echo 1;', 'shell.phtml' => '<?php echo 1;',
                'shell.php.jpg' => 'x', 'page.html.gz' => gzencode(self::HTML), 'page.html.tgz' => gzencode(self::HTML), 'empty.html' => '',
                "page.ht\u{200B}ml" => self::HTML, 'photo.jpg.html' => 'x',
                'photo.jpg' => self::HTML, 'page' => self::HTML, 'page.zzz' => "\n ".self::HTML,
            ] as $name => $content) {
                $this->assertSame(422, $this->send($handler, $this->file($name, $content))->status(), "$handler: $name");
            }
        }

        $this->assertNothingStored();
    }

    public function test_it_stores_ordinary_files(): void
    {
        $this->actingAs($this->user('owner'));
        $count = 0;

        foreach ($this->handlers() as $handler) {
            foreach ([
                'foto.jpg' => "\xFF\xD8\xFF\xE0\0\x10JFIF\0", 'surat.pdf' => "%PDF-1.4\n%%EOF\n", 'data.csv' => "a,b\n1,2\n",
                'surat.docx' => "PK\x03\x04", 'data.xlsx' => "PK\x03\x04", 'arsip.zip' => "PK\x03\x04", 'video.mp4' => "\0\0\0\x18ftypmp42",
                'laporan.xls' => '<table><tr><td>1</td></tr></table>', 'gambar.dwg' => 'AC1032', 'Résumé, 1 (final).pdf' => "%PDF-1.4\n",
                'catatan' => "tanpa ekstensi\n", 'aneh.zzz' => 'isi bebas',
            ] as $name => $content) {
                $response = $this->send($handler, $this->file($name, $content));
                $this->assertSame(200, $response->status(), "$handler: $name ".$response->getContent());
                $this->assertSame(++$count, Media::query()->count(), "$handler: $name ".$response->getContent());
            }
        }
    }

    public function test_it_never_takes_a_path_or_an_address_for_a_file(): void
    {
        $bait = $this->scratch.'/bait.txt';
        File::put($bait, 'bait');
        symlink($bait, $this->scratch.'/link.txt');
        $zip = new \ZipArchive;
        $zip->open($this->scratch.'/bait.zip', \ZipArchive::CREATE);
        $zip->addFromString('inner.txt', 'bait');
        $zip->close();

        foreach ([null, $this->user('owner')] as $user) {
            if ($user) {
                $this->actingAs($user);
            }
            foreach ([
                $bait, '../../../../../../../../../..'.$bait, $this->scratch.'/link.txt', 'file://'.$bait,
                'phar://'.$this->scratch.'/bait.zip/inner.txt', 'php://filter/resource='.$bait, 'php://input',
                'data:text/plain,bait', 'http://127.0.0.1:9/bait.txt', 'ftp://127.0.0.1:9/bait.txt', [$bait],
            ] as $value) {
                foreach ($this->handlers() as $handler) {
                    $status = $this->send($handler, $value, 'bait.txt')->status();
                    $this->assertContains($status, $handler === 'chunked' ? [400, 422] : [422], $handler.': '.json_encode($value));
                    $this->assertTrue(File::exists($bait), $handler.': '.json_encode($value));
                }
            }
            $this->postJson('/media/media', ['file' => $bait])->assertStatus(422);
            $this->postJson('/media/media', ['file' => [$bait]])->assertStatus(422);
            $this->postJson('/media/media')->assertStatus(422);
            $this->assertTrue(File::exists($bait));
        }

        $this->assertNothingStored();
    }

    /**
     * Guest media fails with the stock media model, which follows the guest's
     * own SQLite connection. An application with its own media model does
     * store it, so a guest gets the same checks there.
     */
    public function test_guests_get_the_same_checks_with_a_custom_media_model(): void
    {
        config(['media-library.media_model' => MediaOnDefaultConnection::class]);
        $bait = $this->scratch.'/bait.txt';
        File::put($bait, 'bait');

        foreach ($this->handlers() as $handler) {
            $this->assertSame(422, $this->send($handler, $this->file('page.html', self::HTML))->status(), $handler);
            $this->assertSame(422, $this->send($handler, $this->file('shell.php', '<?php echo 1;'))->status(), $handler);
            $this->assertContains($this->send($handler, $bait, 'bait.txt')->status(), $handler === 'chunked' ? [400, 422] : [422], $handler);
            $this->assertTrue(File::exists($bait), $handler);
        }
        $this->assertNothingStored();

        // The setup is real: an ordinary guest upload is stored.
        $this->assertSame(200, $this->send('redactor', $this->file('a.pdf', "%PDF-1.4\n"))->status());
        $this->assertSame(1, Media::query()->count());
    }

    /** Some versions ship their own users table; the stock one would clash. */
    protected function loadLaravelMigrations($database = []): void
    {
        if (glob(__DIR__.'/../../../database/migrations/*_create_users_table.php') === []) {
            parent::loadLaravelMigrations($database);
        }
    }

    public function test_only_the_owner_deletes_media(): void
    {
        $owner = $this->user('owner');
        $media = $owner->addMedia($this->file('a.pdf', "%PDF-1.4\n"))->toMediaCollection();
        $id = $media->getKey();

        foreach ([null, $this->user('other')] as $user) {
            if ($user) {
                $this->actingAs($user);
            }
            foreach ($this->deletions($id) as [$method, $url, $data]) {
                $this->json($method, $url, $data)->assertStatus(403);
                $this->assertSame(1, Media::query()->count());
            }
        }

        // A list of ids is not an id.
        foreach (array_filter($this->deletions([$id]), fn (array $one): bool => $one[0] === 'POST') as [$method, $url, $data]) {
            $this->json($method, $url, $data)->assertStatus(404);
        }
        $this->assertSame(1, Media::query()->count());

        $this->actingAs($owner);
        foreach ($this->deletions($id) as $i => $unused) {
            $id = $owner->addMedia($this->file("b$i.pdf", "%PDF-1.4\n"))->toMediaCollection()->getKey();
            [$method, $url, $data] = $this->deletions($id)[$i];
            $status = $this->json($method, $url, $data)->status();
            $this->assertContains($status, [200, 302]);
            $this->assertNull(Media::query()->find($id));
        }
    }

    public function test_each_chunked_upload_is_assembled_under_its_own_name(): void
    {
        $class = \Laravolt\Media\Upload\ResumableHandler::class;
        if (! class_exists($class)) {
            $this->assertFalse(class_exists($class));

            return;
        }

        $paths = [];
        foreach ([1, 2] as $try) {
            $handler = new $class(\Illuminate\Http\Request::create('/', 'POST', ['resumableIdentifier' => 'same', 'resumableFilename' => 'a.pdf']));
            $handler->saveChunk($this->file('blob', "%PDF-1.4\n$try"));
            $paths[] = $handler->assembleChunks();
        }
        $this->assertNotSame($paths[0], $paths[1]);
        $this->assertSame("%PDF-1.4\n1", file_get_contents($paths[0]));
        array_map('unlink', $paths);
    }

    public function test_an_application_can_open_a_type(): void
    {
        config(['media-upload.allow_active' => ['svg', 'php', 'phtml', 'htaccess', 'ini', 'config']]);
        $this->actingAs($this->user('owner'));

        foreach ($this->handlers() as $handler) {
            $this->assertSame(200, $this->send($handler, $this->file('logo.svg', self::SVG))->status(), $handler);
            $this->assertSame(422, $this->send($handler, $this->file('page.html', self::HTML))->status(), $handler);
            // No setting opens what a web server may execute.
            foreach (['a.php', 'a.PHP7', 'a.phtml', 'a.pht', 'a.phar', 'a.phps', 'a.cgi', 'a.pl', 'a.asp', 'a.jsp', 'a.php.txt', '.htaccess', '.user.ini', 'web.config', 'a.php ',
                'a.php;.jpg', 'a.asp;.jpg', 'a.php%00.jpg', 'a.php::$DATA', 'a.php:', 'a.php;', 'a.php.', 'a.php. .', '.php;',
                'web.config.', 'web.config..', 'web.config;', 'web.config;.jpg', 'web.config::$DATA', '.user.ini.', '.user.ini;', '.htaccess;', '.htaccess::$DATA', 'php.ini.'] as $name) {
                $this->assertSame(422, $this->send($handler, $this->file($name, 'x'))->status(), "$handler: $name");
            }
        }
        $this->assertSame(count($this->handlers()), Media::query()->count());
    }

    private function handlers(): array
    {
        return class_exists(\Laravolt\Media\MediaHandler\ChunkedMediaHandler::class)
            ? ['redactor', 'fileuploader', 'chunked']
            : ['redactor', 'fileuploader'];
    }

    private function deletions($id): array
    {
        $requests = [
            ['DELETE', '/media/media/'.(is_array($id) ? 0 : $id), []],
            ['POST', '/media/media', ['handler' => 'fileuploader', '_action' => 'delete', 'id' => $id]],
        ];
        if (in_array('chunked', $this->handlers(), true)) {
            $requests[] = ['POST', '/media/media', ['handler' => 'chunked', '_action' => 'delete', 'id' => $id]];
        }

        return $requests;
    }

    private function send(string $handler, $file, ?string $name = null)
    {
        $name = $name ?? $file->getClientOriginalName();
        $headers = ['Accept' => 'application/json'];

        if ($handler === 'redactor') {
            return $this->post('/media/media', ['file' => [$file]], $headers);
        }
        if ($handler === 'fileuploader') {
            return $this->post('/media/media', ['handler' => 'fileuploader', '_action' => 'upload', '_key' => 'file', 'file' => $file], $headers);
        }

        return $this->post('/media/chunk', [
            'file' => $file,
            'resumableChunkNumber' => 1,
            'resumableTotalChunks' => 1,
            'resumableChunkSize' => 1048576,
            'resumableTotalSize' => 1024,
            'resumableIdentifier' => 'one',
            'resumableFilename' => $name,
        ], $headers);
    }

    private function file(string $name, string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function user(string $name): User
    {
        return User::query()->forceCreate(['name' => $name, 'email' => $name.'@example.test', 'password' => 'secret']);
    }

    private function assertNothingStored(): void
    {
        $this->assertSame(0, Media::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
        $chunks = storage_path('app/chunks');
        $this->assertSame([], File::isDirectory($chunks) ? File::allFiles($chunks) : []);
    }
}

class MediaOnDefaultConnection extends Media
{
    protected $table = 'media';

    public function getConnectionName()
    {
        return config('database.default');
    }
}

<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravolt\Platform\Models\Guest;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

beforeEach(function (): void {
    Storage::fake('public');
    $this->withoutMiddleware(ValidateCsrfToken::class);
    if (! Guest::first()) {
        Guest::create(['name' => 'Guest User', 'email' => 'guest@example.com']);
    }
    $this->scratch = sys_get_temp_dir().'/upload-guard-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->scratch);
});

afterEach(function (): void {
    File::deleteDirectory($this->scratch);
    File::deleteDirectory(storage_path('app/chunks'));
});

const HTML = "<!DOCTYPE html>\n<html><body><script>alert(document.domain)</script></body></html>";
const SVG = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>';

function png(): string
{
    return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
}

function jpeg(): string
{
    ob_start();
    imagejpeg(imagecreatetruecolor(8, 8));

    return (string) ob_get_clean();
}

function zipWith(array $entries): string
{
    $path = tempnam(sys_get_temp_dir(), 'zip');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($entries as $name => $content) {
        $zip->addFromString($name, $content);
    }
    $zip->close();
    $bytes = file_get_contents($path);
    unlink($path);

    return $bytes;
}

function office(string $part): string
{
    return zipWith([
        '[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>',
        '_rels/.rels' => '<?xml version="1.0"?><Relationships/>',
        $part => '<?xml version="1.0"?><x/>',
    ]);
}

/** Send one file through the named handler, the way its client does. */
function sendFile(string $handler, mixed $file, ?string $name = null): TestResponse
{
    $name ??= $file instanceof UploadedFile ? $file->getClientOriginalName() : 'photo.jpg';

    return test()->post(...match ($handler) {
        'redactor' => ['/media/media', ['file' => [$file]]],
        'fileuploader' => ['/media/media', ['handler' => 'fileuploader', '_action' => 'upload', '_key' => 'file', 'file' => $file]],
        'chunked' => ['/media/chunk', [
            'file' => $file,
            'resumableChunkNumber' => 1,
            'resumableTotalChunks' => 1,
            'resumableIdentifier' => 'one',
            'resumableFilename' => $name,
        ]],
    }, headers: ['Accept' => 'application/json']);
}

function upload(string $name, string $content): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content);
}

function expectNothingStored(): void
{
    expect(Media::query()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([])
        ->and(File::isDirectory(storage_path('app/chunks')) ? File::allFiles(storage_path('app/chunks')) : [])->toBe([]);
}

dataset('handlers', ['redactor', 'fileuploader', 'chunked']);

dataset('active files', [
    'html' => ['page.html', HTML],
    'htm' => ['page.htm', HTML],
    'upper case' => ['page.HTML', HTML],
    'xhtml' => ['page.xhtml', HTML],
    'shtml' => ['page.shtml', HTML],
    'svg' => ['logo.svg', SVG],
    'svgz' => ['logo.svgz', SVG],
    'xml' => ['feed.xml', '<?xml version="1.0"?><a/>'],
    'xsl' => ['style.xsl', '<?xml version="1.0"?><a/>'],
    'js' => ['app.js', 'alert(1)'],
    'mjs' => ['app.mjs', 'alert(1)'],
    'php' => ['shell.php', '<?php echo 1;'],
    'html named jpg' => ['photo.jpg', HTML],
    'html named csv' => ['data.csv', HTML],
    'html named pdf' => ['doc.pdf', HTML],
    'svg named png' => ['logo.png', SVG],
    'png named html' => ['photo.html', fn () => png()],
    'png named svg' => ['photo.svg', fn () => png()],
    'empty html' => ['page.html', ''],
    'html served as gzip encoding' => ['page.html.gz', fn () => gzencode(HTML)],
    'html in a tgz name' => ['page.html.tgz', fn () => gzencode(HTML)],
    'svg in a tgz name' => ['logo.svg.tgz', fn () => gzencode(SVG)],
    'two extensions, html last' => ['photo.jpg.html', fn () => jpeg()],
    'php before an image extension' => ['shell.php.jpg', fn () => jpeg()],
    'markup hidden behind binary bytes, heic' => ['photo.heic', "<html><script>alert(1)</script>\0\0\1\2\xFF\xFE"],
    'markup hidden behind binary bytes, mp3' => ['a.mp3', "\n <script>alert(1)</script>\0\0\1\2\xFF\xFE"],
    'hidden character in the extension' => ["page.ht\u{200B}ml", HTML],
    'no extension' => ['page', HTML],
    'trailing dot' => ['page.html.', HTML],
    'unknown extension' => ['page.zzz', HTML],
    'server config' => ['.htaccess', 'AddType text/html .jpg'],
]);

it('refuses files that can run in the browser', function (string $handler, string $name, string|Closure $content): void {
    sendFile($handler, upload($name, value($content)))->assertStatus(422);

    expectNothingStored();
})->with('handlers')->with('active files');

it('stores ordinary files', function (string $handler, string $name, Closure $content): void {
    sendFile($handler, upload($name, $content()))->assertOk();

    $media = Media::query()->sole();
    expect(pathinfo($media->file_name, PATHINFO_EXTENSION))->toBe(pathinfo($name, PATHINFO_EXTENSION));
    Storage::disk('public')->assertExists($media->getPathRelativeToRoot());
})->with('handlers')->with([
    'jpg' => ['foto.jpg', fn () => jpeg()],
    'JPG' => ['FOTO.JPG', fn () => jpeg()],
    'png' => ['logo.png', fn () => png()],
    'png exported from svg' => ['logo.svg.png', fn () => png()],
    'pdf' => ['surat.pdf', fn () => "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n"],
    'docx' => ['surat.docx', fn () => office('word/document.xml')],
    'xlsx' => ['data.xlsx', fn () => office('xl/workbook.xml')],
    'csv' => ['data.csv', fn () => "nama,umur\nAni,30\nBudi,31\n"],
    'txt' => ['catatan.txt', fn () => "Halo dunia\n"],
    'zip' => ['arsip.zip', fn () => zipWith(['a.txt' => 'a'])],
    'mp4' => ['video.mp4', fn () => "\0\0\0\x18ftypmp42\0\0\0\0mp42isom\0\0\0\x08free\0\0\0\x08mdat"],
    'name in another script' => ['Résumé, bagian 1 (final).pdf', fn () => "%PDF-1.4\n%%EOF\n"],
]);

it('never takes a path or an address for a file', function (string $handler, string $prefix): void {
    $bait = $this->scratch.'/bait.txt';
    File::put($bait, 'bait');
    $archive = $this->scratch.'/bait.zip';
    File::put($archive, zipWith(['inner.txt' => 'bait']));
    symlink($bait, $this->scratch.'/link.txt');

    $value = match ($prefix) {
        'nested array' => [[$bait]],
        'symlink' => $this->scratch.'/link.txt',
        'phar://' => 'phar://'.$archive.'/inner.txt',
        'zip://' => 'zip://'.$archive.'#inner.txt',
        'data:' => 'data:text/plain,bait',
        'http://', 'ftp://' => $prefix.'127.0.0.1:9/bait.txt',
        default => $prefix.$bait,
    };

    sendFile($handler, $value)->assertStatus(422);

    expect(File::exists($bait))->toBeTrue();
    expectNothingStored();
})->with('handlers')->with([
    'absolute path' => '',
    'relative path' => '../../../../../../../../../..',
    'file://', 'phar://', 'zip://', 'compress.zlib://', 'php://filter/resource=', 'glob://', 'data:', 'http://', 'ftp://', 'nested array', 'symlink',
]);

it('refuses a path sent as plain text or as JSON to the redactor handler', function (): void {
    $bait = $this->scratch.'/bait.txt';
    File::put($bait, 'bait');

    $this->postJson('/media/media', ['file' => $bait])->assertStatus(422);
    $this->postJson('/media/media', ['file' => [$bait]])->assertStatus(422);
    $this->postJson('/media/media', ['file' => []])->assertStatus(422);
    $this->postJson('/media/media')->assertStatus(422);

    expect(File::exists($bait))->toBeTrue();
    expectNothingStored();
});

it('stores nothing when one of several files is refused', function (): void {
    $bait = $this->scratch.'/bait.txt';
    File::put($bait, 'bait');

    $this->post('/media/media', ['file' => [upload('a.png', png()), $bait]])->assertStatus(422);
    $this->post('/media/media', ['file' => [upload('a.png', png()), upload('b.html', HTML)]])->assertStatus(422);

    expect(File::exists($bait))->toBeTrue();
    expectNothingStored();
});

it('refuses a chunked upload by name before storing a chunk', function (): void {
    $this->post('/media/chunk', [
        'file' => upload('blob', 'x'),
        'resumableChunkNumber' => 1,
        'resumableTotalChunks' => 2,
        'resumableIdentifier' => 'two',
        'resumableFilename' => 'page.html',
    ])->assertStatus(422);
    expectNothingStored();
});

it('drops the earlier chunks when a later one is refused', function (): void {
    $this->actingAs(Laravolt\Platform\Models\User::query()->forceCreate(['name' => 'Up', 'email' => 'up@example.test', 'password' => 'secret']));
    $chunk = fn (int $number, string $name) => $this->post('/media/chunk', [
        'file' => upload('blob', 'x'),
        'resumableChunkNumber' => $number,
        'resumableTotalChunks' => 2,
        'resumableIdentifier' => 'mixed',
        'resumableFilename' => $name,
    ]);

    $chunk(1, 'ok.txt')->assertOk();
    $chunk(2, 'page.html')->assertStatus(422);
    expectNothingStored();
});

it('does not trust the type the client declares', function (string $handler, string $name): void {
    $path = $this->scratch.'/upload';
    File::put($path, HTML);

    sendFile($handler, new UploadedFile($path, $name, 'image/png', null, true))->assertStatus(422);
    expectNothingStored();
})->with('handlers')->with(['photo.png', 'page.html']);

it('takes a missing file name pattern for the default', function (): void {
    config(['chunked-upload.validation.filename_pattern' => null]);

    sendFile('chunked', upload('a.png', png()))->assertOk();
});

it('answers a list of ids with not found', function (string $handler): void {
    $this->post('/media/media', ['handler' => $handler, '_action' => 'delete', 'id' => [1, 2]])->assertNotFound();
})->with(['fileuploader', 'chunked']);

it('keeps ordinary names with punctuation', function (string $name): void {
    sendFile('fileuploader', upload($name, "%PDF-1.4\n"))->assertOk();
})->with(['Diskon 10.5%.pdf', 'Bab 2; PHP dasar.pdf', 'Pukul 10:30.pdf', 'v1.2 (final).pdf', 'php.pdf', 'Surat No.12; revisi.pdf']);

it('checks the assembled content of a chunked upload and cleans up', function (): void {
    $this->actingAs(Laravolt\Platform\Models\User::query()->forceCreate(['name' => 'Up', 'email' => 'up@example.test', 'password' => 'secret']));

    foreach (str_split(HTML, 40) as $i => $part) {
        $last = $this->post('/media/chunk', [
            'file' => upload('blob', $part),
            'resumableChunkNumber' => $i + 1,
            'resumableTotalChunks' => (int) ceil(strlen(HTML) / 40),
            'resumableIdentifier' => 'parts',
            'resumableFilename' => 'photo.jpg',
        ]);
    }

    $last->assertStatus(422);
    expectNothingStored();
});

it('answers malformed chunk fields without an error page', function (array $fields): void {
    $response = $this->post('/media/chunk', ['file' => upload('a.png', png()), 'resumableFilename' => 'a.png', ...$fields]);

    expect($response->status())->toBeIn([200, 422]);
})->with([
    'name as a list' => [['resumableFilename' => ['a.png']]],
    'identifier as a list' => [['resumableIdentifier' => ['x']]],
]);

it('keeps refusing active types an old published list still names', function (): void {
    config([
        'chunked-upload.allowed_mime_types' => ['image/svg+xml', 'application/xml', 'text/html'],
        'media-upload.types' => [...config('media-upload.types'), 'svg' => ['image/svg+xml'], 'html' => ['text/html']],
    ]);

    foreach (['redactor', 'fileuploader', 'chunked'] as $handler) {
        sendFile($handler, upload('logo.svg', SVG))->assertStatus(422);
        sendFile($handler, upload('page.html', HTML))->assertStatus(422);
    }
    expectNothingStored();
});

it('lets the application open one active type on purpose', function (string $handler): void {
    config([
        'chunked-upload.allowed_mime_types' => null,
        'media-upload.types' => [...config('media-upload.types'), 'svg' => ['image/svg+xml']],
        'media-upload.allow_active' => ['svg'],
    ]);

    sendFile($handler, upload('logo.svg', SVG))->assertOk();
    sendFile($handler, upload('page.html', HTML))->assertStatus(422);
    expect(Media::query()->count())->toBe(1);
})->with('handlers');

it('has no setting that opens files a server may execute', function (string $handler, string $name): void {
    $extension = trim(strtolower(pathinfo($name, PATHINFO_EXTENSION)));
    config([
        'chunked-upload.allowed_mime_types' => null,
        'media-library.disallowed_extensions' => [],
        'media-upload.types' => [...config('media-upload.types'), $extension => ['*'], 'php' => ['*']],
        'media-upload.allow_active' => [$extension, 'php', 'svg', 'html'],
    ]);

    sendFile($handler, upload($name, 'plain text'))->assertStatus(422);
    expectNothingStored();
})->with('handlers')->with([
    'a.php', 'a.PHP', 'a.php5', 'a.php7', 'a.phtml', 'a.pht', 'a.phar', 'a.phps', 'a.cgi', 'a.pl', 'a.asp', 'a.aspx', 'a.jsp', 'a.shtml',
    'a.php;.jpg', 'a.asp;.jpg', 'a.Php5;.jpg', 'a.htaccess;.jpg', 'a.php%00.jpg', 'a.php::$DATA', 'a.php:', 'a.php;', 'a.php.', 'a.php. .',
    'web.config.', 'web.config;', 'web.config;.jpg', 'web.config::$DATA', '.user.ini.', '.user.ini;', '.htaccess;', 'php.ini.',
    'a.php.txt', 'a.phtml.jpg', '.htaccess', '.user.ini', 'web.config', 'WEB.CONFIG', "a.ph\u{200B}p", 'a.php ',
]);

it('applies the narrower chunked list to chunked uploads only', function (array $list): void {
    config(['chunked-upload.allowed_mime_types' => $list]);

    sendFile('chunked', upload('a.pdf', "%PDF-1.4\n%%EOF\n"))->assertStatus(422);
    sendFile('chunked', upload('a.png', png()))->assertOk();
    sendFile('fileuploader', upload('a.pdf', "%PDF-1.4\n%%EOF\n"))->assertOk();
})->with([[['image/png']], [['image/*']]]);

it('checks files stored through request()->media()', function (): void {
    Route::post('/form', fn () => count(request()->media('files')->store()))->middleware('web');

    $this->post('/form', ['files' => [upload('page.html', HTML)]], ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonValidationErrors('files');
    expectNothingStored();
    $this->post('/form', ['files' => [upload('a.png', png())]])->assertOk();
    expect(Media::query()->count())->toBe(1);

    // A single file input sends the file itself, not a list.
    $this->post('/form', ['files' => upload('page.html', HTML)], ['Accept' => 'application/json'])->assertStatus(422);
    $this->post('/form', ['files' => upload('b.png', png())])->assertOk();
    expect(Media::query()->count())->toBe(2);
});

it('refuses active types for direct-to-storage uploads', function (string $name, string $type): void {
    config([
        'client-upload.enabled' => true,
        'client-upload.allowed_mime_types' => null,
        'client-upload.allowed_extensions' => null,
    ]);

    $this->postJson('/media/client-upload/initiate', ['filename' => $name, 'content_type' => $type, 'file_size' => 10])
        ->assertStatus(422);
    expect(Media::query()->count())->toBe(0);
})->with([
    ['page.html', 'text/html'],
    ['page.html', 'image/png'],
    ['page.html ', 'image/png'],
    ['photo.png', 'text/html; charset=utf-8'],
    ['logo.svg', 'image/svg+xml'],
    ['map.kml', 'application/octet-stream'],
]);

it('ships defaults without active types', function (): void {
    foreach (array_keys(config('media-upload.types')) as $extension) {
        expect(Laravolt\Media\Upload\UploadGuard::isActiveName('file.'.$extension))->toBeFalse();
    }
    foreach ([...config('chunked-upload.allowed_mime_types'), ...config('client-upload.allowed_mime_types')] as $type) {
        expect(Laravolt\Media\Upload\UploadGuard::isActiveMimeType($type))->toBeFalse();
    }
    foreach (config('client-upload.allowed_extensions') as $extension) {
        expect(Laravolt\Media\Upload\UploadGuard::isActiveName('file.'.$extension))->toBeFalse();
    }
});

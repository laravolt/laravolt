<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\Platform;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Laravolt\Platform\Models\User;
use Laravolt\Tests\AppTestCase;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class UploadsAccessTest extends AppTestCase
{
    private object $client;

    private string $root;

    protected function getPackageProviders($app)
    {
        return array_values(array_unique(array_merge(parent::getPackageProviders($app), [
            \Spatie\MediaLibrary\MediaLibraryServiceProvider::class,
            \Laravolt\Media\ServiceProvider::class,
            \Pion\Laravel\ChunkUpload\Providers\ChunkUploadServiceProvider::class,
        ])));
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate', ['--path' => dirname(__DIR__, 3).'/database/migrations', '--realpath' => true])->run();
        if (! \Illuminate\Support\Facades\Schema::hasTable('media')) {
            (include dirname(__DIR__, 3).'/vendor/spatie/laravel-medialibrary/database/migrations/create_media_table.php.stub')->up();
        }

        $this->root = sys_get_temp_dir().'/uploads-'.bin2hex(random_bytes(6));
        config(['filesystems.disks.local.root' => $this->root.'/local', 'filesystems.disks.public.root' => $this->root.'/public']);
        Storage::forgetDisk(['local', 'public']);

        $this->client = new class
        {
            public array $signed = [];

            public array $aborted = [];

            public function getCommand(string $name, array $arguments): array
            {
                return $arguments;
            }

            public function createPresignedRequest(array $command, $expires): \GuzzleHttp\Psr7\Request
            {
                $this->signed[] = $command['Key'];

                return new \GuzzleHttp\Psr7\Request('PUT', 'https://bucket.example.test/'.$command['Key'].'?signature=x');
            }

            public function abortMultipartUpload(array $arguments): void
            {
                $this->aborted[] = $arguments['Key'];
            }
        };
        config(['client-upload.enabled' => true, 'client-upload.disk' => 'bucket']);
        Storage::set('bucket', new class($this->client)
        {
            public function __construct(private object $client) {}

            public function getClient(): object
            {
                return $this->client;
            }

            public function getConfig(): array
            {
                return ['bucket' => 'bucket'];
            }
        });
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    private function token(array $data = []): string
    {
        $json = json_encode(array_merge([
            'key' => '1/report.pdf', 'filename' => 'report.pdf', 'content_type' => 'application/pdf', 'file_size' => 1024,
            'upload_id' => 'upload-1', 'media_id' => null, 'user_id' => null, 'expires_at' => now()->addHour()->timestamp,
        ], $data), JSON_UNESCAPED_SLASHES);

        return base64_encode($json.'|'.hash_hmac('sha256', $json, config('app.key')));
    }

    public function test_direct_uploads_are_signed_only_for_their_uploader(): void
    {
        $request = ['key' => '1/report.pdf', 'upload_id' => 'upload-1', 'part_number' => 1, 'part_numbers' => [1, 2]];
        $refused = [
            'no token' => $request,
            'another upload' => ['upload_id' => 'upload-2', 'upload_token' => $this->token()] + $request,
            'another file' => ['key' => '2/other.pdf', 'upload_token' => $this->token()] + $request,
            'another person' => ['upload_token' => $this->token(['user_id' => 999])] + $request,
        ];
        foreach ($refused as $case => $data) {
            foreach (['presign-part', 'presign-parts', 'abort'] as $step) {
                $this->postJson("/media/client-upload/$step", $data);
                $this->assertSame([[], []], [$this->client->signed, $this->client->aborted], "$step: $case");
            }
        }

        $this->postJson('/media/client-upload/presign-part', ['upload_token' => $this->token()] + $request)->assertOk();
        $this->postJson('/media/client-upload/presign-parts', ['upload_token' => $this->token()] + $request)->assertOk();
        $this->postJson('/media/client-upload/abort', ['upload_token' => $this->token()] + $request)->assertOk();
        $this->assertCount(3, $this->client->signed);
        $this->assertCount(1, $this->client->aborted);
    }

    public function test_direct_uploads_can_require_a_login(): void
    {
        config(['client-upload.security.require_auth' => true]);

        $this->postJson('/media/client-upload/presign-part', [
            'key' => '1/report.pdf', 'upload_id' => 'upload-1', 'part_number' => 1, 'upload_token' => $this->token(),
        ])->assertUnauthorized();
        $this->assertSame([], $this->client->signed);
    }

    private function chunk(string $content, int $number, int $total, string $id = 'same-id', array $extra = [])
    {
        return $this->post('/media/chunk', $extra + [
            'file' => UploadedFile::fake()->createWithContent('a.pdf', $content),
            'resumableChunkNumber' => $number, 'resumableTotalChunks' => $total,
            'resumableIdentifier' => $id, 'resumableFilename' => 'a.pdf',
        ]);
    }

    private function signIn(string $name): void
    {
        $this->app['session']->setId(str_pad(strtolower($name), 40, 'a'));
        $this->withCookie(config('session.cookie'), str_pad(strtolower($name), 40, 'a'));
        $this->actingAs(User::query()->where('name', $name)->first()
            ?? User::query()->forceCreate(['name' => $name, 'email' => "$name@example.test", 'password' => 'secret']));
    }

    private function stored(): int
    {
        return (int) collect(Storage::disk('local')->allFiles('chunks'))->sum(fn ($file) => Storage::disk('local')->size($file));
    }

    public function test_a_normal_upload_in_chunks_is_stored_whole(): void
    {
        $this->signIn('Ana');
        $this->chunk("%PDF-1.4\n".str_repeat('a', 500), 1, 2)->assertOk();
        $this->chunk(str_repeat('b', 500), 2, 2)->assertOk()->assertJson(['success' => true]);

        $this->assertSame("%PDF-1.4\n".str_repeat('a', 500).str_repeat('b', 500), file_get_contents(Media::query()->first()->getPath()));
        $this->assertSame(0, $this->stored());
    }

    public function test_chunks_of_two_people_are_not_mixed(): void
    {
        $this->signIn('Ana');
        $this->chunk("%PDF-1.4\nana", 1, 2)->assertOk();
        $this->signIn('Budi');
        $this->chunk('budi', 2, 2);

        foreach (Media::query()->get() as $media) {
            $this->assertStringNotContainsString('ana', file_get_contents($media->getPath()));
        }
        $this->assertGreaterThanOrEqual(12, $this->stored());
    }

    public function test_an_upload_cannot_grow_above_the_limit(): void
    {
        config(['chunked-upload.max_file_size' => 1000]);
        $this->signIn('Ana');

        $this->chunk("%PDF-1.4\n", 1, 9, 'declared', ['resumableTotalSize' => 5000])->assertStatus(413);
        $this->assertSame(0, $this->stored());

        $this->chunk(str_repeat('a', 600), 1, 9)->assertOk();
        $this->chunk(str_repeat('a', 300), 1, 9)->assertOk();
        $this->chunk(str_repeat('a', 600), 2, 9)->assertOk();
        $this->chunk(str_repeat('a', 600), 3, 9)->assertStatus(413);
        $this->assertSame(0, $this->stored());

        // Without the fields of Resumable.js.
        foreach ([0, 1, 2] as $number) {
            $this->post('/media/chunk', ['file' => UploadedFile::fake()->createWithContent('a.pdf', str_repeat('a', 600)), 'chunk' => $number, 'chunks' => 9]);
            $this->assertLessThanOrEqual(1000, $this->stored());
        }

        $this->post('/media/chunk', ['file' => UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n".str_repeat('a', 1000))])->assertStatus(413);
        $this->assertSame(0, Media::query()->count());
    }

    public function test_unfinished_uploads_are_limited_per_person(): void
    {
        config(['chunked-upload.validation.max_pending_uploads' => 2]);

        $this->signIn('Ana');
        $this->chunk('a', 1, 3, 'one')->assertOk();
        $this->chunk('a', 1, 3, 'two')->assertOk();
        $this->chunk('a', 1, 3, 'three')->assertStatus(429);
        $this->chunk('a', 2, 3, 'two')->assertOk();

        $this->signIn('Budi');
        $this->chunk('a', 1, 3, 'three')->assertOk();
    }
}

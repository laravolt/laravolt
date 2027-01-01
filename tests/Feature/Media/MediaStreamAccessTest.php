<?php

declare(strict_types=1);

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Laravolt\Platform\Models\User;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Symfony\Component\HttpFoundation\StreamedResponse;

beforeEach(function (): void {
    $this->bucket = sys_get_temp_dir().'/media-stream-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->bucket);

    $adapter = new LocalFilesystemAdapter($this->bucket);
    config(['filesystems.disks.s3' => ['driver' => 's3', 'bucket' => 'test'], 'media-library.disk_name' => 's3']);
    Storage::set('s3', new FilesystemAdapter(new Filesystem($adapter), $adapter, ['url' => 'https://bucket.example.test']));

    $make = fn (string $name): User => User::query()->forceCreate([
        'name' => $name, 'email' => $name.'@example.test', 'password' => 'secret',
    ]);
    $this->owner = $make('owner');
    $this->other = $make('other');

    $this->media = $this->owner
        ->addMedia(UploadedFile::fake()->createWithContent('file.pdf', "%PDF-1.4\nTHE CONTENT\n%%EOF\n"))
        ->toMediaCollection();
});

afterEach(function (): void {
    File::deleteDirectory($this->bucket);
});

it('refuses media of another user', function (): void {
    $response = $this->actingAs($this->other)->get('/media/stream/'.$this->media->getKey());

    $content = $response->baseResponse instanceof StreamedResponse
        ? $response->streamedContent()
        : (string) $response->getContent();

    expect($content)->not->toContain('THE CONTENT')
        ->and($response->getStatusCode())->toBeIn([403, 404]);
});

it('streams media to its owner', function (): void {
    $response = $this->actingAs($this->owner)->get('/media/stream/'.$this->media->getKey());

    $response->assertOk();
    expect($response->streamedContent())->toContain('THE CONTENT');
});

it('streams media the application allows', function (): void {
    Illuminate\Support\Facades\Gate::define('view', fn (User $user, $media) => $user->name === 'other');

    expect($this->actingAs($this->other)->get('/media/stream/'.$this->media->getKey())->assertOk()->streamedContent())
        ->toContain('THE CONTENT');
});

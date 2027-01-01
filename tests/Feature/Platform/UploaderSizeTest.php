<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Laravolt\SemanticForm\Facade as Form;
use Laravolt\SemanticForm\ServiceProvider;

beforeEach(function () {
    $this->app->register(ServiceProvider::class);

    $this->file = 'uploader-size-'.bin2hex(random_bytes(6));
    $this->outside = dirname(public_path()).'/'.$this->file.'.txt';
    $this->inside = public_path($this->file.'.pdf');
    file_put_contents($this->outside, str_repeat('x', 4321));
    file_put_contents($this->inside, str_repeat('x', 1234));
    Route::middleware('web')->get('uploader-size', fn () => (string) Form::uploader('attachment')->value(old('_attachment', '[]')));
    Route::middleware('web')->post('uploader-size', function () {
        request()->validate(['title' => 'required']);
    });

    $this->size = function (string $path): int {
        $html = $this->from('uploader-size')
            ->followingRedirects()
            ->post('uploader-size', ['_token' => csrf_token(), '_attachment' => json_encode([$path])])
            ->assertOk()
            ->getContent();

        expect(preg_match('/data-fileuploader-files="([^"]*)"/', $html, $match))->toBe(1);

        return json_decode(html_entity_decode($match[1], ENT_QUOTES), true)[0]['size'];
    };
});

afterEach(function () {
    @unlink($this->outside);
    @unlink($this->inside);
});

test('shows the size of a file in the public folder', function () {
    expect(($this->size)('/'.$this->file.'.pdf'))->toBe(1234);
});

test('shows no size for other files', function () {
    expect(($this->size)('/../'.$this->file.'.txt'))->toBe(0);
});

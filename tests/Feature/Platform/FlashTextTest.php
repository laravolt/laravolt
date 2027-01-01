<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Laravolt\Middleware\DetectFlashMessage;
use Laravolt\Platform\Models\User;

function flashMessage(string $html): string
{
    expect(preg_match('/createToast\((\{.*\})\)/', $html, $match))->toBe(1);

    return json_decode($match[1], true, 512, JSON_THROW_ON_ERROR)['message'];
}

beforeEach(function (): void {
    if (! app()->bound('laravolt.file-manager')) {
        app()->register(Laravolt\FileManager\ServiceProvider::class);
        Route::getRoutes()->refreshNameLookups();
    }
    app('router')->pushMiddlewareToGroup('web', DetectFlashMessage::class);

    Route::middleware('web')->get('/files', fn () => response('<main></main>'));

    $this->admin = User::query()->forceCreate(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'secret']);
    $this->withoutMiddleware(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
});

it('shows the name of a deleted file as text', function (): void {
    $root = sys_get_temp_dir().'/flash-'.uniqid();
    mkdir($root);
    config(['filesystems.disks.uploads' => ['driver' => 'local', 'root' => $root]]);
    $name = '<b>text<b>'.'.txt';
    file_put_contents($root.'/'.$name, 'content');

    $this->actingAs($this->admin);
    $key = app('laravolt.file-manager')->encode('uploads::'.$name);

    $html = $this->from('/files')
        ->followingRedirects()
        ->delete(route('file-manager::file.destroy', $key))
        ->assertOk()
        ->getContent();

    @rmdir($root);


    expect(flashMessage($html))
        ->toContain('.txt')
        ->not->toContain('<b>');
});

it('shows a message as text', function (): void {
    Route::middleware('web')->post('/delete', fn () => redirect('/files')->withSuccess('User '.'<b>text<b>'.' deleted'));

    $html = $this->followingRedirects()->post('/delete')->getContent();

    expect(flashMessage($html))->toContain('deleted')->not->toContain('<b>');
});

it('shows validation messages as a list of text', function (): void {
    Route::middleware('web')->post('/save', fn () => request()->validate([
        'rows.*.name' => 'required',
        'title' => 'required',
    ]));

    $html = $this->from('/files')->followingRedirects()
        ->post('/save', ['rows' => ['<b>text<b>' => ['name' => '']]])
        ->getContent();

    expect(flashMessage($html))->toContain('<li>')->not->toContain('<b>');
});

it('keeps an HtmlString as HTML', function (): void {
    app(Laravolt\Platform\Services\Flash::class)->success(new Illuminate\Support\HtmlString('<b>saved</b>'));

    expect(session('laravolt_flash')[0]['message'])->toBe('<b>saved</b>');
});

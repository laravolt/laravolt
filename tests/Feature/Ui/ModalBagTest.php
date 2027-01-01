<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Laravolt\Platform\Models\User;
use Laravolt\Tests\PackageTest;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Symfony\Component\HttpKernel\Exception\HttpException;
abstract class ModalBagTestCase extends PackageTest
{
    protected function getPackageProviders($app)
    {
        return [
            BladeUI\Icons\BladeIconsServiceProvider::class,
            Laravolt\Support\SupportServiceProvider::class,
            Laravolt\Suitable\ServiceProvider::class,
            Laravolt\SemanticForm\ServiceProvider::class,
            Laravolt\Avatar\ServiceProvider::class,
            ...parent::getPackageProviders($app),
        ];
    }
}

uses(ModalBagTestCase::class, Illuminate\Foundation\Testing\RefreshDatabase::class);

it('only opens the modals of the application', function (array $updates, array $calls): void {
    Route::middleware(['web', 'auth'])->get('/home', fn () => Blade::render("<html><head></head><body>@livewire('volt-modal-bag')</body></html>"));

    User::query()->forceCreate(['name' => 'Other', 'email' => 'other@example.test', 'password' => 'secret']);
    $member = User::query()->forceCreate(['name' => 'Member', 'email' => 'member@example.test', 'password' => 'secret'])->fresh();

    $this->actingAs($member)->get(route('epicentrum::users.index'))->assertForbidden();

    $html = $this->actingAs($member)->get('/home')->assertOk()->getContent();
    preg_match('/wire:snapshot="([^"]+)"/', $html, $match);
    $snapshot = html_entity_decode($match[1], ENT_QUOTES);

    $response = $this->actingAs($member)->postJson(app('livewire')->getUpdateUri(), [
        '_token' => csrf_token(),
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => (object) $updates,
            'calls' => $calls,
        ]],
    ], ['X-Livewire' => '1']);
    if ($response->exception !== null) {
        expect($response->exception)->toBeInstanceOf(
            $calls === [] ? CannotUpdateLockedPropertyException::class : HttpException::class
        );
    }

    expect($response->getContent())->not->toContain('other@example.test');
})->with([
    'a call' => [[], [['path' => '', 'method' => 'openModal', 'params' => ['volt-user-table'], 'metadata' => []]]],
    'a property' => [['modals' => ['x' => ['name' => 'volt-user-table']], 'activeModal' => 'x'], []],
]);

it('opens a modal of the application', function (): void {
    config(['laravolt.ui.modals' => ['edit-profile']]);

    $modals = new Laravolt\Ui\ModalBag;
    $modals->openModal('edit-profile');

    expect(array_column($modals->modals, 'name'))->toBe(['edit-profile']);
});

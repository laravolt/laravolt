<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravolt\Platform\Models\User;
use Laravolt\Suitable\Columns\Text;
use Laravolt\Suitable\ServiceProvider;
use Laravolt\Suitable\TableView as SuitableTableView;
use Laravolt\Tests\PackageTest;
use Laravolt\Ui\TableView;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Livewire;

uses(PackageTest::class, RefreshDatabase::class);

class ActionsTable extends TableView
{
    public bool $showSearchbox = false;

    public function data()
    {
        return DB::table('users')->orderBy('name')->get();
    }

    public function columns(): array
    {
        return [Text::make('name', 'Name')];
    }
}

beforeEach(function () {
    User::create(['name' => 'Jane', 'email' => 'jane@example.com', 'password' => 'secret']);
});

test('table internals are not browser actions', function (string $method, array $params) {
    expect(fn () => Livewire::test(ActionsTable::class)->call($method, ...$params))
        ->toThrow(MethodNotFoundException::class);
})->with([
    ['resolve', ['users']],
    ['resolve', [User::class]],
    ['data', []],
    ['columns', []],
    ['filters', []],
    ['summary', []],
]);

test('table actions still work', function () {
    Livewire::test(ActionsTable::class)
        ->assertSee('Jane')
        ->assertDontSee('jane@example.com')
        ->call('sortBy', 'name')
        ->assertSet('sort', 'name')
        ->call('changePerPage', 30)
        ->assertSet('perPage', 30)
        ->call('resetFilters')
        ->assertSee('Jane');
});

test('the column search box shows the value as text', function (mixed $value, string $expected) {
    $this->app->register(ServiceProvider::class);

    Route::middleware('web')->get('/people', fn () => (new class([['name' => 'Budi']]) extends SuitableTableView
    {
        protected function columns()
        {
            return [Text::make('name', 'Name')->searchable()];
        }
    })->render());

    $response = $this->get('/people?'.http_build_query(['filter' => ['name' => $value]]))->assertOk();

    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
    $input = (new DOMXPath($dom))->query('//input[@name="filter[name]"]')->item(0);

    expect($input->getAttribute('value'))->toBe($expected)
        ->and($input->attributes->length)->toBe(4);
})->with([
    ['Budi', 'Budi'],
    ['a "quoted" <b>name</b>', 'a "quoted" <b>name</b>'],
    [['nested' => 'x'], ''],
]);

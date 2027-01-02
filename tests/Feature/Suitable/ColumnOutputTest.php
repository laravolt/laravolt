<?php

declare(strict_types=1);

use Illuminate\Support\HtmlString;
use Laravolt\Platform\Models\User;
use Laravolt\SemanticForm\Elements\Select;
use Laravolt\SemanticForm\ServiceProvider;
use Laravolt\Suitable\Columns\Button;
use Laravolt\Suitable\Columns\Date;
use Laravolt\Suitable\Columns\DateTime;
use Laravolt\Suitable\Columns\Dropdown;
use Laravolt\Suitable\Columns\Html;
use Laravolt\Suitable\Columns\Id;
use Laravolt\Suitable\Columns\Image;
use Laravolt\Suitable\Columns\Label;
use Laravolt\Suitable\Columns\MultipleValues;
use Laravolt\Suitable\Columns\Text;
use Laravolt\Suitable\Columns\Url;
use Laravolt\Tests\PackageTest;

uses(PackageTest::class);

$cell = fn ($column, $value) => (string) $column->cell((new User)->forceFill(['id' => $value, 'field' => $value]), collect(), null);

it('shows a stored value as text', function (Closure $column) use ($cell): void {
    $html = $cell($column(), '"\'><img src=x data-canary="1">');

    $document = new DOMDocument;
    @$document->loadHTML('<div>'.$html.'</div>');
    expect((new DOMXPath($document))->query('//*[@data-canary]')->length)->toBe(0);
})->with([
    'label' => [fn () => Label::make('field')],
    'text' => [fn () => Text::make('field')],
    'url' => [fn () => Url::make('field')],
    'button' => [fn () => Button::make('field')->label('Open')],
    'image' => [fn () => Image::make('field')->width(10)->height(10)],
    'date' => [fn () => Date::make('field')],
    'date time' => [fn () => DateTime::make('field')],
    'id' => [fn () => tap(Id::make('id'), fn () => null)],
    'multiple values' => [fn () => MultipleValues::make('field')],
    'dropdown' => [fn () => Dropdown::make(fn ($menu, $row) => $menu->item($row->field, $row->field, $row->field))],
]);

it('only links to addresses that open a page', function (string $value, bool $linked) use ($cell): void {
    expect(str_contains($cell(Url::make('field'), $value), 'href='))->toBe($linked)
        ->and(str_contains($cell(Button::make('field'), $value), 'href="#"'))->toBe(! $linked)
        ->and($cell(Dropdown::make(fn ($menu, $row) => $menu->item('Open', $row->field)), $value))->toContain($linked ? "href='".e($value)."'" : "href='#'");
})->with([
    ['https://example.test/a?b=1&c=2', true],
    ['/users/1', true],
    ['mailto:a@example.test', true],
    ['javascript://example.test/%0aalert(1)', false],
    ['JavaScript://example.test/%0aalert(1)', false],
    ['data://text/html,test', false],
    ['vbscript://example.test/', false],
]);

it('keeps the address and the markup that an application gives on purpose', function () use ($cell): void {
    expect($cell(Url::make('field'), 'https://example.test/a?b=1&c=2'))->toBe('<a themed href="https://example.test/a?b=1&amp;c=2">https://example.test/a?b=1&amp;c=2</a>')
        ->and($cell(Label::make('field'), new HtmlString('<b>new</b>')))->toContain('<b>new</b>')
        ->and($cell(Label::make('field')->addClassIf('ACTIVE', 'green'), 'ACTIVE'))->toContain('green')->toContain('>ACTIVE<')
        ->and($cell(Label::make('field'), null))->toBe('-')
        ->and($cell(Date::make('field'), '2026-01-02'))->toContain('2026')
        ->and($cell(Date::make('field'), 'unknown'))->toBe('unknown');
});

it('keeps the formatting of the html column and drops what can run script', function () use ($cell): void {
    $html = $cell(Html::make('field'), '<p class="lead">a <b>b</b> <a href="/c?d=1&amp;e=2" onclick="run()">c</a> <a href="javascript:run()">d</a> <img src="/e.png" onerror="run()"></p><script>run()</script>');

    expect($html)->toContain('<b>b</b>')->toContain('class="lead"')->toContain('href="/c?d')->toContain('src="/e.png"')
        ->not->toContain('onclick')->not->toContain('onerror')->not->toContain('javascript')->not->toContain('<script')
        ->and($cell(Html::make('field'), null))->toBe('')
        ->and($cell(Html::make('field'), str_repeat('<b>x</b>', 7000).'<img src=x onerror=run()>'))->toBe(str_repeat('x', 7000));
});

it('shows the options of a form as text', function (): void {
    app()->register(ServiceProvider::class);
    $html = (new Select('field', ['"><i>1' => 'One', '"><i>2' => ['"><i>3' => 'Three']]))->render()
        .app('semantic-form')->checkboxGroup('field', ['a' => '<i>4', 'b' => ['label' => '<i>5']])->render()
        .app('semantic-form')->radioGroup('field', ['a' => '<i>6', 'b' => ['label' => '<i>7'], 'c' => new HtmlString('<b>8</b>')])->render();

    expect($html)->not->toContain('<i>')->toContain('value="&quot;&gt;&lt;i&gt;1"')->toContain('<b>8</b>');
});

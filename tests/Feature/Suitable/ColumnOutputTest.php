<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\Suitable;

use Illuminate\Support\HtmlString;
use Laravolt\Platform\Models\User;
use Laravolt\SemanticForm\Elements\Select;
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
use Laravolt\Tests\AppTestCase;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;

class ColumnOutputTest extends AppTestCase
{
    public function test_a_stored_value_is_shown_as_text(): void
    {
        $columns = [
            Label::make('field'), Text::make('field'), Url::make('field'), Button::make('field')->label('Open'),
            Image::make('field')->width(10)->height(10), Date::make('field'), DateTime::make('field'), Id::make('id'),
            MultipleValues::make('field'), Dropdown::make(fn ($menu, $row) => $menu->item($row->field, $row->field, $row->field)),
        ];

        foreach ($columns as $column) {
            $html = $this->cell($column, '"\'><img src=x data-canary="1">');
            $document = new \DOMDocument();
            @$document->loadHTML('<div>'.$html.'</div>');
            $this->assertSame(0, (new \DOMXPath($document))->query('//*[@data-canary]')->length, get_class($column).': '.$html);
        }
    }

    public function test_only_addresses_that_open_a_page_are_linked(): void
    {
        foreach ([
            'https://example.test/a?b=1&c=2' => true, '/users/1' => true, 'mailto:a@example.test' => true,
            'javascript://example.test/%0aalert(1)' => false, 'JavaScript://example.test/%0aalert(1)' => false,
            'data://text/html,test' => false, 'vbscript://example.test/' => false,
        ] as $address => $linked) {
            $this->assertSame($linked, strpos($this->cell(Url::make('field'), $address), 'href=') !== false, $address);
            $this->assertSame(!$linked, strpos($this->cell(Button::make('field'), $address), 'href="#"') !== false, $address);
            $menu = $this->cell(Dropdown::make(fn ($menu, $row) => $menu->item('Open', $row->field)), $address);
            $this->assertStringContainsString($linked ? "href='".e($address)."'" : "href='#'", $menu);
        }
    }

    public function test_the_address_and_the_markup_an_application_gives_on_purpose_are_kept(): void
    {
        $this->assertSame(
            '<a themed href="https://example.test/a?b=1&amp;c=2">https://example.test/a?b=1&amp;c=2</a>',
            $this->cell(Url::make('field'), 'https://example.test/a?b=1&c=2')
        );
        $this->assertStringContainsString('<b>new</b>', $this->cell(Label::make('field'), new HtmlString('<b>new</b>')));
        $this->assertStringContainsString('green">ACTIVE<', $this->cell(Label::make('field')->addClassIf('ACTIVE', 'green'), 'ACTIVE'));
        $this->assertSame('-', $this->cell(Label::make('field'), null));
        $this->assertStringContainsString('2026', $this->cell(Date::make('field'), '2026-01-02'));
        $this->assertSame('unknown', $this->cell(Date::make('field'), 'unknown'));
    }

    public function test_the_html_column_keeps_formatting_and_drops_what_can_run_script(): void
    {
        $html = $this->cell(Html::make('field'), '<p class="lead">a <b>b</b> <a href="/c?d=1&amp;e=2" onclick="run()">c</a> <a href="javascript:run()">d</a> <img src="/e.png" onerror="run()"></p><script>run()</script>');

        foreach (['onclick', 'onerror', 'javascript', '<script'] as $part) {
            $this->assertStringNotContainsString($part, $html);
        }
        if (class_exists(HtmlSanitizer::class)) {
            foreach (['<b>b</b>', 'class="lead"', 'href="/c?d', 'src="/e.png"'] as $part) {
                $this->assertStringContainsString($part, $html);
            }
        } else {
            $this->assertStringContainsString('a b c d', $html);
        }
        $this->assertSame('', $this->cell(Html::make('field'), null));
        $this->assertSame(str_repeat('x', 7000), $this->cell(Html::make('field'), str_repeat('<b>x</b>', 7000).'<img src=x onerror=run()>'));
    }

    public function test_the_options_of_a_form_are_shown_as_text(): void
    {
        $this->app->register(\Laravolt\SemanticForm\ServiceProvider::class);
        $html = (new Select('field', ['"><i>1' => 'One', '"><i>2' => ['"><i>3' => 'Three']]))->render()
            .app('semantic-form')->checkboxGroup('field', ['a' => '<i>4', 'b' => ['label' => '<i>5']])->render()
            .app('semantic-form')->radioGroup('field', ['a' => '<i>6', 'b' => ['label' => '<i>7'], 'c' => new HtmlString('<b>8</b>')])->render();

        $this->assertStringNotContainsString('<i>', $html);
        $this->assertStringContainsString('value="&quot;&gt;&lt;i&gt;1"', $html);
        $this->assertStringContainsString('<b>8</b>', $html);
    }

    private function cell($column, $value): string
    {
        return (string) $column->cell((new User())->forceFill(['id' => $value, 'field' => $value]), collect(), null);
    }
}

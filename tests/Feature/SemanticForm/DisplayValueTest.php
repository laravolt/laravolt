<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\SemanticForm;

use Laravolt\PrelineForm\Elements\Select as PrelineSelect;
use Laravolt\PrelineForm\Elements\Text as PrelineText;
use Laravolt\PrelineForm\Elements\Uploader as PrelineUploader;
use Laravolt\SemanticForm\Elements\Redactor;
use Laravolt\SemanticForm\Elements\Select;
use Laravolt\SemanticForm\Elements\Text;
use Laravolt\SemanticForm\Elements\Uploader;
use Laravolt\Tests\PackageTest;
use PHPUnit\Framework\Attributes\DataProvider;

class DisplayValueTest extends PackageTest
{
    public function test_text_value_is_shown_as_text(): void
    {
        $display = (new Text('note'))->value('<b>bold</b> & co')->displayValue();

        $this->assertSame('&lt;b&gt;bold&lt;/b&gt; &amp; co', $display);
    }

    public function test_text_value_keeps_line_breaks(): void
    {
        $display = (new Text('note'))->value("first\nsecond")->displayValue();

        $this->assertSame("first<br />\nsecond", $display);
    }

    public function test_select_option_label_is_shown_as_text(): void
    {
        $display = (new Select('status', ['a' => '<i>Active</i>']))->value('a')->displayValue();

        $this->assertSame('&lt;i&gt;Active&lt;/i&gt;', $display);
    }

    public function test_uploader_lists_files_as_text_inside_the_list(): void
    {
        $display = (new Uploader('files'))->value(['https://example.test/storage/1/report.pdf'])->displayValue();

        $this->assertStringStartsWith("<div class='ui list'><div class='item'>", $display);
        $this->assertStringEndsWith('</a></div></div>', $display);

        $named = (new Uploader('files'))->value(['https://example.test/storage/1/<b>report</b>.pdf'])->displayValue();

        $this->assertStringContainsString('&lt;b&gt;report&lt;/b&gt;.pdf', $named);
        $this->assertStringNotContainsString('<b>', $named);
    }

    public function test_redactor_keeps_formatting_and_drops_event_handlers(): void
    {
        $display = (new Redactor('body'))
            ->value('<p onclick="track()">Hello <strong>there</strong></p>')
            ->displayValue();

        $this->assertStringContainsString('<strong>there</strong>', $display);
        $this->assertStringContainsString('<p>', $display);
        $this->assertStringNotContainsString('onclick', $display);
    }

    public function test_preline_form_values_are_shown_as_text(): void
    {
        $this->assertSame(
            '&lt;b&gt;bold&lt;/b&gt;',
            (new PrelineText('note'))->value('<b>bold</b>')->displayValue()
        );

        $this->assertSame(
            '&lt;i&gt;Active&lt;/i&gt;',
            (new PrelineSelect('status', ['a' => '<i>Active</i>']))->select('a')->displayValue()
        );
    }

    public function test_very_long_rich_text_is_shown_as_plain_text(): void
    {
        $display = (new Redactor('body'))->value('<p onclick="run()">'.str_repeat('word <b>x</b> ', 5000).'</p><script>run()</script><p>1 &lt; 2 END</p>')->displayValue();

        $this->assertStringEndsWith('1 &lt; 2 END', $display);
        $this->assertSame(5000, substr_count($display, 'word x'));
        $this->assertDoesNotMatchRegularExpression('/<(?!br)|run/', $display);
    }

    public function test_formatting_is_kept_up_to_the_limit(): void
    {
        $value = '<b>'.str_repeat('a', 50000 - 7).'</b>';

        $this->assertSame($value, (new Redactor('body'))->value($value)->displayValue());
        $this->assertSame(str_repeat('a', 50000 - 6), (new Redactor('body'))->value('<b>'.str_repeat('a', 50000 - 6).'</b>')->displayValue());
    }

    /** Values that take the HTML parser minutes, or a regular expression half a minute. */
    public function test_costly_rich_text_is_shown_quickly(): void
    {
        $started = microtime(true);

        foreach ([str_repeat('<script>', 150000), str_repeat('<div>', 200000), '<b '.implode('/', range(1, 150000)).'>', '<b data:image/'.implode('/', range(1, 150000)).'>'] as $value) {
            $this->assertSame('a', (new Redactor('body'))->value('<p>a</p>'.$value)->displayValue());
        }

        $this->assertLessThan(10, microtime(true) - $started);
    }

    public function test_redactor_shows_long_text_completely(): void
    {
        $display = (new Redactor('body'))->value('<p>'.str_repeat('word ', 5000).'END</p>')->displayValue();

        $this->assertStringEndsWith('END</p>', $display);
    }

    /**
     * @param  class-string  $uploader
     */
    #[DataProvider('uploaders')]
    public function test_files_only_link_to_web_addresses(string $uploader): void
    {
        foreach (['javascript://a%0arun()', 'JavaScript://a%0arun()', 'data://text/html,run()', 'vbscript://a%0arun()', 'file://host/a.pdf'] as $value) {
            $field = (new $uploader('files'))->value([$value, 'https://example.test/b.pdf']);

            $files = html_entity_decode($field->render());

            $this->assertSame(1, substr_count($field->displayValue(), '<a '), $value);
            $this->assertDoesNotMatchRegularExpression('/href=.'.preg_quote($value, '/').'/i', $field->displayValue());
            $this->assertStringContainsString('b.pdf', $files);
            $this->assertStringNotContainsString(str_replace('/', '\/', $value), $files);
        }

        // Browsers ignore spaces and tabs in front of, and tabs inside, an address.
        foreach ([' javascript:run()', "\tjavascript://a%0arun()", "java\tscript://a%0arun()", 'javascript:run()', 'javascript&colon;run()', '/storage/1/a.pdf', 'storage/1/a.pdf'] as $value) {
            preg_match('/href=["\'](.*?)["\']/', (new $uploader('files'))->value([$value])->displayValue(), $link);

            $this->assertStringStartsWith('http://localhost/', $link[1]);
        }
    }

    /**
     * @return array<string, array{class-string}>
     */
    public static function uploaders(): array
    {
        return ['semantic-form' => [Uploader::class], 'preline-form' => [PrelineUploader::class]];
    }
}

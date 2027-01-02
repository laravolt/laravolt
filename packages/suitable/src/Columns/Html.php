<?php

namespace Laravolt\Suitable\Columns;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class Html extends Column implements ColumnInterface
{
    private const MAX_FORMATTED_BYTES = 50000;

    protected $allowedTags = [
        '<a>',
        '<b>',
        '<blockquote>',
        '<br>',
        '<code>',
        '<del>',
        '<dd>',
        '<dl>',
        '<dt>',
        '<em>',
        '<h1>',
        '<h2>',
        '<h3>',
        '<h4>',
        '<h5>',
        '<h6>',
        '<hr>',
        '<i>',
        '<img>',
        '<kbd>',
        '<li>',
        '<ol>',
        '<p>',
        '<pre>',
        '<s>',
        '<sup>',
        '<sub>',
        '<strong>',
        '<strike>',
        '<ul>',
    ];

    public function cell($cell, $collection, $loop)
    {
        if ($this->field instanceof \Closure) {
            $html = call_user_func($this->field, $cell, $collection, $loop);
        } else {
            $html = data_get($cell, $this->field);
        }

        $html = strip_tags((string) $html, implode($this->allowedTags));

        // Cleaning the formatting needs symfony/html-sanitizer (PHP 8.1), and takes too long for very
        // long text. Otherwise the text is shown without its formatting.
        if (!class_exists(HtmlSanitizer::class) || strlen($html) > self::MAX_FORMATTED_BYTES) {
            return nl2br(e(trim(html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'))));
        }

        $config = (new HtmlSanitizerConfig())
            ->allowSafeElements()
            ->allowAttribute('class', '*')
            ->allowRelativeLinks()
            ->allowRelativeMedias()
            ->withMaxInputLength(self::MAX_FORMATTED_BYTES);

        return (new HtmlSanitizer($config))->sanitize($html);
    }

    public function setAllowedTags(array $allowedTags)
    {
        $this->allowedTags = $allowedTags;

        return $this;
    }
}

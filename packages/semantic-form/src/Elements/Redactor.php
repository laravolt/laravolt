<?php

namespace Laravolt\SemanticForm\Elements;

use Illuminate\Support\Facades\Route;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class Redactor extends TextArea
{
    protected $mediaUrl;

    protected $fallbackMediaUrl = 'media::store';

    public function mediaUrl(string $url)
    {
        $this->mediaUrl = $url;

        return $this;
    }

    /**
     * Redactor stores rich text, so the display table keeps its formatting but
     * drops anything that can run script. That needs symfony/html-sanitizer (PHP 8.1);
     * without it the text is shown without its formatting.
     */
    public function displayValue()
    {
        $value = $this->getValue();

        if (!is_string($value)) {
            return parent::displayValue();
        }

        if (!class_exists(HtmlSanitizer::class)) {
            $text = preg_replace('#<(script|style)\b.*?</\1\s*>#is', '', $value) ?? $value;
            $text = strip_tags(preg_replace('#<br\s*/?>|</(?:p|div|li|tr|h[1-6]|blockquote)>#i', "\n", $text));

            return nl2br(static::escapeDisplayValue(trim(html_entity_decode($text, ENT_QUOTES, 'UTF-8'))));
        }

        $config = (new HtmlSanitizerConfig())
            ->allowSafeElements()
            ->allowRelativeLinks()
            ->allowRelativeMedias()
            ->withMaxInputLength(PHP_INT_MAX);

        return (new HtmlSanitizer($config))->sanitize($value);
    }

    protected function beforeRender()
    {
        $url = $this->mediaUrl;

        if (!$url) {
            $url = Route::has($this->fallbackMediaUrl) ? route($this->fallbackMediaUrl) : false;
        }
        if ($url) {
            $this->data('upload-url', $url);
        }
    }
}

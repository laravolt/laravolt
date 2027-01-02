<?php

declare(strict_types=1);

namespace Laravolt\SemanticForm\Elements;

use Illuminate\Support\Facades\Route;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class Redactor extends TextArea
{
    /**
     * The time to clean HTML grows much faster than its length: at this length
     * the worst case takes about 2 seconds, at twice the length more than 6.
     */
    private const MAX_FORMATTED_BYTES = 50000;

    protected $mediaUrl;

    protected $fallbackMediaUrl = 'media::store';

    public function mediaUrl(string $url)
    {
        $this->mediaUrl = $url;

        return $this;
    }

    /**
     * Redactor stores rich text, so the display table keeps its formatting but
     * drops anything that can run script (event handlers, script, javascript: links).
     * Very long text is shown without its formatting.
     */
    public function displayValue()
    {
        $value = $this->getValue();

        if (! is_string($value)) {
            return parent::displayValue();
        }

        if (strlen($value) > self::MAX_FORMATTED_BYTES) {
            $text = preg_replace('#<(script|style)\b.*?(?:</\1\s*>|\z)#is', '', $value) ?? $value;
            $text = strip_tags(preg_replace('#<br\s*/?>|</(?:p|div|li|tr|h[1-6]|blockquote)>#i', "\n", $text));

            return nl2br(static::escapeDisplayValue(trim(html_entity_decode($text, ENT_QUOTES, 'UTF-8'))));
        }

        $config = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowRelativeLinks()
            ->allowRelativeMedias()
            // The default cuts off text after 20,000 characters.
            ->withMaxInputLength(self::MAX_FORMATTED_BYTES);

        return (new HtmlSanitizer($config))->sanitize($value);
    }

    public function render()
    {
        $result = parent::render();

        return $result.$this->renderScript();
    }

    protected function beforeRender()
    {
        $url = $this->mediaUrl;

        if (! $url) {
            $url = Route::has($this->fallbackMediaUrl) ? route($this->fallbackMediaUrl) : false;
        }
        if ($url) {
            $this->data('upload-url', $url);
        }
    }

    protected function renderScript()
    {
        return <<<HTML
<script>
    document.addEventListener('DOMContentLoaded', function() {
        let uploadUrl = document.querySelector('[data-token="{$this->getAttribute('data-token')}"]').dataset.uploadUrl;

        Redactor('[data-token="{$this->getAttribute('data-token')}"]', {
            minHeight: '100px',
            toolbar: {
                stickyTopOffset: 60
            },
            image: {
                upload: uploadUrl
            }
        });
    });
</script>
HTML;
    }
}

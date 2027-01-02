<?php

declare(strict_types=1);

namespace Laravolt\SemanticForm\Elements;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

class Uploader extends Input
{
    protected $attributes = [
        'type' => 'file',
        'class' => 'uploader',
        'data-limit' => 1,
        'data-max-size' => 1, // in MB, not used by the uploader script
        'data-file-max-size' => 1024, // per file, in MB
    ];

    protected $ajax = true;

    protected $mediaUrl;

    protected $fallbackMediaUrl = 'media::store';

    public function limit(int $limit)
    {
        return $this->data('limit', $limit);
    }

    public function maxSize(int $size)
    {
        return $this->data('max-size', $size);
    }

    public function fileMaxSize(int $size)
    {
        return $this->data('file-max-size', $size);
    }

    public function extensions(array $extensions)
    {
        return $this->data('extensions', implode(',', $extensions));
    }

    public function ajax($ajax = true)
    {
        $this->ajax = $ajax;

        return $this;
    }

    public function mediaUrl(string $url)
    {
        $this->mediaUrl = $url;

        return $this;
    }

    public function displayValue()
    {
        if (is_array($this->value)) {
            $output = "<div class='ui list'>";

            foreach ($this->value as $media) {
                $output .= $media['file'] === null
                    ? sprintf("<div class='item'>%s</div>", e($media['name']))
                    : sprintf(
                        "<div class='item'><a href='%s' target='_blank' rel='noopener'>%s <i class='icon paperclip'></i></a></div>",
                        e($media['file']),
                        e($media['name'])
                    );
            }

            return $output.'</div>';
        }

        return null;
    }

    protected function beforeRender()
    {
        $url = $this->mediaUrl;

        if (! $url) {
            $url = Route::has($this->fallbackMediaUrl) ?
                URL::route($this->fallbackMediaUrl, ['handler' => 'fileuploader'])
                : false;
        }

        if ($this->ajax && $url) {
            $this->data('media-url', $url);
        }
    }

    protected function setValue($mediaCollection)
    {
        if ($mediaCollection instanceof Model) {
            $mediaCollection = [$mediaCollection];
        }

        if (is_string($mediaCollection)) {
            $temp = json_decode($mediaCollection);
            if (json_last_error() === JSON_ERROR_NONE) {
                $mediaCollection = $temp;
            } else {
                $mediaCollection = [$mediaCollection];
            }
        }

        if (! is_iterable($mediaCollection)) {
            return $this;
        }

        $data = [];
        foreach ($mediaCollection as $media) {
            if ($media instanceof Model) {
                $data[] = [
                    'file' => $media->getFullUrl(),
                    'name' => $media->file_name,
                    'size' => $media->size,
                    'type' => $media->mime_type,
                    'data' => [
                        'id' => $media->getKey(),
                    ],
                ];
            } else {
                $data[] = [
                    'file' => $this->webAddress((string) $media),
                    'name' => basename($media),
                    'size' => $this->getFileSizeFromPath($media),
                    'type' => $this->getFileTypeFromPath($media),
                    'data' => [
                        'id' => $this->extractIdFromMediaUrl($media),
                    ],
                ];
            }
        }

        $this->data('files', array_values(array_filter($data, fn (array $file): bool => $file['file'] !== null)));
        $this->value = $data;

        return $this;
    }

    /**
     * The address of a stored value, or null when it is not a web address. Values
     * can come from a form, and a browser runs the code in a javascript: address.
     */
    protected function webAddress(string $value): ?string
    {
        $url = URL::to($value);

        return preg_match('#^(?:https?://|/)#i', $url) === 1 ? $url : null;
    }

    protected function getFileSizeFromPath($path)
    {
        // First try local file if available
        $localPath = public_path(str_replace(url('/'), '', $path));

        // Only files inside the public folder; the path can come from a form.
        $public = realpath(public_path());
        $file = realpath($localPath);

        if ($public && $file && is_file($file) && str_starts_with($file, $public.DIRECTORY_SEPARATOR)) {
            return filesize($file);
        }

        return 0; // Default if can't determine size
    }

    protected function getFileTypeFromPath($path)
    {
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $mimeTypes = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'pdf' => 'application/pdf',
            // Add more types as needed
        ];

        return $mimeTypes[mb_strtolower($extension)] ?? 'application/octet-stream';
    }

    protected function extractIdFromMediaUrl($url)
    {
        // Example implementation - adjust regex pattern based on your URL structure
        if (preg_match('#/storage/(\d+)/#', $url, $matches)) {
            return $matches[1];
        }

        return null;
    }
}

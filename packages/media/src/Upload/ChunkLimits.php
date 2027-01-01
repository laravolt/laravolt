<?php

declare(strict_types=1);

namespace Laravolt\Media\Upload;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Laravolt\Media\ChunkedUploadConfig;
use Pion\Laravel\ChunkUpload\Config\AbstractConfig;
use Pion\Laravel\ChunkUpload\Handler\AbstractHandler;
use Pion\Laravel\ChunkUpload\Storage\ChunkStorage;

/**
 * Enforces chunked-upload.max_file_size and validation.max_pending_uploads before a chunk is stored.
 */
class ChunkLimits
{
    /**
     * @param  class-string<AbstractHandler>  $handlerClass
     *
     * @throws UploadLimitExceeded
     */
    public static function check(Request $request, string $handlerClass): void
    {
        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            return;
        }

        $maxSize = ChunkedUploadConfig::getMaxFileSize() ?? PHP_INT_MAX;
        $declared = max(array_map(fn ($field) => is_numeric($request->input($field)) ? (int) $request->input($field) : 0, [
            'resumableTotalSize', 'totalSize', 'dztotalfilesize', 'flowTotalSize',
        ]));
        if (max($declared, (int) $file->getSize()) > $maxSize) {
            throw self::tooLarge();
        }

        $handler = new $handlerClass($request, $file, AbstractConfig::config());
        if (! $handler->isChunkedUpload()) {
            return;
        }

        $storage = app(ChunkStorage::class);
        $directory = $storage->directory();
        $name = (string) $handler->getChunkFileName();
        $current = self::namesOf($name, '')[0];

        $chunks = $uploads = [];
        foreach ($storage->disk()->allFiles($directory) as $path) {
            $names = self::namesOf($path, $directory);
            $uploads[end($names)] = true;
            if (in_array($current, $names, true)) {
                $chunks[] = $path;
            }
        }

        // What the library puts in every chunk name of this person: the session id, or the address and browser.
        $owner = preg_replace('/^-[0-9a-f]{32}-?|\.'.ChunkStorage::CHUNK_EXTENSION.'$/', '', $handler->createChunkFileName(''));
        if ($owner !== '' && $chunks === []) {
            $pending = array_filter(array_keys($uploads), fn ($upload) => str_contains((string) $upload, $owner));
            if (count($pending) >= max(1, ChunkedUploadConfig::getMaxPendingUploads())) {
                throw new UploadLimitExceeded('Too many unfinished uploads. Finish or cancel one first.', 429);
            }
        }

        // The declared size comes from the client: check what is on disk too.
        $numbered = preg_match('/\.(\d+)\.'.ChunkStorage::CHUNK_EXTENSION.'$/', $name, $number) === 1;
        $stored = 0;
        foreach ($chunks as $path) {
            // A chunk that is sent again replaces the stored one.
            $replaced = $numbered
                ? preg_match('/(^|\.)'.$number[1].'\.'.ChunkStorage::CHUNK_EXTENSION.'$/', basename($path)) === 1
                : $handler->isFirstChunk();
            $stored += $replaced ? 0 : $storage->disk()->size($path);
        }
        if ($stored + (int) $file->getSize() > $maxSize) {
            $storage->disk()->delete($chunks);

            throw self::tooLarge();
        }
    }

    /**
     * The possible names of the upload that a chunk belongs to. Versions of the library store it as
     * {name}.part, {name}.{number}.part or {name}/{number}.part, and may split the name over directories.
     *
     * @return array<int, string>
     */
    private static function namesOf(string $path, string $directory): array
    {
        $extension = ChunkStorage::CHUNK_EXTENSION;
        $path = substr($path, strlen($directory));
        $names = [preg_replace('/(\.\d+)?\.'.$extension.'$/', '', str_replace('/', '', $path))];
        if (str_contains($path, '/') && preg_match('/^\d+\.'.$extension.'$/', basename($path)) === 1) {
            $names[] = str_replace('/', '', dirname($path));
        }

        return preg_replace('/[^A-Za-z0-9._-]/', '_', $names);
    }

    private static function tooLarge(): UploadLimitExceeded
    {
        return new UploadLimitExceeded('The file is larger than the upload limit.', 413);
    }
}

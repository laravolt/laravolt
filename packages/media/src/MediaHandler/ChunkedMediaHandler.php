<?php

declare(strict_types=1);

namespace Laravolt\Media\MediaHandler;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Laravolt\Media\ChunkedUploadConfig;
use Laravolt\Media\MediaDeletion;
use Laravolt\Media\Upload\ResumableHandler;
use Laravolt\Media\Upload\UploadGuard;
use Laravolt\Media\Upload\UploadLimitExceeded;
use Laravolt\Media\Upload\UploadRejected;
use Laravolt\Platform\Models\Guest;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileCannotBeAdded;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class ChunkedMediaHandler
{
    public function __invoke(): JsonResponse
    {
        return match (request('_action', 'upload')) {
            'upload' => $this->upload(),
            'status' => $this->status(),
            'delete' => $this->delete(),
            default => response()->json(['success' => false, 'message' => 'Unknown action'], 400),
        };
    }

    /**
     * Handle chunk upload
     */
    protected function upload(): JsonResponse
    {
        try {
            $chunk = request('file');
            if ($chunk === null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Upload missing file exception',
                ], 400);
            }

            if (! $chunk instanceof UploadedFile || ! $chunk->isValid()) {
                throw new UploadRejected('No valid file was uploaded.');
            }

            $handler = new ResumableHandler(request());

            // Refuse by name before the chunk is written.
            try {
                $filename = $this->acceptedFilename($chunk);
            } catch (UploadRejected $e) {
                $handler->discard();

                throw $e;
            }

            $handler->saveChunk($chunk);

            if ($handler->isComplete()) {
                $assembledPath = $handler->assembleChunks();
                $uploadedFile = new UploadedFile(
                    $assembledPath,
                    $filename,
                    null,
                    null,
                    true
                );

                try {
                    return $this->saveFile($uploadedFile);
                } finally {
                    // Still there when the file was refused.
                    if (file_exists($assembledPath)) {
                        unlink($assembledPath);
                    }
                }
            }

            return response()->json([
                'done' => $handler->getPercentageDone(),
                'status' => true,
            ]);
        } catch (UploadLimitExceeded|UploadRejected $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $e->status);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * The name the upload will be stored under.
     *
     * @throws UploadRejected
     */
    protected function acceptedFilename(UploadedFile $chunk): string
    {
        $filename = request()->input('resumableFilename', request()->input('filename', $chunk->getClientOriginalName()));
        if (! is_string($filename)) {
            throw new UploadRejected('The file name is not valid.');
        }

        $filename = basename($filename);
        $extension = UploadGuard::checkName($filename);

        if (! ChunkedUploadConfig::isFilenameValid($filename)) {
            throw new UploadRejected('The file name is not valid.');
        }

        if (! ChunkedUploadConfig::isExtensionValid($extension)) {
            throw new UploadRejected('This file type is not accepted.');
        }

        return $filename;
    }

    /**
     * Save the final assembled file to media library
     */
    protected function saveFile($file): JsonResponse
    {
        try {
            /** @var \Spatie\MediaLibrary\InteractsWithMedia $user */
            $user = auth()->user() ?? Guest::first();

            UploadGuard::check($file);

            // Add the file to media collection
            $media = $user->addMedia($file->getPathname())
                ->usingName($file->getClientOriginalName())
                ->usingFileName($file->getClientOriginalName())
                ->toMediaCollection();

            $response = [
                'success' => true,
                'files' => [
                    [
                        'file' => $media->getUrl(),
                        'name' => $media->file_name,
                        'size' => $media->size,
                        'type' => $media->mime_type,
                        'data' => [
                            'id' => $media->getKey(),
                            'url' => $media->getUrl(),
                            'thumbnail' => $media->getUrl(),
                        ],
                    ],
                ],
            ];

            return response()->json($response);
        } catch (FileCannotBeAdded $e) {
            $response = [
                'success' => false,
                'message' => $e->getMessage(),
            ];

            report($e);

            return response()->json($response, 422);
        }
    }

    /**
     * Delete media file
     */
    protected function delete(): JsonResponse
    {
        /** @var class-string<Media> $model */
        $model = config('media-library.media_model');
        $id = request('id');
        $media = is_scalar($id) ? $model::query()->find($id) : null;

        if ($media === null) {
            return response()->json(['success' => false, 'message' => 'Media not found'], 404);
        }

        if (! MediaDeletion::allows($media)) {
            return response()->json(['success' => false, 'message' => 'Forbidden'], 403);
        }

        $media->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Check upload status - useful for resumable uploads
     */
    protected function status(): JsonResponse
    {
        $handler = new ResumableHandler(request());

        if ($handler->chunkExists()) {
            return response()->json([
                'status' => 'partial',
                'percentage' => $handler->getPercentageDone(),
            ]);
        }

        // Return 404 so Resumable.js knows the chunk is missing and needs to be sent
        return response()->json([
            'status' => 'not_found',
            'percentage' => 0,
        ], 404);
    }
}

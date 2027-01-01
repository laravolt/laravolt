<?php

declare(strict_types=1);

namespace Laravolt\Media\MediaHandler;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravolt\Media\MediaDeletion;
use Laravolt\Media\Upload\ChunkLimits;
use Laravolt\Media\Upload\UploadGuard;
use Laravolt\Media\Upload\UploadLimitExceeded;
use Laravolt\Media\Upload\UploadRejected;
use Laravolt\Platform\Models\Guest;
use Pion\Laravel\ChunkUpload\Exceptions\UploadMissingFileException;
use Pion\Laravel\ChunkUpload\Handler\AbstractHandler;
use Pion\Laravel\ChunkUpload\Handler\HandlerFactory;
use Pion\Laravel\ChunkUpload\Receiver\FileReceiver;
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
            // Refuse by name before a chunk is written.
            foreach (['resumableFilename', 'filename'] as $field) {
                if (request()->has($field)) {
                    UploadGuard::checkName(request()->input($field));
                }
            }

            // Create the file receiver
            $receiver = new FileReceiver('file', request(), HandlerFactory::classFromRequest(request()));

            // Check if the upload is successful, throw exception or return response you need
            if ($receiver->isUploaded() === false) {
                throw new UploadMissingFileException();
            }

            ChunkLimits::check(request(), HandlerFactory::classFromRequest(request()));

            // Receive the file
            $save = $receiver->receive();

            // Check if the upload has finished (in chunk mode it will send smaller files)
            if ($save->isFinished()) {
                // Save the file and return any response you need, current example uses `move` function.
                $file = $save->getFile();
                // A name of its own, so a second request for the same upload
                // cannot change the file between the check and the storage.
                $file = new UploadedFile(
                    $file->move($file->getPath(), bin2hex(random_bytes(16)))->getPathname(),
                    $file->getClientOriginalName(),
                    null,
                    null,
                    true
                );

                try {
                    return $this->saveFile($file);
                } finally {
                    // Still there when the file was refused.
                    if (file_exists($file->getPathname())) {
                        unlink($file->getPathname());
                    }
                }
            }

            // We are in chunk mode, lets send the current progress
            /** @var AbstractHandler $handler */
            $handler = $save->handler();

            return response()->json([
                'done' => $handler->getPercentageDone(),
                'status' => true,
            ]);
        } catch (UploadRejected|UploadLimitExceeded $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->status);
        } catch (UploadMissingFileException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Upload missing file exception',
            ], 400);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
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

            // Clean up the temporary file
            if (file_exists($file->getPathname())) {
                unlink($file->getPathname());
            }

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
        try {
            $receiver = new FileReceiver('file', request(), HandlerFactory::classFromRequest(request()));

            ChunkLimits::check(request(), HandlerFactory::classFromRequest(request()));

            // Check if we have an existing upload in progress
            $handler = $receiver->receive()->handler();

            return response()->json([
                'status' => 'partial',
                'percentage' => $handler->getPercentageDone(),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'not_found',
                'percentage' => 0,
            ]);
        }
    }
}
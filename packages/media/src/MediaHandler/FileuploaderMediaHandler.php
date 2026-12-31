<?php

declare(strict_types=1);

namespace Laravolt\Media\MediaHandler;

use Illuminate\Database\Eloquent\Model;
use Laravolt\Media\MediaDeletion;
use Laravolt\Media\Upload\UploadGuard;
use Laravolt\Media\Upload\UploadRejected;
use Laravolt\Platform\Models\Guest;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileCannotBeAdded;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class FileuploaderMediaHandler
{
    public function __invoke()
    {
        return match (request('_action')) {
            'upload' => $this->upload(),
            'delete' => $this->delete(),
            default => response()->json(['success' => false, 'message' => 'Unknown action'], 400),
        };
    }

    protected function upload()
    {
        /** @var \Spatie\MediaLibrary\InteractsWithMedia $user */
        $user = auth()->user() ?? Guest::first();

        try {
            $key = request('_key');
            $file = is_string($key) ? request()->file($key) : null;
            // A multiple file input sends a list; this endpoint stores one file.
            $file = UploadGuard::check(is_array($file) ? reset($file) : $file);

            $media = $user->addMedia($file)->toMediaCollection();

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
        } catch (UploadRejected $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->status);
        } catch (FileCannotBeAdded $e) {
            $response = [
                'success' => false,
                'message' => $e->getMessage(),
            ];

            report($e);
        }

        return response()->json($response);
    }

    protected function delete()
    {
        /** @var Model */
        $model = config('media-library.media_model');
        $id = request('id');
        abort_unless(is_scalar($id), 404);

        /** @var Media */
        $media = $model::query()->findOrFail($id);

        if (! MediaDeletion::allows($media)) {
            return response()->json(false, 403);
        }

        $media->delete();

        return response()->json(true);
    }
}

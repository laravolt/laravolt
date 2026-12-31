<?php

declare(strict_types=1);

namespace Laravolt\Media\MediaHandler;

use Exception;
use Illuminate\Support\Arr;
use Laravolt\Media\Upload\UploadGuard;
use Laravolt\Media\Upload\UploadRejected;
use Laravolt\Platform\Models\Guest;

class RedactorMediaHandler
{
    public function __invoke()
    {
        $user = auth()->user() ?? Guest::first();

        try {
            // Check every file before storing the first one.
            $files = array_map([UploadGuard::class, 'check'], array_values(Arr::wrap(request('file'))));
            if ($files === []) {
                throw new UploadRejected('No valid file was uploaded.');
            }

            $json = [];
            $i = 1;

            foreach ($files as $file) {
                $media = $user->addMedia($file)->toMediaCollection();
                $json["file-$i"] = [
                    'url' => $media->getUrl(),
                    'id' => $media->getKey(),
                ];
                $i++;
            }

            return response()->json($json);
        } catch (UploadRejected $e) {
            return response()->json(['error' => true, 'message' => $e->getMessage()], $e->status);
        } catch (Exception $e) {
            return response()->json(
                [
                    'error' => $e->getMessage(),
                ]
            );
        }
    }
}

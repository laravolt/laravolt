<?php

declare(strict_types=1);

namespace Laravolt\Media\Upload;

use RuntimeException;

/**
 * The upload is not a file the application accepts. The message is safe to
 * show to the uploader.
 */
class UploadRejected extends RuntimeException
{
    /** @var int */
    public $status = 422;
}

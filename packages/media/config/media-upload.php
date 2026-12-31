<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Accepted Upload Types
    |--------------------------------------------------------------------------
    |
    | Every file sent to the media endpoints, and every file stored through
    | request()->media($key)->store(), is checked on the server against this
    | list. The key is the final extension of the file name. The value lists
    | the content types the file itself may have; the type is read from the
    | file, not taken from the browser. "*" matches any part of a type.
    |
    | To accept another type, publish this file and add a line, for example:
    |
    |     'dwg' => ['image/vnd.dwg', 'application/octet-stream'],
    |
    */
    'types' => [
        // Images. Photos are often saved under the wrong image extension.
        'jpg' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
        'jpeg' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
        'png' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
        'gif' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
        'webp' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
        'avif' => ['image/avif', 'image/avif-sequence', 'image/heif', 'application/octet-stream'],
        'heic' => ['image/heic', 'image/heic-sequence', 'image/heif', 'image/heif-sequence', 'application/octet-stream'],
        'heif' => ['image/heic', 'image/heic-sequence', 'image/heif', 'image/heif-sequence', 'application/octet-stream'],
        'bmp' => ['image/bmp', 'image/x-ms-bmp'],
        'tif' => ['image/tiff'],
        'tiff' => ['image/tiff'],
        'ico' => ['image/vnd.microsoft.icon', 'image/x-icon'],

        // Documents. Office files are zip or OLE containers, and are often
        // recognised only as such.
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/vnd.ms-office', 'application/cdfv2*', 'application/x-ole-storage', 'application/octet-stream', 'application/rtf', 'text/rtf'],
        'xls' => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/cdfv2*', 'application/x-ole-storage', 'application/octet-stream'],
        'ppt' => ['application/vnd.ms-powerpoint', 'application/vnd.ms-office', 'application/cdfv2*', 'application/x-ole-storage', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.*', 'application/zip', 'application/encrypted', 'application/cdfv2*', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.*', 'application/zip', 'application/encrypted', 'application/cdfv2*', 'application/octet-stream'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.*', 'application/zip', 'application/encrypted', 'application/cdfv2*', 'application/octet-stream'],
        'odt' => ['application/vnd.oasis.opendocument.*', 'application/zip', 'application/octet-stream'],
        'ods' => ['application/vnd.oasis.opendocument.*', 'application/zip', 'application/octet-stream'],
        'odp' => ['application/vnd.oasis.opendocument.*', 'application/zip', 'application/octet-stream'],
        'rtf' => ['application/rtf', 'text/rtf', 'text/plain'],

        // Text. The detected subtype of plain text is a guess.
        'txt' => ['text/*', 'application/json', 'application/csv'],
        'csv' => ['text/*', 'application/csv'],
        'json' => ['text/*', 'application/json', 'application/x-ndjson'],

        // Archives
        'zip' => ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'],
        'rar' => ['application/x-rar', 'application/x-rar-compressed', 'application/vnd.rar', 'application/octet-stream'],
        '7z' => ['application/x-7z-compressed', 'application/octet-stream'],
        'tar' => ['application/x-tar', 'application/x-gtar', 'application/octet-stream'],
        'gz' => ['application/gzip', 'application/x-gzip'],
        'tgz' => ['application/gzip', 'application/x-gzip'],

        // Audio
        'mp3' => ['audio/mpeg', 'audio/mp3', 'application/octet-stream'],
        'wav' => ['audio/wav', 'audio/x-wav', 'audio/wave', 'audio/vnd.wave'],
        'ogg' => ['audio/ogg', 'video/ogg', 'application/ogg'],
        'm4a' => ['audio/mp4', 'audio/x-m4a', 'audio/m4a', 'video/mp4', 'application/octet-stream'],

        // Video
        'mp4' => ['video/mp4', 'video/x-m4v', 'video/quicktime', 'audio/mp4', 'application/octet-stream'],
        'm4v' => ['video/mp4', 'video/x-m4v', 'application/octet-stream'],
        'mov' => ['video/quicktime', 'video/mp4', 'application/octet-stream'],
        'avi' => ['video/avi', 'video/x-msvideo', 'video/msvideo', 'application/octet-stream'],
        'webm' => ['video/webm', 'audio/webm', 'video/x-matroska', 'application/octet-stream'],
        'mkv' => ['video/x-matroska', 'video/matroska', 'application/octet-stream'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Active Types
    |--------------------------------------------------------------------------
    |
    | HTML, SVG, XML and scripts are refused even when a list above, or in
    | chunked-upload.php and client-upload.php, names them: opened from the
    | application's own domain they run with the session of whoever opens them.
    | Files a web server may execute (PHP, CGI, ASP, JSP, .htaccess and the
    | like) are always refused; no setting opens them.
    |
    | An application that needs one lists its extension here as well as in
    | "types", and must then serve uploads from another domain, as downloads,
    | or with a "Content-Security-Policy: sandbox" header. For example:
    |
    |     'types' => ['svg' => ['image/svg+xml'], ...],
    |     'allow_active' => ['svg'],
    |
    */
    'allow_active' => [],
];

<?php

declare(strict_types=1);

namespace Laravolt\Media\Upload;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\Mime\MimeTypes;
use Throwable;

/**
 * Decides which files may enter the media library. Everything that reaches
 * addMedia() from a request goes through check() first.
 */
final class UploadGuard
{
    /** Extensions a browser renders or runs as code. */
    private const ACTIVE = [
        'html', 'htm', 'xhtml', 'xht', 'xhtm', 'shtml', 'shtm', 'stm', 'mht', 'mhtml', 'hta', 'htc',
        'svg', 'svgz', 'xml', 'xsl', 'xslt', 'xsd', 'dtd', 'rdf', 'rss', 'atom', 'mathml', 'mml', 'xul', 'xbl', 'xaml', 'wsdl',
        'js', 'mjs', 'cjs', 'jse', 'vbs', 'vbe', 'wsf', 'swf', 'jar', 'appcache', 'webmanifest', 'manifest',
    ];

    /**
     * Extensions a web server may execute, wherever they are in the name.
     * No setting opens these.
     */
    private const EXECUTABLE = '/^(php\d*|phtml?\d*|pht|phps|phpt|phar|shtml?|stm|cgi|fcgi|pl|asp|aspx|asa|asax|ascx|ashx|asmx|cer|cshtml|vbhtml|svc|soap|jsp|jspx|jspf|jspa|jsw|jsv|jhtml|cfml?|cfc|htaccess|htpasswd)$/';

    /** Files that change how a web server or PHP treats their directory. */
    private const SERVER_CONFIG = ['.htaccess', '.htpasswd', '.user.ini', 'php.ini', 'web.config'];

    /** Extensions that may be served as the encoding of the name before them. */
    private const ENCODINGS = ['gz', 'tgz', 'z', 'br', 'bz2', 'tbz2', 'xz', 'txz', 'zst'];

    private const ACTIVE_MIME = '~^(text/(html|xml|xsl|x-component|(x-)?(java|ecma|j|live)script[\d.]*|vbscript|cache-manifest)|application/(xml(-.+)?|xhtml.*|hta|(x-)?(java|ecma)script|x-httpd-.*|x-php|x-shockwave-flash|x-mimearchive|java-archive)|text/x-php|multipart/.*|message/rfc822|image/svg.*|.+\+xml)$~';

    /**
     * Return the upload when it may be stored.
     *
     * @throws UploadRejected
     */
    public static function check(mixed $file): UploadedFile
    {
        // Anything but a real upload (text, a path, a URL, a nested array)
        // must never reach addMedia(), which treats a string as a local path.
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            throw new UploadRejected('No valid file was uploaded.');
        }

        $extension = self::checkName($file->getClientOriginalName());
        $mimeType = self::detect($file->getPathname());

        // An empty file has no content to check.
        if (in_array($mimeType, ['application/x-empty', 'inode/x-empty'], true)) {
            return $file;
        }

        $accepted = array_map('strtolower', (array) self::types()[$extension]);
        $refusedAsActive = self::isActiveMimeType($mimeType) && ! in_array($extension, self::allowedActive(), true);

        if ($mimeType === '' || $refusedAsActive || ! Str::is($accepted, $mimeType)
            || ($mimeType === 'application/octet-stream' && self::startsWithTag($file->getPathname()))) {
            throw new UploadRejected('The content of this file does not match an accepted file type.');
        }

        return $file;
    }

    /**
     * Check a file name on its own and return its final extension.
     *
     * @throws UploadRejected
     */
    public static function checkName(mixed $filename): string
    {
        $extension = self::isNameSafe($filename) ? self::extensionOf($filename) : null;

        if ($extension === null) {
            throw new UploadRejected('The file name is not valid.');
        }

        if (self::isActiveName($filename) || ! array_key_exists($extension, self::types())) {
            throw new UploadRejected('This file type is not accepted.');
        }

        return $extension;
    }

    /**
     * Whether the name marks a file that can run as code: on the server, or in
     * the browser unless the application opened that type.
     */
    public static function isActiveName(string $filename): bool
    {
        // Not readable as text: there is no telling what it would be stored as.
        if (! mb_check_encoding($filename, 'UTF-8')) {
            return true;
        }

        $name = self::trim(self::normalize($filename));
        if (in_array(rtrim(self::cut($name), '. '), self::SERVER_CONFIG, true)) {
            return true;
        }

        // Empty segments come from trailing dots, which Windows drops.
        $segments = array_map([self::class, 'cut'], array_slice(explode('.', $name), 1));
        $segments = array_values(array_filter($segments, 'strlen'));
        $last = array_key_last($segments);

        foreach ($segments as $position => $segment) {
            if (preg_match(self::EXECUTABLE, $segment) === 1) {
                return true;
            }

            // Earlier extensions count when the rest only names an encoding.
            $served = $position === $last || array_diff(array_slice($segments, $position + 1), self::ENCODINGS) === [];

            if ($served && self::isActiveExtension($segment) && ! in_array($segment, self::allowedActive(), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a browser may run content served with this type.
     */
    public static function isActiveMimeType(string $mimeType): bool
    {
        $mimeType = strtolower(trim(explode(';', $mimeType, 2)[0]));

        return preg_match(self::ACTIVE_MIME, $mimeType) === 1;
    }

    /**
     * Extensions of active types the application accepts on purpose.
     *
     * @return array<int, string>
     */
    public static function allowedActive(): array
    {
        return array_map(
            fn ($extension) => ltrim(strtolower((string) $extension), '.'),
            array_values((array) config('media-upload.allow_active', []))
        );
    }

    /**
     * @return array<string, array<int, string>|string>
     */
    private static function types(): array
    {
        return array_change_key_case((array) config('media-upload.types', []), CASE_LOWER);
    }

    /**
     * Some servers read "a.php;.jpg", "a.php::$DATA" and "a.php%00.jpg" as "a.php".
     */
    private static function cut(string $name): string
    {
        return self::trim((string) preg_replace('/[:;%].*$/s', '', $name));
    }

    private static function trim(string $name): string
    {
        return (string) preg_replace('/^\p{Z}+|\p{Z}+$/u', '', $name);
    }

    private static function isActiveExtension(string $extension): bool
    {
        if (in_array($extension, self::ACTIVE, true)) {
            return true;
        }

        foreach (MimeTypes::getDefault()->getMimeTypes($extension) as $mimeType) {
            if (self::isActiveMimeType($mimeType)) {
                return true;
            }
        }

        return false;
    }

    private static function isNameSafe(mixed $filename): bool
    {
        return is_string($filename)
            && mb_check_encoding($filename, 'UTF-8')
            && strlen($filename) <= 255
            && preg_match('~[\x00-\x1F\x7F/\\\\]~', $filename) === 0
            && ! str_starts_with(self::normalize($filename), '.');
    }

    private static function extensionOf(string $filename): ?string
    {
        $extension = pathinfo(self::normalize($filename), PATHINFO_EXTENSION);

        return $extension === '' ? null : $extension;
    }

    /**
     * The media library drops invisible characters from names, so "ht<ZWSP>ml"
     * would be stored as "html". Look at the name the way it will be stored.
     */
    private static function normalize(string $filename): string
    {
        return mb_strtolower((string) preg_replace('/\p{C}+/u', '', $filename));
    }

    /**
     * Browsers guess the type of a file the web server has no type for, and
     * take one that starts with a tag for a page, whatever follows.
     */
    private static function startsWithTag(string $path): bool
    {
        return preg_match('/^(\xEF\xBB\xBF)?[\s\x00]*</', (string) file_get_contents($path, false, null, 0, 4096)) === 1;
    }

    private static function detect(string $path): string
    {
        try {
            return strtolower((string) MimeTypes::getDefault()->guessMimeType($path));
        } catch (Throwable) {
            return '';
        }
    }
}

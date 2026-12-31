<?php

declare(strict_types=1);

namespace Laravolt\Media\Upload;

use Illuminate\Http\UploadedFile;
use Symfony\Component\Mime\MimeTypes;

/**
 * Keeps files that run as code out of the media library. Everything that
 * reaches addMedia() from a request goes through check() first.
 *
 * An application that needs one of the refused types, and serves uploads from
 * another domain or as downloads, can open it in config/media-upload.php:
 *
 *     return ['allow_active' => ['svg']];
 *
 * Files a web server may execute stay refused whatever that list says.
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

    /** Served as plain text or as a download, so markup inside does no harm. */
    private const MARKUP_IS_HARMLESS = ['txt', 'csv', 'json', 'xls', 'doc'];

    /**
     * Return the upload when it may be stored.
     *
     * @param  mixed  $file
     *
     * @throws UploadRejected
     */
    public static function check($file): UploadedFile
    {
        // Anything but a real upload (text, a path, a URL, a nested array)
        // must never reach addMedia(), which treats a string as a local path.
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            throw new UploadRejected('No valid file was uploaded.');
        }

        $name = $file->getClientOriginalName();
        self::checkName($name);

        $extension = pathinfo(self::normalize($name), PATHINFO_EXTENSION);
        $harmless = in_array($extension, array_merge(self::MARKUP_IS_HARMLESS, self::allowedActive()), true);

        // Browsers guess the type of a file the web server has no type for,
        // and take one that starts with a tag for a page.
        if (! $harmless && self::startsWithTag($file->getPathname())) {
            throw new UploadRejected('The content of this file does not match its type.');
        }

        return $file;
    }

    /**
     * @param  mixed  $filename
     *
     * @throws UploadRejected
     */
    public static function checkName($filename): void
    {
        if (! is_string($filename) || self::isActiveName($filename)) {
            throw new UploadRejected('This file type is not accepted.');
        }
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
        return preg_match(self::ACTIVE_MIME, strtolower(trim(explode(';', $mimeType, 2)[0]))) === 1;
    }

    /**
     * Extensions of active types the application accepts on purpose.
     *
     * @return array<int, string>
     */
    public static function allowedActive(): array
    {
        return array_map(
            function ($extension): string {
                return ltrim(strtolower((string) $extension), '.');
            },
            array_values((array) config('media-upload.allow_active', []))
        );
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

    /**
     * The media library drops invisible characters from names, so "ht<ZWSP>ml"
     * would be stored as "html". Look at the name the way it will be stored.
     */
    private static function normalize(string $filename): string
    {
        return mb_strtolower((string) preg_replace('/\p{C}+/u', '', $filename));
    }

    private static function startsWithTag(string $path): bool
    {
        $start = (string) @file_get_contents($path, false, null, 0, 4096);

        return preg_match('/^(\xEF\xBB\xBF)?[\s\x00]*</', $start) === 1;
    }
}

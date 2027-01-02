<?php

declare(strict_types=1);

namespace Laravolt\Suitable;

/**
 * @internal
 */
final class Link
{
    /**
     * The address of a stored link, or null when it would not open a page.
     */
    public static function to($url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        $url = (string) url($url);

        return self::runsScript($url) ? null : $url;
    }

    public static function runsScript($url): bool
    {
        return (bool) preg_match('/^(javascript|data|vbscript):/i', preg_replace('/[\x00-\x20]+/', '', (string) $url) ?? '');
    }
}

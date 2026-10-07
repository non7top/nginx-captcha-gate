<?php

declare(strict_types=1);

namespace Gate;

final class ReturnPath
{
    /** Accepts only a same-site absolute path; anything else becomes "/". */
    public static function sanitize(?string $raw): string
    {
        if ($raw === null || $raw === '' || $raw[0] !== '/') {
            return '/';
        }
        if (isset($raw[1]) && ($raw[1] === '/' || $raw[1] === '\\')) {
            return '/';
        }
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $raw)) {
            return '/';
        }

        return $raw;
    }

    /** nginx appends the raw $request_uri after "r=", so everything after it belongs to the value. */
    public static function fromQueryString(string $queryString): ?string
    {
        return preg_match('/(?:^|&)r=(.*)$/s', $queryString, $m) ? $m[1] : null;
    }
}

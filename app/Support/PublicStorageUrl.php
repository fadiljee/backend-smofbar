<?php

namespace App\Support;

class PublicStorageUrl
{
    /**
     * Extract a safe disk-relative path (e.g. "slides/foo.webp") from a public storage URL,
     * supporting both root APP_URL and subpath deployments (e.g. /smofbar-api/storage/...).
     */
    public static function extractRelativePath(?string $url, string $directory): ?string
    {
        if (! $url) {
            return null;
        }

        $appUrl = (string) config('app.url');
        $appHost = parse_url($appUrl, PHP_URL_HOST);
        $urlHost = parse_url($url, PHP_URL_HOST);
        if ($urlHost && $appHost && strcasecmp($urlHost, $appHost) !== 0) {
            return null;
        }

        $parsedPath = parse_url($url, PHP_URL_PATH);
        if (! is_string($parsedPath) || $parsedPath === '') {
            return null;
        }

        $dir = trim($directory, '/');
        if ($dir === '') {
            return null;
        }

        $appPath = rtrim((string) parse_url($appUrl, PHP_URL_PATH), '/');
        $prefixes = array_values(array_unique(array_filter([
            $appPath !== '' ? $appPath.'/storage/'.$dir.'/' : null,
            '/storage/'.$dir.'/',
        ])));

        foreach ($prefixes as $prefix) {
            if (! str_starts_with($parsedPath, $prefix)) {
                continue;
            }

            $relative = ltrim(substr($parsedPath, strlen($prefix)), '/');
            $decoded = rawurldecode($relative);
            if (
                $relative === ''
                || str_contains($relative, '..')
                || str_contains($relative, '/')
                || str_contains($decoded, '..')
                || str_contains($decoded, '/')
            ) {
                return null;
            }

            return $dir.'/'.basename($relative);
        }

        return null;
    }
}

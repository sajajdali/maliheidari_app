<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\URL;

class SignedMediaUrl
{
    /**
     * Build a temporary signed media URL.
     *
     * Signature is always computed against absolute APP_URL (Laravel requires that).
     * Local/testing return a root-relative `/media/...` path so Vite proxies on
     * 5173/5174 can forward to the API. Production returns the absolute URL so
     * browsers on panel/client hosts do not request `/media` from the SPA vhost.
     */
    public static function make(?string $path, int $minutes = 60): ?string
    {
        if (! $path) {
            return null;
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '/assets/')) {
            return $path;
        }

        $absolute = URL::temporarySignedRoute(
            'media.private',
            now()->addMinutes($minutes),
            ['path' => base64_encode($path)],
            absolute: true,
        );

        $preferRelative = filter_var(env('MEDIA_URLS_RELATIVE', false), FILTER_VALIDATE_BOOLEAN)
            || app()->environment('local', 'testing');

        if (! $preferRelative) {
            return $absolute;
        }

        $parts = parse_url($absolute);
        $relative = $parts['path'] ?? '/media/private';
        if (! empty($parts['query'])) {
            $relative .= '?'.$parts['query'];
        }

        return $relative;
    }

    public static function forPath(?string $path, int $minutes = 60): ?string
    {
        return self::make($path, $minutes);
    }
}

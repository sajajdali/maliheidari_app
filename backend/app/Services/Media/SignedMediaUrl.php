<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\URL;

class SignedMediaUrl
{
    /**
     * Build a temporary signed media URL as a root-relative path.
     *
     * Signature is computed against the absolute APP_URL (Laravel requires that),
     * then scheme/host are stripped so browsers load `/media/...` via the Vite
     * proxies on 5173/5174. The proxy forwards to the API host, where validation
     * matches the absolute signature.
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

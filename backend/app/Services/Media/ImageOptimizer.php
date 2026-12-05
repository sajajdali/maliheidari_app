<?php

namespace App\Services\Media;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Every uploaded image goes through here: EXIF rotation fixed, resized down to a
 * sensible maximum, and re-encoded as WebP so files stay small. Non-images
 * (e.g. InBody PDFs) and anything GD cannot decode are stored untouched.
 */
class ImageOptimizer
{
    /** Presets per kind of upload: max edge (px), WebP quality (0-100), square crop. */
    public const PRESETS = [
        'avatar' => ['max' => 512, 'quality' => 84, 'square' => true],
        'inbody' => ['max' => 2400, 'quality' => 90, 'square' => false], // keep small print readable for AI
        'food' => ['max' => 1600, 'quality' => 80, 'square' => false],
        'chat' => ['max' => 1600, 'quality' => 80, 'square' => false],
        'progress' => ['max' => 1600, 'quality' => 82, 'square' => false],
        'cover' => ['max' => 1920, 'quality' => 82, 'square' => false],
        'default' => ['max' => 1920, 'quality' => 82, 'square' => false],
    ];

    /**
     * @return array{path:string, mime:string, size_bytes:int, width:?int, height:?int, converted:bool}
     */
    public function store(UploadedFile $file, string $dir, string $preset = 'default', string $disk = 'private'): array
    {
        $raw = (string) file_get_contents($file->getRealPath());
        $result = $this->encode($raw, $preset);

        if ($result === null) {
            $path = $file->store($dir, $disk);

            return [
                'path' => $path,
                'mime' => $file->getMimeType() ?: ($file->getClientMimeType() ?: 'application/octet-stream'),
                'size_bytes' => (int) ($file->getSize() ?: strlen($raw)),
                'width' => null,
                'height' => null,
                'converted' => false,
            ];
        }

        $path = trim($dir, '/').'/'.Str::random(40).'.webp';
        Storage::disk($disk)->put($path, $result['bytes']);

        return [
            'path' => $path,
            'mime' => 'image/webp',
            'size_bytes' => strlen($result['bytes']),
            'width' => $result['width'],
            'height' => $result['height'],
            'converted' => true,
        ];
    }

    /**
     * Convert an image already on a disk to WebP. Returns the new path, or null when
     * the file is not a convertible image or is already WebP and small enough.
     */
    public function convertStored(string $path, string $preset = 'default', string $disk = 'private', bool $deleteOriginal = true): ?string
    {
        $storage = Storage::disk($disk);
        if (! $storage->exists($path) || str_ends_with(strtolower($path), '.webp')) {
            return null;
        }
        $result = $this->encode((string) $storage->get($path), $preset);
        if ($result === null) {
            return null;
        }
        $newPath = preg_replace('/\.[A-Za-z0-9]+$/', '', $path).'.webp';
        $storage->put($newPath, $result['bytes']);
        if ($deleteOriginal && $newPath !== $path) {
            $storage->delete($path);
        }

        return $newPath;
    }

    /**
     * @return array{bytes:string,width:int,height:int}|null
     */
    public function encode(string $raw, string $preset = 'default'): ?array
    {
        if (! function_exists('imagewebp') || $raw === '') {
            return null;
        }
        $info = @getimagesizefromstring($raw);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF, IMAGETYPE_BMP, defined('IMAGETYPE_AVIF') ? IMAGETYPE_AVIF : -1], true)) {
            return null;
        }
        // Animated GIFs would lose their animation: keep them as they are.
        if ($info[2] === IMAGETYPE_GIF && substr_count($raw, "\x00\x21\xF9\x04") > 1) {
            return null;
        }

        $cfg = self::PRESETS[$preset] ?? self::PRESETS['default'];

        try {
            $img = @imagecreatefromstring($raw);
            if (! $img) {
                return null;
            }

            if ($info[2] === IMAGETYPE_JPEG) {
                $img = $this->applyExifOrientation($img, $raw);
            }

            $w = imagesx($img);
            $h = imagesy($img);
            $srcX = 0;
            $srcY = 0;
            $srcW = $w;
            $srcH = $h;

            if ($cfg['square']) {
                $side = min($w, $h);
                $srcX = (int) floor(($w - $side) / 2);
                $srcY = (int) floor(($h - $side) / 2);
                $srcW = $srcH = $side;
            }

            $scale = min(1, $cfg['max'] / max($srcW, $srcH));
            $dstW = max(1, (int) round($srcW * $scale));
            $dstH = max(1, (int) round($srcH * $scale));

            if ($scale < 1 || $cfg['square'] || ! imageistruecolor($img)) {
                $dst = imagecreatetruecolor($dstW, $dstH);
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                imagefilledrectangle($dst, 0, 0, $dstW, $dstH, $transparent);
                imagecopyresampled($dst, $img, 0, 0, $srcX, $srcY, $dstW, $dstH, $srcW, $srcH);
                imagedestroy($img);
                $img = $dst;
            } else {
                imagealphablending($img, false);
                imagesavealpha($img, true);
            }

            ob_start();
            $ok = imagewebp($img, null, (int) $cfg['quality']);
            $bytes = (string) ob_get_clean();
            imagedestroy($img);

            if (! $ok || $bytes === '') {
                return null;
            }

            // An already-optimised small WebP may get bigger: keep the original then.
            if ($info[2] === IMAGETYPE_WEBP && strlen($bytes) >= strlen($raw) && $scale === 1.0 && ! $cfg['square']) {
                $bytes = $raw;
            }

            return ['bytes' => $bytes, 'width' => $dstW, 'height' => $dstH];
        } catch (\Throwable $e) {
            Log::warning('ImageOptimizer failed, storing original', ['error' => $e->getMessage()]);

            return null;
        }
    }

    private function applyExifOrientation(\GdImage $img, string $raw): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $img;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($raw));
        $o = (int) ($exif['Orientation'] ?? 1);

        $rotated = match ($o) {
            3 => imagerotate($img, 180, 0),
            6 => imagerotate($img, -90, 0),
            8 => imagerotate($img, 90, 0),
            default => null,
        };
        if ($rotated) {
            imagedestroy($img);
            $img = $rotated;
        }
        if (in_array($o, [2, 4, 5, 7], true)) {
            imageflip($img, $o === 2 || $o === 5 || $o === 7 ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL);
        }

        return $img;
    }
}

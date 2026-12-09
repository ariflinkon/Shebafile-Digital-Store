<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Small WebP copies of uploaded images for the storefront (cards, menus, galleries).
 *
 * A copy lives at public/uploads/_thumbs/{width}/{path}.webp. Once it exists the web
 * server serves it as a plain file; until then the URL points to a route that makes it.
 */
class Thumbnails
{
    public const WIDTHS = [96, 240, 480, 720, 1200];

    public const DIR = '_thumbs';

    /** URL of the copy at (at least) $width pixels wide; remote URLs pass through. */
    public static function url(?string $path, int $width): ?string
    {
        if (blank($path)) {
            return null;
        }
        if (str_starts_with($path, 'http') || str_starts_with($path, self::DIR.'/') || ! self::supported($path)) {
            return str_starts_with($path, 'http') ? $path : Storage::disk('uploads')->url($path);
        }
        $width = self::width($width);
        $target = self::target($path, $width);
        $disk = Storage::disk('uploads');

        if ($disk->exists($target)) {
            return $disk->url($target);
        }

        // A missing source (e.g. an image the old shop never uploaded) shows the placeholder instead of a broken image.
        return $disk->exists($path) ? route('thumbnail', ['width' => $width, 'path' => $path]) : null;
    }

    public static function width(int $width): int
    {
        foreach (self::WIDTHS as $w) {
            if ($w >= $width) {
                return $w;
            }
        }

        return end(self::WIDTHS);
    }

    public static function target(string $path, int $width): string
    {
        return self::DIR.'/'.$width.'/'.preg_replace('/\.[A-Za-z0-9]+$/', '', $path).'.webp';
    }

    public static function supported(string $path): bool
    {
        return (bool) preg_match('/\.(jpe?g|png|webp|gif)$/i', $path);
    }

    /** Make the copy (if needed) and return its path on the uploads disk, or null when the source is unusable. */
    public static function make(string $path, int $width): ?string
    {
        $disk = Storage::disk('uploads');
        $target = self::target($path, $width);
        if ($disk->exists($target)) {
            return $target;
        }
        if (! $disk->exists($path) || $disk->size($path) > 25 * 1024 * 1024 || ! function_exists('imagewebp')) {
            return null;
        }

        try {
            $source = @imagecreatefromstring($disk->get($path));
            if (! $source) {
                return null;
            }
            [$w, $h] = [imagesx($source), imagesy($source)];
            $image = $w > $width ? imagescale($source, $width, (int) round($h * $width / $w), IMG_BICUBIC) : $source;
            imagepalettetotruecolor($image);
            imagealphablending($image, true);
            imagesavealpha($image, true);

            ob_start();
            imagewebp($image, null, 80);
            $disk->put($target, ob_get_clean());

            return $target;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}

<?php

namespace App\Http\Controllers;

use App\Support\Thumbnails;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** First request for a thumbnail: make the WebP copy and send it. Later requests get the static file. */
class ThumbnailController extends Controller
{
    public function __invoke(int $width, string $path): Response
    {
        abort_unless(in_array($width, Thumbnails::WIDTHS, true), 404);
        abort_if(str_contains($path, '..') || ! Thumbnails::supported($path), 404);

        $target = Thumbnails::make($path, $width);
        if (! $target) {
            // Unusable source (missing, too big, not an image): fall back to the original.
            abort_unless(Storage::disk('uploads')->exists($path), 404);

            return redirect()->to(Storage::disk('uploads')->url($path), 302);
        }

        return response(Storage::disk('uploads')->get($target), 200, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}

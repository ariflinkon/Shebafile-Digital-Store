<?php

namespace App\Services\Media;

use App\Models\MediaItem;
use App\Support\Thumbnails;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Indexes and stores files on the public uploads disk (public/uploads) for the admin media library.
 * Private paid files (the `local` disk) are never read or listed here.
 */
class MediaLibrary
{
    public const DISK = 'uploads';

    /** Folders the store writes on its own (thumbnail cache, downloaded fonts, tool bundles): not media. */
    public const SKIP_DIRS = [Thumbnails::DIR, 'fonts', 'tools', 'livewire-tmp'];

    /** Files that could run code or script in the browser are never stored in a public folder. */
    public const BLOCKED_EXTENSIONS = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps', 'cgi', 'pl', 'py', 'sh', 'bash',
        'exe', 'bat', 'cmd', 'com', 'msi', 'dll', 'jsp', 'asp', 'aspx', 'htaccess', 'htpasswd', 'html', 'htm', 'xhtml', 'shtml', 'svg', 'svgz', 'xml', 'js', 'mjs'];

    public static function allowed(string $filename): bool
    {
        $name = strtolower(basename($filename));
        $parts = explode('.', $name);
        array_shift($parts);

        // "shell.php.jpg" is refused too: any blocked extension anywhere in the name.
        return $name !== '' && ! str_starts_with($name, '.') && ! array_intersect($parts, self::BLOCKED_EXTENSIONS);
    }

    /** Add files that are on disk but not in the library. Returns how many were added. */
    public function sync(): int
    {
        $disk = Storage::disk(self::DISK);
        $known = MediaItem::withTrashed()->where('disk', self::DISK)->pluck('path')->flip();
        $added = 0;

        foreach ($disk->allFiles() as $path) {
            $top = explode('/', $path)[0];
            if (isset($known[$path]) || in_array($top, self::SKIP_DIRS, true) || ! self::allowed($path) || basename($path) === '.gitignore') {
                continue;
            }
            $this->register($path);
            $added++;
        }
        Cache::put('media.synced_at', now()->timestamp, now()->addDay());

        return $added;
    }

    /** Sync at most every few minutes (opening the library keeps it current without a click). */
    public function syncIfStale(int $minutes = 5): void
    {
        if ((int) Cache::get('media.synced_at', 0) < now()->subMinutes($minutes)->timestamp) {
            $this->sync();
        }
    }

    /** Save an uploaded file under media/YYYY/MM with a clean unique name, and index it. */
    public function store(UploadedFile $file, ?int $userId = null): MediaItem
    {
        $original = $file->getClientOriginalName();
        $extension = strtolower($file->getClientOriginalExtension() ?: (string) $file->guessExtension());
        $base = Str::slug(pathinfo($original, PATHINFO_FILENAME)) ?: 'file';
        $dir = 'media/'.now()->format('Y/m');
        $name = $base.'.'.$extension;
        // Check the name the file is really saved under: a file without an extension gets one guessed from its
        // content (e.g. .html or .svg), so checking only the uploaded name let those through.
        abort_unless($extension !== '' && self::allowed($original) && self::allowed($name), 422, __('This file type cannot be uploaded.'));
        for ($i = 2; Storage::disk(self::DISK)->exists($dir.'/'.$name); $i++) {
            $name = $base.'-'.$i.'.'.$extension;
        }
        $path = $file->storeAs($dir, $name, self::DISK);

        return $this->register($path, $original, $userId);
    }

    /**
     * Index files a form saved straight to the disk (product thumbnail, gallery, sample …) so they can be picked
     * from the library next time. Paths already indexed, remote URLs and missing files are skipped.
     *
     * @param  iterable<string|null>  $paths
     */
    public function registerMissing(iterable $paths, ?int $userId = null): int
    {
        $paths = collect($paths)->filter(fn ($p) => is_string($p) && $p !== '' && ! str_contains($p, '://') && ! str_contains($p, '..'))
            ->filter(fn ($p) => ! in_array(explode('/', $p)[0], self::SKIP_DIRS, true) && self::allowed($p))->unique()->values();
        if ($paths->isEmpty()) {
            return 0;
        }
        $known = MediaItem::withTrashed()->where('disk', self::DISK)->whereIn('path', $paths)->pluck('path')->all();
        $added = 0;
        foreach ($paths->diff($known) as $path) {
            if (Storage::disk(self::DISK)->exists($path)) {
                $this->register($path, null, $userId);
                $added++;
            }
        }

        return $added;
    }

    /** Index a file that is already on the disk. */
    public function register(string $path, ?string $name = null, ?int $userId = null): MediaItem
    {
        $disk = Storage::disk(self::DISK);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = null;
        try {
            $mime = $disk->mimeType($path) ?: null;
        } catch (Throwable) {
        }
        $type = MediaItem::typeFor($extension, $mime);
        [$width, $height] = [null, null];
        if ($type === 'image') {
            $size = @getimagesize($disk->path($path));
            [$width, $height] = $size ? [$size[0], $size[1]] : [null, null];
        }
        $modified = rescue(fn () => $disk->lastModified($path), null, false);

        $item = MediaItem::withTrashed()->firstOrNew(['disk' => self::DISK, 'path' => $path]);
        $item->fill([
            'name' => $name ?: basename($path),
            'mime' => $mime,
            'extension' => $extension ?: null,
            'type' => $type,
            'size' => (int) rescue(fn () => $disk->size($path), 0, false),
            'width' => $width,
            'height' => $height,
            'uploaded_by' => $userId ?? $item->uploaded_by,
        ]);
        if (! $item->exists && $modified) {
            $item->created_at = $item->updated_at = now()->setTimestamp($modified);
        }
        $item->save();

        return $item;
    }
}

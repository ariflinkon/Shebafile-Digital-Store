<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * A file in the media library (public uploads disk). Deleting moves it to the trash and keeps the file;
 * deleting it from the trash removes the file from disk too.
 */
class MediaItem extends Model
{
    use SoftDeletes;

    public const TYPES = ['image', 'document', 'archive', 'other'];

    protected $fillable = ['disk', 'path', 'name', 'mime', 'extension', 'type', 'size', 'width', 'height', 'alt', 'uploaded_by'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'width' => 'integer', 'height' => 'integer'];
    }

    protected static function booted(): void
    {
        static::forceDeleted(function (MediaItem $item) {
            Storage::disk($item->disk)->delete($item->path);
        });
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function url(): string
    {
        return Storage::disk($this->disk)->url($this->path);
    }

    public function isImage(): bool
    {
        return $this->type === 'image';
    }

    public static function typeFor(?string $extension, ?string $mime = null): string
    {
        $extension = strtolower((string) $extension);

        return match (true) {
            in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp', 'ico'], true) || str_starts_with((string) $mime, 'image/') => 'image',
            in_array($extension, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'ppt', 'pptx', 'txt', 'rtf', 'odt', 'ods', 'odp', 'md', 'epub'], true) => 'document',
            in_array($extension, ['zip', 'rar', '7z', 'tar', 'gz', 'tgz', 'bz2', 'xz'], true) => 'archive',
            default => 'other',
        };
    }

    public function humanSize(): string
    {
        $size = (float) $this->size;
        foreach (['B', 'KB', 'MB', 'GB'] as $unit) {
            if ($size < 1024 || $unit === 'GB') {
                return ($unit === 'B' ? (int) $size : number_format($size, 1)).' '.$unit;
            }
            $size /= 1024;
        }

        return '';
    }
}

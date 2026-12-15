<?php

namespace App\Filament\Support;

use App\Models\MediaItem;
use App\Services\Media\MediaLibrary;
use App\Support\Thumbnails;
use Filament\Actions\Action;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * "Media library" button for a FileUpload field (WordPress-style): a searchable grid of files already in
 * public/uploads; the chosen path(s) go straight into the field. Local uploads keep working beside it.
 */
class MediaPicker
{
    /** Files shown in the grid (newest first); the search box filters them in the browser, no round trips. */
    public const LIMIT = 400;

    /**
     * @param  list<string>  $types  MediaItem types to list (image, document …)
     * @param  list<string>|null  $extensions  only these extensions (e.g. pdf + images for samples)
     */
    public static function action(string $field, bool $multiple = false, array $types = ['image'], ?array $extensions = null): Action
    {
        return Action::make('mediaLibrary_'.$field)
            ->label(__('Media library'))
            ->icon('heroicon-o-photo')
            ->modalHeading($multiple ? __('Choose files from the media library') : __('Choose a file from the media library'))
            ->modalWidth('6xl')
            ->modalSubmitActionLabel(__('Use selected'))
            ->schema([
                ViewField::make('paths')->hiddenLabel()->default($multiple ? [] : null)
                    ->view('filament.forms.media-picker', fn () => ['items' => static::items($types, $extensions), 'multiple' => $multiple]),
            ])
            ->action(function (array $data, Get $get, Set $set) use ($field, $multiple) {
                $paths = array_values(array_filter((array) ($data['paths'] ?? []), fn ($p) => is_string($p) && static::exists($p)));
                if (! $paths) {
                    return;
                }
                // FileUpload state is [uuid => path]; picked files are added like uploaded ones.
                $picked = collect($paths)->mapWithKeys(fn (string $path) => [(string) Str::uuid() => $path])->all();
                if ($multiple) {
                    $current = array_filter((array) $get($field));
                    $set($field, $current + collect($picked)->reject(fn ($p) => in_array($p, $current, true))->all());
                } else {
                    $set($field, array_slice($picked, 0, 1, true));
                }
            });
    }

    /** @return list<array{path: string, name: string, thumb: ?string, ext: string, meta: string}> */
    public static function items(array $types, ?array $extensions = null): array
    {
        app(MediaLibrary::class)->syncIfStale();

        return MediaItem::query()
            ->where('disk', MediaLibrary::DISK)
            ->whereIn('type', $types)
            ->when($extensions, fn ($q) => $q->whereIn('extension', $extensions))
            ->latest('id')->limit(self::LIMIT)
            ->get(['id', 'path', 'name', 'type', 'extension', 'size', 'width', 'height'])
            ->map(fn (MediaItem $item) => [
                'path' => $item->path,
                'name' => $item->name ?: basename($item->path),
                'thumb' => $item->isImage() ? Thumbnails::url($item->path, 240) : null,
                'ext' => strtoupper((string) $item->extension),
                'meta' => trim(($item->width ? $item->width.'×'.$item->height.' · ' : '').$item->humanSize()),
            ])->all();
    }

    protected static function exists(string $path): bool
    {
        return ! str_contains($path, '..') && MediaLibrary::allowed($path) && Storage::disk(MediaLibrary::DISK)->exists($path);
    }
}

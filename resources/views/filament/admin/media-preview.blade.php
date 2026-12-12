{{-- Media library preview: the image itself, or a file-type tile. --}}
@php($record = $getRecord())
@php($small = $small ?? false)
<div @class(['sf-media-prev', 'sm' => $small])>
    @if ($record->isImage())
        <img src="{{ \App\Support\Thumbnails::url($record->path, $small ? 96 : 480) ?? $record->url() }}" alt="{{ $record->alt }}" loading="lazy" decoding="async">
    @else
        <span class="sf-media-ext">
            <x-filament::icon :icon="match ($record->type) { 'document' => 'heroicon-o-document-text', 'archive' => 'heroicon-o-archive-box', default => 'heroicon-o-document' }" />
            <b>{{ strtoupper($record->extension ?: $record->type) }}</b>
        </span>
    @endif
</div>

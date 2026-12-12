<?php

namespace App\Filament\Resources\Media\Pages;

use App\Filament\Resources\Media\MediaResource;
use App\Models\MediaItem;
use App\Services\Media\MediaLibrary;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Session;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ListMedia extends ListRecords
{
    protected static string $resource = MediaResource::class;

    /** grid or list, remembered for the session. */
    #[Session]
    public string $mediaLayout = 'grid';

    public function mount(): void
    {
        app(MediaLibrary::class)->syncIfStale();
        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')->label(__('Upload files'))->icon('heroicon-o-arrow-up-tray')
                ->authorize(fn () => MediaResource::canCreate())
                ->modalDescription(__('Images, PDF, documents, ZIP and more. Up to 100 MB each. Paid product files belong in the product form (they stay private).'))
                ->schema([
                    FileUpload::make('files')->label(__('Files'))->multiple()->storeFiles(false)->maxSize(102400)->maxParallelUploads(3)
                        ->required()->panelLayout('grid'),
                ])
                ->action(function (array $data) {
                    $library = app(MediaLibrary::class);
                    [$saved, $skipped] = [0, []];
                    foreach ((array) $data['files'] as $file) {
                        if (! $file instanceof TemporaryUploadedFile) {
                            continue;
                        }
                        if (! MediaLibrary::allowed($file->getClientOriginalName())) {
                            $skipped[] = $file->getClientOriginalName();

                            continue;
                        }
                        $library->store($file, auth('admin')->id());
                        $saved++;
                    }
                    Notification::make()->title(__(':count files uploaded.', ['count' => $saved]))->success()->send();
                    if ($skipped) {
                        Notification::make()->title(__('Not allowed for security: :files', ['files' => implode(', ', $skipped)]))->warning()->persistent()->send();
                    }
                }),
            Action::make('sync')->label(__('Sync existing uploads'))->icon('heroicon-o-arrow-path')->color('gray')
                ->authorize(fn () => MediaResource::canCreate())
                ->action(fn () => Notification::make()->title(__(':count new files found.', ['count' => app(MediaLibrary::class)->sync()]))->success()->send()),
            Action::make('layout')->hiddenLabel()->color('gray')
                ->icon(fn () => $this->mediaLayout === 'grid' ? 'heroicon-o-list-bullet' : 'heroicon-o-squares-2x2')
                ->tooltip(fn () => $this->mediaLayout === 'grid' ? __('List view') : __('Grid view'))
                ->action(function () {
                    $this->mediaLayout = $this->mediaLayout === 'grid' ? 'list' : 'grid';
                    $this->resetTable();
                }),
        ];
    }

    /** All / Images / Documents / Archives / Other, and the Trash. */
    public function getTabs(): array
    {
        $counts = MediaItem::query()->selectRaw('type, count(*) as c')->groupBy('type')->pluck('c', 'type');
        $live = fn (Builder $query) => $query->whereNull('media_items.deleted_at');
        $tabs = ['all' => Tab::make(__('All'))->badge($counts->sum())->modifyQueryUsing($live)];
        foreach (['image' => __('Images'), 'document' => __('Documents / PDF'), 'archive' => __('Archives'), 'other' => __('Other')] as $type => $label) {
            $tabs[$type] = Tab::make($label)->badge((int) $counts->get($type, 0))
                ->modifyQueryUsing(fn (Builder $query) => $live($query)->where('type', $type));
        }
        $trashed = MediaItem::onlyTrashed()->count();
        $tabs['trash'] = Tab::make(__('Trash'))->icon('heroicon-o-trash')->badge($trashed ?: null)->badgeColor('danger')
            ->modifyQueryUsing(fn (Builder $query) => $query->onlyTrashed());

        return $tabs;
    }
}

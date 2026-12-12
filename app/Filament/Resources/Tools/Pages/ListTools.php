<?php

namespace App\Filament\Resources\Tools\Pages;

use App\Filament\Resources\Tools\ToolResource;
use App\Services\Tools\ToolBundle;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

class ListTools extends ListRecords
{
    protected static string $resource = ToolResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')->label(__('Import tool bundle'))->icon('heroicon-o-arrow-up-tray')->color('gray')
                ->visible(fn () => ToolResource::canCreate())
                ->modalDescription(__('A .zip with tool.json, index.html and optional premium.html, script.js, style.css and images. The same slug updates the tool. New tools start switched off.'))
                ->schema([
                    FileUpload::make('bundle')->label(__('Bundle (.zip)'))->required()->storeFiles(false)->maxSize(20480)
                        ->acceptedFileTypes(['application/zip', 'application/x-zip-compressed', 'application/octet-stream']),
                ])
                ->action(function (array $data) {
                    /** @var TemporaryUploadedFile $file */
                    $file = $data['bundle'];
                    try {
                        $tool = app(ToolBundle::class)->import($file->getRealPath());
                    } catch (Throwable $e) {
                        Notification::make()->danger()->title(__('Import failed'))->body($e->getMessage())->send();

                        return;
                    }
                    Notification::make()->success()->title(__('Tool imported: :name', ['name' => $tool->title()]))->send();
                    $this->redirect(ToolResource::getUrl('edit', ['record' => $tool]));
                }),
            CreateAction::make(),
        ];
    }
}

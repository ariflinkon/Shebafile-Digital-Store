<?php

namespace App\Filament\Resources\Tools\Pages;

use App\Filament\Resources\Tools\ToolResource;
use App\Models\Tool;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTool extends EditRecord
{
    protected static string $resource = ToolResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')->label(__('Open'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(fn (Tool $record) => route('tools.show', $record), shouldOpenInNewTab: true),
            DeleteAction::make()->visible(fn (Tool $record) => $record->source === 'bundle'),
        ];
    }
}

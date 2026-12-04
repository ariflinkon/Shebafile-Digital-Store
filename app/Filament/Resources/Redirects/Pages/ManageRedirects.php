<?php

namespace App\Filament\Resources\Redirects\Pages;

use App\Filament\Resources\Redirects\RedirectResource;
use App\Models\Redirect;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Storage;

class ManageRedirects extends ManageRecords
{
    protected static string $resource = RedirectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')->label(__('Import CSV'))->icon('heroicon-o-arrow-up-tray')->color('gray')
                ->modalDescription(__('Two columns: old address, new address (an optional third column 301 or 302). A header row is skipped.'))
                ->schema([FileUpload::make('file')->label('CSV')->required()->disk('local')->directory('imports')
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel'])])
                ->action(function (array $data) {
                    $count = static::importCsv(Storage::disk('local')->path($data['file']));
                    Storage::disk('local')->delete($data['file']);
                    Notification::make()->title(__(':count redirects imported.', ['count' => $count]))->success()->send();
                }),
            CreateAction::make(),
        ];
    }

    public static function importCsv(string $path): int
    {
        $count = 0;
        $handle = fopen($path, 'r');
        while (($row = fgetcsv($handle)) !== false) {
            [$from, $to, $status] = array_pad(array_map('trim', $row), 3, null);
            if (! $from || ! $to || ! preg_match('~^(/|https?://)~i', $to)) {
                continue; // header or broken row
            }
            if (Redirect::point($from, $to, 'import', in_array((int) $status, [301, 302], true) ? (int) $status : 301)) {
                $count++;
            }
        }
        fclose($handle);

        return $count;
    }
}

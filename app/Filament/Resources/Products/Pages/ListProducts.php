<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Actions\ExportCsvAction;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use App\Services\Catalog\ProductCsv;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ExportCsvAction::make('products', 'products.import_export', ProductCsv::exportColumns(), ['categories:id,slug']),
            Action::make('importCsv')
                ->label(__('Import CSV'))
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->visible(fn () => (bool) auth('admin')->user()?->can('products.import_export'))
                ->modalDescription(__('Columns: :columns. Export first to get a file in the right shape. Rows are matched by id, sku or slug; new rows become drafts. Empty cells keep what is there. Up to :max rows.', [
                    'columns' => implode(', ', ProductCsv::COLUMNS), 'max' => ProductCsv::MAX_ROWS,
                ]))
                ->schema([
                    FileUpload::make('file')->label(__('CSV file'))->required()->storeFiles(false)->maxSize(5120)
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel']),
                    Toggle::make('dry_run')->label(__('Only check the file, save nothing')),
                ])
                ->action(function (array $data) {
                    abort_unless(auth('admin')->user()?->can('products.import_export'), 403);
                    $file = $data['file'] instanceof TemporaryUploadedFile ? $data['file'] : null;
                    $result = $file ? app(ProductCsv::class)->import($file->getRealPath(), (bool) ($data['dry_run'] ?? false))
                        : ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => [__('The file could not be read.')]];
                    activity('import')->causedBy(auth('admin')->user())->withProperties(array_diff_key($result, ['errors' => 1]) + ['dry_run' => (bool) ($data['dry_run'] ?? false)])->log('products imported from CSV');

                    Notification::make()
                        ->title(($data['dry_run'] ?? false) ? __('File checked, nothing saved') : __('Products imported'))
                        ->body(__(':created new, :updated updated, :skipped skipped.', array_diff_key($result, ['errors' => 1])).($result['errors'] ? "\n".implode("\n", $result['errors']) : ''))
                        ->{$result['skipped'] || ($result['errors'] && ! $result['created'] && ! $result['updated']) ? 'warning' : 'success'}()
                        ->persistent()
                        ->send();
                }),
            CreateAction::make(),
        ];
    }

    public function getTabs(): array
    {
        $counts = Product::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        $tabs = ['all' => Tab::make(__('admin.common.all'))->badge($counts->sum())];
        foreach (Product::STATUSES as $status) {
            if ($counts->get($status)) {
                $tabs[$status] = Tab::make(__("admin.products.status.{$status}"))
                    ->badge($counts->get($status))
                    ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status));
            }
        }

        return $tabs;
    }
}

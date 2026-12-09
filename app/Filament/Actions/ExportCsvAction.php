<?php

namespace App\Filament\Actions;

use Closure;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Export CSV" for a list page: streams the rows the table currently shows (tab, search and filters applied),
 * 500 at a time, so large stores export without running out of memory. Opens in Excel with Bangla intact (UTF-8 BOM).
 */
class ExportCsvAction
{
    /**
     * @param  array<string, Closure(Model): mixed>  $columns  header => value
     * @param  array<int, string>  $with  relations to eager-load
     * @param  (Closure(Builder): mixed)|null  $modifyQuery  e.g. add counts or sums
     */
    public static function make(string $name, string $permission, array $columns, array $with = [], ?Closure $modifyQuery = null): Action
    {
        return Action::make('exportCsv')
            ->label(__('Export CSV'))
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->visible(fn () => (bool) auth('admin')->user()?->can($permission))
            ->action(function (ListRecords $livewire) use ($name, $permission, $columns, $with, $modifyQuery): StreamedResponse {
                abort_unless(auth('admin')->user()?->can($permission), 403);
                /** @var Builder $query */
                $query = $livewire->getFilteredTableQuery()->with($with);
                if ($modifyQuery) {
                    $modifyQuery($query);
                }
                $count = (clone $query)->toBase()->getCountForPagination();
                activity('export')->causedBy(auth('admin')->user())->withProperties(['rows' => $count])->log($name.' exported');

                return static::stream($name.'-'.now()->format('Ymd-His').'.csv', array_keys($columns),
                    $query->lazyById(500)->map(fn (Model $record) => array_map(fn (Closure $value) => $value($record), $columns)));
            });
    }

    /** @param  iterable<array<int|string, mixed>>  $rows */
    public static function stream(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => static::cell($v), array_values($row)));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Plain text for a cell; a leading = + - @ is escaped so spreadsheets never run it as a formula. */
    public static function cell(mixed $value): string
    {
        $value = match (true) {
            $value === null => '',
            is_bool($value) => $value ? '1' : '0',
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
            is_array($value) => implode('|', array_map('strval', $value)),
            default => (string) $value,
        };

        return preg_match('/^[=+\-@\t\r]/', $value) && ! is_numeric($value) ? "'".$value : $value;
    }
}

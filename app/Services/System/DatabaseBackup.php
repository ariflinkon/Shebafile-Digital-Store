<?php

namespace App\Services\System;

use Illuminate\Support\Enumerable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\LazyCollection;
use RuntimeException;

/**
 * Database backup to storage/app/private/backups/*.sql.gz in plain PHP (no mysqldump
 * needed, works on shared hosting). Cache, session and queue rows are left out.
 * Restore: download the file and import it with phpMyAdmin (or `mysql < file`).
 */
class DatabaseBackup
{
    public const DIR = 'backups';

    /** Tables whose rows are temporary and not worth backing up (structure is still saved). */
    protected const SKIP_DATA = ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs', 'tracking_events'];

    public function create(): string
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory(self::DIR);
        $name = self::DIR.'/shebafile-'.now()->format('Y-m-d-His').'.sql.gz';
        $gz = gzopen($disk->path($name), 'wb6');
        if (! $gz) {
            throw new RuntimeException('Cannot write '.$name);
        }

        $driver = DB::connection()->getDriverName();
        gzwrite($gz, '-- ShebaFile database backup '.now()->toDateTimeString()." ({$driver})\n");
        if ($driver === 'mysql' || $driver === 'mariadb') {
            gzwrite($gz, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
        }

        foreach ($this->tables() as $table) {
            gzwrite($gz, "\n-- {$table}\nDROP TABLE IF EXISTS ".$this->quote($table).";\n".$this->createStatement($table, $driver).";\n");
            if (in_array($table, self::SKIP_DATA, true)) {
                continue;
            }
            $this->rows($table)->chunk(200)->each(function (Enumerable $chunk) use ($gz, $table) {
                $values = $chunk->map(fn ($row) => '('.implode(', ', array_map(fn ($v) => $this->value($v), (array) $row)).')')->join(",\n");
                $columns = implode(', ', array_map(fn ($c) => $this->quote($c), array_keys((array) $chunk->first())));
                gzwrite($gz, 'INSERT INTO '.$this->quote($table)." ({$columns}) VALUES\n{$values};\n");
            });
        }

        if ($driver === 'mysql' || $driver === 'mariadb') {
            gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
        }
        gzclose($gz);

        return $name;
    }

    /** @return list<string> */
    public function tables(): array
    {
        return collect(Schema::getTables())->pluck('name')
            ->reject(fn ($t) => str_starts_with($t, 'sqlite_'))->sort()->values()->all();
    }

    protected function rows(string $table): LazyCollection
    {
        $query = DB::table($table);
        $columns = Schema::getColumnListing($table);

        return in_array('id', $columns, true) ? $query->orderBy('id')->lazyById(500) : $query->orderBy($columns[0])->lazy(500);
    }

    protected function createStatement(string $table, string $driver): string
    {
        if ($driver === 'sqlite') {
            return (string) DB::table('sqlite_master')->where('type', 'table')->where('name', $table)->value('sql');
        }
        $row = (array) DB::selectOne('SHOW CREATE TABLE '.$this->quote($table));

        return (string) ($row['Create Table'] ?? array_values($row)[1]);
    }

    protected function quote(string $name): string
    {
        return DB::connection()->getDriverName() === 'sqlite' ? '"'.str_replace('"', '""', $name).'"' : '`'.str_replace('`', '``', $name).'`';
    }

    protected function value(mixed $v): string
    {
        return match (true) {
            $v === null => 'NULL',
            is_bool($v) => $v ? '1' : '0',
            is_int($v), is_float($v) => (string) $v,
            default => DB::connection()->getPdo()->quote((string) $v),
        };
    }

    /** @return list<array{path: string, name: string, size: int, time: int}> newest first */
    public function list(): array
    {
        $disk = Storage::disk('local');

        return collect($disk->files(self::DIR))->filter(fn ($f) => str_ends_with($f, '.sql.gz'))
            ->map(fn ($f) => ['path' => $f, 'name' => basename($f), 'size' => $disk->size($f), 'time' => $disk->lastModified($f)])
            ->sortByDesc('time')->values()->all();
    }

    /** Keep the newest $keep backups. */
    public function prune(int $keep): int
    {
        $old = array_slice($this->list(), max(1, $keep));
        Storage::disk('local')->delete(array_column($old, 'path'));

        return count($old);
    }
}

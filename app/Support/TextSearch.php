<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Case-insensitive "contains" search that also works on JSON columns (translatable names). MySQL compares JSON
 * as binary (case-sensitive), so the column is cast to text and lowercased; SQLite keeps Bangla as \uXXXX escapes
 * in JSON, so the escaped form of the term is matched too.
 */
class TextSearch
{
    public static function term(string $term): string
    {
        return mb_strtolower(trim($term), 'UTF-8');
    }

    /** Lowercased SQL expression for a column (JSON or text). */
    public static function column(string $column): string
    {
        $wrapped = DB::getQueryGrammar()->wrap($column);

        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)
            ? "LOWER(CAST({$wrapped} AS CHAR))"
            : "LOWER({$wrapped})";
    }

    /** LIKE patterns: the plain term and, when it differs, its JSON-escaped (\uXXXX) form. */
    public static function patterns(string $term): array
    {
        $term = self::term($term);
        // MySQL treats \ in LIKE as an escape character; SQLite does not.
        $esc = fn (string $s) => DB::getDriverName() === 'sqlite' ? $s : addcslashes($s, '%_\\');
        $escaped = substr((string) json_encode($term), 1, -1);

        return array_values(array_unique(['%'.$esc($term).'%', '%'.$esc($escaped).'%']));
    }

    /** OR-adds "column contains term" (any case) to the query. */
    public static function orWhereContains(Builder $query, string $column, string $term): Builder
    {
        foreach (self::patterns($term) as $pattern) {
            $query->orWhereRaw(self::column($column).' LIKE ?', [$pattern]);
        }

        return $query;
    }

    /** Wraps "any of these columns contains the term" in one where group. */
    public static function whereAnyContains(Builder $query, array $columns, string $term): Builder
    {
        return $query->where(function (Builder $q) use ($columns, $term) {
            foreach ($columns as $column) {
                self::orWhereContains($q, $column, $term);
            }
        });
    }
}

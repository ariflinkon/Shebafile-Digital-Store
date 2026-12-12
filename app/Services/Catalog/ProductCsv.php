<?php

namespace App\Services\Catalog;

use App\Models\Category;
use App\Models\Product;
use App\Support\Slug;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Products as CSV, for bulk price changes and adding many products at once.
 * The export and the import use the same columns, so an exported file can be edited in Excel and imported back.
 * A row is matched by id, then sku, then slug; a row that matches nothing creates a new product as a draft.
 * Empty cells leave the field as it is. Files, images and course lessons are not part of the CSV.
 */
class ProductCsv
{
    public const COLUMNS = ['id', 'sku', 'slug', 'name_bn', 'name_en', 'type', 'status', 'visibility', 'regular_price', 'sale_price',
        'usd_price', 'categories', 'short_description_bn', 'short_description_en', 'is_featured'];

    public const MAX_ROWS = 5000;

    /** @return array<string, \Closure(Product): mixed> */
    public static function exportColumns(): array
    {
        return [
            'id' => fn (Product $p) => $p->id,
            'sku' => fn (Product $p) => $p->sku,
            'slug' => fn (Product $p) => $p->slug,
            'name_bn' => fn (Product $p) => $p->name['bn'] ?? null,
            'name_en' => fn (Product $p) => $p->name['en'] ?? null,
            'type' => fn (Product $p) => $p->type,
            'status' => fn (Product $p) => $p->status,
            'visibility' => fn (Product $p) => $p->visibility,
            'regular_price' => fn (Product $p) => $p->regular_price,
            'sale_price' => fn (Product $p) => $p->sale_price,
            'usd_price' => fn (Product $p) => $p->usd_price,
            'categories' => fn (Product $p) => $p->categories->pluck('slug')->all(),
            'short_description_bn' => fn (Product $p) => $p->short_description['bn'] ?? null,
            'short_description_en' => fn (Product $p) => $p->short_description['en'] ?? null,
            'is_featured' => fn (Product $p) => (bool) $p->is_featured,
        ];
    }

    /**
     * @return array{created: int, updated: int, skipped: int, errors: list<string>}
     */
    public function import(string $path, bool $dryRun = false): array
    {
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];
        $handle = fopen($path, 'r');
        if (! $handle) {
            return ['errors' => [__('The file could not be read.')]] + $result;
        }
        $header = fgetcsv($handle, escape: '\\');
        if (! $header) {
            fclose($handle);

            return ['errors' => [__('The file is empty.')]] + $result;
        }
        $header = array_map(fn ($h) => Str::of((string) $h)->replace("\xEF\xBB\xBF", '')->trim()->lower()->snake()->toString(), $header);
        if (! array_intersect($header, ['id', 'sku', 'slug', 'name_bn', 'name_en'])) {
            fclose($handle);

            return ['errors' => [__('The first line must name the columns, for example: :columns', ['columns' => implode(', ', self::COLUMNS)])]] + $result;
        }

        $categories = Category::query()->pluck('id', 'slug');
        DB::beginTransaction();
        try {
            $line = 1;
            while (($cells = fgetcsv($handle, escape: '\\')) !== false) {
                $line++;
                if ($line - 1 > self::MAX_ROWS) {
                    $result['errors'][] = __('Only the first :max rows were read.', ['max' => self::MAX_ROWS]);
                    break;
                }
                if ($cells === [null] || ! array_filter($cells, fn ($c) => trim((string) $c) !== '')) {
                    continue;
                }
                $row = array_combine($header, array_pad(array_slice($cells, 0, count($header)), count($header), null));
                $row = array_map(fn ($v) => is_string($v) ? trim(ltrim($v, "'")) : $v, $row);

                $error = $this->importRow($row, $categories->all(), $result);
                if ($error) {
                    $result['skipped']++;
                    if (count($result['errors']) < 20) {
                        $result['errors'][] = __('Line :line: :error', ['line' => $line, 'error' => $error]);
                    }
                }
            }
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);
            $result['errors'][] = __('Nothing was saved: :error', ['error' => $e->getMessage()]);
            $result['created'] = $result['updated'] = 0;
        } finally {
            fclose($handle);
        }

        return $result;
    }

    /** @return string|null the problem with this row, or null when it was saved */
    protected function importRow(array $row, array $categories, array &$result): ?string
    {
        $product = null;
        if (filled($row['id'] ?? null)) {
            $product = Product::query()->find((int) $row['id']);
            if (! $product) {
                return __('no product with id :id', ['id' => $row['id']]);
            }
        }
        $product ??= filled($row['sku'] ?? null) ? Product::query()->where('sku', $row['sku'])->first() : null;
        $product ??= filled($row['slug'] ?? null) ? Product::query()->where('slug', $row['slug'])->first() : null;
        $isNew = ! $product;
        $product ??= new Product(['status' => 'draft', 'source' => 'import_csv']);

        $set = fn (string $key) => array_key_exists($key, $row) && $row[$key] !== null && $row[$key] !== '';

        $name = (array) $product->name;
        foreach (['bn', 'en'] as $locale) {
            if ($set('name_'.$locale)) {
                $name[$locale] = Str::limit($row['name_'.$locale], 250, '');
            }
        }
        if (! array_filter($name)) {
            return __('a name is needed (name_bn or name_en)');
        }
        $product->name = $name;

        $short = (array) $product->short_description;
        foreach (['bn', 'en'] as $locale) {
            if ($set('short_description_'.$locale)) {
                $short[$locale] = $row['short_description_'.$locale];
            }
        }
        $product->short_description = $short ?: null;

        foreach (['type' => Product::TYPES, 'status' => Product::STATUSES, 'visibility' => Product::VISIBILITIES] as $key => $allowed) {
            if ($set($key)) {
                $value = strtolower($row[$key]);
                if (! in_array($value, $allowed, true)) {
                    return __(':column must be one of: :values', ['column' => $key, 'values' => implode(', ', $allowed)]);
                }
                $product->{$key} = $value;
            }
        }
        foreach (['regular_price', 'sale_price', 'usd_price'] as $key) {
            if ($set($key)) {
                $value = str_replace([',', '৳', '$', ' '], '', strtr($row[$key], array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9))));
                if (! is_numeric($value) || $value < 0) {
                    return __(':column is not a price', ['column' => $key]);
                }
                $product->{$key} = round((float) $value, 2);
            }
        }
        if ($product->sale_price !== null && (float) $product->sale_price >= (float) $product->regular_price && (float) $product->regular_price > 0) {
            return __('sale_price must be lower than regular_price');
        }
        if ($set('sku')) {
            $taken = Product::query()->where('sku', $row['sku'])->when($product->exists, fn ($query) => $query->whereKeyNot($product->id))->exists();
            if ($taken) {
                return __('sku :sku belongs to another product', ['sku' => $row['sku']]);
            }
            $product->sku = Str::limit($row['sku'], 64, '');
        }
        if ($set('slug') && $row['slug'] !== $product->slug) {
            $slug = Slug::ascii($row['slug']);
            if (Product::query()->withTrashed()->where('slug', $slug)->when($product->exists, fn ($query) => $query->whereKeyNot($product->id))->exists()) {
                return __('slug :slug belongs to another product', ['slug' => $slug]);
            }
            $product->slug = $slug;
        }
        if ($set('is_featured')) {
            $product->is_featured = in_array(strtolower($row['is_featured']), ['1', 'yes', 'true', 'হ্যাঁ'], true);
        }
        if ($product->status === 'published' && ! $product->published_at) {
            $product->published_at = now();
        }

        $product->save();

        if ($set('categories')) {
            $ids = $unknown = [];
            foreach (preg_split('/[|;]/', $row['categories']) as $slug) {
                $slug = trim($slug);
                if ($slug !== '') {
                    isset($categories[$slug]) ? $ids[] = $categories[$slug] : $unknown[] = $slug;
                }
            }
            $product->categories()->sync($ids);
            if ($unknown && count($result['errors']) < 20) {
                $result['errors'][] = __(':product saved; unknown categories left out: :slugs', ['product' => t($product->name), 'slugs' => implode(', ', $unknown)]);
            }
        }

        $result[$isNew ? 'created' : 'updated']++;

        return null;
    }
}

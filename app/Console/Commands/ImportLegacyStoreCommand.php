<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductFile;
use App\Models\Tag;
use App\Models\User;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * ONE-TIME move of the old WooCommerce shop (shebafile.com) into this site:
 * products, categories, tags, customers and orders with their original statuses.
 *
 *   php artisan shebafile:import-legacy --products=/path/wc-products.csv --orders=/path/orders_full.csv \
 *       [--wp-uploads=~/domains/shebafile.com/public_html_old/wp-content/uploads] [--dry-run]
 *
 * - Sends no e-mail of any kind (mail is switched to the "array" driver while it runs).
 * - Imported customers get no password; they sign in with Google/Facebook or "Forgot password".
 * - Safe to run twice: rows are matched by their WooCommerce id / e-mail and updated.
 * - The CSVs hold personal data: keep them out of git and delete them from the server afterwards.
 */
class ImportLegacyStoreCommand extends Command
{
    protected $signature = 'shebafile:import-legacy
        {--products= : WooCommerce product export CSV}
        {--orders= : Orders CSV}
        {--wp-uploads= : Old wp-content/uploads folder, to copy product images and files from}
        {--download : Download images and files from the old site URLs when not found in --wp-uploads}
        {--dry-run : Read and validate everything, then roll back}';

    protected $description = 'One-time import of the old WooCommerce products, customers and orders';

    protected const OLD_UPLOADS_PREFIX = '/wp-content/uploads/';

    /** normalized product name => product id */
    protected array $productsByName = [];

    /** "parentId|normalized name" => category id */
    protected array $categoryCache = [];

    protected array $report = [
        'products_created' => 0, 'products_updated' => 0, 'placeholder_products' => 0,
        'categories' => 0, 'tags' => 0, 'files' => 0, 'images_copied' => 0, 'images_missing' => 0,
        'customers_created' => 0, 'customers_existing' => 0,
        'orders_created' => 0, 'orders_updated' => 0, 'orders_skipped' => 0, 'guest_orders' => 0,
        'items' => 0, 'items_estimated_price' => 0,
    ];

    protected array $statusCounts = [];

    protected array $unmatchedNames = [];

    public function handle(): int
    {
        $productsCsv = $this->option('products') ? $this->expandHome($this->option('products')) : null;
        $ordersCsv = $this->option('orders') ? $this->expandHome($this->option('orders')) : null;
        if (! $productsCsv && ! $ordersCsv) {
            $this->error('Give --products and/or --orders.');

            return self::FAILURE;
        }
        foreach (array_filter([$productsCsv, $ordersCsv]) as $path) {
            if (! is_readable($path)) {
                $this->error("Cannot read {$path}");

                return self::FAILURE;
            }
        }

        // Never e-mail anyone during the import, and keep the activity log for real admin actions.
        config(['mail.default' => 'array']);
        activity()->disableLogging();

        DB::beginTransaction();
        try {
            if ($productsCsv) {
                $this->importProducts($this->readCsv($productsCsv));
            }
            $this->loadProductNames();
            if ($ordersCsv) {
                $this->importOrders($this->readCsv($ordersCsv));
                $this->refreshSalesCounts();
            }

            if ($this->option('dry-run')) {
                DB::rollBack();
                $this->warn('Dry run: nothing was saved.');
            } else {
                DB::commit();
            }
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        } finally {
            activity()->enableLogging();
        }

        $this->printReport();

        // Old customers can download what they bought (no e-mails are sent).
        if ($ordersCsv && ! $this->option('dry-run')) {
            $this->call('shebafile:grant-access');
        }

        return self::SUCCESS;
    }

    // ── Products ─────────────────────────────────────────────────────────────

    protected function importProducts(array $rows): void
    {
        $this->info('Importing '.count($rows).' products…');

        foreach ($rows as $row) {
            $legacyId = (int) $row['ID'];
            $name = trim($row['Name']);
            if (! $legacyId || $name === '') {
                continue;
            }

            $product = Product::withTrashed()->firstOrNew(['legacy_id' => $legacyId]);
            $isNew = ! $product->exists;

            $download = trim($row['Download 1 URL'] ?? '');
            $images = $this->splitList($row['Images'] ?? '');
            $regular = $this->decimal($row['Regular price'] ?? '');
            $sale = $this->decimal($row['Sale price'] ?? '');

            $product->fill([
                'type' => $this->guessType($name),
                'status' => match (trim($row['Published'])) {
                    '1' => 'published', '0' => 'private', default => 'draft',
                },
                'visibility' => match (trim($row['Visibility in catalog'])) {
                    'catalog' => 'catalog', 'search' => 'search', 'hidden' => 'hidden', default => 'catalog_search',
                },
                'name' => $this->translatable($name),
                'short_description' => $this->translatable($this->html($row['Short description'] ?? '')),
                'description' => $this->translatable($this->html($row['Description'] ?? '')),
                'regular_price' => $regular ?? 0,
                'sale_price' => ($sale !== null && $regular !== null && $sale < $regular) ? $sale : null,
                'sale_starts_at' => $this->date($row['Date sale price starts'] ?? ''),
                'sale_ends_at' => $this->date($row['Date sale price ends'] ?? ''),
                'is_featured' => $row['Is featured?'] === '1',
                'sold_individually' => true, // digital: one copy per order
                'allow_reviews' => $row['Allow customer reviews?'] !== '0',
                'download_limit' => $this->positiveInt($row['Download limit'] ?? ''),
                'download_expiry_days' => $this->positiveInt($row['Download expiry days'] ?? ''),
                'purchase_note' => $this->translatable($this->html($row['Purchase note'] ?? '')),
                'sort' => (int) ($row['Position'] ?? 0),
                'source' => 'import',
            ]);
            if ($isNew && $product->status === 'published') {
                $product->published_at = now();
            }

            if ($images) {
                $product->thumbnail = $this->importImage($images[0]);
                $product->gallery = array_values(array_filter(array_map(fn ($url) => $this->importImage($url), array_slice($images, 1))));
            }

            $product->meta = array_merge($product->meta ?? [], array_filter([
                'legacy_name' => $name,
                'legacy_type' => $row['Type'] ?? null,
                'legacy_images' => $images ?: null,
            ]));
            $product->save();
            if ($product->trashed()) {
                $product->restore();
            }
            $this->report[$isNew ? 'products_created' : 'products_updated']++;

            $product->categories()->sync($this->categoryIds($row['Categories'] ?? ''));
            $product->tags()->sync($this->tagIds($row['Tags'] ?? ''));

            if ($download !== '') {
                $this->importDownload($product, $row);
            }
        }
    }

    protected function importDownload(Product $product, array $row): void
    {
        $legacyId = trim($row['Download 1 ID'] ?? '') ?: md5($row['Download 1 URL']);
        $url = trim($row['Download 1 URL']);

        $file = ProductFile::firstOrNew(['product_id' => $product->getKey(), 'legacy_id' => $legacyId]);
        $file->name = trim($row['Download 1 name'] ?? '') ?: basename(parse_url($url, PHP_URL_PATH) ?: 'download');
        $file->is_active = true;

        if (! $file->path) {
            $local = $this->fetchOldFile($url, 'local', 'products/'.$product->getKey());
            $file->disk = $local ? 'local' : null;
            $file->path = $local;
            $file->external_url = $local ? null : $url;
            if ($local) {
                $file->size = Storage::disk('local')->size($local);
                $file->mime = Storage::disk('local')->mimeType($local) ?: null;
            }
        }
        $file->save();
        $this->report['files']++;
    }

    protected function importImage(string $url): ?string
    {
        $path = $this->fetchOldFile($url, 'uploads', 'products/legacy');
        if ($path) {
            $this->report['images_copied']++;

            return $path;
        }
        $this->report['images_missing']++;

        return $url; // keep the old URL; it works until the old site is switched off
    }

    /** Copy a file of the old site from --wp-uploads (or download it with --download). Returns the stored path. */
    protected function fetchOldFile(string $url, string $disk, string $directory): ?string
    {
        $path = rawurldecode((string) parse_url($url, PHP_URL_PATH));
        $relative = str_contains($path, self::OLD_UPLOADS_PREFIX) ? Str::after($path, self::OLD_UPLOADS_PREFIX) : null;
        $target = $relative ? $directory.'/'.$relative : null;

        if ($target && Storage::disk($disk)->exists($target)) {
            return $target; // already copied on an earlier run
        }

        if ($relative && ($root = $this->option('wp-uploads'))) {
            $source = rtrim($this->expandHome($root), '/').'/'.$relative;
            if (is_file($source)) {
                Storage::disk($disk)->put($target, File::get($source));

                return $target;
            }
        }

        if ($this->option('download') && $target) {
            try {
                $response = Http::timeout(60)->get($url);
                if ($response->successful()) {
                    Storage::disk($disk)->put($target, $response->body());

                    return $target;
                }
            } catch (Throwable) {
                // fall through: keep the URL
            }
        }

        return null;
    }

    protected function categoryIds(string $value): array
    {
        $ids = [];
        // WooCommerce writes "Parent > Child, Other" and escapes commas inside names as "\,".
        foreach (preg_split('/(?<!\\\\),\s*/', $value) ?: [] as $path) {
            $parentId = null;
            foreach (array_map('trim', explode('>', str_replace('\\,', ',', $path))) as $name) {
                if ($name === '' || strcasecmp($name, 'Uncategorized') === 0) {
                    continue 2;
                }
                $parentId = $this->category($name, $parentId);
            }
            if ($parentId) {
                $ids[] = $parentId;
            }
        }

        return array_values(array_unique($ids));
    }

    protected function category(string $name, ?int $parentId): int
    {
        $key = ($parentId ?? 0).'|'.$this->normalize($name);
        if (isset($this->categoryCache[$key])) {
            return $this->categoryCache[$key];
        }

        $existing = Category::query()->where('parent_id', $parentId)->get()
            ->first(fn (Category $c) => collect($c->name)->contains(fn ($n) => $this->normalize((string) $n) === $this->normalize($name)));

        if (! $existing) {
            $existing = Category::create(['parent_id' => $parentId, 'name' => $this->translatable($name)]);
            $this->report['categories']++;
        }

        return $this->categoryCache[$key] = $existing->getKey();
    }

    protected function tagIds(string $value): array
    {
        $ids = [];
        foreach ($this->splitList($value) as $name) {
            $tag = Tag::query()->get()->first(fn (Tag $t) => $this->normalize(t($t->name)) === $this->normalize($name));
            if (! $tag) {
                $tag = Tag::create(['name' => $this->translatable($name)]);
                $this->report['tags']++;
            }
            $ids[] = $tag->getKey();
        }

        return array_values(array_unique($ids));
    }

    protected function loadProductNames(): void
    {
        Product::withTrashed()->where('source', 'import')->get(['id', 'name', 'meta'])
            ->each(function (Product $p) {
                $this->productsByName[$this->normalize($p->meta['legacy_name'] ?? t($p->name))] = $p->getKey();
            });
    }

    // ── Orders & customers ───────────────────────────────────────────────────

    protected function importOrders(array $rows): void
    {
        $this->info('Importing '.count($rows).' orders…');
        $bar = $this->output->createProgressBar(count($rows));

        // Oldest first, so a customer's account date is their first order.
        usort($rows, fn ($a, $b) => strcmp($a['order_date_gmt'].$a['order_time_gmt'], $b['order_date_gmt'].$b['order_time_gmt']));

        foreach ($rows as $row) {
            $bar->advance();
            $status = $this->orderStatus($row['status'] ?? '');
            if (! $status || ! ($legacyId = trim($row['order_id'] ?? ''))) {
                $this->report['orders_skipped']++;

                continue;
            }

            $createdAt = $this->gmt($row['order_date_gmt'].' '.$row['order_time_gmt']) ?? now();
            $email = strtolower(trim($row['billing_email'] ?? '')) ?: null;
            $phone = Phone::normalize($row['billing_phone'] ?? '') ?? Phone::normalize($row['shipping_phone'] ?? '');
            $name = trim(($row['billing_first_name'] ?? '').' '.($row['billing_last_name'] ?? '')) ?: null;

            $user = $email && filter_var($email, FILTER_VALIDATE_EMAIL) ? $this->customer($email, $name, $phone, $createdAt) : null;
            if (! $user) {
                $this->report['guest_orders']++;
            }

            $fees = $this->fees($row['fees'] ?? '');
            $total = (float) $row['order_total'];
            $discount = (float) ($row['discount_total'] ?: 0);
            $tax = (float) ($row['tax_total'] ?: 0);
            $subtotal = round($total + $discount - $fees - $tax, 2);

            $order = Order::withTrashed()->firstOrNew(['legacy_id' => $legacyId]);
            $isNew = ! $order->exists;
            $order->forceFill([
                'number' => $legacyId,
                'user_id' => $user?->getKey(),
                'status' => $status,
                'currency' => 'BDT',
                'subtotal' => $subtotal,
                'discount_total' => $discount,
                'fee_total' => $fees,
                'tax_total' => $tax,
                'total' => $total,
                'refunded_total' => $status === 'refunded' ? $total : 0,
                'coupon_codes' => $this->splitList($row['coupon_codes'] ?? '') ?: null,
                'customer_name' => $name,
                'customer_email' => $email,
                'customer_phone' => $phone,
                'billing' => array_filter([
                    'company' => $row['billing_company'] ?? null,
                    'address_1' => $row['billing_address_1'] ?? null,
                    'address_2' => $row['billing_address_2'] ?? null,
                    'city' => $row['billing_city'] ?? null,
                    'state' => $row['billing_state'] ?? null,
                    'postcode' => $row['billing_postcode'] ?? null,
                    'country' => $row['billing_country'] ?? null,
                ]) ?: null,
                'customer_note' => trim($row['customer_note'] ?? '') ?: null,
                'marketing_consent' => false,
                'payment_method' => trim($row['payment_method'] ?? '') ?: null,
                'payment_method_title' => trim($row['payment_method_title'] ?? '') ?: null,
                'transaction_id' => trim($row['transaction_id'] ?? '') ?: (trim($row['piprapay_transaction_id'] ?? '') ?: null),
                'paid_at' => $this->gmt($row['date_paid_gmt'] ?? ''),
                'completed_at' => $this->gmt($row['date_completed_gmt'] ?? ''),
                'cancelled_at' => $status === 'cancelled' ? $this->gmt($row['date_updated_gmt'] ?? '') : null,
                'attribution' => $this->attribution($row),
                'ip_address' => trim($row['ip_address'] ?? '') ?: null,
                'device_type' => strtolower(trim($row['device_type'] ?? '')) ?: null,
                'locale' => 'bn',
                'created_via' => 'import',
                'meta' => array_filter([
                    'legacy_created_via' => $row['created_via'] ?? null,
                    'legacy_customer_id' => ($row['wp_user_id'] ?? '0') !== '0' ? (int) $row['wp_user_id'] : null,
                    'order_key' => $row['order_key'] ?? null,
                    'cartflows_flow_id' => $row['cartflows_flow_id'] ?? null,
                    'piprapay_method' => $row['piprapay_actual_method'] ?? null,
                    'piprapay_sender' => $row['piprapay_sender_number'] ?? null,
                    'updated_at_gmt' => $row['date_updated_gmt'] ?? null,
                ]),
                'created_at' => $createdAt,
                'updated_at' => $this->gmt($row['date_updated_gmt'] ?? '') ?? $createdAt,
            ]);
            $order->timestamps = false;
            $order->save();
            if ($order->trashed()) {
                $order->restore();
            }
            $this->report[$isNew ? 'orders_created' : 'orders_updated']++;
            $this->statusCounts[$status] = ($this->statusCounts[$status] ?? 0) + 1;

            $this->orderItems($order, $row['products'] ?? '', $subtotal, $createdAt);

            if ($isNew) {
                $note = $order->notes()->make([
                    'note' => "Imported from the old WooCommerce shop (order #{$legacyId}, status: {$row['status']}).",
                    'is_system' => true,
                ]);
                $note->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt]);
                $note->timestamps = false;
                $note->save();
            }
        }

        $bar->finish();
        $this->newLine();
    }

    protected function customer(string $email, ?string $name, ?string $phone, CarbonImmutable $firstOrderAt): User
    {
        $user = User::withTrashed()->where('email', $email)->first();
        if ($user) {
            $changes = array_filter([
                'phone' => $user->phone ? null : $phone,
                'name' => $user->name ? null : $name,
            ]);
            if ($changes) {
                $user->forceFill($changes)->saveQuietly();
            }
            if (! isset($this->seenCustomers[$email])) {
                $this->report['customers_existing']++;
            }
            $this->seenCustomers[$email] = true;

            return $user;
        }

        $user = new User;
        $user->forceFill([
            'name' => $name ?: Str::before($email, '@'),
            'email' => $email,
            'password' => null,
            'phone' => $phone,
            'status' => User::STATUS_ACTIVE,
            'locale' => null,
            'country' => 'BD',
            'source' => 'import',
            'email_marketing_consent' => false,
            'phone_marketing_consent' => false,
            'created_at' => $firstOrderAt,
            'updated_at' => $firstOrderAt,
        ]);
        $user->timestamps = false;
        $user->saveQuietly();
        $user->assignRole('customer');
        $this->seenCustomers[$email] = true;
        $this->report['customers_created']++;

        return $user;
    }

    protected array $seenCustomers = [];

    protected function orderItems(Order $order, string $products, float $subtotal, CarbonImmutable $at): void
    {
        $lines = [];
        foreach (array_filter(array_map('trim', explode(' | ', $products))) as $part) {
            preg_match('/^(.*?)\s+x(\d+)$/u', $part, $m);
            $lines[] = ['name' => trim($m[1] ?? $part), 'qty' => max(1, (int) ($m[2] ?? 1))];
        }

        $order->items()->delete();
        if (! $lines) {
            return;
        }

        foreach ($lines as &$line) {
            $line['product_id'] = $this->productIdFor($line['name']);
        }
        unset($line);

        // The export has no per-line prices: one line gets the whole subtotal,
        // several lines share it in proportion to today's product prices.
        $estimated = count($lines) > 1;
        $prices = Product::withTrashed()->whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');
        $weights = array_map(fn ($l) => max(1.0, (float) ($prices->get($l['product_id'])?->price() ?: 1)) * $l['qty'], $lines);
        $weightSum = array_sum($weights) ?: 1;

        $remaining = $subtotal;
        foreach ($lines as $i => $line) {
            $lineTotal = $i === array_key_last($lines) ? round($remaining, 2) : round($subtotal * $weights[$i] / $weightSum, 2);
            $remaining -= $lineTotal;

            $item = $order->items()->make([
                'product_id' => $line['product_id'],
                'name' => $line['name'],
                'quantity' => $line['qty'],
                'unit_price' => round($lineTotal / $line['qty'], 2),
                'total' => $lineTotal,
                'kind' => 'product',
                'meta' => $estimated ? ['price_estimated' => true] : null,
            ]);
            $item->forceFill(['created_at' => $at, 'updated_at' => $at]);
            $item->timestamps = false;
            $item->save();
            $this->report['items']++;
            if ($estimated) {
                $this->report['items_estimated_price']++;
            }
        }
    }

    /** Product for an order line; names no longer in the catalog become hidden draft products. */
    protected function productIdFor(string $name): int
    {
        $key = $this->normalize($name);
        if (isset($this->productsByName[$key])) {
            return $this->productsByName[$key];
        }

        $product = Product::create([
            'name' => $this->translatable($name),
            'type' => $this->guessType($name),
            'status' => 'draft',
            'visibility' => 'hidden',
            'regular_price' => 0,
            'source' => 'import',
            'meta' => ['legacy_name' => $name, 'placeholder' => true],
        ]);
        $this->report['placeholder_products']++;
        $this->unmatchedNames[] = $name;

        return $this->productsByName[$key] = $product->getKey();
    }

    protected function refreshSalesCounts(): void
    {
        DB::table('products')->update([
            'sales_count' => DB::raw("(select coalesce(sum(oi.quantity), 0) from order_items oi
                join orders o on o.id = oi.order_id
                where oi.product_id = products.id and o.status in ('processing', 'completed') and o.deleted_at is null)"),
        ]);
    }

    protected function orderStatus(string $status): ?string
    {
        return match (strtolower(trim(Str::after($status, 'wc-')))) {
            'pending' => 'pending',
            'processing' => 'processing',
            'completed' => 'completed',
            'on-hold' => 'on_hold',
            'cancelled' => 'cancelled',
            'refunded' => 'refunded',
            'failed' => 'failed',
            default => null, // auto-draft, checkout-draft, trash …
        };
    }

    protected function attribution(array $row): ?array
    {
        $landing = trim($row['landing_page'] ?? '');
        parse_str((string) parse_url($landing, PHP_URL_QUERY), $query);

        return array_filter([
            'source_type' => $row['source_type'] ?? null,
            'utm_source' => $row['utm_source'] ?? null,
            'utm_medium' => $row['utm_medium'] ?? null,
            'utm_campaign' => $row['utm_campaign'] ?? null,
            'utm_content' => $row['utm_content'] ?? null,
            'utm_term' => $row['utm_term'] ?? null,
            'fbclid' => $query['fbclid'] ?? null,
            'gclid' => $query['gclid'] ?? null,
            'ttclid' => $query['ttclid'] ?? null,
            'referrer' => $row['referrer'] ?? null,
            'landing_page' => $landing ? Str::limit(strtok($landing, '?') ?: $landing, 500, '') : null,
        ], fn ($v) => filled($v)) ?: null;
    }

    protected function fees(string $value): float
    {
        $sum = 0.0;
        foreach (preg_split('/\s*[|;]\s*|,\s*(?=[^=]+=)/', $value) ?: [] as $fee) {
            if (str_contains($fee, '=')) {
                $sum += (float) Str::afterLast($fee, '=');
            }
        }

        return round($sum, 2);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    protected function readCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        $header = fgetcsv($handle, escape: '');
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]); // BOM
        $rows = [];
        while (($data = fgetcsv($handle, escape: '')) !== false) {
            if ($data === [null]) {
                continue;
            }
            $rows[] = array_combine($header, array_pad(array_slice($data, 0, count($header)), count($header), ''));
        }
        fclose($handle);

        return $rows;
    }

    /** Stores text under "bn" when it contains Bangla, else under "en". */
    protected function translatable(?string $text): ?array
    {
        $text = trim((string) $text);
        if ($text === '') {
            return null;
        }

        return preg_match('/\p{Bengali}/u', strip_tags($text)) ? ['bn' => $text] : ['en' => $text];
    }

    /** WooCommerce exports line breaks as a literal "\n". */
    protected function html(string $value): string
    {
        return trim(str_replace(['\\r\\n', '\\n'], "\n", $value));
    }

    protected function splitList(string $value): array
    {
        return array_values(array_filter(array_map(
            fn ($v) => trim(str_replace('\\,', ',', $v)),
            preg_split('/(?<!\\\\),/', $value) ?: []
        ), fn ($v) => $v !== ''));
    }

    protected function normalize(string $value): string
    {
        $value = \Normalizer::normalize($value, \Normalizer::FORM_C) ?: $value;
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value)));
    }

    protected function guessType(string $name): string
    {
        return preg_match('/course|masterclass|কোর্স|মাস্টারক্লাস|ওয়ার্কশপ|workshop/iu', $name) ? 'course' : 'download';
    }

    protected function decimal(string $value): ?float
    {
        $value = trim($value);

        return $value === '' ? null : round((float) $value, 2);
    }

    protected function positiveInt(string $value): ?int
    {
        $value = (int) trim($value);

        return $value > 0 ? $value : null;
    }

    protected function date(string $value): ?CarbonImmutable
    {
        $value = trim($value);

        return $value === '' ? null : CarbonImmutable::parse($value, config('app.timezone'));
    }

    /** GMT date-time from the export, in the app's timezone (the database stores local time). */
    protected function gmt(string $value): ?CarbonImmutable
    {
        $value = trim($value);
        if ($value === '' || str_starts_with($value, '0000')) {
            return null;
        }

        return CarbonImmutable::parse($value, 'UTC')->setTimezone(config('app.timezone'));
    }

    protected function expandHome(string $path): string
    {
        return str_starts_with($path, '~/') ? rtrim((string) getenv('HOME'), '/').substr($path, 1) : $path;
    }

    protected function printReport(): void
    {
        $this->newLine();
        $this->table(['What', 'Count'], collect($this->report)->map(fn ($v, $k) => [str_replace('_', ' ', $k), $v])->values()->all());
        if ($this->statusCounts) {
            ksort($this->statusCounts);
            $this->table(['Order status', 'Orders'], collect($this->statusCounts)->map(fn ($v, $k) => [$k, $v])->values()->all());
        }
        if ($this->unmatchedNames) {
            $this->warn('Order lines whose product is no longer in the catalog (created as hidden drafts):');
            foreach ($this->unmatchedNames as $name) {
                $this->line('  - '.$name);
            }
        }
    }
}

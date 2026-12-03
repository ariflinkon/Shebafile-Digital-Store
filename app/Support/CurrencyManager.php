<?php

namespace App\Support;

use App\Models\Currency;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Display currencies. Every amount in the database is in BDT (the base); this
 * class converts BDT to the visitor's currency with the admin-set rate and
 * formats it (৳১,২৫,০০০ on the Bangla site, $1,025.50 for USD).
 *
 * Payments are always charged in BDT through EPS. A product can still carry a
 * fixed USD price later; this class only does display conversion.
 */
class CurrencyManager
{
    public const CACHE_KEY = 'shebafile.currencies';

    protected ?array $currencies = null;

    /** @return array<string, array{code:string,symbol:string,symbol_position:string,rate:float,decimals:int,is_base:bool,name:array}> */
    public function all(): array
    {
        if ($this->currencies !== null) {
            return $this->currencies;
        }

        try {
            $rows = Cache::rememberForever(self::CACHE_KEY, function () {
                if (! Schema::hasTable('currencies')) {
                    return [];
                }

                return Currency::query()->where('is_active', true)->orderBy('sort')->get()
                    ->mapWithKeys(fn (Currency $c) => [$c->code => [
                        'code' => $c->code,
                        'name' => (array) $c->name,
                        'symbol' => $c->symbol,
                        'symbol_position' => $c->symbol_position,
                        'rate' => (float) $c->rate,
                        'decimals' => (int) $c->decimals,
                        'is_base' => (bool) $c->is_base,
                    ]])->all();
            });
        } catch (Throwable) {
            $rows = [];
        }

        // Always have the base currency, even before the table is seeded.
        $base = config('shebafile.base_currency', 'BDT');
        $rows[$base] ??= [
            'code' => $base, 'name' => ['bn' => 'বাংলাদেশি টাকা', 'en' => 'Bangladeshi Taka'],
            'symbol' => '৳', 'symbol_position' => 'before', 'rate' => 1.0, 'decimals' => 2, 'is_base' => true,
        ];

        return $this->currencies = $rows;
    }

    public function activeCodes(): array
    {
        return array_keys($this->all());
    }

    public function baseCode(): string
    {
        return config('shebafile.base_currency', 'BDT');
    }

    public function current(): string
    {
        return app(VisitorContext::class)->currency ?: $this->baseCode();
    }

    public function get(string $code): ?array
    {
        return $this->all()[strtoupper($code)] ?? null;
    }

    /** Converts an amount in BDT into $to (default: the visitor's currency). */
    public function convert(float|int|string|null $amountBdt, ?string $to = null): float
    {
        $to ??= $this->current();
        $currency = $this->get($to);
        $amount = (float) $amountBdt;

        if (! $currency || $currency['is_base'] || $currency['rate'] <= 0) {
            return $amount;
        }

        return round($amount / $currency['rate'], $currency['decimals']);
    }

    /** Converts from the base (BDT) into the visitor's currency and formats it. */
    public function display(float|int|string|null $amountBdt, ?string $to = null): string
    {
        $to ??= $this->current();

        return $this->format($this->convert($amountBdt, $to), $to);
    }

    /** Formats an amount that is already in $code. */
    public function format(float|int|string|null $amount, ?string $code = null, ?string $locale = null): string
    {
        $code = strtoupper($code ?? $this->baseCode());
        $currency = $this->get($code) ?? ['symbol' => $code.' ', 'symbol_position' => 'before', 'decimals' => 2];
        $amount = (float) $amount;
        $negative = $amount < 0;
        $amount = abs($amount);

        // Hide ".00" on whole amounts (৳৫০০ rather than ৳৫০০.০০)
        $decimals = fmod(round($amount, $currency['decimals']), 1.0) == 0.0 ? 0 : $currency['decimals'];
        $number = $code === 'BDT'
            ? self::southAsianGrouping($amount, $decimals)
            : number_format($amount, $decimals);

        $locale ??= app()->getLocale();
        if ($locale === 'bn' && setting('locale.bangla_digits', true)) {
            $number = bn_digits($number, force: true);
        }

        $formatted = $currency['symbol_position'] === 'after'
            ? $number.' '.$currency['symbol']
            : $currency['symbol'].$number;

        return ($negative ? '-' : '').$formatted;
    }

    /** 1250000.5 → "12,50,000.50" (lakh/crore grouping used in Bangladesh). */
    public static function southAsianGrouping(float $amount, int $decimals = 0): string
    {
        $fixed = number_format($amount, $decimals, '.', '');
        [$int, $frac] = array_pad(explode('.', $fixed), 2, null);

        $last3 = substr($int, -3);
        $rest = substr($int, 0, -3);
        $grouped = $rest !== '' ? preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last3 : $last3;

        return $frac !== null ? $grouped.'.'.$frac : $grouped;
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->currencies = null;
    }
}

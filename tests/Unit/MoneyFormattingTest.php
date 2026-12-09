<?php

namespace Tests\Unit;

use App\Models\Currency;
use App\Support\CurrencyManager;
use Tests\TestCase;

class MoneyFormattingTest extends TestCase
{
    public function test_south_asian_grouping(): void
    {
        $this->assertSame('12,50,000', CurrencyManager::southAsianGrouping(1250000));
        $this->assertSame('1,25,00,000.50', CurrencyManager::southAsianGrouping(12500000.5, 2));
        $this->assertSame('999', CurrencyManager::southAsianGrouping(999));
    }

    public function test_bdt_formatting_in_bangla_and_english(): void
    {
        $money = app(CurrencyManager::class);

        app()->setLocale('bn');
        $this->assertSame('৳১২,৫০,০০০', $money->format(1250000, 'BDT'));
        $this->assertSame('৳৯৯.৫০', $money->format(99.5, 'BDT'));

        app()->setLocale('en');
        $this->assertSame('৳12,50,000', $money->format(1250000, 'BDT'));
    }

    public function test_conversion_to_usd_uses_admin_rate(): void
    {
        app()->setLocale('en');
        $money = app(CurrencyManager::class);

        $this->assertSame(10.0, $money->convert(1220, 'USD'));
        $this->assertSame('$10', $money->display(1220, 'USD'));
        $this->assertSame('$1,000.50', $money->format(1000.5, 'USD'));
    }

    public function test_rate_change_is_picked_up_immediately(): void
    {
        Currency::where('code', 'USD')->first()->update(['rate' => 100]);

        $this->assertSame(12.2, app(CurrencyManager::class)->convert(1220, 'USD'));
    }
}

<?php

namespace Database\Seeders;

use App\Models\Currency;
use Illuminate\Database\Seeder;

class CurrencySeeder extends Seeder
{
    public function run(): void
    {
        Currency::query()->firstOrCreate(['code' => 'BDT'], [
            'name' => ['bn' => 'বাংলাদেশি টাকা', 'en' => 'Bangladeshi Taka'],
            'symbol' => '৳', 'symbol_position' => 'before', 'rate' => 1, 'decimals' => 2,
            'is_base' => true, 'is_active' => true, 'sort' => 0,
        ]);

        // Starting rate only: set the real rate in Admin → Settings → Currencies.
        Currency::query()->firstOrCreate(['code' => 'USD'], [
            'name' => ['bn' => 'মার্কিন ডলার', 'en' => 'US Dollar'],
            'symbol' => '$', 'symbol_position' => 'before', 'rate' => 122, 'decimals' => 2,
            'is_base' => false, 'is_active' => true, 'sort' => 1,
        ]);
    }
}

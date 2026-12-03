<?php

namespace App\Models;

use App\Support\CurrencyManager;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Currency extends Model
{
    use LogsActivity;

    protected $fillable = ['code', 'name', 'symbol', 'symbol_position', 'rate', 'decimals', 'is_base', 'is_active', 'sort'];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'rate' => 'decimal:6',
            'decimals' => 'integer',
            'is_base' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Currency $currency) {
            $currency->code = strtoupper($currency->code);
            if ($currency->is_base) {
                $currency->rate = 1;
                $currency->is_active = true;
            }
        });

        static::saved(fn () => app(CurrencyManager::class)->flush());
        static::deleted(fn () => app(CurrencyManager::class)->flush());
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['code', 'rate', 'is_active'])->logOnlyDirty()->useLogName('settings');
    }
}

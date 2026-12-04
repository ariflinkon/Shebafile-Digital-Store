<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Views and add-to-carts of one product on one day. Written after the response is sent, so pages never wait for it. */
class ProductDailyStat extends Model
{
    use MassPrunable;

    public $timestamps = false;

    protected $fillable = ['product_id', 'date', 'views', 'carts'];

    protected function casts(): array
    {
        return ['views' => 'integer', 'carts' => 'integer'];
    }

    /** Kept two years. */
    public function prunable(): Builder
    {
        return static::query()->where('date', '<', today()->subYears(2)->toDateString());
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Count a product page view (bots and staff previews are not counted). */
    public static function view(Product|int $product): void
    {
        static::bump($product, 'views');
    }

    public static function cart(Product|int $product): void
    {
        static::bump($product, 'carts');
    }

    protected static function bump(Product|int $product, string $column): void
    {
        if (visitor()->isBot || auth('admin')->check()) {
            return;
        }
        $id = $product instanceof Product ? $product->getKey() : $product;
        $date = today()->toDateString();

        \Illuminate\Support\defer(function () use ($id, $date, $column) {
            try {
                DB::table('product_daily_stats')->upsert(
                    [['product_id' => $id, 'date' => $date, 'views' => $column === 'views' ? 1 : 0, 'carts' => $column === 'carts' ? 1 : 0]],
                    ['product_id', 'date'],
                    [$column => DB::raw($column.' + 1')],
                );
            } catch (Throwable $e) {
                report($e);
            }
        });
    }
}

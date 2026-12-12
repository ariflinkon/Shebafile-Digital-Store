<?php

use App\Models\Product;
use App\Support\Slug;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Product URLs are English only: products whose slug has Bangla (or anything outside a-z, 0-9, -) get one made
// from the English name, or a transliteration of the old slug when there is no English name.
return new class extends Migration
{
    public function up(): void
    {
        Product::withTrashed()->get(['id', 'slug', 'name'])->each(function (Product $product) {
            if (Slug::isAscii($product->slug)) {
                return;
            }
            $english = data_get($product->name, 'en');
            $source = filled($english) ? $english : ((string) $product->slug ?: Slug::source($product->name));
            DB::table('products')->where('id', $product->id)->update(['slug' => Slug::uniqueAtRoot((string) $source, $product, ascii: true)]);
        });
    }

    public function down(): void {}
};

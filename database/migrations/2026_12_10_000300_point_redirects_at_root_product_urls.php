<?php

use App\Models\Product;
use App\Support\Slug;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Product pages moved from /product/{slug} to /{slug}: saved redirects that point at the old form go straight to the new one.
return new class extends Migration
{
    public function up(): void
    {
        // A product whose slug is a store route (shop, cart …) or a page slug could not be reached at /{slug}: give it a free one.
        Product::withTrashed()->get(['id', 'slug', 'name'])->each(function ($product) {
            if (Slug::takenAtRoot((string) $product->slug, $product) && ! Product::withTrashed()->whereKeyNot($product->id)->where('slug', $product->slug)->exists()) {
                $new = Slug::uniqueAtRoot($product->slug.'-product', $product);
                DB::table('products')->where('id', $product->id)->update(['slug' => $new]);
            }
        });

        DB::table('redirects')->where('to_url', 'like', '/product/%')->whereRaw("to_url not like '/product/%/%'")
            ->orderBy('id')->each(function ($row) {
                DB::table('redirects')->where('id', $row->id)->update(['to_url' => '/'.substr($row->to_url, strlen('/product/'))]);
            });
    }

    public function down(): void {}
};

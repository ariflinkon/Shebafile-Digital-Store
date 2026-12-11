<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Own offer line per linked product, e.g. "Buy together and save ৳100" ({"bn": …, "en": …}). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_relations', function (Blueprint $table) {
            $table->json('offer_text')->nullable()->after('special_price');
        });
    }

    public function down(): void
    {
        Schema::table('product_relations', fn (Blueprint $table) => $table->dropColumn('offer_text'));
    }
};

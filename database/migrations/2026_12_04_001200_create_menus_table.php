<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Header / footer menus edited in Admin → Content → Menus (links to pages, categories, products or any URL). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menus', function (Blueprint $table) {
            $table->id();
            $table->string('location', 40)->unique();   // header | footer_1 | footer_2 | footer_3 | footer_bottom | mobile
            $table->json('title')->nullable();          // {bn, en}: footer column heading
            $table->json('items');                      // [{label:{bn,en}, type, target, url, new_tab, icon, badge, children:[…]}]
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menus');
    }
};

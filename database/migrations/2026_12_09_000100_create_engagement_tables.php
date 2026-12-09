<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Waitlists for coming-soon products, and admin-managed popups / announcement bars. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('waitlist_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email');
            $table->string('name', 120)->nullable();
            $table->string('locale', 5)->nullable();
            $table->timestamp('notified_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['product_id', 'email']);
        });

        Schema::create('popups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(false)->index();
            $table->string('kind', 20)->default('modal');        // modal | slide_in | bar
            $table->string('trigger', 20)->default('delay');     // delay | scroll | exit | immediate
            $table->unsignedInteger('trigger_value')->default(5); // seconds or scroll %
            $table->json('title')->nullable();
            $table->json('body')->nullable();
            $table->string('image')->nullable();
            $table->json('button_label')->nullable();
            $table->string('button_url', 500)->nullable();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('collect_email')->default(false);    // newsletter sign-up form in the popup
            $table->json('pages')->nullable();                   // ['all'] or page kinds / path patterns
            $table->json('exclude_paths')->nullable();
            $table->string('audience', 20)->default('all');      // all | guests | customers | new_visitors
            $table->string('devices', 20)->default('all');       // all | mobile | desktop
            $table->unsignedSmallInteger('frequency_days')->default(7); // 0 = every visit
            $table->unsignedSmallInteger('priority')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('signups')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('popups');
        Schema::dropIfExists('waitlist_entries');
    }
};

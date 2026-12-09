<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A coupon marked auto_apply works without a code: the best matching one is taken off in the cart.
        Schema::table('coupons', function (Blueprint $table) {
            $table->boolean('auto_apply')->default(false)->after('is_active')->index();
        });

        // Words of the store's own e-mails, edited in the admin. Empty fields keep the built-in text.
        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->json('subject')->nullable();
            $table->json('greeting')->nullable();
            $table->json('intro')->nullable();
            $table->json('outro')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('to', 191)->index();
            $table->string('subject', 255)->nullable();
            $table->string('type', 80)->nullable();     // notification / mailable class short name
            $table->string('mailer', 40)->nullable();
            $table->string('status', 20)->default('sent'); // sent | failed
            $table->text('error')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('email_templates');
        Schema::table('coupons', fn (Blueprint $table) => $table->dropColumn('auto_apply'));
    }
};

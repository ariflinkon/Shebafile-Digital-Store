<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            // Nullable: accounts created through Google/Facebook or guest checkout have no password until the customer sets one.
            $table->string('password')->nullable();
            $table->string('phone', 32)->nullable()->index();
            $table->string('avatar')->nullable();
            $table->string('status', 20)->default('active')->index(); // active | suspended
            $table->string('locale', 5)->nullable();   // preferred language (bn/en); null = decide by geo
            $table->string('admin_locale', 5)->nullable(); // staff only: admin panel language; null = admin default (English)
            $table->string('currency', 3)->nullable(); // preferred display currency; null = decide by geo
            $table->string('country', 2)->nullable();
            $table->boolean('email_marketing_consent')->default(false);
            $table->timestamp('email_marketing_consent_at')->nullable();
            $table->boolean('phone_marketing_consent')->default(false);
            $table->timestamp('phone_marketing_consent_at')->nullable();
            $table->string('source', 30)->nullable(); // register | google | facebook | guest_checkout | admin | lead_magnet
            // Admin two-factor (Filament multi-factor authentication)
            $table->text('app_authentication_secret')->nullable();
            $table->text('app_authentication_recovery_codes')->nullable();
            $table->boolean('has_email_authentication')->default(false);
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};

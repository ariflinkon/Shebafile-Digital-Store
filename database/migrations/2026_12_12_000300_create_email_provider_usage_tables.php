<?php

use App\Support\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// E-mail API providers: sent / failed per provider per day, and the unique recipients each provider has seen
// (free plans limit daily, monthly and contact counts; the store fails over to the next provider at a limit).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_provider_usage', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);
            $table->date('date');
            $table->unsignedInteger('sent')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->unique(['provider', 'date']);
        });

        Schema::create('email_provider_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);
            $table->char('email_hash', 64);
            $table->timestamp('created_at')->nullable();
            $table->unique(['provider', 'email_hash']);
        });

        // Brevo / SendLayer as the main service become "API providers with failover" (Brevo first).
        $row = DB::table('settings')->where('key', 'mail')->first();
        if ($row) {
            $mail = json_decode((string) $row->value, true) ?: [];
            foreach (['driver', 'marketing_driver'] as $key) {
                if (in_array($mail[$key] ?? null, ['brevo', 'sendlayer'], true)) {
                    $mail[$key] = 'providers';
                }
            }
            unset($mail['sendlayer_key']);
            DB::table('settings')->where('key', 'mail')->update(['value' => json_encode($mail)]);
            Cache::forget(Settings::CACHE_KEY);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('email_provider_contacts');
        Schema::dropIfExists('email_provider_usage');
    }
};

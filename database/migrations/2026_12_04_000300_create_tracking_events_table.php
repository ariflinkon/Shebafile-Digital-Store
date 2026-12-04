<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Server-side pixel events (Facebook CAPI, GA4, TikTok) and their answers, for debugging. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tracking_events', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 12);              // facebook | google | tiktok
            $table->string('event', 40)->index();
            $table->string('event_id', 80)->index();     // shared with the browser pixel for deduplication
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 10)->index();       // sent | failed
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->json('payload')->nullable();
            $table->json('response')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracking_events');
    }
};

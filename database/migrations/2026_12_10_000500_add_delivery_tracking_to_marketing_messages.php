<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Channel reports: when a message reached the phone / mail server, and the short links in SMS and WhatsApp texts.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketing_messages', function (Blueprint $table) {
            $table->timestamp('delivered_at')->nullable()->after('sent_at');
            $table->json('links')->nullable()->after('clicks');
            $table->index(['channel', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('marketing_messages', function (Blueprint $table) {
            $table->dropIndex(['channel', 'created_at']);
            $table->dropColumn(['delivered_at', 'links']);
        });
    }
};

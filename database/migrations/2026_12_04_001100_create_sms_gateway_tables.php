<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Own SMS / WhatsApp gateway (no third-party provider): the site queues messages, the owner's Android phone (SIM) and
 * the built-in WhatsApp server fetch, send and report them (docs/sms-gateway-api.md, docs/whatsapp-gateway-api.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_devices', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('channel', 10)->default('sms');              // sms (Android phone) | whatsapp (server)
            $table->boolean('runs_here')->default(false);               // WhatsApp: built-in server on this hosting
            $table->string('token_hash', 64)->nullable()->unique();    // sha256 of the device token
            $table->string('pairing_code_hash', 64)->nullable()->index();
            $table->timestamp('pairing_expires_at')->nullable();
            $table->string('phone_number', 30)->nullable();
            $table->string('operator', 40)->nullable();
            $table->unsignedTinyInteger('sim_slot')->nullable();
            $table->string('app_version', 20)->nullable();
            $table->string('device_model', 80)->nullable();
            $table->unsignedTinyInteger('battery')->nullable();
            $table->boolean('charging')->nullable();
            $table->string('network', 20)->nullable();
            $table->unsignedSmallInteger('per_minute')->default(6);
            $table->unsignedInteger('per_day')->default(200);
            $table->boolean('allow_marketing')->default(true);
            $table->boolean('is_active')->default(true);
            // WhatsApp link state (QR / pairing code / linked) shown in the admin.
            $table->string('link_state', 20)->nullable();
            $table->text('link_qr')->nullable();
            $table->string('link_code', 16)->nullable();
            $table->string('link_phone', 30)->nullable();
            $table->string('link_command', 20)->nullable();
            $table->string('link_error')->nullable();
            $table->timestamp('link_requested_at')->nullable();
            $table->timestamp('link_updated_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->timestamps();
        });

        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 36)->unique();
            $table->string('channel', 10)->default('sms');
            $table->string('to', 20)->index();
            $table->text('body');
            $table->string('purpose', 20)->default('marketing')->index();     // marketing | transactional (never sign-in codes)
            $table->unsignedTinyInteger('priority')->default(9);               // lower goes first
            $table->string('status', 20)->default('queued');                   // queued | sending | sent | delivered | failed | cancelled
            $table->foreignId('sms_device_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->nullableMorphs('related');                                 // e.g. the marketing message it carries
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('parts')->nullable();
            $table->timestamp('send_after')->nullable();
            $table->boolean('skip_quiet_hours')->default(false);
            $table->timestamp('expires_at')->nullable();
            $table->string('claim_token', 32)->nullable()->index();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();                          // WhatsApp blue ticks
            $table->timestamp('purchased_at')->nullable();                     // buyer paid within 7 days
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('error')->nullable();
            $table->timestamps();
            $table->index(['channel', 'status', 'priority', 'id']);
            $table->index(['channel', 'created_at']);
        });

        Schema::create('sms_inbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sms_device_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from', 20)->index();
            $table->text('body');
            $table->timestamp('received_at')->nullable();
            $table->string('action', 30)->nullable(); // unsubscribed | resubscribed
            $table->timestamps();
        });

        Schema::create('sms_optouts', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20)->unique();
            $table->string('source', 30)->default('reply');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_optouts');
        Schema::dropIfExists('sms_inbox');
        Schema::dropIfExists('sms_messages');
        Schema::dropIfExists('sms_devices');
    }
};

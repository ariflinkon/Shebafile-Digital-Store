<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marketing: templates, segments, campaigns, automations, every message sent
 * (with open/click tracking), and abandoned carts. SMS and WhatsApp are used
 * for marketing only, never for product delivery.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('channel', 10)->index();          // email | sms | whatsapp
            $table->json('subject')->nullable();            // e-mail subject {bn, en}
            $table->json('body');                           // {bn, en} with {variables}
            $table->string('wa_template', 120)->nullable(); // approved WhatsApp template name
            $table->string('wa_language', 10)->nullable();  // bn | en_US …
            $table->json('wa_variables')->nullable();       // ["name", "coupon"] → {{1}}, {{2}}
            $table->timestamps();
        });

        Schema::create('segments', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('description')->nullable();
            $table->json('rules')->nullable();
            $table->string('match', 3)->default('all');     // all | any
            $table->timestamps();
        });

        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('channel', 10);
            $table->foreignId('template_id')->constrained('message_templates')->restrictOnDelete();
            $table->foreignId('segment_id')->nullable()->constrained()->nullOnDelete(); // null = everyone who agreed
            $table->string('status', 12)->default('draft')->index(); // draft | scheduled | sending | sent | cancelled
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->string('utm_campaign', 80)->nullable();
            $table->string('coupon_code', 40)->nullable();
            $table->unsignedInteger('recipients_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('automations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // cart_abandoned | payment_pending | order_paid | access_expiring | win_back
            $table->string('trigger', 20)->index();
            $table->unsignedInteger('delay_minutes')->default(60);
            $table->string('channel', 10);
            $table->foreignId('template_id')->constrained('message_templates')->restrictOnDelete();
            $table->json('conditions')->nullable();         // product_ids, min_total
            $table->string('coupon_code', 40)->nullable();
            $table->boolean('require_consent')->default(true);
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        Schema::create('abandoned_carts', function (Blueprint $table) {
            $table->id();
            $table->string('token', 40)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email')->nullable()->index();
            $table->string('phone', 32)->nullable();
            $table->string('name')->nullable();
            $table->json('lines');                          // [{product_id, quantity}]
            $table->decimal('value', 12, 2)->default(0);
            $table->string('locale', 5)->nullable();
            $table->boolean('marketing_consent')->default(false);
            $table->foreignId('recovered_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->timestamp('recovered_at')->nullable();
            $table->timestamps();
            $table->index(['recovered_at', 'updated_at']);
        });

        Schema::create('marketing_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('automation_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->nullableMorphs('subject');               // order, abandoned cart, entitlement, user
            $table->string('channel', 10);
            $table->string('recipient');
            $table->string('subject_line')->nullable();
            $table->string('status', 10)->default('queued')->index(); // queued | sent | failed | skipped
            $table->string('provider_id')->nullable();
            $table->string('error', 500)->nullable();
            $table->string('token', 32)->unique();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('clicked_at')->nullable();
            $table->unsignedInteger('clicks')->default(0);
            $table->timestamps();
            $table->unique(['automation_id', 'subject_type', 'subject_id', 'channel'], 'marketing_messages_automation_once');
            $table->index(['campaign_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_messages');
        Schema::dropIfExists('abandoned_carts');
        Schema::dropIfExists('automations');
        Schema::dropIfExists('campaigns');
        Schema::dropIfExists('segments');
        Schema::dropIfExists('message_templates');
    }
};

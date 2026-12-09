<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Affiliate program (links + coupons, commissions, payouts) and gift cards. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('code', 40)->unique();              // ?ref=CODE
            $table->string('status', 20)->default('pending')->index(); // pending | active | suspended | rejected
            $table->decimal('commission_rate', 5, 2)->nullable(); // % of the order total; null = default from settings
            $table->string('payout_method', 20)->nullable();   // bkash | nagad | rocket | bank
            $table->text('payout_details')->nullable();         // encrypted: account number, name, bank...
            $table->string('website')->nullable();
            $table->text('promotion_plan')->nullable();         // "how will you promote us?" from the application
            $table->text('admin_note')->nullable();
            $table->unsignedInteger('clicks')->default(0);
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('affiliate_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('base_amount', 12, 2)->default(0);  // order amount the rate applies to
            $table->decimal('rate', 5, 2)->default(0);
            $table->decimal('amount', 12, 2);                   // negative = clawback of a refunded, already-paid commission
            $table->string('status', 20)->default('pending')->index(); // pending | approved | paid | rejected
            $table->string('source', 20)->default('link');      // link | coupon | manual | clawback
            $table->foreignId('payout_id')->nullable();
            $table->string('note')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index(['affiliate_id', 'status']);
        });

        Schema::create('affiliate_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method', 20)->nullable();
            $table->text('details')->nullable();                // encrypted snapshot of where it was sent
            $table->string('reference')->nullable();            // bKash TrxID, bank reference
            $table->string('status', 20)->default('requested')->index(); // requested | paid | cancelled
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::table('coupons', function (Blueprint $table) {
            $table->foreignId('affiliate_id')->nullable()->constrained()->nullOnDelete(); // sales with this coupon credit the affiliate
        });

        Schema::create('gift_cards', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->decimal('initial_value', 12, 2);
            $table->decimal('balance', 12, 2);
            $table->string('status', 20)->default('active')->index(); // active | disabled
            $table->timestamp('expires_at')->nullable();
            $table->string('recipient_name')->nullable();
            $table->string('recipient_email')->nullable()->index();
            $table->string('sender_name')->nullable();
            $table->text('message')->nullable();
            $table->foreignId('purchaser_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();   // the order that bought it
            $table->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('locale', 5)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('gift_card_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gift_card_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 12, 2); // negative = spent, positive = returned (cancelled / refunded order) or topped up
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // staff who adjusted it
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('gift_card_total', 12, 2)->default(0)->after('discount_total'); // paid with gift cards
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('gift_card_total'));
        Schema::dropIfExists('gift_card_transactions');
        Schema::dropIfExists('gift_cards');
        Schema::table('coupons', function (Blueprint $table) {
            $table->dropConstrainedForeignId('affiliate_id');
        });
        Schema::dropIfExists('affiliate_payouts');
        Schema::dropIfExists('affiliate_commissions');
        Schema::dropIfExists('affiliates');
    }
};

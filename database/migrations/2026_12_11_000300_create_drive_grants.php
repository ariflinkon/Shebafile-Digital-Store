<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Private Google Drive delivery: the file stays private and each buyer's e-mail is given view access after payment.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_files', function (Blueprint $table) {
            $table->boolean('drive_private')->default(false)->after('external_url');
        });
        Schema::create('drive_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entitlement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_file_id')->constrained()->cascadeOnDelete();
            $table->string('email', 191);
            $table->string('drive_id', 120);
            $table->string('permission_id', 120)->nullable();
            $table->string('status', 12)->default('pending'); // pending, granted, failed, revoked
            $table->string('error', 500)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamps();
            $table->unique(['entitlement_id', 'product_file_id']);
            $table->index(['status', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drive_grants');
        Schema::table('product_files', fn (Blueprint $table) => $table->dropColumn('drive_private'));
    }
};

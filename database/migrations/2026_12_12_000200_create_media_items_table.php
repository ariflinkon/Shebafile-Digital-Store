<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Media library: every file on the public uploads disk (public/uploads). Paid product files stay on the private disk.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_items', function (Blueprint $table) {
            $table->id();
            $table->string('disk', 32)->default('uploads');
            $table->string('path', 500);
            $table->string('name', 255);
            $table->string('mime', 120)->nullable();
            $table->string('extension', 20)->nullable();
            $table->string('type', 20)->default('other')->index(); // image, document, archive, other
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('alt', 255)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['disk', 'path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_items');
    }
};

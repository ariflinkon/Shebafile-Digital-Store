<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Courses: a product of type "course" has sections and lessons. Buying it
 * (an active entitlement) is the enrollment. Progress, drip and certificates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('certificate_enabled')->default(true)->after('license_validity_days');
        });

        Schema::create('course_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->json('title');
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('course_lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('course_sections')->nullOnDelete();
            $table->json('title');
            $table->string('type', 10)->default('video');          // video | text | file
            $table->json('content')->nullable();                   // lesson notes (bn/en rich text)
            $table->string('video_provider', 10)->nullable();      // youtube | vimeo | bunny | upload
            $table->string('video_ref', 2048)->nullable();         // id / URL for embeds, private path for uploads
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->foreignId('product_file_id')->nullable()->constrained()->nullOnDelete(); // downloadable resource
            $table->boolean('is_preview')->default(false);         // free preview without buying
            $table->unsignedInteger('drip_days')->nullable();      // opens N days after enrolment
            $table->boolean('is_published')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['product_id', 'is_published', 'sort']);
        });

        Schema::create('lesson_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_id')->constrained('course_lessons')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('last_viewed_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'lesson_id']);
            $table->index(['user_id', 'product_id']);
        });

        Schema::create('course_certificates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('student_name');
            $table->json('course_name');
            $table->timestamp('issued_at');
            $table->timestamps();
            $table->unique(['user_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_certificates');
        Schema::dropIfExists('lesson_progress');
        Schema::dropIfExists('course_lessons');
        Schema::dropIfExists('course_sections');
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('certificate_enabled');
        });
    }
};

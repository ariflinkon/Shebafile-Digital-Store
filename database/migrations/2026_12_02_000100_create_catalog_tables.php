<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product catalog. Translatable text is stored as JSON {"bn": "...", "en": "..."}.
 * All prices are in BDT (the base currency).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->json('name');
            $table->string('slug')->unique();
            $table->json('description')->nullable();
            $table->string('image')->nullable();
            $table->string('icon')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->json('seo')->nullable();
            $table->timestamps();
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->json('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            // download | course | software | bundle | external_link | lead_magnet | membership
            $table->string('type', 20)->default('download')->index();
            // draft | published | scheduled | private (private = not listed, still sellable by direct link)
            $table->string('status', 20)->default('draft')->index();
            // catalog_search | catalog | search | hidden
            $table->string('visibility', 20)->default('catalog_search');
            $table->json('name');
            $table->string('slug')->unique();
            $table->string('sku', 64)->nullable()->unique();
            $table->json('short_description')->nullable();
            $table->json('description')->nullable();

            // Pricing (BDT). One-time purchases only.
            $table->decimal('regular_price', 12, 2)->default(0);
            $table->decimal('sale_price', 12, 2)->nullable();
            $table->timestamp('sale_starts_at')->nullable();
            $table->timestamp('sale_ends_at')->nullable();
            $table->decimal('usd_price', 12, 2)->nullable(); // optional fixed USD price instead of conversion
            $table->boolean('is_featured')->default(false)->index();

            // Availability
            $table->boolean('is_preorder')->default(false);   // coming soon / pre-order
            $table->timestamp('available_at')->nullable();
            $table->boolean('waitlist_enabled')->default(false);
            $table->boolean('sold_individually')->default(true);

            // Access & delivery
            $table->string('access_type', 10)->default('lifetime'); // lifetime | limited
            $table->unsignedInteger('access_days')->nullable();
            $table->integer('download_limit')->nullable();        // null = unlimited
            $table->integer('download_expiry_days')->nullable();  // null = never
            $table->json('purchase_note')->nullable();           // shown on thank-you page + delivery e-mail
            $table->json('external_delivery')->nullable();        // [{label, url}] e.g. Google Drive links

            // Media & previews
            $table->string('thumbnail')->nullable();
            $table->json('gallery')->nullable();
            $table->string('demo_video_url')->nullable();
            $table->string('live_preview_url')->nullable();
            $table->string('sample_file')->nullable();

            $table->boolean('allow_reviews')->default(true);
            $table->unsignedInteger('sales_count')->default(0);
            $table->decimal('rating_avg', 3, 2)->default(0);
            $table->unsignedInteger('rating_count')->default(0);

            $table->json('attributes')->nullable();   // custom fields shown on the page (pages, format, duration...)
            $table->json('seo')->nullable();          // title, description, og_image, canonical, noindex
            $table->json('tracking')->nullable();     // per-product pixel ids / head & body scripts
            $table->json('meta')->nullable();         // anything else (import data, flags)

            $table->unsignedInteger('sort')->default(0);
            $table->timestamp('published_at')->nullable()->index();
            $table->string('source', 20)->default('admin'); // admin | import
            $table->unsignedBigInteger('legacy_id')->nullable()->unique(); // WooCommerce product id
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('category_product', function (Blueprint $table) {
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->primary(['category_id', 'product_id']);
        });

        Schema::create('product_tag', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->primary(['product_id', 'tag_id']);
        });

        // Variable products: versions / license tiers (e.g. Single site, 5 sites, Unlimited).
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->json('name');
            $table->string('sku', 64)->nullable()->unique();
            $table->decimal('regular_price', 12, 2);
            $table->decimal('sale_price', 12, 2)->nullable();
            $table->unsignedInteger('activation_limit')->nullable(); // license: max domains/devices
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        // Deliverable files and their versions (new version → buyers get an update e-mail).
        Schema::create('product_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('name');
            $table->string('version', 30)->nullable();
            $table->string('disk', 20)->nullable();   // local | r2 | s3 ; null for external links
            $table->string('path')->nullable();
            $table->string('external_url', 2048)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('mime', 120)->nullable();
            $table->string('checksum', 64)->nullable();
            $table->json('changelog')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamp('released_at')->nullable();
            $table->string('legacy_id', 64)->nullable()->index(); // WooCommerce download id
            $table->timestamps();
        });

        // Bundle / combo contents.
        Schema::create('bundle_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bundle_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->unsignedInteger('sort')->default(0);
            $table->unique(['bundle_id', 'product_id']);
        });

        // related | upsell | cross_sell | frequently_bought | downsell | order_bump
        Schema::create('product_relations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('related_product_id')->constrained('products')->cascadeOnDelete();
            $table->string('type', 20);
            $table->decimal('special_price', 12, 2)->nullable(); // bump / upsell offer price
            $table->unsignedInteger('sort')->default(0);
            $table->unique(['product_id', 'related_product_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_relations');
        Schema::dropIfExists('bundle_items');
        Schema::dropIfExists('product_files');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('product_tag');
        Schema::dropIfExists('category_product');
        Schema::dropIfExists('products');
        Schema::dropIfExists('tags');
        Schema::dropIfExists('categories');
    }
};

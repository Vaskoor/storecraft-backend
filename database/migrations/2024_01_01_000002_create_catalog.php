<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('city');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('handle');
            $table->text('description')->nullable();
            $table->string('category')->nullable();
            $table->string('taxonomy_path')->nullable();
            $table->json('tags')->nullable();
            $table->string('vendor')->nullable();
            $table->string('sku')->nullable();
            $table->string('barcode')->nullable();
            $table->string('bin_name')->nullable();
            $table->decimal('price', 12, 2)->default(0);
            $table->decimal('compare_at_price', 12, 2)->nullable();
            $table->decimal('cost_per_item', 12, 2)->nullable();
            $table->boolean('charge_tax')->default(true);
            $table->boolean('continue_selling_when_out_of_stock')->default(false);
            $table->enum('status', ['active', 'draft', 'archived'])->default('active');
            $table->string('image')->nullable();
            $table->json('gallery_images')->nullable();
            $table->boolean('track_inventory')->default(true);
            $table->integer('committed')->default(0);
            $table->integer('incoming')->default(0);
            $table->json('options')->nullable();
            $table->json('seo')->nullable();
            $table->json('shipping')->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'handle']);
            $table->index(['store_id', 'status']);
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('product_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->json('options')->nullable();
            $table->string('sku')->nullable();
            $table->string('barcode')->nullable();
            $table->decimal('price', 12, 2)->default(0);
            $table->decimal('compare_at_price', 12, 2)->nullable();
            $table->decimal('cost_per_item', 12, 2)->nullable();
            $table->integer('available')->default(0);
            $table->string('image')->nullable();
            $table->timestamps();
        });

        Schema::create('inventory_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('product_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('location_id')->constrained();
            $table->integer('available')->default(0);
            $table->timestamps();
            $table->unique(['product_id', 'location_id']);
            $table->index(['store_id', 'location_id']);
        });

        Schema::create('inventory_adjustments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('product_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('location_id')->constrained();
            $table->integer('delta');
            $table->integer('new_available');
            $table->enum('reason', ['Correction', 'Restock', 'Damaged', 'Received', 'Order', 'Transfer']);
            $table->timestamps();
        });

        Schema::create('collections', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('handle');
            $table->text('description')->nullable();
            $table->string('image')->nullable();
            $table->string('seo_title')->nullable();
            $table->string('seo_description')->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'handle']);
        });

        Schema::create('collection_product', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('collection_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('product_id')->constrained()->cascadeOnDelete();
            $table->unique(['collection_id', 'product_id']);
        });

        Schema::create('inventory_saved_views', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('location_id')->nullable();
            $table->enum('health_filter', ['all', 'in_stock', 'low_stock', 'out_of_stock'])->default('all');
            $table->string('search')->nullable();
            $table->json('columns')->nullable();
            $table->boolean('locked')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_saved_views');
        Schema::dropIfExists('collection_product');
        Schema::dropIfExists('collections');
        Schema::dropIfExists('inventory_adjustments');
        Schema::dropIfExists('inventory_levels');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('products');
        Schema::dropIfExists('locations');
    }
};

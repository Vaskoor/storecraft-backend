<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('po_number');
            $table->string('supplier');
            $table->foreignUlid('destination_location_id')->constrained('locations');
            $table->enum('status', ['ordered', 'partial', 'received'])->default('ordered');
            $table->date('expected_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('sku')->nullable();
            $table->integer('ordered_qty')->default(0);
            $table->integer('received_qty')->default(0);
            $table->decimal('cost_per_unit', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('transfer_number');
            $table->foreignUlid('origin_location_id')->constrained('locations');
            $table->foreignUlid('destination_location_id')->constrained('locations');
            $table->enum('status', ['pending', 'received'])->default('pending');
            $table->timestamps();
        });

        Schema::create('stock_transfer_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('stock_transfer_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('sku')->nullable();
            $table->integer('quantity')->default(0);
            $table->timestamps();
        });

        Schema::create('campaigns', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('channel');
            $table->enum('status', ['active', 'paused', 'draft'])->default('draft');
            $table->decimal('budget', 14, 2)->default(0);
            $table->integer('sessions')->default(0);
            $table->integer('conversions')->default(0);
            $table->decimal('attributed_sales', 14, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('b2b_companies', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('contact_name')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('city')->nullable();
            $table->string('payment_terms')->default('Net 30');
            $table->decimal('catalog_discount_percent', 5, 2)->default(0);
            $table->boolean('tax_exempt')->default(false);
            $table->decimal('total_spent', 14, 2)->default(0);
            $table->integer('orders_count')->default(0);
            $table->timestamps();
        });

        Schema::create('agent_runs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('prompt');
            $table->text('reply')->nullable();
            $table->json('actions')->nullable();
            $table->enum('status', ['completed', 'failed', 'mocked'])->default('completed');
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_runs');
        Schema::dropIfExists('b2b_companies');
        Schema::dropIfExists('campaigns');
        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
    }
};

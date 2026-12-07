<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discounts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('code');
            $table->string('title')->nullable();
            $table->enum('type', ['percentage', 'fixed', 'free_shipping']);
            $table->decimal('value', 12, 2)->default(0);
            $table->decimal('min_subtotal', 12, 2)->default(0);
            $table->integer('usage_count')->default(0);
            $table->boolean('active')->default(true);
            $table->datetime('ends_at')->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'code']);
        });

        Schema::create('gift_cards', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('code')->unique();
            $table->string('last_four', 4);
            $table->decimal('initial_value', 12, 2);
            $table->decimal('balance', 12, 2);
            $table->string('customer_name')->nullable();
            $table->string('customer_email')->nullable();
            $table->boolean('active')->default(true);
            $table->date('expires_on')->nullable();
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone')->nullable();
            $table->string('city')->nullable();
            $table->string('country')->nullable();
            $table->integer('orders_count')->default(0);
            $table->decimal('total_spent', 14, 2)->default(0);
            $table->boolean('accepts_marketing')->default(false);
            $table->boolean('has_account')->default(false);
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['store_id', 'email']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('order_number');
            $table->string('customer_name');
            $table->string('customer_email');
            $table->enum('payment_status', ['paid', 'pending', 'refunded'])->default('pending');
            $table->string('payment_method')->nullable();
            $table->string('payment_reference')->nullable();
            $table->string('payment_provider_detail')->nullable();
            $table->enum('fulfillment_status', ['fulfilled', 'unfulfilled', 'partial'])->default('unfulfilled');
            $table->string('tracking_number')->nullable();
            $table->string('shipping_method')->nullable();
            $table->string('discount_code')->nullable();
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->text('note')->nullable();
            $table->boolean('customer_signed_in')->default(false);
            $table->decimal('total', 14, 2)->default(0);
            $table->string('shipping_city')->nullable();
            $table->string('shipping_address')->nullable();
            $table->datetime('placed_at')->nullable();
            $table->timestamps();
            $table->index(['store_id', 'order_number']);
            $table->index(['store_id', 'payment_status']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('order_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('variant_title')->nullable();
            $table->string('title');
            $table->string('sku')->nullable();
            $table->integer('quantity');
            $table->decimal('price', 12, 2);
            $table->boolean('charge_tax')->default(true);
            $table->timestamps();
            $table->index(['order_id']);
        });

        Schema::create('draft_orders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('draft_number');
            $table->string('customer_name');
            $table->string('customer_email');
            $table->string('shipping_city')->nullable();
            $table->enum('status', ['open', 'invoice_sent', 'completed'])->default('open');
            $table->decimal('total', 14, 2)->default(0);
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('draft_order_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('draft_order_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('variant_title')->nullable();
            $table->string('title');
            $table->string('sku')->nullable();
            $table->integer('quantity');
            $table->decimal('price', 12, 2);
            $table->boolean('charge_tax')->default(true);
            $table->timestamps();
        });

        Schema::create('abandoned_checkouts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('checkout_number');
            $table->string('customer_name');
            $table->string('customer_email');
            $table->enum('recovery_status', ['not_sent', 'sent', 'recovered'])->default('not_sent');
            $table->decimal('total', 14, 2)->default(0);
            $table->string('city')->nullable();
            $table->datetime('abandoned_at')->nullable();
            $table->timestamps();
        });

        Schema::create('abandoned_checkout_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('abandoned_checkout_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('sku')->nullable();
            $table->integer('quantity');
            $table->decimal('price', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('abandoned_checkout_items');
        Schema::dropIfExists('abandoned_checkouts');
        Schema::dropIfExists('draft_order_items');
        Schema::dropIfExists('draft_orders');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('gift_cards');
        Schema::dropIfExists('discounts');
    }
};

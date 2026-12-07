<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('store_domain')->nullable();
            $table->enum('storefront_visibility', ['public', 'private'])->default('public');
            $table->enum('currency', ['USD', 'NPR'])->default('USD');
            $table->enum('store_template', ['studio_decor', 'himalayan_artisan', 'fashion_boutique', 'blank_canvas'])->default('studio_decor');
            $table->decimal('free_shipping_threshold', 12, 2)->default(150);
            $table->json('seo_preferences')->nullable();
            $table->json('checkout_settings')->nullable();
            $table->timestamps();
        });

        Schema::create('store_user', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('role', ['owner', 'admin', 'staff', 'viewer'])->default('staff');
            $table->timestamps();
            $table->unique(['store_id', 'user_id']);
        });

        Schema::create('domains', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('domain');
            $table->enum('type', ['tenant', 'custom'])->default('custom');
            $table->enum('status', ['connected', 'verifying', 'dns_pending'])->default('dns_pending');
            $table->enum('ssl_status', ['active', 'provisioning'])->default('provisioning');
            $table->boolean('is_primary')->default(false);
            $table->boolean('redirect_to_primary')->default(true);
            $table->json('dns_records')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domains');
        Schema::dropIfExists('store_user');
        Schema::dropIfExists('stores');
    }
};

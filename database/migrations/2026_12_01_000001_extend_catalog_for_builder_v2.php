<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Builder v2: product enrichment (multi-category, swatches, attributes,
 * warnings, size chart, try-on) + per-variant SEO and swatch columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('categories')->nullable();
            $table->json('swatch_groups')->nullable();
            $table->json('attributes')->nullable();
            $table->json('warnings')->nullable();
            $table->json('size_chart')->nullable();
            $table->json('try_on')->nullable();
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->json('seo')->nullable();
            $table->json('swatch')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['categories', 'swatch_groups', 'attributes', 'warnings', 'size_chart', 'try_on']);
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropColumn(['seo', 'swatch']);
        });
    }
};

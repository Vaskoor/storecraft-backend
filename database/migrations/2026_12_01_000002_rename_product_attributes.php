<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function ($table) {
            $table->renameColumn('attributes', 'product_attributes');
        });
    }

    public function down(): void
    {
        Schema::table('products', function ($table) {
            $table->renameColumn('product_attributes', 'attributes');
        });
    }
};

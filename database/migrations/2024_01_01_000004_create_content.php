<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('themes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('category')->nullable();
            $table->string('author')->nullable();
            $table->string('version')->nullable();
            $table->boolean('is_custom')->default(false);
            $table->enum('role', ['live', 'draft'])->default('draft');
            $table->text('description')->nullable();
            $table->json('settings')->nullable();
            $table->json('app_embeds')->nullable();
            $table->datetime('last_saved_at')->nullable();
            $table->timestamps();
            $table->index(['store_id', 'role']);
        });

        Schema::create('theme_sections', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('theme_id')->constrained()->cascadeOnDelete();
            $table->enum('template_id', ['home', 'product', 'collection', 'contact'])->default('home');
            $table->string('section_id');
            $table->string('type');
            $table->string('label')->nullable();
            $table->enum('group', ['header', 'template', 'footer'])->default('template');
            $table->integer('position')->default(0);
            $table->boolean('visible')->default(true);
            $table->boolean('locked')->default(false);
            $table->json('settings')->nullable();
            $table->json('blocks')->nullable();
            $table->timestamps();
            $table->unique(['theme_id', 'template_id', 'section_id']);
            $table->index(['theme_id', 'template_id', 'position']);
        });

        Schema::create('menus', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('handle');
            $table->timestamps();
            $table->unique(['store_id', 'handle']);
        });

        Schema::create('menu_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('menu_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->string('target');
            $table->integer('position')->default(0);
            $table->timestamps();
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('handle');
            $table->enum('template', ['home', 'product', 'collection', 'contact'])->default('contact');
            $table->boolean('published')->default(true);
            $table->string('seo_title')->nullable();
            $table->string('seo_description')->nullable();
            $table->text('summary')->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'handle']);
        });

        Schema::create('blog_posts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('handle');
            $table->string('author')->nullable();
            $table->string('category')->nullable();
            $table->text('excerpt')->nullable();
            $table->boolean('published')->default(false);
            $table->datetime('published_at')->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'handle']);
        });

        Schema::create('metaobjects', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('definition_type');
            $table->string('handle')->nullable();
            $table->string('display_name');
            $table->json('fields')->nullable();
            $table->enum('status', ['active', 'draft'])->default('active');
            $table->timestamps();
        });

        Schema::create('markets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('country_code', 2);
            $table->enum('currency', ['USD', 'NPR'])->default('USD');
            $table->boolean('active')->default(true);
            $table->decimal('tax_rate_percent', 5, 2)->default(0);
            $table->string('shipping_note')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        Schema::create('media_files', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('url');
            $table->string('mime_type')->nullable();
            $table->integer('size_kb')->default(0);
            $table->integer('width')->nullable();
            $table->integer('height')->nullable();
            $table->string('alt_text')->nullable();
            $table->enum('source', ['seed', 'upload', 'url'])->default('upload');
            $table->timestamps();
        });

        Schema::create('alerts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('store_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('description')->nullable();
            $table->string('time')->nullable();
            $table->boolean('read')->default(false);
            $table->string('route')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
        Schema::dropIfExists('media_files');
        Schema::dropIfExists('markets');
        Schema::dropIfExists('metaobjects');
        Schema::dropIfExists('blog_posts');
        Schema::dropIfExists('pages');
        Schema::dropIfExists('menu_items');
        Schema::dropIfExists('menus');
        Schema::dropIfExists('theme_sections');
        Schema::dropIfExists('themes');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8.1 CMS (#40, D48/D84): pages, FAQs, banners/promos and contact messages.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_pages', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->unique();
            $table->string('slug', 190)->unique();
            $table->enum('type', ['system', 'custom'])->default('custom');
            $table->string('title', 190);
            $table->longText('body')->nullable();
            $table->json('translations')->nullable();
            $table->enum('status', ['draft', 'published'])->default('draft');
            $table->string('seo_title', 190)->nullable();
            $table->string('seo_description', 300)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->string('question', 300);
            $table->text('answer');
            $table->json('translations')->nullable();
            $table->string('category', 50)->nullable();
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['banner', 'promo'])->default('banner');
            $table->string('title', 190);
            $table->json('translations')->nullable();
            $table->string('image_disk', 30);
            $table->string('image_path', 255);
            $table->string('alt_text', 190)->nullable();
            $table->string('link_url', 500)->nullable();
            $table->string('placement', 30);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['placement', 'is_active', 'starts_at', 'ends_at']);
        });

        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('email', 190);
            $table->string('phone', 32)->nullable();
            $table->string('subject', 190)->nullable();
            $table->text('message');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('status', ['new', 'read', 'replied', 'spam'])->default('new');
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_messages');
        Schema::dropIfExists('banners');
        Schema::dropIfExists('faqs');
        Schema::dropIfExists('cms_pages');
    }
};

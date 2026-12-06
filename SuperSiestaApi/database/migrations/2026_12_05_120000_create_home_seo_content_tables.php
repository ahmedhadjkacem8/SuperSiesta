<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('page_key', 100)->unique();
            $table->string('meta_title', 60);
            $table->string('meta_description', 160);
            $table->string('faq_title', 160);
            $table->string('medico_product_slug')->default('ortho-medical');
            $table->json('draft')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('seo_blocks', function (Blueprint $table): void {
            $table->id();
            $table->string('page_key', 100);
            $table->string('block_key', 100);
            $table->unsignedInteger('position');
            $table->string('title', 160);
            $table->longText('body');
            $table->string('cta_label', 80);
            $table->string('cta_url', 255);
            $table->boolean('enabled')->default(true);
            $table->json('requires_variables')->nullable();
            $table->json('draft')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['page_key', 'block_key']);
            $table->unique(['page_key', 'position']);
        });

        Schema::create('seo_faqs', function (Blueprint $table): void {
            $table->id();
            $table->string('page_key', 100);
            $table->string('faq_key', 100);
            $table->unsignedInteger('position');
            $table->string('question', 250);
            $table->text('answer');
            $table->boolean('enabled')->default(true);
            $table->json('requires_variables')->nullable();
            $table->json('draft')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['page_key', 'faq_key']);
            $table->unique(['page_key', 'position']);
        });

        Schema::create('seo_flags', function (Blueprint $table): void {
            $table->id();
            $table->string('page_key', 100);
            $table->string('key', 100);
            $table->boolean('value')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('updated_at')->nullable();
            $table->unique(['page_key', 'key']);
        });

        Schema::create('seo_content_revisions', function (Blueprint $table): void {
            $table->id();
            $table->string('page_key', 100);
            $table->string('subject_type', 30);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('action', 30);
            $table->json('old_value')->nullable();
            $table->json('new_value')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['page_key', 'subject_type', 'subject_id']);
            $table->index(['page_key', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_content_revisions');
        Schema::dropIfExists('seo_flags');
        Schema::dropIfExists('seo_faqs');
        Schema::dropIfExists('seo_blocks');
        Schema::dropIfExists('seo_pages');
    }
};

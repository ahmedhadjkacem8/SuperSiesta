<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!Schema::hasTable('seo_metas')) {
            $migration = require base_path('database/migrations/2026_07_11_000001_create_seo_metas_table.php');
            $migration->up();
        }

        Schema::create('products', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->string('categorie')->nullable();
            $table->string('fermete')->nullable();
            $table->string('gamme')->nullable();
            $table->string('badge')->nullable();
            $table->string('image')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
        Schema::create('product_sizes', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('product_id');
            $table->string('label');
            $table->decimal('price', 10, 2)->default(0);
            $table->timestamps();
        });
        Schema::create('dimensions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('label');
            $table->boolean('is_standard')->default(false);
            $table->integer('sort_order')->default(0);
        });
        Schema::create('hero_slides', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('title')->nullable();
            $table->text('subtitle')->nullable();
            $table->string('cta_text')->nullable();
            $table->string('cta_link')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('active')->default(false);
        });
        Schema::create('blog_posts', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('title');
            $table->string('slug')->nullable();
            $table->text('excerpt')->nullable();
            $table->string('category')->nullable();
            $table->boolean('published')->default(false);
            $table->boolean('is_favorite')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestamp('published_at')->nullable();
        });
        Schema::create('categories', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('label');
            $table->text('description')->nullable();
            $table->integer('sort_order')->default(0);
        });
        Schema::create('settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key');
            $table->text('value')->nullable();
        });
        Schema::create('reviews', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->string('city')->nullable();
            $table->text('message');
            $table->unsignedTinyInteger('rating');
            $table->boolean('is_published')->default(false);
            $table->timestamps();
        });
    }

    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }

    public function test_homepage_contains_the_facebook_domain_verification_tag(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee(
                '<meta name="facebook-domain-verification" content="jfk6m2ea23p1idt9zny0pqmps6a5wg" />',
                false
            );
    }
}

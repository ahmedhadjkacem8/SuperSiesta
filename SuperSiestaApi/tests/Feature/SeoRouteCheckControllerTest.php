<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SeoRouteCheckControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('products');
        Schema::dropIfExists('blog_posts');
        Schema::dropIfExists('gammes');
        Schema::dropIfExists('categories');

        Schema::create('products', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('name');
            $table->string('slug')->nullable();
        });

        Schema::create('blog_posts', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('title');
            $table->string('slug')->nullable();
            $table->boolean('published')->default(false);
        });

        Schema::create('gammes', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('name');
            $table->string('slug')->nullable();
        });

        Schema::create('categories', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('label');
            $table->string('slug')->nullable();
        });
    }

    public function test_it_allows_existing_product_blog_post_and_gamme_slugs(): void
    {
        DB::table('products')->insert([
            'id' => 'product-1',
            'name' => 'Matelas Confort',
            'slug' => 'matelas-confort',
        ]);
        DB::table('blog_posts')->insert([
            'id' => 'post-1',
            'title' => 'Bien dormir',
            'slug' => 'bien-dormir',
            'published' => true,
        ]);
        DB::table('gammes')->insert([
            'id' => 'gamme-1',
            'name' => 'Gamme Relax',
            'slug' => 'gamme-relax',
        ]);

        $this->checkRoute('/produit/matelas-confort')->assertNoContent();
        $this->checkRoute('/blog/bien-dormir')->assertNoContent();
        $this->checkRoute('/gamme/gamme-relax')->assertNoContent();
    }

    public function test_it_rejects_missing_and_unpublished_entity_slugs(): void
    {
        DB::table('blog_posts')->insert([
            'id' => 'draft-1',
            'title' => 'Brouillon',
            'slug' => 'brouillon',
            'published' => false,
        ]);

        $this->checkRoute('/produit/inexistant')->assertForbidden();
        $this->checkRoute('/blog/inexistant')->assertForbidden();
        $this->checkRoute('/blog/brouillon')->assertForbidden();
        $this->checkRoute('/gamme/inexistante')->assertForbidden();
    }

    public function test_it_allows_boutique_and_rejects_invalid_original_request_paths(): void
    {
        $this->checkRoute('/boutique')->assertNoContent();
        $this->checkRoute('/produit/slug/with/slash')->assertForbidden();
    }

    public function test_it_validates_boutique_category_filters_for_visitors(): void
    {
        DB::table('categories')->insert([
            [
                'id' => 'category-1',
                'label' => 'Matelas',
                'slug' => 'matelas',
            ],
            [
                'id' => 'category-2',
                'label' => 'Oreillers',
                'slug' => 'oreillers',
            ],
        ]);

        $this->checkRoute('/boutique?categorie=matelas')->assertNoContent();
        $this->checkRoute('/boutique?categorie=matelas,oreillers')->assertNoContent();
        $this->checkRoute('/boutique?categorie=matelas%2Coreillers&tri=prix')->assertNoContent();
        $this->checkRoute('/boutique?categorie=matelas&tri=prix')->assertNoContent();
        $this->checkRoute('/boutique?categorie=inexistant')->assertForbidden();
        $this->checkRoute('/boutique?categorie=matelas%2Cinexistant')->assertForbidden();
        $this->checkRoute('/boutique?categorie=matelas%2C')->assertForbidden();
    }

    public function test_category_slug_redirects_when_it_exists_and_returns_404_otherwise(): void
    {
        DB::table('categories')->insert([
            'id' => 'category-1',
            'label' => 'Matelas',
            'slug' => 'matelas',
        ]);

        $this->assertSame(
            '/boutique/matelas',
            app(\App\Services\SlugRedirectService::class)->canonicalPathFor('/boutique/matelas')
        );

        $this->get('/boutique/inexistant')
            ->assertNotFound();
    }

    private function checkRoute(string $originalUri)
    {
        return $this->withHeader('X-Original-URI', $originalUri)
            ->get('/_internal/seo-route-check');
    }
}
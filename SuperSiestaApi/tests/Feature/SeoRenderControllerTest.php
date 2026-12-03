<?php

namespace Tests\Feature;

use App\Models\SeoMeta;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class SeoRenderControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('seo_metas');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');

        Schema::create('categories', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('label');
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->string('categorie');
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('seo_metas', function (Blueprint $table): void {
            $table->id();
            $table->string('page_identifier')->unique();
            $table->string('page_label')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description')->nullable();
            $table->string('meta_robots')->nullable();
            $table->string('og_title')->nullable();
            $table->string('og_description')->nullable();
            $table->text('og_image')->nullable();
            $table->string('og_type')->nullable();
            $table->string('og_locale')->nullable();
            $table->json('json_ld_data')->nullable();
            $table->boolean('is_active')->default(true);
            $table->decimal('priority', 2, 1)->nullable();
            $table->string('changefreq')->nullable();
            $table->timestamps();
        });
    }

    public function test_category_query_renders_metadata_content_and_sitemap_lastmod(): void
    {
        $label = 'Premium Comfort';
        $slug = Str::slug($label);
        $now = now();

        DB::table('categories')->insert([
            'id' => (string) Str::uuid(),
            'label' => $label,
            'description' => 'Une sélection confortable pour mieux dormir.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('products')->insert([
            'id' => (string) Str::uuid(),
            'name' => 'Matelas Confort',
            'slug' => 'matelas-confort-test',
            'categorie' => $label,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $seo = SeoMeta::create([
            'page_identifier' => 'categorie_' . $slug,
            'page_label' => 'Catégorie : ' . $label,
            'meta_title' => 'Matelas Premium | Super Siesta',
            'meta_description' => 'Découvrez notre catégorie de matelas premium.',
            'og_title' => 'Titre Open Graph',
            'og_description' => 'Description Open Graph',
            'is_active' => true,
        ]);

        $response = $this->get('/boutique?categorie=' . $slug)
            ->assertOk()
            ->assertSee('<title>Matelas Premium | Super Siesta</title>', false)
            ->assertSee('name="description" content="Découvrez notre catégorie de matelas premium."', false)
            ->assertSee('<h1>' . $label . '</h1>', false)
            ->assertSee('Une sélection confortable pour mieux dormir.', false)
            ->assertSee('<a href="/produit/matelas-confort-test">Matelas Confort</a>', false);

        $this->assertSame(1, preg_match(
            '/<link rel="canonical" href="([^"]+)" \/>/',
            $response->getContent(),
            $canonicalMatch
        ));
        $canonical = html_entity_decode($canonicalMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringEndsWith('/boutique?categorie=' . $slug, $canonical);
        $response->assertSee('<meta property="og:url" content="' . e($canonical) . '" />', false);

        $sitemap = $this->get('/sitemap.xml')->assertOk();
        $sitemap->assertSee('<loc>' . $canonical . '</loc>', false)
            ->assertSee('<lastmod>' . $seo->fresh()->updated_at->toAtomString() . '</lastmod>', false);

        $this->get('/boutique?categorie=' . urlencode($label))
            ->assertOk()
            ->assertSee('<link rel="canonical" href="' . e($canonical) . '" />', false);
    }

    public function test_unknown_category_uses_boutique_canonical_without_content(): void
    {
        $response = $this->get('/boutique?categorie=unknown-category')->assertOk();

        $this->assertSame(1, preg_match(
            '/<link rel="canonical" href="([^"]+)" \/>/',
            $response->getContent(),
            $canonicalMatch
        ));
        $canonical = html_entity_decode($canonicalMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertStringEndsWith('/boutique', $canonical);
        $this->assertStringNotContainsString('unknown-category', $canonical);
        $response->assertSee('<meta property="og:url" content="' . e($canonical) . '" />', false)
            ->assertSee('<body></body>', false)
            ->assertDontSee('<h1>', false)
            ->assertDontSee('<ul>', false);
    }
}

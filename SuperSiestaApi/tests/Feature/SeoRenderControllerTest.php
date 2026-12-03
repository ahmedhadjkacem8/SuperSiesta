<?php

namespace Tests\Feature;

use App\Models\SeoMeta;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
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
            $table->string('json_ld_type')->nullable();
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

    public function test_faqpage_schema_is_not_rendered_without_visible_faq_content(): void
    {
        $categoryLabel = 'FAQ Test Category';
        $categorySlug = Str::slug($categoryLabel);
        DB::table('categories')->insert([
            'id' => (string) Str::uuid(),
            'label' => $categoryLabel,
            'description' => 'A category without FAQ content.',
        ]);
        SeoMeta::create([
            'page_identifier' => 'categorie_' . $categorySlug,
            'page_label' => $categoryLabel,
            'meta_title' => 'Test Category',
            'meta_description' => 'Category metadata.',
            'json_ld_type' => 'FAQPage',
            'json_ld_data' => [
                '@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                'mainEntity' => [[
                    '@type' => 'Question',
                    'name' => 'Question non visible',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'Réponse non visible',
                    ],
                ]],
            ],
            'is_active' => true,
        ]);

        $path = '/boutique?categorie=' . $categorySlug;
        $googlebotResponse = $this->get($path, ['User-Agent' => 'Googlebot'])->assertOk();
        $browserResponse = $this->get($path, ['User-Agent' => 'Mozilla/5.0'])->assertOk();
        $html = $googlebotResponse->getContent();

        $this->assertSame($html, $browserResponse->getContent());
        $this->assertSame(
            $googlebotResponse->headers->get('Content-Type'),
            $browserResponse->headers->get('Content-Type')
        );
        $this->assertSame(
            $googlebotResponse->headers->get('X-Robots-Tag'),
            $browserResponse->headers->get('X-Robots-Tag')
        );
        preg_match('/<link rel="canonical" href="([^"]+)" \/>/', $html, $canonicalMatch);
        $this->assertNotEmpty($canonicalMatch[1] ?? null);
        $this->assertStringNotContainsString('FAQPage', $html);
        $this->assertStringNotContainsString('Question non visible', $html);
        $this->assertStringNotContainsString('Réponse non visible', $html);
    }

    public function test_showroom_list_schema_uses_tunisia_country_code(): void
    {
        Schema::create('showrooms', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->decimal('lat', 10, 8)->nullable();
            $table->decimal('lng', 11, 8)->nullable();
            $table->text('google_maps_url')->nullable();
            $table->json('opening_days')->nullable();
            $table->string('opening_hours_from')->nullable();
            $table->string('opening_hours_until')->nullable();
            $table->text('image_url')->nullable();
            $table->integer('sort_order')->default(0);
        });
        DB::table('showrooms')->insert([
            'id' => (string) Str::uuid(),
            'name' => 'Showroom Tunis',
            'address' => 'Avenue Habib Bourguiba',
            'city' => 'Tunis',
            'phone' => '71 234 567',
            'email' => 'not-an-email',
            'opening_days' => json_encode([
                'mon' => true,
                'tue' => true,
                'wed' => false,
                'sun' => true,
            ]),
            'opening_hours_from' => '8:00',
            'opening_hours_until' => '19:30',
            'sort_order' => 1,
        ]);
        Cache::forget('seo_render:showrooms_list');

        $response = $this->get('/showrooms', ['User-Agent' => 'Googlebot'])->assertOk();

        $content = $response->getContent();
        $this->assertStringContainsString('"addressCountry":"TN"', $content);
        $this->assertStringContainsString('"@type":"FurnitureStore"', $content);
        $this->assertStringContainsString('"telephone":"+21671234567"', $content);
        $this->assertStringNotContainsString('"email":"not-an-email"', $content);
        $this->assertStringContainsString('"dayOfWeek":["https://schema.org/Monday","https://schema.org/Tuesday","https://schema.org/Sunday"]', $content);
        $this->assertStringContainsString('"opens":"08:00","closes":"19:30"', $content);
        $this->assertStringNotContainsString('schema.org/1', $content);
    }
}

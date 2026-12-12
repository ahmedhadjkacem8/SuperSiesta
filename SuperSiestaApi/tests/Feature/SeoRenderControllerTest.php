<?php

namespace Tests\Feature;

use App\Models\Dimension;
use App\Models\Gamme;
use App\Models\Product;
use App\Models\Review;
use App\Models\SeoMeta;
use App\Models\SeoFlag;
use App\Services\HomeSeoContent;
use App\Support\Slug;
use Database\Seeders\HomeSeoContentSeeder;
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

        HomeSeoContent::invalidateCache();
        config([
            'home_seo.mattress_product_slugs' => ['soft-test', 'ortho-medical'],
            'home_seo.delivery_claim_confirmed' => false,
        ]);
        Schema::dropIfExists('seo_metas');
        Schema::dropIfExists('slug_redirects');
        Schema::dropIfExists('showrooms');
        Schema::dropIfExists('product_sizes');
        Schema::dropIfExists('dimensions');
        Schema::dropIfExists('hero_slides');
        Schema::dropIfExists('blog_posts');
        Schema::dropIfExists('gammes');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');

        Schema::create('categories', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('label');
            $table->string('slug')->nullable();
            $table->string('description')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('showrooms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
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

        Schema::create('products', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->string('categorie');
            $table->string('fermete')->nullable();
            $table->string('gamme')->nullable();
            $table->string('badge')->nullable();
            $table->string('image')->nullable();
            $table->text('description')->nullable();
            $table->json('specs')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('product_sizes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('product_id');
            $table->string('label');
            $table->decimal('price', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('dimensions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('label');
            $table->boolean('is_standard')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('hero_slides', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title')->nullable();
            $table->string('subtitle')->nullable();
            $table->string('cta_text')->nullable();
            $table->string('cta_link')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('blog_posts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->string('slug')->nullable();
            $table->text('excerpt')->nullable();
            $table->longText('content')->nullable();
            $table->string('image_url')->nullable();
            $table->string('category')->nullable();
            $table->boolean('published')->default(false);
            $table->boolean('is_favorite')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('gammes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->text('description')->nullable();
            $table->string('cover_image')->nullable();
            $table->integer('warranty')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('reviews', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('city')->nullable();
            $table->text('message')->nullable();
            $table->integer('rating')->default(5);
            $table->boolean('is_published')->default(false);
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

        Schema::create('slug_redirects', function (Blueprint $table): void {
            $table->id();
            $table->string('entity_type', 30);
            $table->string('entity_id', 64);
            $table->string('old_slug');
            $table->string('new_slug');
            $table->timestamps();
            $table->unique(['entity_type', 'old_slug']);
        });
    }

    public function test_legacy_and_uppercase_product_slugs_permanently_redirect_to_the_canonical_slug(): void
    {
        $productId = 'c416d49b-1e1e-4e98-8e9e-6f8000000001';
        DB::table('products')->insert([
            'id' => $productId,
            'name' => 'Médico Pillow',
            'slug' => 'medico-pillow',
            'categorie' => 'Matelas',
            'fermete' => 'Ferme',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('slug_redirects')->insert([
            'entity_type' => 'product',
            'entity_id' => $productId,
            'old_slug' => 'm-dico-pillow',
            'new_slug' => 'medico-pillow',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get('/produit/m-dico-pillow')
            ->assertStatus(301)
            ->assertRedirect('/produit/medico-pillow');
        $this->get('/produit/MEDICO-PILLOW')
            ->assertStatus(301)
            ->assertRedirect('/produit/medico-pillow');
        $this->getJson('/api/slug-redirects/resolve?path=' . urlencode('/produit/m-dico-pillow'))
            ->assertOk()
            ->assertJsonPath('path', '/produit/medico-pillow');
    }

    public function test_uppercase_product_blog_and_gamme_slugs_redirect_once_to_lowercase_urls(): void
    {
        DB::table('products')->insert([
            'id' => 'c416d49b-1e1e-4e98-8e9e-6f8000000011',
            'name' => 'Matelas Relax',
            'slug' => 'matelas-relax',
            'categorie' => 'Matelas',
            'fermete' => 'Ferme',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('blog_posts')->insert([
            'id' => 'c416d49b-1e1e-4e98-8e9e-6f8000000012',
            'title' => 'Guide choisir matelas',
            'slug' => 'guide-choisir-matelas',
            'published' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('gammes')->insert([
            'id' => 'c416d49b-1e1e-4e98-8e9e-6f8000000013',
            'name' => 'Relax',
            'slug' => 'relax',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $routes = [
            ['/produit/Matelas-relax', '/produit/matelas-relax', 'product_matelas-relax'],
            ['/blog/Guide-Choisir-Matelas', '/blog/guide-choisir-matelas', 'blog_guide-choisir-matelas'],
            ['/gamme/RELAX', '/gamme/relax', 'gamme_relax'],
        ];

        foreach ($routes as [$oldPath, $canonicalPath, $cacheKey]) {
            Cache::forget('seo_render:' . $cacheKey);

            $this->get($oldPath)
                ->assertStatus(301)
                ->assertRedirect($canonicalPath);
            $this->get($canonicalPath)->assertOk();
            $this->followingRedirects()->get($oldPath)->assertOk();
        }
    }

    public function test_legacy_article_slug_with_spaces_and_accents_redirects_once_to_normalized_slug(): void
    {
        DB::table('blog_posts')->insert([
            'id' => 'c416d49b-1e1e-4e98-8e9e-6f8000000014',
            'title' => 'Relax matelas en Tunisie',
            'slug' => 'relax matelas en Tunisie',
            'published' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get('/blog/relax%20matelas%20en%20Tunisie')
            ->assertStatus(301)
            ->assertRedirect('/blog/relax-matelas-en-tunisie');
        $this->get('/blog/relax-matelas-en-tunisie')->assertOk();
        $this->followingRedirects()
            ->get('/blog/relax%20matelas%20en%20Tunisie')
            ->assertOk();
    }

    public function test_slug_redirects_are_flattened_to_the_final_slug(): void
    {
        $productId = 'c416d49b-1e1e-4e98-8e9e-6f8000000002';
        DB::table('slug_redirects')->insert([
            [
                'entity_type' => 'product',
                'entity_id' => $productId,
                'old_slug' => 'ancien-slug',
                'new_slug' => 'slug-intermediaire',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'entity_type' => 'product',
                'entity_id' => $productId,
                'old_slug' => 'slug-intermediaire',
                'new_slug' => 'slug-provisoire',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        app(\App\Services\SlugRedirectService::class)->remember(
            'product',
            $productId,
            'slug-intermediaire',
            'slug-final'
        );

        $this->assertSame(
            ['slug-final', 'slug-final'],
            DB::table('slug_redirects')
                ->where('entity_type', 'product')
                ->where('entity_id', $productId)
                ->orderBy('old_slug')
                ->pluck('new_slug')
                ->all()
        );
    }

    public function test_known_broken_gamme_slugs_redirect_permanently_to_normalized_slugs(): void
    {
        $gammes = [
            [
                'id' => 'c416d49b-1e1e-4e98-8e9e-6f8000000003',
                'name' => 'Top Relax Matelas Viscoélastique',
                'old_slug' => 'top-relax-matelas-visco-lastique',
                'new_slug' => 'top-relax-matelas-viscoelastique',
            ],
            [
                'id' => 'c416d49b-1e1e-4e98-8e9e-6f8000000004',
                'name' => 'Oreiller Orthopédique Relax Pillow',
                'old_slug' => 'oreiller-orthop-dique-relax-pillow',
                'new_slug' => 'oreiller-orthopedique-relax-pillow',
            ],
        ];

        foreach ($gammes as $gamme) {
            DB::table('gammes')->insert([
                'id' => $gamme['id'],
                'name' => $gamme['name'],
                'slug' => $gamme['new_slug'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('slug_redirects')->insert([
                'entity_type' => 'gamme',
                'entity_id' => $gamme['id'],
                'old_slug' => $gamme['old_slug'],
                'new_slug' => $gamme['new_slug'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->get('/gamme/' . $gamme['old_slug'])
                ->assertStatus(301)
                ->assertRedirect('/gamme/' . $gamme['new_slug']);
        }
    }

    public function test_broken_gamme_urls_redirect_and_render_without_saved_redirect_rows(): void
    {
        $gammes = [
            [
                'id' => 'c416d49b-1e1e-4e98-8e9e-6f8000000005',
                'name' => 'Top Relax Matelas Viscoélastique',
                'old_slug' => 'top-relax-matelas-visco-lastique',
                'new_slug' => 'top-relax-matelas-viscoelastique',
            ],
            [
                'id' => 'c416d49b-1e1e-4e98-8e9e-6f8000000006',
                'name' => 'Oreiller Orthopédique Relax Pillow',
                'old_slug' => 'oreiller-orthop-dique-relax-pillow',
                'new_slug' => 'oreiller-orthopedique-relax-pillow',
            ],
        ];

        foreach ($gammes as $gamme) {
            DB::table('gammes')->insert([
                'id' => $gamme['id'],
                'name' => $gamme['name'],
                'slug' => $gamme['old_slug'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            Cache::forget('seo_render:gamme_' . $gamme['old_slug']);
            Cache::forget('seo_render:gamme_' . $gamme['new_slug']);

            $this->get('/gamme/' . $gamme['old_slug'])
                ->assertStatus(301)
                ->assertRedirect('/gamme/' . $gamme['new_slug']);

            $this->get('/gamme/' . $gamme['new_slug'])
                ->assertOk()
                ->assertSee('<h1>' . $gamme['name'] . '</h1>', false)
                ->assertSee('/gamme/' . $gamme['new_slug'], false);

            $this->getJson('/api/gammes/' . $gamme['new_slug'])
                ->assertOk()
                ->assertJsonPath('data.slug', $gamme['old_slug']);
        }
    }

    public function test_homepage_renders_one_visible_h1_and_faq_matching_its_schema(): void
    {
        $response = $this->get('/')->assertOk();
        $html = $response->getContent();

        $this->assertSame(1, preg_match_all('/<h1\b/i', $html));
        $this->assertStringContainsString('<h1>Matelas en Tunisie – Super Siesta Officiel</h1>', $html);
        $this->assertStringContainsString('<title>Matelas et literie en Tunisie : modèles | Super Siesta</title>', $html);
        $this->assertSeoMetadataLengths($html);
        $resolvedFaq = app(HomeSeoContent::class)->resolve()['faq'];
        $this->assertSame(count($resolvedFaq), preg_match_all('/<details>/', $html));

        $faqSchema = $this->faqSchemaFromHtml($html);

        $this->assertIsArray($faqSchema);
        $this->assertSame($resolvedFaq, $this->faqEntriesFromSchema($faqSchema));
        $this->assertSame($resolvedFaq, $this->visibleFaqFromHtml($html));
    }

    public function test_static_templates_have_unique_metadata_and_shared_site_schemas(): void
    {
        $routes = ['/', '/boutique', '/blog', '/contact', '/a-propos', '/showrooms'];
        $titles = [];

        foreach ($routes as $route) {
            $html = $this->get($route)->assertOk()->getContent();
            $this->assertSeoMetadataLengths($html);
            preg_match('/<title>(.*?)<\/title>/s', $html, $titleMatch);
            $titles[] = html_entity_decode($titleMatch[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');

            $this->assertStringContainsString('"@type":"Organization"', $html);
            $this->assertStringContainsString('"@type":"WebSite"', $html);
            if ($route !== '/') {
                $this->assertStringContainsString('"@type":"BreadcrumbList"', $html);
            }
        }

        $this->assertCount(count($titles), array_unique($titles));
    }

    public function test_homepage_uses_one_production_domain_organization_website_fallback(): void
    {
        config(['app.frontend_url' => 'http://localhost:5173']);
        Cache::forget('seo_render:home');

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(
            1,
            preg_match_all('/<script\b(?=[^>]*data-seo-jsonld-source="homepage-fallback")/i', $html)
        );
        $this->assertSame(1, preg_match_all('/"@type":"Organization"/', $html));
        $this->assertSame(1, preg_match_all('/"@type":"WebSite"/', $html));
        $this->assertStringContainsString(
            '<meta property="og:image" content="https://siestaofficiel.com/images/super-siesta-og.png" />',
            $html
        );
        preg_match(
            '/<script\b(?=[^>]*data-seo-jsonld-source="homepage-fallback")[^>]*>(.*?)<\/script>/s',
            $html,
            $schemaMatch
        );
        $this->assertStringContainsString('https://siestaofficiel.com/images/logo.png', $schemaMatch[1] ?? '');
        $this->assertStringNotContainsString('localhost', $schemaMatch[1] ?? '');
    }

    public function test_homepage_admin_json_ld_and_og_image_take_priority_and_use_production_domain(): void
    {
        config(['app.frontend_url' => 'https://demo.siestaofficiel.com']);
        SeoMeta::create([
            'page_identifier' => 'home',
            'page_label' => 'Accueil',
            'og_image' => 'http://localhost:8000/storage/seo/admin-share.webp',
            'json_ld_type' => 'CustomSchema',
            'json_ld_data' => [
                '@context' => 'https://schema.org',
                '@type' => 'CustomSchema',
                'name' => 'Schema administrateur',
            ],
            'is_active' => true,
        ]);
        Cache::forget('seo_render:home');

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('<meta property="og:image" content="https://siestaofficiel.com/storage/seo/admin-share.webp" />', $html);
        $this->assertSame(
            1,
            preg_match_all('/<script\b(?=[^>]*data-seo-jsonld-source="seo-meta")/i', $html)
        );
        $this->assertSame(2, preg_match_all('/<script\b(?=[^>]*type="application\/ld\+json")/i', $html));
        $this->assertStringContainsString('Schema administrateur', $html);
        $this->assertStringNotContainsString('homepage-fallback', $html);
        preg_match(
            '/<script\b(?=[^>]*data-seo-jsonld-source="seo-meta")[^>]*>(.*?)<\/script>/s',
            $html,
            $schemaMatch
        );
        $this->assertStringNotContainsString('localhost', $schemaMatch[1] ?? '');
        $this->assertStringNotContainsString('demo.siestaofficiel.com', $schemaMatch[1] ?? '');

        $this->getJson('/api/seo/page/home')
            ->assertOk()
            ->assertJsonPath('page_identifier', 'home')
            ->assertJsonPath('og_image', 'http://localhost:8000/storage/seo/admin-share.webp')
            ->assertJsonPath('json_ld_data.@type', 'CustomSchema');
    }

    public function test_public_seo_endpoint_returns_empty_fields_when_no_page_or_global_entry_exists(): void
    {
        $response = $this->getJson('/api/seo/page/home')->assertOk();

        $this->assertNull($response->json('json_ld_data'));
        $this->assertNull($response->json('og_image'));
    }

    public function test_seeded_homepage_html_and_json_ld_match_the_config_fallback_snapshot(): void
    {
        $fallbackHtml = $this->get('/')->assertOk()->getContent();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });
        $migration = require base_path('database/migrations/2026_12_05_120000_create_home_seo_content_tables.php');
        $migration->up();

        app(HomeSeoContentSeeder::class)->run();
        HomeSeoContent::invalidateCache();
        $databaseHtml = $this->get('/')->assertOk()->getContent();

        $this->assertSame($fallbackHtml, $databaseHtml);
        $this->assertSame(
            $this->faqSchemaFromHtml($fallbackHtml),
            $this->faqSchemaFromHtml($databaseHtml)
        );

        SeoFlag::query()->where('page_key', 'home')->where('key', 'delivery_claim_confirmed')->update(['value' => true]);
        HomeSeoContent::invalidateCache();
        $confirmedHtml = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('livraison gratuite', $confirmedHtml);
        $this->assertSame(
            $this->visibleFaqFromHtml($confirmedHtml),
            $this->faqEntriesFromSchema($this->faqSchemaFromHtml($confirmedHtml))
        );

        SeoFlag::query()->where('page_key', 'home')->where('key', 'delivery_claim_confirmed')->update(['value' => false]);
        HomeSeoContent::invalidateCache();
        $unconfirmedHtml = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('livraison gratuite', $unconfirmedHtml);
        $this->assertSame(
            $this->visibleFaqFromHtml($unconfirmedHtml),
            $this->faqEntriesFromSchema($this->faqSchemaFromHtml($unconfirmedHtml))
        );
    }

    public function test_rendered_seo_blocks_use_database_labels_and_follow_homepage_order(): void
    {
        Gamme::query()->create(['name' => 'Soft +', 'slug' => 'soft', 'warranty' => 3]);
        Gamme::query()->create(['name' => 'Medico +', 'slug' => 'medico', 'warranty' => 9]);
        DB::table('products')->insert([
            [
                'id' => (string) Str::uuid(),
                'name' => 'Matelas Soft+',
                'slug' => 'soft-test',
                'categorie' => 'orthopédique',
                'gamme' => 'Soft +',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => (string) Str::uuid(),
                'name' => 'Matelas Medico+',
                'slug' => 'ortho-medical',
                'categorie' => 'ortho-médical',
                'gamme' => 'Medico +',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('showrooms')->insert([
            ['id' => (string) Str::uuid(), 'name' => 'Showroom Bizerte', 'sort_order' => 1],
            ['id' => (string) Str::uuid(), 'name' => 'Showroom Géant', 'sort_order' => 2],
        ]);

        $html = $this->get('/')->assertOk()->getContent();
        $seo = app(HomeSeoContent::class)->resolve();
        $titles = [
            $seo['blocks']['presentation']['title'],
            $seo['blocks']['brand']['title'],
            'Nos Collections',
            $seo['blocks']['guide']['title'],
            'Best Sellers',
            $seo['blocks']['prices']['title'],
            $seo['blocks']['medico']['title'],
            $seo['blocks']['showrooms']['title'],
            $seo['blocks']['faq_title'],
        ];
        $positions = array_map(static fn (string $title): int|false => strpos($html, $title), $titles);

        $this->assertSame(1, preg_match_all('/<h1\b/i', $html));
        $this->assertNotContains(false, $positions);
        $sortedPositions = $positions;
        sort($sortedPositions);
        $this->assertSame($sortedPositions, $positions);

        $this->assertSeoSectionContains($html, $seo['blocks']['presentation']['title'], [
            'Super Siesta',
            'Siesta Officiel',
            'matelas Siesta en Tunisie',
        ], 'h1');
        $this->assertSeoSectionContains($html, $seo['blocks']['brand']['title'], [
            'Super Siesta',
            'Super Siesta Officiel',
        ]);
        $this->assertSeoSectionContains($html, $seo['blocks']['guide']['title'], [
            'meilleur matelas orthopédique',
            'Soft+ et Medico+',
        ]);
        $this->assertSeoSectionContains($html, $seo['blocks']['prices']['title'], [
            'matelas orthopédique',
            'prix adapté à votre budget',
        ]);
        $this->assertSeoSectionContains($html, $seo['blocks']['medico']['title'], [
            'Sa garantie est de 9 ans.',
            'fiche produit pour le détail des caractéristiques',
            'ne constitue pas une certification de dispositif médical',
        ]);
        $this->assertSeoSectionContains($html, $seo['blocks']['showrooms']['title'], [
            'Showroom Bizerte et Showroom Géant',
            'vente de matelas à Tunis',
        ]);
        $this->assertStringNotContainsString('25 cm', $html);
        $this->assertStringNotContainsString('Venise Gold', $html);
        $this->assertStringNotContainsString('livraison gratuite', $html);
    }

    public function test_delivery_confirmation_matches_server_html_and_faq_schema(): void
    {
        config(['home_seo.delivery_claim_confirmed' => true]);
        HomeSeoContent::invalidateCache();
        $confirmedHtml = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('livraison gratuite', $confirmedHtml);
        $confirmedFaq = $this->visibleFaqFromHtml($confirmedHtml);
        $this->assertContains(
            'Super Siesta propose-t-elle la livraison gratuite ?',
            array_column($confirmedFaq, 'question')
        );
        $this->assertSame(
            $confirmedFaq,
            $this->faqEntriesFromSchema($this->faqSchemaFromHtml($confirmedHtml))
        );

        config(['home_seo.delivery_claim_confirmed' => false]);
        HomeSeoContent::invalidateCache();
        $unconfirmedHtml = $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('livraison gratuite', $unconfirmedHtml);
        $unconfirmedFaq = $this->visibleFaqFromHtml($unconfirmedHtml);
        $this->assertNotContains(
            'Super Siesta propose-t-elle la livraison gratuite ?',
            array_column($unconfirmedFaq, 'question')
        );
        $this->assertSame(
            $unconfirmedFaq,
            $this->faqEntriesFromSchema($this->faqSchemaFromHtml($unconfirmedHtml))
        );
    }

    public function test_updated_warranty_changes_medico_copy_without_changing_faq_schema(): void
    {
        Gamme::query()->create(['name' => 'Soft +', 'slug' => 'soft', 'warranty' => 3]);
        $medicoGamme = Gamme::query()->create(['name' => 'Medico +', 'slug' => 'medico', 'warranty' => 9]);
        DB::table('products')->insert([
            [
                'id' => (string) Str::uuid(),
                'name' => 'Matelas Soft+',
                'slug' => 'soft-test',
                'categorie' => 'orthopédique',
                'gamme' => 'Soft +',
                'description' => 'Matelas ferme.',
                'specs' => json_encode(['Hauteur 22 cm']),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => (string) Str::uuid(),
                'name' => 'Matelas Medico+',
                'slug' => 'ortho-medical',
                'categorie' => 'ortho-médical',
                'gamme' => 'Medico +',
                'description' => 'Matelas de soutien.',
                'specs' => json_encode(['Épaisseur 25 cm', 'Garantie 9 ans']),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $beforeHtml = $this->get('/')->assertOk()->getContent();
        $beforeFaq = $this->visibleFaqFromHtml($beforeHtml);
        $this->assertSame($beforeFaq, $this->faqEntriesFromSchema($this->faqSchemaFromHtml($beforeHtml)));
        $this->assertStringContainsString('Sa garantie est de 9 ans.', $beforeHtml);

        $medicoGamme->update(['warranty' => 10]);

        $afterHtml = $this->get('/')->assertOk()->getContent();
        $afterFaq = $this->visibleFaqFromHtml($afterHtml);
        $this->assertSame($afterFaq, $this->faqEntriesFromSchema($this->faqSchemaFromHtml($afterHtml)));
        $this->assertStringContainsString('Sa garantie est de 10 ans.', $afterHtml);
        $this->assertSame($beforeFaq, $afterFaq);
    }

    private function faqSchemaFromHtml(string $html): ?array
    {
        preg_match_all('/<script type="application\/ld\+json">([\s\S]*?)<\/script>/', $html, $matches);

        return collect($matches[1])
            ->map(static fn (string $schema): ?array => json_decode($schema, true))
            ->first(static fn (?array $schema): bool => ($schema['@type'] ?? null) === 'FAQPage');
    }

    private function faqEntriesFromSchema(array $faqSchema): array
    {
        return array_map(
            static fn (array $item): array => [
                'question' => $item['name'],
                'answer' => $item['acceptedAnswer']['text'],
            ],
            $faqSchema['mainEntity']
        );
    }

    private function visibleFaqFromHtml(string $html): array
    {
        preg_match_all(
            '/<details><summary><h3>(.*?)<\/h3><\/summary><p>(.*?)<\/p><\/details>/s',
            $html,
            $matches,
            PREG_SET_ORDER
        );

        return array_map(
            static fn (array $match): array => [
                'question' => html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'answer' => html_entity_decode(strip_tags($match[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            ],
            $matches
        );
    }

    private function assertSeoSectionContains(
        string $html,
        string $heading,
        array $phrases,
        string $tag = 'h2'
    ): void {
        $headingMarkup = '<' . $tag . '>' . e($heading) . '</' . $tag . '>';
        $headingPosition = strpos($html, $headingMarkup);
        $this->assertNotFalse($headingPosition, "Missing SEO heading: {$heading}");

        $sectionStart = strrpos(substr($html, 0, $headingPosition), '<section>');
        $sectionEnd = strpos($html, '</section>', $headingPosition);
        $this->assertNotFalse($sectionStart, "Missing SEO section for: {$heading}");
        $this->assertNotFalse($sectionEnd, "Unclosed SEO section for: {$heading}");
        $section = substr($html, $sectionStart, $sectionEnd - $sectionStart);

        foreach ($phrases as $phrase) {
            $this->assertStringContainsString($phrase, $section, "Missing phrase in SEO block {$heading}: {$phrase}");
        }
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

        $productId = (string) Str::uuid();
        DB::table('products')->insert([
            'id' => $productId,
            'name' => 'Matelas Confort',
            'slug' => 'matelas-confort-test',
            'categorie' => $label,
            'description' => 'Un matelas avec une description issue du catalogue.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('product_sizes')->insert([
            'id' => (string) Str::uuid(),
            'product_id' => $productId,
            'label' => '140 x 190',
            'price' => 459.9,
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

        $this->get('/boutique?categorie=' . $slug)
            ->assertStatus(301)
            ->assertRedirect('/boutique/' . $slug);

        $response = $this->get('/boutique/' . $slug)
            ->assertOk()
            ->assertSee('<title>Premium Comfort en Tunisie : modèles et prix | Super Siesta</title>', false)
            ->assertSee('<h1>' . $label . '</h1>', false)
            ->assertSee('Une sélection confortable pour mieux dormir.', false)
            ->assertSee('<a href="/produit/matelas-confort-test">Matelas Confort</a>', false)
            ->assertSee('Un matelas avec une description issue du catalogue.')
            ->assertSee('140 x 190 : 459,900 DT');

        $this->assertSame(1, preg_match(
            '/<link rel="canonical" href="([^"]+)" \/>/',
            $response->getContent(),
            $canonicalMatch
        ));
        $canonical = html_entity_decode($canonicalMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringEndsWith('/boutique/' . $slug, $canonical);
        $response->assertSee('<meta property="og:url" content="' . e($canonical) . '" />', false);
        $this->assertSeoMetadataLengths($response->getContent());

        $sitemap = $this->get('/sitemap.xml')->assertOk();
        $categoryUpdatedAt = DB::table('categories')->where('label', $label)->value('updated_at');
        $sitemap->assertSee('/boutique/' . $slug)
            ->assertDontSee('?categorie=', false)
            ->assertSee('<lastmod>' . \Illuminate\Support\Carbon::parse($categoryUpdatedAt)->toAtomString() . '</lastmod>', false);

        $this->get('/boutique?categorie=' . urlencode($label))
            ->assertStatus(301)
            ->assertRedirect('/boutique/' . $slug);
    }

    public function test_unknown_category_returns_a_real_404(): void
    {
        $this->get('/boutique?categorie=unknown-category')->assertNotFound();
    }

    public function test_multiple_valid_category_filters_remain_available_and_unknown_values_404(): void
    {
        $now = now();
        DB::table('categories')->insert([
            [
                'id' => (string) Str::uuid(),
                'label' => 'Matelas test',
                'slug' => 'matelas-test',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => (string) Str::uuid(),
                'label' => 'Oreillers test',
                'slug' => 'oreillers-test',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $this->get('/boutique?categorie=matelas-test,oreillers-test')
            ->assertOk()
            ->assertSee('<h1>Boutique de literie Super Siesta</h1>', false)
            ->assertSee('<link rel="canonical" href="https://siestaofficiel.com/boutique" />', false);
        $this->get('/boutique?categorie=matelas-test&tri=prix')
            ->assertOk()
            ->assertSee('<link rel="canonical" href="https://siestaofficiel.com/boutique" />', false);
        $this->get('/boutique?categorie=matelas-test,unknown-category')->assertNotFound();
    }

    public function test_seo_meta_identifier_updates_invalidate_both_render_cache_keys(): void
    {
        Cache::put('seo_render:old-page', ['title' => 'Old'], 300);
        Cache::put('seo_render:new-page', ['title' => 'New'], 300);

        $seoMeta = SeoMeta::create([
            'page_identifier' => 'old-page',
            'meta_title' => 'Old title',
            'is_active' => true,
        ]);
        Cache::put('seo_render:old-page', ['title' => 'Stale old'], 300);
        Cache::put('seo_render:new-page', ['title' => 'Stale new'], 300);

        $seoMeta->update(['page_identifier' => 'new-page']);

        $this->assertFalse(Cache::has('seo_render:old-page'));
        $this->assertFalse(Cache::has('seo_render:new-page'));
    }

    public function test_review_and_dimension_updates_invalidate_homepage_render_cache(): void
    {
        Cache::put('seo_render:home', ['title' => 'Stale'], 300);
        Review::create([
            'name' => 'Test',
            'message' => 'Avis de test',
            'rating' => 5,
            'is_published' => true,
        ]);
        $this->assertFalse(Cache::has('seo_render:home'));

        Cache::put('seo_render:home', ['title' => 'Stale'], 300);
        Dimension::create([
            'label' => 'Dimension de test',
            'is_standard' => true,
            'sort_order' => 1,
        ]);

        $this->assertFalse(Cache::has('seo_render:home'));
    }

    public function test_product_renders_entity_content_and_fallback_metadata_without_seo_row(): void
    {
        $productId = (string) Str::uuid();
        DB::table('products')->insert([
            'id' => $productId,
            'name' => 'Matelas Ortho Test',
            'slug' => 'matelas-ortho-test',
            'categorie' => 'Matelas',
            'image' => '/uploads/products/ortho-test.jpg',
            'description' => 'Soutien confortable pour le sommeil.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('product_sizes')->insert([
            'id' => (string) Str::uuid(),
            'product_id' => $productId,
            'label' => '160 x 200',
            'price' => '729.500',
        ]);
        Cache::forget('seo_render:product_matlas-ortho-test');
        Cache::forget('seo_render:product_matelas-ortho-test');

        $response = $this->get('/produit/matelas-ortho-test')->assertOk();

        $html = $response->getContent();
        $response->assertSee('<h1>Matelas Ortho Test</h1>', false)
            ->assertSee('<title>Matelas Ortho Test | Matelas en Tunisie | Super Siesta</title>', false)
            ->assertSee('Soutien confortable pour le sommeil.')
            ->assertSee('160 x 200')
            ->assertSee('729,500 DT')
            ->assertSee('alt="Matelas Ortho Test"', false)
            ->assertSee('og:image', false);
        $this->assertStringContainsString('"@type":"Product"', $html);
        $this->assertStringContainsString('"priceCurrency":"TND","price":"729.50"', $html);
        $this->assertStringNotContainsString('"availability"', $html);
        $this->assertStringContainsString('"@type":"BreadcrumbList"', $html);
        $this->assertStringNotContainsString('http://localhost:8080', $html);
        $this->assertSeoMetadataLengths($html);
    }

    public function test_all_normalized_product_slugs_are_used_as_canonical_urls(): void
    {
        $products = [
            ['Venise+ Gold', 'venise-gold'],
            ['Relax+', 'Matelas-relax'],
            ['Tendresse+', 'Matelas-Tendresse+'],
            ['Medico +', 'ortho-medical'],
            ['Venise +', 'Matelas-Venise+'],
            ['Soft +', 'Matelas-Soft+'],
            ['Tendresse Pillow', 'Matelas-tendresse-pillow'],
            ['Relax Pillow', 'Matelas-Relax-Pillow'],
            ['Médico Pillow', 'Matelas-Médico-pillow'],
            ['Venise Pillow', 'Matelas-Venise-pillow'],
            ['Top Relax (Matelas Viscoélastique)', 'Matelas-top-relax-matelas-viscoélastique'],
            ['Oreiller Orthopédique Relax Pillow', 'oreiller-ortho'],
        ];

        foreach ($products as $index => [$name, $storedSlug]) {
            $productId = (string) Str::uuid();
            DB::table('products')->insert([
                'id' => $productId,
                'name' => $name,
                'slug' => $storedSlug,
                'categorie' => 'Matelas',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $canonicalSlug = Slug::normalizeExisting($storedSlug, $name);
            Cache::forget('seo_render:product_' . $canonicalSlug);

            $response = $this->get('/produit/' . $canonicalSlug)->assertOk();
            preg_match('/<link rel="canonical" href="([^"]+)" \/>/', $response->getContent(), $canonicalMatch);
            $canonical = html_entity_decode($canonicalMatch[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');

            $this->assertSame(
                '/produit/' . $canonicalSlug,
                parse_url($canonical, PHP_URL_PATH),
                "Product {$index} ({$name}) should canonicalize to its normalized request URL."
            );
            $this->assertSame(
                null,
                parse_url($canonical, PHP_URL_QUERY),
                "Product {$index} ({$name}) canonical URL should not contain query parameters."
            );
        }
    }

    public function test_plus_canonical_product_slugs_resolve_legacy_rows_and_redirect_old_urls(): void
    {
        $relaxId = (string) Str::uuid();
        $veniseGoldId = (string) Str::uuid();
        DB::table('products')->insert([
            [
                'id' => $relaxId,
                'name' => 'Relax+',
                'slug' => 'Matelas-relax',
                'categorie' => 'Matelas',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => $veniseGoldId,
                'name' => 'Venise+ Gold',
                'slug' => 'venise-gold',
                'categorie' => 'Matelas',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->get('/produit/matelas-relax-plus')
            ->assertOk()
            ->assertSee('<h1>Relax+</h1>', false);
        $this->get('/produit/Matelas-relax')
            ->assertStatus(301)
            ->assertRedirect('/produit/matelas-relax-plus');
        $this->get('/produit/venise-plus-gold')
            ->assertOk()
            ->assertSee('<h1>Venise+ Gold</h1>', false);
        $this->get('/produit/Venise-Gold')
            ->assertStatus(301)
            ->assertRedirect('/produit/venise-plus-gold');

        $this->assertSame(
            $veniseGoldId,
            (new Product())->resolveRouteBinding('venise-plus-gold')?->id
        );
        $this->assertSame(
            $relaxId,
            (new Product())->resolveRouteBinding('matelas-relax-plus')?->id
        );
    }

    public function test_gamme_venise_and_venise_plus_routes_resolve_independently(): void
    {
        $veniseId = (string) Str::uuid();
        $venisePlusId = (string) Str::uuid();
        DB::table('gammes')->insert([
            [
                'id' => $veniseId,
                'name' => 'Venise',
                'slug' => 'venise',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => $venisePlusId,
                'name' => 'Venise+',
                'slug' => 'venise-plus',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->get('/gamme/venise')->assertOk();
        $this->get('/gamme/venise-plus')->assertOk();
        $this->get('/gamme/VENISE')
            ->assertStatus(301)
            ->assertRedirect('/gamme/venise');

        $this->getJson('/api/slug-redirects/resolve?path=' . urlencode('/gamme/venise'))
            ->assertOk()
            ->assertJsonPath('path', '/gamme/venise');
        $this->getJson('/api/slug-redirects/resolve?path=' . urlencode('/gamme/venise-plus'))
            ->assertOk()
            ->assertJsonPath('path', '/gamme/venise-plus');

        $this->assertSame($veniseId, (new \App\Models\Gamme())->resolveRouteBinding('VENISE')?->id);
        $this->assertSame($venisePlusId, (new \App\Models\Gamme())->resolveRouteBinding('venise-plus')?->id);
    }

    public function test_published_blog_post_renders_complete_content_and_fallback_metadata(): void
    {
        $publishedAt = now()->subDay();
        DB::table('blog_posts')->insert([
            'id' => (string) Str::uuid(),
            'title' => 'Bien choisir son matelas',
            'slug' => 'choisir son matelas',
            'excerpt' => 'Nos conseils pour choisir un matelas.',
            'content' => "Premier paragraphe.\n\nDeuxième paragraphe.",
            'image_url' => '/uploads/blog-posts/choisir.jpg',
            'published' => true,
            'published_at' => $publishedAt,
            'created_at' => $publishedAt,
            'updated_at' => $publishedAt,
        ]);
        Cache::forget('seo_render:blog_choisir-son-matelas');

        $response = $this->get('/blog/choisir-son-matelas')->assertOk();
        $html = $response->getContent();

        $response->assertSee('<h1>Bien choisir son matelas</h1>', false)
            ->assertSee('Premier paragraphe.')
            ->assertSee('Deuxième paragraphe.')
            ->assertSee('Auteur : Super Siesta')
            ->assertSee('<link rel="canonical" href="https://siestaofficiel.com/blog/choisir-son-matelas" />', false)
            ->assertSee('<time datetime="' . $publishedAt->toDateString() . '">', false)
            ->assertSee('alt="Bien choisir son matelas"', false);
        $this->assertStringContainsString('"@type":"Article"', $html);
        $this->assertStringContainsString('"datePublished":"' . $publishedAt->toIso8601String() . '"', $html);
        $this->assertStringContainsString('"@type":"BreadcrumbList"', $html);
        $this->assertSeoMetadataLengths($html);
    }

    public function test_category_and_gamme_slug_routes_render_entity_fallback_content(): void
    {
        $categoryLabel = 'Literie Premium';
        DB::table('categories')->insert([
            'id' => (string) Str::uuid(),
            'label' => $categoryLabel,
            'slug' => 'literie-premium',
            'description' => 'Une sélection de literie premium.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('gammes')->insert([
            'id' => (string) Str::uuid(),
            'name' => 'Collection Confort',
            'slug' => 'collection-confort',
            'description' => 'Une gamme pensée pour le confort.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Cache::forget('seo_render:categorie_literie-premium');
        Cache::forget('seo_render:gamme_collection-confort');

        $this->get('/boutique/literie-premium')
            ->assertOk()
            ->assertSee('<link rel="canonical" href="https://siestaofficiel.com/boutique/literie-premium" />', false);

        $this->get('/boutique?categorie=literie-premium')
            ->assertStatus(301)
            ->assertRedirect('/boutique/literie-premium');
        $categoryHtml = $this->get('/boutique/literie-premium')
            ->assertSee('<title>Literie Premium en Tunisie : modèles et prix | Super Siesta</title>', false)
            ->assertSee('<h1>Literie Premium</h1>', false)
            ->assertSee('Une sélection de literie premium.')
            ->getContent();
        $this->assertStringContainsString('"@type":"CollectionPage"', $categoryHtml);
        $this->assertSeoMetadataLengths($categoryHtml);

        $gammeHtml = $this->get('/gamme/collection-confort')
            ->assertOk()
            ->assertSee('<title>Gamme Collection Confort en Tunisie | Super Siesta</title>', false)
            ->assertSee('<h1>Collection Confort</h1>', false)
            ->assertSee('Une gamme pensée pour le confort.')
            ->getContent();
        $this->assertStringContainsString('"@type":"CollectionPage"', $gammeHtml);
        $this->assertSeoMetadataLengths($gammeHtml);
    }

    public function test_missing_product_blog_category_and_gamme_entities_return_404(): void
    {
        $this->get('/produit/absent')->assertNotFound();
        $this->get('/blog/absent')->assertNotFound();
        $this->get('/boutique/absente')->assertNotFound();
        $this->get('/gamme/absente')->assertNotFound();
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

        $path = '/boutique/' . $categorySlug;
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
        $this->assertStringContainsString('<h1>Nos showrooms Super Siesta</h1>', $content);
        $this->assertStringContainsString('<h2>Showroom Tunis</h2>', $content);
        $this->assertStringContainsString('Avenue Habib Bourguiba, Tunis', $content);
        $this->assertStringContainsString('Horaires', $content);
        $this->assertStringNotContainsString('"email":"not-an-email"', $content);
        $this->assertStringContainsString('"dayOfWeek":["https://schema.org/Monday","https://schema.org/Tuesday","https://schema.org/Sunday"]', $content);
        $this->assertStringContainsString('"opens":"08:00","closes":"19:30"', $content);
        $this->assertStringNotContainsString('schema.org/1', $content);
    }

    public function test_public_route_injects_vite_shell_and_private_routes_are_noindex(): void
    {
        $response = $this->get('/mentions-legales')->assertOk();
        $html = $response->getContent();
        $this->assertSame(1, preg_match_all('/<title>/i', $html));
        $this->assertSame(1, preg_match_all('/<link\s+rel=["\']canonical["\']/i', $html));
        $this->assertStringContainsString('id="boot-overlay" aria-hidden="true"', $html);
        $this->assertStringContainsString('id="seo-boot-critical"', $html);
        $this->assertStringContainsString('.seo-prerender {', $html);
        $this->assertStringContainsString('<noscript><style>#boot-overlay{display:none!important}</style></noscript>', $html);
        $this->assertStringContainsString('width="160" height="97"', $html);
        $this->assertStringContainsString("}},4000);</script>", $html);
        $this->assertStringContainsString('<div id="root"><div class="seo-prerender"><header>', $html);
        $this->assertStringContainsString('<h1>', $html);
        $this->assertStringContainsString('<footer>', $html);
        $this->assertSame(1, preg_match('/<body\b[^>]*>\s*<div id="boot-overlay"/i', $html));

        if (is_file(base_path('../SuperSiestaFront/dist/index.html'))) {
            $this->assertStringContainsString('type="module"', $html);
            $this->assertStringContainsString('media="print" onload="this.media=\'all\'"', $html);
            $this->assertStringContainsString('<noscript><link rel="stylesheet"', $html);
            $this->assertLessThan(
                strpos($html, '<link rel="stylesheet"'),
                strpos($html, '<style id="seo-boot-critical">'),
                'Critical boot and SEO styles must precede the external stylesheet.'
            );
        }

        // Hero preload on homepage when active hero slide exists
        if (Schema::hasTable('hero_slides') && Schema::hasColumn('hero_slides', 'image_url')) {
            DB::table('hero_slides')->insert([
                'id' => (string) Str::uuid(),
                'title' => 'Hero Test',
                'image_url' => '/storage/hero-slides/desktop.webp',
                'mobile_image_url' => '/storage/hero-slides/mobile.webp',
                'sort_order' => 1,
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            \App\Services\SeoRenderCache::forgetHome();
            $homeHtml = $this->get('/')->assertOk()->getContent();
            $this->assertStringContainsString('rel="preload" as="image" data-hero-preload="1" href="/api/media/hero-slides/mobile.webp?width=768"', $homeHtml);
            $this->assertStringContainsString('imagesrcset="/api/media/hero-slides/mobile.webp?width=384 384w, /api/media/hero-slides/mobile.webp?width=768 768w, /api/media/hero-slides/mobile.webp?width=1200 1200w"', $homeHtml);
            $this->assertStringContainsString('media="(max-width: 767px)"', $homeHtml);
            $this->assertStringContainsString('href="/api/media/hero-slides/desktop.webp?width=1200"', $homeHtml);
        }

        foreach (['/commander', '/connexion', '/register', '/mon-compte', '/admin', '/admin/produits'] as $privatePath) {
            $privateResponse = $this->get($privatePath)->assertOk();
            $privateResponse->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->assertStringContainsString('<meta name="robots" content="noindex,nofollow" />', $privateResponse->getContent());
            $this->assertStringNotContainsString('id="boot-overlay"', $privateResponse->getContent());
        }
    }

    private function assertSeoMetadataLengths(string $html): void
    {
        preg_match('/<title>(.*?)<\/title>/s', $html, $titleMatch);
        preg_match('/<meta name="description" content="([^"]*)" \/>/', $html, $descriptionMatch);

        $title = html_entity_decode(strip_tags($titleMatch[1] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $description = html_entity_decode($descriptionMatch[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertGreaterThanOrEqual(50, mb_strlen($title, 'UTF-8'), 'SEO title is shorter than 50 characters.');
        $this->assertLessThanOrEqual(60, mb_strlen($title, 'UTF-8'), 'SEO title is longer than 60 characters.');
        $this->assertGreaterThanOrEqual(120, mb_strlen($description, 'UTF-8'), 'SEO description is shorter than 120 characters.');
        $this->assertLessThanOrEqual(155, mb_strlen($description, 'UTF-8'), 'SEO description is longer than 155 characters.');
    }
}

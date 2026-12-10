<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SitemapTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('seo_metas');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('gammes');
        Schema::dropIfExists('products');
        Schema::dropIfExists('blog_posts');

        Schema::create('categories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('label')->nullable();
            $table->string('slug')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('seo_metas', function (Blueprint $table): void {
            $table->id();
            $table->string('page_identifier')->unique();
            $table->boolean('is_active')->default(true);
            $table->string('meta_robots')->nullable()->default('index,follow');
            $table->decimal('priority', 2, 1)->nullable();
            $table->string('changefreq')->nullable();
            $table->timestamps();
        });

        Schema::create('gammes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name')->nullable();
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('blog_posts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title')->nullable();
            $table->string('slug')->unique();
            $table->boolean('published')->default(false);
            $table->timestamps();
        });
    }

    public function test_sitemap_includes_static_pages_and_all_gammes_without_seo_meta(): void
    {
        DB::table('categories')->insert([
            'id' => 'f404b22a-c8a1-4b9e-90e0-7f6cefa31351',
            'label' => 'Orthopédique',
            'slug' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('blog_posts')->insert([
            'id' => 'f404b22a-c8a1-4b9e-90e0-7f6cefa31352',
            'title' => 'Article publié',
            'slug' => 'article-publie',
            'published' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('gammes')->insert([
            [
                'id' => 'd7157076-090f-42f5-a678-558c32035001',
                'name' => 'Collection Confort',
                'slug' => 'collection-confort',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 'd7157076-090f-42f5-a678-558c32035002',
                'name' => 'Collection Relax',
                'slug' => 'collection-relax',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $response = $this->get('/sitemap.xml')->assertOk();
        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml);

        $xml->registerXPathNamespace('sm', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $locs = array_map('strval', $xml->xpath('//sm:loc'));
        $paths = array_column(array_map('parse_url', $locs), 'path');

        foreach ([
            '/',
            '/boutique',
            '/blog',
            '/showrooms',
            '/a-propos',
            '/contact',
            '/boutique/orthopedique',
            '/blog/article-publie',
            '/gamme/collection-confort',
            '/gamme/collection-relax',
        ] as $path) {
            $this->assertContains($path, $paths);
        }

        $this->assertSame(count($locs), count(array_unique($locs)));
        foreach (array_map('parse_url', $locs) as $parsed) {
            $this->assertArrayNotHasKey('query', $parsed);
        }
    }

    public function test_sitemap_publishes_the_normalized_slug_for_a_known_broken_gamme(): void
    {
        DB::table('gammes')->insert([
            'id' => 'd7157076-090f-42f5-a678-558c32035003',
            'name' => 'Oreiller Orthopédique Relax Pillow',
            'slug' => 'oreiller-orthop-dique-relax-pillow',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->get('/sitemap.xml')->assertOk();
        $response->assertSee(
            '/gamme/oreiller-orthopedique-relax-pillow',
            false
        );
        $response->assertDontSee('/gamme/oreiller-orthop-dique-relax-pillow', false);
    }

    public function test_sitemap_lists_all_eleven_products_without_seo_meta_entries(): void
    {
        $products = [
            ['slug' => 'matelas-medico-pillow'],
            ['slug' => 'matelas-relax', 'name' => 'Matelas Relax+', 'canonical_slug' => 'matelas-relax-plus'],
            ['slug' => 'matelas-relax-pillow'],
            ['slug' => 'matelas-soft-plus'],
            ['slug' => 'matelas-tendresse-pillow'],
            ['slug' => 'matelas-tendresse-plus'],
            ['slug' => 'matelas-top-relax-matelas-viscoelastique'],
            ['slug' => 'matelas-venise-pillow'],
            ['slug' => 'matelas-venise-plus'],
            ['slug' => 'oreiller-ortho'],
            ['slug' => 'ortho-medical'],
        ];
        $now = now();

        foreach ($products as $index => $product) {
            $id = sprintf('d7157076-090f-42f5-a678-%012d', $index + 100);
            DB::table('products')->insert([
                'id' => $id,
                'name' => $product['name'] ?? null,
                'slug' => $product['slug'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $response = $this->get('/sitemap.xml')->assertOk();
        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml);

        $xml->registerXPathNamespace('sm', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $productPaths = array_values(array_filter(
            array_column(
                array_map('parse_url', array_map('strval', $xml->xpath('//sm:loc'))),
                'path'
            ),
            static fn (?string $path): bool => is_string($path) && str_starts_with($path, '/produit/')
        ));

        $this->assertCount(count($products), $productPaths);
        foreach ($products as $product) {
            $canonicalSlug = $product['canonical_slug'] ?? $product['slug'];
            $this->assertContains('/produit/' . $canonicalSlug, $productPaths);
        }
        $this->assertNotContains('/produit/matelas-relax', $productPaths);
    }

    public function test_sitemap_canonicalizes_legacy_product_slugs_and_uses_legacy_seo_meta_rules(): void
    {
        $now = now();
        DB::table('products')->insert([
            'id' => 'd7157076-090f-42f5-a678-558c32035101',
            'slug' => 'Matelas-Tendresse+',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('seo_metas')->insert([
            'page_identifier' => 'product_Matelas-Tendresse+',
            'is_active' => true,
            'meta_robots' => 'index,follow',
            'priority' => 0.5,
            'changefreq' => 'weekly',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee('/produit/matelas-tendresse-plus', false)
            ->assertDontSee('/produit/Matelas-Tendresse+', false);
    }

    public function test_sitemap_restores_plus_from_product_name_for_legacy_slug(): void
    {
        DB::table('products')->insert([
            'id' => 'd7157076-090f-42f5-a678-558c32035102',
            'name' => 'Venise+ Gold',
            'slug' => 'venise-gold',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee('/produit/venise-plus-gold', false)
            ->assertDontSee('/produit/venise-gold', false);
    }

    public function test_existing_disabled_or_noindex_static_and_gamme_entries_are_not_defaulted(): void
    {
        $now = now();
        DB::table('seo_metas')->insert([
            [
                'page_identifier' => 'home',
                'is_active' => false,
                'meta_robots' => 'index,follow',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'page_identifier' => 'boutique',
                'is_active' => false,
                'meta_robots' => 'index,follow',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'page_identifier' => 'blog',
                'is_active' => true,
                'meta_robots' => 'noindex,nofollow',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'page_identifier' => 'a-propos',
                'is_active' => true,
                'meta_robots' => 'index,follow',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'page_identifier' => 'contact',
                'is_active' => false,
                'meta_robots' => 'index,follow',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'page_identifier' => 'showrooms',
                'is_active' => true,
                'meta_robots' => 'noindex,follow',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'page_identifier' => 'gamme_disabled-gamme',
                'is_active' => false,
                'meta_robots' => 'index,follow',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'page_identifier' => 'gamme_noindex-gamme',
                'is_active' => true,
                'meta_robots' => 'noindex,follow',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'page_identifier' => 'gamme_indexable-gamme',
                'is_active' => true,
                'meta_robots' => 'index,follow',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
        DB::table('gammes')->insert([
            ['id' => 'd7157076-090f-42f5-a678-558c32035101', 'name' => 'Désactivée', 'slug' => 'disabled-gamme', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'd7157076-090f-42f5-a678-558c32035102', 'name' => 'Noindex', 'slug' => 'noindex-gamme', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'd7157076-090f-42f5-a678-558c32035103', 'name' => 'Indexable', 'slug' => 'indexable-gamme', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'd7157076-090f-42f5-a678-558c32035104', 'name' => 'Sans SEO', 'slug' => 'no-seo-gamme', 'created_at' => $now, 'updated_at' => $now],
        ]);

        $response = $this->get('/sitemap.xml')->assertOk();
        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml);

        $xml->registerXPathNamespace('sm', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $paths = array_column(
            array_map('parse_url', array_map('strval', $xml->xpath('//sm:loc'))),
            'path'
        );

        $this->assertNotContains('/', $paths);
        $this->assertNotContains('/boutique', $paths);
        $this->assertNotContains('/blog', $paths);
        $this->assertNotContains('/contact', $paths);
        $this->assertNotContains('/showrooms', $paths);
        $this->assertContains('/a-propos', $paths);
        $this->assertNotContains('/gamme/disabled-gamme', $paths);
        $this->assertNotContains('/gamme/noindex-gamme', $paths);
        $this->assertContains('/gamme/indexable-gamme', $paths);
        $this->assertContains('/gamme/no-seo-gamme', $paths);
    }

    public function test_sitemap_uses_clean_slugs_and_skips_unresolvable_canonicals(): void
    {
        DB::table('categories')->insert([
            'id' => 'f404b22a-c8a1-4b9e-90e0-7f6cefa31337',
            'label' => 'Orthopédie médicale',
            'slug' => 'orthopedie-medicale',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('products')->insert([
            'id' => 'f404b22a-c8a1-4b9e-90e0-7f6cefa31338',
            'slug' => 'fauteuil-medical-plus-confort',
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);
        DB::table('products')->insert([
            'id' => 'f404b22a-c8a1-4b9e-90e0-7f6cefa31339',
            'slug' => 'fauteuil médical & confort',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $now = now();
        DB::table('seo_metas')->insert([
            [
                'page_identifier' => 'categorie_orthopedie-medicale',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'page_identifier' => 'categorie_ancienne-categorie',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'page_identifier' => 'product_fauteuil-medical-plus-confort',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'page_identifier' => 'product_fauteuil médical & confort',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $response = $this->get('/sitemap.xml')->assertOk();
        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml);

        $xml->registerXPathNamespace('sm', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $locs = array_map('strval', $xml->xpath('//sm:loc'));
        $parsed = array_map('parse_url', $locs);

        $this->assertContains('/produit/fauteuil-medical-plus-confort', array_column($parsed, 'path'));
        $this->assertNotContains('/produit/fauteuil%20m%C3%A9dical%20%26%20confort', array_column($parsed, 'path'));
        $this->assertContains('/boutique/orthopedie-medicale', array_column($parsed, 'path'));
        $this->assertNotContains('/boutique/ancienne-categorie', array_column($parsed, 'path'));
        $this->assertSame(count($locs), count(array_unique($locs)));
        foreach ($parsed as $url) {
            $this->assertArrayNotHasKey('query', $url);
        }
        $showroomPaths = array_filter(
            array_column($parsed, 'path'),
            static fn (?string $path): bool => $path === '/showrooms'
        );
        $this->assertCount(1, $showroomPaths);

        foreach ($locs as $loc) {
            $this->assertStringNotContainsString('%', $loc);
        }

        foreach ($xml->xpath('//sm:url') as $urlEntry) {
            $loc = (string) $urlEntry->loc;
            if (str_contains($loc, '/produit/fauteuil-medical-plus-confort')) {
                $this->assertSame(
                    now()->subDay()->toAtomString(),
                    (string) $urlEntry->children('http://www.sitemaps.org/schemas/sitemap/0.9')->lastmod
                );
                return;
            }
        }

        $this->fail('Canonical product URL was not present in the sitemap.');
    }

    public function test_sitemap_works_before_the_category_slug_migration_is_applied(): void
    {
        Schema::dropIfExists('categories');
        Schema::create('categories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('label')->nullable();
            $table->timestamps();
        });

        DB::table('categories')->insert([
            'id' => 'f404b22a-c8a1-4b9e-90e0-7f6cefa31340',
            'label' => 'Orthopédie médicale',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('seo_metas')->insert([
            'page_identifier' => 'categorie_orthopedie-medicale',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee('/boutique/orthopedie-medicale', false)
            ->assertDontSee('?categorie=', false);
    }

    public function test_sitemap_excludes_missing_unpublished_noindex_entities_and_invalid_gammes(): void
    {
        $now = now();
        DB::table('products')->insert([
            ['id' => 'f404b22a-c8a1-4b9e-90e0-7f6cefa31339', 'slug' => 'published-product'],
            ['id' => 'f404b22a-c8a1-4b9e-90e0-7f6cefa31340', 'slug' => 'noindex-product'],
        ]);
        DB::table('blog_posts')->insert([
            ['id' => 'f404b22a-c8a1-4b9e-90e0-7f6cefa31341', 'slug' => 'published-post', 'published' => true],
            ['id' => 'f404b22a-c8a1-4b9e-90e0-7f6cefa31342', 'slug' => 'draft-post', 'published' => false],
        ]);
        DB::table('gammes')->insert([
            ['id' => 'd7157076-090f-42f5-a678-558c32035201', 'name' => 'Valide', 'slug' => 'valid-gamme', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'd7157076-090f-42f5-a678-558c32035202', 'name' => 'Noindex', 'slug' => 'noindex-gamme', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'd7157076-090f-42f5-a678-558c32035203', 'name' => 'Sans slug', 'slug' => '', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'd7157076-090f-42f5-a678-558c32035204', 'name' => 'Slug invalide', 'slug' => 'invalid/slug', 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('seo_metas')->insert([
            ['page_identifier' => 'product_published-product', 'is_active' => true, 'meta_robots' => 'index,follow', 'created_at' => $now, 'updated_at' => $now],
            ['page_identifier' => 'product_deleted-product', 'is_active' => true, 'meta_robots' => 'index,follow', 'created_at' => $now, 'updated_at' => $now],
            ['page_identifier' => 'product_noindex-product', 'is_active' => true, 'meta_robots' => 'noindex,follow', 'created_at' => $now, 'updated_at' => $now],
            ['page_identifier' => 'blog_published-post', 'is_active' => true, 'meta_robots' => 'index,follow', 'created_at' => $now, 'updated_at' => $now],
            ['page_identifier' => 'blog_draft-post', 'is_active' => true, 'meta_robots' => 'index,follow', 'created_at' => $now, 'updated_at' => $now],
            ['page_identifier' => 'blog_deleted-post', 'is_active' => true, 'meta_robots' => 'index,follow', 'created_at' => $now, 'updated_at' => $now],
            ['page_identifier' => 'gamme_valid-gamme', 'is_active' => true, 'meta_robots' => 'index,follow', 'created_at' => $now, 'updated_at' => $now],
            ['page_identifier' => 'gamme_noindex-gamme', 'is_active' => true, 'meta_robots' => 'noindex,follow', 'created_at' => $now, 'updated_at' => $now],
            ['page_identifier' => 'gamme_deleted-gamme', 'is_active' => true, 'meta_robots' => 'index,follow', 'created_at' => $now, 'updated_at' => $now],
            ['page_identifier' => 'unknown_stale_page', 'is_active' => true, 'meta_robots' => 'index,follow', 'created_at' => $now, 'updated_at' => $now],
        ]);

        $response = $this->get('/sitemap.xml')->assertOk();
        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml);

        $xml->registerXPathNamespace('sm', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $paths = array_column(
            array_map('parse_url', array_map('strval', $xml->xpath('//sm:loc'))),
            'path'
        );

        $this->assertContains('/produit/published-product', $paths);
        $this->assertContains('/blog/published-post', $paths);
        $this->assertContains('/gamme/valid-gamme', $paths);
        $this->assertNotContains('/produit/deleted-product', $paths);
        $this->assertNotContains('/produit/noindex-product', $paths);
        $this->assertNotContains('/blog/draft-post', $paths);
        $this->assertNotContains('/blog/deleted-post', $paths);
        $this->assertNotContains('/gamme/noindex-gamme', $paths);
        $this->assertNotContains('/gamme/deleted-gamme', $paths);
        $this->assertNotContains('/gamme/', $paths);
        $this->assertNotContains('/gamme/invalid/slug', $paths);
        $this->assertNotContains('/unknown_stale_page', $paths);

        foreach ($xml->xpath('//sm:loc') as $location) {
            $url = parse_url((string) $location);
            $uri = ($url['path'] ?? '/') . (isset($url['query']) ? '?' . $url['query'] : '');
            app('router')->getRoutes()->match(Request::create($uri, 'GET'));
        }
    }

    public function test_sitemap_does_not_duplicate_an_explicit_showrooms_entry(): void
    {
        DB::table('seo_metas')->insert([
            'page_identifier' => 'showrooms',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->get('/sitemap.xml')->assertOk();
        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml);

        $xml->registerXPathNamespace('sm', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $showroomLocations = array_map('strval', $xml->xpath('//sm:loc'));
        $showroomEntries = array_filter(
            $showroomLocations,
            static fn (string $location): bool => parse_url($location, PHP_URL_PATH) === '/showrooms'
        );
        $this->assertCount(1, $showroomEntries);
    }

    public function test_robots_fallback_uses_request_host_when_frontend_url_is_empty(): void
    {
        $hadEnvValue = array_key_exists('FRONTEND_URL', $_ENV);
        $previousEnvValue = $_ENV['FRONTEND_URL'] ?? null;
        $hadServerValue = array_key_exists('FRONTEND_URL', $_SERVER);
        $previousServerValue = $_SERVER['FRONTEND_URL'] ?? null;
        $previousProcessValue = getenv('FRONTEND_URL');

        putenv('FRONTEND_URL=');
        $_ENV['FRONTEND_URL'] = '';
        $_SERVER['FRONTEND_URL'] = '';

        try {
            $response = $this->get('https://seo.example.test/robots.txt');

            $response->assertOk();
            $response->assertSee('Sitemap: https://seo.example.test/sitemap.xml');
        } finally {
            if ($previousProcessValue === false) {
                putenv('FRONTEND_URL');
            } else {
                putenv('FRONTEND_URL=' . $previousProcessValue);
            }
            if ($hadEnvValue) {
                $_ENV['FRONTEND_URL'] = $previousEnvValue;
            } else {
                unset($_ENV['FRONTEND_URL']);
            }
            if ($hadServerValue) {
                $_SERVER['FRONTEND_URL'] = $previousServerValue;
            } else {
                unset($_SERVER['FRONTEND_URL']);
            }
        }
    }
}

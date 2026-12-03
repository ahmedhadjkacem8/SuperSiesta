<?php

namespace Tests\Feature;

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

        Schema::create('categories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('label')->nullable();
        });

        Schema::create('seo_metas', function (Blueprint $table): void {
            $table->id();
            $table->string('page_identifier')->unique();
            $table->boolean('is_active')->default(true);
            $table->decimal('priority', 2, 1)->nullable();
            $table->string('changefreq')->nullable();
            $table->timestamps();
        });
    }

    public function test_sitemap_encodes_urls_and_skips_unresolvable_category_canonicals(): void
    {
        DB::table('categories')->insert([
            'id' => 'f404b22a-c8a1-4b9e-90e0-7f6cefa31337',
            'label' => 'Orthopédie médicale',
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
                'page_identifier' => 'product_fauteuil médical & confort',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => null,
            ],
        ]);

        $response = $this->get('/sitemap.xml')->assertOk();
        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml);

        $xml->registerXPathNamespace('sm', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $locs = array_map('strval', $xml->xpath('//sm:loc'));
        $parsed = array_map('parse_url', $locs);

        $this->assertContains('/produit/fauteuil%20m%C3%A9dical%20%26%20confort', array_column($parsed, 'path'));
        $this->assertContains('categorie=orthopedie-medicale', array_column($parsed, 'query'));
        $this->assertNotContains('categorie=ancienne-categorie', array_column($parsed, 'query'));

        foreach ($xml->xpath('//sm:url') as $urlEntry) {
            $loc = (string) $urlEntry->loc;
            if (str_contains($loc, '/produit/fauteuil%20m%C3%A9dical%20%26%20confort')) {
                $this->assertSame(
                    0,
                    count($urlEntry->children('http://www.sitemaps.org/schemas/sitemap/0.9')->lastmod)
                );
                return;
            }
        }

        $this->fail('Encoded product URL was not present in the sitemap.');
    }
}

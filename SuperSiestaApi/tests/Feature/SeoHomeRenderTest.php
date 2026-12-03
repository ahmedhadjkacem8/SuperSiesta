<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class SeoHomeRenderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'seo_metas',
            'products',
            'product_sizes',
            'dimensions',
            'categories',
            'hero_slides',
            'gammes',
            'reviews',
            'blog_posts',
            'settings',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('seo_metas', function (Blueprint $table): void {
            $table->id();
            $table->string('page_identifier')->unique();
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->string('categorie')->nullable();
            $table->string('fermete')->nullable();
            $table->string('gamme')->nullable();
            $table->string('badge')->nullable();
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
        Schema::create('categories', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('label');
            $table->text('description')->nullable();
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
        Schema::create('gammes', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('name');
            $table->integer('sort_order')->default(0);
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
        Schema::create('settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key');
            $table->text('value')->nullable();
        });

        $now = now();
        $categoryLabel = 'Ortho & médical';
        DB::table('categories')->insert([
            'id' => (string) Str::uuid(),
            'label' => $categoryLabel,
            'description' => 'Soutien <script>alert(1)</script> & durable',
            'sort_order' => 1,
        ]);
        DB::table('dimensions')->insert([
            'id' => (string) Str::uuid(),
            'label' => '90x190',
            'is_standard' => true,
            'sort_order' => 1,
        ]);
        $productId = (string) Str::uuid();
        DB::table('products')->insert([
            'id' => $productId,
            'name' => 'Matelas <script>alert(1)</script> & confort',
            'slug' => 'matelas-test',
            'categorie' => $categoryLabel,
            'fermete' => 'Ferme',
            'gamme' => 'Tendresse',
            'sort_order' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('product_sizes')->insert([
            'id' => (string) Str::uuid(),
            'product_id' => $productId,
            'label' => '90x190',
            'price' => 450,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('hero_slides')->insert([
            'id' => (string) Str::uuid(),
            'title' => 'Trouvez votre confort <script>alert(1)</script> & sommeil',
            'subtitle' => 'Literie & détente',
            'cta_text' => 'Découvrir & acheter',
            'cta_link' => '/boutique?categorie=Ortho médical',
            'sort_order' => 1,
            'active' => true,
        ]);
    }

    public function test_homepage_renders_escaped_visible_content_and_absolute_links(): void
    {
        $googlebotResponse = $this->get('/', ['User-Agent' => 'Googlebot'])->assertOk();
        $browserResponse = $this->get('/', ['User-Agent' => 'Mozilla/5.0'])->assertOk();
        $this->assertSame($googlebotResponse->getContent(), $browserResponse->getContent());
        $this->assertSame('text/html; charset=UTF-8', $googlebotResponse->headers->get('Content-Type'));
        $html = $googlebotResponse->getContent();

        preg_match_all('/<h1(?:\s|>)/i', $html, $h1Matches);
        $this->assertCount(1, $h1Matches[0]);
        $this->assertStringContainsString(
            '<h1>Découvrez nos matelas, sommiers et accessoires de literie</h1>',
            $html
        );
        $this->assertStringContainsString(
            '<h2>Trouvez votre confort &lt;script&gt;alert(1)&lt;/script&gt; &amp; sommeil</h2>',
            $html
        );
        $this->assertStringContainsString('Literie &amp; détente', $html);
        $this->assertStringContainsString(
            'Matelas &lt;script&gt;alert(1)&lt;/script&gt; &amp; confort',
            $html
        );
        $this->assertStringContainsString(
            'Soutien &lt;script&gt;alert(1)&lt;/script&gt; &amp; durable',
            $html
        );
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<h2>Nos conseils</h2>', $html);
        $this->assertStringNotContainsString('<h2>Derniers Conseils', $html);
        $this->assertDoesNotMatchRegularExpression('/<(p|span)\b[^>]*>\s*<\/\1>/i', $html);
        $this->assertStringNotContainsString('<input', $html);
        $this->assertStringNotContainsString('<button', $html);
        $this->assertStringContainsString('<h2>Restez informé de nos offres</h2>', $html);
        $this->assertDoesNotMatchRegularExpression(
            '/<span\b[^>]*>[^<]*Matelas &lt;script&gt;alert\(1\)&lt;\/script&gt; &amp; confort[^<]*<\/span>/i',
            $html
        );

        preg_match_all('/\bhref="([^"]*)"/i', $html, $hrefMatches);
        $this->assertNotEmpty($hrefMatches[1]);
        $decodedHrefs = [];
        foreach ($hrefMatches[1] as $escapedHref) {
            $href = html_entity_decode($escapedHref, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $parts = parse_url($href);
            $this->assertIsArray($parts);
            $this->assertContains($parts['scheme'] ?? null, ['http', 'https']);
            $this->assertNotEmpty($parts['host'] ?? null);
            $this->assertDoesNotMatchRegularExpression('/[ \t]/', $href);
            $this->assertDoesNotMatchRegularExpression('/[\r\n]/', $href);
            $this->assertDoesNotMatchRegularExpression('/[^\x21-\x7E]/', $href);
            $decodedHrefs[] = $href;
        }

        $categoryHref = null;
        foreach ($decodedHrefs as $href) {
            $parts = parse_url($href);
            $query = [];
            parse_str($parts['query'] ?? '', $query);
            if (($query['categorie'] ?? null) === 'Ortho & médical') {
                $categoryHref = $href;
                break;
            }
        }
        $this->assertNotNull($categoryHref);
        $this->assertStringContainsString('/produit/matelas-test', implode("\n", $decodedHrefs));
    }

    public function test_homepage_omits_empty_optional_text_elements(): void
    {
        DB::table('products')->update([
            'categorie' => '',
            'fermete' => null,
            'gamme' => null,
            'badge' => null,
        ]);
        DB::table('categories')->update([
            'label' => ' ',
            'description' => null,
        ]);
        DB::table('hero_slides')->update([
            'title' => ' ',
            'subtitle' => null,
            'cta_text' => null,
            'cta_link' => null,
        ]);
        DB::table('dimensions')->update(['label' => ' ']);
        DB::table('settings')->insert([
            ['key' => 'trust_badges', 'value' => json_encode([['title' => ' ', 'sub' => '']])],
            ['key' => 'promo_cards', 'value' => json_encode([[
                'badge' => ' ',
                'title' => ' ',
                'description' => '',
                'link_text' => '',
                'link_url' => '/boutique',
            ]])],
        ]);

        $html = $this->get('/', ['User-Agent' => 'Mozilla/5.0'])
            ->assertOk()
            ->getContent();

        $this->assertDoesNotMatchRegularExpression('/<(p|span)\b[^>]*>\s*<\/\1>/i', $html);
        $this->assertStringNotContainsString('<input', $html);
        $this->assertStringNotContainsString('<button', $html);
    }
}

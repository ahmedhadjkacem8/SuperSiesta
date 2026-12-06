<?php

namespace Tests\Feature;

use App\Models\Gamme;
use App\Services\HomeSeoContent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class HomeSeoContentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        HomeSeoContent::invalidateCache();
        config([
            'home_seo.mattress_product_slugs' => ['soft-mattress', 'ortho-medical'],
            'home_seo.delivery_claim_confirmed' => false,
        ]);
        Schema::dropIfExists('showrooms');
        Schema::dropIfExists('products');
        Schema::dropIfExists('gammes');

        Schema::create('showrooms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->integer('sort_order')->default(0);
        });

        Schema::create('gammes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->integer('warranty')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('gamme')->nullable();
            $table->text('description')->nullable();
            $table->json('specs')->nullable();
            $table->timestamps();
        });
    }

    public function test_api_returns_catalogue_resolved_names_facts_and_faq(): void
    {
        $this->seedMattressData();

        $response = $this->getJson('/api/seo/home-content')->assertOk();

        $response->assertJsonPath('meta.title', config('home_seo.meta.title'))
            ->assertJsonPath('meta.description', 'Découvrez les matelas orthopédiques, ortho-médicaux et ergonomiques Super Siesta en Tunisie. Consultez nos prix.')
            ->assertJsonPath('range_names.Soft +', 'Soft+')
            ->assertJsonPath('blocks.presentation.title', 'Matelas en Tunisie – Super Siesta Officiel')
            ->assertJsonPath('blocks.guide.title', 'Comment choisir le meilleur matelas orthopédique en Tunisie ?')
            ->assertJsonPath('blocks.medico.title', 'Matelas orthopédique médical : confort et soutien')
            ->assertJsonPath('facts.medico.warranty_years', 9)
            ->assertJsonMissingPath('facts.medico.thickness_cm')
            ->assertJsonMissingPath('pending_facts');

        $faq = $response->json('faq');
        $this->assertSame(5, count($faq));
        $this->assertSame(
            'Quel est le meilleur matelas orthopédique en Tunisie ?',
            $faq[0]['question']
        );
        $this->assertStringContainsString('Soft+ et Medico+', $response->json('blocks.guide.body'));
        $this->assertStringNotContainsString('Venise', $response->json('blocks.guide.body'));
        $this->assertStringNotContainsString('livraison gratuite', $response->json('blocks.presentation.body'));
        $this->assertStringNotContainsString('livraison gratuite', $response->json('blocks.prices.body'));
        $this->assertStringNotContainsString('livraison gratuite', $response->json('meta.description'));
        $this->assertNotContains(
            'Super Siesta propose-t-elle la livraison gratuite ?',
            array_column($faq, 'question')
        );
        $this->assertStringContainsString(
            'Consultez les prix et promotions en ligne',
            $response->json('blocks.prices.body')
        );
        $this->assertStringNotContainsString('de 3 à 9 ans', $response->json('blocks.prices.body'));
    }

    public function test_cache_key_changes_when_home_seo_config_file_changes(): void
    {
        $configPath = base_path('config/home_seo.php');
        $original = file_get_contents($configPath);
        if ($original === false) {
            $this->fail('Unable to read config/home_seo.php for the cache-key test.');
        }

        $hashProperty = new \ReflectionProperty(HomeSeoContent::class, 'configFileHash');
        $before = HomeSeoContent::cacheKey();

        try {
            file_put_contents($configPath, $original . "\n// cache hash test\n");
            $hashProperty->setValue(null, null);
            $after = HomeSeoContent::cacheKey();
            $this->assertNotSame($before, $after);
        } finally {
            file_put_contents($configPath, $original);
            $hashProperty->setValue(null, null);
        }
    }

    public function test_cache_key_changes_when_schema_version_changes(): void
    {
        $builder = new \ReflectionMethod(HomeSeoContent::class, 'buildCacheKey');
        $builder->setAccessible(true);

        $current = $builder->invoke(null, HomeSeoContent::CACHE_SCHEMA_VERSION, 'config-hash', 'generation-a');
        $next = $builder->invoke(null, HomeSeoContent::CACHE_SCHEMA_VERSION + 1, 'config-hash', 'generation-a');

        $this->assertNotSame($current, $next);
    }

    public function test_evicted_invalidation_version_gets_a_new_persistent_uuid_and_cannot_reuse_old_content(): void
    {
        Cache::setDefaultDriver('array');
        $versionKey = (new \ReflectionClass(HomeSeoContent::class))
            ->getReflectionConstant('CACHE_INVALIDATION_KEY')
            ->getValue();
        Cache::forget($versionKey);
        config(['home_seo.meta.title' => 'SEO cached before eviction']);

        $service = app(HomeSeoContent::class);
        $oldContent = $service->resolve();
        $oldCacheKey = HomeSeoContent::cacheKey();
        $oldVersion = Cache::get($versionKey);
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $oldVersion
        );

        $entries = Cache::getStore()->all(false);
        $versionEntry = collect($entries)->first(
            static fn (array $entry, string $key): bool => str_ends_with($key, $versionKey)
        );
        $this->assertNotNull($versionEntry);
        $this->assertSame(0, $versionEntry['expiresAt']);

        config(['home_seo.meta.title' => 'SEO after version eviction']);
        Cache::forget($versionKey);
        $newCacheKey = HomeSeoContent::cacheKey();

        $this->assertNotSame($oldCacheKey, $newCacheKey);
        $this->assertNotSame($oldVersion, Cache::get($versionKey));
        $this->assertSame('SEO after version eviction', $service->resolve()['meta']['title']);
        $this->assertSame('SEO cached before eviction', $oldContent['meta']['title']);
        $this->assertTrue(Cache::has($oldCacheKey));
    }

    public function test_delivery_claim_is_removed_or_included_across_blocks_meta_and_faq(): void
    {
        $this->seedMattressData();
        DB::table('showrooms')->insert([
            'id' => (string) Str::uuid(),
            'name' => 'Showroom Ariana',
            'sort_order' => 1,
        ]);

        config(['home_seo.delivery_claim_confirmed' => true]);
        HomeSeoContent::invalidateCache();
        $confirmed = app(HomeSeoContent::class)->resolve();

        $this->assertStringContainsString('livraison gratuite partout en Tunisie', $confirmed['blocks']['presentation']['body']);
        $this->assertStringContainsString('livraison gratuite en Tunisie', $confirmed['blocks']['prices']['body']);
        $this->assertStringContainsString('livraison gratuite partout en Tunisie', $confirmed['blocks']['showrooms']['body']);
        $this->assertStringContainsString('livraison gratuite', $confirmed['meta']['description']);
        $this->assertContains(
            'Super Siesta propose-t-elle la livraison gratuite ?',
            array_column($confirmed['faq'], 'question')
        );

        config(['home_seo.delivery_claim_confirmed' => false]);
        HomeSeoContent::invalidateCache();
        $unconfirmed = app(HomeSeoContent::class)->resolve();

        foreach (['presentation', 'prices', 'showrooms'] as $block) {
            $this->assertStringNotContainsString('livraison gratuite', $unconfirmed['blocks'][$block]['body']);
        }
        $this->assertStringNotContainsString('livraison gratuite', $unconfirmed['meta']['description']);
        $this->assertNotContains(
            'Super Siesta propose-t-elle la livraison gratuite ?',
            array_column($unconfirmed['faq'], 'question')
        );
    }

    public function test_showroom_copy_uses_ordered_api_labels(): void
    {
        DB::table('showrooms')->insert([
            ['id' => (string) Str::uuid(), 'name' => 'Showroom Bizerte', 'sort_order' => 1],
            ['id' => (string) Str::uuid(), 'name' => 'Showroom Géant', 'sort_order' => 2],
        ]);

        $content = app(HomeSeoContent::class)->resolve();

        $this->assertStringContainsString('Showroom Bizerte et Showroom Géant', $content['blocks']['showrooms']['body']);
        $showroomFaq = collect($content['faq'])->firstWhere(
            'question',
            'Où acheter un matelas Super Siesta en Tunisie ?'
        );
        $this->assertStringContainsString('Showroom Bizerte et Showroom Géant', $showroomFaq['answer']);
        $this->assertStringNotContainsString('Tunis City sur la route de Bizerte', $content['blocks']['showrooms']['body']);
    }

    public function test_missing_product_facts_omit_their_phrases_and_faq_entries(): void
    {
        Gamme::query()->create([
            'name' => 'Medico +',
            'slug' => 'medico',
            'warranty' => null,
        ]);
        DB::table('products')->insert([
            'id' => (string) Str::uuid(),
            'name' => 'Matelas Medico+',
            'slug' => 'ortho-medical',
            'gamme' => 'Medico +',
            'description' => 'Matelas de soutien.',
            'specs' => json_encode(['Tissu respirant']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $content = app(HomeSeoContent::class)->resolve();
        $medicoBody = $content['blocks']['medico']['body'];
        $faqQuestions = array_column($content['faq'], 'question');

        $this->assertStringNotContainsString('null', strtolower($medicoBody));
        $this->assertStringNotContainsString('garantie est de', $medicoBody);
        $this->assertStringNotContainsString('25 cm', $medicoBody);
        $this->assertStringNotContainsString('Bonnell', $medicoBody);
        $this->assertStringNotContainsString('face été', $medicoBody);
        $this->assertStringContainsString('fiche produit pour le détail des caractéristiques', $medicoBody);
        $this->assertStringContainsString('ne constitue pas une certification de dispositif médical', $medicoBody);
        $this->assertNotContains('Quelle est la garantie du matelas Medico+ ?', $faqQuestions);
        $this->assertStringNotContainsString('Les garanties', $content['blocks']['prices']['body']);
    }

    public function test_medico_seo_copy_uses_the_requested_details_and_resolved_warranty(): void
    {
        $this->seedMattressData();
        DB::table('products')->where('slug', 'ortho-medical')->update([
            'specs' => json_encode([
                'Hauteur estimée autour de vingt-cinq centimètres',
                'Système de suspension à ressorts',
                'Confort toutes saisons',
            ]),
        ]);
        HomeSeoContent::invalidateCache();

        $content = app(HomeSeoContent::class)->resolve();
        $body = $content['blocks']['medico']['body'];

        $this->assertStringContainsString('Sa garantie est de 9 ans.', $body);
        $this->assertStringContainsString('fiche produit pour le détail des caractéristiques', $body);
        $this->assertStringNotContainsString('25 cm', $body);
        $this->assertStringNotContainsString('ressorts Bonnell', $body);
        $this->assertStringNotContainsString('faces été et hiver', $body);
    }

    public function test_selected_product_tokens_resolve_name_and_warranty_from_selected_product(): void
    {
        $this->seedMattressData();
        config([
            'home_seo.medico_product_slug' => 'soft-mattress',
            'home_seo.blocks.medico.body' => 'Produit :produit_name. :produit_warranty_sentence',
        ]);
        HomeSeoContent::invalidateCache();

        $body = app(HomeSeoContent::class)->resolve()['blocks']['medico']['body'];

        $this->assertSame('Produit Soft+. Sa garantie est de 3 ans.', $body);
        $this->assertStringNotContainsString(':produit_', $body);
    }

    public function test_pillow_mentioning_mattress_in_description_is_excluded_from_warranty_range(): void
    {
        $this->seedMattressData();
        Gamme::query()->create([
            'name' => 'Oreiller Relax',
            'slug' => 'oreiller-relax',
            'warranty' => 99,
        ]);
        DB::table('products')->insert([
            'id' => (string) Str::uuid(),
            'name' => 'Oreiller Relax',
            'slug' => 'oreiller-relax',
            'gamme' => 'Oreiller Relax',
            'description' => 'Oreiller conçu pour compléter le matelas.',
            'specs' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $content = app(HomeSeoContent::class)->resolve();

        $this->assertSame(['min' => 3, 'max' => 9], $content['facts']['warranty_range']);
        $this->assertStringNotContainsString('99', $content['blocks']['prices']['body']);
    }

    public function test_saving_a_new_warranty_invalidates_cached_home_seo_content(): void
    {
        $this->seedMattressData();
        $service = app(HomeSeoContent::class);
        $before = $service->resolve();

        $this->assertStringContainsString('Sa garantie est de 9 ans.', $before['blocks']['medico']['body']);

        Gamme::query()->where('name', 'Medico +')->firstOrFail()->update(['warranty' => 10]);

        $after = $service->resolve();

        $this->assertStringContainsString('Sa garantie est de 10 ans.', $after['blocks']['medico']['body']);
        $this->assertSame($before['faq'], $after['faq']);
    }

    private function seedMattressData(): void
    {
        Gamme::query()->create([
            'name' => 'Soft +',
            'slug' => 'soft',
            'warranty' => 3,
        ]);
        Gamme::query()->create([
            'name' => 'Medico +',
            'slug' => 'medico',
            'warranty' => 9,
        ]);

        DB::table('products')->insert([
            'id' => (string) Str::uuid(),
            'name' => 'Matelas Soft+',
            'slug' => 'soft-mattress',
            'gamme' => 'Soft +',
            'description' => 'Matelas ferme.',
            'specs' => json_encode(['Hauteur 22 cm', 'Garantie 3 ans']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('products')->insert([
            'id' => (string) Str::uuid(),
            'name' => 'Matelas Medico+',
            'slug' => 'ortho-medical',
            'gamme' => 'Medico +',
            'description' => 'Matelas orthopédique.',
            'specs' => json_encode([
                'Réversible : face été, face hiver',
                'Épaisseur 25 cm',
                'Ressorts bonnells section 2,3 mm',
                'Garantie 9 ans',
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

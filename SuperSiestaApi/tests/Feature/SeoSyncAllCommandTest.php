<?php

namespace Tests\Feature;

use App\Models\Gamme;
use App\Models\SeoMeta;
use App\Services\SeoJsonLdGenerator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Mockery\MockInterface;
use Tests\TestCase;

class SeoSyncAllCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('gammes');
        Schema::create('gammes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('seo_metas', function (Blueprint $table): void {
            $table->id();
            $table->string('page_identifier')->unique();
            $table->string('page_label')->nullable();
            $table->string('seoable_type')->nullable();
            $table->unsignedBigInteger('seoable_id')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description')->nullable();
            $table->text('meta_keywords')->nullable();
            $table->string('meta_robots')->nullable()->default('index,follow');
            $table->string('og_title')->nullable();
            $table->string('og_description')->nullable();
            $table->text('og_image')->nullable();
            $table->string('og_type')->nullable();
            $table->string('og_locale')->nullable();
            $table->string('twitter_card')->nullable();
            $table->string('twitter_title')->nullable();
            $table->string('twitter_description')->nullable();
            $table->text('twitter_image')->nullable();
            $table->string('json_ld_type')->nullable();
            $table->json('json_ld_data')->nullable();
            $table->integer('seo_score')->default(0);
            $table->json('recommendations')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_analyzed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('seo_score_history', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seo_meta_id');
            $table->integer('score');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function test_sync_all_command_generates_gamme_identifier_and_collection_schema(): void
    {
        Gamme::create([
            'name' => 'Collection Confort',
            'slug' => 'collection-confort',
        ]);

        $this->mock(SeoJsonLdGenerator::class, function (MockInterface $mock): void {
            $mock->shouldReceive('sync')
                ->once()
                ->withArgs(static function (
                    object $entity,
                    string $schemaType,
                    string $pageId,
                    string $pageLabel,
                    bool $force
                ): bool {
                    return $entity instanceof Gamme
                        && $schemaType === 'CollectionPage'
                        && $pageId === 'gamme_collection-confort'
                        && $pageLabel === 'Gamme : Collection Confort'
                        && !$force;
                });
        });

        $this->artisan('seo:sync-all', ['--type' => 'gammes'])
            ->assertExitCode(0);
    }

    public function test_force_sync_does_not_overwrite_existing_manual_seo_fields(): void
    {
        $gamme = Gamme::create([
            'name' => 'Collection Confort',
            'slug' => 'collection-confort',
        ]);
        $manualFields = [
            'meta_title' => 'Titre saisi manuellement',
            'meta_description' => 'Description saisie manuellement',
            'meta_keywords' => 'mot-clé manuel',
            'meta_robots' => 'noindex,nofollow',
            'og_title' => 'Titre OG manuel',
            'og_description' => 'Description OG manuelle',
            'og_image' => 'images/og-manuel.jpg',
            'og_type' => 'article',
            'og_locale' => 'fr_TN',
            'twitter_card' => 'summary',
            'twitter_title' => 'Titre Twitter manuel',
            'twitter_description' => 'Description Twitter manuelle',
            'twitter_image' => 'images/twitter-manuel.jpg',
            'json_ld_type' => 'CustomSchema',
            'json_ld_data' => ['@type' => 'CustomSchema', 'name' => 'Donnée manuelle'],
            'is_active' => false,
        ];
        $seoMeta = SeoMeta::create([
            'page_identifier' => 'gamme_collection-confort',
            'seoable_type' => Gamme::class,
            'seoable_id' => $gamme->id,
        ] + $manualFields);

        $this->artisan('seo:sync-all', ['--type' => 'gammes', '--force' => true])
            ->assertExitCode(0);

        $seoMeta->refresh();
        foreach ($manualFields as $field => $expectedValue) {
            $this->assertSame($expectedValue, $seoMeta->getAttribute($field), $field . ' was overwritten');
        }
    }
}

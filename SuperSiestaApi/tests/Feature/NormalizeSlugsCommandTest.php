<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NormalizeSlugsCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['seo_metas', 'categories', 'products', 'blog_posts', 'gammes'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('categories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('label');
            $table->string('slug')->nullable()->unique();
            $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });
        Schema::create('blog_posts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->string('slug')->unique();
            $table->timestamps();
        });
        Schema::create('gammes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });
        Schema::create('seo_metas', function (Blueprint $table): void {
            $table->id();
            $table->string('page_identifier')->unique();
            $table->string('meta_title')->nullable();
            $table->string('meta_description')->nullable();
            $table->json('json_ld_data')->nullable();
            $table->timestamps();
        });
    }

    public function test_dry_run_only_lists_invalid_existing_slugs_without_writing(): void
    {
        DB::table('products')->insert([
            [
                'id' => '00000000-0000-4000-8000-000000000001',
                'name' => 'Médico Pillow',
                'slug' => 'm-dico-pillow',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => '00000000-0000-4000-8000-000000000002',
                'name' => 'Titre complètement différent',
                'slug' => 'Matelas-Tendresse+',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => '00000000-0000-4000-8000-000000000003',
                'name' => 'Titre qui ne doit pas changer le slug',
                'slug' => 'guide-choisir-matelas',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('gammes')->insert([
            [
                'id' => '00000000-0000-4000-8000-000000000011',
                'name' => 'Top Relax Matelas Viscoélastique',
                'slug' => 'top-relax-matelas-visco-lastique',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => '00000000-0000-4000-8000-000000000012',
                'name' => 'Oreiller Orthopédique Relax Pillow',
                'slug' => 'oreiller-orthop-dique-relax-pillow',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->assertSame(0, Artisan::call('seo:normalize-slugs', ['--dry-run' => true]));

        $output = Artisan::output();
        $this->assertStringContainsString('m-dico-pillow', $output);
        $this->assertStringContainsString('medico-pillow', $output);
        $this->assertStringContainsString('Matelas-Tendresse+', $output);
        $this->assertStringContainsString('matelas-tendresse-plus', $output);
        $this->assertStringContainsString('top-relax-matelas-visco-lastique', $output);
        $this->assertStringContainsString('top-relax-matelas-viscoelastique', $output);
        $this->assertStringContainsString('oreiller-orthop-dique-relax-pillow', $output);
        $this->assertStringContainsString('oreiller-orthopedique-relax-pillow', $output);
        $this->assertStringNotContainsString('guide-choisir-matelas', $output);
        $this->assertStringContainsString('aucune donnée ne sera modifiée', mb_strtolower($output));
        $this->assertSame('m-dico-pillow', DB::table('products')->where('id', '00000000-0000-4000-8000-000000000001')->value('slug'));
        $this->assertSame('Matelas-Tendresse+', DB::table('products')->where('id', '00000000-0000-4000-8000-000000000002')->value('slug'));
        $this->assertFalse(Schema::hasTable('slug_redirects'));
    }

    public function test_dry_run_preserves_existing_seo_destination_without_overwriting_fields(): void
    {
        DB::table('products')->insert([
            'id' => '00000000-0000-4000-8000-000000000004',
            'name' => 'Matelas Relax',
            'slug' => 'Matelas-relax',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('seo_metas')->insert([
            [
                'page_identifier' => 'product_Matelas-relax',
                'meta_title' => 'Titre source administrateur',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'page_identifier' => 'product_matelas-relax',
                'meta_title' => 'Titre cible administrateur',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->assertSame(0, Artisan::call('seo:normalize-slugs', ['--dry-run' => true]));

        $output = Artisan::output();
        $this->assertStringContainsString('SeoMeta déjà présent à la destination', $output);
        $this->assertStringContainsString('conflits: meta_title', $output);
        $this->assertStringContainsString('Titre source administrateur', $output);
        $this->assertStringContainsString('Titre cible administrateur', $output);
        $this->assertSame(
            'Titre source administrateur',
            DB::table('seo_metas')->where('page_identifier', 'product_Matelas-relax')->value('meta_title')
        );
        $this->assertSame(
            'Titre cible administrateur',
            DB::table('seo_metas')->where('page_identifier', 'product_matelas-relax')->value('meta_title')
        );
    }

    public function test_dry_run_reports_safe_fields_to_merge_without_modifying_seo_meta(): void
    {
        DB::table('products')->insert([
            'id' => '00000000-0000-4000-8000-000000000005',
            'name' => 'Matelas Relax',
            'slug' => 'Matelas-relax',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('seo_metas')->insert([
            [
                'page_identifier' => 'product_Matelas-relax',
                'meta_title' => 'Titre saisi sur la source',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'page_identifier' => 'product_matelas-relax',
                'meta_title' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->assertSame(0, Artisan::call('seo:normalize-slugs', ['--dry-run' => true]));

        $output = Artisan::output();
        $this->assertStringContainsString('product_Matelas-relax → product_matelas-relax', $output);
        $this->assertStringContainsString('à copier: meta_title', $output);
        $this->assertStringContainsString('conflits: aucun', $output);
        $this->assertSame(
            'Titre saisi sur la source',
            DB::table('seo_metas')->where('page_identifier', 'product_Matelas-relax')->value('meta_title')
        );
        $this->assertNull(
            DB::table('seo_metas')->where('page_identifier', 'product_matelas-relax')->value('meta_title')
        );
    }

    public function test_dry_run_does_not_report_json_ld_url_updates_as_seo_conflicts(): void
    {
        DB::table('products')->insert([
            'id' => '00000000-0000-4000-8000-000000000006',
            'name' => 'Matelas Relax',
            'slug' => 'Matelas-relax',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('seo_metas')->insert([
            [
                'page_identifier' => 'product_Matelas-relax',
                'json_ld_data' => json_encode([
                    '@type' => 'Product',
                    'url' => 'https://example.test/produit/Matelas-relax',
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'page_identifier' => 'product_matelas-relax',
                'json_ld_data' => json_encode([
                    '@type' => 'Product',
                    'url' => 'https://example.test/produit/matelas-relax',
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->assertSame(0, Artisan::call('seo:normalize-slugs', ['--dry-run' => true]));

        $output = Artisan::output();
        $this->assertStringContainsString('product_Matelas-relax → product_matelas-relax', $output);
        $this->assertStringContainsString('à copier: aucun | conflits: aucun', $output);
    }
}

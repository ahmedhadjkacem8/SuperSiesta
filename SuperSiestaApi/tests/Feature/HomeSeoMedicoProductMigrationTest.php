<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HomeSeoMedicoProductMigrationTest extends TestCase
{
    public function test_it_adds_a_default_product_slug_to_legacy_seo_pages_and_rolls_back_cleanly(): void
    {
        Schema::create('seo_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('page_key')->unique();
            $table->string('meta_title');
            $table->string('meta_description');
            $table->string('faq_title');
            $table->timestamps();
        });
        DB::table('seo_pages')->insert([
            'page_key' => 'home',
            'meta_title' => 'Title',
            'meta_description' => 'Description',
            'faq_title' => 'FAQ',
        ]);

        $migration = require base_path('database/migrations/2026_12_05_140000_add_medico_product_slug_to_seo_pages_table.php');
        $migration->up();

        $this->assertSame(
            'ortho-medical',
            DB::table('seo_pages')->where('page_key', 'home')->value('medico_product_slug')
        );

        $migration->down();

        $this->assertFalse(Schema::hasColumn('seo_pages', 'medico_product_slug'));
        $this->assertFalse(Schema::hasTable('seo_page_medico_product_migration_state'));
    }

    public function test_it_preserves_a_product_slug_that_already_exists(): void
    {
        Schema::create('seo_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('page_key')->unique();
            $table->string('medico_product_slug')->default('custom-product');
        });

        $migration = require base_path('database/migrations/2026_12_05_140000_add_medico_product_slug_to_seo_pages_table.php');
        $migration->up();
        $migration->down();

        $this->assertTrue(Schema::hasColumn('seo_pages', 'medico_product_slug'));
        $this->assertFalse(Schema::hasTable('seo_page_medico_product_migration_state'));
    }
}

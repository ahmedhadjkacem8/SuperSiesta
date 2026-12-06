<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HomeSeoPageVersionMigrationTest extends TestCase
{
    public function test_it_adds_default_version_to_legacy_seo_pages_and_rolls_back_cleanly(): void
    {
        Schema::create('seo_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('page_key')->unique();
            $table->string('meta_title');
            $table->string('meta_description');
            $table->string('faq_title');
            $table->json('draft')->nullable();
            $table->timestamps();
        });
        DB::table('seo_pages')->insert([
            'page_key' => 'home',
            'meta_title' => 'Title',
            'meta_description' => 'Description',
            'faq_title' => 'FAQ',
        ]);

        $migration = require base_path('database/migrations/2026_12_05_124000_add_version_to_seo_pages_table.php');
        $migration->up();

        $this->assertSame(1, (int) DB::table('seo_pages')->where('page_key', 'home')->value('version'));

        $migration->down();

        $this->assertFalse(Schema::hasColumn('seo_pages', 'version'));
        $this->assertFalse(Schema::hasTable('seo_page_version_migration_state'));
    }

    public function test_it_preserves_version_when_the_existing_schema_already_has_it(): void
    {
        Schema::create('seo_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('page_key')->unique();
            $table->unsignedInteger('version')->default(7);
        });

        $migration = require base_path('database/migrations/2026_12_05_124000_add_version_to_seo_pages_table.php');
        $migration->up();
        $migration->down();

        $this->assertTrue(Schema::hasColumn('seo_pages', 'version'));
        $this->assertFalse(Schema::hasTable('seo_page_version_migration_state'));
    }
}

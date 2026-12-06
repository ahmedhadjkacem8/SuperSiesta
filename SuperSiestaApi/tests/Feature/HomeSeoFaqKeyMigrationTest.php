<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HomeSeoFaqKeyMigrationTest extends TestCase
{
    public function test_it_adds_stable_faq_keys_to_legacy_rows_and_rolls_back_cleanly(): void
    {
        Schema::create('seo_faqs', function (Blueprint $table): void {
            $table->id();
            $table->string('page_key');
            $table->unsignedInteger('position');
            $table->string('question');
            $table->text('answer');
        });

        DB::table('seo_faqs')->insert([
            ['page_key' => 'home', 'position' => 20, 'question' => 'Q2', 'answer' => 'A2'],
            ['page_key' => 'home', 'position' => 10, 'question' => 'Q1', 'answer' => 'A1'],
            ['page_key' => 'about', 'position' => 10, 'question' => 'Q1', 'answer' => 'A1'],
        ]);

        $migration = require base_path('database/migrations/2026_12_05_123000_add_faq_key_to_seo_faqs_table.php');
        $migration->up();

        $this->assertSame(
            ['about:faq-01', 'home:faq-01', 'home:faq-02'],
            DB::table('seo_faqs')
                ->orderBy('page_key')
                ->orderBy('position')
                ->get()
                ->map(static fn (object $faq): string => $faq->page_key . ':' . $faq->faq_key)
                ->all()
        );

        $migration->down();

        $this->assertFalse(Schema::hasColumn('seo_faqs', 'faq_key'));
        $this->assertFalse(Schema::hasTable('seo_faq_key_migration_state'));
    }

    public function test_it_preserves_faq_key_when_the_existing_schema_already_has_it(): void
    {
        Schema::create('seo_faqs', function (Blueprint $table): void {
            $table->id();
            $table->string('page_key');
            $table->string('faq_key');
            $table->unsignedInteger('position');
            $table->string('question');
            $table->text('answer');
            $table->unique(['page_key', 'faq_key']);
        });

        $migration = require base_path('database/migrations/2026_12_05_123000_add_faq_key_to_seo_faqs_table.php');
        $migration->up();
        $migration->down();

        $this->assertTrue(Schema::hasColumn('seo_faqs', 'faq_key'));
        $this->assertFalse(Schema::hasTable('seo_faq_key_migration_state'));
    }
}

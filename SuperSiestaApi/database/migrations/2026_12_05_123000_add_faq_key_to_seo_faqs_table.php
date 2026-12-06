<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const STATE_TABLE = 'seo_faq_key_migration_state';

    public function up(): void
    {
        if (!Schema::hasTable('seo_faqs')) {
            return;
        }

        if (!Schema::hasColumn('seo_faqs', 'faq_key')) {
            Schema::create(self::STATE_TABLE, function (Blueprint $table): void {
                $table->id();
            });
            Schema::table('seo_faqs', function (Blueprint $table): void {
                $table->string('faq_key', 100)->nullable();
            });
        } elseif (!Schema::hasTable(self::STATE_TABLE)) {
            return;
        }

        $number = 0;
        $currentPage = null;
        $faqs = DB::table('seo_faqs')
            ->orderBy('page_key')
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'page_key']);

        foreach ($faqs as $faq) {
            if ($faq->page_key !== $currentPage) {
                $currentPage = $faq->page_key;
                $number = 0;
            }

            DB::table('seo_faqs')
                ->where('id', $faq->id)
                ->whereNull('faq_key')
                ->update(['faq_key' => sprintf('faq-%02d', ++$number)]);
        }

        $hasUniqueIndex = collect(Schema::getIndexes('seo_faqs'))->contains(
            static fn (array $index): bool => $index['unique']
                && $index['columns'] === ['page_key', 'faq_key']
        );

        if (!$hasUniqueIndex) {
            Schema::table('seo_faqs', function (Blueprint $table): void {
                $table->unique(['page_key', 'faq_key']);
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::STATE_TABLE)) {
            return;
        }

        if (Schema::hasColumn('seo_faqs', 'faq_key')) {
            Schema::table('seo_faqs', function (Blueprint $table): void {
                $table->dropUnique(['page_key', 'faq_key']);
                $table->dropColumn('faq_key');
            });
        }

        Schema::drop(self::STATE_TABLE);
    }
};

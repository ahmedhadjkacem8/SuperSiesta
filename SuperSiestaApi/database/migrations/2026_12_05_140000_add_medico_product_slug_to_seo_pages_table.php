<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const STATE_TABLE = 'seo_page_medico_product_migration_state';

    public function up(): void
    {
        if (!Schema::hasTable('seo_pages') || Schema::hasColumn('seo_pages', 'medico_product_slug')) {
            return;
        }

        Schema::create(self::STATE_TABLE, function (Blueprint $table): void {
            $table->id();
        });
        Schema::table('seo_pages', function (Blueprint $table): void {
            $table->string('medico_product_slug')->default('ortho-medical');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::STATE_TABLE)) {
            return;
        }

        if (Schema::hasColumn('seo_pages', 'medico_product_slug')) {
            Schema::table('seo_pages', function (Blueprint $table): void {
                $table->dropColumn('medico_product_slug');
            });
        }

        Schema::drop(self::STATE_TABLE);
    }
};

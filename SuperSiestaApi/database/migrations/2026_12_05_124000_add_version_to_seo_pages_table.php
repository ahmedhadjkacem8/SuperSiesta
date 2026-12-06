<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const STATE_TABLE = 'seo_page_version_migration_state';

    public function up(): void
    {
        if (!Schema::hasTable('seo_pages')) {
            return;
        }

        if (!Schema::hasColumn('seo_pages', 'version')) {
            Schema::create(self::STATE_TABLE, function (Blueprint $table): void {
                $table->id();
            });
            Schema::table('seo_pages', function (Blueprint $table): void {
                $table->unsignedInteger('version')->default(1);
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::STATE_TABLE)) {
            return;
        }

        if (Schema::hasColumn('seo_pages', 'version')) {
            Schema::table('seo_pages', function (Blueprint $table): void {
                $table->dropColumn('version');
            });
        }

        Schema::drop(self::STATE_TABLE);
    }
};

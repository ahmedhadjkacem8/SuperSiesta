<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('seo_content_revisions') || Schema::hasColumn('seo_content_revisions', 'batch_id')) {
            return;
        }

        Schema::table('seo_content_revisions', function (Blueprint $table): void {
            $table->uuid('batch_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('seo_content_revisions') || !Schema::hasColumn('seo_content_revisions', 'batch_id')) {
            return;
        }

        Schema::table('seo_content_revisions', function (Blueprint $table): void {
            $table->dropIndex(['batch_id']);
            $table->dropColumn('batch_id');
        });
    }
};

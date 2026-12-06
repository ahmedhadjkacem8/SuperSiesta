<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('slug_redirects')) {
            return;
        }

        Schema::create('slug_redirects', function (Blueprint $table): void {
            $table->id();
            $table->string('entity_type', 30);
            $table->string('entity_id', 64);
            $table->string('old_slug');
            $table->string('new_slug');
            $table->timestamps();
            $table->unique(['entity_type', 'old_slug']);
            $table->index(['entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slug_redirects');
    }
};

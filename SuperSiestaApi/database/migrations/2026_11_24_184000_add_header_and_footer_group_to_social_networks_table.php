<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_networks', function (Blueprint $table) {
            $table->boolean('show_in_header')->default(false)->after('is_active');
            $table->string('footer_block_title')->nullable()->after('show_in_header');
        });
    }

    public function down(): void
    {
        Schema::table('social_networks', function (Blueprint $table) {
            $table->dropColumn(['show_in_header', 'footer_block_title']);
        });
    }
};

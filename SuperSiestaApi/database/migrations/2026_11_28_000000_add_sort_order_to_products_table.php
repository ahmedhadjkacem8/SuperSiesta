<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->integer('sort_order')->default(0);
        });

        $productIds = DB::table('products')
            ->orderBy('created_at')
            ->orderBy('id')
            ->pluck('id');

        foreach ($productIds as $index => $productId) {
            DB::table('products')
                ->where('id', $productId)
                ->update(['sort_order' => $index]);
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('sort_order');
        });
    }
};

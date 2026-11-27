<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_items', function (Blueprint $table): void {
            $table->unsignedInteger('display_order')->nullable();
            $table->index(['category_id', 'type', 'display_order'], 'catalog_items_category_order_index');
        });
    }

    public function down(): void
    {
        Schema::table('catalog_items', function (Blueprint $table): void {
            $table->dropIndex('catalog_items_category_order_index');
            $table->dropColumn('display_order');
        });
    }
};

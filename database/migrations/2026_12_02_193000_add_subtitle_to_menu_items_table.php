<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Añade soporte opcional de subtítulo corto a los elementos de menú.
     */
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->string('subtitle', 100)->nullable()->after('title');
        });
    }

    /**
     * Revierte la columna de subtítulo en los elementos de menú.
     */
    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropColumn('subtitle');
        });
    }
};

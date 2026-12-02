<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Añade la columna JSON `screenshots` a la tabla de elementos descargables
     * para almacenar capturas de interfaz y vistas previas del recurso sin sobrescribir su icono SVG (`featured_image`).
     */
    public function up(): void
    {
        $table = (string) config('downloads.tables.items', 'download_items');

        if (Schema::hasTable($table) && !Schema::hasColumn($table, 'screenshots')) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->json('screenshots')->nullable()->after('featured_image');
            });
        }
    }

    public function down(): void
    {
        $table = (string) config('downloads.tables.items', 'download_items');

        if (Schema::hasTable($table) && Schema::hasColumn($table, 'screenshots')) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn('screenshots');
            });
        }
    }
};

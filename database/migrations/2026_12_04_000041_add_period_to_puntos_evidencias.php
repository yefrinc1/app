<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('puntos_evidencias', function (Blueprint $table) {
            $table->string('clave_periodo', 40)->nullable()->after('mision_id');
            $table->index(['cliente_id', 'mision_id', 'clave_periodo'], 'puntos_evidencias_periodo_index');
        });
    }

    public function down(): void
    {
        Schema::table('puntos_evidencias', function (Blueprint $table) {
            $table->dropIndex('puntos_evidencias_periodo_index');
            $table->dropColumn('clave_periodo');
        });
    }
};

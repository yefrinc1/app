<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('puntos_misiones', function (Blueprint $table) {
            $table->text('url_accion')->nullable()->after('instrucciones');
        });

        Schema::create('puntos_progresos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->foreignId('mision_id')->constrained('puntos_misiones')->cascadeOnDelete();
            $table->string('clave_periodo')->unique();
            $table->string('estado', 20)->default('disponible')->index();
            $table->json('metadata')->nullable();
            $table->timestamp('completado_at');
            $table->timestamp('reclamado_at')->nullable();
            $table->timestamps();
            $table->index(['cliente_id', 'mision_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('puntos_progresos');
        Schema::table('puntos_misiones', fn (Blueprint $table) => $table->dropColumn('url_accion'));
    }
};

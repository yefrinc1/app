<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL puede dejar tablas creadas si falla una llave foránea durante un
        // primer intento. Como la migración sigue pendiente, se limpia solamente
        // este módulo nuevo antes de volver a construirlo completo.
        Schema::dropIfExists('puntos_evidencias');
        Schema::dropIfExists('puntos_movimientos');
        Schema::dropIfExists('puntos_canjes');
        Schema::dropIfExists('puntos_recompensas');
        Schema::dropIfExists('puntos_misiones');

        Schema::create('puntos_misiones', function (Blueprint $table) {
            $table->id();
            $table->string('codigo')->unique();
            $table->string('titulo');
            $table->text('descripcion');
            $table->text('instrucciones')->nullable();
            $table->string('icono', 80)->default('fa-solid fa-star');
            $table->unsignedInteger('puntos');
            $table->string('frecuencia', 30)->default('una_vez');
            $table->boolean('requiere_evidencia')->default(false);
            $table->boolean('activa')->default(true)->index();
            $table->unsignedInteger('orden')->default(0);
            $table->timestamp('inicia_at')->nullable();
            $table->timestamp('termina_at')->nullable();
            $table->timestamps();
        });

        Schema::create('puntos_recompensas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->text('descripcion');
            $table->string('icono', 80)->default('fa-solid fa-gift');
            $table->unsignedInteger('costo_puntos');
            $table->unsignedInteger('stock')->nullable();
            $table->boolean('activa')->default(true)->index();
            $table->unsignedInteger('orden')->default(0);
            $table->timestamps();
        });

        Schema::create('puntos_canjes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->foreignId('recompensa_id')->constrained('puntos_recompensas');
            $table->unsignedInteger('puntos');
            $table->string('estado', 30)->default('pendiente')->index();
            $table->text('notas')->nullable();
            $table->foreignId('entregado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('entregado_at')->nullable();
            $table->timestamp('cancelado_at')->nullable();
            $table->timestamps();
        });

        Schema::create('puntos_movimientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->foreignId('mision_id')->nullable()->constrained('puntos_misiones')->nullOnDelete();
            $table->foreignId('canje_id')->nullable()->constrained('puntos_canjes')->nullOnDelete();
            $table->integer('puntos');
            $table->string('tipo', 30)->index();
            $table->string('descripcion');
            $table->string('clave_idempotencia')->unique();
            $table->json('metadata')->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['cliente_id', 'created_at']);
        });

        Schema::create('puntos_evidencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->foreignId('mision_id')->constrained('puntos_misiones');
            $table->string('archivo_path');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('tamano_bytes');
            $table->text('comentario')->nullable();
            $table->string('estado', 30)->default('en_revision')->index();
            $table->text('motivo_rechazo')->nullable();
            $table->foreignId('revisado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revisado_at')->nullable();
            $table->timestamps();
            $table->index(['cliente_id', 'mision_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('puntos_evidencias');
        Schema::dropIfExists('puntos_movimientos');
        Schema::dropIfExists('puntos_canjes');
        Schema::dropIfExists('puntos_recompensas');
        Schema::dropIfExists('puntos_misiones');
    }
};

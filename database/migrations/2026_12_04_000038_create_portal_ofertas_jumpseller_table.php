<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_ofertas_jumpseller', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('jumpseller_product_id');
            $table->unsignedBigInteger('jumpseller_variant_id')->default(0);
            $table->string('nombre');
            $table->text('imagen')->nullable();
            $table->string('tipo_cuenta', 30)->nullable();
            $table->string('consola', 30)->nullable();
            $table->decimal('precio', 12, 2)->default(0);
            $table->decimal('precio_comparacion', 12, 2)->nullable();
            $table->text('url')->nullable();
            $table->boolean('activo')->default(true)->index();
            $table->timestamp('sincronizado_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['jumpseller_product_id', 'jumpseller_variant_id'],
                'portal_ofertas_producto_variante_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_ofertas_jumpseller');
    }
};

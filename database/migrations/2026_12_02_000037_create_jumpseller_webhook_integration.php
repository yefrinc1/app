<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            $table->unsignedBigInteger('jumpseller_order_id')->nullable()->after('canal_venta');
            $table->string('jumpseller_store_code', 100)->nullable()->after('jumpseller_order_id');
            $table->unique(
                ['jumpseller_store_code', 'jumpseller_order_id'],
                'pedidos_jumpseller_order_unique'
            );
        });

        Schema::create('jumpseller_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event', 100);
            $table->string('store_code', 100);
            $table->unsignedBigInteger('external_order_id');
            $table->json('payload');
            $table->string('status', 20)->default('received');
            $table->unsignedInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->foreignId('pedido_id')->nullable()->constrained('pedidos')->nullOnDelete();
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['store_code', 'event', 'external_order_id'],
                'jumpseller_events_order_unique'
            );
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jumpseller_webhook_events');

        Schema::table('pedidos', function (Blueprint $table) {
            $table->dropUnique('pedidos_jumpseller_order_unique');
            $table->dropColumn(['jumpseller_order_id', 'jumpseller_store_code']);
        });
    }
};

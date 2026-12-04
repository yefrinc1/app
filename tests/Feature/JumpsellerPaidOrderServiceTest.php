<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\JumpsellerWebhookEvent;
use App\Models\User;
use App\Services\JumpsellerApiService;
use App\Services\JumpsellerPaidOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class JumpsellerPaidOrderServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_paid_order_with_mapped_variant_and_external_total(): void
    {
        $user = User::factory()->create();
        config()->set('services.jumpseller.system_user_id', $user->id);
        config()->set('services.jumpseller.options', [
            'account' => 10,
            'primary' => 11,
            'secondary' => 12,
            'console' => 20,
            'ps4' => 21,
            'ps5' => 22,
        ]);

        $this->mock(JumpsellerApiService::class, function (MockInterface $mock) {
            $mock->shouldReceive('getProductoId')->once()->with(100)->andReturn([
                'product' => [
                    'id' => 100,
                    'name' => 'EA SPORTS FC 27',
                    'variants' => [[
                        'id' => 200,
                        'price' => 100000,
                        'options' => [
                            ['product_option_id' => 10, 'product_option_value_id' => 11],
                            ['product_option_id' => 20, 'product_option_value_id' => 22],
                        ],
                    ]],
                ],
            ]);
        });

        $clienteExistente = Cliente::create([
            'nombre'=>'Cliente Prueba',
            'email'=>'cliente@example.com',
            'telefono'=>'573001234567',
        ]);

        $event = JumpsellerWebhookEvent::create([
            'event' => 'order_paid',
            'store_code' => 'mrjuegoz',
            'external_order_id' => 98765,
            'status' => 'processing',
            'received_at' => now(),
            'payload' => [
                'order' => [
                    'id' => 98765,
                    'created_at' => '2026-12-02T10:30:00-05:00',
                    'updated_at' => '2026-12-02T10:35:00-05:00',
                    'currency' => 'COP',
                    'total' => 180000,
                    'payment_method_name' => 'Mercado Pago',
                    'customer' => [
                        'name' => 'Cliente',
                        'surname' => 'Prueba',
                        'email' => 'CLIENTE@EXAMPLE.COM',
                        'phone' => '+57 300 123 4567',
                    ],
                    'products' => [[
                        'id' => 100,
                        'variant_id' => 200,
                        'qty' => 2,
                        'price' => 100000,
                    ]],
                ],
            ],
        ]);

        $pedido = app(JumpsellerPaidOrderService::class)->process($event);

        $this->assertSame('jumpseller', $pedido->canal_venta);
        $this->assertSame('pagado', $pedido->estado_pago);
        $this->assertSame('en_proceso', $pedido->estado);
        $this->assertSame('180000.00', $pedido->total);
        $this->assertSame('20000.00', $pedido->descuento);
        $this->assertSame(98765, (int) $pedido->jumpseller_order_id);
        $this->assertSame($clienteExistente->id, $pedido->cliente_id);
        $this->assertDatabaseHas('pedido_detalles', [
            'pedido_id' => $pedido->id,
            'juego' => 'EA SPORTS FC 27',
            'tipo_cuenta' => 'Primaria',
            'consola' => 'PS5',
            'cantidad' => 2,
        ]);
        $this->assertDatabaseHas('pedido_pagos', [
            'pedido_id' => $pedido->id,
            'valor_bruto' => 180000,
            'estado' => 'aprobado',
        ]);
        $this->assertDatabaseHas('clientes', [
            'email' => 'cliente@example.com',
            'codigo_pais' => '57',
            'telefono' => '3001234567',
        ]);
        $this->assertDatabaseCount('clientes', 1);
        $this->assertDatabaseHas('jumpseller_webhook_events', [
            'id' => $event->id,
            'status' => 'processed',
            'pedido_id' => $pedido->id,
        ]);
    }
}

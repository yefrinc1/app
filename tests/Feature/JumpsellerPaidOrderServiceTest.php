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
            'nombre' => 'Cliente Prueba',
            'email' => 'cliente@example.com',
            'telefono' => '573001234567',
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

    public function test_it_reuses_client_by_phone_when_email_is_new_and_completes_missing_data(): void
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
            $mock->shouldReceive('getProductoId')->once()->with(101)->andReturn([
                'product' => [
                    'id' => 101,
                    'name' => 'Juego de prueba',
                    'variants' => [[
                        'id' => 201,
                        'price' => 50000,
                        'options' => [
                            ['product_option_id' => 10, 'product_option_value_id' => 11],
                            ['product_option_id' => 20, 'product_option_value_id' => 22],
                        ],
                    ]],
                ],
            ]);
        });

        $clienteExistente = Cliente::create([
            'nombre' => null,
            'codigo_pais' => '+57',
            'telefono' => '(300) 765-4321',
            'email' => null,
        ]);

        $event = JumpsellerWebhookEvent::create([
            'event' => 'order_paid',
            'store_code' => 'mrjuegoz',
            'external_order_id' => 98766,
            'status' => 'processing',
            'received_at' => now(),
            'payload' => [
                'order' => [
                    'id' => 98766,
                    'created_at' => '2026-12-07T10:30:00-05:00',
                    'updated_at' => '2026-12-07T10:35:00-05:00',
                    'currency' => 'COP',
                    'total' => 50000,
                    'payment_method_name' => 'Mercado Pago',
                    'customer' => [
                        'name' => 'Laura',
                        'surname' => 'Gómez',
                        'email' => 'laura@example.com',
                        'phone' => '+57 300 765 4321',
                    ],
                    'products' => [[
                        'id' => 101,
                        'variant_id' => 201,
                        'qty' => 1,
                        'price' => 50000,
                    ]],
                ],
            ],
        ]);

        $pedido = app(JumpsellerPaidOrderService::class)->process($event);

        $this->assertSame($clienteExistente->id, $pedido->cliente_id);
        $this->assertDatabaseCount('clientes', 1);
        $this->assertDatabaseHas('clientes', [
            'id' => $clienteExistente->id,
            'nombre' => 'Laura Gómez',
            'codigo_pais' => '57',
            'telefono' => '3007654321',
            'email' => 'laura@example.com',
        ]);
    }

    public function test_it_preserves_uruguay_country_code_from_jumpseller_order(): void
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
            $mock->shouldReceive('getProductoId')->once()->with(102)->andReturn([
                'product' => [
                    'id' => 102,
                    'name' => 'Juego internacional',
                    'variants' => [[
                        'id' => 202,
                        'price' => 60000,
                        'options' => [
                            ['product_option_id' => 10, 'product_option_value_id' => 11],
                            ['product_option_id' => 20, 'product_option_value_id' => 22],
                        ],
                    ]],
                ],
            ]);
        });

        $event = JumpsellerWebhookEvent::create([
            'event' => 'order_paid',
            'store_code' => 'mrjuegoz',
            'external_order_id' => 98767,
            'status' => 'processing',
            'received_at' => now(),
            'payload' => [
                'order' => [
                    'id' => 98767,
                    'created_at' => '2026-12-09T10:30:00-05:00',
                    'updated_at' => '2026-12-09T10:35:00-05:00',
                    'currency' => 'COP',
                    'total' => 60000,
                    'payment_method_name' => 'Mercado Pago',
                    'customer' => [
                        'name' => 'Cliente',
                        'surname' => 'Uruguay',
                        'email' => 'uruguay@example.com',
                        'phone' => '+598 99 123 456',
                    ],
                    'billing_address' => [
                        'country' => 'Uruguay',
                        'country_code' => 'UY',
                    ],
                    'products' => [[
                        'id' => 102,
                        'variant_id' => 202,
                        'qty' => 1,
                        'price' => 60000,
                    ]],
                ],
            ],
        ]);

        $pedido = app(JumpsellerPaidOrderService::class)->process($event);

        $this->assertDatabaseHas('clientes', [
            'id' => $pedido->cliente_id,
            'codigo_pais' => '598',
            'telefono' => '99123456',
            'email' => 'uruguay@example.com',
        ]);
        $this->assertDatabaseMissing('clientes', [
            'id' => $pedido->cliente_id,
            'codigo_pais' => '57',
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\InstalacionEvidencia;
use App\Models\Notificaciones;
use App\Models\Pedido;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramBotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'telegram.enabled' => true,
            'telegram.bot_token' => 'token-prueba',
            'telegram.chat_id' => '123456',
            'telegram.webhook_secret' => 'secreto-prueba',
        ]);
    }

    public function test_al_crear_una_notificacion_se_envia_a_telegram(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);

        Notificaciones::create([
            'tipo' => 'crear_codigos',
            'juego' => 'FIFA 26',
            'mensaje' => 'Se necesita crear codigos',
        ]);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/bottoken-prueba/sendMessage')
                && $request['chat_id'] === '123456'
                && str_contains($request['text'], 'Nueva notificación')
                && str_contains($request['text'], 'FIFA 26');
        });
    }

    public function test_el_resumen_del_dia_se_envia_aunque_no_haya_ventas(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);

        $this->artisan('telegram:resumen-dia', ['--fecha' => '2026-12-11'])
            ->expectsOutputToContain('Resumen del día enviado')
            ->assertSuccessful();

        Http::assertSent(function ($request) {
            return str_contains($request['text'], 'Cierre del día 11/12/2026')
                && str_contains($request['text'], 'Ingresos');
        });
    }

    public function test_el_webhook_rechaza_un_secreto_invalido(): void
    {
        $this->postJson('/api/webhooks/telegram', $this->update('/hoy'), [
            'X-Telegram-Bot-Api-Secret-Token' => 'otro',
        ])->assertUnauthorized();
    }

    public function test_hoy_responde_el_avance_del_dia(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
        Carbon::setTestNow(Carbon::parse('2026-12-11 15:00:00', 'America/Bogota'));

        $this->postJson('/api/webhooks/telegram', $this->update('/hoy@MrJuegozBot'), $this->headers())
            ->assertOk();

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'sendMessage')
                && str_contains($request['text'], 'Hoy 11/12/2026')
                && str_contains($request['text'], 'Ingresos');
        });
    }

    public function test_pendientes_lista_pedidos_pagados_sin_entregar(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);

        $usuario = User::factory()->create();
        $cliente = Cliente::create(['nombre' => 'Cliente Telegram', 'telefono' => '3001112233']);
        $pedido = Pedido::create([
            'cliente_id' => $cliente->id,
            'canal_venta' => 'manual',
            'moneda' => 'COP',
            'total' => 180000,
            'estado_pago' => 'pagado',
            'estado_entrega' => 'pendiente',
            'estado' => 'en_proceso',
            'creado_por' => $usuario->id,
        ]);
        $pedido->update(['codigo' => 'PED-TEL-'.$pedido->id]);

        InstalacionEvidencia::create([
            'cliente_id' => $cliente->id,
            'tipo_archivo' => 'imagen',
            'archivo_path' => 'evidencias/prueba.jpg',
            'nombre_original' => 'prueba.jpg',
            'mime_type' => 'image/jpeg',
            'tamano_bytes' => 100,
            'estado' => 'en_revision',
            'declaracion_aceptada' => true,
            'enviado_at' => now(),
        ]);

        $this->postJson('/api/webhooks/telegram', $this->update('/pendientes'), $this->headers())
            ->assertOk();

        Http::assertSent(function ($request) use ($pedido) {
            return str_contains($request->url(), 'sendMessage')
                && str_contains($request['text'], 'Pendientes')
                && str_contains($request['text'], 'PED-TEL-'.$pedido->id)
                && str_contains($request['text'], 'Garantías por revisar');
        });
    }

    public function test_ignora_comandos_de_otro_chat(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);

        $this->postJson('/api/webhooks/telegram', $this->update('/hoy', 999), $this->headers())
            ->assertOk();

        Http::assertNothingSent();
    }

    public function test_el_polling_procesa_un_comando(): void
    {
        Http::fake(function ($request) {
            if (str_contains($request->url(), 'getUpdates')) {
                return Http::response([
                    'ok' => true,
                    'result' => [$this->update('/mes')],
                ]);
            }

            return Http::response(['ok' => true]);
        });

        $this->artisan('telegram:comandos')->assertSuccessful();

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'sendMessage')
                && str_contains($request['text'], 'Resumen del mes');
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function update(string $texto, int $chatId = 123456): array
    {
        return [
            'update_id' => 88,
            'message' => [
                'message_id' => 1,
                'chat' => ['id' => $chatId, 'type' => 'private'],
                'text' => $texto,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return ['X-Telegram-Bot-Api-Secret-Token' => 'secreto-prueba'];
    }
}

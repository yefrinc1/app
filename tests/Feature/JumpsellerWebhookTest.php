<?php

namespace Tests\Feature;

use App\Jobs\ProcessJumpsellerPaidOrder;
use App\Models\JumpsellerWebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class JumpsellerWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.jumpseller.webhook_token', 'webhook-secret');
        config()->set('services.jumpseller.store_code', 'mrjuegoz');
    }

    public function test_it_accepts_a_signed_paid_order_only_once(): void
    {
        Queue::fake();
        $content = json_encode($this->payload(), JSON_UNESCAPED_SLASHES);
        $headers = $this->headers($content);

        $this->call('POST', '/api/webhooks/jumpseller/order-paid', [], [], [], $headers, $content)
            ->assertAccepted();
        $this->call('POST', '/api/webhooks/jumpseller/order-paid', [], [], [], $headers, $content)
            ->assertAccepted();

        $this->assertDatabaseCount('jumpseller_webhook_events', 1);
        $event = JumpsellerWebhookEvent::firstOrFail();
        Queue::assertPushed(ProcessJumpsellerPaidOrder::class, 1);
        Queue::assertPushed(fn (ProcessJumpsellerPaidOrder $job) => $job->eventId === $event->id);
    }

    public function test_it_rejects_an_invalid_signature(): void
    {
        Queue::fake();
        $content = json_encode($this->payload(), JSON_UNESCAPED_SLASHES);
        $headers = $this->headers($content);
        $headers['HTTP_JUMPSELLER_HMAC_SHA256'] = 'invalid-signature';

        $this->call('POST', '/api/webhooks/jumpseller/order-paid', [], [], [], $headers, $content)
            ->assertUnauthorized();

        $this->assertDatabaseCount('jumpseller_webhook_events', 0);
        Queue::assertNothingPushed();
    }

    private function headers(string $content): array
    {
        return [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_JUMPSELLER_STORE_CODE' => 'mrjuegoz',
            'HTTP_JUMPSELLER_EVENT' => 'order_paid',
            'HTTP_JUMPSELLER_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $content, 'webhook-secret', true)),
        ];
    }

    private function payload(): array
    {
        return [
            'order' => [
                'id' => 98765,
                'created_at' => '2026-12-02T10:30:00-05:00',
                'updated_at' => '2026-12-02T10:35:00-05:00',
                'status' => 'Paid',
                'currency' => 'COP',
                'total' => 180000,
                'payment_method_name' => 'Mercado Pago',
                'customer' => [
                    'name' => 'Cliente',
                    'surname' => 'Prueba',
                    'email' => 'cliente@example.com',
                    'phone' => '3001234567',
                ],
                'products' => [[
                    'id' => 100,
                    'variant_id' => 200,
                    'name' => 'Juego de prueba',
                    'qty' => 2,
                    'price' => 100000,
                ]],
            ],
        ];
    }
}

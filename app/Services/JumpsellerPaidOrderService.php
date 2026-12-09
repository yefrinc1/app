<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\JumpsellerWebhookEvent;
use App\Models\Pedido;
use App\Models\PedidoHistorial;
use App\Models\PedidoPago;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class JumpsellerPaidOrderService
{
    public function __construct(
        private readonly JumpsellerApiService $jumpseller,
        private readonly PedidoTotalesService $totales,
    ) {}

    public function process(JumpsellerWebhookEvent $event): Pedido
    {
        $order = $event->payload['order'] ?? null;

        if (! is_array($order) || (int) ($order['id'] ?? 0) !== (int) $event->external_order_id) {
            throw new RuntimeException('El evento no contiene un pedido válido.');
        }

        $systemUser = User::find(config('services.jumpseller.system_user_id'));
        if (! $systemUser) {
            throw new RuntimeException('JUMPSELLER_SYSTEM_USER_ID no corresponde a un usuario existente.');
        }

        $details = $this->mapDetails($order['products'] ?? []);
        $detailsSubtotal = round(array_sum(array_column($details, 'subtotal')), 2);
        $externalTotal = $this->money($order['total'] ?? null, 'total del pedido');

        if ($externalTotal > $detailsSubtotal + 0.01) {
            throw new RuntimeException(
                'El total de Jumpseller es mayor al valor de los productos. Revise impuestos o costos de envío.'
            );
        }

        $orderDiscount = max(0, round($detailsSubtotal - $externalTotal, 2));
        $currency = Str::upper((string) ($order['currency'] ?? 'COP'));
        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new RuntimeException('La moneda recibida desde Jumpseller no es válida.');
        }

        return DB::transaction(function () use (
            $event, $order, $details, $orderDiscount, $externalTotal, $currency, $systemUser
        ) {
            $existing = Pedido::query()
                ->where('jumpseller_store_code', $event->store_code)
                ->where('jumpseller_order_id', $event->external_order_id)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $event->update([
                    'status' => 'processed',
                    'pedido_id' => $existing->id,
                    'processed_at' => now(),
                    'error' => null,
                ]);

                return $existing;
            }

            $client = $this->resolveClient($order);
            $orderDate = $this->date($order['created_at'] ?? null);

            $pedido = Pedido::create([
                'cliente_id' => $client->id,
                'canal_venta' => 'jumpseller',
                'jumpseller_order_id' => $event->external_order_id,
                'jumpseller_store_code' => $event->store_code,
                'moneda' => $currency,
                'descuento' => $orderDiscount,
                'estado' => 'pendiente',
                'observaciones' => 'Creado automáticamente desde el pedido #'.$event->external_order_id.' de Jumpseller.',
                'creado_por' => $systemUser->id,
            ]);

            $pedido->forceFill(['created_at' => $orderDate])->saveQuietly();
            $pedido->update([
                'codigo' => 'PED-'.$orderDate->format('Ymd').'-'.str_pad((string) $pedido->id, 6, '0', STR_PAD_LEFT),
            ]);

            foreach ($details as $detail) {
                $pedido->detalles()->create($detail);
            }

            $reference = 'JS-'.$event->store_code.'-'.$event->external_order_id;
            PedidoPago::create([
                'pedido_id' => $pedido->id,
                'metodo_pago' => (string) ($order['payment_method_name'] ?? 'Jumpseller'),
                'valor_bruto' => $externalTotal,
                'moneda' => $currency,
                'fecha_pago' => $this->date($order['updated_at'] ?? $order['created_at'] ?? null),
                'referencia' => $reference,
                'referencia_normalizada' => preg_replace('/[^A-Z0-9]/', '', Str::upper($reference)),
                'estado' => 'aprobado',
                'observaciones' => 'Pago confirmado por el webhook order_paid de Jumpseller.',
                'registrado_por' => $systemUser->id,
                'aprobado_por' => $systemUser->id,
                'aprobado_at' => now(),
            ]);

            PedidoHistorial::create([
                'pedido_id' => $pedido->id,
                'usuario_id' => $systemUser->id,
                'evento' => 'pedido_creado_jumpseller',
                'descripcion' => "Se creó automáticamente el pedido {$pedido->codigo} desde Jumpseller.",
                'datos_nuevos' => [
                    'jumpseller_order_id' => $event->external_order_id,
                    'store_code' => $event->store_code,
                    'detalles' => count($details),
                    'total' => $externalTotal,
                ],
            ]);

            $pedido = $this->totales->recalcular($pedido);

            $event->update([
                'status' => 'processed',
                'pedido_id' => $pedido->id,
                'processed_at' => now(),
                'error' => null,
            ]);

            return $pedido;
        });
    }

    private function mapDetails(mixed $products): array
    {
        if (! is_array($products) || $products === []) {
            throw new RuntimeException('El pedido de Jumpseller no contiene productos.');
        }

        $details = [];
        foreach ($products as $line) {
            $productId = (int) ($line['id'] ?? $line['product_id'] ?? 0);
            $variantId = (int) ($line['variant_id'] ?? 0);
            $quantity = (int) ($line['qty'] ?? $line['quantity'] ?? 0);

            if ($productId < 1 || $variantId < 1 || $quantity < 1) {
                throw new RuntimeException('Uno de los productos del pedido no tiene producto, variante o cantidad válida.');
            }

            $response = $this->jumpseller->getProductoId($productId);
            $product = $response['product'] ?? null;
            if (! is_array($product)) {
                throw new RuntimeException("No se pudo consultar el producto {$productId} en Jumpseller.");
            }

            $variant = collect($product['variants'] ?? [])->first(
                fn ($candidate) => (int) ($candidate['id'] ?? 0) === $variantId
            );
            if (! is_array($variant)) {
                throw new RuntimeException("La variante {$variantId} no pertenece al producto {$productId}.");
            }

            [$accountType, $console] = $this->mapVariant($variant, $variantId);
            $unitPrice = $this->money($line['price'] ?? $variant['price'] ?? null, "precio de la variante {$variantId}");
            $subtotal = round($unitPrice * $quantity, 2);

            $details[] = [
                'juego' => trim((string) ($product['name'] ?? $line['name'] ?? '')),
                'tipo_cuenta' => $accountType,
                'consola' => $console,
                'cantidad' => $quantity,
                'precio_unitario' => $unitPrice,
                'descuento' => 0,
                'subtotal' => $subtotal,
                'estado' => 'pendiente',
                'observaciones' => "Producto Jumpseller {$productId}, variante {$variantId}.",
            ];

            if ($details[array_key_last($details)]['juego'] === '') {
                throw new RuntimeException("El producto {$productId} no tiene nombre.");
            }
        }

        return $details;
    }

    private function mapVariant(array $variant, int $variantId): array
    {
        $ids = config('services.jumpseller.options');
        foreach (['account', 'primary', 'secondary', 'console', 'ps4', 'ps5'] as $key) {
            if (empty($ids[$key])) {
                throw new RuntimeException("Falta configurar la opción de Jumpseller: {$key}.");
            }
        }

        $account = null;
        $console = null;
        foreach ($variant['options'] ?? [] as $option) {
            if ((string) ($option['product_option_id'] ?? '') === (string) $ids['account']) {
                $account = (string) ($option['product_option_value_id'] ?? '');
            }
            if ((string) ($option['product_option_id'] ?? '') === (string) $ids['console']) {
                $console = (string) ($option['product_option_value_id'] ?? '');
            }
        }

        $accountType = match ($account) {
            (string) $ids['primary'] => 'Primaria',
            (string) $ids['secondary'] => 'Secundaria',
            default => null,
        };
        $consoleName = match ($console) {
            (string) $ids['ps4'] => 'PS4',
            (string) $ids['ps5'] => 'PS5',
            default => null,
        };

        if (! $accountType || ! $consoleName) {
            throw new RuntimeException("La variante {$variantId} no tiene tipo de cuenta y consola reconocibles.");
        }

        return [$accountType, $consoleName];
    }

    private function resolveClient(array $order): Cliente
    {
        $customer = is_array($order['customer'] ?? null) ? $order['customer'] : [];
        $billing = is_array($order['billing_address'] ?? null) ? $order['billing_address'] : [];
        $shipping = is_array($order['shipping_address'] ?? null) ? $order['shipping_address'] : [];
        $email = mb_strtolower(trim((string) ($customer['email'] ?? $billing['email'] ?? '')));
        [$countryCode, $phone, $fullPhone] = $this->normalizePhone(
            $customer['phone'] ?? $billing['phone'] ?? $shipping['phone'] ?? null,
            $customer['phone_prefix'] ?? $billing['phone_prefix'] ?? $shipping['phone_prefix'] ?? null,
            $billing['country_code'] ?? $shipping['country_code'] ?? null,
        );
        $firstName = trim((string) ($customer['name'] ?? $billing['name'] ?? ''));
        $lastName = trim((string) ($customer['surname'] ?? $billing['surname'] ?? ''));
        $name = trim($firstName.' '.$lastName) ?: 'Cliente Jumpseller';

        // El correo y el teléfono son identificadores alternativos. No se debe
        // ignorar el teléfono solo porque Jumpseller haya enviado un correo.
        $clientByEmail = $email !== ''
            ? Cliente::withTrashed()->whereRaw('LOWER(email) = ?', [$email])->first()
            : null;
        $clientByPhone = $fullPhone
            ? $this->findClientByPhone($fullPhone)
            : null;
        $client = $clientByEmail ?? $clientByPhone;

        if ($client) {
            if ($client->trashed()) {
                $client->restore();
            }

            $clientData = [];
            if ($this->isBlank($client->nombre) && $name !== 'Cliente Jumpseller') {
                $clientData['nombre'] = $name;
            }
            if ($this->isBlank($client->email) && $email !== '') {
                $emailBelongsToAnotherClient = Cliente::withTrashed()
                    ->whereKeyNot($client->id)
                    ->whereRaw('LOWER(email) = ?', [$email])
                    ->exists();

                if (! $emailBelongsToAnotherClient) {
                    $clientData['email'] = $email;
                }
            }

            $storedFullPhone = $this->storedFullPhone($client);
            if ($phone && (! $storedFullPhone || $storedFullPhone === $fullPhone)) {
                $clientData['codigo_pais'] = $countryCode;
                $clientData['telefono'] = $phone;
            }
            if ($clientData !== []) {
                $client->fill($clientData)->save();
            }

            return $client;
        }

        return Cliente::create([
            'nombre' => $name,
            'codigo_pais' => $countryCode,
            'telefono' => $phone,
            'email' => $email ?: null,
            'notas' => 'Creado automáticamente desde Jumpseller.',
        ]);
    }

    private function findClientByPhone(string $fullPhone): ?Cliente
    {
        // Hay registros antiguos con +57 dentro de telefono, otros con el
        // indicativo separado y algunos con espacios o guiones. Se comparan en
        // formato canónico para reutilizarlos sin alterar el número real.
        foreach (Cliente::withTrashed()
            ->whereNotNull('telefono')
            ->where('telefono', '!=', '')
            ->orderBy('id')
            ->cursor() as $candidate) {
            if ($this->storedFullPhone($candidate) === $fullPhone) {
                return $candidate;
            }
        }

        return null;
    }

    private function storedFullPhone(Cliente $client): ?string
    {
        $phone = preg_replace('/\D+/', '', (string) $client->telefono) ?: null;
        $countryCode = preg_replace('/\D+/', '', (string) $client->codigo_pais) ?: null;

        if (! $phone) {
            return null;
        }

        if (str_starts_with($phone, '00')) {
            $phone = substr($phone, 2);
        }

        if (strlen($phone) === 12 && str_starts_with($phone, '57')) {
            return $phone;
        }

        if ($countryCode) {
            return str_starts_with($phone, $countryCode) && strlen($phone) > 10
                ? $phone
                : $countryCode.$phone;
        }

        return strlen($phone) === 10 ? '57'.$phone : $phone;
    }

    private function isBlank(mixed $value): bool
    {
        return trim((string) ($value ?? '')) === '';
    }

    private function normalizePhone(mixed $value, mixed $prefix = null, mixed $countryIso = null): array
    {
        $raw = trim((string) ($value ?? ''));
        $international = preg_match('/^(?:\+|00)/', $raw) === 1;
        $digits = preg_replace('/\D+/', '', $raw) ?: null;
        $prefixDigits = preg_replace('/\D+/', '', (string) ($prefix ?? '')) ?: null;
        $countryCode = $prefixDigits ?: $this->callingCodeForCountry($countryIso);

        if (! $digits) {
            return [null, null, null];
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if ($international) {
            $countryCode = $countryCode && str_starts_with($digits, $countryCode)
                ? $countryCode
                : $this->callingCodeFromInternationalNumber($digits);
        }

        if ($countryCode) {
            $phone = str_starts_with($digits, $countryCode)
                && strlen($digits) >= strlen($countryCode) + 7
                    ? substr($digits, strlen($countryCode))
                    : $digits;

            return [$countryCode, $phone, $countryCode.$phone];
        }

        // Compatibilidad con pedidos colombianos antiguos sin prefijo ni país.
        return ['57', $digits, '57'.$digits];
    }

    private function callingCodeForCountry(mixed $countryIso): ?string
    {
        $country = Str::upper(trim((string) ($countryIso ?? '')));

        return [
            'AR' => '54', 'BO' => '591', 'BR' => '55', 'CA' => '1',
            'CL' => '56', 'CO' => '57', 'CR' => '506', 'CU' => '53',
            'DO' => '1', 'EC' => '593', 'ES' => '34', 'GT' => '502',
            'HN' => '504', 'MX' => '52', 'NI' => '505', 'PA' => '507',
            'PE' => '51', 'PR' => '1', 'PY' => '595', 'SV' => '503',
            'US' => '1', 'UY' => '598', 'VE' => '58',
        ][$country] ?? null;
    }

    private function callingCodeFromInternationalNumber(string $digits): ?string
    {
        // Se prueban primero los indicativos de tres dígitos para que +598
        // nunca se interprete como un indicativo más corto.
        $callingCodes = [
            '598', '597', '596', '595', '594', '593', '592', '591', '590',
            '509', '508', '507', '506', '505', '504', '503', '502', '501', '500',
            '351', '350', '299', '298', '297',
            '98', '95', '94', '93', '92', '91', '90', '86', '84', '82', '81',
            '66', '65', '64', '63', '62', '61', '60', '58', '57', '56', '55',
            '54', '53', '52', '51', '49', '48', '47', '46', '45', '44', '43',
            '41', '40', '39', '36', '34', '33', '32', '31', '30', '27', '20',
            '7', '1',
        ];

        foreach ($callingCodes as $callingCode) {
            if (str_starts_with($digits, $callingCode)) {
                return $callingCode;
            }
        }

        return null;
    }

    private function money(mixed $value, string $field): float
    {
        if (! is_numeric($value) || (float) $value < 0) {
            throw new RuntimeException("El {$field} no es válido.");
        }

        return round((float) $value, 2);
    }

    private function date(mixed $value): Carbon
    {
        try {
            return $value ? Carbon::parse($value) : now();
        } catch (\Throwable) {
            return now();
        }
    }
}

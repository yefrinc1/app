<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class PortalOfertaJumpseller extends Model
{
    protected $table = 'portal_ofertas_jumpseller';

    protected $guarded = [];

    protected $casts = [
        'activo' => 'boolean',
        'precio' => 'float',
        'precio_comparacion' => 'float',
        'sincronizado_at' => 'datetime',
    ];

    public static function urlPublica(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        $urlTienda = (string) config('portal_clientes.oferta.url_tienda', 'https://mrjuegoz.com/ofertas');
        $base = parse_url($urlTienda) ?: [];
        $esquema = $base['scheme'] ?? 'https';
        $host = $base['host'] ?? 'mrjuegoz.com';
        $puerto = isset($base['port']) ? ':'.$base['port'] : '';
        $origen = "{$esquema}://{$host}{$puerto}";

        if (Str::startsWith($url, '//')) {
            $url = $esquema.':'.$url;
        }

        $partes = parse_url($url) ?: [];
        $ruta = '/'.ltrim((string) ($partes['path'] ?? $url), '/');
        $consulta = isset($partes['query']) ? '?'.$partes['query'] : '';
        $fragmento = isset($partes['fragment']) ? '#'.$partes['fragment'] : '';

        return $origen.$ruta.$consulta.$fragmento;
    }
}

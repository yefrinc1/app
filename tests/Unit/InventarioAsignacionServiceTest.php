<?php

namespace Tests\Unit;

use App\Models\PedidoAnulacionResolucion;
use App\Models\PedidoDetalle;
use App\Models\PedidoEntrega;
use App\Models\VentaAnulacion;
use App\Services\InventarioAsignacionService;
use App\Services\JumpsellerAgotadoService;
use App\Services\PedidoTotalesService;
use App\Services\ResumenMensualService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class InventarioAsignacionServiceTest extends TestCase
{
    public function test_el_reemplazo_hereda_la_fecha_de_la_venta_anulada(): void
    {
        $anulacion = new VentaAnulacion([
            'datos_inventario' => [
                'venta_eliminada' => [
                    'created_at' => '2026-10-14 09:37:22',
                ],
            ],
        ]);
        $entrega = (new PedidoEntrega())->setRelation('anulacion', $anulacion);
        $resolucion = (new PedidoAnulacionResolucion())->setRelation('entrega', $entrega);
        $detalle = (new PedidoDetalle())->setRelation('resolucionReemplazo', $resolucion);

        $servicio = new InventarioAsignacionService(
            $this->createStub(PedidoTotalesService::class),
            $this->createStub(ResumenMensualService::class),
            $this->createStub(JumpsellerAgotadoService::class),
        );
        $metodo = new ReflectionMethod($servicio, 'fechaVentaOriginalDelReemplazo');
        $metodo->setAccessible(true);

        $fecha = $metodo->invoke($servicio, $detalle);

        $this->assertSame('2026-10-14 09:37:22', $fecha?->toDateTimeString());
    }
}

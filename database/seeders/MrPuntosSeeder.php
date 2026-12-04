<?php

namespace Database\Seeders;

use App\Models\PuntosMision;
use App\Models\PuntosRecompensa;
use Illuminate\Database\Seeder;

class MrPuntosSeeder extends Seeder
{
    public function run(): void
    {
        PuntosMision::updateOrCreate(['codigo'=>'visita_diaria'],[
            'titulo'=>'Visita diaria','descripcion'=>'Entra al portal cada día y desbloquea MR Puntos.',
            'instrucciones'=>'Se puede completar una vez al día. Después debes pulsar Reclamar.','icono'=>'fa-solid fa-calendar-check',
            'puntos'=>5,'frecuencia'=>'diaria','requiere_evidencia'=>false,'activa'=>true,'orden'=>10,
        ]);
        PuntosMision::updateOrCreate(['codigo'=>'ver_oferta'],[
            'titulo'=>'Visita todas las ofertas del día','descripcion'=>'Entra a la tienda desde el botón Ver todas las ofertas de Mis juegos.',
            'instrucciones'=>'Pulsa Ver todas las ofertas. Puedes completar esta misión una vez al día y después debes reclamar los puntos.','icono'=>'fa-solid fa-tags',
            'puntos'=>5,'frecuencia'=>'diaria','requiere_evidencia'=>false,'activa'=>true,'orden'=>20,
        ]);
        PuntosMision::updateOrCreate(['codigo'=>'comentario_instagram'],[
            'titulo'=>'¿Ya compraste con nosotros? Cuéntanos tu experiencia','descripcion'=>'Deja un comentario sobre tu experiencia comprando con MRJUEGOZ en la publicación indicada.',
            'instrucciones'=>'Sube una captura donde se vea tu usuario y el comentario. Esta misión se puede completar una sola vez.',
            'icono'=>'fa-brands fa-instagram','puntos'=>20,'frecuencia'=>'por_campana','requiere_evidencia'=>true,'activa'=>true,'orden'=>40,
            'url_accion'=>'https://www.instagram.com/p/Db_MaGiJ8rB/?igsh=bzF2bXlzZmRiMHls',
        ]);
        PuntosMision::updateOrCreate(['codigo'=>'comentario_instagram_diario'],[
            'titulo'=>'Comentario positivo del día','descripcion'=>'Comenta algo positivo en cualquier publicación del Instagram de MRJUEGOZ.',
            'instrucciones'=>'Elige una publicación, deja tu comentario y sube una captura donde se vea tu usuario. Puedes participar una vez al día.',
            'icono'=>'fa-brands fa-instagram','puntos'=>5,'frecuencia'=>'diaria','requiere_evidencia'=>true,'activa'=>true,'orden'=>30,
            'url_accion'=>'https://www.instagram.com/mrdigitaless/',
        ]);
        PuntosMision::updateOrCreate(['codigo'=>'evidencia_instalacion_aprobada'],[
            'titulo'=>'Protege la garantía de tu juego','descripcion'=>'Sube correctamente la evidencia de instalación y recibe puntos cuando sea aprobada.',
            'instrucciones'=>'Los 10 puntos se acreditan automáticamente por cada evidencia de juego aprobada.',
            'icono'=>'fa-solid fa-shield-halved','puntos'=>10,'frecuencia'=>'por_campana','requiere_evidencia'=>false,'activa'=>true,'orden'=>25,
        ]);
        PuntosMision::updateOrCreate(['codigo'=>'compra_aprobada'],[
            'titulo'=>'Compra aprobada','descripcion'=>'Recibe puntos por cada juego de un pedido cuyo pago fue aprobado.',
            'instrucciones'=>'Los puntos quedan disponibles para reclamar cuando el pedido queda pagado.',
            'icono'=>'fa-solid fa-bag-shopping','puntos'=>10,'frecuencia'=>'por_campana','requiere_evidencia'=>false,'activa'=>true,'orden'=>26,
        ]);

        $descuentoAnterior = PuntosRecompensa::query()->where('nombre', 'Descuento de $3.000')->first();
        $descuentoNuevo = PuntosRecompensa::query()->where('nombre', 'Descuento de $5.000')->first();
        if ($descuentoAnterior && ! $descuentoNuevo) {
            $descuentoAnterior->update(['nombre'=>'Descuento de $5.000']);
        } elseif ($descuentoAnterior) {
            $descuentoAnterior->update(['activa'=>false]);
        }

        PuntosRecompensa::updateOrCreate(['nombre'=>'Descuento de $5.000'],[
            'descripcion'=>'Descuento de $5.000 COP en tu próxima compra. Se puede acumular con otros descuentos y promociones.',
            'icono'=>'fa-solid fa-ticket','costo_puntos'=>150,'stock'=>null,'activa'=>true,'orden'=>10,
        ]);
        PuntosRecompensa::updateOrCreate(['nombre'=>'Descuento de $25.000'],[
            'descripcion'=>'Descuento de $25.000 COP en tu próxima compra. Se puede acumular con otros descuentos y promociones.',
            'icono'=>'fa-solid fa-ticket','costo_puntos'=>650,'stock'=>null,'activa'=>true,'orden'=>20,
        ]);
        PuntosRecompensa::updateOrCreate(['nombre'=>'Descuento de $50.000'],[
            'descripcion'=>'Descuento de $50.000 COP en tu próxima compra. Se puede acumular con otros descuentos y promociones.',
            'icono'=>'fa-solid fa-ticket','costo_puntos'=>1200,'stock'=>null,'activa'=>true,'orden'=>30,
        ]);
        PuntosRecompensa::updateOrCreate(['nombre'=>'Juego en secundaria a elección'],[
            'descripcion'=>'Elige un juego en secundaria de hasta $100.000 COP. No aplica para preventas ni lanzamientos recientes; si cuesta más, pagas la diferencia.',
            'icono'=>'fa-solid fa-gamepad','costo_puntos'=>2000,'stock'=>null,'activa'=>true,'orden'=>40,
        ]);
        PuntosRecompensa::updateOrCreate(['nombre'=>'Juego en primaria a elección'],[
            'descripcion'=>'Elige un juego en primaria de hasta $200.000 COP. No aplica para preventas ni lanzamientos recientes; si cuesta más, pagas la diferencia.',
            'icono'=>'fa-solid fa-gamepad','costo_puntos'=>4000,'stock'=>null,'activa'=>true,'orden'=>50,
        ]);

        PuntosRecompensa::query()->where('nombre', 'Participación en sorteo')->update(['activa'=>false]);
    }
}

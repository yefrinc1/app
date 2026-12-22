<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CorreoJuego extends Model
{
    use HasFactory;

    protected $table = 'correo_juegos';
    protected $guarded = [];

    protected $casts = [
        'disponible' => 'boolean',
        'suspendido' => 'boolean',
        'es_cuenta_madre' => 'boolean',
    ];

    public function scopeHijosReales($query)
    {
        return $query->where('es_cuenta_madre', 0);
    }

    public function correoMadre()
    {
        return $this->belongsTo(CorreoMadre::class, 'id_correo_madre');
    }

    public function ventas()
    {
        return $this->hasMany(Ventas::class, 'id_correo_juego');
    }

    public function entregas()
    {
        return $this->hasMany(PedidoEntrega::class, 'correo_juego_id');
    }

    public function codigosVerificacion()
    {
        return $this->hasMany(CodigoVerificacion::class, 'id_correo_juego');
    }

    public function consultaCodigosAplicables()
    {
        if (! $this->exists) {
            return CodigoVerificacion::query()->whereRaw('1 = 0');
        }

        return CodigoVerificacion::query()->where(function ($query) {
            $query->where('id_correo_juego', $this->id);

            if ($this->es_cuenta_madre && $this->id_correo_madre) {
                $query->orWhere('id_correo_madre', $this->id_correo_madre);
            }
        });
    }
}

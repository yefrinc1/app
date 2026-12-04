<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PuntosProgreso extends Model {
    protected $table='puntos_progresos'; protected $guarded=[];
    protected $casts=['metadata'=>'array','completado_at'=>'datetime','reclamado_at'=>'datetime'];
    public function mision(){ return $this->belongsTo(PuntosMision::class,'mision_id'); }
}

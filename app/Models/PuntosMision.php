<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PuntosMision extends Model {
    protected $table = 'puntos_misiones'; protected $guarded = [];
    protected $casts = ['activa'=>'boolean','requiere_evidencia'=>'boolean','inicia_at'=>'datetime','termina_at'=>'datetime'];
    public function evidencias(){ return $this->hasMany(PuntosEvidencia::class, 'mision_id'); }
}

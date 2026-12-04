<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PuntosCanje extends Model {
    protected $table = 'puntos_canjes'; protected $guarded = [];
    protected $casts = ['entregado_at'=>'datetime','cancelado_at'=>'datetime'];
    public function cliente(){ return $this->belongsTo(Cliente::class); }
    public function recompensa(){ return $this->belongsTo(PuntosRecompensa::class, 'recompensa_id'); }
}

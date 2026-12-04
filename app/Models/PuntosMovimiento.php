<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PuntosMovimiento extends Model {
    protected $table = 'puntos_movimientos'; protected $guarded = [];
    protected $casts = ['metadata'=>'array'];
    public function cliente(){ return $this->belongsTo(Cliente::class); }
    public function mision(){ return $this->belongsTo(PuntosMision::class, 'mision_id'); }
}

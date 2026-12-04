<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PuntosEvidencia extends Model {
    protected $table = 'puntos_evidencias'; protected $guarded = [];
    protected $casts = ['revisado_at'=>'datetime'];
    public function cliente(){ return $this->belongsTo(Cliente::class); }
    public function mision(){ return $this->belongsTo(PuntosMision::class, 'mision_id'); }
    public function revisor(){ return $this->belongsTo(User::class, 'revisado_por'); }
}

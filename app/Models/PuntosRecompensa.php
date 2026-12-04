<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PuntosRecompensa extends Model {
    protected $table = 'puntos_recompensas'; protected $guarded = [];
    protected $casts = ['activa'=>'boolean'];
}

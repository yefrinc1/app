<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JumpsellerWebhookEvent extends Model
{
    protected $fillable = [
        'event', 'store_code', 'external_order_id', 'payload', 'status',
        'attempts', 'error', 'pedido_id', 'received_at', 'processed_at',
    ];

    protected $casts = [
        'external_order_id' => 'integer',
        'payload' => 'array',
        'received_at' => 'datetime',
        'processed_at' => 'datetime',
    ];

    public function pedido()
    {
        return $this->belongsTo(Pedido::class);
    }
}

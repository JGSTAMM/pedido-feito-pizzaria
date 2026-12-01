<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AbandonedCart extends Model
{
    use BelongsToTenant, HasFactory, HasUuids;

    protected $fillable = [
        'saas_tenant_id',
        'session_id',
        'customer_name',
        'customer_phone',
        'items_json',
        'total_amount',
        'current_step',
        'status',
        'recovery_message_sent_at',
        'recovered_order_id',
        'last_heartbeat_at',
    ];

    protected $casts = [
        'items_json' => 'array',
        'total_amount' => 'float',
        'recovery_message_sent_at' => 'datetime',
        'last_heartbeat_at' => 'datetime',
    ];

    public function recoveredOrder()
    {
        return $this->belongsTo(Order::class, 'recovered_order_id');
    }
}

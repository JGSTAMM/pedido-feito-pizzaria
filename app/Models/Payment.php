<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Payment extends Model
{
    use BelongsToTenant, HasUuids, SoftDeletes;

    protected $fillable = [
        'saas_tenant_id',
        'order_id', 'method', 'amount', 'notes',
        'gateway_id', 'gateway_status', 'paid_at',
    ];

    protected $casts = [
        'paid_at' => 'datetime',
    ];

    protected function amount(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value / 100,
            set: fn ($value) => (int) round($value * 100),
        );
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public static function getMethodOptions(): array
    {
        return [
            'dinheiro' => '💵 Dinheiro',
            'pix' => '📱 PIX',
            'pix_online' => '📱 PIX Online',
            'credito' => '💳 Crédito',
            'credito_online' => '💳 Crédito Online',
            'debito' => '💳 Débito',
        ];
    }

    public function isOnline(): bool
    {
        return ! empty($this->gateway_id);
    }
}

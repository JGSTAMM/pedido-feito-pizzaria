<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Courier extends Model
{
    use BelongsToTenant, HasFactory, HasUuids;

    protected $fillable = [
        'saas_tenant_id',
        'name',
        'phone',
        'vehicle_type',
        'vehicle_plate',
        'daily_rate',
        'fee_share_percentage',
        'is_active',
    ];

    protected $casts = [
        'daily_rate' => 'float',
        'fee_share_percentage' => 'integer',
        'is_active' => 'boolean',
    ];

    public function orders()
    {
        return $this->hasMany(Order::class, 'courier_id');
    }

    public function buildWhatsAppRouteUrl(Order $order): string
    {
        $digits = preg_replace('/\D/', '', (string) $this->phone);
        if ($digits && ! str_starts_with($digits, '55')) {
            $digits = '55'.$digits;
        }

        $address = trim((string) ($order->delivery_address ?? ''));
        $mapsUrl = $address !== '' ? 'https://www.google.com/maps/search/?api=1&query='.urlencode($address) : '';
        $message = "🛵 *Entrega Pedido #{$order->short_code}*\n"
            ."Cliente: {$order->customer_name}\n"
            ."Endereço: {$address}\n"
            .($order->delivery_complement ? "Comp: {$order->delivery_complement}\n" : '')
            .'Total: R$ '.number_format((float) $order->total_amount, 2, ',', '.')."\n"
            .($mapsUrl ? "📍 Rota GPS: {$mapsUrl}" : '');

        return "https://wa.me/{$digits}?text=".urlencode($message);
    }
}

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

        $order->loadMissing('neighborhood');
        $address = trim((string) ($order->delivery_address ?? ''));
        $neighborhood = trim((string) ($order->neighborhood?->name ?? $order->custom_neighborhood ?? ''));
        $mapsQuery = trim($address.($neighborhood !== '' ? ", {$neighborhood}" : ''));
        $mapsUrl = $mapsQuery !== '' ? 'https://www.google.com/maps/search/?api=1&query='.urlencode($mapsQuery) : '';
        $paymentLine = $order->paid_at !== null
            ? '✅ JÁ PAGO ONLINE'
            : '💵 COBRAR NA ENTREGA: R$ '.number_format((float) $order->total_amount, 2, ',', '.');

        $message = "🛵 *Nova Entrega #{$order->short_code} — PODE VIR BUSCAR!*\n"
            ."Cliente: {$order->customer_name}\n"
            ."Endereço: {$address}\n"
            .($order->delivery_complement ? "Comp: {$order->delivery_complement}\n" : '')
            .($neighborhood !== '' ? "Bairro: {$neighborhood}\n" : '')
            ."{$paymentLine}\n"
            .($mapsUrl ? "📍 Rota GPS: {$mapsUrl}" : '');

        return "https://wa.me/{$digits}?text=".urlencode($message);
    }
}

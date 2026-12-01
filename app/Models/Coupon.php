<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    use BelongsToTenant, HasFactory, HasUuids;

    protected $fillable = [
        'saas_tenant_id',
        'code',
        'description',
        'discount_type',
        'discount_value',
        'min_order_amount',
        'max_uses',
        'max_uses_per_customer',
        'used_count',
        'show_on_menu',
        'expires_at',
        'is_active',
    ];

    protected $casts = [
        'discount_value' => 'float',
        'min_order_amount' => 'float',
        'max_uses' => 'integer',
        'max_uses_per_customer' => 'integer',
        'used_count' => 'integer',
        'show_on_menu' => 'boolean',
        'expires_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function isValidFor(float $subtotal): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->expires_at && $this->expires_at->isPast()) {
            return false;
        }

        if ($this->max_uses !== null && $this->used_count >= $this->max_uses) {
            return false;
        }

        if ($subtotal < (float) $this->min_order_amount) {
            return false;
        }

        return true;
    }

    public function calculateDiscount(float $subtotal, float $deliveryFee = 0.0): float
    {
        if (! $this->isValidFor($subtotal)) {
            return 0.0;
        }

        return match ($this->discount_type) {
            'percentage' => round($subtotal * ((float) $this->discount_value / 100), 2),
            'fixed' => min($subtotal, (float) $this->discount_value),
            'free_shipping' => round($deliveryFee, 2),
            default => 0.0,
        };
    }
}

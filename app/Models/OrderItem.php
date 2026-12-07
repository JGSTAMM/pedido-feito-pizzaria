<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class OrderItem extends Model
{
    use BelongsToTenant, HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'saas_tenant_id',
        'order_id',
        'pizza_size_id',
        'product_id',
        'quantity',
        'unit_price',
        'subtotal',
        'type',
        'notes',
        'selected_complements',
        'description',
    ];

    protected $casts = [
        'selected_complements' => 'array',
    ];

    protected function unitPrice(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value / 100,
            set: fn ($value) => (int) round($value * 100),
        );
    }

    protected function subtotal(): Attribute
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

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function pizzaSize()
    {
        return $this->belongsTo(PizzaSize::class);
    }

    public function flavors()
    {
        return $this->belongsToMany(PizzaFlavor::class, 'order_item_flavors')
            ->withPivot('fraction')
            ->withTimestamps();
    }
}

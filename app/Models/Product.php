<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Product extends Model
{
    use BelongsToTenant, HasFactory, HasUuids;

    protected $fillable = ['saas_tenant_id',
        'name', 'description', 'price', 'promotional_price', 'category', 'is_active', 'is_active_delivery', 'is_active_pos', 'allow_promotion', 'variations', 'availability_schedule', 'track_stock', 'stock_quantity', 'stock_alert_threshold', 'is_out_of_stock', 'pdv_code', 'show_on_digital_menu', 'image'];

    protected $casts = [
        'is_active' => 'boolean',
        'is_active_delivery' => 'boolean',
        'is_active_pos' => 'boolean',
        'allow_promotion' => 'boolean',
        'variations' => 'array',
        'availability_schedule' => 'array',
        'track_stock' => 'boolean',
        'stock_quantity' => 'integer',
        'stock_alert_threshold' => 'integer',
        'is_out_of_stock' => 'boolean',
        'show_on_digital_menu' => 'boolean',
    ];

    public function complementGroups(): BelongsToMany
    {
        return $this->belongsToMany(ComplementGroup::class, 'complement_group_product')
            ->withPivot(['sort_order', 'saas_tenant_id'])
            ->withTimestamps()
            ->orderBy('complement_group_product.sort_order')
            ->orderBy('complement_groups.sort_order');
    }

    public function recipes(): MorphMany
    {
        return $this->morphMany(ProductRecipe::class, 'recipeable');
    }

    protected $appends = ['image_url'];

    protected function variations(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => collect(is_string($value) ? json_decode($value, true) : $value)->map(function ($v) {
                return [
                    'name' => $v['name'] ?? '',
                    'price' => isset($v['price']) ? $v['price'] / 100 : 0,
                ];
            })->toArray(),
            set: fn ($value) => json_encode(collect($value)->map(function ($v) {
                return [
                    'name' => $v['name'] ?? '',
                    'price' => isset($v['price']) ? (int) round($v['price'] * 100) : 0,
                ];
            })->toArray()),
        );
    }

    protected function price(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value / 100,
            set: fn ($value) => (int) round($value * 100),
        );
    }

    protected function promotionalPrice(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value !== null ? $value / 100 : null,
            set: fn ($value) => $value !== null && $value !== '' ? (int) round((float) $value * 100) : null,
        );
    }

    protected function imageUrl(): Attribute
    {
        return Attribute::get(fn () => $this->image ? asset('storage/'.$this->image) : null
        );
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComplementOption extends Model
{
    use BelongsToTenant, HasFactory, HasUuids;

    protected $fillable = [
        'saas_tenant_id',
        'complement_group_id',
        'name',
        'description',
        'price',
        'image',
        'pdv_code',
        'max_qty_per_option',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'max_qty_per_option' => 'integer',
        'sort_order' => 'integer',
    ];

    protected $appends = ['image_url'];

    protected function price(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => ((int) $value) / 100,
            set: fn ($value) => (int) round(((float) $value) * 100),
        );
    }

    protected function imageUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            if (! $this->image) {
                return null;
            }
            if (str_starts_with($this->image, 'http://') || str_starts_with($this->image, 'https://')) {
                return $this->image;
            }

            return asset('storage/'.$this->image);
        });
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ComplementGroup::class, 'complement_group_id');
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuBanner extends Model
{
    use BelongsToTenant, HasFactory, HasUuids;

    protected $fillable = [
        'saas_tenant_id',
        'product_id',
        'title',
        'subtitle',
        'badge_text',
        'price',
        'image_url',
        'theme_prompt',
        'is_active',
        'is_ad_ready',
        'display_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_ad_ready' => 'boolean',
        'price' => 'decimal:2',
        'display_order' => 'integer',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}

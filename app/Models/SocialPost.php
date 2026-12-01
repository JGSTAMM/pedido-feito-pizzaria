<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialPost extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'saas_tenant_id',
        'platform',
        'post_type',
        'title',
        'caption',
        'hashtags',
        'product_id',
        'cta_url',
        'status',
        'clicks_count',
        'likes_count',
        'comments_count',
        'scheduled_for',
        'published_at',
        'image_url',
        'external_post_id',
        'permalink_url',
        'publish_error',
    ];

    protected $casts = [
        'clicks_count' => 'integer',
        'likes_count' => 'integer',
        'comments_count' => 'integer',
        'scheduled_for' => 'datetime',
        'published_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}

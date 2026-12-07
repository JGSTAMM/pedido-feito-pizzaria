<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderReview extends Model
{
    use BelongsToTenant, HasFactory, HasUuids;

    protected $fillable = [
        'saas_tenant_id',
        'order_id',
        'customer_id',
        'customer_name',
        'customer_phone',
        'rating',
        'category_scores',
        'comment',
        'source',
        'ai_replied',
        'needs_human_attention',
        'ai_reply_text',
        'sent_at',
        'answered_at',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'category_scores' => 'array',
            'ai_replied' => 'boolean',
            'needs_human_attention' => 'boolean',
            'sent_at' => 'datetime',
            'answered_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}

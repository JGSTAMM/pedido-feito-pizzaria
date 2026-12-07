<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiConversation extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'saas_tenant_id',
        'channel',
        'customer_id',
        'customer_name',
        'customer_phone',
        'customer_handle',
        'status',
        'ai_enabled',
        'draft_cart',
        'delivery_type',
        'delivery_address',
        'neighborhood_name',
        'delivery_fee',
        'payment_method',
        'last_order_id',
        'last_message_at',
        'external_recipient_id',
        'external_thread_id',
        'recovery_sent_at',
        'recovery_coupon_code',
    ];

    protected $casts = [
        'ai_enabled' => 'boolean',
        'draft_cart' => 'array',
        'delivery_fee' => 'float',
        'last_message_at' => 'datetime',
        'recovery_sent_at' => 'datetime',
    ];

    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class)->orderBy('created_at');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function lastOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'last_order_id');
    }
}

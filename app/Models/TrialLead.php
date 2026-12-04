<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrialLead extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'name',
        'restaurant_name',
        'segment',
        'city',
        'state',
        'address',
        'website',
        'google_place_id',
        'google_maps_url',
        'google_rating',
        'google_reviews_count',
        'phone',
        'email',
        'monthly_revenue',
        'status',
        'source',
        'notes',
        'last_contacted_at',
        'converted_tenant_id',
        'converted_at',
        'ai_conversation_id',
        'referral_code',
    ];

    protected function casts(): array
    {
        return [
            'google_rating' => 'float',
            'google_reviews_count' => 'integer',
            'last_contacted_at' => 'datetime',
            'converted_at' => 'datetime',
        ];
    }

    public function convertedTenant(): BelongsTo
    {
        return $this->belongsTo(SaasTenant::class, 'converted_tenant_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }
}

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
        'phone',
        'email',
        'monthly_revenue',
        'status',
        'converted_tenant_id',
        'converted_at',
        'referral_code',
    ];

    protected function casts(): array
    {
        return [
            'converted_at' => 'datetime',
        ];
    }

    public function convertedTenant(): BelongsTo
    {
        return $this->belongsTo(SaasTenant::class, 'converted_tenant_id');
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use BelongsToTenant, HasFactory, HasUuids;

    protected $fillable = [
        'saas_tenant_id',
        'name',
        'phone',
        'document',
        'neighborhood_id',
        'address',
        'number',
        'complement',
        'cashback_balance',
        'points_balance',
        'total_spent',
        'last_order_at',
        'orders_count',
        'allow_ai_reply',
        'allow_marketing_dispatch',
        'imported_from_csv',
        'last_review_requested_at',
    ];

    protected $casts = [
        'last_order_at' => 'datetime',
        'last_review_requested_at' => 'datetime',
        'cashback_balance' => 'integer',
        'points_balance' => 'integer',
        'total_spent' => 'integer',
        'orders_count' => 'integer',
        'allow_ai_reply' => 'boolean',
        'allow_marketing_dispatch' => 'boolean',
        'imported_from_csv' => 'boolean',
    ];

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function neighborhood()
    {
        return $this->belongsTo(Neighborhood::class);
    }
}

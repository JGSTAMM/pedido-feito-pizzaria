<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Table extends Model
{
    use BelongsToTenant, HasFactory, HasUuids;

    protected $fillable = ['saas_tenant_id',
        'name', 'status', 'position_x', 'position_y', 'width', 'height'];

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Get active (open) orders for this table
     */
    public function activeOrders()
    {
        return $this->orders()->whereNotIn('status', [
            'completed',
            'paid',
            'cancelled',
            'rejected',
            'awaiting_payment',
        ]);
    }
}

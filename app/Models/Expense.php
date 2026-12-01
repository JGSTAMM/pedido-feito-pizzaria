<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'saas_tenant_id',
        'description',
        'amount',
        'category',
        'expense_date',
        'is_paid',
    ];

    protected $casts = [
        'expense_date' => 'date',
        'is_paid' => 'boolean',
    ];

    /**
     * Interact with the expense's amount.
     */
    protected function amount(): Attribute
    {
        return Attribute::make(
            get: fn (int $value) => $value / 100,
            set: fn (float $value) => (int) round($value * 100),
        );
    }
}

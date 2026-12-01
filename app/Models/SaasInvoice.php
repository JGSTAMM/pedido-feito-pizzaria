<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaasInvoice extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'saas_tenant_id',
        'reference_month',
        'amount',
        'due_date',
        'paid_at',
        'payment_method',
        'status',
        'gateway_payment_id',
        'pix_qr_code',
        'pix_qr_code_base64',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'due_date' => 'date',
            'paid_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(SaasTenant::class, 'saas_tenant_id');
    }
}

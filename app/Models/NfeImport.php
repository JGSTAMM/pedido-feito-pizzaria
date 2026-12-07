<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NfeImport extends Model
{
    use BelongsToTenant, HasFactory, HasUuids;

    protected $fillable = [
        'saas_tenant_id',
        'access_key',
        'supplier_name',
        'issued_at',
        'total_amount_cents',
        'items_matched',
        'raw_items',
        'imported_by',
    ];

    protected $casts = [
        'issued_at' => 'datetime',
        'total_amount_cents' => 'integer',
        'items_matched' => 'integer',
        'raw_items' => 'array',
    ];

    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CategoryStatus extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'saas_tenant_id',
        'category_name',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BlockedContact extends Model
{
    use BelongsToTenant, HasFactory, HasUuids;

    protected $fillable = [
        'saas_tenant_id',
        'phone',
        'name',
        'reason',
        'blocked_by',
    ];
}

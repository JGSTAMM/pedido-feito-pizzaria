<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Printer extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['saas_tenant_id', 'name', 'type', 'target', 'ip_address', 'is_online'];

    protected $casts = [
        'is_online' => 'boolean',
    ];

    protected static function booted()
    {
        static::saved(function ($printer) {
            Cache::forget(app(TenantContext::class)->cacheKey('printer_settings'));
        });

        static::deleted(function ($printer) {
            Cache::forget(app(TenantContext::class)->cacheKey('printer_settings'));
        });
    }
}

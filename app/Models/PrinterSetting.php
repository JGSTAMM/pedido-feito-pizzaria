<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class PrinterSetting extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['saas_tenant_id', 'key', 'value'];

    protected static function booted()
    {
        static::saved(function ($setting) {
            Cache::forget(app(TenantContext::class)->cacheKey('printer_settings'));
        });

        static::deleted(function ($setting) {
            Cache::forget(app(TenantContext::class)->cacheKey('printer_settings'));
        });
    }
}

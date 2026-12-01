<?php

namespace App\Models\Concerns;

use App\Models\SaasTenant;
use App\Models\Scopes\TenantScope;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            if (empty($model->getAttribute('saas_tenant_id'))) {
                $tenantId = app(TenantContext::class)->id();
                if ($tenantId !== null) {
                    $model->setAttribute('saas_tenant_id', $tenantId);
                }
            }
        });
    }

    public function saasTenant(): BelongsTo
    {
        return $this->belongsTo(SaasTenant::class, 'saas_tenant_id');
    }
}

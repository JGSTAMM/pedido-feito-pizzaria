<?php

namespace App\Support;

use App\Models\SaasTenant;
use App\Models\StoreSetting;
use Illuminate\Support\Facades\Schema;

class TenantContext
{
    private ?string $tenantId = null;

    private ?SaasTenant $tenant = null;

    public function set(?SaasTenant $tenant): void
    {
        $this->tenant = $tenant;
        $this->tenantId = $tenant?->id ? (string) $tenant->id : null;
    }

    public function setById(?string $tenantId): void
    {
        $clean = $tenantId !== null && trim($tenantId) !== '' ? trim($tenantId) : null;
        if ($clean === null) {
            $this->tenant = null;
            $this->tenantId = null;

            return;
        }

        if ($this->tenantId === $clean && $this->tenant !== null) {
            return;
        }

        $this->tenantId = $clean;
        $this->tenant = null;
    }

    public function clear(): void
    {
        $this->tenant = null;
        $this->tenantId = null;
    }

    public function id(): ?string
    {
        return $this->tenantId;
    }

    public function hasTenant(): bool
    {
        return $this->tenantId !== null;
    }

    public function tenant(): ?SaasTenant
    {
        if ($this->tenant !== null) {
            return $this->tenant;
        }

        if ($this->tenantId !== null && Schema::hasTable('saas_tenants')) {
            $this->tenant = SaasTenant::find($this->tenantId);
        }

        return $this->tenant;
    }

    public function isHq(): bool
    {
        $tenant = $this->tenant();

        return $tenant !== null && ((bool) $tenant->is_internal_hq || $tenant->slug === 'pedido-feito-hq');
    }

    public function cacheKey(string $base): string
    {
        return $this->tenantId !== null ? "{$base}:{$this->tenantId}" : $base;
    }

    /**
     * Resolve a SaasTenant by exact or hyphen-insensitive slug, including flagship Lucchese aliases.
     */
    public function resolveBySlug(string $rawSlug): ?SaasTenant
    {
        if (! Schema::hasTable('saas_tenants')) {
            return null;
        }

        $slug = strtolower(trim($rawSlug));
        if ($slug === '') {
            return null;
        }

        $normalized = str_replace('-', '', $slug);

        $direct = SaasTenant::where('slug', $slug)
            ->orWhereRaw("REPLACE(LOWER(slug), '-', '') = ?", [$normalized])
            ->first();

        if ($direct) {
            return $direct;
        }

        // Legacy/flagship Lucchese slug aliases
        if (in_array($normalized, ['sresralucchese', 'sresralucchesepizzaria', 'srsralucchese', 'srsralucchesepizzaria'], true)) {
            return SaasTenant::where('is_internal_hq', false)
                ->whereIn('slug', ['sresralucchese', 'sr-sra-lucchese-pizzaria', 'sresralucchesepizzaria'])
                ->first()
                ?? SaasTenant::where('is_internal_hq', false)->orderBy('created_at')->first();
        }

        return null;
    }

    /**
     * Execute a callback within an isolated tenant context, restoring previous state afterwards.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function runForTenant(SaasTenant|string|null $tenant, callable $callback): mixed
    {
        $prevTenant = $this->tenant;
        $prevId = $this->tenantId;

        try {
            if ($tenant instanceof SaasTenant) {
                $this->set($tenant);
            } elseif (is_string($tenant)) {
                $this->setById($tenant);
            } else {
                $this->clear();
            }

            if (! app()->runningUnitTests() && $this->tenantId !== null) {
                StoreSetting::applyDynamicMailConfig();
            }

            return $callback();
        } finally {
            $this->tenant = $prevTenant;
            $this->tenantId = $prevId;
        }
    }
}

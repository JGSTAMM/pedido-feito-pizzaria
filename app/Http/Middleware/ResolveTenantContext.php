<?php

namespace App\Http\Middleware;

use App\Models\PartnerRestaurant;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Services\SaasHqWorkspaceService;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenantContext
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->tenantContext->clear();

        $routeSlug = $request->route('storeSlug');
        $headerSlug = trim((string) ($request->header('X-Store-Slug') ?: $request->query('store', $request->input('store_slug', ''))));
        $isPublicMenuEndpoint = $routeSlug !== null
            || $request->is('menu*')
            || $request->is('api/digital-menu*')
            || $request->is('api/online-orders*')
            || $request->is('api/orders/*/payment-status')
            || $request->is('api/customers*');

        // 1. Explicit store slug from URL /{storeSlug}/* or X-Store-Slug header on public menu endpoints
        if (is_string($routeSlug) && $routeSlug !== '') {
            $tenant = $this->tenantContext->resolveBySlug($routeSlug);
            if ($tenant) {
                $this->tenantContext->set($tenant);
                if ($request->hasSession()) {
                    $request->session()->put('active_menu_tenant_id', $tenant->id);
                    $request->session()->put('active_menu_slug', $routeSlug);
                }
            } else {
                // Allow legacy PartnerRestaurant without SaasTenant only if active, otherwise 404
                $normalized = str_replace('-', '', strtolower(trim($routeSlug)));
                $isLegacyAlias = in_array($normalized, ['sresralucchese', 'sresralucchesepizzaria', 'srsralucchese', 'srsralucchesepizzaria'], true);
                $hasPartner = Schema::hasTable('partner_restaurants') && PartnerRestaurant::where('is_active', true)
                    ->where(fn ($q) => $q->where('slug', $routeSlug)->orWhereRaw("REPLACE(LOWER(slug), '-', '') = ?", [$normalized]))
                    ->exists();

                if (! $isLegacyAlias && ! $hasPartner) {
                    abort(404);
                }
            }
        } elseif ($isPublicMenuEndpoint && $headerSlug !== '') {
            $tenant = $this->tenantContext->resolveBySlug($headerSlug);
            if ($tenant) {
                $this->tenantContext->set($tenant);
            }
        }

        // 2. Session-remembered store when navigating /menu/* sub-routes after visiting /{storeSlug}
        if (! $this->tenantContext->hasTenant() && $isPublicMenuEndpoint && $request->hasSession()) {
            $sessionTenantId = $request->session()->get('active_menu_tenant_id');
            if (is_string($sessionTenantId) && $sessionTenantId !== '') {
                $this->tenantContext->setById($sessionTenantId);
            }
        }

        // 2b. Fallback on legacy /menu without slug: bind to flagship restaurant tenant (never HQ)
        if (! $this->tenantContext->hasTenant() && $isPublicMenuEndpoint && Schema::hasTable('saas_tenants')) {
            $flagship = SaasTenant::where('is_internal_hq', false)
                ->whereIn('slug', ['sresralucchese', 'sr-sra-lucchese-pizzaria', 'sresralucchesepizzaria'])
                ->orderByRaw("CASE WHEN slug = 'sresralucchese' THEN 0 ELSE 1 END")
                ->orderBy('created_at')
                ->first();
            if ($flagship) {
                $this->tenantContext->set($flagship);
            }
        }

        // 3. Authenticated Staff / Super Admin Impersonation (Web session or Sanctum Bearer token)
        if (! $this->tenantContext->hasTenant()) {
            $user = $request->user() ?? $request->user('sanctum');
            if ($user) {
                if ((bool) ($user->is_super_admin ?? false)) {
                    if ($request->hasSession()) {
                        $impersonatedId = $request->session()->get('impersonated_tenant_id');
                        if (is_string($impersonatedId) && $impersonatedId !== '') {
                            $this->tenantContext->setById($impersonatedId);
                        }
                    }

                    if (! $this->tenantContext->hasTenant() && ! empty($user->saas_tenant_id)) {
                        $this->tenantContext->setById((string) $user->saas_tenant_id);
                    }

                    if (! $this->tenantContext->hasTenant() && Schema::hasTable('saas_tenants')) {
                        $hq = SaasTenant::where('is_internal_hq', true)
                            ->orWhere('slug', SaasHqWorkspaceService::HQ_SLUG)
                            ->first();

                        if (! $hq && (! app()->runningUnitTests() || SaasTenant::exists())) {
                            $hq = app(SaasHqWorkspaceService::class)->ensureWorkspace($user);
                        }

                        if ($hq) {
                            $this->tenantContext->set($hq);
                        }
                    }
                } elseif (! empty($user->saas_tenant_id)) {
                    $this->tenantContext->setById((string) $user->saas_tenant_id);
                }
            }
        }

        if ($this->tenantContext->hasTenant() && ! app()->runningUnitTests()) {
            StoreSetting::applyDynamicMailConfig();
        }

        return $next($request);
    }
}

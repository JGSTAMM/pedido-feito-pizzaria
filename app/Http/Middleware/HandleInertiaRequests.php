<?php

namespace App\Http\Middleware;

use App\Models\Order;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\Table;
use App\Models\TrialLead;
use App\Services\SaasHqWorkspaceService;
use App\Services\StoreAvailabilityService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    public function __construct(
        private readonly StoreAvailabilityService $storeAvailabilityService,
    ) {}

    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $storeSetting = StoreSetting::first();
        $storeAvailability = $this->storeAvailabilityService->evaluate($storeSetting);

        $ownedIds = (array) $request->session()->get('owned_order_ids', []);
        $activeOrdersCount = 0;

        if (! empty($ownedIds)) {
            $activeOrdersCount = Order::whereIn('id', $ownedIds)
                ->whereNotIn('status', ['delivered', 'completed', 'cancelled'])
                ->count();
        }

        $user = $request->user();
        $subscriptionAlert = null;
        if ($user && ! (bool) ($user->is_super_admin ?? false) && ! empty($user->saas_tenant_id)) {
            $tenant = SaasTenant::find($user->saas_tenant_id);
            if ($tenant && $tenant->isInGracePeriod()) {
                $daysOver = $tenant->daysOverdue();
                $graceLeft = max(0, (int) ($tenant->grace_period_days ?? 5) - $daysOver);
                $subscriptionAlert = [
                    'type' => 'grace_period',
                    'due_date' => $tenant->next_due_date?->format('d/m/Y'),
                    'amount' => (float) $tenant->monthly_fee,
                    'days_overdue' => $daysOver,
                    'days_left' => $graceLeft,
                    'message' => "Sua mensalidade venceu em {$tenant->next_due_date?->format('d/m/Y')}. Regularize em até {$graceLeft} dia(s) para evitar bloqueio automático.",
                ];
            }
        }

        $tenantCtx = app(TenantContext::class);
        $activeTenant = $tenantCtx->tenant();
        $isSuperAdmin = $user && (bool) ($user->is_super_admin ?? false);
        $isImpersonating = $isSuperAdmin && $request->hasSession() && $request->session()->has('impersonated_tenant_id') && $activeTenant;
        $impersonatingTenant = null;
        if ($isImpersonating) {
            $impersonatingTenant = [
                'id' => $activeTenant->id,
                'name' => $activeTenant->restaurant_name,
                'slug' => $activeTenant->slug,
            ];
        }

        $isSaasHqMode = $isSuperAdmin
            && ! $isImpersonating
            && ($activeTenant === null || app(SaasHqWorkspaceService::class)->isHqTenant($activeTenant));

        $demoTenants = [];
        if ($isSuperAdmin && Schema::hasTable('saas_tenants')) {
            $demoTenants = SaasTenant::clientTenants()
                ->whereIn('subscription_status', ['active', 'trial', 'past_due'])
                ->orderByRaw("CASE WHEN slug = 'sresralucchese' THEN 0 ELSE 1 END")
                ->orderBy('restaurant_name')
                ->limit(12)
                ->get(['id', 'restaurant_name', 'slug', 'city', 'state', 'subscription_status'])
                ->map(fn (SaasTenant $t) => [
                    'id' => $t->id,
                    'name' => $t->restaurant_name,
                    'slug' => $t->slug,
                    'city' => collect([$t->city, $t->state])->filter()->implode(' - '),
                    'status' => $t->subscription_status,
                ])
                ->values()
                ->all();
        }

        $qrTable = null;
        if ($request->hasSession()) {
            $qrSession = $request->session()->get('qr_table_session');
            if (is_array($qrSession) && ! empty($qrSession['table_id'])) {
                $notExpired = (int) ($qrSession['expires_at'] ?? 0) > now()->timestamp;
                $tenantMatches = $activeTenant === null
                    || empty($qrSession['tenant_id'])
                    || (string) $qrSession['tenant_id'] === (string) $activeTenant->id;

                if ($notExpired && $tenantMatches) {
                    $liveTable = Table::find($qrSession['table_id']);
                    if ($liveTable) {
                        $qrTable = [
                            'id' => $liveTable->id,
                            'name' => $liveTable->name,
                            'store_slug' => $qrSession['store_slug'] ?? $activeTenant?->slug,
                        ];
                    } else {
                        $request->session()->forget('qr_table_session');
                    }
                } elseif (! $notExpired) {
                    $request->session()->forget('qr_table_session');
                }
            }
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'is_super_admin' => $isSuperAdmin,
                    'saas_tenant_id' => $user->saas_tenant_id ?: $activeTenant?->id,
                ] : null,
            ],
            'activeTenant' => $activeTenant ? [
                'id' => $activeTenant->id,
                'slug' => $activeTenant->slug,
                'name' => $activeTenant->restaurant_name,
                'is_internal_hq' => (bool) ($activeTenant->is_internal_hq ?? false),
            ] : null,
            'isSaasHqMode' => $isSaasHqMode,
            'demoTenants' => $demoTenants,
            'impersonatingTenant' => $impersonatingTenant,
            'subscriptionAlert' => $subscriptionAlert,
            'appName' => $storeSetting?->store_name ?? config('app.name', 'Pedido Feito'),
            'locale' => app()->getLocale(),
            'fallbackLocale' => config('app.fallback_locale'),
            'storeSetting' => $storeSetting ? [
                'store_name' => $storeSetting->store_name,
                'cnpj' => $storeSetting->cnpj,
                'is_open' => $storeSetting->is_open,
                'allow_preorder_when_closed' => (bool) ($storeSetting->allow_preorder_when_closed ?? false),
                'opening_hours' => $storeSetting->opening_hours,
                'logo_url' => $storeSetting->logo_url,
                'cover_url' => $storeSetting->cover_url,
                'story_media' => $storeSetting->story_media,
                'description' => $storeSetting->description,
                'phone' => $storeSetting->phone,
                'full_address' => $storeSetting->full_address,
                'google_maps_embed_url' => $storeSetting->google_maps_embed_url,
                'google_maps_place_url' => $storeSetting->google_maps_place_url ?? null,
                'payment_methods' => $storeSetting->payment_methods,
                'custom_info' => $storeSetting->custom_info,
                'receipt_header_1' => $storeSetting->receipt_header_1,
                'receipt_header_2' => $storeSetting->receipt_header_2,
                'receipt_footer' => $storeSetting->receipt_footer,
                'receipt_show_cnpj' => $storeSetting->receipt_show_cnpj,
                'whatsapp_phone_number' => $storeSetting->whatsapp_phone_number,
                'high_demand_active' => (bool) ($storeSetting->high_demand_active ?? false),
                'high_demand_extra_minutes' => (int) ($storeSetting->high_demand_extra_minutes ?? 20),
                'estimated_delivery_minutes' => (int) ($storeSetting->estimated_delivery_minutes ?? 45),
                'min_order_amount' => (int) ($storeSetting->min_order_amount ?? 1500),
                'cashback_enabled' => (bool) ($storeSetting->cashback_enabled ?? true),
                'cashback_percentage' => (float) ($storeSetting->cashback_percentage ?? 5),
                'points_enabled' => (bool) ($storeSetting->points_enabled ?? false),
                'whatsapp_ai_enabled' => (bool) ($storeSetting->whatsapp_ai_enabled ?? true),
                'whatsapp_ai_agent_name' => $storeSetting->whatsapp_ai_agent_name ?? 'Bia',
                'whatsapp_ai_greeting' => $storeSetting->whatsapp_ai_greeting,
                'meta_pixel_id' => $storeSetting->meta_pixel_id ?: config('services.meta.pixel_id'),
                'mercadopago_public_key' => $storeSetting->mercadopago_public_key ?: config('services.mercadopago.public_key'),
            ] : null,
            'referralStats' => $user ? (function () use ($user): array {
                $prefix = mb_strtoupper(mb_substr((string) ($user->name ?? 'STOR'), 0, 4, 'UTF-8'), 'UTF-8');
                $code = 'PF-'.$prefix.'-15';
                $leadsCount = TrialLead::where('referral_code', $code)->count();
                $convertedCount = TrialLead::where('referral_code', $code)->whereNotNull('converted_tenant_id')->count();

                return [
                    'code' => $code,
                    'leads_count' => $leadsCount,
                    'converted_count' => $convertedCount,
                    'credits_earned' => $convertedCount * 100,
                ];
            })() : null,
            'storeAvailability' => $storeAvailability,
            'activeOrdersCount' => $activeOrdersCount,
            'qrTable' => $qrTable,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\AbandonedCart;
use App\Models\AdCampaign;
use App\Models\AiConversation;
use App\Models\CampaignDispatch;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\MarketingCampaign;
use App\Models\Order;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\TrialLead;
use App\Services\BannerGeneratorService;
use App\Services\LeadProspectorService;
use App\Services\LoyaltyService;
use App\Services\MetaAdsService;
use App\Services\SmartDispatchRulesService;
use App\Services\WhatsAppDispatchService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MarketingController extends Controller
{
    public function __construct(
        private readonly WhatsAppDispatchService $dispatchService,
        private readonly MetaAdsService $metaAdsService,
    ) {}

    public function index(Request $request): Response
    {
        $settings = StoreSetting::current();

        $coupons = Coupon::orderByDesc('created_at')->get();
        $campaigns = MarketingCampaign::with('coupon')->orderByDesc('created_at')->get();
        $adCampaigns = AdCampaign::orderByDesc('created_at')->get();

        $campaignDispatches = CampaignDispatch::with('campaign')
            ->orderByDesc('dispatched_at')
            ->orderByDesc('created_at')
            ->limit(40)
            ->get()
            ->map(fn (CampaignDispatch $d) => [
                'id' => $d->id,
                'campaign_title' => $d->campaign?->title ?? 'Disparo Direto WhatsApp',
                'customer_name' => $d->customer_name,
                'customer_phone' => $d->customer_phone,
                'status' => $d->status,
                'message' => $d->message,
                'dispatched_at' => $d->dispatched_at?->format('d/m H:i') ?? $d->created_at?->format('d/m H:i'),
                'wa_me_url' => $this->dispatchService->buildWaMeUrl((string) $d->customer_phone, (string) $d->message),
            ]);

        $totalOrdersWithCoupon = Order::whereNotNull('coupon_code')->count();
        $newCustomersCount = Customer::where('orders_count', '<=', 1)->count();
        $recurringCustomersCount = Customer::where('orders_count', '>=', 2)->count();

        $inactiveCustomers = Customer::query()
            ->where(function ($q) {
                $q->where('last_order_at', '<=', now()->subDays(15))
                    ->orWhereNull('last_order_at');
            })
            ->orderBy('last_order_at')
            ->limit(25)
            ->get()
            ->map(function (Customer $c) {
                $msg = "Olá {$c->name}! Sentimos sua falta 🍕 Liberamos o cupom *VOLTA10* com 10% OFF para você pedir hoje em nosso cardápio digital!";

                return [
                    'id' => $c->id,
                    'name' => $c->name,
                    'phone' => $c->phone,
                    'orders_count' => (int) ($c->orders_count ?? 0),
                    'cashback_balance' => round(((int) ($c->cashback_balance ?? 0)) / 100, 2),
                    'last_order_at' => $c->last_order_at?->diffForHumans() ?? 'Sem pedido recente',
                    'wa_me_url' => $this->dispatchService->buildWaMeUrl((string) $c->phone, $msg),
                ];
            });

        $customersWithCashback = Customer::where('cashback_balance', '>', 0)
            ->orderByDesc('cashback_balance')
            ->limit(25)
            ->get()
            ->map(function (Customer $c) {
                $balBrl = number_format($c->cashback_balance / 100, 2, ',', '.');
                $msg = "Olá {$c->name}! 🎉 Você possui *R$ {$balBrl} de Cashback* disponível na nossa pizzaria! Peça hoje no cardápio digital e use seu saldo com 1 clique.";

                return [
                    'id' => $c->id,
                    'name' => $c->name,
                    'phone' => $c->phone,
                    'cashback_balance' => round($c->cashback_balance / 100, 2),
                    'points_balance' => (int) ($c->points_balance ?? 0),
                    'orders_count' => (int) ($c->orders_count ?? 0),
                    'wa_me_url' => $this->dispatchService->buildWaMeUrl((string) $c->phone, $msg),
                ];
            });

        // Abandoned Carts recovery statistics (100% real from database)
        $abandonedCarts = AbandonedCart::orderByDesc('last_heartbeat_at')
            ->limit(30)
            ->get()
            ->map(function (AbandonedCart $cart) {
                $itemsList = collect($cart->items_json ?? [])->map(fn ($i) => ($i['quantity'] ?? 1).'x '.($i['name'] ?? 'Item'))->join(', ');
                $msg = 'Olá '.($cart->customer_name ?: 'Cliente')."! Notamos que você deixou seu pedido em aberto ({$itemsList}). Use o cupom *VOLTA10* para concluir agora com desconto!";

                return array_merge($cart->toArray(), [
                    'wa_me_url' => $cart->customer_phone ? $this->dispatchService->buildWaMeUrl($cart->customer_phone, $msg) : null,
                ]);
            });

        $abandonedCount = AbandonedCart::where('status', 'abandoned')->count();
        $recoveredCount = AbandonedCart::where('status', 'recovered')->count();
        $recoveredAmount = (float) AbandonedCart::where('status', 'recovered')->sum('total_amount');
        $abandonedAmount = (float) AbandonedCart::where('status', 'abandoned')->sum('total_amount');

        $paidOrdersCount = Order::whereNotNull('paid_at')->count();
        $topProducts = Product::where('is_active_delivery', true)->limit(4)->get(['id', 'name', 'price', 'promotional_price', 'category', 'image', 'allow_promotion']);
        $isHq = app(TenantContext::class)->isHq();

        $smartRulesService = app(SmartDispatchRulesService::class);
        $smartRules = $smartRulesService->resolveRules($settings);
        $resumed30d = AiConversation::whereNotNull('recovery_sent_at')
            ->where('recovery_sent_at', '>=', now()->subDays(30))
            ->get();
        $recoveredConvOrders = Order::whereIn('id', $resumed30d->pluck('last_order_id')->filter()->all())->get();
        $chatRecoveryStats = [
            'enabled' => (bool) ($settings->chat_recovery_enabled ?? false),
            'delay_minutes' => (int) ($settings->chat_recovery_delay_minutes ?: 30),
            'coupon_id' => $settings->chat_recovery_coupon_id,
            'weekly_limit' => (int) ($settings->chat_recovery_weekly_limit ?: 50),
            'skip_when_closed' => (bool) ($settings->chat_recovery_skip_when_closed ?? true),
            'resumed_30d' => $resumed30d->count(),
            'recovered_30d' => $recoveredConvOrders->count(),
            'recovered_value_30d' => round((float) $recoveredConvOrders->sum('total_amount'), 2),
            'conversion_rate_30d' => $resumed30d->count() > 0 ? round(($recoveredConvOrders->count() / $resumed30d->count()) * 100, 1) : 0.0,
        ];

        $prospectorLeads = $isHq
            ? TrialLead::orderByDesc('created_at')->limit(120)->get()->map(fn (TrialLead $l) => [
                'id' => $l->id,
                'name' => $l->name,
                'restaurant_name' => $l->restaurant_name,
                'segment' => $l->segment,
                'city' => $l->city,
                'state' => $l->state,
                'address' => $l->address,
                'website' => $l->website,
                'google_maps_url' => $l->google_maps_url,
                'google_rating' => $l->google_rating,
                'google_reviews_count' => $l->google_reviews_count,
                'phone' => $l->phone,
                'email' => $l->email,
                'source' => $l->source ?: 'landing',
                'status' => $l->status,
                'notes' => $l->notes,
                'converted_tenant_id' => $l->converted_tenant_id,
                'last_contacted_human' => $l->last_contacted_at?->diffForHumans(),
                'created_human' => $l->created_at?->format('d/m H:i'),
            ])->values()
            : [];

        return Inertia::render('Marketing/Index', [
            'coupons' => $coupons,
            'campaigns' => $campaigns,
            'adCampaigns' => $adCampaigns,
            'campaignDispatches' => $campaignDispatches,
            'prospectorLeads' => $prospectorLeads,
            'googlePlacesConfigured' => ! empty($settings->google_maps_api_key) || ! empty(config('services.google_maps.api_key')),
            'saasLeadStats' => $isHq ? [
                'total_leads' => TrialLead::count(),
                'prospected_count' => TrialLead::where('status', 'prospected')->count(),
                'contacted_count' => TrialLead::where('status', 'contacted')->count(),
                'converted_count' => TrialLead::whereNotNull('converted_tenant_id')->count(),
            ] : null,
            'loyalty' => [
                'cashback_enabled' => (bool) ($settings->cashback_enabled ?? true),
                'cashback_percentage' => (float) ($settings->cashback_percentage ?? 5.0),
                'cashback_valid_days' => (int) ($settings->cashback_valid_days ?? 30),
                'points_enabled' => (bool) ($settings->points_enabled ?? true),
                'points_per_real' => (int) ($settings->points_per_real ?? 1),
                'points_reward_goal' => (int) ($settings->points_reward_goal ?? 100),
                'points_reward_name' => $settings->points_reward_name ?? 'R$ 25 de Desconto no Próximo Pedido',
                'customers_with_cashback' => $customersWithCashback,
            ],
            'smartBroadcasts' => [
                'new_customers_count' => $newCustomersCount,
                'recurring_customers_count' => $recurringCustomersCount,
                'inactive_customers_count' => $inactiveCustomers->count(),
                'coupon_orders_count' => $totalOrdersWithCoupon,
                'inactive_customers' => $inactiveCustomers,
                'campaigns' => $campaigns,
                'smart_rules' => array_values($smartRules),
                'strategies' => array_values(SmartDispatchRulesService::STRATEGIES),
                'promo_products_count' => Product::where('is_active_delivery', true)->where('allow_promotion', true)->count(),
            ],
            'chatRecoveryStats' => $chatRecoveryStats,
            'abandonedCartStats' => [
                'abandoned_count' => $abandonedCount,
                'recovered_count' => $recoveredCount,
                'recovered_amount' => $recoveredAmount,
                'abandoned_amount' => $abandonedAmount,
                'carts' => $abandonedCarts,
            ],
            'paidTraffic' => [
                'total_orders' => $paidOrdersCount,
                'top_products' => $topProducts,
                'ad_campaigns' => $adCampaigns,
                'meta_ads_daily_budget' => (float) ($settings->meta_ads_daily_budget ?? 10.00),
                'meta_ads_auto_pilot' => (bool) ($settings->meta_ads_auto_pilot ?? true),
                'meta_ads_configured' => $this->metaAdsService->isConfigured($settings),
                'meta_ad_account_id' => $this->metaAdsService->resolveCredentials($settings)['ad_account_id'] ?: null,
            ],
        ]);
    }

    // ==================== CAMPAIGNS & DISPATCHES ====================

    public function storeCampaign(Request $request)
    {
        $validated = $request->validate([
            'id' => ['nullable', 'uuid'],
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'in:smart_dispatch,winback,scheduled,seasonal'],
            'audience_filter' => ['required', 'string', 'in:all,inactive_30d,inactive_15d,high_value,first_order,prospected,new_leads,contacted,active_trials'],
            'channel' => ['required', 'string', 'in:whatsapp,sms,push'],
            'message_template' => ['required', 'string', 'max:1000'],
            'coupon_id' => ['nullable', 'uuid', 'exists:coupons,id'],
            'discount_label' => ['nullable', 'string', 'max:50'],
            'schedule_type' => ['required', 'string', 'in:immediate,recurring,trigger'],
            'send_hour' => ['nullable', 'string', 'max:10'],
            'days_of_week' => ['nullable', 'array'],
        ]);

        if (! empty($validated['id'])) {
            $campaign = MarketingCampaign::findOrFail($validated['id']);
            $campaign->update($validated);
            $msg = 'Campanha atualizada com sucesso!';
        } else {
            $campaign = MarketingCampaign::create($validated);
            $msg = 'Campanha de marketing criada com sucesso!';
        }

        return redirect()->back()->with('success', $msg);
    }

    public function toggleCampaign(MarketingCampaign $campaign)
    {
        $newStatus = $campaign->status === 'active' ? 'paused' : 'active';
        $campaign->update(['status' => $newStatus]);

        return redirect()->back()->with('success', $newStatus === 'active' ? 'Campanha ativada!' : 'Campanha pausada!');
    }

    public function deleteCampaign(MarketingCampaign $campaign)
    {
        $campaign->delete();

        return redirect()->back()->with('success', 'Campanha removida com sucesso!');
    }

    public function triggerDispatch(Request $request, MarketingCampaign $campaign)
    {
        $customPhone = $request->input('custom_phone');
        $customName = $request->input('custom_name');

        $result = $this->dispatchService->dispatchCampaign($campaign, $customPhone, $customName);
        $sentCount = $result['sent_count'];

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'sent_count' => $sentCount,
                'dispatches' => $result['dispatches'],
                'first_wa_me_url' => $result['first_wa_me_url'],
            ]);
        }

        return redirect()->back()->with('success', "Disparo executado com sucesso para {$sentCount} cliente(s)!");
    }

    /**
     * Dispatches an individual or test WhatsApp message to a specific customer or phone number.
     */
    public function sendDirectCustomerWhatsApp(Request $request)
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'message' => ['required', 'string', 'max:1000'],
            'campaign_id' => ['nullable', 'uuid'],
        ]);

        $campaign = ! empty($validated['campaign_id'])
            ? MarketingCampaign::find($validated['campaign_id'])
            : MarketingCampaign::first();

        if (! $campaign) {
            $campaign = MarketingCampaign::create([
                'title' => 'Disparo Direto & Individual WhatsApp',
                'type' => 'smart_dispatch',
                'audience_filter' => 'all',
                'channel' => 'whatsapp',
                'message_template' => $validated['message'],
                'status' => 'active',
                'schedule_type' => 'immediate',
            ]);
        }

        $cleanPhone = $this->dispatchService->normalizePhone($validated['phone']);
        $customerName = $validated['customer_name'] ?: (app(TenantContext::class)->isHq() ? 'Gestor Restaurante' : 'Cliente WhatsApp');
        $isHq = app(TenantContext::class)->isHq();

        $customerId = null;
        if (! $isHq) {
            $customer = Customer::firstOrCreate(
                ['phone' => $cleanPhone],
                ['name' => $customerName]
            );
            $customerId = $customer->id;
            $customerName = $customer->name;
        } else {
            TrialLead::where('phone', $cleanPhone)->update([
                'last_contacted_at' => now(),
                'status' => 'contacted',
            ]);
        }

        $renderedMsg = $this->dispatchService->renderTemplate($validated['message'], [
            'name' => $customerName,
            'restaurant_name' => $customerName,
            'coupon' => $isHq ? 'TRIAL15' : (Coupon::where('is_active', true)->value('code') ?? 'VOLTA10'),
        ]);

        $delivery = $this->dispatchService->sendMessage($cleanPhone, $renderedMsg);

        $dispatch = CampaignDispatch::create([
            'marketing_campaign_id' => $campaign->id,
            'customer_id' => $customerId,
            'customer_name' => $customerName,
            'customer_phone' => $cleanPhone,
            'status' => $delivery['status'],
            'message' => $renderedMsg,
            'dispatched_at' => now(),
        ]);

        $campaign->increment('total_sent');
        $campaign->update(['last_dispatched_at' => now()]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'dispatch' => $dispatch,
                'wa_me_url' => $delivery['wa_me_url'],
                'delivered_via' => $delivery['delivered_via'],
            ]);
        }

        return redirect()->back()->with('success', "Mensagem disparada para {$customerName} ({$cleanPhone})!");
    }

    // ==================== ABANDONED CARTS ====================

    public function triggerCartRecovery(Request $request, AbandonedCart $cart)
    {
        $result = $this->dispatchService->dispatchCartRecovery($cart, $request->input('coupon_code'));

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'wa_me_url' => $result['wa_me_url'],
                'message' => $result['message'],
                'delivered_via' => $result['delivered_via'],
            ]);
        }

        return redirect()->back()->with('success', "Mensagem de recuperação enviada para {$cart->customer_name} no WhatsApp!");
    }

    public function recordCartHeartbeat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'session_id' => ['required', 'string', 'max:100'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'items' => ['required', 'array'],
            'total_amount' => ['required', 'numeric', 'min:0'],
            'current_step' => ['nullable', 'string', 'max:50'],
        ]);

        $cart = AbandonedCart::updateOrCreate(
            ['session_id' => $validated['session_id']],
            [
                'customer_name' => $validated['customer_name'] ?? null,
                'customer_phone' => ! empty($validated['customer_phone']) ? preg_replace('/\D+/', '', $validated['customer_phone']) : null,
                'items_json' => $validated['items'],
                'total_amount' => (float) $validated['total_amount'],
                'current_step' => $validated['current_step'] ?? 'cart',
                'status' => 'abandoned',
                'last_heartbeat_at' => now(),
            ]
        );

        return response()->json(['success' => true, 'cart_id' => $cart->id]);
    }

    // ==================== AD CAMPAIGNS (TRÁFEGO PAGO) ====================

    public function storeAdCampaign(Request $request)
    {
        $validated = $request->validate([
            'id' => ['nullable', 'uuid'],
            'name' => ['required', 'string', 'max:255'],
            'platform' => ['required', 'string', 'in:meta_ads,google_ads,tiktok'],
            'utm_campaign' => ['required', 'string', 'max:100'],
            'daily_budget' => ['required', 'numeric', 'min:5'],
            'weekly_management_fee' => ['nullable', 'numeric', 'min:0'],
            'target_audience' => ['nullable', 'string', 'max:255'],
            'radius_km' => ['nullable', 'integer', 'min:1', 'max:100'],
            'ad_headline' => ['nullable', 'string', 'max:255'],
            'ad_body' => ['nullable', 'string', 'max:1000'],
            'creative_image_url' => ['nullable', 'string', 'max:500'],
        ]);

        if (! empty($validated['id'])) {
            $adCamp = AdCampaign::findOrFail($validated['id']);
            $adCamp->update($validated);
        } else {
            $adCamp = AdCampaign::create(array_merge($validated, [
                'status' => 'active',
                'utm_source' => $validated['platform'] === 'meta_ads' ? 'meta_ads' : $validated['platform'],
                'utm_medium' => 'cpc',
            ]));
        }

        if ($adCamp->platform === 'meta_ads') {
            $adCamp = $this->metaAdsService->publishOrSyncCampaign($adCamp);
        }

        $msg = $adCamp->meta_campaign_id
            ? "Anúncio '{$adCamp->name}' publicado na Meta Marketing API (ID {$adCamp->meta_campaign_id})!"
            : ($adCamp->last_sync_error
                ? "Campanha salva localmente. Aviso Meta API: {$adCamp->last_sync_error}"
                : 'Campanha salva em Rastreamento UTM Local! Conecte seu Token Meta em Configurações → Integrações para veicular automaticamente.');

        return redirect()->back()->with('success', $msg);
    }

    public function toggleAdCampaign(AdCampaign $adCampaign)
    {
        $newStatus = $adCampaign->status === 'active' ? 'paused' : 'active';
        $updated = $this->metaAdsService->updateRemoteStatus($adCampaign, $newStatus);

        $msg = $updated->meta_campaign_id
            ? ($newStatus === 'active' ? 'Anúncio ativado na Meta Ads!' : 'Anúncio pausado na Meta Ads!')
            : ($newStatus === 'active' ? 'Rastreamento UTM ativado!' : 'Rastreamento UTM pausado!');

        return redirect()->back()->with('success', $msg);
    }

    public function syncAdCampaign(AdCampaign $adCampaign)
    {
        $updated = empty($adCampaign->meta_campaign_id)
            ? $this->metaAdsService->publishOrSyncCampaign($adCampaign)
            : $this->metaAdsService->syncInsights($adCampaign);

        if ($updated->last_sync_error) {
            return redirect()->back()->with('error', "Erro Meta Ads: {$updated->last_sync_error}");
        }

        $msg = $updated->meta_campaign_id
            ? "Campanha '{$updated->name}' sincronizada com a Meta ({$updated->effective_status})!"
            : 'Meta Marketing API ainda não configurada. Conecte em Configurações → Integrações.';

        return redirect()->back()->with('success', $msg);
    }

    public function syncAllAdCampaigns()
    {
        if (! $this->metaAdsService->isConfigured()) {
            return redirect()->back()->with('error', 'Configure Meta Access Token, Ad Account ID e Page ID em Configurações → Integrações antes de sincronizar.');
        }

        $res = $this->metaAdsService->syncAllInsights();

        return redirect()->back()->with('success', "Sincronização Meta Ads concluída: {$res['synced']} campanha(s) atualizada(s), {$res['errors']} erro(s).");
    }

    public function deleteAdCampaign(AdCampaign $adCampaign)
    {
        $this->metaAdsService->deleteRemoteCampaign($adCampaign);
        $adCampaign->delete();

        return redirect()->back()->with('success', 'Campanha de tráfego removida!');
    }

    // ==================== LOYALTY & COUPONS ====================

    public function updateLoyalty(Request $request)
    {
        $validated = $request->validate([
            'cashback_enabled' => ['required', 'boolean'],
            'cashback_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'cashback_valid_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'points_enabled' => ['nullable', 'boolean'],
            'points_per_real' => ['nullable', 'integer', 'min:1', 'max:10'],
            'points_reward_goal' => ['nullable', 'integer', 'min:10', 'max:10000'],
            'points_reward_name' => ['nullable', 'string', 'max:255'],
            'meta_ads_daily_budget' => ['nullable', 'numeric', 'min:5'],
            'meta_ads_auto_pilot' => ['nullable', 'boolean'],
        ]);

        $settings = StoreSetting::current();
        $settings->update([
            'cashback_enabled' => (bool) $validated['cashback_enabled'],
            'cashback_percentage' => (float) $validated['cashback_percentage'],
            'cashback_valid_days' => (int) ($validated['cashback_valid_days'] ?? 30),
            'points_enabled' => (bool) ($validated['points_enabled'] ?? false),
            'points_per_real' => (int) ($validated['points_per_real'] ?? 1),
            'points_reward_goal' => (int) ($validated['points_reward_goal'] ?? 100),
            'points_reward_name' => $validated['points_reward_name'] ?? 'R$ 25 de Desconto no Próximo Pedido',
            'meta_ads_daily_budget' => (float) ($validated['meta_ads_daily_budget'] ?? 10.00),
            'meta_ads_auto_pilot' => (bool) ($validated['meta_ads_auto_pilot'] ?? true),
        ]);

        return redirect()->back()->with('success', 'Configurações de fidelidade e automação atualizadas!');
    }

    public function storeCoupon(Request $request)
    {
        $tenantId = app(TenantContext::class)->id();
        $uniqueCodeRule = Rule::unique('coupons', 'code');
        if ($tenantId !== null) {
            $uniqueCodeRule = $uniqueCodeRule->where(fn ($q) => $q->where('saas_tenant_id', $tenantId));
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', $uniqueCodeRule],
            'description' => ['nullable', 'string', 'max:255'],
            'discount_type' => ['required', 'in:percentage,fixed,free_shipping'],
            'discount_value' => ['required', 'numeric', 'min:0'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'max_uses_per_customer' => ['nullable', 'integer', 'min:1'],
            'show_on_menu' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'expires_at' => ['nullable', 'date'],
        ]);

        Coupon::create([
            'code' => strtoupper(trim($validated['code'])),
            'description' => $validated['description'] ?? null,
            'discount_type' => $validated['discount_type'],
            'discount_value' => (float) $validated['discount_value'],
            'min_order_amount' => (float) ($validated['min_order_amount'] ?? 0),
            'max_uses' => $validated['max_uses'] ?? null,
            'max_uses_per_customer' => $validated['max_uses_per_customer'] ?? null,
            'show_on_menu' => (bool) ($validated['show_on_menu'] ?? true),
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'expires_at' => $validated['expires_at'] ?? null,
        ]);

        return redirect()->back()->with('success', 'Cupom criado com sucesso!');
    }

    public function updateCoupon(Request $request, Coupon $coupon)
    {
        $tenantId = app(TenantContext::class)->id();
        $uniqueCodeRule = Rule::unique('coupons', 'code')->ignore($coupon->id);
        if ($tenantId !== null) {
            $uniqueCodeRule = $uniqueCodeRule->where(fn ($q) => $q->where('saas_tenant_id', $tenantId));
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', $uniqueCodeRule],
            'description' => ['nullable', 'string', 'max:255'],
            'discount_type' => ['required', 'in:percentage,fixed,free_shipping'],
            'discount_value' => ['required', 'numeric', 'min:0'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'max_uses_per_customer' => ['nullable', 'integer', 'min:1'],
            'show_on_menu' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'expires_at' => ['nullable', 'date'],
        ]);

        $coupon->update([
            'code' => strtoupper(trim($validated['code'])),
            'description' => $validated['description'] ?? null,
            'discount_type' => $validated['discount_type'],
            'discount_value' => (float) $validated['discount_value'],
            'min_order_amount' => (float) ($validated['min_order_amount'] ?? 0),
            'max_uses' => $validated['max_uses'] ?? null,
            'max_uses_per_customer' => $validated['max_uses_per_customer'] ?? null,
            'show_on_menu' => array_key_exists('show_on_menu', $validated) ? (bool) $validated['show_on_menu'] : $coupon->show_on_menu,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $coupon->is_active,
            'expires_at' => $validated['expires_at'] ?? null,
        ]);

        return redirect()->back()->with('success', 'Cupom atualizado com sucesso!');
    }

    public function toggleCoupon(Coupon $coupon)
    {
        $coupon->update(['is_active' => ! $coupon->is_active]);

        return redirect()->back()->with('success', $coupon->is_active ? 'Cupom ativado!' : 'Cupom pausado!');
    }

    public function destroyCoupon(Coupon $coupon)
    {
        $coupon->delete();

        return redirect()->back()->with('success', 'Cupom removido!');
    }

    // ==================== PUBLIC DIGITAL MENU API ====================

    public function validateCouponApi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'subtotal' => ['required', 'numeric', 'min:0'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0'],
        ]);

        $code = strtoupper(trim($validated['code']));
        $subtotal = (float) $validated['subtotal'];
        $deliveryFee = (float) ($validated['delivery_fee'] ?? 0);

        $coupon = Coupon::where('code', $code)->first();

        if (! $coupon || ! $coupon->isValidFor($subtotal)) {
            return response()->json([
                'valid' => false,
                'message' => $coupon && $subtotal < (float) $coupon->min_order_amount
                    ? 'Pedido mínimo para este cupom é R$ '.number_format((float) $coupon->min_order_amount, 2, ',', '.')
                    : 'Cupom inválido, expirado ou esgotado.',
            ], 422);
        }

        $discount = $coupon->calculateDiscount($subtotal, $deliveryFee);

        return response()->json([
            'valid' => true,
            'code' => $coupon->code,
            'discount_type' => $coupon->discount_type,
            'discount_value' => (float) $coupon->discount_value,
            'discount' => $discount,
            'discount_amount' => $discount,
            'description' => $coupon->description,
        ]);
    }

    public function customerLoyalty(Request $request, LoyaltyService $loyaltyService): JsonResponse
    {
        $phone = (string) $request->query('phone', '');
        $data = $loyaltyService->lookup($phone);

        if (! $data) {
            return response()->json([
                'found' => false,
                'loyalty' => null,
                'cashback_balance' => 0.0,
                'points_balance' => 0,
            ]);
        }

        return response()->json(array_merge([
            'found' => true,
            'loyalty' => $data,
        ], $data));
    }

    // ==================== B2B SAAS HQ PROSPECTOR (GOOGLE PLACES) & CREATIVES ====================

    public function searchProspects(Request $request, LeadProspectorService $prospector): JsonResponse
    {
        $validated = $request->validate([
            'segment' => ['required', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:120'],
            'page_token' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $prospector->searchRestaurants(
            $validated['segment'],
            $validated['city'],
            $validated['page_token'] ?? null
        );

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }

    public function importProspects(Request $request, LeadProspectorService $prospector): JsonResponse
    {
        $validated = $request->validate([
            'prospects' => ['required', 'array', 'min:1', 'max:30'],
            'prospects.*.restaurant_name' => ['required', 'string', 'max:160'],
            'prospects.*.google_place_id' => ['nullable', 'string', 'max:120'],
            'prospects.*.segment' => ['nullable', 'string', 'max:120'],
            'prospects.*.city' => ['nullable', 'string', 'max:120'],
            'prospects.*.address' => ['nullable', 'string', 'max:255'],
            'prospects.*.phone' => ['nullable', 'string', 'max:30'],
            'prospects.*.website' => ['nullable', 'string', 'max:255'],
            'prospects.*.google_maps_url' => ['nullable', 'string', 'max:500'],
            'prospects.*.google_rating' => ['nullable', 'numeric'],
            'prospects.*.google_reviews_count' => ['nullable', 'integer'],
        ]);

        $result = $prospector->importProspects($validated['prospects']);

        return response()->json([
            'success' => true,
            'imported' => $result['imported'],
            'skipped' => $result['skipped'],
            'message' => "{$result['imported']} restaurante(s) salvos no funil B2B do HQ ({$result['skipped']} já existentes ignorados).",
        ]);
    }

    public function storeManualLead(Request $request)
    {
        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'restaurant_name' => ['required', 'string', 'max:160'],
            'segment' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:160'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $phoneDigits = $this->dispatchService->normalizePhone($validated['phone']);

        TrialLead::create([
            'name' => $validated['name'] ?: ('Gestor '.$validated['restaurant_name']),
            'restaurant_name' => $validated['restaurant_name'],
            'segment' => $validated['segment'] ?? null,
            'city' => $validated['city'] ?? null,
            'phone' => $phoneDigits,
            'email' => strtolower(trim((string) ($validated['email'] ?? ''))),
            'source' => 'manual',
            'status' => 'prospected',
            'notes' => $validated['notes'] ?? 'Adicionado manualmente no funil B2B do HQ.',
        ]);

        return redirect()->back()->with('success', "Lead '{$validated['restaurant_name']}' adicionado ao funil comercial do HQ!");
    }

    public function updateLeadStatus(Request $request, TrialLead $lead)
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:new,prospected,qualified,contacted,converted,archived'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $lead->update([
            'status' => $validated['status'],
            'notes' => $validated['notes'] ?? $lead->notes,
        ]);

        return redirect()->back()->with('success', 'Status do lead atualizado!');
    }

    public function generateSaasCreative(Request $request, BannerGeneratorService $bannerService): JsonResponse
    {
        $validated = $request->validate([
            'headline' => ['required', 'string', 'max:120'],
            'subheadline' => ['nullable', 'string', 'max:160'],
            'cta_text' => ['nullable', 'string', 'max:60'],
        ]);

        $imageUrl = $bannerService->generateSaasBanner(
            $validated['headline'],
            $validated['subheadline'] ?: 'Cardapio Digital 0% Taxa · PDV · Salao · KDS · 11 IAs',
            $validated['cta_text'] ?: 'TESTE 15 DIAS GRATIS >',
            'ad_creative'
        );

        return response()->json([
            'success' => true,
            'image_url' => $imageUrl,
        ]);
    }

    public function saveSmartRules(Request $request, SmartDispatchRulesService $rulesService)
    {
        $validated = $request->validate([
            'rules' => ['required', 'array'],
            'rules.*.key' => ['required', 'string', 'in:new_customers,frequency_boost,winback_90d'],
            'rules.*.enabled' => ['required', 'boolean'],
            'rules.*.strategy' => ['required', 'integer', 'min:1', 'max:5'],
            'rules.*.coupon_code' => ['required', 'string', 'max:30'],
            'rules.*.weekly_limit' => ['required', 'integer', 'min:1', 'max:1000'],
            'rules.*.min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'run_now' => ['nullable', 'boolean'],
        ]);

        $settings = StoreSetting::current();
        $existing = $rulesService->resolveRules($settings);
        foreach ($validated['rules'] as $item) {
            $key = $item['key'];
            $existing[$key] = array_merge($existing[$key] ?? [], [
                'enabled' => (bool) $item['enabled'],
                'strategy' => (int) $item['strategy'],
                'coupon_code' => strtoupper(trim((string) $item['coupon_code'])),
                'weekly_limit' => (int) $item['weekly_limit'],
                'min_order_amount' => (float) ($item['min_order_amount'] ?? 40),
            ]);
        }

        $settings->update(['smart_dispatch_rules' => $existing]);

        $dispatched = 0;
        if ($request->boolean('run_now')) {
            $dispatched = $rulesService->runSmartBroadcastsForCurrentTenant($settings->fresh(), true);
        }

        $runMessage = $dispatched > 0
            ? "Disparos inteligentes salvos e executados ({$dispatched} envio(s) disparados)."
            : 'Regras salvas! 0 envios agora (verifique se há clientes elegíveis com Opt-in WhatsApp ativo em Atendimento → Contatos).';

        return redirect()->back()->with(
            'success',
            $request->boolean('run_now')
                ? $runMessage
                : 'Regras dos Disparos Inteligentes salvas com sucesso!'
        );
    }

    public function saveChatRecoverySettings(Request $request)
    {
        $validated = $request->validate([
            'chat_recovery_enabled' => ['required', 'boolean'],
            'chat_recovery_delay_minutes' => ['required', 'integer', 'in:10,30,60'],
            'chat_recovery_coupon_id' => ['nullable', 'uuid', 'exists:coupons,id'],
            'chat_recovery_weekly_limit' => ['required', 'integer', 'min:1', 'max:1000'],
            'chat_recovery_skip_when_closed' => ['required', 'boolean'],
        ]);

        StoreSetting::current()->update($validated);

        return redirect()->back()->with('success', 'Configurações do Recuperador de Conversas salvas com sucesso!');
    }
}

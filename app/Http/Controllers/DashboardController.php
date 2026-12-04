<?php

namespace App\Http\Controllers;

use App\Models\AdCampaign;
use App\Models\AiConversation;
use App\Models\CashRegister;
use App\Models\MarketingCampaign;
use App\Models\Order;
use App\Models\PizzaFlavor;
use App\Models\Product;
use App\Models\SaasInvoice;
use App\Models\SaasTenant;
use App\Models\SocialPost;
use App\Models\StoreSetting;
use App\Models\TrialLead;
use App\Services\SaasHqWorkspaceService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index(Request $request, SaasHqWorkspaceService $hqService)
    {
        $tenantContext = app(TenantContext::class);
        $activeTenant = $tenantContext->tenant();
        $user = $request->user();
        $isImpersonating = $user && (bool) ($user->is_super_admin ?? false)
            && $request->hasSession()
            && $request->session()->has('impersonated_tenant_id');

        if ($user && (bool) ($user->is_super_admin ?? false) && ! $isImpersonating && ($hqService->isHqTenant($activeTenant) || $activeTenant === null)) {
            return $this->renderHqDashboard($activeTenant);
        }

        $today = today();

        $stats = Cache::remember($tenantContext->cacheKey('dashboard_stats'), 60, fn () => [
            'revenue_today' => ((float) Order::whereDate('paid_at', $today)
                ->whereNotIn('status', ['cancelled', 'rejected'])
                ->selectRaw('COALESCE(SUM(total_amount + COALESCE(service_fee_amount, 0) - COALESCE(discount_amount, 0)), 0) as net_total')
                ->value('net_total')) / 100,
            'revenue_yesterday' => ((float) Order::whereDate('paid_at', $today->copy()->subDay())
                ->whereNotIn('status', ['cancelled', 'rejected'])
                ->selectRaw('COALESCE(SUM(total_amount + COALESCE(service_fee_amount, 0) - COALESCE(discount_amount, 0)), 0) as net_total')
                ->value('net_total')) / 100,
            'orders_today' => Order::whereDate('created_at', $today)
                ->whereNotIn('status', ['cancelled', 'rejected'])
                ->excludingDrinkOnly()
                ->count(),
            'orders_yesterday' => Order::whereDate('created_at', $today->copy()->subDay())
                ->whereNotIn('status', ['cancelled', 'rejected'])
                ->excludingDrinkOnly()
                ->count(),
            'active_orders' => Order::whereIn('status', ['pending', 'preparing', 'ready'])
                ->excludingDrinkOnly()
                ->count(),
            'products_count' => Product::count(),
            'flavors_count' => PizzaFlavor::count(),
            'cash_register_open' => CashRegister::where('status', 'open')->exists(),
        ]);

        $recentOrders = Order::with('table')
            ->orderByDesc('updated_at')
            ->limit(5)
            ->get()
            ->map(fn ($o) => [
                'id' => $o->id,
                'short_code' => $o->short_code,
                'customer_name' => $o->customer_name ?? 'Cliente',
                'total_amount' => (float) $o->total_amount,
                'status' => $o->status,
                'created_at' => $o->created_at->format('H:i'),
            ]);

        return Inertia::render('Dashboard/Index', [
            'stats' => $stats,
            'recentOrders' => $recentOrders,
        ]);
    }

    private function renderHqDashboard(?SaasTenant $hqTenant)
    {
        $monthStart = now()->startOfMonth();
        $clients = Schema::hasTable('saas_tenants')
            ? SaasTenant::clientTenants()->get()
            : collect();

        $mrr = round((float) $clients->where('subscription_status', 'active')->sum('monthly_fee'), 2);
        $activeClients = $clients->where('subscription_status', 'active')->count();
        $trialClients = $clients->where('subscription_status', 'trial')->count();
        $overdueClients = $clients->filter(fn (SaasTenant $t) => $t->isOverdue() || $t->isBlockedByBilling())->count();

        $monthReceived = Schema::hasTable('saas_invoices')
            ? round((float) SaasInvoice::where('status', 'paid')->where('paid_at', '>=', $monthStart)->sum('amount'), 2)
            : 0.0;

        $allLeads = Schema::hasTable('trial_leads')
            ? TrialLead::orderByDesc('created_at')->get()
            : collect();

        $leadsBySource = $allLeads
            ->groupBy(fn (TrialLead $l) => $l->source ?: 'landing')
            ->map(fn ($group) => $group->count())
            ->toArray();

        $convertedCount = $allLeads->whereNotNull('converted_tenant_id')->count();
        $totalLeadsCount = $allLeads->count();

        $recentLeads = $allLeads->take(8)->map(fn (TrialLead $lead) => [
            'id' => $lead->id,
            'name' => $lead->name,
            'restaurant_name' => $lead->restaurant_name,
            'city' => collect([$lead->city, $lead->state])->filter()->implode(' - '),
            'phone' => $lead->phone,
            'source' => $lead->source ?: 'landing',
            'status' => $lead->status,
            'monthly_revenue' => $lead->monthly_revenue,
            'google_rating' => $lead->google_rating,
            'converted_tenant_id' => $lead->converted_tenant_id,
            'created_human' => $lead->created_at?->format('d/m H:i'),
        ])->values();

        $conversationsByChannel = Schema::hasTable('ai_conversations')
            ? AiConversation::selectRaw('channel, COUNT(*) as total')
                ->groupBy('channel')
                ->pluck('total', 'channel')
                ->toArray()
            : [];

        $socialPostsTotal = Schema::hasTable('social_posts') ? SocialPost::count() : 0;
        $socialPostsScheduled = Schema::hasTable('social_posts') ? SocialPost::where('status', 'scheduled')->count() : 0;
        $socialPostsPublished = Schema::hasTable('social_posts') ? SocialPost::where('status', 'published')->count() : 0;
        $adCampaignsCount = Schema::hasTable('ad_campaigns') ? AdCampaign::count() : 0;
        $adClicks = Schema::hasTable('ad_campaigns') ? (int) AdCampaign::sum('clicks_count') : 0;
        $adSpend = Schema::hasTable('ad_campaigns') ? round((float) AdCampaign::sum('spend_amount'), 2) : 0.0;
        $whatsappCampaignsSent = Schema::hasTable('marketing_campaigns') ? (int) MarketingCampaign::sum('total_sent') : 0;

        $settings = StoreSetting::current();

        return Inertia::render('Dashboard/HqIndex', [
            'hqStats' => [
                'mrr' => $mrr,
                'active_clients' => $activeClients,
                'trial_clients' => $trialClients,
                'overdue_clients' => $overdueClients,
                'month_received' => $monthReceived,
                'total_leads' => $totalLeadsCount,
                'open_leads' => $allLeads->whereNull('converted_tenant_id')->count(),
                'converted_leads' => $convertedCount,
                'conversion_rate' => $totalLeadsCount > 0 ? round(($convertedCount / $totalLeadsCount) * 100, 1) : 0.0,
                'leads_by_source' => $leadsBySource,
                'omnichannel_total' => array_sum($conversationsByChannel),
                'omnichannel_channels' => $conversationsByChannel,
                'social_posts_total' => $socialPostsTotal,
                'social_posts_scheduled' => $socialPostsScheduled,
                'social_posts_published' => $socialPostsPublished,
                'ad_campaigns_count' => $adCampaignsCount,
                'ad_clicks' => $adClicks,
                'ad_spend' => $adSpend,
                'whatsapp_sent' => $whatsappCampaignsSent,
            ],
            'recentLeads' => $recentLeads,
            'integrationsStatus' => [
                'whatsapp_coexy' => ! empty($settings->whatsapp_gateway_token) && ! empty($settings->whatsapp_gateway_instance),
                'meta_ads' => ! empty($settings->meta_access_token) && ! empty($settings->meta_ad_account_id),
                'instagram_facebook' => ! empty($settings->meta_access_token) && (! empty($settings->meta_page_id) || ! empty($settings->meta_ig_user_id)),
                'tiktok' => ! empty($settings->tiktok_access_token),
                'google_places' => ! empty($settings->google_maps_api_key) || ! empty(config('services.google_maps.api_key')),
                'google_business' => ! empty($settings->google_oauth_refresh_token) && ! empty($settings->google_business_location_id),
                'ai_llm' => ! empty($settings->ai_api_key) && in_array($settings->ai_provider, ['gemini', 'openai'], true),
            ],
            'hqWebhookUrl' => url('/api/webhooks/coexy/'.($hqTenant?->slug ?: SaasHqWorkspaceService::HQ_SLUG)),
        ]);
    }
}

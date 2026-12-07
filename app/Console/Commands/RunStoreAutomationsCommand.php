<?php

namespace App\Console\Commands;

use App\Models\AbandonedCart;
use App\Models\MarketingCampaign;
use App\Models\SaasTenant;
use App\Models\SocialPost;
use App\Models\StoreSetting;
use App\Services\IfoodIntegrationService;
use App\Services\IntegrationOAuthService;
use App\Services\MetaAdsService;
use App\Services\MetaSocialPublishService;
use App\Services\OrderReviewService;
use App\Services\SaasBillingService;
use App\Services\SmartDispatchRulesService;
use App\Services\WhatsAppDispatchService;
use App\Support\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class RunStoreAutomationsCommand extends Command
{
    protected $signature = 'pf:run-automations {--force-sync : Force Meta Ads insights sync regardless of 15m lock}';

    protected $description = 'Executes scheduled Pedido Feito automations: abandoned cart recovery, recurring WhatsApp campaigns, scheduled social posts, Meta Ads insights sync, iFood polling, and SaaS billing overdue sync.';

    public function handle(
        WhatsAppDispatchService $dispatchService,
        MetaSocialPublishService $socialPublishService,
        MetaAdsService $metaAdsService,
        IfoodIntegrationService $ifoodService,
        SaasBillingService $billingService,
    ): int {
        $totals = [
            'carts' => 0,
            'campaigns' => 0,
            'posts' => 0,
            'ads' => 0,
            'ifood_orders' => 0,
            'overdue_invoices' => 0,
            'past_due_tenants' => 0,
            'tenant_errors' => 0,
        ];

        $tenants = Schema::hasTable('saas_tenants')
            ? SaasTenant::whereIn('subscription_status', ['trial', 'active', 'past_due'])->get()
            : collect();

        if ($tenants->isNotEmpty()) {
            $tenantContext = app(TenantContext::class);
            foreach ($tenants as $tenant) {
                try {
                    $metrics = $tenantContext->runForTenant($tenant, fn () => $this->runAutomationsForCurrentScope(
                        $dispatchService,
                        $socialPublishService,
                        $metaAdsService,
                        $ifoodService,
                    ));

                    foreach ($metrics as $k => $v) {
                        $totals[$k] += $v;
                    }
                } catch (\Throwable $e) {
                    $totals['tenant_errors']++;
                    Log::error('pf:run-automations tenant execution failed', [
                        'tenant_id' => $tenant->id,
                        'slug' => $tenant->slug,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            if ($this->option('force-sync') || Cache::add('pf_saas_billing_sync_lock', true, now()->addHours(12))) {
                try {
                    $billingSync = $billingService->syncOverdueTenantsAndInvoices();
                    $totals['overdue_invoices'] = $billingSync['overdue_invoices'];
                    $totals['past_due_tenants'] = $billingSync['past_due_tenants'];
                } catch (\Throwable $e) {
                    Log::error('pf:run-automations SaaS billing sync failed: '.$e->getMessage());
                }
            }
        } else {
            $metrics = $this->runAutomationsForCurrentScope(
                $dispatchService,
                $socialPublishService,
                $metaAdsService,
                $ifoodService,
            );
            foreach ($metrics as $k => $v) {
                $totals[$k] = $v;
            }
        }

        $this->info("Automations complete: carts={$totals['carts']}, campaigns={$totals['campaigns']}, posts={$totals['posts']}, ads={$totals['ads']}, ifood_orders={$totals['ifood_orders']}, overdue_invoices={$totals['overdue_invoices']}, past_due_tenants={$totals['past_due_tenants']}, tenant_errors={$totals['tenant_errors']}");

        return self::SUCCESS;
    }

    /**
     * @return array{carts: int, campaigns: int, posts: int, ads: int, ifood_orders: int}
     */
    private function runAutomationsForCurrentScope(
        WhatsAppDispatchService $dispatchService,
        MetaSocialPublishService $socialPublishService,
        MetaAdsService $metaAdsService,
        IfoodIntegrationService $ifoodService,
    ): array {
        $settings = StoreSetting::current();
        $isHq = app(TenantContext::class)->isHq();
        $cartsRecovered = 0;
        $campaignsSent = 0;
        $postsPublished = 0;
        $adsSynced = 0;
        $ifoodImported = 0;

        // 0. Proactive OAuth token refresh (e.g. Mercado Pago 180-day refresh token)
        try {
            app(IntegrationOAuthService::class)->refreshExpiringTokensForCurrentTenant($settings);
        } catch (\Throwable $e) {
            Log::warning('OAuth preventive token refresh error: '.$e->getMessage());
        }

        // 1. Automatic Abandoned Cart Recovery via WhatsApp (restaurant stores only)
        if (! $isHq && ($settings->whatsapp_auto_recovery_enabled ?? true)) {
            $delayMinutes = max(1, (int) ($settings->whatsapp_recovery_delay_minutes ?? 8));
            $cutoff = now()->subMinutes($delayMinutes);

            $carts = AbandonedCart::where('status', 'abandoned')
                ->whereNotNull('customer_phone')
                ->where('customer_phone', '!=', '')
                ->whereNull('recovery_message_sent_at')
                ->where('last_heartbeat_at', '<=', $cutoff)
                ->limit(25)
                ->get();

            foreach ($carts as $cart) {
                $dispatchService->dispatchCartRecovery($cart);
                $cartsRecovered++;
            }
        }

        // 2. Recurring / Scheduled WhatsApp Marketing Campaigns
        $todayKey = strtolower(substr(now()->englishDayOfWeek, 0, 3));
        $currentHour = now()->format('H:i');

        $campaigns = MarketingCampaign::where('status', 'active')
            ->where('schedule_type', 'recurring')
            ->get();

        foreach ($campaigns as $campaign) {
            $days = is_array($campaign->days_of_week) ? $campaign->days_of_week : [];
            if (! empty($days) && ! in_array($todayKey, $days, true)) {
                continue;
            }
            if (! empty($campaign->send_hour) && $campaign->send_hour > $currentHour) {
                continue;
            }
            if ($campaign->last_dispatched_at && $campaign->last_dispatched_at->isToday()) {
                continue;
            }

            $dispatchService->dispatchCampaign($campaign);
            $campaignsSent++;
        }

        // 3. Scheduled Social Posts (Facebook / Instagram / Google Business)
        $duePosts = SocialPost::where('status', 'scheduled')
            ->where('scheduled_for', '<=', now())
            ->limit(15)
            ->get();

        foreach ($duePosts as $post) {
            $socialPublishService->publishPost($post, $settings);
            $postsPublished++;
        }

        // 4. Periodic Meta Ads Insights Sync (every 15 min)
        if ($metaAdsService->isConfigured($settings)) {
            $lockKey = app(TenantContext::class)->cacheKey('pf_meta_insights_sync_lock');
            $shouldSync = $this->option('force-sync')
                || Cache::add($lockKey, true, now()->addMinutes(15));

            if ($shouldSync) {
                $syncResult = $metaAdsService->syncAllInsights($settings);
                $adsSynced = $syncResult['synced'];
            }
        }

        // 5. Active iFood Merchant API v1.0 Event Polling (restaurant stores only)
        if (! $isHq && $ifoodService->isConfigured($settings)) {
            $pollResult = $ifoodService->pollAndProcessEvents($settings);
            $ifoodImported = (int) ($pollResult['orders_imported'] ?? 0);
        }

        // 6. Onda 1 Retention Automations: Stalled chat recovery, Smart broadcasts & Post-delivery 1-5 reviews
        if (! $isHq) {
            try {
                $smartService = app(SmartDispatchRulesService::class);
                $cartsRecovered += $smartService->runChatRecoveryForCurrentTenant($settings);

                $smartLockKey = app(TenantContext::class)->cacheKey('pf_smart_dispatch_lock');
                if ($this->option('force-sync') || Cache::add($smartLockKey, true, now()->addMinutes(30))) {
                    $campaignsSent += $smartService->runSmartBroadcastsForCurrentTenant($settings);
                }

                app(OrderReviewService::class)->sendDueOrderReviews($settings);
            } catch (\Throwable $e) {
                Log::warning('Onda 1 retention automation warning: '.$e->getMessage());
            }
        }

        return [
            'carts' => $cartsRecovered,
            'campaigns' => $campaignsSent,
            'posts' => $postsPublished,
            'ads' => $adsSynced,
            'ifood_orders' => $ifoodImported,
        ];
    }
}

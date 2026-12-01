<?php

namespace App\Console\Commands;

use App\Models\AbandonedCart;
use App\Models\MarketingCampaign;
use App\Models\SaasTenant;
use App\Models\SocialPost;
use App\Models\StoreSetting;
use App\Services\IfoodIntegrationService;
use App\Services\MetaAdsService;
use App\Services\MetaSocialPublishService;
use App\Services\WhatsAppDispatchService;
use App\Support\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class RunStoreAutomationsCommand extends Command
{
    protected $signature = 'pf:run-automations {--force-sync : Force Meta Ads insights sync regardless of 15m lock}';

    protected $description = 'Executes scheduled Pedido Feito automations: abandoned cart recovery, recurring WhatsApp campaigns, scheduled social posts, and Meta Ads insights sync.';

    public function handle(
        WhatsAppDispatchService $dispatchService,
        MetaSocialPublishService $socialPublishService,
        MetaAdsService $metaAdsService,
        IfoodIntegrationService $ifoodService,
    ): int {
        $totals = [
            'carts' => 0,
            'campaigns' => 0,
            'posts' => 0,
            'ads' => 0,
            'ifood_orders' => 0,
        ];

        $tenants = Schema::hasTable('saas_tenants')
            ? SaasTenant::whereIn('subscription_status', ['trial', 'active', 'past_due'])->get()
            : collect();

        if ($tenants->isNotEmpty()) {
            $tenantContext = app(TenantContext::class);
            foreach ($tenants as $tenant) {
                $metrics = $tenantContext->runForTenant($tenant, fn () => $this->runAutomationsForCurrentScope(
                    $dispatchService,
                    $socialPublishService,
                    $metaAdsService,
                    $ifoodService,
                ));

                foreach ($totals as $k => $v) {
                    $totals[$k] += $metrics[$k];
                }
            }
        } else {
            $totals = $this->runAutomationsForCurrentScope(
                $dispatchService,
                $socialPublishService,
                $metaAdsService,
                $ifoodService,
            );
        }

        $this->info("Automations complete: carts={$totals['carts']}, campaigns={$totals['campaigns']}, posts={$totals['posts']}, ads={$totals['ads']}, ifood_orders={$totals['ifood_orders']}");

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
        $cartsRecovered = 0;
        $campaignsSent = 0;
        $postsPublished = 0;
        $adsSynced = 0;
        $ifoodImported = 0;

        // 1. Automatic Abandoned Cart Recovery via WhatsApp
        if ($settings->whatsapp_auto_recovery_enabled ?? true) {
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

        // 5. Active iFood Merchant API v1.0 Event Polling (every minute when OAuth is configured)
        if ($ifoodService->isConfigured($settings)) {
            $pollResult = $ifoodService->pollAndProcessEvents($settings);
            $ifoodImported = (int) ($pollResult['orders_imported'] ?? 0);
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

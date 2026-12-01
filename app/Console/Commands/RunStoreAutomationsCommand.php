<?php

namespace App\Console\Commands;

use App\Models\AbandonedCart;
use App\Models\MarketingCampaign;
use App\Models\SocialPost;
use App\Models\StoreSetting;
use App\Services\IfoodIntegrationService;
use App\Services\MetaAdsService;
use App\Services\MetaSocialPublishService;
use App\Services\WhatsAppDispatchService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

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
            $shouldSync = $this->option('force-sync')
                || Cache::add('pf_meta_insights_sync_lock', true, now()->addMinutes(15));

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

        $this->info("Automations complete: carts={$cartsRecovered}, campaigns={$campaignsSent}, posts={$postsPublished}, ads={$adsSynced}, ifood_orders={$ifoodImported}");

        return self::SUCCESS;
    }
}

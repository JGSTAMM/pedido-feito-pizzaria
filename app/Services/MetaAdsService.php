<?php

namespace App\Services;

use App\Models\AdCampaign;
use App\Models\StoreSetting;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MetaAdsService
{
    /**
     * Resolve Meta Graph API credentials from StoreSetting or config/services.php.
     *
     * @return array{graph_url: string, access_token: string, ad_account_id: string, page_id: string, ig_user_id: string}
     */
    public function resolveCredentials(?StoreSetting $settings = null): array
    {
        $settings ??= StoreSetting::current();

        $graphUrl = rtrim((string) config('services.meta.graph_url', 'https://graph.facebook.com/v22.0'), '/');
        $accessToken = trim((string) ($settings?->meta_access_token ?: config('services.meta.access_token', '')));
        $rawAccountId = trim((string) ($settings?->meta_ad_account_id ?: config('services.meta.ad_account_id', '')));
        $adAccountId = $rawAccountId !== ''
            ? (str_starts_with($rawAccountId, 'act_') ? $rawAccountId : 'act_'.preg_replace('/\D+/', '', $rawAccountId))
            : '';
        $pageId = trim((string) ($settings?->meta_page_id ?: config('services.meta.page_id', '')));
        $igUserId = trim((string) ($settings?->meta_ig_user_id ?: config('services.meta.ig_user_id', '')));

        return [
            'graph_url' => $graphUrl,
            'access_token' => $accessToken,
            'ad_account_id' => $adAccountId,
            'page_id' => $pageId,
            'ig_user_id' => $igUserId,
        ];
    }

    public function isConfigured(?StoreSetting $settings = null): bool
    {
        $creds = $this->resolveCredentials($settings);

        return $creds['access_token'] !== ''
            && $creds['ad_account_id'] !== ''
            && $creds['page_id'] !== '';
    }

    /**
     * Verify Meta Ads API connection & ad account status.
     *
     * @return array<string, mixed>
     */
    public function verifyConnection(?StoreSetting $settings = null): array
    {
        $creds = $this->resolveCredentials($settings);

        if (! $this->isConfigured($settings)) {
            return [
                'connected' => false,
                'mode' => 'local_utm',
                'ad_account_id' => $creds['ad_account_id'] ?: null,
                'page_id' => $creds['page_id'] ?: null,
                'message' => 'Credenciais Meta Ads não configuradas (operando em modo de rastreamento UTM local).',
            ];
        }

        try {
            $response = Http::withToken($creds['access_token'])
                ->acceptJson()
                ->timeout(15)
                ->get("{$creds['graph_url']}/{$creds['ad_account_id']}", [
                    'fields' => 'name,account_status,currency,amount_spent',
                ]);

            if ($response->successful()) {
                $data = $response->json();

                return [
                    'connected' => true,
                    'mode' => 'meta_graph_api',
                    'ad_account_id' => $creds['ad_account_id'],
                    'page_id' => $creds['page_id'],
                    'account_name' => $data['name'] ?? $creds['ad_account_id'],
                    'account_status' => $data['account_status'] ?? null,
                    'currency' => $data['currency'] ?? 'BRL',
                    'message' => 'Meta Ads API conectada: '.($data['name'] ?? $creds['ad_account_id']),
                ];
            }

            $errorMsg = $this->extractMetaError($response->json(), $response->status());

            return [
                'connected' => false,
                'mode' => 'error',
                'ad_account_id' => $creds['ad_account_id'],
                'message' => "Falha na Meta Marketing API: {$errorMsg}",
            ];
        } catch (\Throwable $e) {
            return [
                'connected' => false,
                'mode' => 'error',
                'ad_account_id' => $creds['ad_account_id'],
                'message' => 'Erro ao conectar na Meta Marketing API: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Create or update Campaign -> AdSet -> AdCreative -> Ad in Meta Marketing API v22.0.
     * Falls back cleanly to LOCAL_ONLY when credentials are not configured.
     */
    public function publishOrSyncCampaign(AdCampaign $adCampaign, ?StoreSetting $settings = null): AdCampaign
    {
        $settings ??= StoreSetting::current();
        $creds = $this->resolveCredentials($settings);

        if (! $this->isConfigured($settings)) {
            $adCampaign->update([
                'effective_status' => 'LOCAL_ONLY',
                'last_sync_error' => null,
            ]);

            return $adCampaign->fresh();
        }

        $metaStatus = $adCampaign->status === 'active' ? 'ACTIVE' : 'PAUSED';

        try {
            // 1. Create or update Campaign
            if (empty($adCampaign->meta_campaign_id)) {
                $campRes = Http::withToken($creds['access_token'])
                    ->acceptJson()
                    ->timeout(15)
                    ->post("{$creds['graph_url']}/{$creds['ad_account_id']}/campaigns", [
                        'name' => $adCampaign->name,
                        'objective' => 'OUTCOME_TRAFFIC',
                        'status' => $metaStatus,
                        'special_ad_categories' => ['NONE'],
                    ]);

                if (! $campRes->successful()) {
                    return $this->recordSyncError($adCampaign, $this->extractMetaError($campRes->json(), $campRes->status()));
                }

                $adCampaign->meta_campaign_id = (string) $campRes->json('id');
                $adCampaign->save();
            } else {
                Http::withToken($creds['access_token'])
                    ->acceptJson()
                    ->timeout(15)
                    ->post("{$creds['graph_url']}/{$adCampaign->meta_campaign_id}", [
                        'name' => $adCampaign->name,
                        'status' => $metaStatus,
                    ]);
            }

            // 2. Create or update AdSet with geo-radius targeting and budget in integer cents
            $dailyBudgetCents = max(500, (int) round(((float) $adCampaign->daily_budget) * 100));
            $targeting = $this->buildTargeting($adCampaign, $settings);

            if (empty($adCampaign->meta_adset_id)) {
                $adSetRes = Http::withToken($creds['access_token'])
                    ->acceptJson()
                    ->timeout(15)
                    ->post("{$creds['graph_url']}/{$creds['ad_account_id']}/adsets", [
                        'name' => "{$adCampaign->name} — Conjunto Local",
                        'campaign_id' => $adCampaign->meta_campaign_id,
                        'daily_budget' => $dailyBudgetCents,
                        'billing_event' => 'IMPRESSIONS',
                        'optimization_goal' => 'LINK_CLICKS',
                        'bid_strategy' => 'LOWEST_COST_WITHOUT_CAP',
                        'targeting' => $targeting,
                        'status' => $metaStatus,
                    ]);

                if (! $adSetRes->successful()) {
                    return $this->recordSyncError($adCampaign, $this->extractMetaError($adSetRes->json(), $adSetRes->status()));
                }

                $adCampaign->meta_adset_id = (string) $adSetRes->json('id');
                $adCampaign->save();
            } else {
                Http::withToken($creds['access_token'])
                    ->acceptJson()
                    ->timeout(15)
                    ->post("{$creds['graph_url']}/{$adCampaign->meta_adset_id}", [
                        'daily_budget' => $dailyBudgetCents,
                        'targeting' => $targeting,
                        'status' => $metaStatus,
                    ]);
            }

            // 3. Create AdCreative pointing to the restaurant digital menu with UTM parameters
            if (empty($adCampaign->meta_creative_id)) {
                $destUrl = $this->buildDestinationUrl($adCampaign);
                $storeName = $settings->store_name ?: 'Pedido Feito';
                $isHq = app(TenantContext::class)->isHq();

                $linkData = [
                    'link' => $destUrl,
                    'message' => $adCampaign->ad_body ?: ($isHq
                        ? 'Automatize seu restaurante e delivery com 0% de comissão, PDV, Salão, KDS e 11 IAs no WhatsApp. Teste 15 dias grátis!'
                        : "Peça agora no cardápio digital oficial da {$storeName} com entrega rápida e 0% de taxa!"),
                    'name' => $adCampaign->ad_headline ?: $adCampaign->name,
                    'call_to_action' => [
                        'type' => $isHq ? 'SIGN_UP' : 'ORDER_NOW',
                        'value' => ['link' => $destUrl],
                    ],
                ];

                if (! empty($adCampaign->creative_image_url) && str_starts_with($adCampaign->creative_image_url, 'https://')) {
                    $linkData['picture'] = $adCampaign->creative_image_url;
                }

                $storySpec = [
                    'page_id' => $creds['page_id'],
                    'link_data' => $linkData,
                ];
                if ($creds['ig_user_id'] !== '') {
                    $storySpec['instagram_user_id'] = $creds['ig_user_id'];
                }

                $creativeRes = Http::withToken($creds['access_token'])
                    ->acceptJson()
                    ->timeout(15)
                    ->post("{$creds['graph_url']}/{$creds['ad_account_id']}/adcreatives", [
                        'name' => "Criativo — {$adCampaign->name}",
                        'object_story_spec' => $storySpec,
                    ]);

                if (! $creativeRes->successful()) {
                    return $this->recordSyncError($adCampaign, $this->extractMetaError($creativeRes->json(), $creativeRes->status()));
                }

                $adCampaign->meta_creative_id = (string) $creativeRes->json('id');
                $adCampaign->save();
            }

            // 4. Create Ad
            if (empty($adCampaign->meta_ad_id)) {
                $adRes = Http::withToken($creds['access_token'])
                    ->acceptJson()
                    ->timeout(15)
                    ->post("{$creds['graph_url']}/{$creds['ad_account_id']}/ads", [
                        'name' => "Anúncio — {$adCampaign->name}",
                        'adset_id' => $adCampaign->meta_adset_id,
                        'creative' => ['creative_id' => $adCampaign->meta_creative_id],
                        'status' => $metaStatus,
                    ]);

                if (! $adRes->successful()) {
                    return $this->recordSyncError($adCampaign, $this->extractMetaError($adRes->json(), $adRes->status()));
                }

                $adCampaign->meta_ad_id = (string) $adRes->json('id');
                $adCampaign->save();
            }

            // 5. Fetch real effective_status from Meta
            $effectiveStatus = $metaStatus;
            $statusRes = Http::withToken($creds['access_token'])
                ->acceptJson()
                ->timeout(10)
                ->get("{$creds['graph_url']}/{$adCampaign->meta_ad_id}", [
                    'fields' => 'effective_status',
                ]);

            if ($statusRes->successful() && $statusRes->json('effective_status')) {
                $effectiveStatus = (string) $statusRes->json('effective_status');
            }

            $adCampaign->update([
                'effective_status' => $effectiveStatus,
                'last_synced_at' => now(),
                'last_sync_error' => null,
            ]);

            return $adCampaign->fresh();
        } catch (\Throwable $e) {
            Log::warning('MetaAdsService publishOrSyncCampaign exception: '.$e->getMessage());

            return $this->recordSyncError($adCampaign, $e->getMessage());
        }
    }

    public function updateRemoteStatus(AdCampaign $adCampaign, string $localStatus, ?StoreSetting $settings = null): AdCampaign
    {
        $settings ??= StoreSetting::current();
        $adCampaign->update(['status' => $localStatus]);

        if (empty($adCampaign->meta_campaign_id) || ! $this->isConfigured($settings)) {
            $adCampaign->update([
                'effective_status' => 'LOCAL_ONLY',
            ]);

            return $adCampaign->fresh();
        }

        $creds = $this->resolveCredentials($settings);
        $metaStatus = $localStatus === 'active' ? 'ACTIVE' : 'PAUSED';

        try {
            $res = Http::withToken($creds['access_token'])
                ->acceptJson()
                ->timeout(15)
                ->post("{$creds['graph_url']}/{$adCampaign->meta_campaign_id}", [
                    'status' => $metaStatus,
                ]);

            if (! $res->successful()) {
                return $this->recordSyncError($adCampaign, $this->extractMetaError($res->json(), $res->status()));
            }

            $adCampaign->update([
                'effective_status' => $metaStatus,
                'last_synced_at' => now(),
                'last_sync_error' => null,
            ]);
        } catch (\Throwable $e) {
            return $this->recordSyncError($adCampaign, $e->getMessage());
        }

        return $adCampaign->fresh();
    }

    public function deleteRemoteCampaign(AdCampaign $adCampaign, ?StoreSetting $settings = null): void
    {
        $settings ??= StoreSetting::current();
        if (empty($adCampaign->meta_campaign_id) || ! $this->isConfigured($settings)) {
            return;
        }

        $creds = $this->resolveCredentials($settings);

        try {
            Http::withToken($creds['access_token'])
                ->acceptJson()
                ->timeout(10)
                ->delete("{$creds['graph_url']}/{$adCampaign->meta_campaign_id}");
        } catch (\Throwable $e) {
            Log::warning('MetaAdsService deleteRemoteCampaign failed: '.$e->getMessage());
        }
    }

    public function syncInsights(AdCampaign $adCampaign, ?StoreSetting $settings = null): AdCampaign
    {
        $settings ??= StoreSetting::current();
        if (empty($adCampaign->meta_campaign_id) || ! $this->isConfigured($settings)) {
            return $this->publishOrSyncCampaign($adCampaign, $settings);
        }

        $creds = $this->resolveCredentials($settings);

        try {
            $insightsRes = Http::withToken($creds['access_token'])
                ->acceptJson()
                ->timeout(15)
                ->get("{$creds['graph_url']}/{$adCampaign->meta_campaign_id}/insights", [
                    'date_preset' => 'maximum',
                    'fields' => 'impressions,reach,clicks,spend,cpc,ctr',
                ]);

            if (! $insightsRes->successful()) {
                return $this->recordSyncError($adCampaign, $this->extractMetaError($insightsRes->json(), $insightsRes->status()));
            }

            $row = $insightsRes->json('data.0') ?? [];
            $updates = [
                'impressions_count' => (int) ($row['impressions'] ?? $adCampaign->impressions_count),
                'reach_count' => (int) ($row['reach'] ?? $adCampaign->reach_count),
                'clicks_count' => max((int) $adCampaign->clicks_count, (int) ($row['clicks'] ?? 0)),
                'spend_amount' => (float) ($row['spend'] ?? $adCampaign->spend_amount),
                'cpc' => (float) ($row['cpc'] ?? $adCampaign->cpc),
                'ctr' => (float) ($row['ctr'] ?? $adCampaign->ctr),
                'last_synced_at' => now(),
                'last_sync_error' => null,
            ];

            if (! empty($adCampaign->meta_ad_id)) {
                $adRes = Http::withToken($creds['access_token'])
                    ->acceptJson()
                    ->timeout(10)
                    ->get("{$creds['graph_url']}/{$adCampaign->meta_ad_id}", [
                        'fields' => 'effective_status',
                    ]);
                if ($adRes->successful() && $adRes->json('effective_status')) {
                    $updates['effective_status'] = (string) $adRes->json('effective_status');
                }
            }

            $adCampaign->update($updates);
        } catch (\Throwable $e) {
            return $this->recordSyncError($adCampaign, $e->getMessage());
        }

        return $adCampaign->fresh();
    }

    /**
     * @return array{synced: int, errors: int}
     */
    public function syncAllInsights(?StoreSetting $settings = null): array
    {
        $settings ??= StoreSetting::current();
        $campaigns = AdCampaign::where('platform', 'meta_ads')->get();
        $synced = 0;
        $errors = 0;

        foreach ($campaigns as $campaign) {
            $updated = $this->syncInsights($campaign, $settings);
            if ($updated->last_sync_error) {
                $errors++;
            } else {
                $synced++;
            }
        }

        return ['synced' => $synced, 'errors' => $errors];
    }

    public function buildDestinationUrl(AdCampaign $adCampaign): string
    {
        $baseUrl = rtrim((string) config('app.url', 'https://www.pedidofeito.tech'), '/');
        $ctx = app(TenantContext::class);
        if ($ctx->isHq()) {
            return "{$baseUrl}/planos?utm_source=meta_ads&utm_medium=cpc&utm_campaign=".urlencode((string) $adCampaign->utm_campaign);
        }

        $slug = $ctx->tenant()?->slug;
        $path = $slug ? "/{$slug}" : '/menu';

        return "{$baseUrl}{$path}?utm_source=meta_ads&utm_medium=cpc&utm_campaign=".urlencode((string) $adCampaign->utm_campaign);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildTargeting(AdCampaign $adCampaign, StoreSetting $settings): array
    {
        if (app(TenantContext::class)->isHq()) {
            return [
                'geo_locations' => ['countries' => ['BR']],
                'age_min' => 22,
                'age_max' => 60,
            ];
        }

        $radiusKm = max(1, (int) ($adCampaign->radius_km ?: ($settings->meta_ads_radius_km ?: 5)));

        if (! empty($settings->store_latitude) && ! empty($settings->store_longitude)) {
            $geoLocations = [
                'custom_locations' => [
                    [
                        'latitude' => (float) $settings->store_latitude,
                        'longitude' => (float) $settings->store_longitude,
                        'radius' => $radiusKm,
                        'distance_unit' => 'kilometer',
                    ],
                ],
            ];
        } else {
            $geoLocations = [
                'countries' => ['BR'],
            ];
        }

        return [
            'geo_locations' => $geoLocations,
            'age_min' => 18,
            'age_max' => 55,
        ];
    }

    private function recordSyncError(AdCampaign $adCampaign, string $error): AdCampaign
    {
        $adCampaign->update([
            'effective_status' => 'WITH_ISSUES',
            'last_sync_error' => mb_substr($error, 0, 500),
            'last_synced_at' => now(),
        ]);

        return $adCampaign->fresh();
    }

    private function extractMetaError(?array $json, int $httpStatus): string
    {
        if (is_array($json) && isset($json['error']['message'])) {
            $code = $json['error']['code'] ?? $httpStatus;

            return "[Meta {$code}] ".$json['error']['message'];
        }

        return "HTTP {$httpStatus} ao comunicar com a Meta Graph API";
    }
}

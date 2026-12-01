<?php

namespace App\Services;

use App\Models\SocialPost;
use App\Models\StoreSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MetaSocialPublishService
{
    public function __construct(
        private readonly MetaAdsService $metaAdsService,
        private readonly BannerGeneratorService $bannerGenerator,
    ) {}

    /**
     * Publishes a SocialPost to Facebook Page, Instagram Business (Feed/Stories/Reels),
     * Google Business Profile (LocalPosts API v4), or TikTok Content Posting API v2.
     * Never fakes external publication when credentials are missing.
     *
     * @return array<string, mixed>
     */
    public function publishPost(SocialPost $post, ?StoreSetting $settings = null): array
    {
        $settings ??= StoreSetting::current();
        $platform = strtolower(trim((string) $post->platform));
        $message = trim($post->caption."\n\n".$post->hashtags);

        try {
            if ($platform === 'facebook') {
                return $this->publishToFacebook($post, $message, $settings);
            }

            if ($platform === 'instagram') {
                return $this->publishToInstagram($post, $message, $settings);
            }

            if ($platform === 'google_business') {
                return $this->publishToGoogleBusiness($post, $message, $settings);
            }

            if ($platform === 'tiktok') {
                return $this->publishToTikTok($post, $message, $settings);
            }

            $errorMsg = "Plataforma social '{$platform}' não suportada.";
            $post->update(['publish_error' => $errorMsg]);

            return ['published_externally' => false, 'error' => $errorMsg];
        } catch (\Throwable $e) {
            Log::warning('MetaSocialPublishService error: '.$e->getMessage());
            $post->update(['publish_error' => $e->getMessage()]);

            return ['published_externally' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function publishToFacebook(SocialPost $post, string $message, StoreSetting $settings): array
    {
        $creds = $this->metaAdsService->resolveCredentials($settings);
        if ($creds['access_token'] === '' || $creds['page_id'] === '') {
            $err = 'Credenciais do Facebook Page (Meta Access Token e Page ID) não configuradas em Configurações → Integrações.';
            $post->update(['publish_error' => $err]);

            return [
                'published_externally' => false,
                'requires_credentials' => true,
                'error' => $err,
            ];
        }

        $pageToken = $this->resolvePageAccessToken($creds['graph_url'], $creds['page_id'], $creds['access_token']);
        $hasPublicImage = ! empty($post->image_url) && str_starts_with($post->image_url, 'https://');

        $endpoint = $hasPublicImage
            ? "{$creds['graph_url']}/{$creds['page_id']}/photos"
            : "{$creds['graph_url']}/{$creds['page_id']}/feed";

        $body = $hasPublicImage
            ? ['url' => $post->image_url, 'caption' => $message]
            : array_filter(['message' => $message, 'link' => $post->cta_url]);

        $res = Http::withToken($pageToken)->acceptJson()->timeout(15)->post($endpoint, $body);

        if ($res->successful()) {
            $externalId = (string) ($res->json('post_id') ?? $res->json('id') ?? '');
            $post->update([
                'status' => 'published',
                'published_at' => now(),
                'external_post_id' => $externalId,
                'permalink_url' => $externalId ? "https://www.facebook.com/{$externalId}" : null,
                'publish_error' => null,
            ]);

            return ['published_externally' => true, 'external_post_id' => $externalId];
        }

        $errorMsg = (string) ($res->json('error.message') ?? "HTTP {$res->status()}");
        $post->update(['publish_error' => $errorMsg]);

        return ['published_externally' => false, 'error' => $errorMsg];
    }

    /**
     * @return array<string, mixed>
     */
    private function publishToInstagram(SocialPost $post, string $message, StoreSetting $settings): array
    {
        $creds = $this->metaAdsService->resolveCredentials($settings);
        if ($creds['access_token'] === '' || $creds['ig_user_id'] === '') {
            $err = 'Credenciais do Instagram Business (Meta Access Token e Instagram Business ID) não configuradas em Configurações → Integrações.';
            $post->update(['publish_error' => $err]);

            return [
                'published_externally' => false,
                'requires_credentials' => true,
                'error' => $err,
            ];
        }

        if (empty($post->image_url)) {
            $this->bannerGenerator->generateForSocialPost($post);
            $post->refresh();
        }

        $mediaUrl = (string) $post->image_url;
        $postType = strtolower(trim((string) $post->post_type));

        if ($postType === 'story') {
            $containerPayload = [
                'image_url' => $mediaUrl,
                'media_type' => 'STORIES',
                'caption' => $message,
            ];
        } elseif ($postType === 'reels' && str_ends_with(strtolower($mediaUrl), '.mp4')) {
            $containerPayload = [
                'video_url' => $mediaUrl,
                'media_type' => 'REELS',
                'caption' => $message,
            ];
        } else {
            $containerPayload = [
                'image_url' => $mediaUrl,
                'caption' => $message,
            ];
        }

        $containerRes = Http::withToken($creds['access_token'])
            ->acceptJson()
            ->timeout(20)
            ->post("{$creds['graph_url']}/{$creds['ig_user_id']}/media", $containerPayload);

        if (! $containerRes->successful() || ! $containerRes->json('id')) {
            $errorMsg = (string) ($containerRes->json('error.message') ?? "HTTP {$containerRes->status()}");
            $post->update(['publish_error' => $errorMsg]);

            return ['published_externally' => false, 'error' => $errorMsg];
        }

        $creationId = (string) $containerRes->json('id');
        $publishRes = Http::withToken($creds['access_token'])
            ->acceptJson()
            ->timeout(20)
            ->post("{$creds['graph_url']}/{$creds['ig_user_id']}/media_publish", [
                'creation_id' => $creationId,
            ]);

        if ($publishRes->successful()) {
            $externalId = (string) $publishRes->json('id');
            $post->update([
                'status' => 'published',
                'published_at' => now(),
                'external_post_id' => $externalId,
                'publish_error' => null,
            ]);

            return ['published_externally' => true, 'external_post_id' => $externalId];
        }

        $errorMsg = (string) ($publishRes->json('error.message') ?? "HTTP {$publishRes->status()}");
        $post->update(['publish_error' => $errorMsg]);

        return ['published_externally' => false, 'error' => $errorMsg];
    }

    /**
     * @return array<string, mixed>
     */
    private function publishToGoogleBusiness(SocialPost $post, string $message, StoreSetting $settings): array
    {
        $accountId = trim((string) ($settings->google_business_account_id ?: config('services.google_business.account_id', '')));
        $locationId = trim((string) ($settings->google_business_location_id ?: config('services.google_business.location_id', '')));
        $accessToken = $this->resolveGoogleBusinessAccessToken($settings);

        if ($accountId === '' || $locationId === '' || $accessToken === null) {
            $err = 'Credenciais do Google Meu Negócio (Account ID, Location ID e OAuth Refresh Token) não configuradas em Configurações → Integrações.';
            $post->update(['publish_error' => $err]);

            return [
                'published_externally' => false,
                'requires_credentials' => true,
                'error' => $err,
            ];
        }

        $accountPath = str_starts_with($accountId, 'accounts/') ? $accountId : "accounts/{$accountId}";
        $locationPath = str_starts_with($locationId, 'locations/') ? $locationId : "locations/{$locationId}";

        $payload = [
            'languageCode' => 'pt-BR',
            'summary' => Str::limit($message, 1450),
            'topicType' => 'STANDARD',
        ];

        if (! empty($post->cta_url)) {
            $payload['callToAction'] = [
                'actionType' => 'ORDER',
                'url' => $post->cta_url,
            ];
        }

        if (! empty($post->image_url) && str_starts_with($post->image_url, 'https://')) {
            $payload['media'] = [
                [
                    'mediaFormat' => 'PHOTO',
                    'sourceUrl' => $post->image_url,
                ],
            ];
        }

        $res = Http::withToken($accessToken)
            ->acceptJson()
            ->timeout(15)
            ->post("https://mybusiness.googleapis.com/v4/{$accountPath}/{$locationPath}/localPosts", $payload);

        if ($res->successful()) {
            $externalId = (string) ($res->json('name') ?? '');
            $searchUrl = (string) ($res->json('searchUrl') ?? '');
            $post->update([
                'status' => 'published',
                'published_at' => now(),
                'external_post_id' => $externalId,
                'permalink_url' => $searchUrl !== '' ? $searchUrl : null,
                'publish_error' => null,
            ]);

            return ['published_externally' => true, 'external_post_id' => $externalId];
        }

        $errorMsg = (string) ($res->json('error.message') ?? "HTTP {$res->status()}");
        $post->update(['publish_error' => $errorMsg]);

        return ['published_externally' => false, 'error' => $errorMsg];
    }

    /**
     * @return array<string, mixed>
     */
    private function publishToTikTok(SocialPost $post, string $message, StoreSetting $settings): array
    {
        $tiktokToken = trim((string) ($settings->tiktok_access_token ?: config('services.tiktok.access_token', '')));
        if ($tiktokToken === '') {
            $err = 'Access Token do TikTok Content Posting API v2 não configurado em Configurações → Integrações.';
            $post->update(['publish_error' => $err]);

            return [
                'published_externally' => false,
                'requires_credentials' => true,
                'error' => $err,
            ];
        }

        if (empty($post->image_url)) {
            $this->bannerGenerator->generateForSocialPost($post);
            $post->refresh();
        }

        $res = Http::withToken($tiktokToken)
            ->acceptJson()
            ->timeout(20)
            ->post('https://open.tiktokapis.com/v2/post/publish/content/init/', [
                'post_info' => [
                    'title' => Str::limit($post->title, 85),
                    'description' => Str::limit($message, 2000),
                    'privacy_level' => 'PUBLIC_TO_EVERYONE',
                    'disable_comment' => false,
                    'auto_add_music' => true,
                ],
                'source_info' => [
                    'source' => 'PULL_FROM_URL',
                    'photo_cover_index' => 0,
                    'photo_images' => [(string) $post->image_url],
                ],
                'post_mode' => 'DIRECT_POST',
                'media_type' => 'PHOTO',
            ]);

        if ($res->successful() && ($res->json('data.publish_id') || $res->json('publish_id'))) {
            $publishId = (string) ($res->json('data.publish_id') ?? $res->json('publish_id'));
            $post->update([
                'status' => 'published',
                'published_at' => now(),
                'external_post_id' => $publishId,
                'publish_error' => null,
            ]);

            return ['published_externally' => true, 'external_post_id' => $publishId];
        }

        $errorMsg = (string) ($res->json('error.message') ?? "HTTP {$res->status()}");
        $post->update(['publish_error' => $errorMsg]);

        return ['published_externally' => false, 'error' => $errorMsg];
    }

    public function resolveGoogleBusinessAccessToken(?StoreSetting $settings = null): ?string
    {
        $settings ??= StoreSetting::current();
        $clientId = trim((string) ($settings->google_oauth_client_id ?: config('services.google_business.client_id', '')));
        $clientSecret = trim((string) ($settings->google_oauth_client_secret ?: config('services.google_business.client_secret', '')));
        $refreshToken = trim((string) ($settings->google_oauth_refresh_token ?: config('services.google_business.refresh_token', '')));

        if ($refreshToken === '') {
            return null;
        }

        // If user provided a direct access token (e.g. ya29.*) without OAuth client pair, use it directly
        if ($clientId === '' || $clientSecret === '') {
            return $refreshToken;
        }

        try {
            $res = Http::asForm()
                ->acceptJson()
                ->timeout(12)
                ->post('https://oauth2.googleapis.com/token', [
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                    'refresh_token' => $refreshToken,
                    'grant_type' => 'refresh_token',
                ]);

            if ($res->successful() && $res->json('access_token')) {
                return (string) $res->json('access_token');
            }
        } catch (\Throwable $e) {
            Log::warning('Google OAuth token exchange failed: '.$e->getMessage());
        }

        return null;
    }

    /**
     * Verifies Google Business Profile & TikTok Content Posting API v2 credentials live.
     *
     * @return array<string, mixed>
     */
    public function verifySocialConnections(?StoreSetting $settings = null): array
    {
        $settings ??= StoreSetting::current();
        $googleToken = $this->resolveGoogleBusinessAccessToken($settings);
        $tiktokToken = trim((string) ($settings->tiktok_access_token ?: config('services.tiktok.access_token', '')));

        $tiktokOk = false;
        if ($tiktokToken !== '') {
            try {
                $res = Http::withToken($tiktokToken)
                    ->acceptJson()
                    ->timeout(10)
                    ->post('https://open.tiktokapis.com/v2/post/publish/creator_info/query/');
                $tiktokOk = $res->successful();
            } catch (\Throwable) {
                $tiktokOk = false;
            }
        }

        return [
            'google_business_connected' => $googleToken !== null,
            'tiktok_connected' => $tiktokOk,
            'message' => 'Google Meu Negócio: '.($googleToken !== null ? 'OAuth Ativo' : 'Não configurado')
                .' | TikTok API v2: '.($tiktokOk ? 'Conectado' : ($tiktokToken !== '' ? 'Token inválido' : 'Não configurado')),
        ];
    }

    private function resolvePageAccessToken(string $graphUrl, string $pageId, string $userToken): string
    {
        try {
            $res = Http::withToken($userToken)
                ->acceptJson()
                ->timeout(10)
                ->get("{$graphUrl}/{$pageId}", ['fields' => 'access_token']);

            if ($res->successful() && $res->json('access_token')) {
                return (string) $res->json('access_token');
            }
        } catch (\Throwable) {
            // Fall back to user token
        }

        return $userToken;
    }
}

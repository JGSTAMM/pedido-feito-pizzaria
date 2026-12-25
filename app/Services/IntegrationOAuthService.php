<?php

namespace App\Services;

use App\Models\StoreSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class IntegrationOAuthService
{
    public const SUPPORTED_PROVIDERS = ['mercadopago', 'meta', 'google_business'];

    public function normalizeProvider(string $provider): string
    {
        return match (strtolower(trim($provider))) {
            'google-business', 'google_business', 'google' => 'google_business',
            'mercadopago', 'mercado-pago', 'mp' => 'mercadopago',
            'meta', 'facebook', 'instagram' => 'meta',
            default => strtolower(trim($provider)),
        };
    }

    public function isAppConfigured(string $provider): bool
    {
        return match ($this->normalizeProvider($provider)) {
            'mercadopago' => trim((string) config('services.mercadopago.client_id', '')) !== ''
                && trim((string) config('services.mercadopago.client_secret', '')) !== '',
            'meta' => trim((string) config('services.meta.app_id', '')) !== ''
                && trim((string) config('services.meta.app_secret', '')) !== '',
            'google_business' => trim((string) config('services.google_business.client_id', '')) !== ''
                && trim((string) config('services.google_business.client_secret', '')) !== '',
            default => false,
        };
    }

    public function resolveRedirectUri(string $provider, string $fallbackBaseUrl): string
    {
        $normalized = $this->normalizeProvider($provider);
        $configured = match ($normalized) {
            'mercadopago' => trim((string) config('services.mercadopago.redirect_uri', '')),
            'meta' => trim((string) config('services.meta.redirect_uri', '')),
            'google_business' => trim((string) config('services.google_business.redirect_uri', '')),
            default => '',
        };

        if ($configured !== '') {
            return $configured;
        }

        $base = rtrim($fallbackBaseUrl, '/');
        $slug = $normalized === 'google_business' ? 'google-business' : $normalized;

        return "{$base}/oauth/{$slug}/callback";
    }

    public function buildAuthorizationUrl(string $provider, string $tenantId, ?string $userId, string $fallbackBaseUrl): string
    {
        $normalized = $this->normalizeProvider($provider);
        $nonce = Str::random(32);
        $sig = hash_hmac('sha256', "{$nonce}|{$tenantId}|{$normalized}", (string) config('app.key'));
        $state = "{$nonce}.{$sig}";

        Cache::put("oauth_state:{$state}", [
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'provider' => $normalized,
        ], now()->addMinutes(10));

        $redirectUri = $this->resolveRedirectUri($normalized, $fallbackBaseUrl);

        return match ($normalized) {
            'mercadopago' => 'https://auth.mercadopago.com.br/authorization?'.http_build_query([
                'client_id' => config('services.mercadopago.client_id'),
                'response_type' => 'code',
                'platform_id' => 'mp',
                'state' => $state,
                'redirect_uri' => $redirectUri,
            ]),
            'meta' => 'https://www.facebook.com/v22.0/dialog/oauth?'.http_build_query(
                trim((string) config('services.meta.config_id', '')) !== ''
                    ? [
                        'client_id' => config('services.meta.app_id'),
                        'redirect_uri' => $redirectUri,
                        'state' => $state,
                        'config_id' => trim((string) config('services.meta.config_id')),
                        'response_type' => 'code',
                        'override_default_response_type' => 'true',
                    ]
                    : [
                        'client_id' => config('services.meta.app_id'),
                        'redirect_uri' => $redirectUri,
                        'state' => $state,
                        'scope' => 'pages_show_list,pages_manage_posts,instagram_basic,instagram_content_publish,ads_management,ads_read,business_management',
                    ]
            ),
            'google_business' => 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
                'client_id' => config('services.google_business.client_id'),
                'redirect_uri' => $redirectUri,
                'response_type' => 'code',
                'scope' => 'https://www.googleapis.com/auth/business.manage',
                'access_type' => 'offline',
                'prompt' => 'consent',
                'state' => $state,
            ]),
            default => throw new \InvalidArgumentException("Provedor OAuth não suportado: {$provider}"),
        };
    }

    /**
     * Validates and consumes the one-time HMAC OAuth state token.
     *
     * @return array{tenant_id: string, user_id: ?string, provider: string}|null
     */
    public function consumeState(string $state, string $expectedProvider, ?string $currentUserId): ?array
    {
        if ($state === '' || ! str_contains($state, '.')) {
            return null;
        }

        $data = Cache::pull("oauth_state:{$state}");
        if (! is_array($data)) {
            return null;
        }

        $normalized = $this->normalizeProvider($expectedProvider);
        if (($data['provider'] ?? null) !== $normalized) {
            return null;
        }

        if ($currentUserId !== null && ! empty($data['user_id']) && (string) $data['user_id'] !== (string) $currentUserId) {
            return null;
        }

        [$nonce, $sig] = explode('.', $state, 2);
        $expectedSig = hash_hmac('sha256', "{$nonce}|{$data['tenant_id']}|{$normalized}", (string) config('app.key'));
        if (! hash_equals($expectedSig, $sig)) {
            return null;
        }

        return $data;
    }

    /**
     * Exchanges the OAuth authorization code for tenant tokens and discovers available assets.
     *
     * @return array<string, mixed>
     */
    public function handleCallbackExchange(string $provider, string $code, StoreSetting $settings, string $fallbackBaseUrl): array
    {
        $normalized = $this->normalizeProvider($provider);
        $redirectUri = $this->resolveRedirectUri($normalized, $fallbackBaseUrl);

        return match ($normalized) {
            'mercadopago' => $this->exchangeMercadoPago($code, $redirectUri, $settings),
            'meta' => $this->exchangeMeta($code, $redirectUri, $settings),
            'google_business' => $this->exchangeGoogleBusiness($code, $redirectUri, $settings),
            default => throw new \InvalidArgumentException("Provedor OAuth não suportado: {$provider}"),
        };
    }

    /**
     * Refreshes Mercado Pago access token proactively if expiring within 7 days.
     */
    public function refreshExpiringTokensForCurrentTenant(StoreSetting $settings): bool
    {
        if (empty($settings->mercadopago_refresh_token) || empty($settings->mercadopago_token_expires_at)) {
            return false;
        }

        if ($settings->mercadopago_token_expires_at->gt(now()->addDays(7))) {
            return false;
        }

        if (! $this->isAppConfigured('mercadopago')) {
            return false;
        }

        try {
            $res = Http::asForm()
                ->acceptJson()
                ->timeout(12)
                ->post('https://api.mercadopago.com/oauth/token', [
                    'client_id' => config('services.mercadopago.client_id'),
                    'client_secret' => config('services.mercadopago.client_secret'),
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $settings->mercadopago_refresh_token,
                ]);

            if (! $res->successful() || empty($res->json('access_token'))) {
                return false;
            }

            $expiresIn = max(3600, (int) $res->json('expires_in', 15552000));
            $settings->update([
                'mercadopago_access_token' => (string) $res->json('access_token'),
                'mercadopago_refresh_token' => (string) ($res->json('refresh_token') ?: $settings->mercadopago_refresh_token),
                'mercadopago_public_key' => (string) ($res->json('public_key') ?: $settings->mercadopago_public_key),
                'mercadopago_token_expires_at' => now()->addSeconds($expiresIn),
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::warning('MercadoPago token refresh failed: '.$e->getMessage());

            return false;
        }
    }

    public function disconnectProvider(string $provider, StoreSetting $settings): void
    {
        match ($this->normalizeProvider($provider)) {
            'mercadopago' => $settings->update([
                'mercadopago_access_token' => null,
                'mercadopago_public_key' => null,
                'mercadopago_refresh_token' => null,
                'mercadopago_token_expires_at' => null,
                'mercadopago_user_id' => null,
                'mercadopago_connected_at' => null,
            ]),
            'meta' => $settings->update([
                'meta_access_token' => null,
                'meta_page_id' => null,
                'meta_ig_user_id' => null,
                'meta_ad_account_id' => null,
                'meta_pixel_id' => null,
                'meta_token_expires_at' => null,
                'meta_user_name' => null,
                'meta_connected_at' => null,
                'meta_available_assets' => null,
            ]),
            'google_business' => $settings->update([
                'google_oauth_refresh_token' => null,
                'google_business_account_id' => null,
                'google_business_location_id' => null,
                'google_business_connected_at' => null,
                'google_business_account_name' => null,
                'google_business_available_locations' => null,
            ]),
            default => null,
        };
    }

    private function exchangeMercadoPago(string $code, string $redirectUri, StoreSetting $settings): array
    {
        $res = Http::asForm()
            ->acceptJson()
            ->timeout(15)
            ->post('https://api.mercadopago.com/oauth/token', [
                'client_id' => config('services.mercadopago.client_id'),
                'client_secret' => config('services.mercadopago.client_secret'),
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $redirectUri,
            ]);

        if (! $res->successful() || empty($res->json('access_token'))) {
            throw new \RuntimeException('Falha ao obter token do Mercado Pago (HTTP '.$res->status().').');
        }

        $expiresIn = max(3600, (int) $res->json('expires_in', 15552000));
        $settings->update([
            'mercadopago_access_token' => (string) $res->json('access_token'),
            'mercadopago_public_key' => (string) ($res->json('public_key') ?: $settings->mercadopago_public_key),
            'mercadopago_refresh_token' => (string) ($res->json('refresh_token') ?: ''),
            'mercadopago_user_id' => (string) ($res->json('user_id') ?: ''),
            'mercadopago_token_expires_at' => now()->addSeconds($expiresIn),
            'mercadopago_connected_at' => now(),
        ]);

        return ['provider' => 'mercadopago', 'connected' => true];
    }

    private function exchangeMeta(string $code, string $redirectUri, StoreSetting $settings): array
    {
        $graphUrl = rtrim((string) config('services.meta.graph_url', 'https://graph.facebook.com/v22.0'), '/');
        $appId = (string) config('services.meta.app_id');
        $appSecret = (string) config('services.meta.app_secret');

        $tokenRes = Http::acceptJson()->timeout(15)->get("{$graphUrl}/oauth/access_token", [
            'client_id' => $appId,
            'client_secret' => $appSecret,
            'redirect_uri' => $redirectUri,
            'code' => $code,
        ]);

        if (! $tokenRes->successful() || empty($tokenRes->json('access_token'))) {
            throw new \RuntimeException('Falha na autorização Meta (HTTP '.$tokenRes->status().').');
        }

        $shortToken = (string) $tokenRes->json('access_token');
        $longRes = Http::acceptJson()->timeout(15)->get("{$graphUrl}/oauth/access_token", [
            'grant_type' => 'fb_exchange_token',
            'client_id' => $appId,
            'client_secret' => $appSecret,
            'fb_exchange_token' => $shortToken,
        ]);

        $finalToken = $longRes->successful() && ! empty($longRes->json('access_token'))
            ? (string) $longRes->json('access_token')
            : $shortToken;
        $expiresIn = (int) ($longRes->json('expires_in') ?? $tokenRes->json('expires_in') ?? 5184000);

        $meRes = Http::withToken($finalToken)->acceptJson()->timeout(10)->get("{$graphUrl}/me", ['fields' => 'id,name']);
        $userName = $meRes->successful() ? (string) ($meRes->json('name') ?? '') : '';

        $pagesRes = Http::withToken($finalToken)->acceptJson()->timeout(10)->get("{$graphUrl}/me/accounts", [
            'fields' => 'id,name,instagram_business_account{id,username}',
            'limit' => 25,
        ]);

        $pages = [];
        $instagrams = [];
        if ($pagesRes->successful()) {
            foreach ((array) $pagesRes->json('data', []) as $page) {
                $pages[] = [
                    'id' => (string) ($page['id'] ?? ''),
                    'name' => (string) ($page['name'] ?? 'Página Facebook'),
                ];
                if (! empty($page['instagram_business_account']['id'])) {
                    $instagrams[] = [
                        'id' => (string) $page['instagram_business_account']['id'],
                        'username' => (string) ($page['instagram_business_account']['username'] ?? 'instagram'),
                        'page_id' => (string) ($page['id'] ?? ''),
                    ];
                }
            }
        }

        $adsRes = Http::withToken($finalToken)->acceptJson()->timeout(10)->get("{$graphUrl}/me/adaccounts", [
            'fields' => 'id,name,account_id,account_status',
            'limit' => 25,
        ]);

        $adAccounts = [];
        $pixels = [];
        if ($adsRes->successful()) {
            foreach ((array) $adsRes->json('data', []) as $acc) {
                $adAccounts[] = [
                    'id' => (string) ($acc['id'] ?? ''),
                    'name' => (string) ($acc['name'] ?? ($acc['id'] ?? 'Conta de Anúncios')),
                ];
            }
        }

        $firstAdId = $adAccounts[0]['id'] ?? null;
        if ($firstAdId) {
            $pixRes = Http::withToken($finalToken)->acceptJson()->timeout(10)->get("{$graphUrl}/{$firstAdId}/adspixels", [
                'fields' => 'id,name',
                'limit' => 10,
            ]);
            if ($pixRes->successful()) {
                foreach ((array) $pixRes->json('data', []) as $px) {
                    $pixels[] = [
                        'id' => (string) ($px['id'] ?? ''),
                        'name' => (string) ($px['name'] ?? 'Meta Pixel'),
                    ];
                }
            }
        }

        $settings->update([
            'meta_access_token' => $finalToken,
            'meta_token_expires_at' => now()->addSeconds(max(3600, $expiresIn)),
            'meta_user_name' => $userName !== '' ? $userName : $settings->meta_user_name,
            'meta_connected_at' => now(),
            'meta_page_id' => $pages[0]['id'] ?? $settings->meta_page_id,
            'meta_ig_user_id' => $instagrams[0]['id'] ?? $settings->meta_ig_user_id,
            'instagram_handle' => ! empty($instagrams[0]['username']) ? '@'.ltrim($instagrams[0]['username'], '@') : $settings->instagram_handle,
            'meta_ad_account_id' => $adAccounts[0]['id'] ?? $settings->meta_ad_account_id,
            'meta_pixel_id' => $pixels[0]['id'] ?? $settings->meta_pixel_id,
            'meta_available_assets' => [
                'pages' => $pages,
                'instagrams' => $instagrams,
                'ad_accounts' => $adAccounts,
                'pixels' => $pixels,
            ],
        ]);

        return ['provider' => 'meta', 'connected' => true, 'pages_count' => count($pages)];
    }

    private function exchangeGoogleBusiness(string $code, string $redirectUri, StoreSetting $settings): array
    {
        $res = Http::asForm()
            ->acceptJson()
            ->timeout(15)
            ->post('https://oauth2.googleapis.com/token', [
                'client_id' => config('services.google_business.client_id'),
                'client_secret' => config('services.google_business.client_secret'),
                'code' => $code,
                'grant_type' => 'authorization_code',
                'redirect_uri' => $redirectUri,
            ]);

        if (! $res->successful() || empty($res->json('access_token'))) {
            throw new \RuntimeException('Falha na autorização Google (HTTP '.$res->status().').');
        }

        $accessToken = (string) $res->json('access_token');
        $refreshToken = trim((string) $res->json('refresh_token', ''));

        $accounts = [];
        $locations = [];
        $accRes = Http::withToken($accessToken)
            ->acceptJson()
            ->timeout(10)
            ->get('https://mybusinessaccountmanagement.googleapis.com/v1/accounts');

        if ($accRes->successful()) {
            foreach ((array) $accRes->json('accounts', []) as $acc) {
                $accName = (string) ($acc['name'] ?? '');
                $accounts[] = [
                    'id' => $accName,
                    'name' => (string) ($acc['accountName'] ?? $accName),
                ];

                if ($accName !== '') {
                    $locRes = Http::withToken($accessToken)
                        ->acceptJson()
                        ->timeout(10)
                        ->get("https://mybusinessbusinessinformation.googleapis.com/v1/{$accName}/locations", [
                            'readMask' => 'name,title',
                        ]);
                    if ($locRes->successful()) {
                        foreach ((array) $locRes->json('locations', []) as $loc) {
                            $locations[] = [
                                'id' => (string) ($loc['name'] ?? ''),
                                'account_id' => $accName,
                                'title' => (string) ($loc['title'] ?? ($loc['name'] ?? 'Ficha Google')),
                            ];
                        }
                    }
                }
            }
        }

        $settings->update([
            'google_oauth_refresh_token' => $refreshToken !== '' ? $refreshToken : $settings->google_oauth_refresh_token,
            'google_business_connected_at' => now(),
            'google_business_account_id' => $accounts[0]['id'] ?? $settings->google_business_account_id,
            'google_business_account_name' => $accounts[0]['name'] ?? $settings->google_business_account_name,
            'google_business_location_id' => $locations[0]['id'] ?? $settings->google_business_location_id,
            'google_business_available_locations' => [
                'accounts' => $accounts,
                'locations' => $locations,
            ],
        ]);

        return ['provider' => 'google_business', 'connected' => true, 'locations_count' => count($locations)];
    }
}

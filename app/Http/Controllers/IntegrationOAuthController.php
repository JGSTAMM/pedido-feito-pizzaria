<?php

namespace App\Http\Controllers;

use App\Application\Security\AdminPinAuthorizationService;
use App\Models\StoreSetting;
use App\Services\IntegrationOAuthService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class IntegrationOAuthController extends Controller
{
    public function __construct(
        private readonly IntegrationOAuthService $oauthService,
        private readonly AdminPinAuthorizationService $adminPinService,
    ) {}

    public function redirect(Request $request, string $provider): RedirectResponse
    {
        abort_unless($this->adminPinService->isAdmin($request->user()), 403);

        $normalized = $this->oauthService->normalizeProvider($provider);
        if (! in_array($normalized, IntegrationOAuthService::SUPPORTED_PROVIDERS, true)) {
            abort(404);
        }

        if (! $this->oauthService->isAppConfigured($normalized)) {
            return redirect('/settings?tab=conexoes')->with(
                'error',
                'O App oficial desta integração ainda não foi configurado no .env da plataforma.'
            );
        }

        $tenantId = app(TenantContext::class)->id() ?: (string) ($request->user()?->saas_tenant_id ?? '');
        if ($tenantId === '' && (bool) ($request->user()?->is_super_admin ?? false)) {
            $tenantId = 'hq';
        }
        if ($tenantId === '') {
            return redirect('/settings?tab=conexoes')->with(
                'error',
                'Nenhum restaurante ativo identificado para vincular esta conexão.'
            );
        }

        $baseUrl = rtrim((string) (config('app.url') ?: $request->getSchemeAndHttpHost()), '/');
        $authUrl = $this->oauthService->buildAuthorizationUrl(
            provider: $normalized,
            tenantId: $tenantId,
            userId: $request->user()?->id ? (string) $request->user()->id : null,
            fallbackBaseUrl: $baseUrl,
        );

        return redirect()->away($authUrl);
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        abort_unless($this->adminPinService->isAdmin($request->user()), 403);

        $normalized = $this->oauthService->normalizeProvider($provider);
        if (! in_array($normalized, IntegrationOAuthService::SUPPORTED_PROVIDERS, true)) {
            abort(404);
        }

        if ($request->filled('error')) {
            $desc = (string) ($request->query('error_description') ?: $request->query('error'));

            return redirect('/settings?tab=conexoes')->with('error', "Autorização cancelada: {$desc}");
        }

        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');
        $userId = $request->user()?->id ? (string) $request->user()->id : null;

        $stateData = $this->oauthService->consumeState($state, $normalized, $userId);
        if ($stateData === null || $code === '') {
            return redirect('/settings?tab=conexoes')->with(
                'error',
                'Sessão OAuth inválida ou expirada. Tente conectar novamente.'
            );
        }

        $baseUrl = rtrim((string) (config('app.url') ?: $request->getSchemeAndHttpHost()), '/');

        try {
            if ($stateData['tenant_id'] === 'hq') {
                $settings = StoreSetting::current();
                $this->oauthService->handleCallbackExchange($normalized, $code, $settings, $baseUrl);
            } else {
                app(TenantContext::class)->runForTenant($stateData['tenant_id'], function () use ($normalized, $code, $baseUrl): void {
                    $settings = StoreSetting::current();
                    $this->oauthService->handleCallbackExchange($normalized, $code, $settings, $baseUrl);
                });
            }
        } catch (\Throwable $e) {
            return redirect('/settings?tab=conexoes')->with(
                'error',
                'Não foi possível concluir a conexão: '.$e->getMessage()
            );
        }

        return redirect("/settings?tab=conexoes&connected={$normalized}")->with(
            'success',
            'Integração conectada em 1 clique com sucesso!'
        );
    }

    public function selectAssets(Request $request, string $provider): RedirectResponse
    {
        abort_unless($this->adminPinService->isAdmin($request->user()), 403);

        $normalized = $this->oauthService->normalizeProvider($provider);
        $settings = StoreSetting::current();

        if ($normalized === 'meta') {
            $validated = $request->validate([
                'meta_page_id' => ['nullable', 'string', 'max:120'],
                'meta_ig_user_id' => ['nullable', 'string', 'max:120'],
                'meta_ad_account_id' => ['nullable', 'string', 'max:120'],
                'meta_pixel_id' => ['nullable', 'string', 'max:120'],
            ]);

            $settings->update($validated);

            return redirect('/settings?tab=conexoes')->with('success', 'Ativos da Meta atualizados com sucesso!');
        }

        if ($normalized === 'google_business') {
            $validated = $request->validate([
                'google_business_account_id' => ['nullable', 'string', 'max:150'],
                'google_business_location_id' => ['nullable', 'string', 'max:150'],
            ]);

            $settings->update($validated);

            return redirect('/settings?tab=conexoes')->with('success', 'Ficha do Google Meu Negócio selecionada!');
        }

        abort(404);
    }

    public function disconnect(Request $request, string $provider): RedirectResponse
    {
        abort_unless($this->adminPinService->isAdmin($request->user()), 403);

        $normalized = $this->oauthService->normalizeProvider($provider);
        if (! in_array($normalized, IntegrationOAuthService::SUPPORTED_PROVIDERS, true)) {
            abort(404);
        }

        $settings = StoreSetting::current();
        $this->oauthService->disconnectProvider($normalized, $settings);

        return redirect('/settings?tab=conexoes')->with('success', 'Conexão desconectada com segurança.');
    }
}

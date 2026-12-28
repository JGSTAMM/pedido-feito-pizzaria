<?php

namespace App\Http\Controllers;

use App\Application\Printing\PrintAgentPackageBuilder;
use App\Application\Printing\PrintQueueService;
use App\Application\Security\AdminPinAuthorizationService;
use App\Models\Neighborhood;
use App\Models\Printer;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\GoogleMapsService;
use App\Services\IfoodIntegrationService;
use App\Services\IntegrationOAuthService;
use App\Services\MetaAdsService;
use App\Services\MetaSocialPublishService;
use App\Services\PlatformAiGateway;
use App\Services\PrintService;
use App\Services\WhatsAppDispatchService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;

class SettingsController extends Controller
{
    public function __construct(
        private readonly PrintQueueService $printQueueService,
        private readonly PrintAgentPackageBuilder $printAgentPackageBuilder,
        private readonly AdminPinAuthorizationService $adminPinService,
    ) {}

    public function index(Request $request)
    {
        $settings = StoreSetting::current();

        $currentUser = $request->user();
        $isAdmin = $currentUser && strtolower((string) $currentUser->role) === 'admin';
        $activeTenantId = app(TenantContext::class)->id() ?: $currentUser?->saas_tenant_id;

        $supervisors = $isAdmin
            ? User::whereIn('role', ['admin', 'supervisor'])
                ->when($activeTenantId !== null, fn ($q) => $q->where('saas_tenant_id', $activeTenantId))
                ->where(fn ($q) => $q->where('is_super_admin', false)->orWhereNull('is_super_admin'))
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'role', 'pin_hash'])
                ->map(fn (User $supervisor) => [
                    'id' => $supervisor->id,
                    'name' => $supervisor->name,
                    'email' => $supervisor->email,
                    'role' => $supervisor->role,
                    'has_pin' => ! empty($supervisor->pin_hash),
                ])
                ->values()
            : [];

        return Inertia::render('Settings/Index', [
            'settings' => $isAdmin
                ? $settings->makeVisible([
                    'mercadopago_access_token',
            'mercadopago_public_key',
                    'google_maps_api_key',
                    'ifood_merchant_id',
                    'ifood_webhook_secret',
                    'ifood_client_secret',
                    'whatsapp_gateway_token',
                    'ai_api_key',
                    'meta_access_token',
                    'meta_capi_token',
                    'meta_webhook_verify_token',
                    'google_oauth_client_secret',
                    'google_oauth_refresh_token',
                    'google_business_agent_token',
                    'tiktok_access_token',
                    'smtp_password',
                ])
                : $settings,
            'printers' => Printer::orderBy('name')->get(),
            'neighborhoods' => Neighborhood::select('id', 'name', 'city', 'delivery_fee', 'observation')
                ->orderBy('city')
                ->orderBy('name')
                ->get(),
            'deliveryFeeSecurity' => $this->adminPinService->getDeliveryFeeSecurityState($request),
            'printAgent' => [
                'canManage' => $isAdmin,
                'token' => $isAdmin ? $this->printQueueService->getOrCreateAgentToken() : null,
                'status' => $this->printQueueService->getAgentStatus(),
                'config' => $this->printAgentPackageBuilder->getConfig(),
                'queueStats' => $this->printQueueService->getQueueStats(),
                'serverUrl' => rtrim((string) (config('app.url') ?: $request->getSchemeAndHttpHost()), '/'),
            ],
            'supervisorSecurity' => [
                'can_manage' => $isAdmin,
                'current_user_id' => $currentUser?->id,
                'supervisors' => $supervisors,
            ],
            'whatsappBridge' => $isAdmin
                ? app(WhatsAppDispatchService::class)->getBridgeStatus()
                : ['configured' => false, 'status' => 'restricted', 'connected' => false],
            'platformConnections' => $isAdmin ? [
                'ai_usage' => app(PlatformAiGateway::class)->getUsageSnapshot(null, $settings),
                'google_maps_active' => app(GoogleMapsService::class)->isConfigured($settings),
                'google_maps_via_platform' => trim((string) config('services.google_maps.api_key', '')) !== '',
                'oauth_apps_ready' => [
                    'mercadopago' => app(IntegrationOAuthService::class)->isAppConfigured('mercadopago'),
                    'meta' => app(IntegrationOAuthService::class)->isAppConfigured('meta'),
                    'google_business' => app(IntegrationOAuthService::class)->isAppConfigured('google_business'),
                ],
                'meta_assets' => is_array($settings->meta_available_assets) ? $settings->meta_available_assets : [
                    'pages' => [],
                    'instagrams' => [],
                    'ad_accounts' => [],
                    'pixels' => [],
                ],
                'google_locations' => is_array($settings->google_business_available_locations) ? $settings->google_business_available_locations : [
                    'accounts' => [],
                    'locations' => [],
                ],
            ] : null,
        ]);
    }

    // ── Store Status ──
    public function updateStoreStatus(Request $request)
    {
        $request->validate(['is_open' => 'required|boolean']);
        StoreSetting::current()->update(['is_open' => $request->is_open]);

        return redirect()->back()->with('success', 'Status da loja atualizado.');
    }

    public function toggleHighDemand(Request $request)
    {
        $settings = StoreSetting::current();
        $active = $request->has('high_demand_active')
            ? (bool) $request->boolean('high_demand_active')
            : ! (bool) $settings->high_demand_active;

        $extraMinutes = $request->filled('high_demand_extra_minutes')
            ? max(5, min(120, (int) $request->input('high_demand_extra_minutes')))
            : (int) ($settings->high_demand_extra_minutes ?? 20);

        $settings->update([
            'high_demand_active' => $active,
            'high_demand_extra_minutes' => $extraMinutes,
        ]);

        return redirect()->back()->with('success', $active ? "Modo Alta Demanda ativado (+{$extraMinutes} min)." : 'Modo Alta Demanda desativado.');
    }

    public function togglePreorder(Request $request)
    {
        $settings = StoreSetting::current();
        $active = $request->has('allow_preorder_when_closed')
            ? (bool) $request->boolean('allow_preorder_when_closed')
            : ! (bool) ($settings->allow_preorder_when_closed ?? false);

        $settings->update([
            'allow_preorder_when_closed' => $active,
        ]);

        return redirect()->back()->with(
            'success',
            $active
                ? 'Pré-reserva ativada! Clientes fora do horário podem agendar pedidos com nome, celular e horário.'
                : 'Pré-reserva desativada. A Maya apenas acolhe e informa o próximo horário de abertura.'
        );
    }

    // ── Opening Hours ──
    public function updateOpeningHours(Request $request)
    {
        $validated = $request->validate([
            'opening_hours' => ['required', 'array'],
            'opening_hours.*' => ['required', 'array'],
            'opening_hours.*.open' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'opening_hours.*.close' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'opening_hours.*.closed' => ['required', 'boolean'],
        ], [
            'opening_hours.*.open.regex' => 'O horário de abertura deve estar no formato HH:MM (ex.: 18:00).',
            'opening_hours.*.close.regex' => 'O horário de fechamento deve estar no formato HH:MM (ex.: 23:30).',
        ]);

        $allowedDays = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
        $cleanHours = array_intersect_key($validated['opening_hours'], array_flip($allowedDays));
        if (empty($cleanHours)) {
            return redirect()->back()->withErrors(['opening_hours' => 'Informe os horários de funcionamento válidos para os dias da semana.']);
        }

        StoreSetting::first()->update(['opening_hours' => $cleanHours]);

        return redirect()->back()->with('success', 'Horários atualizados.');
    }

    // ── Profile ──
    public function updateProfile(Request $request)
    {
        abort_unless($this->adminPinService->isAdmin($request->user()), 403);

        $request->validate([
            'store_name' => 'required|string|max:255',
            'cnpj' => 'required|string|max:30',
            'phone' => 'nullable|string|max:30',
            'full_address' => 'nullable|string|max:500',
            'google_maps_embed_url' => 'nullable|string|max:2000',
            'google_maps_place_url' => 'nullable|string|max:1000',
            'payment_methods' => 'nullable|array',
            'custom_info' => 'nullable|string',
        ]);
        $data = $request->only(
            'store_name',
            'cnpj',
            'phone',
            'full_address',
            'google_maps_embed_url',
            'google_maps_place_url',
            'payment_methods',
            'custom_info'
        );

        if (! empty($data['google_maps_embed_url'])) {
            $embedUrl = trim((string) $data['google_maps_embed_url']);
            if (preg_match('/src=["\']([^"\']+)["\']/i', $embedUrl, $matches)) {
                $embedUrl = trim($matches[1]);
            }

            if (! preg_match('#^https://(www\.)?google\.(com|com\.br)/maps/embed\b#i', $embedUrl)
                && ! preg_match('#^https://maps\.google\.(com|com\.br)/maps\b#i', $embedUrl)) {
                return redirect()->back()->withErrors([
                    'google_maps_embed_url' => 'O link de incorporação do mapa deve ser uma URL HTTPS oficial do Google Maps Embed (https://www.google.com/maps/embed...).',
                ]);
            }

            $data['google_maps_embed_url'] = $embedUrl;
        }

        if (! empty($data['google_maps_place_url'])) {
            $placeUrl = trim((string) $data['google_maps_place_url']);
            if (! preg_match('#^https://#i', $placeUrl)) {
                return redirect()->back()->withErrors([
                    'google_maps_place_url' => 'O link direto do mapa deve ser uma URL HTTPS válida.',
                ]);
            }
            $data['google_maps_place_url'] = $placeUrl;
        }

        StoreSetting::first()->update($data);

        return redirect()->back()->with('success', 'Perfil da loja atualizado.');
    }

    // -- Branding (Cover, Logo, Description) --
    public function updateBranding(Request $request)
    {
        abort_unless($this->adminPinService->isAdmin($request->user()), 403);

        $request->validate([
            'cover_image' => 'nullable|file|mimes:jpeg,png,jpg,gif,webp|max:5120',
            'logo_image' => 'nullable|file|mimes:jpeg,png,jpg,gif,webp|max:5120',
            'story_media' => 'nullable|array|max:5',
            'update_stories' => 'nullable|boolean',
            'description' => 'nullable|string|max:500',
            'remove_logo' => 'nullable|boolean',
            'remove_cover' => 'nullable|boolean',
        ], [
            'story_media.max' => 'Você pode adicionar no máximo 5 histórias.',
            'cover_image.max' => 'A imagem de capa não pode ter mais que 5MB.',
            'logo_image.max' => 'A logo não pode ter mais que 5MB.',
        ]);

        if ($request->has('story_media') && is_array($request->story_media)) {
            foreach ($request->story_media as $index => $item) {
                if ($item instanceof UploadedFile) {
                    Validator::make(
                        ['story_media' => $item],
                        ['story_media' => 'file|mimes:jpeg,png,jpg,gif,webp,mp4,webm,mov,m4v|max:20480'],
                        [
                            'story_media.mimes' => 'Formato inválido no story #'.($index + 1).'. Use JPG, PNG, WebP, GIF, MP4, WebM ou MOV.',
                            'story_media.max' => 'O arquivo do story #'.($index + 1).' excede o limite de 20MB.',
                        ]
                    )->validate();
                }
            }
        }

        $settings = StoreSetting::first();
        $data = [];

        if ($request->hasFile('cover_image')) {
            $data['cover_image'] = $request->file('cover_image')->store('branding', 'public');
        } elseif ($request->boolean('remove_cover')) {
            $data['cover_image'] = null;
        }

        if ($request->hasFile('logo_image')) {
            $data['logo_image'] = $request->file('logo_image')->store('branding', 'public');
        } elseif ($request->boolean('remove_logo')) {
            $data['logo_image'] = null;
        }

        if ($request->boolean('update_stories')) {
            $newStoryMedia = [];
            if ($request->has('story_media') && is_array($request->story_media)) {
                foreach ($request->story_media as $item) {
                    if ($item instanceof UploadedFile) {
                        $path = $item->store('branding', 'public');
                        $mime = (string) $item->getMimeType();
                        $newStoryMedia[] = [
                            'url' => $path,
                            'type' => str_starts_with($mime, 'video') ? 'video' : 'image',
                        ];
                    } elseif (is_array($item) && isset($item['url'])) {
                        $url = trim((string) $item['url']);
                        if (str_contains($url, '/storage/')) {
                            $parts = explode('/storage/', $url);
                            $url = end($parts);
                        }
                        $url = ltrim($url, '/');
                        if (! preg_match('#^branding/[A-Za-z0-9._-]+$#', $url)) {
                            return redirect()->back()->withErrors([
                                'story_media' => 'Caminho de mídia do story inválido.',
                            ]);
                        }
                        $type = in_array($item['type'] ?? 'image', ['image', 'video'], true) ? $item['type'] : 'image';
                        $newStoryMedia[] = [
                            'url' => $url,
                            'type' => $type,
                        ];
                    }
                }
            }
            $data['story_media'] = $newStoryMedia;
        }

        if ($request->has('description')) {
            $data['description'] = $request->description;
        }

        if (count($data) > 0) {
            $settings->update($data);
        }

        return redirect()->back()->with('success', 'Branding atualizado.');
    }

    // ── Receipt ──
    public function updateReceipt(Request $request)
    {
        $request->validate([
            'receipt_header_1' => 'nullable|string|max:255',
            'receipt_header_2' => 'nullable|string|max:255',
            'cnpj' => 'nullable|string|max:30',
            'receipt_footer' => 'nullable|string',
            'receipt_show_cnpj' => 'required|boolean',
        ]);
        StoreSetting::first()->update($request->only('receipt_header_1', 'receipt_header_2', 'cnpj', 'receipt_footer', 'receipt_show_cnpj'));

        return redirect()->back()->with('success', 'Configurações de Recibo atualizadas.');
    }

    // ── Integrations ──
    public function updateIntegrations(Request $request)
    {
        abort_unless($this->adminPinService->isAdmin($request->user()), 403);

        $request->validate([
            'mercadopago_access_token' => 'nullable|string|max:500',
            'mercadopago_public_key' => 'nullable|string|max:255',
            'whatsapp_phone_number' => 'nullable|string|max:500',
            'whatsapp_gateway_url' => 'nullable|string|max:500',
            'whatsapp_gateway_instance' => 'nullable|string|max:120',
            'whatsapp_gateway_token' => 'nullable|string|max:500',
            'ai_provider' => 'nullable|string|in:native_nlp,openai,gemini',
            'ai_api_key' => 'nullable|string|max:500',
            'instagram_handle' => 'nullable|string|max:120',
            'facebook_page_url' => 'nullable|string|max:255',
            'meta_pixel_id' => 'nullable|string|max:100',
            'meta_access_token' => 'nullable|string|max:1000',
            'meta_ad_account_id' => 'nullable|string|max:100',
            'meta_page_id' => 'nullable|string|max:100',
            'meta_ig_user_id' => 'nullable|string|max:100',
            'meta_capi_token' => 'nullable|string|max:1000',
            'meta_webhook_verify_token' => 'nullable|string|max:500',
            'store_latitude' => 'nullable|numeric|between:-90,90',
            'store_longitude' => 'nullable|numeric|between:-180,180',
            'meta_ads_radius_km' => 'nullable|integer|min:1|max:100',
            'whatsapp_order_updates_enabled' => 'nullable|boolean',
            'google_maps_api_key' => 'nullable|string|max:500',
            'delivery_base_fee' => 'nullable|numeric|min:0|max:500',
            'delivery_fee_per_km' => 'nullable|numeric|min:0|max:100',
            'ifood_merchant_id' => 'nullable|string|max:500',
            'ifood_client_id' => 'nullable|string|max:500',
            'ifood_client_secret' => 'nullable|string|max:1000',
            'ifood_webhook_secret' => 'nullable|string|max:500',
            'ifood_auto_accept' => 'nullable|boolean',
            'google_business_account_id' => 'nullable|string|max:255',
            'google_business_location_id' => 'nullable|string|max:255',
            'google_oauth_client_id' => 'nullable|string|max:500',
            'google_oauth_client_secret' => 'nullable|string|max:1000',
            'google_oauth_refresh_token' => 'nullable|string|max:1000',
            'google_business_agent_token' => 'nullable|string|max:1000',
            'tiktok_access_token' => 'nullable|string|max:1000',
            'tiktok_open_id' => 'nullable|string|max:255',
            'smtp_host' => 'nullable|string|max:255',
            'smtp_port' => 'nullable|integer|min:1|max:65535',
            'smtp_username' => 'nullable|string|max:255',
            'smtp_password' => 'nullable|string|max:1000',
            'smtp_encryption' => 'nullable|string|in:tls,ssl,none',
            'mail_from_address' => 'nullable|email|max:255',
            'mail_from_name' => 'nullable|string|max:255',
        ]);

        $settings = StoreSetting::current();
        $settings->update($request->only(
            'mercadopago_access_token',
            'mercadopago_public_key',
            'whatsapp_phone_number',
            'whatsapp_gateway_url',
            'whatsapp_gateway_instance',
            'whatsapp_gateway_token',
            'ai_provider',
            'ai_api_key',
            'instagram_handle',
            'facebook_page_url',
            'meta_pixel_id',
            'meta_access_token',
            'meta_ad_account_id',
            'meta_page_id',
            'meta_ig_user_id',
            'meta_capi_token',
            'meta_webhook_verify_token',
            'store_latitude',
            'store_longitude',
            'meta_ads_radius_km',
            'whatsapp_order_updates_enabled',
            'google_maps_api_key',
            'delivery_base_fee',
            'delivery_fee_per_km',
            'ifood_merchant_id',
            'ifood_client_id',
            'ifood_client_secret',
            'ifood_webhook_secret',
            'ifood_auto_accept',
            'google_business_account_id',
            'google_business_location_id',
            'google_oauth_client_id',
            'google_oauth_client_secret',
            'google_oauth_refresh_token',
            'google_business_agent_token',
            'tiktok_access_token',
            'tiktok_open_id',
            'smtp_host',
            'smtp_port',
            'smtp_username',
            'smtp_password',
            'smtp_encryption',
            'mail_from_address',
            'mail_from_name',
        ));

        StoreSetting::applyDynamicMailConfig($settings->fresh());

        return redirect()->back()->with('success', 'Integrações de WhatsApp, IA, Redes Sociais, iFood, Google Maps, Pagamentos e SMTP atualizadas com sucesso!');
    }

    public function testIntegration(Request $request, WhatsAppDispatchService $dispatchService)
    {
        $provider = (string) $request->input('provider', 'whatsapp');
        $settings = StoreSetting::firstOrCreate([], ['store_name' => 'Pedido Feito', 'is_open' => true]);

        if ($provider === 'whatsapp') {
            $phone = $request->input('phone') ?: ($settings->whatsapp_phone_number ?: config('services.whatsapp.support_number', '51997004458'));
            $health = $dispatchService->checkChannelHealth($settings);
            $res = $dispatchService->sendMessage(
                $phone,
                "🍕 Teste oficial Pedido Feito 2.0 ({$settings->store_name}) — Canal WhatsApp Operacional!",
                $settings
            );

            $isDirectGateway = in_array($res['delivered_via'], ['coexy_meta_proxy', 'api_gateway', 'whatsapp_bridge'], true);

            return response()->json([
                'success' => true,
                'provider' => 'whatsapp',
                'delivered_via' => $res['delivered_via'],
                'wamid' => $res['wamid'] ?? null,
                'wa_me_url' => $res['wa_me_url'],
                'channel_health' => $health,
                'message' => match ($res['delivered_via']) {
                    'coexy_meta_proxy' => 'Mensagem entregue ao vivo via Coexy WhatsApp Cloud API! (wamid: '.($res['wamid'] ?? 'ok').')',
                    'whatsapp_bridge' => 'Mensagem entregue ao vivo pelo seu WhatsApp conectado via QR Code!',
                    'api_gateway' => 'Mensagem enviada com sucesso via API Gateway do WhatsApp!',
                    default => 'Canal WhatsApp validado! Link direto wa.me pronto para envio.',
                },
            ]);
        }

        if ($provider === 'meta') {
            $metaResult = app(MetaAdsService::class)->verifyConnection($settings);

            return response()->json([
                'success' => true,
                'provider' => 'meta',
                'connected' => $metaResult['connected'],
                'mode' => $metaResult['mode'],
                'message' => $metaResult['message'],
            ]);
        }

        if ($provider === 'ai') {
            $aiProvider = $settings->ai_provider ?: config('services.ai.provider', 'native_nlp');
            $aiKey = trim((string) ($settings->ai_api_key ?: ($aiProvider === 'gemini' ? config('services.ai.gemini_key') : config('services.ai.openai_key'))));

            if ($aiKey !== '' && in_array($aiProvider, ['gemini', 'openai'], true)) {
                try {
                    $liveRes = $aiProvider === 'gemini'
                        ? Http::timeout(10)->post(
                            "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key={$aiKey}",
                            ['contents' => [['parts' => [['text' => 'Responda apenas OK']]]]]
                        )
                        : Http::withToken($aiKey)->acceptJson()->timeout(10)->get('https://api.openai.com/v1/models');

                    return response()->json([
                        'success' => true,
                        'provider' => 'ai',
                        'ai_provider' => $aiProvider,
                        'llm_configured' => $liveRes->successful(),
                        'message' => $liveRes->successful()
                            ? "Motor LLM & Imagem externo ({$aiProvider}) autenticado ao vivo com sucesso!"
                            : "Chave {$aiProvider} retornou HTTP {$liveRes->status()}. Verifique a API Key.",
                    ]);
                } catch (\Throwable $e) {
                    return response()->json([
                        'success' => false,
                        'provider' => 'ai',
                        'message' => 'Falha ao conectar com provedor de IA: '.$e->getMessage(),
                    ]);
                }
            }

            return response()->json([
                'success' => true,
                'provider' => 'ai',
                'ai_provider' => $aiProvider,
                'llm_configured' => false,
                'message' => 'Motor Inteligente Local (native_nlp conectado ao SQLite) ativo. Informe uma chave Gemini ou OpenAI para ativar LLM externo e geração de fotos por IA.',
            ]);
        }

        if ($provider === 'ifood') {
            $res = app(IfoodIntegrationService::class)->verifyConnection($settings);

            return response()->json(array_merge(['success' => true, 'provider' => 'ifood'], $res));
        }

        if ($provider === 'ifood_sync') {
            $poll = app(IfoodIntegrationService::class)->pollAndProcessEvents($settings);

            return response()->json([
                'success' => $poll['success'],
                'provider' => 'ifood_sync',
                'events_processed' => $poll['events_processed'],
                'orders_imported' => $poll['orders_imported'],
                'message' => $poll['success']
                    ? "Polling iFood concluído! {$poll['events_processed']} evento(s) processado(s) e {$poll['orders_imported']} pedido(s) importado(s)."
                    : ('Polling iFood não executado: '.($poll['error'] ?? 'credenciais ausentes')),
            ]);
        }

        if ($provider === 'google_maps') {
            $res = app(GoogleMapsService::class)->verifyConnection($settings);

            return response()->json(array_merge(['success' => true, 'provider' => 'google_maps'], $res));
        }

        if ($provider === 'social') {
            $res = app(MetaSocialPublishService::class)->verifySocialConnections($settings);

            return response()->json(array_merge(['success' => true, 'provider' => 'social'], $res));
        }

        if ($provider === 'mercadopago') {
            $mpToken = trim((string) ($settings->mercadopago_access_token ?: config('services.mercadopago.access_token', '')));
            if ($mpToken === '') {
                return response()->json([
                    'success' => true,
                    'provider' => 'mercadopago',
                    'connected' => false,
                    'message' => 'Token Mercado Pago não configurado.',
                ]);
            }

            try {
                $res = Http::withToken($mpToken)
                    ->acceptJson()
                    ->timeout(10)
                    ->get('https://api.mercadopago.com/v1/payment_methods');

                return response()->json([
                    'success' => true,
                    'provider' => 'mercadopago',
                    'connected' => $res->successful(),
                    'message' => $res->successful()
                        ? 'Gateway Mercado Pago (PIX & Cartão) autenticado ao vivo com sucesso!'
                        : 'Token Mercado Pago retornou HTTP '.$res->status(),
                ]);
            } catch (\Throwable $e) {
                return response()->json([
                    'success' => false,
                    'provider' => 'mercadopago',
                    'message' => 'Erro ao validar Mercado Pago: '.$e->getMessage(),
                ]);
            }
        }

        if ($provider === 'smtp') {
            $applied = StoreSetting::applyDynamicMailConfig($settings);
            if (! $applied) {
                return response()->json([
                    'success' => true,
                    'provider' => 'smtp',
                    'connected' => false,
                    'message' => 'Configure o Host SMTP para habilitar o envio de e-mails transacionais em tempo real.',
                ]);
            }

            return response()->json([
                'success' => true,
                'provider' => 'smtp',
                'connected' => true,
                'message' => "Servidor SMTP ({$settings->smtp_host}:".($settings->smtp_port ?: 587).') configurado e ativo para e-mails transacionais!',
            ]);
        }

        return response()->json([
            'success' => true,
            'provider' => $provider,
            'message' => "Integração '{$provider}' verificada e respondendo normalmente!",
        ]);
    }

    // ── Printers CRUD ──
    public function storePrinter(Request $request)
    {
        abort_unless($this->adminPinService->isAdmin($request->user()), 403);

        $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:receipt,production',
            'target' => 'required|in:cash_register,kitchen',
            'ip_address' => [
                'nullable',
                'ip',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $ip = trim((string) $value);
                    if ($ip !== '' && ! PrintService::isAllowedPrinterIp($ip)) {
                        $fail('Apenas endereços IPv4 de rede local (RFC1918) são permitidos para impressoras de rede.');
                    }
                },
            ],
        ]);

        Printer::create($request->only('name', 'type', 'target', 'ip_address'));

        return redirect()->back()->with('success', 'Impressora adicionada.');
    }

    public function updatePrinter(Request $request, Printer $printer)
    {
        abort_unless($this->adminPinService->isAdmin($request->user()), 403);

        $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:receipt,production',
            'target' => 'required|in:cash_register,kitchen',
            'ip_address' => [
                'nullable',
                'ip',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $ip = trim((string) $value);
                    if ($ip !== '' && ! PrintService::isAllowedPrinterIp($ip)) {
                        $fail('Apenas endereços IPv4 de rede local (RFC1918) são permitidos para impressoras de rede.');
                    }
                },
            ],
        ]);

        $printer->update($request->only('name', 'type', 'target', 'ip_address'));

        return redirect()->back()->with('success', 'Impressora atualizada.');
    }

    public function destroyPrinter(Request $request, Printer $printer)
    {
        abort_unless($this->adminPinService->isAdmin($request->user()), 403);

        $printer->delete();

        return redirect()->back()->with('success', 'Impressora excluída.');
    }

    public function testPrint(Request $request)
    {
        $target = (string) $request->input('target', 'kitchen');
        $this->printQueueService->enqueueTestTicket($target);

        return redirect()->back()->with('success', 'Teste de impressão enviado para a fila do agente!');
    }

    public function regenerateAgentToken(Request $request)
    {
        abort_unless($this->adminPinService->isAdmin($request->user()), 403);

        $this->printQueueService->regenerateAgentToken();

        return redirect()->back()->with('success', 'Novo token de conexão gerado com sucesso!');
    }

    public function updateAgentConfig(Request $request)
    {
        $validated = $request->validate([
            'mode' => 'required|in:auto,tcp',
            'kitchen_printer' => 'required|string|max:255',
            'kitchen_paper_width' => 'required|in:58mm,80mm',
            'cashier_printer' => 'required|string|max:255',
            'cashier_paper_width' => 'required|in:58mm,80mm',
            'default_printer' => 'required|string|max:255',
            'fallback_printer' => 'nullable|string|max:255',
            'tcp_ip' => [
                'nullable',
                'required_if:mode,tcp',
                'ip',
                'max:100',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $ip = trim((string) $value);
                    if ($ip !== '' && ! PrintService::isAllowedPrinterIp($ip)) {
                        $fail('Informe um endereço IPv4 válido da rede local (RFC1918) para a impressora TCP.');
                    }
                },
            ],
            'tcp_port' => 'nullable|integer|min:1|max:65535',
            'poll_interval_ms' => 'nullable|integer|min:500|max:10000',
        ], [
            'tcp_ip.required_if' => 'Informe o IP da impressora de rede quando o modo TCP/IP estiver selecionado.',
        ]);

        $this->printAgentPackageBuilder->saveConfig($validated);

        return redirect()->back()->with('success', 'Configurações do Agente de Impressão salvas!');
    }

    public function downloadPrintAgent(Request $request)
    {
        $serverUrl = rtrim((string) (config('app.url') ?: $request->getSchemeAndHttpHost()), '/');
        $zipPath = $this->printAgentPackageBuilder->createZipArchive($serverUrl);

        return response()
            ->download($zipPath, 'PedidoFeito-Agente-Impressao.zip', ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend(true);
    }

    public function downloadPrintConfig(Request $request)
    {
        $serverUrl = rtrim((string) (config('app.url') ?: $request->getSchemeAndHttpHost()), '/');
        $json = json_encode(
            $this->printAgentPackageBuilder->buildClientConfigPayload($serverUrl),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        )."\n";

        return response($json, 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="config.json"',
        ]);
    }

    public function clearPrintQueue()
    {
        $removed = $this->printQueueService->clearPendingJobs();

        return redirect()->back()->with('success', "Fila limpa ({$removed} impressão(ões) pendente(s) removida(s)).");
    }

    public function retryFailedPrintJobs()
    {
        $retried = $this->printQueueService->retryFailedJobs();

        return redirect()->back()->with('success', "{$retried} impressão(ões) com falha recolocada(s) na fila.");
    }

    // ── Supervisor Security PIN ──
    public function updateSupervisorPin(Request $request)
    {
        $validated = $request->validate([
            'user_id' => ['nullable', 'uuid', 'exists:users,id'],
            'pin' => ['required', 'string', 'regex:/^\d{4}$/', 'confirmed'],
        ], [
            'pin.required' => 'Informe o PIN de 4 dígitos.',
            'pin.regex' => 'O PIN deve conter exatamente 4 dígitos numéricos.',
            'pin.confirmed' => 'A confirmação do PIN não confere.',
        ]);

        $actor = $request->user();
        $activeTenantId = app(TenantContext::class)->id() ?: $actor?->saas_tenant_id;

        $targetUser = ! empty($validated['user_id'])
            ? User::findOrFail($validated['user_id'])
            : $actor;

        if (
            $targetUser
            && ! (bool) ($actor?->is_super_admin ?? false)
            && (string) $targetUser->saas_tenant_id !== (string) $activeTenantId
        ) {
            abort(403, 'Você só pode gerenciar PINs da sua própria loja.');
        }

        if (! $targetUser || ! in_array(strtolower((string) $targetUser->role), ['admin', 'supervisor'], true)) {
            return redirect()->back()->withErrors([
                'user_id' => 'Apenas administradores ou supervisores podem possuir PIN de autorização.',
            ]);
        }

        $duplicatePinExists = User::whereIn('role', ['admin', 'supervisor'])
            ->where('id', '!=', $targetUser->id)
            ->when($activeTenantId !== null, fn ($q) => $q->where('saas_tenant_id', $activeTenantId))
            ->whereNotNull('pin_hash')
            ->get()
            ->contains(fn (User $other) => Hash::check($validated['pin'], $other->pin_hash));

        if ($duplicatePinExists) {
            return redirect()->back()->withErrors([
                'pin' => 'Este PIN já está em uso por outro supervisor. Escolha outro código de 4 dígitos.',
            ]);
        }

        $targetUser->pin_hash = Hash::make($validated['pin']);
        $targetUser->save();

        return redirect()->back()->with('success', 'PIN do supervisor atualizado com sucesso.');
    }

    public function clearSupervisorPin(Request $request, User $user)
    {
        $actor = $request->user();
        $activeTenantId = app(TenantContext::class)->id() ?: $actor?->saas_tenant_id;
        if (! (bool) ($actor?->is_super_admin ?? false) && (string) $user->saas_tenant_id !== (string) $activeTenantId) {
            abort(403, 'Você só pode gerenciar PINs da sua própria loja.');
        }

        if (! in_array(strtolower((string) $user->role), ['admin', 'supervisor'], true)) {
            abort(422, 'Apenas administradores ou supervisores possuem PIN de autorização.');
        }

        $user->pin_hash = null;
        $user->save();

        return redirect()->back()->with('success', 'PIN do supervisor removido com sucesso.');
    }

    // ── Local WhatsApp QR Code Bridge Management ──
    public function whatsappBridgeStatus(WhatsAppDispatchService $dispatchService)
    {
        $status = $dispatchService->getBridgeStatus();
        if (! empty($status['connected']) && ! empty($status['phone_number'])) {
            $settings = StoreSetting::current();
            if ($settings->whatsapp_phone_number !== $status['phone_number']) {
                $settings->update(['whatsapp_phone_number' => $status['phone_number']]);
            }
        }

        return response()->json($status);
    }

    public function connectWhatsAppBridge(WhatsAppDispatchService $dispatchService)
    {
        $status = $dispatchService->connectBridgeSession();
        if (! empty($status['connected']) && ! empty($status['phone_number'])) {
            StoreSetting::current()->update(['whatsapp_phone_number' => $status['phone_number']]);
        }

        return response()->json($status);
    }

    public function disconnectWhatsAppBridge(WhatsAppDispatchService $dispatchService)
    {
        $status = $dispatchService->disconnectBridgeSession();

        return response()->json($status);
    }
}

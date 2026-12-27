<?php

namespace App\Http\Controllers;

use App\Models\AbandonedCart;
use App\Models\AiAgentRun;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AgentChatMessage;
use App\Models\AiPendingAction;
use App\Models\BlockedContact;
use App\Models\Coupon;
use App\Models\Courier;
use App\Models\Customer;
use App\Models\Order;
use App\Models\SocialPost;
use App\Models\StoreSetting;
use App\Models\TrialLead;
use App\Services\AgentChatService;
use App\Services\AiAgentToolRegistry;
use App\Services\AiPendingActionExecutor;
use App\Services\AutonomousAgentsService;
use App\Services\MetaAdsService;
use App\Services\MetaSocialPublishService;
use App\Services\OmnichannelAiService;
use App\Services\OmnichannelDispatchService;
use App\Services\PlatformAiGateway;
use App\Services\TenantProvisioningService;
use App\Services\WhatsAppDispatchService;
use App\Services\WhatsAppMediaTranscriptionService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class AiAgentsController extends Controller
{
    public function __construct(
        private readonly OmnichannelAiService $omnichannelService,
        private readonly AutonomousAgentsService $agentsService,
        private readonly WhatsAppDispatchService $dispatchService,
        private readonly AgentChatService $chatService,
        private readonly OmnichannelDispatchService $omnichannelDispatch,
        private readonly WhatsAppMediaTranscriptionService $mediaTranscriptionService,
    ) {}

    public function index(): Response
    {
        $settings = StoreSetting::current();

        $agents = $this->agentsService->getSyncedAgents();
        $agentRuns = AiAgentRun::orderByDesc('created_at')->limit(30)->get();
        $conversations = AiConversation::with('messages')->orderByDesc('last_message_at')->orderByDesc('updated_at')->get();
        $socialPosts = SocialPost::orderByDesc('created_at')->limit(30)->get();

        return Inertia::render('AiAgents/Index', [
            'agents' => $agents,
            'agentRuns' => $agentRuns,
            'conversations' => $conversations,
            'socialPosts' => $socialPosts,
            'whatsappConfig' => [
                'enabled' => (bool) ($settings->whatsapp_ai_enabled ?? true),
                'agent_name' => $settings->whatsapp_ai_agent_name ?: 'Bia',
                'greeting' => $settings->whatsapp_ai_greeting ?: 'Olá! Sou a Bia, atendente virtual da '.($settings->store_name ?: 'Pedido Feito').'. Posso anotar seu pedido ou enviar nosso cardápio digital!',
                'phone' => $settings->whatsapp_phone_number ?? '',
                'store_name' => $settings->store_name ?: 'Pedido Feito',
                'ai_provider' => $settings->ai_provider ?: 'native_nlp',
                'instagram_handle' => $settings->instagram_handle ?? '',
                'facebook_page_url' => $settings->facebook_page_url ?? '',
            ],
        ]);
    }

    public function updateWhatsappConfig(Request $request)
    {
        $validated = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'agent_name' => ['required', 'string', 'max:50'],
            'greeting' => ['required', 'string', 'max:500'],
            'instagram_handle' => ['nullable', 'string', 'max:100'],
            'facebook_page_url' => ['nullable', 'string', 'max:255'],
            'auto_recovery_enabled' => ['nullable', 'boolean'],
            'recovery_delay_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'order_updates_enabled' => ['nullable', 'boolean'],
        ]);

        $settings = StoreSetting::current();
        $settings->update([
            'whatsapp_ai_enabled' => array_key_exists('enabled', $validated) ? (bool) $validated['enabled'] : ($settings->whatsapp_ai_enabled ?? true),
            'whatsapp_ai_agent_name' => $validated['agent_name'],
            'whatsapp_ai_greeting' => $validated['greeting'],
            'instagram_handle' => $validated['instagram_handle'] ?? $settings->instagram_handle,
            'facebook_page_url' => $validated['facebook_page_url'] ?? $settings->facebook_page_url,
            'whatsapp_auto_recovery_enabled' => array_key_exists('auto_recovery_enabled', $validated) ? (bool) $validated['auto_recovery_enabled'] : ($settings->whatsapp_auto_recovery_enabled ?? true),
            'whatsapp_recovery_delay_minutes' => $validated['recovery_delay_minutes'] ?? ($settings->whatsapp_recovery_delay_minutes ?? 8),
            'whatsapp_order_updates_enabled' => array_key_exists('order_updates_enabled', $validated) ? (bool) $validated['order_updates_enabled'] : ($settings->whatsapp_order_updates_enabled ?? true),
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Configuração do Atendimento Omnichannel 24h salva com sucesso!',
            ]);
        }

        return redirect()->back()->with('success', 'Configuração do Atendimento Omnichannel 24h salva com sucesso!');
    }

    /**
     * Processes a customer message in a conversation (persisted in SQLite),
     * extracts real catalog items into draft_cart, and returns the AI response.
     */
    public function simulateChat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'conversation_id' => ['nullable', 'uuid'],
            'channel' => ['nullable', 'string', 'in:whatsapp,instagram,facebook,google_business,tiktok'],
        ]);

        $conversation = null;
        if (! empty($validated['conversation_id'])) {
            $conversation = AiConversation::find($validated['conversation_id']);
        }
        if (! $conversation && ! empty($validated['channel'])) {
            $conversation = AiConversation::where('channel', $validated['channel'])->latest('last_message_at')->first();
        }
        if (! $conversation) {
            $conversation = AiConversation::orderByDesc('last_message_at')->first();
        }
        if (! $conversation) {
            $conversation = AiConversation::create([
                'channel' => $validated['channel'] ?? 'whatsapp',
                'customer_name' => 'Cliente Atendimento',
                'customer_phone' => '51999998888',
                'status' => 'bot_attending',
                'ai_enabled' => true,
                'last_message_at' => now(),
            ]);
        }

        $result = $this->omnichannelService->processIncomingMessage($conversation, $validated['message']);
        $settings = StoreSetting::first();
        $agentName = $settings?->whatsapp_ai_agent_name ?: 'Bia';

        return response()->json([
            'agent' => $agentName,
            'reply' => $result['bot_message']?->content ?? 'Atendimento humano assumido nesta conversa.',
            'timestamp' => now()->format('H:i'),
            'conversation' => $result['conversation'],
            'draft_cart' => $result['conversation']->draft_cart,
            'order_created' => $result['order_created'] ? [
                'order_id' => $result['order_created']->id,
                'short_code' => $result['order_created']->short_code,
                'total' => number_format((float) $result['order_created']->total_amount, 2, ',', '.'),
            ] : null,
        ]);
    }

    /**
     * Creates a new omnichannel conversation thread (WhatsApp, Instagram, Facebook, or Google).
     */
    public function createConversation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'channel' => ['required', 'string', 'in:whatsapp,instagram,facebook,google_business,tiktok'],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'customer_handle' => ['nullable', 'string', 'max:100'],
        ]);

        $settings = StoreSetting::first();
        $isHq = app(TenantContext::class)->isHq();
        $storeName = $settings?->store_name ?: 'Pedido Feito';
        $agentName = ($validated['channel'] === 'google_business' && ! $isHq)
            ? 'Lucas'
            : ($settings?->whatsapp_ai_agent_name ?: 'Maya');

        $conversation = AiConversation::create([
            'channel' => $validated['channel'],
            'customer_name' => $validated['customer_name'],
            'customer_phone' => ! empty($validated['customer_phone']) ? preg_replace('/\D+/', '', $validated['customer_phone']) : null,
            'customer_handle' => $validated['customer_handle'] ?? null,
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'draft_cart' => $isHq
                ? ['lead_profile' => ['restaurant_name' => null, 'segment' => null, 'city' => null, 'monthly_revenue' => null, 'pain_point' => null]]
                : [
                    'items' => [],
                    'subtotal' => 0,
                    'delivery_fee' => 8.00,
                    'discount' => 0,
                    'coupon_code' => null,
                    'total' => 0,
                ],
            'last_message_at' => now(),
        ]);

        $greeting = $isHq
            ? "Olá {$conversation->customer_name}! Aqui é a {$agentName} do *Pedido Feito 2.0* 🚀 Qual o nome do seu restaurante e como posso ajudar vocês a vender sem comissão?"
            : "Olá {$conversation->customer_name}! Sou {$agentName}, assistente inteligente da *{$storeName}* no canal ".strtoupper($conversation->channel).'. Como posso ajudar com seu pedido hoje?';

        AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'sender' => 'bot',
            'agent_id' => strtolower($agentName),
            'content' => $greeting,
        ]);

        return response()->json([
            'success' => true,
            'conversation' => $conversation->fresh(['messages']),
        ]);
    }

    /**
     * Sends a manual operator message inside a conversation (and dispatches via WhatsApp if applicable).
     * Automatically pauses the AI bot for this conversation until the operator manually reactivates it.
     */
    public function sendOperatorMessage(Request $request, AiConversation $conversation): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
        ]);

        $msg = AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'sender' => 'agent',
            'agent_id' => 'human',
            'content' => $validated['message'],
        ]);

        $conversation->update([
            'ai_enabled' => false,
            'status' => 'human_takeover',
            'human_takeover_until' => null,
            'last_message_at' => now(),
        ]);

        $delivery = $this->omnichannelDispatch->sendReply($conversation, $validated['message'], true);
        $wasSent = ($delivery['status'] ?? null) === 'delivered'
            || in_array($delivery['delivered_via'] ?? '', ['whatsapp_bridge', 'coexy_meta_proxy', 'api_gateway', 'meta_messaging_api', 'google_business_messages'], true);

        return response()->json([
            'success' => true,
            'auto_paused' => true,
            'sent' => $wasSent,
            'message' => $msg,
            'conversation' => $conversation->fresh(['messages']),
            'whatsapp_delivery' => $delivery,
            'omnichannel_delivery' => $delivery,
        ]);
    }

    /**
     * Toggles whether the AI bot or a human operator is attending a conversation.
     */
    public function toggleConversationAi(AiConversation $conversation): JsonResponse
    {
        $newAiEnabled = ! $conversation->ai_enabled;
        $conversation->update([
            'ai_enabled' => $newAiEnabled,
            'status' => $newAiEnabled ? 'bot_attending' : 'human_takeover',
            'human_takeover_until' => null,
        ]);

        return response()->json([
            'success' => true,
            'conversation' => $conversation->fresh(['messages']),
        ]);
    }

    /**
     * Toggles the global AI bot switch for the entire store (pauses/resumes AI replies across all chats).
     */
    public function toggleGlobalAi(Request $request): JsonResponse
    {
        $settings = StoreSetting::current();
        $enabled = $request->has('enabled')
            ? $request->boolean('enabled')
            : ! (bool) ($settings->whatsapp_ai_enabled ?? true);

        $settings->update([
            'whatsapp_ai_enabled' => $enabled,
        ]);

        return response()->json([
            'success' => true,
            'enabled' => $enabled,
            'message' => $enabled
                ? 'Bot de atendimento da loja reativado para novas mensagens.'
                : 'Bot de atendimento da loja pausado globalmente. As mensagens continuam chegando no Inbox.',
        ]);
    }

    /**
     * Converts a conversation (and its parsed draft_cart) into a real Order in the database.
     */
    public function createOrderFromChat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'conversation_id' => ['nullable', 'uuid'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'delivery_address' => ['nullable', 'string', 'max:500'],
            'item_name' => ['nullable', 'string', 'max:255'],
        ]);

        $conversation = ! empty($validated['conversation_id'])
            ? AiConversation::find($validated['conversation_id'])
            : AiConversation::orderByDesc('last_message_at')->first();

        if (! $conversation) {
            $conversation = AiConversation::create([
                'channel' => 'whatsapp',
                'customer_name' => $validated['customer_name'] ?? 'Cliente WhatsApp',
                'customer_phone' => $validated['customer_phone'] ?? '51999998888',
                'delivery_address' => $validated['delivery_address'] ?? 'Rua XV de Novembro, 450 - Centro',
                'status' => 'bot_attending',
                'ai_enabled' => true,
                'last_message_at' => now(),
            ]);
        }

        $order = $this->omnichannelService->convertConversationToOrder($conversation, $validated);

        AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'sender' => 'bot',
            'agent_id' => 'bia',
            'content' => "✅ Pedido #{$order->short_code} criado com sucesso no valor de R$ ".number_format((float) $order->total_amount, 2, ',', '.').'! Já está visível no Gestor de Pedidos (Kanban) e no KDS da cozinha.',
            'metadata' => ['order_id' => $order->id, 'short_code' => $order->short_code],
        ]);

        return response()->json([
            'success' => true,
            'message' => "Pedido #{$order->short_code} criado com sucesso pela IA e enviado ao Gestor de Pedidos!",
            'order_id' => $order->id,
            'short_code' => $order->short_code,
            'total' => number_format((float) $order->total_amount, 2, ',', '.'),
            'conversation' => $conversation->fresh(['messages']),
        ]);
    }

    /**
     * Saves or updates a B2B TrialLead in the SaaS CRM funnel from an omnichannel HQ conversation.
     */
    public function saveLeadFromChat(Request $request, AiConversation $conversation): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'restaurant_name' => ['nullable', 'string', 'max:160'],
            'segment' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:160'],
            'monthly_revenue' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $lead = $this->omnichannelService->syncConversationLead($conversation, $validated);

        return response()->json([
            'success' => true,
            'message' => "Lead '{$lead->restaurant_name}' salvo no funil comercial SaaS!",
            'lead' => $lead,
            'conversation' => $conversation->fresh(['messages']),
        ]);
    }

    /**
     * Converts a qualified B2B omnichannel conversation directly into a live 15-day Trial SaaS Tenant.
     */
    public function convertConversationToTrial(
        Request $request,
        AiConversation $conversation,
        TenantProvisioningService $provisioningService,
    ): JsonResponse {
        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'restaurant_name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:160', 'unique:users,email'],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'revenue_tier' => ['nullable', 'string', 'max:80'],
        ]);

        $phone = $validated['whatsapp'] ?? $conversation->customer_phone ?? '51997004458';
        $result = $provisioningService->provisionSelfServiceTrial([
            'name' => $validated['name'] ?: ($conversation->customer_name ?: 'Gestor'),
            'company_name' => $validated['restaurant_name'],
            'email' => $validated['email'],
            'whatsapp' => $phone,
            'revenue_tier' => $validated['revenue_tier'] ?? 'Até R$ 3.000/mês',
        ]);

        /** @var TrialLead $lead */
        $lead = $result['lead'];
        $lead->update([
            'source' => $conversation->channel ?: 'whatsapp',
            'ai_conversation_id' => $conversation->id,
        ]);

        $conversation->update([
            'status' => 'order_closed',
            'last_message_at' => now(),
        ]);

        AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'sender' => 'bot',
            'agent_id' => 'maya',
            'content' => "✅ Conta Trial 15 dias criada para *{$result['tenant']->restaurant_name}*! Link do cardápio: /{$result['tenant']->slug}"
                .($result['temporary_password'] ? " | Senha inicial: {$result['temporary_password']}" : ''),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Conta Trial 15 dias criada para {$result['tenant']->restaurant_name}!",
            'tenant' => [
                'id' => $result['tenant']->id,
                'restaurant_name' => $result['tenant']->restaurant_name,
                'slug' => $result['tenant']->slug,
            ],
            'temporary_password' => $result['temporary_password'],
            'lead' => $lead->fresh(),
            'conversation' => $conversation->fresh(['messages']),
        ]);
    }

    /**
     * Executes a 100% real action for any of the 11 agents and records an audit run.
     */
    public function executeAgentAction(Request $request, string $agentId)
    {
        $run = $this->agentsService->executeAgent($agentId, 'manual');

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'run' => $run,
                'agents' => $this->agentsService->getSyncedAgents(),
            ]);
        }

        return redirect()->back()->with('success', $run->result_summary);
    }

    /**
     * Toggles the autonomous auto-pilot mode for an individual AI agent.
     */
    public function toggleAgentAutonomy(Request $request, string $agentId)
    {
        $config = $this->agentsService->toggleAutonomy($agentId);
        $msg = $config->is_autonomous
            ? "Piloto Automático ativado para {$config->name}!"
            : "Piloto Automático pausado para {$config->name}.";

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'config' => $config, 'message' => $msg]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Runs all autonomous agents enabled in the store in one coordinated cycle.
     */
    public function runAllAutonomous(Request $request)
    {
        $runs = $this->agentsService->runAllAutonomousAgents();
        $msg = 'Ciclo autônomo executado com sucesso para '.count($runs).' agentes ativos!';

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'runs_count' => count($runs), 'runs' => $runs]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Creates or schedules a new Social Media Post (Instagram, Facebook, Google Business, TikTok).
     */
    public function storeSocialPost(Request $request)
    {
        $validated = $request->validate([
            'platform' => ['required', 'string', 'in:instagram,facebook,google_business,tiktok'],
            'post_type' => ['required', 'string', 'in:reels,story,feed,google_update'],
            'title' => ['required', 'string', 'max:255'],
            'caption' => ['required', 'string', 'max:2000'],
            'hashtags' => ['nullable', 'string', 'max:500'],
            'cta_url' => ['nullable', 'string', 'max:500'],
        ]);

        $baseUrl = rtrim((string) config('app.url', 'https://www.pedidofeito.tech'), '/');
        $tenantCtx = app(TenantContext::class);
        $isHq = $tenantCtx->isHq();
        $slug = $tenantCtx->tenant()?->slug;
        $targetPath = $isHq ? '/planos' : ($slug ? "/{$slug}" : '/menu');

        SocialPost::create([
            'platform' => $validated['platform'],
            'post_type' => $validated['post_type'],
            'title' => $validated['title'],
            'caption' => $validated['caption'],
            'hashtags' => ($validated['hashtags'] ?? '') ?: ($isHq
                ? '#pedidofeito #deliveryproprio #sistemapararestaurante #semcomissao'
                : '#pizzaria #delivery #pedidofeito'),
            'cta_url' => ($validated['cta_url'] ?? '') ?: "{$baseUrl}{$targetPath}?utm_source={$validated['platform']}&utm_campaign=social_post",
            'status' => 'scheduled',
            'scheduled_for' => now()->addHours(2),
            'likes_count' => 0,
            'clicks_count' => 0,
        ]);

        return redirect()->back()->with('success', 'Conteúdo social agendado com sucesso por Lucas IA!');
    }

    public function publishSocialPost(SocialPost $post, MetaSocialPublishService $socialPublishService)
    {
        $result = $socialPublishService->publishPost($post);

        if (! empty($result['error'])) {
            return redirect()->back()->with('error', $result['error']);
        }

        $platformLabel = strtoupper((string) $post->platform);
        $msg = "Post '{$post->title}' publicado ao vivo em {$platformLabel} (ID: ".($result['external_post_id'] ?? 'ok').')!';

        return redirect()->back()->with('success', $msg);
    }

    public function deleteSocialPost(SocialPost $post)
    {
        $post->delete();

        return redirect()->back()->with('success', 'Publicação removida.');
    }

    private function resolveWebhookTenantId(Request $request, ?string $tenantSlug = null): ?string
    {
        $tenantContext = app(TenantContext::class);
        if ($tenantSlug !== null && trim($tenantSlug) !== '') {
            return $tenantContext->resolveBySlug($tenantSlug)?->id;
        }

        if ($tenantContext->id() !== null) {
            return $tenantContext->id();
        }

        $phoneNumberId = trim((string) (
            $request->input('phone_number_id')
            ?? $request->input('entry.0.changes.0.value.metadata.phone_number_id')
            ?? ''
        ));
        if ($phoneNumberId !== '') {
            $byPhoneId = StoreSetting::withoutGlobalScopes()
                ->where('whatsapp_gateway_instance', $phoneNumberId)
                ->value('saas_tenant_id');
            if ($byPhoneId !== null) {
                return (string) $byPhoneId;
            }
        }

        $entryId = trim((string) ($request->input('entry.0.id') ?? ''));
        if ($entryId !== '') {
            $byMetaEntry = StoreSetting::withoutGlobalScopes()
                ->where(function ($q) use ($entryId) {
                    $q->where('meta_page_id', $entryId)
                        ->orWhere('meta_ig_user_id', $entryId);
                })
                ->value('saas_tenant_id');
            if ($byMetaEntry !== null) {
                return (string) $byMetaEntry;
            }
        }

        return StoreSetting::withoutGlobalScopes()
            ->orderBy('created_at')
            ->value('saas_tenant_id');
    }

    /**
     * Official Meta Webhook GET Challenge Verification (WhatsApp, Messenger & Instagram Messaging).
     */
    public function verifyWebhookChallenge(Request $request, ?string $tenantSlug = null): HttpResponse
    {
        $resolvedTenantId = $this->resolveWebhookTenantId($request, $tenantSlug);
        $runner = function () use ($request): HttpResponse {
            $query = $request->query();
            $mode = (string) ($query['hub_mode'] ?? $query['hub.mode'] ?? '');
            $token = (string) ($query['hub_verify_token'] ?? $query['hub.verify_token'] ?? '');
            $challenge = (string) ($query['hub_challenge'] ?? $query['hub.challenge'] ?? '');

            $settings = StoreSetting::first();
            $expectedToken = trim((string) ($settings?->meta_webhook_verify_token ?: config('services.meta.webhook_verify_token', 'pedidofeito_meta_verify')));
            if ($expectedToken === '') {
                $expectedToken = 'pedidofeito_meta_verify';
            }

            if ($mode === 'subscribe' && $token !== '' && hash_equals($expectedToken, $token)) {
                return response($challenge, 200)->header('Content-Type', 'text/plain');
            }

            return response('Forbidden', 403);
        };

        return $resolvedTenantId !== null
            ? app(TenantContext::class)->runForTenant($resolvedTenantId, $runner)
            : $runner();
    }

    /**
     * Public Webhook for real external WhatsApp (Coexy Meta Cloud API / Evolution API),
     * Instagram Direct, Facebook Messenger, and Google Business Messages.
     */
    public function webhookOmnichannel(Request $request, ?string $tenantSlug = null): JsonResponse
    {
        $resolvedTenantId = $this->resolveWebhookTenantId($request, $tenantSlug);

        return $resolvedTenantId !== null
            ? app(TenantContext::class)->runForTenant($resolvedTenantId, fn (): JsonResponse => $this->handleWebhookOmnichannel($request))
            : $this->handleWebhookOmnichannel($request);
    }

    private function handleWebhookOmnichannel(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();

        // 00. Local Self-Hosted WhatsApp QR Code Bridge (Baileys)
        if ($request->input('source') === 'whatsapp_bridge') {
            return $this->handleLocalWhatsAppBridgeWebhook($request, $rawBody);
        }

        $hmacSecret = trim((string) config('services.coexy.hmac_secret', ''));
        $signatureHeader = (string) $request->header('X-Coexy-Signature', '');

        // Mandatory HMAC-SHA256 verification when COEXY_HMAC_SECRET is configured (or header is sent with secret)
        if ($hmacSecret !== '') {
            if (! WhatsAppDispatchService::verifyCoexyHmac($rawBody, $signatureHeader, $hmacSecret)) {
                return response()->json(['success' => false, 'error' => 'Invalid X-Coexy-Signature'], 401);
            }
        }

        // Delivery-level idempotency via Coexy webhook-id header
        $webhookId = trim((string) $request->header('webhook-id', ''));
        if ($webhookId !== '') {
            $cacheKey = 'coexy_webhook_delivery:'.$webhookId;
            if (! Cache::add($cacheKey, true, now()->addHours(24))) {
                return response()->json(['success' => true, 'deduplicated' => true, 'webhook_id' => $webhookId]);
            }
        }

        // Handle Coexy native lifecycle events (channel_status_update / channel_health_update)
        $coexyEvent = $request->input('event');
        if (in_array($coexyEvent, ['channel_status_update', 'channel_health_update'], true)) {
            if ($coexyEvent === 'channel_status_update' && $request->input('status') === 'active') {
                $phoneNumberId = $request->input('phone_number_id');
                $displayPhone = $request->input('display_phone_number');
                if ($phoneNumberId) {
                    $settings = StoreSetting::first();
                    if ($settings && empty($settings->whatsapp_gateway_instance)) {
                        $settings->update([
                            'whatsapp_gateway_instance' => $phoneNumberId,
                            'whatsapp_phone_number' => $displayPhone ?: $settings->whatsapp_phone_number,
                        ]);
                    }
                }
            }

            return response()->json(['success' => true, 'event' => $coexyEvent]);
        }

        // 0. Parse Official Meta Instagram Direct & Facebook Page Messenger Webhook Payload (entry[].messaging[])
        $objectType = strtolower(trim((string) $request->input('object', '')));
        if (in_array($objectType, ['instagram', 'page'], true) && is_array($request->input('entry'))) {
            $channel = $objectType === 'instagram' ? 'instagram' : 'facebook';
            $processedMessages = [];

            foreach ((array) $request->input('entry', []) as $entry) {
                foreach ((array) ($entry['messaging'] ?? []) as $event) {
                    if (! empty($event['message']['is_echo'])) {
                        continue;
                    }

                    $mid = (string) ($event['message']['mid'] ?? '');
                    if ($mid !== '' && ! Cache::add('meta_msg_mid:'.$mid, true, now()->addDays(7))) {
                        continue;
                    }

                    $senderId = trim((string) ($event['sender']['id'] ?? ''));
                    $messageText = trim((string) ($event['message']['text'] ?? $event['postback']['title'] ?? ''));
                    if ($senderId === '' || $messageText === '') {
                        continue;
                    }

                    $conversation = AiConversation::where('channel', $channel)
                        ->where('external_recipient_id', $senderId)
                        ->first();

                    if (! $conversation) {
                        $labelPrefix = $channel === 'instagram' ? 'Cliente Instagram #' : 'Cliente Messenger #';
                        $conversation = AiConversation::create([
                            'channel' => $channel,
                            'customer_name' => $labelPrefix.substr($senderId, -4),
                            'customer_handle' => $channel === 'instagram' ? '@ig_'.substr($senderId, -6) : 'fb_'.substr($senderId, -6),
                            'external_recipient_id' => $senderId,
                            'status' => 'bot_attending',
                            'ai_enabled' => true,
                            'last_message_at' => now(),
                        ]);
                    }

                    $result = $this->omnichannelService->processIncomingMessage($conversation, $messageText);

                    $outboundDelivery = null;
                    $skipExternal = ! app()->isProduction() && $request->header('X-Skip-External-Dispatch') === '1';
                    if (! $skipExternal && $result['bot_message']) {
                        $outboundDelivery = $this->omnichannelDispatch->sendReply(
                            $conversation,
                            $result['bot_message']->content,
                            false
                        );
                    }

                    $processedMessages[] = [
                        'mid' => $mid,
                        'channel' => $channel,
                        'conversation_id' => $conversation->id,
                        'reply' => $result['bot_message']?->content,
                        'order_created_id' => $result['order_created']?->id,
                        'outbound_delivery' => $outboundDelivery,
                    ];
                }
            }

            return response()->json([
                'success' => true,
                'source' => 'meta_messaging_api',
                'channel' => $channel,
                'processed_count' => count($processedMessages),
                'processed' => $processedMessages,
            ]);
        }

        // 0b. Parse Official Google Business Messages Webhook Payload
        if ($request->filled('conversationId') && is_array($request->input('message'))) {
            $threadId = trim((string) $request->input('conversationId'));
            $msgId = trim((string) ($request->input('message.messageId') ?? ''));
            if ($msgId !== '' && ! Cache::add('gbm_msg_id:'.$msgId, true, now()->addDays(7))) {
                return response()->json(['success' => true, 'deduplicated' => true]);
            }

            $messageText = trim((string) ($request->input('message.text') ?? ''));
            if ($messageText === '') {
                return response()->json(['success' => true, 'ignored' => true]);
            }

            $displayName = trim((string) ($request->input('context.userInfo.displayName') ?? 'Cliente Google Maps'));

            $conversation = AiConversation::where('channel', 'google_business')
                ->where('external_thread_id', $threadId)
                ->first();

            if (! $conversation) {
                $conversation = AiConversation::create([
                    'channel' => 'google_business',
                    'customer_name' => $displayName,
                    'customer_handle' => 'Google Maps • '.substr($threadId, -6),
                    'external_thread_id' => $threadId,
                    'status' => 'bot_attending',
                    'ai_enabled' => true,
                    'last_message_at' => now(),
                ]);
            }

            $result = $this->omnichannelService->processIncomingMessage($conversation, $messageText);

            $outboundDelivery = null;
            $skipExternal = ! app()->isProduction() && $request->header('X-Skip-External-Dispatch') === '1';
            if (! $skipExternal && $result['bot_message']) {
                $outboundDelivery = $this->omnichannelDispatch->sendReply(
                    $conversation,
                    $result['bot_message']->content,
                    false
                );
            }

            return response()->json([
                'success' => true,
                'source' => 'google_business_messages',
                'conversation_id' => $conversation->id,
                'reply' => $result['bot_message']?->content,
                'outbound_delivery' => $outboundDelivery,
            ]);
        }

        // 1. Parse Official Meta WhatsApp Cloud API Payload (delivered verbatim by Coexy)
        if ($request->input('object') === 'whatsapp_business_account' || is_array($request->input('entry'))) {
            $processedMessages = [];

            foreach ((array) $request->input('entry', []) as $entry) {
                foreach ((array) ($entry['changes'] ?? []) as $change) {
                    $value = (array) ($change['value'] ?? []);
                    $contacts = (array) ($value['contacts'] ?? []);
                    $contactName = $contacts[0]['profile']['name'] ?? 'Cliente WhatsApp';

                    // Process inbound messages[]
                    foreach ((array) ($value['messages'] ?? []) as $msg) {
                        $wamid = (string) ($msg['id'] ?? '');
                        if ($wamid !== '' && Cache::has('coexy_wamid:'.$wamid)) {
                            continue;
                        }
                        if ($wamid !== '') {
                            Cache::put('coexy_wamid:'.$wamid, true, now()->addDays(7));
                        }

                        $fromPhone = preg_replace('/\D+/', '', (string) ($msg['from'] ?? ($contacts[0]['wa_id'] ?? '')));
                        if ($fromPhone !== '' && $this->isRegisteredCourierPhone($fromPhone)) {
                            continue;
                        }
                        $type = (string) ($msg['type'] ?? 'text');
                        $mediaResult = null;
                        $clientMetadata = [];

                        if (in_array($type, ['audio', 'image'], true)) {
                            $mediaResult = $this->mediaTranscriptionService->processMediaMessage(
                                $type,
                                (array) ($msg[$type] ?? []),
                                StoreSetting::first()
                            );
                            $messageText = (string) ($mediaResult['text'] ?? '');
                            $clientMetadata = [
                                'media_type' => $type,
                                'media_id' => $mediaResult['media_id'] ?? null,
                                'mime_type' => $mediaResult['mime_type'] ?? null,
                                'transcription_status' => $mediaResult['status'] ?? null,
                                'transcription_provider' => $mediaResult['provider'] ?? null,
                            ];
                        } else {
                            $messageText = match ($type) {
                                'text' => (string) ($msg['text']['body'] ?? ''),
                                'button' => (string) ($msg['button']['text'] ?? ''),
                                'interactive' => (string) ($msg['interactive']['button_reply']['title'] ?? $msg['interactive']['list_reply']['title'] ?? ''),
                                default => '',
                            };
                        }

                        if ($mediaResult === null && trim($messageText) === '') {
                            continue;
                        }

                        $conversation = AiConversation::where('channel', 'whatsapp')
                            ->when($fromPhone !== '', fn ($q) => $q->where('customer_phone', $fromPhone))
                            ->first();

                        if (! $conversation) {
                            $conversation = AiConversation::create([
                                'channel' => 'whatsapp',
                                'customer_name' => $contactName,
                                'customer_phone' => $fromPhone ?: '51999990000',
                                'status' => 'bot_attending',
                                'ai_enabled' => true,
                                'last_message_at' => now(),
                            ]);
                        }

                        if ($mediaResult !== null && ! ($mediaResult['ok'] ?? false)) {
                            $result = $this->omnichannelService->recordMediaFallback($conversation, $type, $mediaResult);
                        } else {
                            $result = $this->omnichannelService->processIncomingMessage($conversation, $messageText, $clientMetadata);
                        }

                        $outboundDelivery = null;
                        $skipExternal = ! app()->isProduction() && $request->header('X-Skip-External-Dispatch') === '1';
                        $outboundPayload = ! empty($result['outbound_messages'])
                            ? $result['outbound_messages']
                            : ($result['bot_message'] ? [$result['bot_message']->content] : []);
                        if (! $skipExternal && $outboundPayload !== [] && ! empty($conversation->customer_phone)) {
                            $outboundDelivery = $this->omnichannelDispatch->sendReply(
                                $conversation,
                                count($outboundPayload) > 1 ? $outboundPayload : $outboundPayload[0],
                                false,
                                null,
                                $wamid ? "reply-{$wamid}" : null
                            );
                        }

                        $processedMessages[] = [
                            'wamid' => $wamid,
                            'type' => $type,
                            'conversation_id' => $conversation->id,
                            'transcription_status' => $mediaResult['status'] ?? null,
                            'transcribed_text' => ($mediaResult['ok'] ?? false) ? $messageText : null,
                            'reply' => $result['bot_message']?->content,
                            'order_created_id' => $result['order_created']?->id,
                            'outbound_delivery' => $outboundDelivery,
                        ];
                    }
                }
            }

            return response()->json([
                'success' => true,
                'source' => 'meta_cloud_api',
                'processed_count' => count($processedMessages),
                'processed' => $processedMessages,
            ]);
        }

        // 2. Fallback: Direct / Evolution API / Omnichannel Webhook Payload
        $channel = $request->input('channel', 'whatsapp');
        if (! in_array($channel, ['whatsapp', 'instagram', 'facebook', 'google_business'], true)) {
            $channel = 'whatsapp';
        }

        $phone = preg_replace('/\D+/', '', (string) ($request->input('phone') ?? $request->input('from') ?? $request->input('data.key.remoteJid') ?? ''));
        if ($channel === 'whatsapp' && $phone !== '' && $this->isRegisteredCourierPhone($phone)) {
            return response()->json(['success' => true, 'ignored' => 'registered_courier']);
        }
        $handle = $request->input('handle') ?? $request->input('username') ?? null;
        $recipientId = $request->input('recipient_id') ?? $request->input('sender_id') ?? null;
        $threadId = $request->input('thread_id') ?? null;
        $customerName = $request->input('customer_name') ?? $request->input('pushName') ?? 'Cliente '.ucfirst($channel);
        $messageText = (string) ($request->input('message') ?? $request->input('text') ?? $request->input('data.message.conversation') ?? '');

        if (trim($messageText) === '') {
            return response()->json(['success' => false, 'error' => 'Empty message payload'], 422);
        }

        $conversation = AiConversation::where('channel', $channel)
            ->when($phone !== '', fn ($q) => $q->where('customer_phone', $phone))
            ->when($phone === '' && $handle, fn ($q) => $q->where('customer_handle', $handle))
            ->first();

        if (! $conversation) {
            $conversation = AiConversation::create([
                'channel' => $channel,
                'customer_name' => $customerName,
                'customer_phone' => $phone ?: '51999990000',
                'customer_handle' => $handle,
                'external_recipient_id' => $recipientId,
                'external_thread_id' => $threadId,
                'status' => 'bot_attending',
                'ai_enabled' => true,
                'last_message_at' => now(),
            ]);
        }

        $result = $this->omnichannelService->processIncomingMessage($conversation, $messageText);

        $outboundDelivery = null;
        $skipExternal = ! app()->isProduction() && $request->header('X-Skip-External-Dispatch') === '1';
        $outboundPayload = ! empty($result['outbound_messages'])
            ? $result['outbound_messages']
            : ($result['bot_message'] ? [$result['bot_message']->content] : []);
        if (! $skipExternal && $outboundPayload !== []) {
            $outboundDelivery = $this->omnichannelDispatch->sendReply(
                $conversation,
                count($outboundPayload) > 1 ? $outboundPayload : $outboundPayload[0],
                false
            );
        }

        return response()->json([
            'success' => true,
            'conversation_id' => $conversation->id,
            'reply' => $result['bot_message']?->content,
            'outbound_messages' => $outboundPayload,
            'draft_cart' => $result['conversation']->draft_cart,
            'order_created_id' => $result['order_created']?->id,
            'outbound_delivery' => $outboundDelivery,
        ]);
    }

    /**
     * Handles signed events forwarded by whatsapp-bridge/server.mjs (QR Code Baileys daemon).
     */
    private function handleLocalWhatsAppBridgeWebhook(Request $request, string $rawBody): JsonResponse
    {
        $bridgeSecret = trim((string) config('services.whatsapp_bridge.secret', ''));
        $signatureHeader = (string) $request->header('X-Bridge-Signature', '');

        if ($bridgeSecret === '' && app()->isProduction()) {
            return response()->json(['success' => false, 'error' => 'Bridge secret not configured'], 401);
        }

        if ($bridgeSecret !== '' && ! WhatsAppDispatchService::verifyBridgeSignature($rawBody, $signatureHeader, $bridgeSecret)) {
            return response()->json(['success' => false, 'error' => 'Invalid X-Bridge-Signature'], 401);
        }

        $event = (string) $request->input('event', 'inbound_message');

        if ($event === 'bridge_connected') {
            $phoneNumber = preg_replace('/\D+/', '', (string) $request->input('phone_number', ''));
            if ($phoneNumber !== '') {
                $settings = StoreSetting::first();
                if ($settings) {
                    $settings->update(['whatsapp_phone_number' => $phoneNumber]);
                }
            }

            return response()->json(['success' => true, 'event' => 'bridge_connected']);
        }

        if ($event === 'bridge_disconnected') {
            return response()->json(['success' => true, 'event' => 'bridge_disconnected']);
        }

        $phone = preg_replace('/\D+/', '', (string) $request->input('phone', ''));
        $remoteJid = trim((string) $request->input('remote_jid', '')) ?: null;
        $messageId = trim((string) $request->input('message_id', ''));
        $customerName = trim((string) $request->input('customer_name', '')) ?: 'Cliente WhatsApp';

        if ($event === 'human_takeover') {
            $outboundText = mb_strtolower(trim((string) $request->input('text', '')));
            $isAutoGreetingText = $outboundText !== '' && (bool) preg_match(
                '/agradece seu contato|obrigado por entrar em contato|mensagem autom[aá]tica|estamos ausentes|fora do hor[aá]rio|no momento n[aã]o podemos atender/u',
                $outboundText
            );

            if ($isAutoGreetingText) {
                return response()->json(['success' => true, 'event' => 'human_takeover_ignored', 'reason' => 'whatsapp_business_auto_greeting']);
            }

            $conversation = AiConversation::where('channel', 'whatsapp')
                ->where(function ($q) use ($phone, $remoteJid) {
                    if ($phone !== '') {
                        $q->where('customer_phone', $phone);
                    }
                    if ($remoteJid !== null) {
                        $q->orWhere('external_recipient_id', $remoteJid);
                    }
                })
                ->first();

            if ($conversation) {
                // WhatsApp Business built-in greeting/away messages fire 0-6s after the client's message;
                // a human attendant cannot read and type a manual reply in <= 6 seconds.
                $lastClientMsg = $conversation->messages()
                    ->where('sender', 'client')
                    ->latest('created_at')
                    ->first();

                if ($outboundText !== '' && $lastClientMsg && $lastClientMsg->created_at && $lastClientMsg->created_at->diffInSeconds(now()) <= 6) {
                    return response()->json(['success' => true, 'event' => 'human_takeover_ignored', 'reason' => 'auto_reply_window']);
                }

                $rawOutboundText = trim((string) $request->input('text', ''));
                $shouldLogTakeover = $rawOutboundText !== ''
                    && ($messageId === '' || Cache::add('wa_bridge_takeover:'.$messageId, true, now()->addDays(7)));
                if ($shouldLogTakeover) {
                    AiMessage::create([
                        'ai_conversation_id' => $conversation->id,
                        'sender' => 'agent',
                        'content' => $rawOutboundText,
                        'metadata' => array_filter([
                            'source' => 'whatsapp_phone_takeover',
                            'message_id' => $messageId !== '' ? $messageId : null,
                        ]),
                    ]);
                }

                $this->omnichannelService->markHumanTakeoverFromPhone($conversation, 15);
            }

            return response()->json(['success' => true, 'event' => 'human_takeover']);
        }

        if ($messageId !== '' && ! Cache::add('wa_bridge_msg:'.$messageId, true, now()->addDays(7))) {
            return response()->json(['success' => true, 'deduplicated' => true]);
        }

        // Respect blocked contacts list
        if ($phone !== '' && BlockedContact::where('phone', $phone)->exists()) {
            return response()->json(['success' => true, 'ignored' => 'blocked_contact']);
        }

        // Ignore inbound messages from registered active couriers so Maya IA never treats them as customers
        if ($phone !== '' && $this->isRegisteredCourierPhone($phone)) {
            return response()->json(['success' => true, 'ignored' => 'registered_courier']);
        }

        $settings = StoreSetting::first();
        $aiGloballyEnabled = (bool) ($settings?->whatsapp_ai_enabled ?? true);

        $normalizedPhone = $phone !== '' ? app(WhatsAppDispatchService::class)->normalizePhone($phone) : '';
        $phoneVariants = array_values(array_unique(array_filter([
            $phone,
            $normalizedPhone,
            $normalizedPhone !== '' ? preg_replace('/^55/', '', $normalizedPhone) : null,
        ])));

        $conversation = AiConversation::where('channel', 'whatsapp')
            ->where(function ($q) use ($phoneVariants, $remoteJid) {
                if ($phoneVariants !== []) {
                    $q->whereIn('customer_phone', $phoneVariants);
                }
                if ($remoteJid !== null) {
                    $q->orWhere('external_recipient_id', $remoteJid);
                }
            })
            ->latest('last_message_at')
            ->first();

        if (! $conversation) {
            $conversation = AiConversation::create([
                'channel' => 'whatsapp',
                'customer_name' => $customerName,
                'customer_phone' => $normalizedPhone ?: ($phone ?: '51999990000'),
                'external_recipient_id' => $remoteJid,
                'status' => $aiGloballyEnabled ? 'bot_attending' : 'human_takeover',
                'ai_enabled' => $aiGloballyEnabled,
                'last_message_at' => now(),
            ]);
        } else {
            $syncFields = [];
            if ($remoteJid !== null && $conversation->external_recipient_id !== $remoteJid) {
                $syncFields['external_recipient_id'] = $remoteJid;
            }
            // Upgrade LID-only customer_phone to real E.164 phone whenever the bridge resolves it
            $existingDigits = preg_replace('/\D+/', '', (string) $conversation->customer_phone);
            if ($normalizedPhone !== '' && strlen($normalizedPhone) <= 13 && (strlen($existingDigits) >= 14 || $existingDigits === '')) {
                $syncFields['customer_phone'] = $normalizedPhone;
            }
            if ($syncFields !== []) {
                $conversation->update($syncFields);
            }
        }

        $messageText = trim((string) $request->input('message', ''));
        $mediaType = trim((string) $request->input('media_type', ''));
        $mediaBase64 = trim((string) $request->input('media_base64', ''));
        $mediaMimeType = trim((string) $request->input('media_mime_type', ''));

        if (in_array($mediaType, ['audio', 'image'], true)) {
            $mediaResult = null;
            if ($mediaBase64 !== '' || ($mediaType === 'image' && $messageText !== '')) {
                $mediaResult = $this->mediaTranscriptionService->processMediaMessage($mediaType, [
                    'base64' => $mediaBase64 !== '' ? $mediaBase64 : null,
                    'mime_type' => $mediaMimeType !== '' ? $mediaMimeType : ($mediaType === 'audio' ? 'audio/ogg' : 'image/jpeg'),
                    'caption' => $messageText,
                ], $settings);
            }

            if ($mediaResult !== null && ($mediaResult['ok'] ?? false) && ! empty($mediaResult['text'])) {
                $transcribedText = trim((string) $mediaResult['text']);
                $recentUnpaidOrder = null;
                if ($mediaType === 'image' && empty($conversation->draft_cart['items']) && ! empty($conversation->last_order_id)) {
                    $recentUnpaidOrder = \App\Models\Order::where('id', $conversation->last_order_id)
                        ->where('created_at', '>=', now()->subHours(6))
                        ->whereIn('status', [\App\Models\Order::STATUS_AWAITING_PAYMENT, \App\Models\Order::STATUS_PENDING])
                        ->first();
                }

                $isPaymentReceiptImage = $recentUnpaidOrder !== null
                    && (bool) preg_match('/\b(comprovante|pix\s+enviado|transfer[eê]ncia|pagamento\s+realizado|recibo)\b/iu', $transcribedText);

                if ($isPaymentReceiptImage) {
                    $clientMsg = AiMessage::create([
                        'ai_conversation_id' => $conversation->id,
                        'sender' => 'client',
                        'content' => "[Imagem] {$transcribedText}",
                        'metadata' => [
                            'media_type' => 'image',
                            'mime_type' => $mediaResult['mime_type'] ?? $mediaMimeType,
                            'transcription_status' => $mediaResult['status'] ?? 'image_analyzed',
                            'transcription_provider' => $mediaResult['provider'] ?? 'gemini',
                        ],
                    ]);

                    $customerAllowsAi = true;
                    if ($conversation->customer_phone) {
                        $normPhone = preg_replace('/\D+/', '', (string) $conversation->customer_phone);
                        $matchedCustomer = $conversation->customer ?? \App\Models\Customer::where('phone', $normPhone)
                            ->orWhere('phone', preg_replace('/^55/', '', $normPhone))
                            ->first();
                        $customerAllowsAi = $matchedCustomer ? (bool) ($matchedCustomer->allow_ai_reply ?? true) : true;
                    }

                    if ($aiGloballyEnabled && $customerAllowsAi && $conversation->ai_enabled && $conversation->status !== 'human_takeover') {
                        $receiptReply = $recentUnpaidOrder->status === \App\Models\Order::STATUS_AWAITING_PAYMENT
                            ? 'Recebi seu comprovante! 👍 Assim que o pagamento confirmar no sistema, seu pedido já segue pra cozinha e eu te aviso por aqui 🍕'
                            : 'Recebi seu comprovante! 👍 Seu pedido já tá encaminhado por aqui e te aviso assim que ficar pronto 🍕';
                        $botMsg = AiMessage::create([
                            'ai_conversation_id' => $conversation->id,
                            'sender' => 'bot',
                            'agent_id' => 'bia',
                            'content' => $receiptReply,
                            'metadata' => ['intent' => 'payment_receipt_received'],
                        ]);
                        $conversation->update(['last_message_at' => now()]);
                        $result = [
                            'client_message' => $clientMsg,
                            'bot_message' => $botMsg,
                            'outbound_messages' => [$receiptReply],
                            'conversation' => $conversation->fresh(['messages']),
                            'order_created' => null,
                        ];
                    } else {
                        $conversation->update(['last_message_at' => now()]);
                        $result = [
                            'client_message' => $clientMsg,
                            'bot_message' => null,
                            'outbound_messages' => [],
                            'conversation' => $conversation->fresh(['messages']),
                            'order_created' => null,
                        ];
                    }
                } else {
                    $result = $this->omnichannelService->processIncomingMessage($conversation, $transcribedText, [
                        'media_type' => $mediaType,
                        'mime_type' => $mediaResult['mime_type'] ?? $mediaMimeType,
                        'transcription_status' => $mediaResult['status'] ?? 'transcribed',
                        'transcription_provider' => $mediaResult['provider'] ?? 'gemini',
                    ]);
                }
            } else {
                $fallbackReply = $mediaType === 'audio'
                    ? 'Recebi seu áudio, mas não consegui ouvir agora 😅 Pode me escrever por texto o que vai querer?'
                    : 'Recebi sua imagem! 📷 Pode me escrever por texto o que deseja pedir ou se é um comprovante?';

                $result = $this->omnichannelService->recordMediaFallback($conversation, $mediaType, [
                    'status' => $mediaResult['status'] ?? 'bridge_media_fallback',
                    'provider' => $mediaResult['provider'] ?? 'none',
                    'mime_type' => $mediaMimeType ?: null,
                    'fallback_reply' => $fallbackReply,
                ]);
            }
        } else {
            if ($messageText === '') {
                return response()->json(['success' => true, 'ignored' => 'empty_message']);
            }
            $result = $this->omnichannelService->processIncomingMessage($conversation, $messageText);
        }

        $outboundDelivery = null;
        $skipExternal = ! app()->isProduction() && $request->header('X-Skip-External-Dispatch') === '1';
        $outboundPayload = ! empty($result['outbound_messages'])
            ? $result['outbound_messages']
            : ($result['bot_message'] ? [$result['bot_message']->content] : []);

        if (! $skipExternal && $outboundPayload !== [] && $aiGloballyEnabled) {
            $outboundDelivery = $this->omnichannelDispatch->sendReply(
                $conversation,
                count($outboundPayload) > 1 ? $outboundPayload : $outboundPayload[0],
                false,
                $settings,
                $messageId !== '' ? "bridge-reply-{$messageId}" : null
            );
        }

        return response()->json([
            'success' => true,
            'source' => 'whatsapp_bridge',
            'conversation_id' => $conversation->id,
            'reply' => $result['bot_message']?->content,
            'outbound_messages' => $outboundPayload,
            'draft_cart' => $result['conversation']->draft_cart,
            'order_created_id' => $result['order_created']?->id,
            'outbound_delivery' => $outboundDelivery,
        ]);
    }

    /**
     * Team Chat with the 11 AI Agents
     */
    public function team(Request $request): Response
    {
        $roster = $this->chatService->getAgentsRoster();
        $selectedAgentId = $request->query('agent', $roster[0]['id']);
        $messages = $this->chatService->getMessagesForAgent($selectedAgentId);

        $selectedAgent = collect($roster)->firstWhere('id', $selectedAgentId) ?? $roster[0];

        return Inertia::render('AiAgents/Team', [
            'roster' => $roster,
            'selectedAgent' => $selectedAgent,
            'initialMessages' => $messages,
            'prefill' => (string) $request->query('prefill', ''),
            'aiUsage' => app(PlatformAiGateway::class)->getUsageSnapshot(),
            'integrationsStatus' => app(AiAgentToolRegistry::class)->resolveIntegrationsStatus(),
        ]);
    }

    /**
     * Send user message to specific team agent and receive intelligent action response (or queued job status).
     */
    public function postTeamMessage(Request $request): JsonResponse
    {
        $request->validate([
            'agent_id' => 'required|string',
            'message' => 'required|string|max:2000',
            'async' => 'nullable|boolean',
        ]);

        $agentId = (string) $request->input('agent_id');
        $message = (string) $request->input('message');
        $gateway = app(PlatformAiGateway::class);

        $shouldQueue = $request->boolean('async')
            && config('queue.default') !== 'sync'
            && ! app()->runningUnitTests();

        if ($shouldQueue) {
            $queued = $this->chatService->queueUserMessage($agentId, $message);

            return response()->json([
                'success' => true,
                'queued' => true,
                'message_id' => $queued['message_id'],
                'user_message' => $queued['user_message'],
                'status_url' => route('ai-agents.team.message-status', $queued['message_id']),
                'ai_usage' => $gateway->getUsageSnapshot(),
            ]);
        }

        $result = $this->chatService->handleUserMessage($agentId, $message);

        return response()->json([
            'success' => true,
            'queued' => false,
            'user_message' => $result['user_message'],
            'agent_message' => $result['agent_message'],
            'ai_usage' => $gateway->getUsageSnapshot(),
        ]);
    }

    public function getTeamMessageStatus(AgentChatMessage $message): JsonResponse
    {
        $activeTenantId = app(TenantContext::class)->id();
        if ($activeTenantId !== null && (string) $message->saas_tenant_id !== (string) $activeTenantId) {
            abort(404);
        }

        $meta = is_array($message->metadata) ? $message->metadata : [];
        $status = (string) ($meta['processing_status'] ?? 'completed');
        $replyId = $meta['reply_message_id'] ?? null;

        $agentMsg = $replyId ? AgentChatMessage::find($replyId) : null;
        if (! $agentMsg && $status === 'completed') {
            $agentMsg = AgentChatMessage::where('agent_id', $message->agent_id)
                ->where('sender', 'agent')
                ->where('created_at', '>=', $message->created_at)
                ->orderBy('created_at')
                ->first();
        }

        return response()->json([
            'success' => true,
            'status' => $status,
            'agent_message' => $agentMsg ? $this->chatService->formatChatMessage($agentMsg) : null,
            'ai_usage' => app(PlatformAiGateway::class)->getUsageSnapshot(),
            'error' => $meta['error'] ?? null,
        ]);
    }

    public function approvePendingAction(Request $request, AiPendingAction $pendingAction, AiPendingActionExecutor $executor): JsonResponse
    {
        $activeTenantId = app(TenantContext::class)->id();
        if ($activeTenantId !== null && (string) $pendingAction->saas_tenant_id !== (string) $activeTenantId) {
            abort(404);
        }

        try {
            $res = $executor->approveAndExecute($pendingAction, $request->user()?->id);

            return response()->json([
                'success' => true,
                'action' => $res['action'],
                'message' => $this->chatService->formatChatMessage($res['message']),
                'ai_usage' => app(PlatformAiGateway::class)->getUsageSnapshot(),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function rejectPendingAction(Request $request, AiPendingAction $pendingAction, AiPendingActionExecutor $executor): JsonResponse
    {
        $activeTenantId = app(TenantContext::class)->id();
        if ($activeTenantId !== null && (string) $pendingAction->saas_tenant_id !== (string) $activeTenantId) {
            abort(404);
        }

        $updated = $executor->reject($pendingAction, $request->user()?->id);

        return response()->json([
            'success' => true,
            'action' => $updated,
        ]);
    }

    /**
     * Attendance & Recovery Module (Brendi Parity)
     */
    public function attendance(Request $request): Response
    {
        $settings = StoreSetting::current();
        $tab = $request->query('tab', 'recuperador');

        $blockedContacts = BlockedContact::orderByDesc('created_at')->get();
        $activeCoupon = Coupon::where('is_active', true)->orderByDesc('created_at')->first();

        // Real recovered metrics from database (0 when clean)
        $recoveredOrders = AbandonedCart::where('status', 'recovered')->get();
        $recoveredCount = $recoveredOrders->count();
        $recoveredValue = (float) $recoveredOrders->sum('total_amount');

        $conversations = AiConversation::with('messages')
            ->orderByDesc('last_message_at')
            ->limit(25)
            ->get();

        $storeName = $settings->store_name ?: 'Pedido Feito';

        $coexy = $this->dispatchService->resolveCoexyCredentials($settings);
        $metaAds = app(MetaAdsService::class);
        $contacts = Customer::orderByDesc('orders_count')->orderBy('name')->limit(150)->get(['id', 'name', 'phone', 'orders_count', 'allow_ai_reply', 'allow_marketing_dispatch', 'imported_from_csv']);
        $couponsList = Coupon::where('is_active', true)->orderBy('code')->get(['id', 'code', 'discount_type', 'discount_value']);

        return Inertia::render('Attendance/Index', [
            'tab' => $tab,
            'storeSetting' => $settings,
            'activeCoupon' => $activeCoupon,
            'recoveredCount' => $recoveredCount,
            'recoveredValue' => $recoveredValue,
            'blockedContacts' => $blockedContacts,
            'conversations' => $conversations,
            'contacts' => $contacts,
            'couponsList' => $couponsList,
            'reviewSettings' => [
                'review_enabled' => (bool) ($settings->review_enabled ?? false),
                'review_frequency' => $settings->review_frequency ?: 'balanced',
                'review_delay_minutes' => (int) ($settings->review_delay_minutes ?: 45),
                'review_skip_when_closed' => (bool) ($settings->review_skip_when_closed ?? true),
                'review_ai_reply_policy' => $settings->review_ai_reply_policy ?: 'all',
                'review_message_format' => $settings->review_message_format ?: 'auto',
                'google_maps_place_url' => $settings->google_maps_place_url ?: '',
            ],
            'chatRecoverySettings' => [
                'chat_recovery_enabled' => (bool) ($settings->chat_recovery_enabled ?? false),
                'chat_recovery_delay_minutes' => (int) ($settings->chat_recovery_delay_minutes ?: 30),
                'chat_recovery_coupon_id' => $settings->chat_recovery_coupon_id,
                'chat_recovery_weekly_limit' => (int) ($settings->chat_recovery_weekly_limit ?: 50),
                'chat_recovery_skip_when_closed' => (bool) ($settings->chat_recovery_skip_when_closed ?? true),
            ],
            'whatsappConfig' => [
                'enabled' => (bool) ($settings->whatsapp_ai_enabled ?? true),
                'agent_name' => $settings->whatsapp_ai_agent_name ?: 'Maya',
                'phone' => $settings->whatsapp_phone_number ?: '',
                'greeting' => $settings->whatsapp_ai_greeting ?: "Olá! Sou a atendente virtual de {$storeName}. Como posso te ajudar hoje?",
                'fallback_phone' => '',
                'auto_recovery_enabled' => (bool) ($settings->whatsapp_auto_recovery_enabled ?? true),
                'recovery_delay_minutes' => (int) ($settings->whatsapp_recovery_delay_minutes ?? 8),
                'order_updates_enabled' => (bool) ($settings->whatsapp_order_updates_enabled ?? true),
                'coexy_configured' => $coexy !== null,
                'coexy_phone_id' => $coexy['phone_number_id'] ?? null,
                'meta_configured' => $metaAds->isConfigured($settings),
            ],
            'whatsappBridge' => $this->dispatchService->getBridgeStatus(),
        ]);
    }

    /**
     * Block Contact
     */
    public function blockContact(Request $request): JsonResponse
    {
        $request->validate([
            'phone' => 'required|string',
            'reason' => 'nullable|string',
        ]);

        $phone = preg_replace('/\D+/', '', (string) $request->input('phone'));
        $blocked = BlockedContact::updateOrCreate(
            ['phone' => $phone],
            [
                'name' => $request->input('name') ?: 'Contato '.$phone,
                'reason' => $request->input('reason') ?: 'Bloqueio manual via painel',
                'blocked_by' => auth()->user()?->name ?? 'Admin',
            ]
        );

        return response()->json(['success' => true, 'contact' => $blocked]);
    }

    /**
     * Unblock Contact
     */
    public function unblockContact(string $id): JsonResponse
    {
        BlockedContact::where('id', $id)->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Update Recovery Coupon
     */
    public function updateRecoveryCoupon(Request $request): JsonResponse
    {
        $request->validate([
            'code' => 'required|string|max:30',
            'discount_percentage' => 'nullable|numeric|min:1|max:99',
        ]);

        $code = strtoupper(trim((string) $request->input('code')));
        $discount = (float) ($request->input('discount_percentage') ?? 10);

        $coupon = Coupon::updateOrCreate(
            ['code' => $code],
            [
                'description' => 'Cupom de recuperação de conversas WhatsApp',
                'discount_type' => 'percentage',
                'discount_value' => $discount,
                'min_order_amount' => 30,
                'is_active' => true,
            ]
        );

        return response()->json(['success' => true, 'coupon' => $coupon]);
    }

    public function toggleCustomerFlags(Request $request, Customer $customer): JsonResponse
    {
        $activeTenantId = app(TenantContext::class)->id();
        if ($activeTenantId !== null && (string) $customer->saas_tenant_id !== (string) $activeTenantId) {
            abort(404);
        }

        $validated = $request->validate([
            'allow_ai_reply' => ['nullable', 'boolean'],
            'allow_marketing_dispatch' => ['nullable', 'boolean'],
        ]);

        $customer->update($validated);

        return response()->json(['success' => true, 'customer' => $customer->fresh()]);
    }

    public function saveAttendanceAutomations(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'review_enabled' => ['nullable', 'boolean'],
            'review_frequency' => ['nullable', 'string', 'in:low,balanced,high'],
            'review_delay_minutes' => ['nullable', 'integer', 'min:5', 'max:720'],
            'review_skip_when_closed' => ['nullable', 'boolean'],
            'review_ai_reply_policy' => ['nullable', 'string', 'in:all,positive_only,none'],
            'review_message_format' => ['nullable', 'string', 'in:auto,text,buttons,external_link'],
            'google_maps_place_url' => ['nullable', 'string', 'max:1000'],
            'chat_recovery_enabled' => ['nullable', 'boolean'],
            'chat_recovery_delay_minutes' => ['nullable', 'integer', 'in:10,30,60'],
            'chat_recovery_coupon_id' => ['nullable', 'uuid', 'exists:coupons,id'],
            'chat_recovery_weekly_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'chat_recovery_skip_when_closed' => ['nullable', 'boolean'],
        ]);

        $settings = StoreSetting::current();
        $settings->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Automações de Avaliações e Recuperação salvas com sucesso!',
            'settings' => $settings->fresh(),
        ]);
    }

    /**
     * Checks whether an inbound WhatsApp phone number belongs to an active registered courier
     * (handles BR country code 55 and optional 9th mobile digit variations).
     */
    private function isRegisteredCourierPhone(string $incomingPhone): bool
    {
        $normalizedIncoming = $this->normalizeBrPhoneDigits($incomingPhone);
        if (strlen($normalizedIncoming) < 8) {
            return false;
        }

        $incomingLast8 = substr($normalizedIncoming, -8);
        $incomingDdd = strlen($normalizedIncoming) >= 10 ? substr($normalizedIncoming, 0, 2) : null;

        $courierPhones = Courier::where('is_active', true)->pluck('phone');

        foreach ($courierPhones as $rawCourierPhone) {
            $normalizedCourier = $this->normalizeBrPhoneDigits((string) $rawCourierPhone);
            if (strlen($normalizedCourier) < 8) {
                continue;
            }

            if ($normalizedCourier === $normalizedIncoming) {
                return true;
            }

            $courierLast8 = substr($normalizedCourier, -8);
            if ($courierLast8 !== $incomingLast8) {
                continue;
            }

            $courierDdd = strlen($normalizedCourier) >= 10 ? substr($normalizedCourier, 0, 2) : null;
            if ($incomingDdd === null || $courierDdd === null || $incomingDdd === $courierDdd) {
                return true;
            }
        }

        return false;
    }

    private function normalizeBrPhoneDigits(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '55') && strlen($digits) >= 12) {
            $digits = substr($digits, 2);
        }

        return $digits;
    }
}

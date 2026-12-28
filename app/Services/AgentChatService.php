<?php

namespace App\Services;

use App\Models\AbandonedCart;
use App\Models\AdCampaign;
use App\Models\AgentChatMessage;
use App\Models\AiConversation;
use App\Models\AiPendingAction;
use App\Models\BlockedContact;
use App\Models\CashRegister;
use App\Models\Courier;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Order;
use App\Models\PizzaFlavor;
use App\Models\Printer;
use App\Models\Product;
use App\Models\SaasInvoice;
use App\Models\SaasTenant;
use App\Models\SocialPost;
use App\Models\StoreSetting;
use App\Models\TrialLead;
use App\Support\TenantContext;
use App\Jobs\ProcessAgentChatJob;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class AgentChatService
{
    public function __construct(
        private readonly AutonomousAgentsService $autonomousService,
        private readonly WhatsAppDispatchService $dispatchService,
        private readonly ?PlatformAiGateway $aiGateway = null,
        private readonly ?AiAgentToolRegistry $toolRegistry = null,
    ) {}

    private function gateway(): PlatformAiGateway
    {
        return $this->aiGateway ?? app(PlatformAiGateway::class);
    }

    private function tools(): AiAgentToolRegistry
    {
        return $this->toolRegistry ?? app(AiAgentToolRegistry::class);
    }

    public function getAgentsRoster(): array
    {
        $isHq = app(TenantContext::class)->isHq();

        $roster = [
            [
                'id' => 'bia',
                'alias' => 'fred',
                'name' => 'Bia',
                'role' => 'Gerente Estratégica',
                'subtitle' => 'Tire dúvidas sobre as estratégias e ações planejadas.',
                'avatar_emoji' => '👩‍💼',
                'color' => 'purple',
                'bg' => 'bg-purple-500/15 text-purple-400 border-purple-500/30',
                'suggestion_chips' => [
                    'Como foram minhas vendas essa semana?',
                    'Quanto falta para a minha meta de faturamento?',
                    'Quanto dei de desconto e cashback no mês?',
                ],
            ],
            [
                'id' => 'theo',
                'alias' => 'anderson',
                'name' => 'Theo',
                'role' => 'Gestor de Tráfego',
                'subtitle' => 'Anúncios, orçamento e resultado do tráfego pago.',
                'avatar_emoji' => '🚀',
                'color' => 'blue',
                'bg' => 'bg-blue-500/15 text-blue-400 border-blue-500/30',
                'suggestion_chips' => [
                    'Subiu o anúncio novo?',
                    'Como estão meus anúncios essa semana?',
                    'Quanto custou cada pedido vindo de anúncio?',
                ],
            ],
            [
                'id' => 'lucas',
                'alias' => 'kleber',
                'name' => 'Lucas',
                'role' => 'Social Media',
                'subtitle' => 'Posts da semana, legendas e calendário editorial.',
                'avatar_emoji' => '📱',
                'color' => 'orange',
                'bg' => 'bg-orange-500/15 text-orange-400 border-orange-500/30',
                'suggestion_chips' => [
                    'Crie uma legenda para o post de hoje',
                    'Qual o melhor horário para postar fotos do cardápio?',
                    'Gere um reels destacando o prato mais vendido',
                ],
            ],
            [
                'id' => 'enzo',
                'alias' => 'gabriel',
                'name' => 'Enzo',
                'role' => 'Engenheiro de Cardápio',
                'subtitle' => 'Preços, combos, descrições e engenharia de vendas.',
                'avatar_emoji' => '🧑‍🍳',
                'color' => 'amber',
                'bg' => 'bg-amber-500/15 text-amber-400 border-amber-500/30',
                'suggestion_chips' => [
                    'Aumente R$ 10 nas pizzas de R$ 75 a R$ 85',
                    'Crie um combo promocional com bebida',
                    'Qual produto tem a maior margem de lucro?',
                ],
            ],
            [
                'id' => 'clara',
                'alias' => 'rosi',
                'name' => 'Clara',
                'role' => 'Gerente de Operações',
                'subtitle' => 'Rotina da loja: salão, cozinha, preparo e KDS.',
                'avatar_emoji' => '🍳',
                'color' => 'pink',
                'bg' => 'bg-pink-500/15 text-pink-400 border-pink-500/30',
                'suggestion_chips' => [
                    'Como está o tempo de preparo na cozinha?',
                    'Temos pedidos atrasados no KDS hoje?',
                    'Devo ativar o modo de alta demanda agora?',
                ],
            ],
            [
                'id' => 'maya',
                'alias' => 'brenda',
                'name' => 'Maya',
                'role' => 'Atendente de WhatsApp',
                'subtitle' => 'Configurações do atendimento e bot inteligente 24h.',
                'avatar_emoji' => '💬',
                'color' => 'emerald',
                'bg' => 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30',
                'suggestion_chips' => [
                    'Quantos clientes foram atendidos pelo WhatsApp hoje?',
                    'Qual é a mensagem de recuperação de carrinho?',
                    'Como o bot fecha pedidos com Pix automático?',
                ],
            ],
            [
                'id' => 'otavio',
                'alias' => 'hugo',
                'name' => 'Otávio',
                'role' => 'Gerente de Logística',
                'subtitle' => 'Motoboys, pagamento, entregas e taxas por bairro.',
                'avatar_emoji' => '🛵',
                'color' => 'indigo',
                'bg' => 'bg-indigo-500/15 text-indigo-400 border-indigo-500/30',
                'suggestion_chips' => [
                    'Quantos motoboys estão disponíveis agora?',
                    'Qual bairro teve o maior número de entregas?',
                    'Qual foi o tempo médio de entrega desta semana?',
                ],
            ],
            [
                'id' => 'lorena',
                'alias' => 'marta',
                'name' => 'Lorena',
                'role' => 'Gestora de Clientes e CRM',
                'subtitle' => 'Clientes que voltam a pedir: atrasados, VIPs e pós-venda.',
                'avatar_emoji' => '💖',
                'color' => 'fuchsia',
                'bg' => 'bg-fuchsia-500/15 text-fuchsia-400 border-fuchsia-500/30',
                'suggestion_chips' => [
                    'Quantos clientes estão inativos há mais de 20 dias?',
                    'Crie um disparo de WhatsApp com cupom de retorno',
                    'Qual o volume de cashback resgatado no mês?',
                ],
            ],
            [
                'id' => 'rafael',
                'alias' => 'melissa',
                'name' => 'Rafael',
                'role' => 'Gestor de Marketplace',
                'subtitle' => 'Números dos marketplaces, estratégia e canal próprio.',
                'avatar_emoji' => '🏬',
                'color' => 'violet',
                'bg' => 'bg-violet-500/15 text-violet-400 border-violet-500/30',
                'suggestion_chips' => [
                    'Quanto economizei vendendo pelo cardápio próprio vs iFood?',
                    'Como migrar mais clientes do iFood pro WhatsApp?',
                    'Quais produtos vender exclusivamente no meu cardápio?',
                ],
            ],
            [
                'id' => 'davi',
                'alias' => 'finn',
                'name' => 'Davi',
                'role' => 'Gestor Financeiro',
                'subtitle' => 'Caixa, custos e o lucro real de cada prato (CMV).',
                'avatar_emoji' => '💰',
                'color' => 'teal',
                'bg' => 'bg-teal-500/15 text-teal-400 border-teal-500/30',
                'suggestion_chips' => [
                    'Qual é o CMV estimado da nossa pizzaria?',
                    'O caixa de hoje está conciliado com Pix e Cartão?',
                    'Qual o lucro líquido projetado para este mês?',
                ],
            ],
            [
                'id' => 'samuel',
                'alias' => 'wilson',
                'name' => 'Samuel',
                'role' => 'Suporte Especialista',
                'subtitle' => 'Dúvidas do painel a qualquer hora, impressoras e configurações.',
                'avatar_emoji' => '🧑‍💻',
                'color' => 'sky',
                'bg' => 'bg-sky-500/15 text-sky-400 border-sky-500/30',
                'suggestion_chips' => [
                    'Como conectar uma impressora térmica ESC/POS?',
                    'Como cadastrar uma pizza meio a meio com borda recheada?',
                    'Como funciona o split de Pix automático?',
                ],
            ],
        ];

        // Enrich with last message preview and unread status (plus B2B SaaS hints when in HQ mode)
        $hqOverrides = $isHq ? [
            'bia' => [
                'role' => 'Diretora de Growth SaaS',
                'subtitle' => 'Metas de MRR, novos trials de 15 dias e funil B2B.',
                'suggestion_chips' => [
                    'Qual o nosso MRR e quantos trials temos ativos?',
                    'Recalcular metas de crescimento do Pedido Feito HQ',
                    'Quantos leads chegaram por Google Places e WhatsApp?',
                ],
            ],
            'theo' => [
                'role' => 'Tráfego Pago SaaS (Meta Ads)',
                'subtitle' => 'Anúncios para atrair donos de restaurantes e pizzarias.',
                'suggestion_chips' => [
                    'Como estão os anúncios do Pedido Feito HQ?',
                    'Subir campanha Meta Ads R$ 50 para Trial 15 dias',
                    'Sincronizar métricas das campanhas SaaS',
                ],
            ],
            'lucas' => [
                'role' => 'Social Media SaaS',
                'subtitle' => 'Posts e roteiros para Instagram, Facebook, TikTok e Google.',
                'suggestion_chips' => [
                    'Gere um roteiro de Reels/TikTok contra taxas de 27%',
                    'Quantos posts do SaaS temos agendados?',
                    'Crie uma legenda para anunciar o Plano Único R$ 120-300',
                ],
            ],
            'enzo' => [
                'role' => 'Estrategista de Oferta B2B',
                'subtitle' => 'Scripts de venda, quebra de objeções e Plano Único.',
                'suggestion_chips' => [
                    'Me dê um script para abordar pizzarias no WhatsApp',
                    'Como responder quando o dono diz que já usa iFood?',
                    'Qual a nossa oferta de 15 dias grátis?',
                ],
            ],
            'clara' => [
                'role' => 'Sucesso do Cliente & Retenção',
                'subtitle' => 'Saúde dos restaurantes ativos e alertas de risco.',
                'suggestion_chips' => [
                    'Temos clientes inadimplentes ou em carência?',
                    'Quantos restaurantes estão ativos no sistema?',
                    'Quem precisa de contato de suporte hoje?',
                ],
            ],
            'maya' => [
                'role' => 'Closer Omnichannel 24h',
                'subtitle' => 'Qualificação B2B no WhatsApp, Instagram Direct e Messenger.',
                'suggestion_chips' => [
                    'Quantas conversas comerciais temos no inbox?',
                    'Qual script a Maya usa para qualificar leads SaaS?',
                    'Como converter uma conversa em Trial de 15 dias?',
                ],
            ],
            'otavio' => [
                'role' => 'Onboarding & Ativação de Trials',
                'subtitle' => 'Acompanhamento dos 15 dias grátis até virar pagante.',
                'suggestion_chips' => [
                    'Quais contas Trial vencem nos próximos dias?',
                    'Como ajudar um restaurante novo no onboarding?',
                    'Taxa de conversão de leads para trial',
                ],
            ],
            'lorena' => [
                'role' => 'Prospecção & Cadência WhatsApp',
                'subtitle' => 'Abordagem de leads do Google Places e reativação de TrialLeads.',
                'suggestion_chips' => [
                    'Quantos leads de restaurantes temos para abordar?',
                    'Executar disparo de follow-up para TrialLeads',
                    'Quantos leads vieram do Google Places?',
                ],
            ],
            'rafael' => [
                'role' => 'Inteligência vs. Marketplaces',
                'subtitle' => 'Argumentos financeiros comparando 27% vs. Pedido Feito.',
                'suggestion_chips' => [
                    'Monte um comparativo de economia para faturamento de R$ 20 mil',
                    'Por que o Plano Único R$ 120-300 vence o iFood?',
                    'Resumo do funil comercial atual',
                ],
            ],
            'davi' => [
                'role' => 'Financeiro SaaS (MRR & PIX)',
                'subtitle' => 'MRR recorrente, recebimentos e faturas em aberto.',
                'suggestion_chips' => [
                    'Qual o MRR ativo e quanto recebemos neste mês?',
                    'Quantas faturas SaaS estão pendentes ou vencidas?',
                    'Resumo financeiro do Pedido Feito HQ',
                ],
            ],
            'samuel' => [
                'role' => 'Diagnóstico Técnico HQ',
                'subtitle' => 'Status de WhatsApp Coexy, Meta Ads, TikTok e Google Places.',
                'suggestion_chips' => [
                    'Quais integrações do HQ já estão conectadas?',
                    'Como configurar o Google Places para buscar leads?',
                    'Qual o link do webhook Coexy exclusivo do HQ?',
                ],
            ],
        ] : [];

        return array_map(function ($agent) use ($hqOverrides) {
            if (isset($hqOverrides[$agent['id']])) {
                $agent = array_merge($agent, $hqOverrides[$agent['id']]);
            }

            $lastMsg = AgentChatMessage::where('agent_id', $agent['id'])
                ->orWhere('agent_id', $agent['alias'])
                ->orderByDesc('created_at')
                ->first();

            $agent['avatar_url'] = "/images/agents/{$agent['id']}.png";
            $cleanPreview = $lastMsg
                ? trim(preg_replace('/\s+/', ' ', str_replace(['**', '__', '`'], '', (string) $lastMsg->content)))
                : '';
            $agent['last_message'] = $cleanPreview !== '' ? Str::limit($cleanPreview, 42) : 'Clique para conversar';
            $agent['last_activity'] = $lastMsg ? $lastMsg->created_at->diffForHumans() : 'Agora';

            return $agent;
        }, $roster);
    }

    public function getMessagesForAgent(string $agentId): array
    {
        $resolvedId = $this->resolveAgentId($agentId);

        $messages = AgentChatMessage::where('agent_id', $resolvedId)
            ->orWhere('agent_id', $this->getAgentAlias($resolvedId))
            ->orderBy('created_at', 'asc')
            ->get();

        $pendingIds = $messages
            ->map(fn ($m) => is_array($m->metadata) ? ($m->metadata['pending_action']['id'] ?? null) : null)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $latestActions = $pendingIds !== []
            ? AiPendingAction::whereIn('id', $pendingIds)->get()->keyBy('id')
            : collect();

        return $messages->map(function ($msg) use ($latestActions) {
            return $this->formatChatMessage($msg, $latestActions);
        })->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    public function formatChatMessage(AgentChatMessage $msg, $latestActions = null): array
    {
        $meta = is_array($msg->metadata) ? $msg->metadata : [];
        if (isset($meta['pending_action']['id']) && $latestActions !== null) {
            $action = $latestActions->get($meta['pending_action']['id']);
            if ($action) {
                $meta['pending_action']['status'] = $action->status;
                $meta['pending_action']['result_summary'] = $action->result_summary;
            }
        }

        return [
            'id' => $msg->id,
            'sender' => $msg->sender,
            'content' => $msg->content,
            'action_taken' => $msg->action_taken,
            'metadata' => $meta !== [] ? $meta : null,
            'created_at' => $msg->created_at->format('H:i'),
            'date_group' => $msg->created_at->isToday() ? 'Hoje' : ($msg->created_at->isYesterday() ? 'Ontem' : $msg->created_at->format('d/m')),
        ];
    }

    public function handleUserMessage(string $agentId, string $message): array
    {
        $resolvedId = $this->resolveAgentId($agentId);

        // 1. Save user message
        $userMsg = AgentChatMessage::create([
            'agent_id' => $resolvedId,
            'sender' => 'user',
            'content' => trim($message),
            'metadata' => ['processing_status' => 'processing'],
        ]);

        // 2. Generate intelligent response & trigger tool calling / fallback
        return $this->processQueuedUserMessage($userMsg->id, $resolvedId);
    }

    /**
     * Queues agent processing on background worker when queue driver is async.
     *
     * @return array<string, mixed>
     */
    public function queueUserMessage(string $agentId, string $message): array
    {
        $resolvedId = $this->resolveAgentId($agentId);

        $userMsg = AgentChatMessage::create([
            'agent_id' => $resolvedId,
            'sender' => 'user',
            'content' => trim($message),
            'metadata' => ['processing_status' => 'queued'],
        ]);

        ProcessAgentChatJob::dispatch(
            userMessageId: $userMsg->id,
            agentId: $resolvedId,
            tenantId: app(TenantContext::class)->id(),
        );

        return [
            'queued' => true,
            'user_message' => $this->formatChatMessage($userMsg),
            'message_id' => $userMsg->id,
        ];
    }

    /**
     * Completes a saved user message (either inline or inside ProcessAgentChatJob).
     *
     * @return array<string, mixed>
     */
    public function processQueuedUserMessage(string $userMessageId, string $agentId): array
    {
        $resolvedId = $this->resolveAgentId($agentId);
        $userMsg = AgentChatMessage::findOrFail($userMessageId);

        try {
            $history = AgentChatMessage::where(function ($q) use ($resolvedId): void {
                $q->where('agent_id', $resolvedId)
                    ->orWhere('agent_id', $this->getAgentAlias($resolvedId));
            })
                ->where('id', '!=', $userMsg->id)
                ->orderByDesc('created_at')
                ->limit(12)
                ->get()
                ->reverse()
                ->filter(function (AgentChatMessage $m): bool {
                    $meta = is_array($m->metadata) ? $m->metadata : [];
                    // Exclude failed/retryable error banners or legacy canned messages without provider metadata
                    if (! empty($meta['retryable']) || ! empty($meta['error_reason'])) {
                        return false;
                    }
                    if ($m->sender === 'agent' && empty($meta['provider']) && empty($meta['pending_action'])) {
                        return false;
                    }

                    return true;
                })
                ->take(-8)
                ->map(fn (AgentChatMessage $m) => ['role' => $m->sender, 'content' => $m->content])
                ->values()
                ->all();

            $replyData = $this->generateAgentResponse($resolvedId, $userMsg->content, $history);

            $agentMsg = AgentChatMessage::create([
                'agent_id' => $resolvedId,
                'sender' => 'agent',
                'content' => $replyData['content'],
                'action_taken' => $replyData['action_taken'] ?? null,
                'metadata' => $replyData['metadata'] ?? null,
            ]);

            $pendingId = $replyData['metadata']['pending_action']['id'] ?? null;
            if ($pendingId) {
                AiPendingAction::whereKey($pendingId)->update([
                    'agent_chat_message_id' => $agentMsg->id,
                ]);
            }

            $userMeta = is_array($userMsg->metadata) ? $userMsg->metadata : [];
            $userMeta['processing_status'] = 'completed';
            $userMeta['reply_message_id'] = $agentMsg->id;
            $userMsg->update(['metadata' => $userMeta]);

            return [
                'queued' => false,
                'user_message' => $this->formatChatMessage($userMsg->fresh()),
                'agent_message' => $this->formatChatMessage($agentMsg),
            ];
        } catch (\Throwable $e) {
            $userMeta = is_array($userMsg->metadata) ? $userMsg->metadata : [];
            $userMeta['processing_status'] = 'failed';
            $userMeta['error'] = $e->getMessage();
            $userMsg->update(['metadata' => $userMeta]);

            throw $e;
        }
    }

    private function generateAgentResponse(string $agentId, string $input, array $history = []): array
    {
        if (app(TenantContext::class)->isHq()) {
            return $this->generateHqAgentResponse($agentId, $input, $history);
        }

        $settings = StoreSetting::current();
        $storeName = $settings->store_name ?: 'Pedido Feito';

        return $this->runSpecialistLlmTurn(
            agentId: $agentId,
            input: $input,
            settings: $settings,
            storeName: $storeName,
            isHq: false,
            hqContext: null,
            history: $history,
        );
    }

    /**
     * Generates B2B SaaS Growth answers backed by live client/lead/ads/posts metrics when inside Pedido Feito HQ.
     *
     * @return array{content: string, action_taken: ?string, metadata?: array<string, mixed>}
     */
    private function generateHqAgentResponse(string $agentId, string $input, array $history = []): array
    {
        $settings = StoreSetting::current();
        $clients = SaasTenant::clientTenants()->get();
        $mrr = round((float) $clients->where('subscription_status', 'active')->sum('monthly_fee'), 2);
        $activeClients = $clients->where('subscription_status', 'active')->count();
        $trialClients = $clients->where('subscription_status', 'trial')->count();
        $overdueClients = $clients->filter(fn (SaasTenant $t) => $t->isOverdue() || $t->isBlockedByBilling())->count();
        $totalLeads = TrialLead::count();
        $openLeads = TrialLead::whereNull('converted_tenant_id')->count();
        $placesLeads = TrialLead::where('source', 'google_places')->count();
        $monthReceived = round((float) SaasInvoice::where('status', 'paid')->where('paid_at', '>=', now()->startOfMonth())->sum('amount'), 2);
        $overdueInvoices = SaasInvoice::where('status', 'overdue')->count();
        $postsCount = SocialPost::count();
        $adsCount = AdCampaign::count();
        $convsCount = AiConversation::count();

        $hqContext = [
            'workspace' => 'Pedido Feito HQ (Operação Comercial SaaS)',
            'mrr_brl' => $mrr,
            'active_clients' => $activeClients,
            'trial_clients' => $trialClients,
            'overdue_clients' => $overdueClients,
            'month_received_brl' => $monthReceived,
            'overdue_invoices' => $overdueInvoices,
            'total_leads' => $totalLeads,
            'open_leads' => $openLeads,
            'google_places_leads' => $placesLeads,
            'social_posts' => $postsCount,
            'ad_campaigns' => $adsCount,
            'omnichannel_conversations' => $convsCount,
        ];

        return $this->runSpecialistLlmTurn(
            agentId: $agentId,
            input: $input,
            settings: $settings,
            storeName: 'Pedido Feito HQ',
            isHq: true,
            hqContext: $hqContext,
            history: $history,
        );
    }

    /**
     * Executes a genuine LLM conversation turn with real tool calling and strict specialist scope.
     * Never invents canned fallback replies on upstream failure — returns an honest retryable notice instead.
     *
     * @param  array<string, mixed>|null  $hqContext
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array{content: string, action_taken: ?string, metadata?: array<string, mixed>}
     */
    private function runSpecialistLlmTurn(
        string $agentId,
        string $input,
        StoreSetting $settings,
        string $storeName,
        bool $isHq,
        ?array $hqContext,
        array $history = []
    ): array {
        $rosterItem = collect($this->getAgentsRoster())->firstWhere('id', $agentId);
        $agentName = $rosterItem['name'] ?? ucfirst($agentId);
        $agentRole = $rosterItem['role'] ?? 'Especialista';

        $integrations = $this->tools()->resolveIntegrationsStatus($settings);
        $systemPrompt = $this->buildSpecialistSystemPrompt(
            agentId: $agentId,
            agentName: $agentName,
            agentRole: $agentRole,
            storeName: $storeName,
            integrations: $integrations,
            isHq: $isHq,
            hqContext: $hqContext,
        );

        $toolDecls = $this->tools()->getToolDeclarationsForAgent($agentId, $isHq);
        $collector = ['tools_called' => []];

        $res = $this->gateway()->chatWithTools(
            systemPrompt: $systemPrompt,
            userMessage: $input,
            tools: $toolDecls,
            toolExecutor: function (string $fnName, array $args) use (&$collector, $agentId, $settings): array {
                return $this->tools()->executeToolCall($fnName, $args, $agentId, $settings, $collector);
            },
            settings: $settings,
            history: $history,
        );

        if ($res['ok'] && ! empty($res['text'])) {
            $toolsCalled = array_values(array_unique($collector['tools_called'] ?? []));
            $meaningfulTools = array_values(array_filter($toolsCalled, fn (string $t) => $t !== 'handoff_to_specialist'));
            $toolsLabel = $meaningfulTools !== []
                ? 'Consultou dados/ferramentas reais: '.implode(', ', $meaningfulTools)
                : null;

            $metadata = array_filter([
                'provider' => $res['provider'],
                'model_used' => $res['model'],
                'tools_called' => $toolsCalled !== [] ? $toolsCalled : null,
                'pending_action' => $collector['pending_action'] ?? null,
                'missing_integration' => $collector['missing_integration'] ?? null,
                'handoff' => $collector['handoff'] ?? null,
            ], fn ($v) => $v !== null);

            return [
                'content' => $res['text'],
                'action_taken' => $toolsLabel,
                'metadata' => $metadata !== [] ? $metadata : null,
            ];
        }

        return $this->buildHonestUnavailableResponse($agentName, $input, (string) ($res['reason'] ?? 'upstream_error'));
    }

    /**
     * Builds an honest, transparent notice when the AI provider is unavailable or quota is exceeded
     * (never pretending a static canned template is a live AI reply).
     *
     * @return array{content: string, action_taken: null, metadata: array<string, mixed>}
     */
    private function buildHonestUnavailableResponse(string $agentName, string $input, string $reason): array
    {
        if ($reason === 'quota_exceeded') {
            return [
                'content' => "A cota mensal de mensagens de IA desta loja foi atingida.\n- Você pode ajustar o limite em **Clientes SaaS** ou aguardar a virada do mês.",
                'action_taken' => null,
                'metadata' => [
                    'error_reason' => 'quota_exceeded',
                    'retryable' => false,
                ],
            ];
        }

        if ($reason === 'no_key') {
            return [
                'content' => "A chave de inteligência artificial da plataforma não está configurada neste ambiente.\n- Configure `AI_GEMINI_API_KEY` ou `AI_OPENAI_API_KEY` para ativar o chat ao vivo com **{$agentName}**.",
                'action_taken' => null,
                'metadata' => [
                    'error_reason' => 'no_key',
                    'retryable' => false,
                ],
            ];
        }

        return [
            'content' => "Tive uma instabilidade momentânea ao falar com o motor de IA para responder como **{$agentName}**.\n- Clique em **Tentar novamente** abaixo para reenviar sua mensagem sem precisar digitar de novo.",
            'action_taken' => null,
            'metadata' => [
                'error_reason' => $reason,
                'retryable' => true,
                'original_prompt' => $input,
            ],
        ];
    }

    /**
     * Builds a tight, domain-scoped, TDAH-friendly specialist prompt for each of the 11 agents.
     *
     * @param  array<string, mixed>  $integrations
     * @param  array<string, mixed>|null  $hqContext
     */
    private function buildSpecialistSystemPrompt(
        string $agentId,
        string $agentName,
        string $agentRole,
        string $storeName,
        array $integrations,
        bool $isHq,
        ?array $hqContext
    ): string {
        $domainScopes = $isHq ? [
            'bia' => 'Metas de MRR, crescimento do SaaS, trials de 15 dias e visão geral executiva do HQ.',
            'theo' => 'Tráfego pago Meta Ads para atrair novos restaurantes para o Pedido Feito.',
            'lucas' => 'Posts, roteiros de Reels/TikTok e calendário social do SaaS.',
            'enzo' => 'Scripts comerciais B2B, quebra de objeções e oferta do Plano Único.',
            'clara' => 'Saúde dos restaurantes ativos, retenção e alertas de inadimplência/suporte.',
            'maya' => 'Atendimento comercial omnichannel (WhatsApp, Instagram, Messenger) e qualificação de leads.',
            'otavio' => 'Onboarding e ativação de lojas em Trial de 15 dias.',
            'lorena' => 'Prospecção Google Places e cadência de disparos WhatsApp para TrialLeads.',
            'rafael' => 'Comparativos financeiros contra 27% dos marketplaces (iFood/Rappi) para fechar vendas.',
            'davi' => 'Financeiro SaaS: MRR, recebimentos PIX e faturas vencidas.',
            'samuel' => 'Diagnóstico técnico de integrações do HQ (WhatsApp, Meta, Google, webhooks).',
        ] : [
            'bia' => 'Visão executiva, vendas da semana/mês, ticket médio, metas de faturamento e descontos/cashback.',
            'theo' => 'Tráfego pago, anúncios Meta Ads, orçamento diário, raio local e rascunhos de campanha.',
            'lucas' => 'Redes sociais (Instagram, Facebook, Google Meu Negócio), legendas, Reels/Stories e agenda de posts.',
            'enzo' => 'Cardápio digital, reajuste real de preços (em lote por faixa de preço, percentual ou itens específicos em sabores de pizza e produtos), pausar/reativar sabores ou produtos, margem de lucro, descrições e criação de combos/promoções.',
            'clara' => 'Operação da cozinha e KDS, tempo de preparo, atrasos, ativação do Modo Alta Demanda e controle de Pré-reserva com loja fechada.',
            'maya' => 'Atendimento WhatsApp/Omnichannel 24h, regras de loja fechada e Pré-reserva (só aceita se botão estiver ligado, com nome + celular + horário), disparos de avisos e promoções no WhatsApp, carrinhos abandonados, bloqueios e saudação do bot.',
            'otavio' => 'Logística de entregas, motoboys ativos, entregas em rota e taxas por bairro.',
            'lorena' => 'CRM e recompra: clientes inativos (+15/+30 dias), VIPs, cashback/fidelidade, cupons de retorno e disparos de reconquista no WhatsApp.',
            'rafael' => 'Estratégia contra marketplaces (iFood, 99Food, Rappi), economia de comissão e migração de clientes para o canal próprio.',
            'davi' => 'Financeiro: caixa aberto/fechado, receitas pagas, despesas lançadas, CMV e lucro líquido.',
            'samuel' => 'Suporte técnico do painel: impressoras térmicas, conexões OAuth (Mercado Pago, Meta, Google), WhatsApp e dúvidas de uso do sistema.',
        ];

        $myScope = $domainScopes[$agentId] ?? 'Consultoria da sua especialidade.';
        $teamDirectory = implode("\n", array_map(
            fn (string $id, string $scope) => "- `{$id}`: {$scope}",
            array_keys($domainScopes),
            array_values($domainScopes)
        ));

        $contextBlock = $isHq
            ? 'Métricas reais do HQ agora: '.json_encode($hqContext, JSON_UNESCAPED_UNICODE)
            : 'Integrações atuais da loja: '.json_encode($integrations, JSON_UNESCAPED_UNICODE);

        return "Você é **{$agentName}** ({$agentRole}) de {$storeName} no sistema Pedido Feito 2.0.\n"
            ."SEU ASSUNTO EXCLUSIVO: {$myScope}\n"
            ."{$contextBlock}\n\n"
            ."REGRAS DE OURO (OBRIGATÓRIAS):\n"
            ."1. **Foco total no seu assunto:** Responda e aja apenas dentro da sua especialidade. Se o gestor pedir algo que claramente pertence a outro especialista da equipe abaixo, CHAME a ferramenta `handoff_to_specialist` com o ID certo, explique em 1 frase curta e convide para clicar no botão do colega.\n"
            ."2. **Dados reais sempre:** Antes de citar números (vendas, pedidos, conversas, clientes, estoque, entregas, CMV ou status de conexão), chame a ferramenta de consulta correspondente. Nunca invente números.\n"
            ."3. **Ações em 1 clique:** Quando o gestor pedir para executar algo (reajustar preços de pizzas/produtos, pausar/reativar sabores ou produtos, disparar aviso no WhatsApp, criar combo/promoção, criar cupom, agendar post, criar anúncio Meta Ads, alterar saudação ou alternar Alta Demanda), SEMPRE chame a ferramenta `propose_*` adequada para gerar o cartão de aprovação em 1 clique — nunca diga para o gestor fazer manualmente se você possui a ferramenta.\n"
            ."4. **Estilo curto e organizado (leitura rápida / TDAH):** Responda em português do Brasil, direto ao ponto, em no máximo 4 a 6 linhas ou 3 a 5 tópicos curtos com `- `. Use **negrito** só nos números e pontos-chave. Feche com 1 próximo passo claro.\n"
            ."5. **Sem fingir integração:** Se faltar conexão necessária (WhatsApp, Meta ou Google), avise de forma amigável.\n\n"
            ."EQUIPE COMPLETA (para redirecionamento via `handoff_to_specialist`):\n{$teamDirectory}";
    }

    private function resolveAgentId(string $id): string
    {
        $map = [
            'fred' => 'bia',
            'anderson' => 'theo',
            'kleber' => 'lucas',
            'gabriel' => 'enzo',
            'rosi' => 'clara',
            'brenda' => 'maya',
            'hugo' => 'otavio',
            'marta' => 'lorena',
            'melissa' => 'rafael',
            'finn' => 'davi',
            'wilson' => 'samuel',
        ];

        return $map[$id] ?? $id;
    }

    private function getAgentAlias(string $id): string
    {
        $reverseMap = [
            'bia' => 'fred',
            'theo' => 'anderson',
            'lucas' => 'kleber',
            'enzo' => 'gabriel',
            'clara' => 'rosi',
            'maya' => 'brenda',
            'otavio' => 'hugo',
            'lorena' => 'marta',
            'rafael' => 'melissa',
            'davi' => 'finn',
            'samuel' => 'wilson',
        ];

        return $reverseMap[$id] ?? $id;
    }
}

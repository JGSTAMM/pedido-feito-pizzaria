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
                    'Qual produto tem a maior margem de lucro?',
                    'Crie um combo promocional com bebida',
                    'Como melhorar as fotos e descrições do cardápio?',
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
            $agent['last_message'] = $lastMsg ? Str::limit($lastMsg->content, 42) : 'Clique para conversar';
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
                ->limit(8)
                ->get()
                ->reverse()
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

        $inputLower = mb_strtolower($input);
        $settings = StoreSetting::current();
        $storeName = $settings->store_name ?: 'Pedido Feito';

        $weekStart = now()->startOfWeek();
        $weekOrders = Order::where('created_at', '>=', $weekStart)->count();
        $weekRevenue = ((float) Order::where('created_at', '>=', $weekStart)->sum('total_amount')) / 100;
        $weekTicket = $weekOrders > 0 ? $weekRevenue / $weekOrders : 0.0;
        $todayOrders = Order::whereDate('created_at', today())->count();
        $todayRevenue = ((float) Order::whereDate('created_at', today())->sum('total_amount')) / 100;
        $monthDiscount = ((float) Order::where('created_at', '>=', now()->startOfMonth())->sum('discount_amount')) / 100;
        $monthCashback = ((float) Order::where('created_at', '>=', now()->startOfMonth())->sum('cashback_used')) / 100;

        // Real LLM + Native Function/Tool Calling via Platform Master Key (zero-config) or Tenant BYOK
        $llmReply = $this->trySpecialistLlmReply($agentId, $input, $settings, [
            'store_name' => $storeName,
            'today_orders' => $todayOrders,
            'today_revenue' => $todayRevenue,
            'week_orders' => $weekOrders,
            'week_revenue' => $weekRevenue,
            'week_ticket' => $weekTicket,
            'month_discount' => $monthDiscount,
            'month_cashback' => $monthCashback,
        ], $history);
        if ($llmReply !== null) {
            return $llmReply;
        }

        switch ($agentId) {
            case 'bia':
                if (str_contains($inputLower, 'recalcular') || str_contains($inputLower, 'definir meta') || str_contains($inputLower, 'criar meta')) {
                    $run = $this->autonomousService->executeAgent('fred', 'chat');

                    return [
                        'content' => $run->result_summary,
                        'action_taken' => 'Recalculou e salvou as metas diárias reais no painel (Bia Estratégica).',
                    ];
                }
                if (str_contains($inputLower, 'venda') || str_contains($inputLower, 'semana')) {
                    return [
                        'content' => "Resumo real de {$storeName} nesta semana: R$ ".number_format($weekRevenue, 2, ',', '.')." em {$weekOrders} pedido(s), com ticket médio de R$ ".number_format($weekTicket, 2, ',', '.').". Hoje foram {$todayOrders} pedido(s) totalizando R$ ".number_format($todayRevenue, 2, ',', '.').'.',
                        'action_taken' => 'Consultou pedidos e faturamento reais da semana no banco de dados.',
                    ];
                }
                if (str_contains($inputLower, 'desconto') || str_contains($inputLower, 'cashback')) {
                    return [
                        'content' => 'Neste mês foram concedidos R$ '.number_format($monthDiscount, 2, ',', '.').' em descontos de cupons e R$ '.number_format($monthCashback, 2, ',', '.').' resgatados em cashback.',
                        'action_taken' => 'Consultou descontos e resgates reais de cashback do mês.',
                    ];
                }
                if (str_contains($inputLower, 'meta')) {
                    $goal = (float) ($settings->daily_revenue_goal ?? 0);
                    $pct = $goal > 0 ? round(($todayRevenue / $goal) * 100, 1) : 0;
                    $goalMsg = $goal > 0
                        ? 'Sua meta diária atual está em R$ '.number_format($goal, 2, ',', '.').". Até o momento alcançamos {$pct}% (R$ ".number_format($todayRevenue, 2, ',', '.').').'
                        : 'Você ainda não definiu uma meta diária de faturamento. Receita de hoje: R$ '.number_format($todayRevenue, 2, ',', '.').'.';

                    return [
                        'content' => $goalMsg,
                        'action_taken' => 'Verificou meta diária e faturamento real de hoje.',
                    ];
                }

                return [
                    'content' => "Indicadores reais de {$storeName}: {$todayOrders} pedido(s) hoje (R$ ".number_format($todayRevenue, 2, ',', '.')."), {$weekOrders} na semana e ".Product::count().' produto(s) cadastrados no catálogo. Como posso ajudar agora?',
                    'action_taken' => 'Consultou indicadores operacionais reais no painel.',
                ];

            case 'theo':
                $metaAdsService = app(MetaAdsService::class);
                if (str_contains($inputLower, 'crie') || str_contains($inputLower, 'criar') || str_contains($inputLower, 'lançar') || str_contains($inputLower, 'subir')) {
                    preg_match('/r\$\s*(\d+(?:[.,]\d+)?)/i', $input, $budgetMatch);
                    $budget = isset($budgetMatch[1]) ? max(5.0, (float) str_replace(',', '.', $budgetMatch[1])) : 15.00;
                    $slug = 'theo_chat_'.substr(md5($input.microtime()), 0, 6);
                    $adCamp = AdCampaign::create([
                        'name' => Str::limit('Meta Ads IA — '.trim($input), 80),
                        'platform' => 'meta_ads',
                        'utm_source' => 'meta_ads',
                        'utm_medium' => 'cpc',
                        'utm_campaign' => $slug,
                        'daily_budget' => $budget,
                        'weekly_management_fee' => 0,
                        'status' => 'active',
                        'radius_km' => (int) ($settings->meta_ads_radius_km ?: 5),
                        'target_audience' => 'Raio de '.($settings->meta_ads_radius_km ?: 5).'km - Público 18 a 55 anos',
                    ]);
                    $synced = $metaAdsService->publishOrSyncCampaign($adCamp, $settings);
                    $modeText = $synced->meta_campaign_id
                        ? "publicada na Meta Marketing API (ID {$synced->meta_campaign_id}, status {$synced->effective_status})"
                        : "salva em modo Rastreamento UTM Local (`/menu?utm_campaign={$synced->utm_campaign}`) — conecte seu Token Meta em Configurações → Integrações para veiculação automática";

                    return [
                        'content' => "Campanha '{$synced->name}' (R$ ".number_format($budget, 2, ',', '.')."/dia) {$modeText}.",
                        'action_taken' => "Criou campanha '{$synced->name}' ({$synced->effective_status}).",
                    ];
                }

                if (str_contains($inputLower, 'pausar')) {
                    $activeAds = AdCampaign::where('status', 'active')->get();
                    foreach ($activeAds as $ad) {
                        $metaAdsService->updateRemoteStatus($ad, 'paused', $settings);
                    }

                    return [
                        'content' => 'Pausei '.$activeAds->count().' campanha(s) de tráfego pago ativa(s) no painel'.($metaAdsService->isConfigured($settings) ? ' e na Meta Marketing API.' : '.'),
                        'action_taken' => 'Pausou '.$activeAds->count().' campanha(s) ativa(s).',
                    ];
                }

                if (str_contains($inputLower, 'sincronizar') || str_contains($inputLower, 'atualizar')) {
                    $res = $metaAdsService->syncAllInsights($settings);

                    return [
                        'content' => "Sincronização concluída: {$res['synced']} campanha(s) atualizada(s) e {$res['errors']} erro(s).",
                        'action_taken' => 'Sincronizou métricas de campanhas Meta Ads.',
                    ];
                }

                $campaignsCount = AdCampaign::count();
                $adOrders = (int) AdCampaign::sum('orders_count');
                $adRevenue = (float) AdCampaign::sum('revenue_generated');
                $dailyBudget = (float) AdCampaign::where('status', 'active')->sum('daily_budget');

                if ($campaignsCount === 0) {
                    return [
                        'content' => 'Ainda não há campanhas de tráfego pago cadastradas. Crie seu primeiro anúncio em Marketing → Tráfego Pago para começar a rastrear pedidos via link UTM.',
                        'action_taken' => 'Verificou tabela real de campanhas Meta Ads (0 campanhas ativas).',
                    ];
                }

                return [
                    'content' => "Status real das suas {$campaignsCount} campanha(s) de tráfego pago: orçamento ativo de R$ ".number_format($dailyBudget, 2, ',', '.')."/dia, {$adOrders} pedido(s) atribuídos via UTM e R$ ".number_format($adRevenue, 2, ',', '.').' em faturamento rastreado.',
                    'action_taken' => 'Consultou métricas reais de campanhas UTM no banco.',
                ];

            case 'lucas':
                $postsCount = SocialPost::count();
                $topProd = Product::where('is_active_delivery', true)->first();
                $prodHint = $topProd ? "Destaque sugerido do seu cardápio: {$topProd->name} (R$ ".number_format((float) $topProd->price, 2, ',', '.').').' : 'Cadastre produtos no Editor de Cardápio para eu gerar legendas personalizadas com preço real.';

                return [
                    'content' => "Você possui {$postsCount} publicação(ões) registradas no calendário social. {$prodHint}",
                    'action_taken' => 'Consultou posts sociais e catálogo real da loja.',
                ];

            case 'enzo':
                if (str_contains($inputLower, 'crie') || str_contains($inputLower, 'criar') || str_contains($inputLower, 'combo')) {
                    $run = $this->autonomousService->executeAgent('gabriel', 'chat');

                    return [
                        'content' => $run->result_summary,
                        'action_taken' => 'Criou/atualizou combo promocional real no cardápio digital.',
                    ];
                }
                $prodCount = Product::count();
                $flavorCount = PizzaFlavor::count();
                if ($prodCount === 0 && $flavorCount === 0) {
                    return [
                        'content' => 'Seu cardápio está limpo (0 produtos e 0 sabores cadastrados). Cadastre seus itens em Editor de Cardápio para eu analisar margens e sugerir combos.',
                        'action_taken' => 'Auditou catálogo atual (0 itens cadastrados).',
                    ];
                }

                return [
                    'content' => "Seu cardápio conta atualmente com {$prodCount} produto(s) e {$flavorCount} sabor(es) de pizza cadastrados. Posso ajudar a estruturar combos promocionais ou revisar preços.",
                    'action_taken' => 'Analisou itens ativos no catálogo do banco.',
                ];

            case 'clara':
                if (str_contains($inputLower, 'ativar') || str_contains($inputLower, 'desativar') || str_contains($inputLower, 'alternar')) {
                    $run = $this->autonomousService->executeAgent('rosi', 'chat');

                    return [
                        'content' => $run->result_summary,
                        'action_taken' => 'Alterou o status de Alta Demanda do KDS e cardápio digital.',
                    ];
                }
                $activeKds = Order::whereIn('status', ['pending', 'accepted', 'preparing'])->count();
                $highDemand = $settings->high_demand_active ? 'Ativo (+'.($settings->high_demand_extra_minutes ?? 20).' min)' : 'Desativado';

                return [
                    'content' => "Cozinha & KDS em tempo real: {$activeKds} pedido(s) em andamento na fila agora. Modo Alta Demanda: {$highDemand}.",
                    'action_taken' => 'Consultou fila ao vivo do KDS e status de alta demanda.',
                ];

            case 'maya':
                $convCount = AiConversation::count();
                $recovered = AbandonedCart::where('status', 'recovered')->count();
                $blocked = BlockedContact::count();

                return [
                    'content' => "Atendimento WhatsApp & Omnichannel em tempo real: {$convCount} conversa(s) registradas, {$recovered} carrinho(s) recuperado(s) e {$blocked} contato(s) na lista de bloqueio.",
                    'action_taken' => 'Consultou conversas omnichannel, recuperações e lista de bloqueio reais.',
                ];

            case 'otavio':
                if (str_contains($inputLower, 'despachar') || str_contains($inputLower, 'alocar')) {
                    $run = $this->autonomousService->executeAgent('hugo', 'chat');

                    return [
                        'content' => $run->result_summary,
                        'action_taken' => 'Alocou motoboy ativo às entregas pendentes.',
                    ];
                }
                $couriersCount = Courier::where('is_active', true)->count();
                $deliveryOrders = Order::where('type', 'delivery')->whereIn('status', ['ready', 'dispatched'])->count();

                return [
                    'content' => "Logística atual: {$couriersCount} motoboy(s) ativo(s) cadastrados e {$deliveryOrders} entrega(s) prontas ou em rota agora.",
                    'action_taken' => 'Consultou motoboys ativos e entregas em andamento.',
                ];

            case 'lorena':
                if (str_contains($inputLower, 'disparar') || str_contains($inputLower, 'reativar') || str_contains($inputLower, 'executar')) {
                    $run = $this->autonomousService->executeAgent('marta', 'chat');

                    return [
                        'content' => $run->result_summary,
                        'action_taken' => 'Executou campanha real de reativação com cupom no WhatsApp.',
                    ];
                }
                $inactiveCount = Customer::where(function ($q) {
                    $q->where('last_order_at', '<=', now()->subDays(15))->orWhereNull('last_order_at');
                })->count();
                $totalCustomers = Customer::count();

                return [
                    'content' => "Base real de CRM: {$totalCustomers} cliente(s) cadastrados, sendo {$inactiveCount} elegíveis para campanhas de reconquista (+15 dias sem pedir).",
                    'action_taken' => 'Consultou base real de clientes e inativos no CRM.',
                ];

            case 'rafael':
                $totalRevenue = ((float) Order::sum('total_amount')) / 100;
                $saved27 = round($totalRevenue * 0.27, 2);

                return [
                    'content' => 'Análise real de canais: sobre R$ '.number_format($totalRevenue, 2, ',', '.').' vendidos no seu canal próprio, você economizou R$ '.number_format($saved27, 2, ',', '.').' em comparação a taxas de 27% de marketplaces.',
                    'action_taken' => 'Calculou economia real sobre o faturamento registrado.',
                ];

            case 'davi':
                $openRegister = CashRegister::where('status', 'open')->latest()->first();
                $expenses30d = ((float) Expense::where('expense_date', '>=', now()->subDays(30)->toDateString())->sum('amount')) / 100;
                $revenue30d = ((float) Order::whereNotNull('paid_at')->where('created_at', '>=', now()->subDays(30))->sum('total_amount')) / 100;
                $cmvTotal = max(0, (float) ($settings->cmv_initial_stock ?? 0) + (float) ($settings->cmv_purchases ?? 0) - (float) ($settings->cmv_final_stock ?? 0));
                $cmvPct = $revenue30d > 0 ? round(($cmvTotal / $revenue30d) * 100, 1) : 0;
                $caixaTxt = $openRegister ? 'Caixa ABERTO' : 'Caixa FECHADO';

                return [
                    'content' => "Auditoria Financeira real: {$caixaTxt} | Receita paga (30d): R$ ".number_format($revenue30d, 2, ',', '.').' | Despesas (30d): R$ '.number_format($expenses30d, 2, ',', '.')." | CMV apurado: {$cmvPct}%.",
                    'action_taken' => 'Auditou caixa, receitas pagas, despesas e CMV reais.',
                ];

            case 'samuel':
                $printersCount = Printer::count();
                $mpStatus = (! empty($settings->mercadopago_access_token) || ! empty(config('services.mercadopago.access_token')))
                    ? 'Configurado'
                    : 'Não configurado';
                $coexy = $this->dispatchService->resolveCoexyCredentials($settings);
                $waStatus = $coexy
                    ? "Coexy Cloud API conectado (Phone ID {$coexy['phone_number_id']})"
                    : (! empty($settings->whatsapp_gateway_url) ? 'Gateway conectado' : 'Modo link wa.me');

                return [
                    'content' => "Diagnóstico real do painel {$storeName}: {$printersCount} impressora(s) cadastrada(s) | Mercado Pago PIX: {$mpStatus} | WhatsApp: {$waStatus}. Qualquer dúvida sobre configurações, pode perguntar!",
                    'action_taken' => 'Verificou status real de impressoras, PIX e Coexy WhatsApp.',
                ];

            default:
                return [
                    'content' => 'Recebi sua solicitação e consultei os dados reais do painel. Em que mais posso ajudar?',
                    'action_taken' => null,
                ];
        }
    }

    private function trySpecialistLlmReply(string $agentId, string $input, StoreSetting $settings, array $metrics, array $history = []): ?array
    {
        $rosterItem = collect($this->getAgentsRoster())->firstWhere('id', $agentId);
        $agentName = $rosterItem['name'] ?? ucfirst($agentId);
        $agentRole = $rosterItem['role'] ?? 'Especialista';

        $integrations = $this->tools()->resolveIntegrationsStatus($settings);
        $contextJson = json_encode([
            'store_name' => $metrics['store_name'],
            'integrations_status' => $integrations,
        ], JSON_UNESCAPED_UNICODE);

        $systemPrompt = "Você é {$agentName} ({$agentRole}) do restaurante {$metrics['store_name']} no sistema Pedido Feito 2.0. "
            ."Estado das integrações: {$contextJson}. "
            .'Sempre consulte as ferramentas reais (tools) disponíveis antes de responder números de vendas, CMV, cozinha KDS, motoboys, inativos, carrinhos ou catálogo — nunca invente valores. '
            .'Para criar promoções/combos, cupons com disparo, posts, rascunhos Meta Ads ou alternar Alta Demanda, utilize exclusivamente as ferramentas propose_* para que o gestor aprove em 1 clique. '
            .'Se faltar conexão Meta ou Google Meu Negócio necessária para o pedido do usuário, explique de forma amigável que ele pode conectar em 1 clique pelo botão abaixo. '
            .'Responda em português brasileiro claro, prático e objetivo.';

        $toolDecls = $this->tools()->getToolDeclarationsForAgent($agentId, false);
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
            $toolsLabel = $toolsCalled !== []
                ? 'Consultou ferramentas reais: '.implode(', ', $toolsCalled)
                : "Resposta via {$res['provider']} ({$agentName})";

            $metadata = array_filter([
                'provider' => $res['provider'],
                'model_used' => $res['model'],
                'tools_called' => $toolsCalled !== [] ? $toolsCalled : null,
                'pending_action' => $collector['pending_action'] ?? null,
                'missing_integration' => $collector['missing_integration'] ?? null,
            ], fn ($v) => $v !== null);

            return [
                'content' => $res['text'],
                'action_taken' => $toolsLabel,
                'metadata' => $metadata !== [] ? $metadata : null,
            ];
        }

        return null;
    }

    /**
     * Generates B2B SaaS Growth answers backed by live client/lead/ads/posts metrics when inside Pedido Feito HQ.
     *
     * @return array{content: string, action_taken: ?string, metadata?: array<string, mixed>}
     */
    private function generateHqAgentResponse(string $agentId, string $input, array $history = []): array
    {
        $inputLower = mb_strtolower($input);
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
        $baseUrl = rtrim((string) config('app.url', 'https://www.pedidofeito.tech'), '/');

        // Use external LLM in B2B HQ mode if configured for HQ
        $hqContext = [
            'workspace' => 'Pedido Feito HQ (Operação Comercial SaaS)',
            'mrr_brl' => $mrr,
            'active_clients' => $activeClients,
            'trial_clients' => $trialClients,
            'overdue_clients' => $overdueClients,
            'month_received_brl' => $monthReceived,
            'total_leads' => $totalLeads,
            'open_leads' => $openLeads,
            'google_places_leads' => $placesLeads,
            'social_posts' => $postsCount,
            'ad_campaigns' => $adsCount,
            'omnichannel_conversations' => $convsCount,
        ];
        $llmReply = $this->trySpecialistHqLlmReply($agentId, $input, $settings, $hqContext, $history);
        if ($llmReply !== null) {
            return $llmReply;
        }

        switch ($agentId) {
            case 'bia':
                if (str_contains($inputLower, 'recalcular') || str_contains($inputLower, 'meta')) {
                    $run = $this->autonomousService->executeAgent('fred', 'chat');

                    return ['content' => $run->result_summary, 'action_taken' => 'Recalculou metas reais de MRR e leads do SaaS HQ.'];
                }

                return [
                    'content' => 'Painel executivo do Pedido Feito HQ: MRR ativo de R$ '.number_format($mrr, 2, ',', '.')." em {$activeClients} cliente(s) pago(s), {$trialClients} loja(s) em Trial 15 dias e {$openLeads} lead(s) B2B no funil ({$placesLeads} via Google Places).",
                    'action_taken' => 'Consultou MRR, trials e funil comercial B2B reais.',
                ];

            case 'theo':
                if (str_contains($inputLower, 'subir') || str_contains($inputLower, 'criar') || str_contains($inputLower, 'sincronizar')) {
                    $run = $this->autonomousService->executeAgent('anderson', 'chat');

                    return ['content' => $run->result_summary, 'action_taken' => 'Sincronizou campanha Meta Ads SaaS HQ.'];
                }

                return [
                    'content' => "Tráfego Pago do Pedido Feito HQ: {$adsCount} campanha(s) apontando para {$baseUrl}/planos. Use a aba Marketing → Tráfego Pago ou peça para eu subir/sincronizar uma campanha Meta Ads para donos de restaurantes.",
                    'action_taken' => 'Consultou campanhas Meta Ads do workspace HQ.',
                ];

            case 'lucas':
                if (str_contains($inputLower, 'gerar') || str_contains($inputLower, 'gere') || str_contains($inputLower, 'pack') || str_contains($inputLower, 'criar')) {
                    $run = $this->autonomousService->executeAgent('kleber', 'chat');

                    return ['content' => $run->result_summary, 'action_taken' => 'Gerou e agendou pack de posts SaaS (IG, FB, TikTok e Google).'];
                }

                return [
                    'content' => "Calendário Social do Pedido Feito HQ possui {$postsCount} post(s) para Instagram, Facebook, TikTok e Google Meu Negócio. Sugestão de gancho: 'Como sair dos 27% de taxa dos apps com Plano Único R$ 120–300 e 15 dias grátis em pedidofeito.tech/planos'.",
                    'action_taken' => 'Consultou calendário social do HQ.',
                ];

            case 'enzo':
                return [
                    'content' => "Script rápido de abordagem B2B (WhatsApp/Instagram): 'Olá! Vi o trabalho do seu restaurante e queria te mostrar como ter Cardápio Próprio 0% comissão + PDV + KDS + 11 IAs pagando de R$ 120 a R$ 300/mês (teto fixo). Quer testar 15 dias grátis agora em {$baseUrl}/planos?'",
                    'action_taken' => 'Gerou script comercial B2B do Pedido Feito 2.0.',
                ];

            case 'clara':
                return [
                    'content' => "Saúde da carteira SaaS: {$activeClients} cliente(s) ativo(s), {$trialClients} em Trial 15 dias e {$overdueClients} conta(s) em atraso/bloqueio. Veja detalhes e liberações em Clientes & Faturas (/saas-admin).",
                    'action_taken' => 'Auditou status de assinaturas dos clientes SaaS.',
                ];

            case 'maya':
                return [
                    'content' => "Central Comercial HQ (WhatsApp, Instagram, Facebook & TikTok): {$convsCount} conversa(s) abertas no inbox e {$totalLeads} TrialLead(s) registrados. Cada lead qualificado pode ser convertido em Trial 15 dias em 1 clique.",
                    'action_taken' => 'Consultou conversas omnichannel B2B e leads do HQ.',
                ];

            case 'otavio':
                $expiring = $clients->where('subscription_status', 'trial')
                    ->filter(fn (SaasTenant $t) => $t->trial_ends_at && $t->trial_ends_at->lte(now()->addDays(5)))
                    ->count();

                return [
                    'content' => "Onboarding & Conversão de Trials: {$trialClients} loja(s) em teste de 15 dias atualmente, com {$expiring} vencendo nos próximos 5 dias.",
                    'action_taken' => 'Verificou vencimentos de contas Trial 15 dias.',
                ];

            case 'lorena':
                if (str_contains($inputLower, 'disparar') || str_contains($inputLower, 'executar')) {
                    $run = $this->autonomousService->executeAgent('marta', 'chat');

                    return ['content' => $run->result_summary, 'action_taken' => 'Executou cadência WhatsApp sobre TrialLeads do HQ.'];
                }

                return [
                    'content' => "Funil de Prospecção HQ: {$totalLeads} lead(s) totais ({$openLeads} aguardando conversão e {$placesLeads} capturados no Google Places). Use Marketing → Busca Google Places para captar novas pizzarias/hamburguerias e disparar no WhatsApp.",
                    'action_taken' => 'Consultou base real de TrialLeads e origem Google Places.',
                ];

            case 'rafael':
                return [
                    'content' => "Comparativo comercial Pedido Feito vs. Marketplaces: em R$ 20.000/mês de vendas, apps com 27% levam R$ 5.400/mês. No Plano Único do Pedido Feito 2.0 (teto de R$ 300/mês), a economia bruta chega a R$ 5.100/mês desde o 1º mês ({$baseUrl}/calcule-seu-cmv).",
                    'action_taken' => 'Calculou pitch de economia B2B.',
                ];

            case 'davi':
                return [
                    'content' => 'Financeiro SaaS HQ: MRR ativo de R$ '.number_format($mrr, 2, ',', '.').' | Recebido no mês: R$ '.number_format($monthReceived, 2, ',', '.')." | Faturas vencidas em aberto: {$overdueInvoices}.",
                    'action_taken' => 'Consultou MRR e faturas reais do SaaS.',
                ];

            case 'samuel':
            default:
                $run = $this->autonomousService->executeAgent('wilson', 'chat');

                return [
                    'content' => $run->result_summary." | Webhook Coexy exclusivo do HQ: {$baseUrl}/api/webhooks/coexy/pedido-feito-hq",
                    'action_taken' => 'Executou diagnóstico completo das credenciais do Pedido Feito HQ.',
                ];
        }
    }

    private function trySpecialistHqLlmReply(string $agentId, string $input, StoreSetting $settings, array $hqContext, array $history = []): ?array
    {
        $rosterItem = collect($this->getAgentsRoster())->firstWhere('id', $agentId);
        $agentName = $rosterItem['name'] ?? ucfirst($agentId);
        $agentRole = $rosterItem['role'] ?? 'Especialista Growth SaaS';
        $contextJson = json_encode($hqContext, JSON_UNESCAPED_UNICODE);

        $systemPrompt = "Você é {$agentName} ({$agentRole}) operando no workspace interno Pedido Feito HQ (Pixirica Tecnologias), focado 100% em marketing, prospecção B2B de restaurantes/pizzarias, social media, tráfego pago e vendas do SaaS Pedido Feito 2.0. "
            ."Métricas reais do SaaS agora: {$contextJson}. Responda em português de forma prática, acionável e fiel aos números fornecidos.";

        $toolDecls = $this->tools()->getToolDeclarationsForAgent($agentId, true);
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

            return [
                'content' => $res['text'],
                'action_taken' => "Análise Growth SaaS via {$res['provider']} ({$agentName}).",
                'metadata' => array_filter([
                    'provider' => $res['provider'],
                    'model_used' => $res['model'],
                    'tools_called' => $toolsCalled !== [] ? $toolsCalled : null,
                    'missing_integration' => $collector['missing_integration'] ?? null,
                ], fn ($v) => $v !== null),
            ];
        }

        return null;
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

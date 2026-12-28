<?php

namespace App\Services;

use App\Models\AbandonedCart;
use App\Models\AdCampaign;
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
use Illuminate\Support\Str;

class AiAgentToolRegistry
{
    public function __construct(
        private readonly WhatsAppDispatchService $dispatchService,
    ) {}

    /**
     * Returns provider-neutral tool declarations available to the requested agent.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getToolDeclarationsForAgent(string $agentId, bool $isHq = false): array
    {
        if ($isHq) {
            return [
                $this->schema('get_saas_hq_metrics', 'Consulta KPIs em tempo real do SaaS Pedido Feito HQ: MRR ativo, clientes pagantes, trials de 15 dias, inadimplentes, leads B2B (Google Places/WhatsApp), recebimentos do mês e campanhas.'),
                $this->schema('get_integrations_status', 'Verifica quais integrações do workspace atual estão conectadas ou faltando (Mercado Pago, Meta IG/FB/Ads, Google Meu Negócio, Google Maps e WhatsApp).'),
                $this->schema(
                    'handoff_to_specialist',
                    'Redireciona o gestor para outro especialista do time quando o pedido pertence à área de outro agente.',
                    [
                        'target_agent_id' => [
                            'type' => 'string',
                            'enum' => ['bia', 'theo', 'lucas', 'enzo', 'clara', 'maya', 'otavio', 'lorena', 'rafael', 'davi', 'samuel'],
                            'description' => 'ID do especialista correto para atender o pedido.',
                        ],
                        'reason' => ['type' => 'string', 'description' => 'Motivo curto (1 frase) do redirecionamento.'],
                        'suggested_message' => ['type' => 'string', 'description' => 'Mensagem pronta para enviar ao colega.'],
                    ],
                    ['target_agent_id', 'reason']
                ),
            ];
        }

        $readTools = [
            'get_sales_summary' => $this->schema(
                'get_sales_summary',
                'Consulta faturamento real, quantidade de pedidos, ticket médio, descontos de cupom, cashback usado e métodos de pagamento da loja.',
                [
                    'period' => [
                        'type' => 'string',
                        'enum' => ['today', 'week', 'month', '30d'],
                        'description' => 'Período desejado: today, week, month ou 30d.',
                    ],
                ]
            ),
            'get_cmv_and_expenses' => $this->schema(
                'get_cmv_and_expenses',
                'Consulta despesas lançadas, status do caixa aberto/fechado, receita paga e CMV apurado no período.',
                [
                    'period' => [
                        'type' => 'string',
                        'enum' => ['today', 'week', 'month', '30d'],
                        'description' => 'Período desejado: today, week, month ou 30d.',
                    ],
                ]
            ),
            'get_kitchen_kds_status' => $this->schema(
                'get_kitchen_kds_status',
                'Consulta fila ao vivo da cozinha (KDS): pedidos pendentes, em preparo, prontos, atrasados (>30 min) e status de Alta Demanda.'
            ),
            'get_delivery_and_couriers_status' => $this->schema(
                'get_delivery_and_couriers_status',
                'Consulta motoboys ativos, entregas em rota, taxa média de entrega e ranking de bairros atendidos.'
            ),
            'get_inactive_customers' => $this->schema(
                'get_inactive_customers',
                'Consulta clientes sumidos/inativos há X dias ou mais, total de clientes e saldo disponível de cashback.',
                [
                    'days' => [
                        'type' => 'integer',
                        'description' => 'Quantidade mínima de dias sem pedir (padrão: 15).',
                    ],
                ]
            ),
            'get_abandoned_carts' => $this->schema(
                'get_abandoned_carts',
                'Consulta carrinhos abandonados recentes, valor potencial de recuperação e quantos já foram recuperados.',
                [
                    'days' => [
                        'type' => 'integer',
                        'description' => 'Janela em dias (padrão: 7).',
                    ],
                ]
            ),
            'get_catalog_insights' => $this->schema(
                'get_catalog_insights',
                'Consulta resumo do cardápio real: produtos ativos, sabores de pizza, promoções ativas e itens sem foto ou descrição.'
            ),
            'get_integrations_status' => $this->schema(
                'get_integrations_status',
                'Verifica em tempo real se Mercado Pago, Meta (Instagram/Facebook/Ads/Pixel), Google Meu Negócio, Google Maps, WhatsApp (Bridge/Coexy) e Impressoras estão conectados.'
            ),
            'get_whatsapp_attendance_overview' => $this->schema(
                'get_whatsapp_attendance_overview',
                'Consulta o panorama real do atendimento WhatsApp & Omnichannel: conversas recentes, clientes com opt-in para disparos, carrinhos abandonados/recuperados, bloqueados, saudação da IA e status da conexão.'
            ),
            'handoff_to_specialist' => $this->schema(
                'handoff_to_specialist',
                'Redireciona o gestor com botão 1-clique para o especialista correto do time quando o assunto pedido NÃO pertence à sua área.',
                [
                    'target_agent_id' => [
                        'type' => 'string',
                        'enum' => ['bia', 'theo', 'lucas', 'enzo', 'clara', 'maya', 'otavio', 'lorena', 'rafael', 'davi', 'samuel'],
                        'description' => 'ID do especialista certo (bia, theo, lucas, enzo, clara, maya, otavio, lorena, rafael, davi ou samuel).',
                    ],
                    'reason' => ['type' => 'string', 'description' => 'Motivo curto em 1 linha explicando por que esse colega cuida disso.'],
                    'suggested_message' => ['type' => 'string', 'description' => 'Mensagem pronta que será levada para o chat do colega.'],
                ],
                ['target_agent_id', 'reason']
            ),
        ];

        $proposalTools = [
            'propose_whatsapp_broadcast' => $this->schema(
                'propose_whatsapp_broadcast',
                'Prepara um disparo de aviso ou promoção no WhatsApp (ex.: loja aberta, pizza do dia, oferta relâmpago) para aprovação em 1 clique do gestor.',
                [
                    'title' => ['type' => 'string', 'description' => 'Título curto da campanha (ex.: Aviso Pizzaria Aberta + Pizza do Dia R$ 70).'],
                    'audience_filter' => [
                        'type' => 'string',
                        'enum' => ['all', 'inactive_15d', 'inactive_30d', 'high_value'],
                        'description' => 'Público: all (todos os clientes com opt-in), inactive_15d, inactive_30d ou high_value (VIPs).',
                    ],
                    'message_template' => ['type' => 'string', 'description' => 'Texto pronto do WhatsApp usando {nome}, {loja} e {link_cardapio}.'],
                ],
                ['title', 'message_template']
            ),
            'propose_update_whatsapp_greeting' => $this->schema(
                'propose_update_whatsapp_greeting',
                'Prepara a atualização da mensagem de saudação automática da Maya no WhatsApp para aprovação em 1 clique.',
                [
                    'greeting' => ['type' => 'string', 'description' => 'Novo texto de saudação para o cliente no WhatsApp.'],
                ],
                ['greeting']
            ),
            'propose_create_promo_or_combo' => $this->schema(
                'propose_create_promo_or_combo',
                'Prepara a criação de um combo ou produto promocional no cardápio (fica pendente para aprovação em 1 clique do gestor).',
                [
                    'combo_name' => ['type' => 'string', 'description' => 'Nome do combo ou oferta promocional.'],
                    'regular_price' => ['type' => 'number', 'description' => 'Preço original (de) em reais.'],
                    'promotional_price' => ['type' => 'number', 'description' => 'Preço promocional (por) em reais.'],
                    'description' => ['type' => 'string', 'description' => 'Descrição atrativa do combo para o cardápio.'],
                ],
                ['combo_name', 'regular_price', 'promotional_price']
            ),
            'propose_adjust_menu_prices' => $this->schema(
                'propose_adjust_menu_prices',
                'Prepara reajuste real de preços no cardápio (sabores de pizza e/ou produtos) em lote por faixa de preço, categoria ou itens específicos, gerando botão de aprovação em 1 clique.',
                [
                    'target' => [
                        'type' => 'string',
                        'enum' => ['pizza_flavors', 'products', 'both'],
                        'description' => 'Onde aplicar: pizza_flavors (sabores de pizza), products (produtos/bebidas/bordas/combos) ou both (ambos).',
                    ],
                    'operation' => [
                        'type' => 'string',
                        'enum' => ['add_amount', 'percent', 'set_price'],
                        'description' => 'Tipo de reajuste: add_amount (somar/subtrair R$, ex: 10 ou -5), percent (percentual, ex: 10 para +10% ou -10 para -10%), ou set_price (definir preço fixo em R$).',
                    ],
                    'value' => [
                        'type' => 'number',
                        'description' => 'Valor numérico do reajuste (ex: 10 para +R$ 10,00 ou +10%, -5 para desconto de R$ 5,00, ou 89.90 para preço fixo).',
                    ],
                    'min_price' => [
                        'type' => 'number',
                        'description' => 'Filtro opcional de preço mínimo atual em R$ (inclusive). Ex: 75 para itens a partir de R$ 75,00.',
                    ],
                    'max_price' => [
                        'type' => 'number',
                        'description' => 'Filtro opcional de preço máximo atual em R$ (inclusive). Ex: 85 para itens até R$ 85,00.',
                    ],
                    'flavor_category' => [
                        'type' => 'string',
                        'enum' => ['all', 'salgada', 'doce'],
                        'description' => 'Filtro opcional para sabores de pizza: all, salgada ou doce.',
                    ],
                    'category' => [
                        'type' => 'string',
                        'description' => 'Filtro opcional de categoria de produto (ex: Bebidas, Bordas, Combos).',
                    ],
                    'item_names' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => 'Filtro opcional com nomes ou palavras-chave de sabores/produtos específicos (ex: ["Calabresa", "Mussarela"]).',
                    ],
                ],
                ['target', 'operation', 'value']
            ),
            'propose_toggle_menu_items' => $this->schema(
                'propose_toggle_menu_items',
                'Prepara pausar (desativar) ou reativar sabores de pizza ou produtos específicos no cardápio digital, gerando aprovação em 1 clique.',
                [
                    'target' => [
                        'type' => 'string',
                        'enum' => ['pizza_flavors', 'products', 'both'],
                        'description' => 'Onde aplicar: pizza_flavors, products ou both.',
                    ],
                    'active' => [
                        'type' => 'boolean',
                        'description' => 'false para pausar/ocultar do cardápio digital, true para reativar.',
                    ],
                    'item_names' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => 'Nomes ou palavras-chave dos itens a pausar/reativar (ex: ["Camarão", "Siri"]).',
                    ],
                ],
                ['target', 'active', 'item_names']
            ),
            'propose_coupon_and_dispatch' => $this->schema(
                'propose_coupon_and_dispatch',
                'Prepara um cupom real e uma campanha segmentada no WhatsApp para aprovação em 1 clique do gestor.',
                [
                    'coupon_code' => ['type' => 'string', 'description' => 'Código do cupom em maiúsculas (ex: VOLTA15).'],
                    'discount_type' => ['type' => 'string', 'enum' => ['percentage', 'fixed'], 'description' => 'Tipo: percentage ou fixed.'],
                    'discount_value' => ['type' => 'number', 'description' => 'Valor numérico do desconto (% ou R$).'],
                    'min_order_amount' => ['type' => 'number', 'description' => 'Pedido mínimo em R$.'],
                    'audience_filter' => ['type' => 'string', 'enum' => ['inactive_15d', 'inactive_30d', 'vip', 'all'], 'description' => 'Público-alvo da campanha.'],
                    'message_template' => ['type' => 'string', 'description' => 'Texto da mensagem de WhatsApp usando {nome}, {loja}, {cupom}, {desconto}.'],
                ],
                ['coupon_code', 'discount_value']
            ),
            'propose_social_post' => $this->schema(
                'propose_social_post',
                'Prepara uma publicação para Instagram, Facebook ou Google Meu Negócio com legenda pronta para aprovação em 1 clique.',
                [
                    'platform' => ['type' => 'string', 'enum' => ['instagram', 'facebook', 'google_business'], 'description' => 'Rede social alvo.'],
                    'post_type' => ['type' => 'string', 'enum' => ['feed', 'reels', 'story', 'google_update'], 'description' => 'Formato do post.'],
                    'title' => ['type' => 'string', 'description' => 'Título interno da publicação.'],
                    'caption' => ['type' => 'string', 'description' => 'Legenda persuasiva para o cliente.'],
                    'hashtags' => ['type' => 'string', 'description' => 'Hashtags relevantes separadas por espaço.'],
                ],
                ['platform', 'title', 'caption']
            ),
            'propose_meta_ad_draft' => $this->schema(
                'propose_meta_ad_draft',
                'Prepara rascunho de campanha de tráfego pago Meta Ads com orçamento e raio local para aprovação em 1 clique.',
                [
                    'campaign_name' => ['type' => 'string', 'description' => 'Nome da campanha de tráfego pago.'],
                    'daily_budget' => ['type' => 'number', 'description' => 'Orçamento diário sugerido em reais (mínimo 5).'],
                    'radius_km' => ['type' => 'integer', 'description' => 'Raio de alcance em km ao redor da loja.'],
                    'target_audience' => ['type' => 'string', 'description' => 'Descrição resumida do público local.'],
                ],
                ['campaign_name', 'daily_budget']
            ),
            'propose_toggle_high_demand' => $this->schema(
                'propose_toggle_high_demand',
                'Prepara ativação ou desativação do Modo Alta Demanda no cardápio e KDS para aprovação em 1 clique.',
                [
                    'active' => ['type' => 'boolean', 'description' => 'true para ativar Alta Demanda, false para normalizar.'],
                    'extra_minutes' => ['type' => 'integer', 'description' => 'Minutos extras no prazo de entrega (5 a 120).'],
                ],
                ['active']
            ),
            'propose_toggle_preorder' => $this->schema(
                'propose_toggle_preorder',
                'Ativa ou desativa a Pré-reserva com loja fechada (permite ou bloqueia agendamentos identificados pelo WhatsApp fora do horário).',
                [
                    'active' => ['type' => 'boolean', 'description' => 'true para ativar Pré-reserva, false para desativar.'],
                ],
                ['active']
            ),
        ];

        $agentToolMap = [
            'bia' => ['get_sales_summary', 'get_cmv_and_expenses', 'get_kitchen_kds_status', 'get_catalog_insights', 'get_integrations_status', 'propose_toggle_preorder', 'handoff_to_specialist'],
            'theo' => ['get_sales_summary', 'get_catalog_insights', 'get_integrations_status', 'propose_meta_ad_draft', 'handoff_to_specialist'],
            'lucas' => ['get_catalog_insights', 'get_sales_summary', 'get_integrations_status', 'propose_social_post', 'handoff_to_specialist'],
            'enzo' => ['get_catalog_insights', 'get_sales_summary', 'get_cmv_and_expenses', 'propose_adjust_menu_prices', 'propose_toggle_menu_items', 'propose_create_promo_or_combo', 'handoff_to_specialist'],
            'clara' => ['get_kitchen_kds_status', 'get_delivery_and_couriers_status', 'propose_toggle_high_demand', 'propose_toggle_preorder', 'handoff_to_specialist'],
            'maya' => ['get_whatsapp_attendance_overview', 'get_abandoned_carts', 'get_integrations_status', 'propose_whatsapp_broadcast', 'propose_update_whatsapp_greeting', 'propose_toggle_preorder', 'handoff_to_specialist'],
            'otavio' => ['get_delivery_and_couriers_status', 'get_kitchen_kds_status', 'get_integrations_status', 'handoff_to_specialist'],
            'lorena' => ['get_inactive_customers', 'get_abandoned_carts', 'get_sales_summary', 'get_integrations_status', 'propose_coupon_and_dispatch', 'propose_whatsapp_broadcast', 'handoff_to_specialist'],
            'rafael' => ['get_sales_summary', 'get_catalog_insights', 'propose_coupon_and_dispatch', 'handoff_to_specialist'],
            'davi' => ['get_cmv_and_expenses', 'get_sales_summary', 'get_catalog_insights', 'handoff_to_specialist'],
            'samuel' => ['get_integrations_status', 'get_kitchen_kds_status', 'handoff_to_specialist'],
        ];

        $allowed = $agentToolMap[$agentId] ?? array_keys($readTools);
        $declarations = [];

        foreach ($allowed as $toolName) {
            if (isset($readTools[$toolName])) {
                $declarations[] = $readTools[$toolName];
            } elseif (isset($proposalTools[$toolName])) {
                $declarations[] = $proposalTools[$toolName];
            }
        }

        return $declarations;
    }

    /**
     * Executes a single tool call strictly within the active tenant context.
     *
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $collector
     * @return array<string, mixed>
     */
    public function executeToolCall(
        string $name,
        array $args,
        string $agentId,
        StoreSetting $settings,
        array &$collector = []
    ): array {
        $collector['tools_called'][] = $name;

        return match ($name) {
            'get_saas_hq_metrics' => $this->toolSaasHqMetrics(),
            'get_sales_summary' => $this->toolSalesSummary((string) ($args['period'] ?? 'week')),
            'get_cmv_and_expenses' => $this->toolCmvAndExpenses((string) ($args['period'] ?? '30d'), $settings),
            'get_kitchen_kds_status' => $this->toolKitchenKdsStatus($settings),
            'get_delivery_and_couriers_status' => $this->toolDeliveryAndCouriersStatus(),
            'get_inactive_customers' => $this->toolInactiveCustomers((int) ($args['days'] ?? 15)),
            'get_abandoned_carts' => $this->toolAbandonedCarts((int) ($args['days'] ?? 7)),
            'get_catalog_insights' => $this->toolCatalogInsights(),
            'get_integrations_status' => $this->toolIntegrationsStatus($settings, $collector),
            'get_whatsapp_attendance_overview' => $this->toolWhatsAppAttendanceOverview($settings),
            'handoff_to_specialist' => $this->toolHandoffToSpecialist($args, $agentId, $collector),
            'propose_whatsapp_broadcast' => $this->proposeWhatsappBroadcast($args, $agentId, $settings, $collector),
            'propose_update_whatsapp_greeting' => $this->proposeUpdateWhatsappGreeting($args, $agentId, $collector),
            'propose_create_promo_or_combo' => $this->proposePromoOrCombo($args, $agentId, $collector),
            'propose_adjust_menu_prices' => $this->proposeAdjustMenuPrices($args, $agentId, $collector),
            'propose_toggle_menu_items' => $this->proposeToggleMenuItems($args, $agentId, $collector),
            'propose_coupon_and_dispatch' => $this->proposeCouponAndDispatch($args, $agentId, $settings, $collector),
            'propose_social_post' => $this->proposeSocialPost($args, $agentId, $settings, $collector),
            'propose_meta_ad_draft' => $this->proposeMetaAdDraft($args, $agentId, $settings, $collector),
            'propose_toggle_high_demand' => $this->proposeToggleHighDemand($args, $agentId, $settings, $collector),
            'propose_toggle_preorder' => $this->proposeTogglePreorder($args, $agentId, $settings, $collector),
            default => ['ok' => false, 'error' => "Ferramenta '{$name}' desconhecida."],
        };
    }

    /**
     * Evaluates integration connectivity for the active tenant and exposes 1-click OAuth links.
     *
     * @return array<string, mixed>
     */
    public function resolveIntegrationsStatus(?StoreSetting $settings = null): array
    {
        $settings ??= StoreSetting::current();
        $coexy = $this->dispatchService->resolveCoexyCredentials($settings);
        $mpConnected = trim((string) ($settings->mercadopago_access_token ?: config('services.mercadopago.access_token', ''))) !== '';
        $metaConnected = trim((string) ($settings->meta_access_token ?: config('services.meta.access_token', ''))) !== '';
        $metaAdAccountReady = $metaConnected && trim((string) ($settings->meta_ad_account_id ?: config('services.meta.ad_account_id', ''))) !== '';
        $googleBusinessConnected = trim((string) ($settings->google_oauth_refresh_token ?: config('services.google_business.refresh_token', ''))) !== ''
            || trim((string) ($settings->google_business_agent_token ?: config('services.google_business.agent_token', ''))) !== '';
        $googleMapsReady = trim((string) ($settings->google_maps_api_key ?: config('services.google_maps.api_key', ''))) !== '';
        $bridgeConnected = false;
        if ($this->dispatchService->isBridgeConfigured()) {
            try {
                $bridgeConnected = (bool) ($this->dispatchService->getBridgeStatus()['connected'] ?? false);
            } catch (\Throwable) {
                $bridgeConnected = false;
            }
        }
        $whatsappConnected = $coexy !== null
            || $bridgeConnected
            || trim((string) ($settings->whatsapp_gateway_url ?? '')) !== '';
        $printersCount = Printer::count();

        $missing = [];
        if (! $mpConnected) {
            $missing[] = [
                'provider' => 'mercadopago',
                'label' => 'Conectar Mercado Pago em 1 clique',
                'connect_url' => '/oauth/mercadopago/redirect',
                'settings_url' => '/settings?tab=conexoes',
            ];
        }
        if (! $metaConnected) {
            $missing[] = [
                'provider' => 'meta',
                'label' => 'Conectar Instagram/Facebook/Meta Ads em 1 clique',
                'connect_url' => '/oauth/meta/redirect',
                'settings_url' => '/settings?tab=conexoes',
            ];
        }
        if (! $googleBusinessConnected) {
            $missing[] = [
                'provider' => 'google_business',
                'label' => 'Conectar Google Meu Negócio em 1 clique',
                'connect_url' => '/oauth/google_business/redirect',
                'settings_url' => '/settings?tab=conexoes',
            ];
        }

        return [
            'mercadopago_connected' => $mpConnected,
            'meta_connected' => $metaConnected,
            'meta_ads_ready' => $metaAdAccountReady,
            'google_business_connected' => $googleBusinessConnected,
            'google_maps_ready' => $googleMapsReady,
            'whatsapp_connected' => $whatsappConnected,
            'printers_count' => $printersCount,
            'missing_oauth' => $missing,
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     * @param  array<int, string>  $required
     * @return array<string, mixed>
     */
    private function schema(string $name, string $description, array $properties = [], array $required = []): array
    {
        return [
            'name' => $name,
            'description' => $description,
            'parameters' => [
                'type' => 'object',
                'properties' => $properties !== [] ? $properties : ['_' => ['type' => 'string', 'description' => 'Opcional, ignorado.']],
                'required' => $required,
            ],
        ];
    }

    private function resolvePeriodStart(string $period): \Carbon\Carbon
    {
        return match ($period) {
            'today' => now()->startOfDay(),
            'week' => now()->startOfWeek(),
            'month' => now()->startOfMonth(),
            default => now()->subDays(30),
        };
    }

    private function toolSalesSummary(string $period): array
    {
        $start = $this->resolvePeriodStart($period);
        $orders = Order::where('created_at', '>=', $start)
            ->whereNotIn('status', [Order::STATUS_CANCELLED, Order::STATUS_REJECTED]);

        $count = (clone $orders)->count();
        $revenue = ((float) (clone $orders)->sum('total_amount')) / 100;
        $paidRevenue = ((float) (clone $orders)->whereNotNull('paid_at')->sum('total_amount')) / 100;
        $discounts = ((float) (clone $orders)->sum('discount_amount')) / 100;
        $cashbackUsed = ((float) (clone $orders)->sum('cashback_used')) / 100;
        $ticket = $count > 0 ? round($revenue / $count, 2) : 0.0;

        $byType = (clone $orders)
            ->selectRaw('type, COUNT(*) as qty, SUM(total_amount) as total_cents')
            ->groupBy('type')
            ->get()
            ->mapWithKeys(fn ($row) => [
                (string) $row->type => [
                    'orders' => (int) $row->qty,
                    'revenue_brl' => round(((float) $row->total_cents) / 100, 2),
                ],
            ])->toArray();

        $settings = StoreSetting::current();

        return [
            'period' => $period,
            'orders_count' => $count,
            'revenue_brl' => round($revenue, 2),
            'paid_revenue_brl' => round($paidRevenue, 2),
            'average_ticket_brl' => $ticket,
            'discounts_brl' => round($discounts, 2),
            'cashback_redeemed_brl' => round($cashbackUsed, 2),
            'daily_revenue_goal_brl' => (float) ($settings->daily_revenue_goal ?? 0),
            'daily_orders_goal' => (int) ($settings->daily_orders_goal ?? 0),
            'by_channel_type' => $byType,
        ];
    }

    private function toolCmvAndExpenses(string $period, StoreSetting $settings): array
    {
        $start = $this->resolvePeriodStart($period);
        $expenses = ((float) Expense::where('expense_date', '>=', $start->toDateString())->sum('amount')) / 100;
        $paidRevenue = ((float) Order::whereNotNull('paid_at')->where('created_at', '>=', $start)->sum('total_amount')) / 100;

        $cmvTotal = max(
            0.0,
            (float) ($settings->cmv_initial_stock ?? 0)
            + (float) ($settings->cmv_purchases ?? 0)
            - (float) ($settings->cmv_final_stock ?? 0)
        );
        $cmvPct = $paidRevenue > 0 ? round(($cmvTotal / $paidRevenue) * 100, 1) : 0.0;

        $openRegister = CashRegister::where('status', 'open')->latest()->first();
        $cmvSvc = app(CmvRecipeService::class);
        $catalogCmv = $cmvSvc->getCatalogSummary();
        $consumption30d = $cmvSvc->getTheoreticalConsumption(30);

        return [
            'period' => $period,
            'paid_revenue_brl' => round($paidRevenue, 2),
            'expenses_brl' => round($expenses, 2),
            'estimated_net_after_expenses_brl' => round($paidRevenue - $expenses, 2),
            'cmv_total_brl' => round($cmvTotal, 2),
            'cmv_percent' => $cmvPct,
            'technical_sheet_configured_items' => $catalogCmv['configured_items_count'] ?? 0,
            'technical_sheet_average_cmv_percent' => $catalogCmv['average_cmv_percent'] ?? 0.0,
            'technical_sheet_unit_warnings' => $catalogCmv['incompatible_items_count'] ?? 0,
            'theoretical_consumption_30d_cost_brl' => $consumption30d['total_estimated_cost_brl'] ?? 0.0,
            'top_consumed_ingredients_30d' => array_slice($consumption30d['items'] ?? [], 0, 5),
            'cash_register_open' => (bool) $openRegister,
            'cash_register_opening_balance_brl' => $openRegister ? (float) $openRegister->opening_balance : 0.0,
        ];
    }

    private function toolKitchenKdsStatus(StoreSetting $settings): array
    {
        $activeStatuses = [
            Order::STATUS_PENDING,
            Order::STATUS_ACCEPTED,
            Order::STATUS_PREPARING,
            Order::STATUS_READY,
        ];

        $activeOrders = Order::whereIn('status', $activeStatuses)->get(['id', 'status', 'created_at', 'accepted_at', 'ready_at']);

        $lateCutoff = now()->subMinutes(30);
        $delayedCount = $activeOrders
            ->whereIn('status', [Order::STATUS_PENDING, Order::STATUS_ACCEPTED, Order::STATUS_PREPARING])
            ->filter(fn (Order $o) => $o->created_at && $o->created_at->lte($lateCutoff))
            ->count();

        $avgPrepMinutes = 0;
        $readyToday = Order::whereDate('created_at', today())
            ->whereNotNull('ready_at')
            ->get(['created_at', 'ready_at']);

        if ($readyToday->isNotEmpty()) {
            $avgPrepMinutes = (int) round(
                $readyToday->avg(fn (Order $o) => max(1, $o->created_at->diffInMinutes($o->ready_at)))
            );
        }

        $preordersCount = Order::whereIn('status', $activeStatuses)
            ->whereNotNull('scheduled_for')
            ->count();

        return [
            'pending_count' => $activeOrders->where('status', Order::STATUS_PENDING)->count(),
            'accepted_count' => $activeOrders->where('status', Order::STATUS_ACCEPTED)->count(),
            'preparing_count' => $activeOrders->where('status', Order::STATUS_PREPARING)->count(),
            'ready_count' => $activeOrders->where('status', Order::STATUS_READY)->count(),
            'scheduled_preorders_count' => $preordersCount,
            'delayed_over_30m_count' => $delayedCount,
            'avg_prep_minutes_today' => $avgPrepMinutes,
            'high_demand_active' => (bool) ($settings->high_demand_active ?? false),
            'high_demand_extra_minutes' => (int) ($settings->high_demand_extra_minutes ?? 20),
            'allow_preorder_when_closed' => (bool) ($settings->allow_preorder_when_closed ?? false),
        ];
    }

    private function toolDeliveryAndCouriersStatus(): array
    {
        $activeCouriers = Courier::where('is_active', true)->count();
        $inRoute = Order::where('type', 'delivery')
            ->whereIn('status', [Order::STATUS_READY, Order::STATUS_DISPATCHED])
            ->count();

        $topNeighborhoods = Order::where('type', 'delivery')
            ->where('orders.created_at', '>=', now()->subDays(30))
            ->leftJoin('neighborhoods', 'orders.neighborhood_id', '=', 'neighborhoods.id')
            ->selectRaw("COALESCE(neighborhoods.name, orders.custom_neighborhood, 'Sem bairro') as bairro, COUNT(*) as total")
            ->groupBy('bairro')
            ->orderByDesc('total')
            ->limit(5)
            ->get()
            ->map(fn ($r) => ['neighborhood' => $r->bairro, 'orders' => (int) $r->total])
            ->all();

        $avgDeliveryFee = ((float) Order::where('type', 'delivery')
            ->where('created_at', '>=', now()->subDays(30))
            ->avg('delivery_fee')) / 100;

        return [
            'active_couriers_count' => $activeCouriers,
            'orders_ready_or_in_route' => $inRoute,
            'avg_delivery_fee_30d_brl' => round($avgDeliveryFee, 2),
            'top_neighborhoods_30d' => $topNeighborhoods,
        ];
    }

    private function toolInactiveCustomers(int $days): array
    {
        $days = max(1, min(365, $days));
        $cutoff = now()->subDays($days);

        $totalCustomers = Customer::count();
        $inactiveCount = Customer::where(function ($q) use ($cutoff) {
            $q->where('last_order_at', '<=', $cutoff)->orWhereNull('last_order_at');
        })->count();

        $vipsCount = Customer::where('total_orders', '>=', 5)->count();
        $cashbackBalance = (float) Customer::sum('cashback_balance');

        $sampleNames = Customer::where(function ($q) use ($cutoff) {
            $q->where('last_order_at', '<=', $cutoff)->orWhereNull('last_order_at');
        })
            ->orderByDesc('total_spent')
            ->limit(5)
            ->get(['name', 'phone', 'total_orders'])
            ->map(fn (Customer $c) => ['name' => $c->name, 'total_orders' => (int) ($c->total_orders ?? 0)])
            ->all();

        return [
            'days_threshold' => $days,
            'total_customers' => $totalCustomers,
            'inactive_customers_count' => $inactiveCount,
            'vip_customers_count' => $vipsCount,
            'total_cashback_balance_brl' => round($cashbackBalance, 2),
            'top_inactive_sample' => $sampleNames,
        ];
    }

    private function toolAbandonedCarts(int $days): array
    {
        $days = max(1, min(90, $days));
        $since = now()->subDays($days);

        $abandoned = AbandonedCart::where('created_at', '>=', $since)->where('status', 'abandoned');
        $recovered = AbandonedCart::where('created_at', '>=', $since)->where('status', 'recovered');

        return [
            'days' => $days,
            'abandoned_count' => (clone $abandoned)->count(),
            'abandoned_potential_brl' => round((float) (clone $abandoned)->sum('total_amount'), 2),
            'recovered_count' => (clone $recovered)->count(),
            'recovered_value_brl' => round((float) (clone $recovered)->sum('total_amount'), 2),
        ];
    }

    private function toolCatalogInsights(): array
    {
        $products = Product::where('is_active_delivery', true)->get(['id', 'name', 'category', 'price', 'promotional_price', 'image', 'description']);
        $missingMedia = $products->filter(fn (Product $p) => empty($p->image) || empty(trim((string) $p->description)))->count();
        $activePromos = $products->filter(fn (Product $p) => $p->promotional_price !== null && (float) $p->promotional_price > 0)->count();

        $flavors = PizzaFlavor::where('is_active_delivery', true)->orderBy('base_price')->orderBy('name')->get(['id', 'name', 'flavor_category', 'base_price', 'image']);
        $flavorsMissingPhoto = $flavors->filter(fn (PizzaFlavor $f) => empty($f->image))->count();

        $flavorsByPrice = $flavors
            ->groupBy(fn (PizzaFlavor $f) => number_format((float) $f->base_price, 2, '.', ''))
            ->map(fn ($group, $price) => [
                'price_brl' => (float) $price,
                'count' => $group->count(),
                'sample_names' => $group->pluck('name')->take(6)->values()->all(),
            ])
            ->values()
            ->all();

        $topProducts = $products->sortByDesc('price')->take(8)->map(fn (Product $p) => [
            'name' => $p->name,
            'category' => $p->category,
            'price_brl' => (float) $p->price,
            'promotional_price_brl' => $p->promotional_price !== null ? (float) $p->promotional_price : null,
        ])->values()->all();

        return [
            'active_products_count' => $products->count(),
            'active_pizza_flavors_count' => $flavors->count(),
            'pizza_flavors_missing_photo' => $flavorsMissingPhoto,
            'pizza_flavors_by_price' => $flavorsByPrice,
            'active_promotions_count' => $activePromos,
            'products_missing_photo_or_desc' => $missingMedia,
            'product_categories' => $products->pluck('category')->filter()->unique()->values()->all(),
            'highlighted_products' => $topProducts,
        ];
    }

    private function toolIntegrationsStatus(StoreSetting $settings, array &$collector): array
    {
        $status = $this->resolveIntegrationsStatus($settings);
        if (! empty($status['missing_oauth']) && empty($collector['missing_integration'])) {
            $collector['missing_integration'] = $status['missing_oauth'][0];
        }

        return $status;
    }

    private function toolSaasHqMetrics(): array
    {
        $clients = SaasTenant::clientTenants()->get();
        $mrr = round((float) $clients->where('subscription_status', 'active')->sum('monthly_fee'), 2);
        $monthReceived = round((float) SaasInvoice::where('status', 'paid')->where('paid_at', '>=', now()->startOfMonth())->sum('amount'), 2);

        return [
            'mrr_brl' => $mrr,
            'active_clients' => $clients->where('subscription_status', 'active')->count(),
            'trial_clients' => $clients->where('subscription_status', 'trial')->count(),
            'overdue_or_blocked_clients' => $clients->filter(fn (SaasTenant $t) => $t->isOverdue() || $t->isBlockedByBilling())->count(),
            'month_received_brl' => $monthReceived,
            'overdue_invoices_count' => SaasInvoice::where('status', 'overdue')->count(),
            'total_leads' => TrialLead::count(),
            'open_leads' => TrialLead::whereNull('converted_tenant_id')->count(),
            'google_places_leads' => TrialLead::where('source', 'google_places')->count(),
            'social_posts_count' => SocialPost::count(),
            'ad_campaigns_count' => AdCampaign::count(),
            'omnichannel_conversations' => AiConversation::count(),
        ];
    }

    private function toolWhatsAppAttendanceOverview(StoreSetting $settings): array
    {
        $integrations = $this->resolveIntegrationsStatus($settings);
        $totalConversations = AiConversation::count();
        $todayConversations = AiConversation::whereDate('last_message_at', today())->count();
        $optInCustomers = Customer::where('allow_marketing_dispatch', true)->whereNotNull('phone')->where('phone', '!=', '')->count();
        $totalCustomers = Customer::whereNotNull('phone')->where('phone', '!=', '')->count();
        $blockedCount = BlockedContact::count();
        $pendingCarts = AbandonedCart::whereIn('status', ['abandoned', 'pending'])->count();
        $recoveredCarts = AbandonedCart::where('status', 'recovered')->count();

        $recent = AiConversation::orderByDesc('last_message_at')
            ->limit(5)
            ->get(['customer_name', 'customer_phone', 'channel', 'status', 'last_message_at'])
            ->map(fn (AiConversation $c) => [
                'name' => $c->customer_name ?: 'Cliente',
                'channel' => $c->channel ?: 'whatsapp',
                'status' => $c->status ?: 'active',
                'last_activity' => $c->last_message_at?->diffForHumans() ?? 'recente',
            ])
            ->values()
            ->all();

        $availability = app(StoreAvailabilityService::class)->evaluate($settings);

        return [
            'whatsapp_connected' => (bool) $integrations['whatsapp_connected'],
            'store_is_open' => (bool) ($settings->is_open ?? true),
            'allow_preorder_when_closed' => (bool) ($settings->allow_preorder_when_closed ?? false),
            'next_opening_phrase' => $availability['next_opening']['natural_phrase'] ?? null,
            'ai_bot_enabled' => (bool) ($settings->whatsapp_ai_enabled ?? true),
            'current_greeting' => $settings->whatsapp_ai_greeting ?: 'Padrão com link do cardápio digital',
            'conversations_total' => $totalConversations,
            'conversations_today' => $todayConversations,
            'customers_total_with_phone' => $totalCustomers,
            'customers_opt_in_broadcast' => $optInCustomers,
            'abandoned_carts_pending' => $pendingCarts,
            'abandoned_carts_recovered' => $recoveredCarts,
            'blocked_contacts' => $blockedCount,
            'recent_conversations' => $recent,
        ];
    }

    private function toolHandoffToSpecialist(array $args, string $currentAgentId, array &$collector): array
    {
        $specialists = [
            'bia' => ['name' => 'Bia', 'role' => 'Gerente Estratégica'],
            'theo' => ['name' => 'Theo', 'role' => 'Gestor de Tráfego'],
            'lucas' => ['name' => 'Lucas', 'role' => 'Social Media'],
            'enzo' => ['name' => 'Enzo', 'role' => 'Engenheiro de Cardápio'],
            'clara' => ['name' => 'Clara', 'role' => 'Gerente de Operações'],
            'maya' => ['name' => 'Maya', 'role' => 'Atendente de WhatsApp'],
            'otavio' => ['name' => 'Otávio', 'role' => 'Gerente de Logística'],
            'lorena' => ['name' => 'Lorena', 'role' => 'Gestora de Clientes e CRM'],
            'rafael' => ['name' => 'Rafael', 'role' => 'Gestor de Marketplace'],
            'davi' => ['name' => 'Davi', 'role' => 'Gestor Financeiro'],
            'samuel' => ['name' => 'Samuel', 'role' => 'Suporte Especialista'],
        ];

        $targetId = strtolower(trim((string) ($args['target_agent_id'] ?? 'bia')));
        if (! isset($specialists[$targetId]) || $targetId === $currentAgentId) {
            return ['ok' => false, 'error' => 'Especialista alvo inválido.'];
        }

        $target = $specialists[$targetId];
        $reason = Str::limit(trim((string) ($args['reason'] ?? "Esse assunto é especialidade de {$target['name']}.")), 180);
        $suggestedMessage = Str::limit(trim((string) ($args['suggested_message'] ?? '')), 500);

        $collector['handoff'] = [
            'agent_id' => $targetId,
            'name' => $target['name'],
            'role' => $target['role'],
            'avatar_url' => "/images/agents/{$targetId}.png",
            'reason' => $reason,
            'suggested_message' => $suggestedMessage,
        ];

        return [
            'ok' => true,
            'handoff_ready' => true,
            'target_agent' => $target['name'],
            'target_role' => $target['role'],
            'instruction_for_model' => "Explique em 1 frase curta que {$target['name']} ({$target['role']}) é quem resolve isso e convide o gestor a clicar no botão abaixo para continuar com ele(a).",
        ];
    }

    private function proposeWhatsappBroadcast(array $args, string $agentId, StoreSetting $settings, array &$collector): array
    {
        $title = Str::limit(trim((string) ($args['title'] ?? 'Aviso Promocional WhatsApp')), 120);
        $audience = in_array($args['audience_filter'] ?? 'all', ['all', 'inactive_15d', 'inactive_30d', 'high_value'], true)
            ? (string) $args['audience_filter']
            : 'all';
        $template = trim((string) ($args['message_template'] ?? 'Olá {nome}! A {loja} já está aberta 🍕 Peça agora pelo cardápio: {link_cardapio}'));

        $integrations = $this->resolveIntegrationsStatus($settings);
        $waConnected = (bool) $integrations['whatsapp_connected'];
        if (! $waConnected) {
            $collector['missing_integration'] = [
                'provider' => 'whatsapp',
                'label' => 'Conectar WhatsApp para disparo automático',
                'connect_url' => '/settings?tab=conexoes',
                'settings_url' => '/settings?tab=conexoes',
            ];
        }

        $audienceQuery = Customer::whereNotNull('phone')->where('phone', '!=', '');
        match ($audience) {
            'inactive_15d' => $audienceQuery->where(function ($q) {
                $q->where('last_order_at', '<=', now()->subDays(15))->orWhereNull('last_order_at');
            }),
            'inactive_30d' => $audienceQuery->where(function ($q) {
                $q->where('last_order_at', '<=', now()->subDays(30))->orWhereNull('last_order_at');
            }),
            'high_value' => $audienceQuery->where(function ($q) {
                $q->where('orders_count', '>=', 3)->orWhere('total_spent', '>=', 15000);
            }),
            default => null,
        };
        $eligibleCount = $audienceQuery->count();

        $audienceLabels = [
            'all' => 'Todos os clientes cadastrados',
            'inactive_15d' => 'Inativos há +15 dias',
            'inactive_30d' => 'Inativos há +30 dias',
            'high_value' => 'Clientes VIP',
        ];

        $previewText = Str::limit($template, 180);

        return $this->registerPendingAction(
            agentId: $agentId,
            actionType: 'send_whatsapp_broadcast',
            title: "Disparar WhatsApp: {$title}",
            summary: "{$audienceLabels[$audience]} (~{$eligibleCount} contato(s)) · Mensagem: \"{$previewText}\"",
            payload: [
                'title' => $title,
                'audience_filter' => $audience,
                'message_template' => $template,
                'eligible_count' => $eligibleCount,
            ],
            collector: $collector,
        );
    }

    private function proposeUpdateWhatsappGreeting(array $args, string $agentId, array &$collector): array
    {
        $greeting = Str::limit(trim((string) ($args['greeting'] ?? '')), 500);
        if ($greeting === '') {
            return ['ok' => false, 'error' => 'Informe o novo texto da saudação.'];
        }

        return $this->registerPendingAction(
            agentId: $agentId,
            actionType: 'update_whatsapp_greeting',
            title: 'Atualizar saudação da Maya no WhatsApp',
            summary: Str::limit($greeting, 160),
            payload: ['greeting' => $greeting],
            collector: $collector,
        );
    }

    private function proposePromoOrCombo(array $args, string $agentId, array &$collector): array
    {
        $name = Str::limit(trim((string) ($args['combo_name'] ?? 'Combo Especial do Chef')), 120);
        $regular = max(1.0, (float) ($args['regular_price'] ?? 69.90));
        $promo = max(1.0, min($regular, (float) ($args['promotional_price'] ?? round($regular * 0.85, 2))));
        $desc = trim((string) ($args['description'] ?? "Combo promocional criado com {$agentId}: {$name}."));

        return $this->registerPendingAction(
            agentId: $agentId,
            actionType: 'create_promo_or_combo',
            title: "Criar combo no cardápio: {$name}",
            summary: sprintf('De R$ %.2f por R$ %.2f no cardápio digital e PDV.', $regular, $promo),
            payload: [
                'combo_name' => $name,
                'regular_price' => round($regular, 2),
                'promotional_price' => round($promo, 2),
                'description' => $desc,
            ],
            collector: $collector,
        );
    }

    private function proposeAdjustMenuPrices(array $args, string $agentId, array &$collector): array
    {
        $rawTarget = (string) ($args['target'] ?? 'pizza_flavors');
        $target = in_array($rawTarget, ['pizza_flavors', 'products', 'both'], true)
            ? $rawTarget
            : 'pizza_flavors';
        $rawOp = (string) ($args['operation'] ?? 'add_amount');
        $operation = in_array($rawOp, ['add_amount', 'percent', 'set_price'], true)
            ? $rawOp
            : 'add_amount';
        $value = (float) ($args['value'] ?? 0);
        if ($operation !== 'set_price' && abs($value) < 0.01) {
            return ['ok' => false, 'error' => 'Informe um valor de reajuste diferente de zero.'];
        }
        if ($operation === 'set_price' && $value < 1.0) {
            return ['ok' => false, 'error' => 'O preço fixo deve ser de pelo menos R$ 1,00.'];
        }

        $minPrice = isset($args['min_price']) && $args['min_price'] !== '' ? (float) $args['min_price'] : null;
        $maxPrice = isset($args['max_price']) && $args['max_price'] !== '' ? (float) $args['max_price'] : null;
        $rawFlavorCategory = (string) ($args['flavor_category'] ?? 'all');
        $flavorCategory = in_array($rawFlavorCategory, ['all', 'salgada', 'doce'], true)
            ? $rawFlavorCategory
            : 'all';
        $productCategory = isset($args['category']) ? trim((string) $args['category']) : '';
        $itemNames = array_values(array_filter(array_map(
            fn ($v) => mb_strtolower(trim((string) $v)),
            is_array($args['item_names'] ?? null) ? $args['item_names'] : []
        )));

        $computeNewPrice = static function (float $current) use ($operation, $value): float {
            $next = match ($operation) {
                'add_amount' => $current + $value,
                'percent' => $current * (1 + ($value / 100)),
                'set_price' => $value,
            };

            return round(max(1.0, $next), 2);
        };

        $matchesName = static function (string $name) use ($itemNames): bool {
            if ($itemNames === []) {
                return true;
            }
            $haystack = Str::ascii(mb_strtolower($name));
            foreach ($itemNames as $needle) {
                $cleanNeedle = Str::ascii($needle);
                if ($cleanNeedle !== '' && str_contains($haystack, $cleanNeedle)) {
                    return true;
                }
            }

            return false;
        };

        $matchedFlavorIds = [];
        $matchedProductIds = [];
        $previewLines = [];

        if (in_array($target, ['pizza_flavors', 'both'], true)) {
            $flavors = PizzaFlavor::query()
                ->when($flavorCategory !== 'all', fn ($q) => $q->where('flavor_category', $flavorCategory))
                ->orderBy('base_price')
                ->orderBy('name')
                ->get(['id', 'name', 'base_price', 'flavor_category']);

            foreach ($flavors as $flavor) {
                $curr = (float) $flavor->base_price;
                if ($minPrice !== null && $curr + 0.001 < $minPrice) {
                    continue;
                }
                if ($maxPrice !== null && $curr - 0.001 > $maxPrice) {
                    continue;
                }
                if (! $matchesName($flavor->name)) {
                    continue;
                }
                $newPrice = $computeNewPrice($curr);
                $matchedFlavorIds[] = $flavor->id;
                if (count($previewLines) < 5) {
                    $previewLines[] = sprintf('%s: R$ %s → R$ %s', $flavor->name, number_format($curr, 2, ',', '.'), number_format($newPrice, 2, ',', '.'));
                }
            }
        }

        if (in_array($target, ['products', 'both'], true)) {
            $products = Product::query()
                ->when($productCategory !== '', fn ($q) => $q->where('category', 'like', "%{$productCategory}%"))
                ->orderBy('price')
                ->orderBy('name')
                ->get(['id', 'name', 'price', 'category']);

            foreach ($products as $product) {
                $curr = (float) $product->price;
                if ($minPrice !== null && $curr + 0.001 < $minPrice) {
                    continue;
                }
                if ($maxPrice !== null && $curr - 0.001 > $maxPrice) {
                    continue;
                }
                if (! $matchesName($product->name)) {
                    continue;
                }
                $newPrice = $computeNewPrice($curr);
                $matchedProductIds[] = $product->id;
                if (count($previewLines) < 5) {
                    $previewLines[] = sprintf('%s: R$ %s → R$ %s', $product->name, number_format($curr, 2, ',', '.'), number_format($newPrice, 2, ',', '.'));
                }
            }
        }

        $totalMatched = count($matchedFlavorIds) + count($matchedProductIds);
        if ($totalMatched === 0) {
            return [
                'ok' => false,
                'error' => 'Nenhum sabor de pizza ou produto encontrado com esses critérios de preço/filtro.',
                'matched_count' => 0,
            ];
        }

        $opLabel = match ($operation) {
            'add_amount' => ($value >= 0 ? '+R$ ' : '-R$ ').number_format(abs($value), 2, ',', '.'),
            'percent' => ($value >= 0 ? '+' : '').number_format($value, 1, ',', '.').'%',
            'set_price' => 'definir para R$ '.number_format($value, 2, ',', '.'),
        };

        $rangeLabel = '';
        if ($minPrice !== null && $maxPrice !== null) {
            $rangeLabel = ' (faixa R$ '.number_format($minPrice, 2, ',', '.').' a R$ '.number_format($maxPrice, 2, ',', '.').')';
        } elseif ($minPrice !== null) {
            $rangeLabel = ' (a partir de R$ '.number_format($minPrice, 2, ',', '.').')';
        } elseif ($maxPrice !== null) {
            $rangeLabel = ' (até R$ '.number_format($maxPrice, 2, ',', '.').')';
        }

        $parts = [];
        if (count($matchedFlavorIds) > 0) {
            $parts[] = count($matchedFlavorIds).' sabor(es) de pizza';
        }
        if (count($matchedProductIds) > 0) {
            $parts[] = count($matchedProductIds).' produto(s)';
        }

        $title = "Reajustar preços ({$opLabel}) em ".implode(' e ', $parts).$rangeLabel;
        $summary = 'Ex.: '.implode(' · ', $previewLines).($totalMatched > count($previewLines) ? ' · +'.($totalMatched - count($previewLines)).' item(ns)' : '');

        $res = $this->registerPendingAction(
            agentId: $agentId,
            actionType: 'adjust_menu_prices',
            title: Str::limit($title, 180),
            summary: Str::limit($summary, 280),
            payload: [
                'target' => $target,
                'operation' => $operation,
                'value' => round($value, 2),
                'min_price' => $minPrice,
                'max_price' => $maxPrice,
                'flavor_category' => $flavorCategory,
                'category' => $productCategory !== '' ? $productCategory : null,
                'flavor_ids' => $matchedFlavorIds,
                'product_ids' => $matchedProductIds,
                'matched_count' => $totalMatched,
                'preview' => $previewLines,
            ],
            collector: $collector,
        );

        $res['matched_count'] = $totalMatched;
        $res['matched_flavors_count'] = count($matchedFlavorIds);
        $res['matched_products_count'] = count($matchedProductIds);
        $res['preview'] = $previewLines;

        return $res;
    }

    private function proposeToggleMenuItems(array $args, string $agentId, array &$collector): array
    {
        $rawTarget = (string) ($args['target'] ?? 'both');
        $target = in_array($rawTarget, ['pizza_flavors', 'products', 'both'], true)
            ? $rawTarget
            : 'both';
        $active = (bool) ($args['active'] ?? false);
        $itemNames = array_values(array_filter(array_map(
            fn ($v) => mb_strtolower(trim((string) $v)),
            is_array($args['item_names'] ?? null) ? $args['item_names'] : []
        )));

        if ($itemNames === []) {
            return ['ok' => false, 'error' => 'Informe pelo menos um nome de sabor ou produto para pausar/ativar.'];
        }

        $matchesName = static function (string $name) use ($itemNames): bool {
            $haystack = Str::ascii(mb_strtolower($name));
            foreach ($itemNames as $needle) {
                $cleanNeedle = Str::ascii($needle);
                if ($cleanNeedle !== '' && str_contains($haystack, $cleanNeedle)) {
                    return true;
                }
            }

            return false;
        };

        $flavorIds = [];
        $productIds = [];
        $matchedNames = [];

        if (in_array($target, ['pizza_flavors', 'both'], true)) {
            foreach (PizzaFlavor::orderBy('name')->get(['id', 'name']) as $f) {
                if ($matchesName($f->name)) {
                    $flavorIds[] = $f->id;
                    $matchedNames[] = $f->name;
                }
            }
        }
        if (in_array($target, ['products', 'both'], true)) {
            foreach (Product::orderBy('name')->get(['id', 'name']) as $p) {
                if ($matchesName($p->name)) {
                    $productIds[] = $p->id;
                    $matchedNames[] = $p->name;
                }
            }
        }

        $total = count($flavorIds) + count($productIds);
        if ($total === 0) {
            return ['ok' => false, 'error' => 'Nenhum sabor ou produto encontrado com os nomes informados.'];
        }

        $verb = $active ? 'Reativar' : 'Pausar';

        return $this->registerPendingAction(
            agentId: $agentId,
            actionType: 'toggle_menu_items',
            title: "{$verb} {$total} item(ns) no cardápio digital",
            summary: implode(', ', array_slice($matchedNames, 0, 8)).($total > 8 ? ' e mais '.($total - 8) : ''),
            payload: [
                'active' => $active,
                'flavor_ids' => $flavorIds,
                'product_ids' => $productIds,
                'matched_names' => $matchedNames,
            ],
            collector: $collector,
        );
    }

    private function proposeCouponAndDispatch(array $args, string $agentId, StoreSetting $settings, array &$collector): array
    {
        $code = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) ($args['coupon_code'] ?? 'VOLTA10')) ?: 'VOLTA10');
        $discountType = ($args['discount_type'] ?? 'percentage') === 'fixed' ? 'fixed' : 'percentage';
        $discountValue = max(1.0, (float) ($args['discount_value'] ?? 10));
        $minOrder = max(0.0, (float) ($args['min_order_amount'] ?? 35));
        $audience = (string) ($args['audience_filter'] ?? 'inactive_15d');
        $template = trim((string) ($args['message_template'] ?? 'Olá {nome}! Sentimos sua falta na {loja}. Use o cupom {cupom} para ganhar {desconto} no seu pedido hoje!'));

        $coexy = $this->dispatchService->resolveCoexyCredentials($settings);
        $waConnected = $coexy !== null || ! empty($settings->whatsapp_gateway_url);
        if (! $waConnected) {
            $collector['missing_integration'] = [
                'provider' => 'whatsapp',
                'label' => 'Conectar WhatsApp para disparo automático',
                'connect_url' => '/settings?tab=conexoes',
                'settings_url' => '/settings?tab=conexoes',
            ];
        }

        $discountLabel = $discountType === 'percentage' ? "{$discountValue}% OFF" : 'R$ '.number_format($discountValue, 2, ',', '.').' OFF';

        return $this->registerPendingAction(
            agentId: $agentId,
            actionType: 'create_coupon_and_dispatch',
            title: "Criar cupom {$code} ({$discountLabel}) e disparar WhatsApp",
            summary: "Público: {$audience} · Pedido mínimo R$ ".number_format($minOrder, 2, ',', '.').($waConnected ? '' : ' (WhatsApp gateway desconectado — será gerado link/campanha pronta)'),
            payload: [
                'coupon_code' => $code,
                'discount_type' => $discountType,
                'discount_value' => $discountValue,
                'min_order_amount' => $minOrder,
                'audience_filter' => $audience,
                'message_template' => $template,
            ],
            collector: $collector,
        );
    }

    private function proposeSocialPost(array $args, string $agentId, StoreSetting $settings, array &$collector): array
    {
        $platform = in_array($args['platform'] ?? 'instagram', ['instagram', 'facebook', 'google_business'], true)
            ? (string) $args['platform']
            : 'instagram';
        $postType = in_array($args['post_type'] ?? 'feed', ['feed', 'reels', 'story', 'google_update'], true)
            ? (string) $args['post_type']
            : ($platform === 'google_business' ? 'google_update' : 'feed');
        $title = Str::limit(trim((string) ($args['title'] ?? 'Post do Cardápio Pedido Feito')), 140);
        $caption = trim((string) ($args['caption'] ?? 'Peça direto pelo nosso cardápio digital e ganhe vantagens exclusivas!'));
        $hashtags = trim((string) ($args['hashtags'] ?? '#delivery #pedidofeito'));

        $status = $this->resolveIntegrationsStatus($settings);
        if ($platform === 'google_business' && ! $status['google_business_connected']) {
            $collector['missing_integration'] = [
                'provider' => 'google_business',
                'label' => 'Conectar Google Meu Negócio em 1 clique',
                'connect_url' => '/oauth/google_business/redirect',
                'settings_url' => '/settings?tab=conexoes',
            ];
        } elseif (in_array($platform, ['instagram', 'facebook'], true) && ! $status['meta_connected']) {
            $collector['missing_integration'] = [
                'provider' => 'meta',
                'label' => 'Conectar Instagram/Facebook em 1 clique',
                'connect_url' => '/oauth/meta/redirect',
                'settings_url' => '/settings?tab=conexoes',
            ];
        }

        return $this->registerPendingAction(
            agentId: $agentId,
            actionType: 'create_social_post',
            title: "Agendar post ({$platform}): {$title}",
            summary: Str::limit($caption, 140),
            payload: [
                'platform' => $platform,
                'post_type' => $postType,
                'title' => $title,
                'caption' => $caption,
                'hashtags' => $hashtags,
            ],
            collector: $collector,
        );
    }

    private function proposeMetaAdDraft(array $args, string $agentId, StoreSetting $settings, array &$collector): array
    {
        $name = Str::limit(trim((string) ($args['campaign_name'] ?? 'Campanha Delivery Local')), 100);
        $budget = max(5.0, (float) ($args['daily_budget'] ?? 20.0));
        $radius = max(1, min(50, (int) ($args['radius_km'] ?? ($settings->meta_ads_radius_km ?: 5))));
        $audience = trim((string) ($args['target_audience'] ?? "Raio de {$radius}km da loja · 18-55 anos"));

        $status = $this->resolveIntegrationsStatus($settings);
        if (! $status['meta_connected'] || ! $status['meta_ads_ready']) {
            $collector['missing_integration'] = [
                'provider' => 'meta',
                'label' => 'Conectar Meta Ads em 1 clique',
                'connect_url' => '/oauth/meta/redirect',
                'settings_url' => '/settings?tab=conexoes',
            ];
        }

        return $this->registerPendingAction(
            agentId: $agentId,
            actionType: 'create_meta_ad_draft',
            title: "Criar rascunho Meta Ads: {$name}",
            summary: sprintf('Orçamento R$ %.2f/dia · Raio %dkm (%s)', $budget, $radius, $audience),
            payload: [
                'campaign_name' => $name,
                'daily_budget' => round($budget, 2),
                'radius_km' => $radius,
                'target_audience' => $audience,
            ],
            collector: $collector,
        );
    }

    private function proposeToggleHighDemand(array $args, string $agentId, StoreSetting $settings, array &$collector): array
    {
        $active = (bool) ($args['active'] ?? ! (bool) $settings->high_demand_active);
        $extraMinutes = max(5, min(120, (int) ($args['extra_minutes'] ?? ($settings->high_demand_extra_minutes ?: 20))));

        return $this->registerPendingAction(
            agentId: $agentId,
            actionType: 'toggle_high_demand',
            title: $active ? "Ativar Modo Alta Demanda (+{$extraMinutes} min)" : 'Desativar Modo Alta Demanda',
            summary: $active
                ? "Soma +{$extraMinutes} minutos ao tempo estimado de entrega e avisa clientes no cardápio."
                : 'Restaura o tempo padrão de entrega no cardápio digital.',
            payload: [
                'active' => $active,
                'extra_minutes' => $extraMinutes,
            ],
            collector: $collector,
        );
    }

    private function proposeTogglePreorder(array $args, string $agentId, StoreSetting $settings, array &$collector): array
    {
        $active = (bool) ($args['active'] ?? ! (bool) ($settings->allow_preorder_when_closed ?? false));

        return $this->registerPendingAction(
            agentId: $agentId,
            actionType: 'toggle_preorder',
            title: $active ? 'Ativar Pré-reserva com loja fechada' : 'Desativar Pré-reserva com loja fechada',
            summary: $active
                ? 'Permite que clientes fora do horário pré-reservem pedidos no WhatsApp com nome, celular e horário válido.'
                : 'Desliga pré-reservas fora do horário; a Maya apenas acolhe e convida para a próxima abertura.',
            payload: ['active' => $active],
            collector: $collector,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $collector
     * @return array<string, mixed>
     */
    private function registerPendingAction(
        string $agentId,
        string $actionType,
        string $title,
        string $summary,
        array $payload,
        array &$collector
    ): array {
        $action = AiPendingAction::create([
            'saas_tenant_id' => app(TenantContext::class)->id(),
            'agent_id' => $agentId,
            'action_type' => $actionType,
            'title' => $title,
            'summary' => $summary,
            'payload' => $payload,
            'status' => 'pending',
        ]);

        $collector['pending_action'] = [
            'id' => $action->id,
            'action_type' => $action->action_type,
            'title' => $action->title,
            'summary' => $action->summary,
            'status' => $action->status,
            'payload' => $action->payload,
        ];

        return [
            'pending_approval' => true,
            'pending_action_id' => $action->id,
            'title' => $action->title,
            'summary' => $action->summary,
            'instruction_for_model' => 'A ação NÃO foi executada ainda. Explique a proposta ao gestor e peça que ele clique no botão "Aprovar e Executar" abaixo.',
        ];
    }
}

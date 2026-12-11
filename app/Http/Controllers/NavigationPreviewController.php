<?php

namespace App\Http\Controllers;

use App\Application\Printing\PrintQueueService;
use App\Models\AbandonedCart;
use App\Models\AdCampaign;
use App\Models\AiConversation;
use App\Models\BlockedContact;
use App\Models\CashRegister;
use App\Models\ComplementGroup;
use App\Models\Coupon;
use App\Models\Courier;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Ingredient;
use App\Models\MarketingCampaign;
use App\Models\MenuBanner;
use App\Models\Neighborhood;
use App\Models\Order;
use App\Models\OrderReview;
use App\Models\PizzaFlavor;
use App\Models\PizzaSize;
use App\Models\Product;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\TrialLead;
use App\Models\User;
use App\Services\SaasHqWorkspaceService;
use App\Services\WhatsAppBridgeService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class NavigationPreviewController extends Controller
{
    private const ALLOWED_SECTIONS = [
        'attendance',
        'financial',
        'menuEditor',
        'reports',
        'marketing',
        'admin',
    ];

    public function show(Request $request, string $section): JsonResponse
    {
        if (! in_array($section, self::ALLOWED_SECTIONS, true)) {
            return response()->json(['message' => 'Seção inválida.'], 404);
        }

        $user = $request->user();
        $tenantCtx = app(TenantContext::class);
        $activeTenant = $tenantCtx->tenant();
        $isSuperAdmin = $user && (bool) ($user->is_super_admin ?? false);
        $isImpersonating = $isSuperAdmin && $request->hasSession() && $request->session()->has('impersonated_tenant_id') && $activeTenant;
        $isHqMode = $isSuperAdmin
            && ! $isImpersonating
            && ($activeTenant === null || app(SaasHqWorkspaceService::class)->isHqTenant($activeTenant));

        $cacheKey = $tenantCtx->cacheKey('nav_preview_'.($isHqMode ? 'hq' : 'store').'_'.$section);

        $payload = Cache::remember($cacheKey, now()->addSeconds(25), function () use ($section, $isHqMode): array {
            $settings = StoreSetting::first();

            return match ($section) {
                'attendance' => $this->buildAttendancePreview($settings, $isHqMode),
                'financial' => $this->buildFinancialPreview(),
                'menuEditor' => $this->buildMenuEditorPreview(),
                'reports' => $this->buildReportsPreview(),
                'marketing' => $this->buildMarketingPreview($settings, $isHqMode),
                'admin' => $this->buildAdminPreview($settings, $isHqMode),
            };
        });

        return response()->json($payload);
    }

    private function buildAttendancePreview(?StoreSetting $settings, bool $isHqMode): array
    {
        $waConnected = $this->checkWhatsAppConnected($settings);
        $metaConnected = ! empty($settings?->meta_access_token);
        $aiEnabled = (bool) ($settings?->whatsapp_ai_enabled ?? true);
        $agentName = $settings?->whatsapp_ai_agent_name ?: 'Maya';

        $conversationsToday = Schema::hasTable('ai_conversations')
            ? AiConversation::whereDate('last_message_at', today())->count()
            : 0;
        $totalConversations = Schema::hasTable('ai_conversations')
            ? AiConversation::count()
            : 0;
        $pendingCarts = Schema::hasTable('abandoned_carts')
            ? AbandonedCart::whereIn('status', ['abandoned', 'pending'])->count()
            : 0;
        $optInCount = Schema::hasTable('customers')
            ? Customer::where('allow_marketing_dispatch', true)->count()
            : 0;
        $blockedCount = Schema::hasTable('blocked_contacts')
            ? BlockedContact::count()
            : 0;

        $channelsConnected = ($waConnected ? 1 : 0) + ($metaConnected ? 1 : 0);

        $recentRows = [];
        if (Schema::hasTable('ai_conversations')) {
            $recentRows = AiConversation::orderByDesc('last_message_at')
                ->limit(3)
                ->get(['customer_name', 'customer_phone', 'channel', 'status', 'last_message_at'])
                ->map(fn (AiConversation $c) => [
                    'primary' => $c->customer_name ?: ($c->customer_phone ?: 'Cliente'),
                    'secondary' => strtoupper((string) ($c->channel ?: 'whatsapp')).' • '.($c->last_message_at?->diffForHumans() ?? 'recente'),
                    'tag' => match ((string) $c->status) {
                        'order_closed' => 'Pedido fechado',
                        'human_takeover' => 'Humano',
                        default => 'IA ativa',
                    },
                    'tone' => match ((string) $c->status) {
                        'order_closed' => 'emerald',
                        'human_takeover' => 'amber',
                        default => 'purple',
                    },
                ])
                ->all();
        }

        if ($isHqMode) {
            return [
                'section' => 'attendance',
                'status_pill' => [
                    'label' => $waConnected ? 'WhatsApp HQ Online' : 'WhatsApp Desconectado',
                    'tone' => $waConnected ? 'emerald' : 'amber',
                ],
                'kpis' => [
                    ['label' => 'Conversas Hoje', 'value' => (string) $conversationsToday, 'tone' => 'purple', 'icon' => 'forum'],
                    ['label' => 'Total Conversas', 'value' => (string) $totalConversations, 'tone' => 'slate', 'icon' => 'chat'],
                    ['label' => 'Canais Ativos', 'value' => "{$channelsConnected}/2", 'tone' => $channelsConnected > 0 ? 'emerald' : 'amber', 'icon' => 'hub'],
                    ['label' => 'Status IA', 'value' => $aiEnabled ? 'Ativa' : 'Pausada', 'tone' => $aiEnabled ? 'emerald' : 'amber', 'icon' => 'smart_toy'],
                ],
                'items' => [
                    '/ai-agents?tab=whatsapp' => [
                        'badge' => "{$conversationsToday} hoje",
                        'tone' => 'purple',
                    ],
                    '/ai-agents?tab=social' => [
                        'badge' => $metaConnected ? 'Meta ativa' : 'Conectar Meta',
                        'tone' => $metaConnected ? 'emerald' : 'amber',
                    ],
                    '/attendance?tab=configuracoes' => [
                        'badge' => $aiEnabled ? "IA {$agentName} ON" : 'IA Pausada',
                        'tone' => $aiEnabled ? 'emerald' : 'slate',
                    ],
                    '/attendance?tab=conexoes' => [
                        'badge' => $waConnected ? 'Online' : 'Offline',
                        'tone' => $waConnected ? 'emerald' : 'amber',
                    ],
                ],
                'highlight' => [
                    'title' => 'Últimas conversas da IA',
                    'empty' => 'Nenhuma conversa recente registrada.',
                    'rows' => $recentRows,
                ],
            ];
        }

        return [
            'section' => 'attendance',
            'status_pill' => [
                'label' => $waConnected
                    ? ($aiEnabled ? "IA {$agentName} Online" : 'WhatsApp Online (IA pausada)')
                    : 'WhatsApp Offline',
                'tone' => $waConnected && $aiEnabled ? 'emerald' : 'amber',
            ],
            'kpis' => [
                ['label' => 'Conversas Hoje', 'value' => (string) $conversationsToday, 'tone' => 'emerald', 'icon' => 'chat'],
                ['label' => 'Carrinhos Pendentes', 'value' => (string) $pendingCarts, 'tone' => $pendingCarts > 0 ? 'amber' : 'slate', 'icon' => 'shopping_cart_checkout'],
                ['label' => 'Contatos Opt-in', 'value' => (string) $optInCount, 'tone' => 'purple', 'icon' => 'contacts'],
                ['label' => 'Bloqueados', 'value' => (string) $blockedCount, 'tone' => $blockedCount > 0 ? 'rose' : 'slate', 'icon' => 'block'],
            ],
            'items' => [
                '/attendance?tab=configuracoes' => [
                    'badge' => $aiEnabled ? "{$agentName} ativa" : 'Pausada',
                    'tone' => $aiEnabled ? 'emerald' : 'slate',
                ],
                '/attendance?tab=conexoes' => [
                    'badge' => $waConnected ? 'WhatsApp ON' : 'Desconectado',
                    'tone' => $waConnected ? 'emerald' : 'amber',
                ],
                '/attendance?tab=informacoes' => [
                    'badge' => ($settings?->is_open ?? true) ? 'Loja aberta' : 'Loja pausada',
                    'tone' => ($settings?->is_open ?? true) ? 'emerald' : 'rose',
                ],
                '/attendance?tab=recuperador' => [
                    'badge' => $pendingCarts > 0 ? "{$pendingCarts} pendentes" : 'Em dia',
                    'tone' => $pendingCarts > 0 ? 'amber' : 'emerald',
                ],
                '/attendance?tab=contatos' => [
                    'badge' => "{$optInCount} ativos",
                    'tone' => 'sky',
                ],
                '/attendance?tab=automacoes' => [
                    'badge' => ($settings?->review_enabled ?? false) ? 'Pesquisa ON' : 'Configurar',
                    'tone' => ($settings?->review_enabled ?? false) ? 'emerald' : 'slate',
                ],
                '/attendance?tab=bloqueio' => [
                    'badge' => $blockedCount > 0 ? "{$blockedCount} bloqueados" : 'Nenhum',
                    'tone' => $blockedCount > 0 ? 'rose' : 'slate',
                ],
                '/attendance?tab=notificacoes' => [
                    'badge' => ($settings?->whatsapp_order_updates_enabled ?? true) ? 'Ativas' : 'Desativadas',
                    'tone' => ($settings?->whatsapp_order_updates_enabled ?? true) ? 'emerald' : 'slate',
                ],
            ],
            'highlight' => [
                'title' => 'Últimas conversas no atendimento',
                'empty' => 'Sem conversas recentes — assim que um cliente chamar no WhatsApp aparece aqui.',
                'rows' => $recentRows,
            ],
        ];
    }

    private function buildFinancialPreview(): array
    {
        $openRegister = Schema::hasTable('cash_registers')
            ? CashRegister::where('status', 'open')->latest('opened_at')->first()
            : null;

        $revenueToday = ((float) Order::whereDate('paid_at', today())
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->selectRaw('COALESCE(SUM(total_amount + COALESCE(service_fee_amount, 0) - COALESCE(discount_amount, 0)), 0) as net_total')
            ->value('net_total')) / 100;

        $monthExpenses = Schema::hasTable('expenses')
            ? ((float) Expense::whereYear('expense_date', now()->year)
                ->whereMonth('expense_date', now()->month)
                ->sum('amount')) / 100
            : 0.0;

        $unpaidExpensesCount = Schema::hasTable('expenses')
            ? Expense::where('is_paid', false)->count()
            : 0;

        $recentExpenses = Schema::hasTable('expenses')
            ? Expense::orderByDesc('expense_date')
                ->limit(3)
                ->get(['description', 'amount', 'expense_date', 'is_paid'])
                ->map(fn (Expense $e) => [
                    'primary' => $e->description ?: 'Despesa',
                    'secondary' => ($e->expense_date?->format('d/m/Y') ?? 'Hoje').' • '.$this->formatBrl((float) $e->amount),
                    'tag' => $e->is_paid ? 'Paga' : 'Pendente',
                    'tone' => $e->is_paid ? 'emerald' : 'amber',
                ])
                ->all()
            : [];

        return [
            'section' => 'financial',
            'status_pill' => [
                'label' => $openRegister ? 'Caixa Aberto' : 'Caixa Fechado',
                'tone' => $openRegister ? 'emerald' : 'amber',
            ],
            'kpis' => [
                ['label' => 'Recebido Hoje', 'value' => $this->formatBrl($revenueToday), 'tone' => 'emerald', 'icon' => 'payments'],
                ['label' => 'Despesas (Mês)', 'value' => $this->formatBrl($monthExpenses), 'tone' => 'rose', 'icon' => 'receipt_long'],
                ['label' => 'Contas Pendentes', 'value' => (string) $unpaidExpensesCount, 'tone' => $unpaidExpensesCount > 0 ? 'amber' : 'slate', 'icon' => 'pending_actions'],
                ['label' => 'Caixa Atual', 'value' => $openRegister ? 'Aberto' : 'Fechado', 'tone' => $openRegister ? 'purple' : 'amber', 'icon' => 'point_of_sale'],
            ],
            'items' => [
                '/cash-register' => [
                    'badge' => $openRegister
                        ? 'Aberto às '.$openRegister->opened_at?->format('H:i')
                        : 'Abrir caixa',
                    'tone' => $openRegister ? 'emerald' : 'amber',
                ],
                '/expenses' => [
                    'badge' => $unpaidExpensesCount > 0 ? "{$unpaidExpensesCount} pendentes" : 'Em dia',
                    'tone' => $unpaidExpensesCount > 0 ? 'amber' : 'emerald',
                ],
            ],
            'highlight' => [
                'title' => 'Últimas despesas lançadas',
                'empty' => 'Nenhuma despesa cadastrada ainda.',
                'rows' => $recentExpenses,
            ],
        ];
    }

    private function buildMenuEditorPreview(): array
    {
        $activeProducts = Product::where(function ($q) {
            $q->where('is_active_delivery', true)->orWhere('is_active_pos', true);
        })->where('is_out_of_stock', false)->count();
        $pausedOrOutCount = Product::where(function ($q) {
            $q->where('is_out_of_stock', true)
                ->orWhere(function ($q2) {
                    $q2->where('is_active_delivery', false)->where('is_active_pos', false);
                });
        })->count();
        $flavorsCount = Schema::hasTable('pizza_flavors') ? PizzaFlavor::where('is_active_delivery', true)->count() : 0;
        $sizesCount = Schema::hasTable('pizza_sizes') ? PizzaSize::count() : 0;
        $complementsCount = Schema::hasTable('complement_groups') ? ComplementGroup::count() : 0;
        $ingredientsCount = Schema::hasTable('ingredients') ? Ingredient::count() : 0;
        $bannersCount = Schema::hasTable('menu_banners') ? MenuBanner::count() : 0;

        $alertItems = Product::where('is_out_of_stock', true)
            ->orWhere(function ($q) {
                $q->where('track_stock', true)->whereColumn('stock_quantity', '<=', 'stock_alert_threshold');
            })
            ->limit(3)
            ->get(['name', 'category', 'is_out_of_stock', 'stock_quantity'])
            ->map(fn (Product $p) => [
                'primary' => $p->name,
                'secondary' => $p->category ?: 'Cardápio',
                'tag' => $p->is_out_of_stock ? 'Esgotado' : "Estoque: {$p->stock_quantity}",
                'tone' => $p->is_out_of_stock ? 'rose' : 'amber',
            ])
            ->all();

        return [
            'section' => 'menuEditor',
            'status_pill' => [
                'label' => "{$activeProducts} produtos ativos",
                'tone' => 'purple',
            ],
            'kpis' => [
                ['label' => 'Produtos Ativos', 'value' => (string) $activeProducts, 'tone' => 'purple', 'icon' => 'inventory_2'],
                ['label' => 'Sabores de Pizza', 'value' => (string) $flavorsCount, 'tone' => 'emerald', 'icon' => 'local_pizza'],
                ['label' => 'Pausados / Sem Est.', 'value' => (string) $pausedOrOutCount, 'tone' => $pausedOrOutCount > 0 ? 'amber' : 'slate', 'icon' => 'warning'],
                ['label' => 'Insumos & Grupos', 'value' => (string) ($ingredientsCount + $complementsCount), 'tone' => 'slate', 'icon' => 'kitchen'],
            ],
            'items' => [
                '/products' => ['badge' => "{$activeProducts} ativos", 'tone' => 'purple'],
                '/products?tab=complements' => ['badge' => "{$complementsCount} grupos", 'tone' => 'sky'],
                '/products?tab=stock' => ['badge' => $pausedOrOutCount > 0 ? "{$pausedOrOutCount} alertas" : 'Tudo OK', 'tone' => $pausedOrOutCount > 0 ? 'amber' : 'emerald'],
                '/products?tab=ingredients' => ['badge' => "{$ingredientsCount} insumos", 'tone' => 'slate'],
                '/products?tab=consumption' => ['badge' => 'Ficha técnica', 'tone' => 'slate'],
                '/flavors' => ['badge' => "{$flavorsCount} sabores", 'tone' => 'emerald'],
                '/sizes' => ['badge' => "{$sizesCount} tamanhos", 'tone' => 'sky'],
                '/products/banners' => ['badge' => "{$bannersCount} banners", 'tone' => 'purple'],
            ],
            'highlight' => [
                'title' => 'Alertas de estoque / itens esgotados',
                'empty' => 'Nenhum item esgotado ou com estoque baixo no momento.',
                'rows' => $alertItems,
            ],
        ];
    }

    private function buildReportsPreview(): array
    {
        $ordersToday = Order::whereDate('created_at', today())
            ->whereNotIn('status', ['cancelled', 'rejected', Order::STATUS_AWAITING_PAYMENT])
            ->count();

        $revenueToday = ((float) Order::whereDate('paid_at', today())
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->selectRaw('COALESCE(SUM(total_amount + COALESCE(service_fee_amount, 0) - COALESCE(discount_amount, 0)), 0) as net_total')
            ->value('net_total')) / 100;

        $avgTicket = $ordersToday > 0 ? $revenueToday / $ordersToday : 0.0;

        $avgRating = Schema::hasTable('order_reviews')
            ? (float) (OrderReview::whereNotNull('rating')->avg('rating') ?? 0)
            : 0.0;
        $reviewsCount = Schema::hasTable('order_reviews')
            ? OrderReview::whereNotNull('rating')->count()
            : 0;
        $customersCount = Schema::hasTable('customers') ? Customer::count() : 0;

        $recentReviews = Schema::hasTable('order_reviews')
            ? OrderReview::whereNotNull('rating')
                ->orderByDesc('answered_at')
                ->limit(3)
                ->get(['customer_name', 'rating', 'comment'])
                ->map(fn (OrderReview $r) => [
                    'primary' => $r->customer_name ?: 'Cliente',
                    'secondary' => $r->comment ? mb_strimwidth($r->comment, 0, 52, '...') : 'Avaliação registrada',
                    'tag' => "{$r->rating} ★",
                    'tone' => $r->rating >= 4 ? 'emerald' : ($r->rating === 3 ? 'amber' : 'rose'),
                ])
                ->all()
            : [];

        return [
            'section' => 'reports',
            'status_pill' => [
                'label' => $ordersToday > 0 ? "{$ordersToday} pedidos hoje" : 'Aguardando pedidos hoje',
                'tone' => $ordersToday > 0 ? 'emerald' : 'slate',
            ],
            'kpis' => [
                ['label' => 'Receita Hoje', 'value' => $this->formatBrl($revenueToday), 'tone' => 'emerald', 'icon' => 'payments'],
                ['label' => 'Pedidos Hoje', 'value' => (string) $ordersToday, 'tone' => 'slate', 'icon' => 'receipt_long'],
                ['label' => 'Ticket Médio', 'value' => $this->formatBrl($avgTicket), 'tone' => 'purple', 'icon' => 'trending_up'],
                ['label' => 'Nota Média', 'value' => $avgRating > 0 ? number_format($avgRating, 1, ',', '.').' ★' : '—', 'tone' => 'amber', 'icon' => 'star'],
            ],
            'items' => [
                '/dashboard' => ['badge' => "{$ordersToday} hoje", 'tone' => 'purple'],
                '/reports?tab=vendas' => ['badge' => $this->formatBrl($revenueToday), 'tone' => 'emerald'],
                '/reports?tab=qualidade' => ['badge' => $reviewsCount > 0 ? number_format($avgRating, 1, ',', '.').' ★' : 'Sem notas', 'tone' => 'amber'],
                '/reports?tab=cmv' => ['badge' => 'Margem real', 'tone' => 'sky'],
                '/reports?tab=clientes' => ['badge' => "{$customersCount} clientes", 'tone' => 'purple'],
                '/reports?tab=produtos' => ['badge' => 'Curva ABC', 'tone' => 'slate'],
            ],
            'highlight' => [
                'title' => 'Últimas avaliações de clientes',
                'empty' => 'Ainda sem avaliações recebidas na pesquisa pós-pedido.',
                'rows' => $recentReviews,
            ],
        ];
    }

    private function buildMarketingPreview(?StoreSetting $settings, bool $isHqMode): array
    {
        if ($isHqMode) {
            $leadsTotal = Schema::hasTable('trial_leads') ? TrialLead::count() : 0;
            $campaignsCount = Schema::hasTable('marketing_campaigns') ? MarketingCampaign::count() : 0;
            $adsCount = Schema::hasTable('ad_campaigns') ? AdCampaign::count() : 0;

            $recentLeads = Schema::hasTable('trial_leads')
                ? TrialLead::orderByDesc('created_at')
                    ->limit(3)
                    ->get(['restaurant_name', 'city', 'state', 'status'])
                    ->map(fn (TrialLead $l) => [
                        'primary' => $l->restaurant_name ?: 'Lead Restaurante',
                        'secondary' => collect([$l->city, $l->state])->filter()->implode(' - ') ?: 'Prospecção',
                        'tag' => strtoupper((string) ($l->status ?: 'novo')),
                        'tone' => 'purple',
                    ])
                    ->all()
                : [];

            return [
                'section' => 'marketing',
                'status_pill' => ['label' => "{$leadsTotal} leads no funil", 'tone' => 'purple'],
                'kpis' => [
                    ['label' => 'Leads Captados', 'value' => (string) $leadsTotal, 'tone' => 'purple', 'icon' => 'travel_explore'],
                    ['label' => 'Campanhas WA', 'value' => (string) $campaignsCount, 'tone' => 'emerald', 'icon' => 'send'],
                    ['label' => 'Anúncios Meta', 'value' => (string) $adsCount, 'tone' => 'slate', 'icon' => 'monitoring'],
                    ['label' => 'Funil B2B', 'value' => 'Ativo', 'tone' => 'amber', 'icon' => 'rocket_launch'],
                ],
                'items' => [
                    '/marketing?tab=prospector' => ['badge' => "{$leadsTotal} leads", 'tone' => 'purple'],
                    '/marketing?tab=broadcasts' => ['badge' => "{$campaignsCount} campanhas", 'tone' => 'emerald'],
                    '/marketing?tab=traffic&sub=resultados' => ['badge' => "{$adsCount} anúncios", 'tone' => 'sky'],
                    '/marketing?tab=traffic&sub=criar' => ['badge' => 'Criar com IA', 'tone' => 'amber'],
                ],
                'highlight' => [
                    'title' => 'Últimos leads prospectados',
                    'empty' => 'Nenhum lead prospectado recentemente.',
                    'rows' => $recentLeads,
                ],
            ];
        }

        $activeCoupons = Schema::hasTable('coupons') ? Coupon::where('is_active', true)->count() : 0;
        $campaignsCount = Schema::hasTable('marketing_campaigns') ? MarketingCampaign::count() : 0;
        $adsCount = Schema::hasTable('ad_campaigns') ? AdCampaign::count() : 0;
        $inactiveCustomers = Schema::hasTable('customers')
            ? Customer::where(function ($q) {
                $q->where('last_order_at', '<=', now()->subDays(15))
                    ->orWhereNull('last_order_at');
            })->count()
            : 0;
        $cashbackEnabled = (bool) ($settings?->cashback_enabled ?? true);
        $cashbackPct = (float) ($settings?->cashback_percentage ?? 5);

        $topCoupons = Schema::hasTable('coupons')
            ? Coupon::where('is_active', true)
                ->orderByDesc('used_count')
                ->limit(3)
                ->get(['code', 'discount_type', 'discount_value', 'used_count'])
                ->map(fn (Coupon $c) => [
                    'primary' => $c->code,
                    'secondary' => $c->discount_type === 'percent'
                        ? "{$c->discount_value}% OFF"
                        : $this->formatBrl((float) $c->discount_value).' OFF',
                    'tag' => "{$c->used_count} usos",
                    'tone' => 'emerald',
                ])
                ->all()
            : [];

        return [
            'section' => 'marketing',
            'status_pill' => [
                'label' => $activeCoupons > 0 ? "{$activeCoupons} cupons ativos" : 'Sem cupons ativos',
                'tone' => $activeCoupons > 0 ? 'emerald' : 'amber',
            ],
            'kpis' => [
                ['label' => 'Cupons Ativos', 'value' => (string) $activeCoupons, 'tone' => 'emerald', 'icon' => 'confirmation_number'],
                ['label' => 'Clientes Inativos', 'value' => (string) $inactiveCustomers, 'tone' => $inactiveCustomers > 0 ? 'amber' : 'slate', 'icon' => 'person_off'],
                ['label' => 'Cashback', 'value' => $cashbackEnabled ? number_format($cashbackPct, 0).'%' : 'OFF', 'tone' => $cashbackEnabled ? 'purple' : 'slate', 'icon' => 'loyalty'],
                ['label' => 'Campanhas & Ads', 'value' => (string) ($campaignsCount + $adsCount), 'tone' => 'slate', 'icon' => 'campaign'],
            ],
            'items' => [
                '/marketing?tab=coupons' => ['badge' => "{$activeCoupons} ativos", 'tone' => 'emerald'],
                '/marketing?tab=broadcasts' => ['badge' => "{$campaignsCount} campanhas", 'tone' => 'purple'],
                '/marketing?tab=loyalty' => ['badge' => $cashbackEnabled ? "{$cashbackPct}% ON" : 'Inativo', 'tone' => $cashbackEnabled ? 'emerald' : 'slate'],
                '/marketing?tab=traffic&sub=resultados' => ['badge' => "{$adsCount} anúncios", 'tone' => 'sky'],
                '/marketing?tab=traffic&sub=criar' => ['badge' => 'Meta Ads IA', 'tone' => 'amber'],
            ],
            'highlight' => [
                'title' => 'Cupons ativos em destaque',
                'empty' => 'Nenhum cupom ativo — crie um cupom para aumentar a recompra.',
                'rows' => $topCoupons,
            ],
        ];
    }

    private function buildAdminPreview(?StoreSetting $settings, bool $isHqMode): array
    {
        $waConnected = $this->checkWhatsAppConnected($settings);
        $mpConnected = ! empty($settings?->mercadopago_access_token);
        $metaConnected = ! empty($settings?->meta_access_token);
        $googleConnected = ! empty($settings?->google_oauth_refresh_token) || ! empty($settings?->google_business_account_id);
        $connectedCount = ($waConnected ? 1 : 0) + ($mpConnected ? 1 : 0) + ($metaConnected ? 1 : 0) + ($googleConnected ? 1 : 0);

        $agentStatus = app(PrintQueueService::class)->getAgentStatus();
        $printerOnline = (bool) ($agentStatus['is_online'] ?? false);
        $neighborhoodsCount = Schema::hasTable('neighborhoods') ? Neighborhood::count() : 0;
        $couriersCount = Schema::hasTable('couriers') ? Courier::where('is_active', true)->count() : 0;
        $usersCount = User::count();

        $connectionRows = [
            [
                'primary' => 'WhatsApp (Maya IA)',
                'secondary' => $waConnected ? 'Pronto para atender e enviar avisos' : 'Escaneie o QR Code para ativar',
                'tag' => $waConnected ? 'Conectado' : 'Pendente',
                'tone' => $waConnected ? 'emerald' : 'amber',
            ],
            [
                'primary' => 'Mercado Pago (PIX & Cartão)',
                'secondary' => $mpConnected ? 'Checkout online ativo na conta da loja' : 'Conecte em 1 clique',
                'tag' => $mpConnected ? 'Conectado' : 'Pendente',
                'tone' => $mpConnected ? 'emerald' : 'amber',
            ],
            [
                'primary' => 'Meta (Instagram / Facebook / Ads)',
                'secondary' => $metaConnected ? 'Integração OAuth ativa' : 'Conecte sua Página e Instagram',
                'tag' => $metaConnected ? 'Conectado' : 'Pendente',
                'tone' => $metaConnected ? 'emerald' : 'amber',
            ],
        ];

        if ($isHqMode) {
            $tenantsCount = Schema::hasTable('saas_tenants') ? SaasTenant::clientTenants()->count() : 0;

            return [
                'section' => 'admin',
                'status_pill' => ['label' => "{$connectedCount}/4 integrações", 'tone' => $connectedCount >= 2 ? 'emerald' : 'amber'],
                'kpis' => [
                    ['label' => 'Conexões HQ', 'value' => "{$connectedCount}/4", 'tone' => 'purple', 'icon' => 'hub'],
                    ['label' => 'Lojas Clientes', 'value' => (string) $tenantsCount, 'tone' => 'emerald', 'icon' => 'storefront'],
                    ['label' => 'Equipe HQ', 'value' => (string) $usersCount, 'tone' => 'slate', 'icon' => 'manage_accounts'],
                    ['label' => 'Impressora', 'value' => $printerOnline ? 'Online' : 'Offline', 'tone' => $printerOnline ? 'emerald' : 'amber', 'icon' => 'print'],
                ],
                'items' => [
                    '/settings?tab=conexoes' => ['badge' => "{$connectedCount}/4 ativas", 'tone' => $connectedCount >= 2 ? 'emerald' : 'amber'],
                    '/settings' => ['badge' => 'Identidade HQ', 'tone' => 'purple'],
                    '/users' => ['badge' => "{$usersCount} acessos", 'tone' => 'sky'],
                ],
                'highlight' => [
                    'title' => 'Status das integrações oficiais',
                    'empty' => '',
                    'rows' => $connectionRows,
                ],
            ];
        }

        return [
            'section' => 'admin',
            'status_pill' => [
                'label' => ($settings?->is_open ?? true) ? 'Loja Aberta' : 'Loja Pausada',
                'tone' => ($settings?->is_open ?? true) ? 'emerald' : 'rose',
            ],
            'kpis' => [
                ['label' => 'Conexões Ativas', 'value' => "{$connectedCount}/4", 'tone' => $connectedCount >= 2 ? 'emerald' : 'amber', 'icon' => 'hub'],
                ['label' => 'Impressora', 'value' => $printerOnline ? 'Online' : 'Offline', 'tone' => $printerOnline ? 'emerald' : 'amber', 'icon' => 'print'],
                ['label' => 'Bairros Atendidos', 'value' => (string) $neighborhoodsCount, 'tone' => 'slate', 'icon' => 'map'],
                ['label' => 'Motoboys & Equipe', 'value' => "{$couriersCount} / {$usersCount}", 'tone' => 'purple', 'icon' => 'two_wheeler'],
            ],
            'items' => [
                '/settings?tab=conexoes' => ['badge' => "{$connectedCount}/4 ativas", 'tone' => $connectedCount >= 2 ? 'emerald' : 'amber'],
                '/settings' => ['badge' => ($settings?->is_open ?? true) ? 'Aberta' : 'Pausada', 'tone' => ($settings?->is_open ?? true) ? 'emerald' : 'rose'],
                '/neighborhoods' => ['badge' => "{$neighborhoodsCount} bairros", 'tone' => 'sky'],
                '/settings?tab=impressoras' => ['badge' => $printerOnline ? 'Agente ON' : 'Offline', 'tone' => $printerOnline ? 'emerald' : 'amber'],
                '/couriers' => ['badge' => "{$couriersCount} ativos", 'tone' => 'purple'],
                '/users' => ['badge' => "{$usersCount} usuários", 'tone' => 'slate'],
            ],
            'highlight' => [
                'title' => 'Resumo das conexões da loja',
                'empty' => '',
                'rows' => $connectionRows,
            ],
        ];
    }

    private function checkWhatsAppConnected(?StoreSetting $settings): bool
    {
        if (! empty($settings?->whatsapp_gateway_url) && ! empty($settings?->whatsapp_gateway_token)) {
            return true;
        }

        try {
            $status = app(WhatsAppBridgeService::class)->getSessionStatus();

            return in_array(strtolower((string) ($status['status'] ?? '')), ['connected', 'open', 'ready'], true);
        } catch (\Throwable) {
            return false;
        }
    }

    private function formatBrl(float $value): string
    {
        return 'R$ '.number_format($value, 2, ',', '.');
    }
}

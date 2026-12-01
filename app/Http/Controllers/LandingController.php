<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use App\Models\Neighborhood;
use App\Models\Order;
use App\Models\PartnerRestaurant;
use App\Models\PizzaFlavor;
use App\Models\Product;
use App\Models\TrialLead;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LandingController extends Controller
{
    public const FEATURE_SEO = [
        'time-de-agentes' => [
            'title' => 'Time de 11 Agentes IA no Delivery | Pedido Feito 2.0',
            'description' => 'Conheça os 11 agentes de IA do Pedido Feito 2.0 que automatizam WhatsApp, tráfego pago, KDS, motoboys e caixa blindado por Pixirica Tecnologias.',
        ],
        'atendimento-whatsapp' => [
            'title' => 'Atendimento WhatsApp IA 24h | Pedido Feito 2.0 Brasil',
            'description' => 'Atendimento automático no WhatsApp 24h com a Maya IA: entende áudios, sugere adicionais, fecha pedidos e envia PIX sem botão. Pixirica Tecnologias.',
        ],
        'cardapio-digital' => [
            'title' => 'Cardápio Digital Próprio 0% Taxa | Pedido Feito 2.0',
            'description' => 'Venda no seu cardápio digital sem pagar comissão por pedido, com montador de pizzas até 3 sabores, PIX instantâneo e cashback. Pixirica Tecnologias.',
        ],
        'trafego-pago' => [
            'title' => 'Tráfego Pago Local com Meta Ads | Pedido Feito 2.0',
            'description' => 'Atraia clientes novos no Instagram e Facebook com gestão do Theo IA, rastreamento Meta Pixel, GTM e pedidos diretos sem comissão. Pixirica Tecnologias.',
        ],
        'disparos-whatsapp' => [
            'title' => 'Disparos no WhatsApp com IA | Pedido Feito 2.0 Brasil',
            'description' => 'Envie campanhas segmentadas no WhatsApp com o nome de cada cliente e cupom rastreável para multiplicar recompras no seu delivery. Pixirica Tecnologias.',
        ],
        'recuperador-clientes' => [
            'title' => 'Recuperador Automático Clientes | Pedido Feito 2.0',
            'description' => 'Identifique clientes inativos há mais de 15 dias e reative vendas automaticamente com cashback e cupons no WhatsApp pela Lorena IA. Pixirica Tecnologias.',
        ],
        'programa-fidelidade' => [
            'title' => 'Fidelidade e Cashback Automático | Pedido Feito 2.0',
            'description' => 'Crie seu programa de cashback e pontuação por real gasto para fidelizar clientes sem planilhas direto no seu canal próprio. Pixirica Tecnologias.',
        ],
        'cupons-inteligentes' => [
            'title' => 'Cupons com Margem Protegida | Pedido Feito 2.0 Brasil',
            'description' => 'Gere cupons percentuais, fixos ou de frete grátis com pedido mínimo e limite de uso para vender mais protegendo seu lucro. Pixirica Tecnologias.',
        ],
        'relatorios-lucro' => [
            'title' => 'Relatórios de Lucro e Box Lock | Pedido Feito 2.0 App',
            'description' => 'Audite CMV, lucro líquido real e proteja seu caixa com sangria, suprimento e fechamento blindado pelo Davi IA financeiro. Pixirica Tecnologias.',
        ],
        'gestor-pedidos' => [
            'title' => 'Gestor Kanban KDS e Motoboys GPS | Pedido Feito 2.0',
            'description' => 'Controle seu delivery em 5 etapas ao vivo, tela KDS na cozinha e despacho para motoboys com link GPS direto no WhatsApp. Pixirica Tecnologias.',
        ],
        'gestao-restaurante' => [
            'title' => 'Gestão de Salão QR Mesa e PDV | Pedido Feito 2.0 Brasil',
            'description' => 'Opere salão com mapa visual de mesas, App do Garçom, QR Code por mesa, divisão de 10% e impressão térmica ESC/POS rápida. Pixirica Tecnologias.',
        ],
    ];

    public const PAGE_SEO = [
        'home' => [
            'title' => 'Pedido Feito 2.0 | Sistema de Delivery, Salão e IA',
            'description' => 'Sistema de delivery próprio, cardápio digital, PDV, salão e agentes de IA no WhatsApp com 0% de comissão em Torres-RS por Pixirica Tecnologias.',
        ],
        'plans' => [
            'title' => 'Plano Único por Faturamento | Pedido Feito 2.0 Brasil',
            'description' => 'Confira o Plano Único transparente do Pedido Feito 2.0 de R$ 120 até o teto de R$ 300/mês com todos os recursos e 0% de comissão. Pixirica Tecnologias.',
        ],
        'cmv' => [
            'title' => 'Calculadora de CMV Grátis Online | Pedido Feito 2.0',
            'description' => 'Calcule o CMV percentual e total do seu restaurante grátis, descubra sua margem real de lucro e simule economia sem comissões. Pixirica Tecnologias.',
        ],
        'integrations' => [
            'title' => 'Integrações Delivery WhatsApp PDV | Pedido Feito 2.0',
            'description' => 'Conecte WhatsApp IA, PIX Mercado Pago, iFood, 99Food, Google Maps, Meta Pixel, GTM e impressoras térmicas ESC/POS no Pedido Feito. Pixirica Tecnologias.',
        ],
        'about' => [
            'title' => 'Sobre o Pedido Feito 2.0 | Pixirica Tecnologias Brasil',
            'description' => 'Conheça a história, a identidade visual Rubber Hose e os pilares do sistema Pedido Feito 2.0 desenvolvido em Torres-RS por Pixirica Tecnologias.',
        ],
        'partners' => [
            'title' => 'Restaurantes Parceiros Oficiais | Pedido Feito 2.0',
            'description' => 'Veja restaurantes e pizzarias que automatizaram salão e delivery com 0% de comissão usando o Pedido Feito 2.0 por Pixirica Tecnologias.',
        ],
    ];

    public function homeOrTenantMenu(Request $request): Response
    {
        $host = strtolower((string) $request->getHost());
        $isTenantSubdomain = str_ends_with($host, '.pedidofeito.tech')
            && ! in_array($host, ['pedidofeito.tech', 'www.pedidofeito.tech'], true);

        if ($isTenantSubdomain) {
            return app(CustomerMenuController::class)->index($request);
        }

        return $this->index();
    }

    public function index(): Response
    {
        return $this->renderLandingPage('Landing/Index', self::PAGE_SEO['home']);
    }

    public function plans(): Response
    {
        return $this->renderLandingPage('Landing/Plans', self::PAGE_SEO['plans']);
    }

    public function cmvCalculator(): Response
    {
        return $this->renderLandingPage('Landing/CmvCalculator', self::PAGE_SEO['cmv']);
    }

    public function integrations(): Response
    {
        return $this->renderLandingPage('Landing/Integrations', self::PAGE_SEO['integrations']);
    }

    public function about(): Response
    {
        return $this->renderLandingPage('Landing/About', self::PAGE_SEO['about']);
    }

    public function partners(): Response
    {
        return $this->renderLandingPage('Landing/Partners', self::PAGE_SEO['partners']);
    }

    public function feature(string $slug): Response
    {
        if (! array_key_exists($slug, self::FEATURE_SEO)) {
            abort(404);
        }

        return $this->renderLandingPage(
            'Landing/FeatureDetail',
            self::FEATURE_SEO[$slug],
            ['slug' => $slug]
        );
    }

    public function referralRedirect(string $code)
    {
        $cleanCode = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', $code));

        return redirect("/?ref={$cleanCode}&trial=1")
            ->withCookie(cookie('pf_referral_code', $cleanCode, 60 * 24 * 30));
    }

    public function registerTrial(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'whatsapp' => ['required', 'string', 'max:30'],
            'company_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150'],
            'has_computer' => ['required', 'in:yes,no'],
            'referral_source' => ['nullable', 'string', 'max:60'],
            'revenue_tier' => ['nullable', 'string', 'max:60'],
            'referral_code' => ['nullable', 'string', 'max:60'],
        ]);

        $referralCode = trim((string) ($validated['referral_code'] ?? $request->cookie('pf_referral_code', '')));

        $lead = TrialLead::create([
            'name' => $validated['name'],
            'restaurant_name' => $validated['company_name'],
            'phone' => preg_replace('/\D+/', '', $validated['whatsapp']),
            'email' => $validated['email'],
            'monthly_revenue' => $validated['revenue_tier'] ?? null,
            'referral_code' => $referralCode !== '' ? strtoupper($referralCode) : null,
            'status' => 'new',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Cadastro recebido! Seu ambiente de teste gratuito de 15 dias está pronto.',
            'lead' => $lead,
        ], 201);
    }

    private function renderLandingPage(string $component, array $seo, array $extraProps = []): Response
    {
        return Inertia::render($component, array_merge($this->sharedLandingProps(), [
            'seo' => $seo,
        ], $extraProps))->withViewData([
            'customSeoTitle' => $seo['title'],
            'customSeoDescription' => $seo['description'],
        ]);
    }

    private function sharedLandingProps(): array
    {
        $partners = PartnerRestaurant::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'slug',
                'initials',
                'logo_url',
                'tile_bg_color',
                'tile_text_color',
                'segment',
                'city',
                'menu_url',
                'testimonial_quote',
                'testimonial_author',
                'sort_order',
            ]);

        return [
            'metrics' => [
                'products_count' => Product::where('is_active_delivery', true)->count() + PizzaFlavor::where('is_active_delivery', true)->count(),
                'neighborhoods_count' => Neighborhood::count(),
                'orders_count' => Order::count(),
            ],
            'activeCoupons' => Coupon::where('is_active', true)->where('show_on_menu', true)->limit(4)->get(['code', 'discount_type', 'discount_value']),
            'partnerRestaurants' => $partners,
            'storeName' => 'Pedido Feito',
        ];
    }
}

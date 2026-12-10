<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use App\Models\Neighborhood;
use App\Models\Order;
use App\Models\PartnerRestaurant;
use App\Models\PizzaFlavor;
use App\Models\Product;
use App\Models\TrialLead;
use App\Services\TenantProvisioningService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LandingController extends Controller
{
    public const FEATURE_SEO = [
        'time-de-agentes' => [
            'title' => 'Time de 11 Agentes IA no Delivery | Pedido Feito 2.0',
            'description' => 'Conheça os 11 agentes de IA do Pedido Feito 2.0 que automatizam WhatsApp, tráfego pago, KDS, motoboys e caixa blindado por Pixirica Tecnologias.',
            'keywords' => 'agentes de ia para restaurante, automação delivery ia, atendimento whatsapp ia restaurante, gestor ia pizzaria, sistema ia food service, pedido feito 2.0',
        ],
        'atendimento-whatsapp' => [
            'title' => 'Atendimento WhatsApp IA 24h | Pedido Feito 2.0 Brasil',
            'description' => 'Atendimento automático no WhatsApp 24h com a Maya IA: entende áudios, sugere adicionais, fecha pedidos e envia PIX sem botão. Pixirica Tecnologias.',
            'keywords' => 'robô atendimento whatsapp restaurante, bot whatsapp pizzaria, pedido automático whatsapp ia, api oficial whatsapp delivery, maya ia pedido feito',
        ],
        'cardapio-digital' => [
            'title' => 'Cardápio Digital Próprio 0% Taxa | Pedido Feito 2.0',
            'description' => 'Venda no seu cardápio digital sem pagar comissão por pedido, com montador de pizzas até 3 sabores, PIX instantâneo e cashback. Pixirica Tecnologias.',
            'keywords' => 'cardápio digital próprio sem comissão, cardápio online pizzaria, sistema delivery sem taxa, montador de pizza online, cardápio digital pix',
        ],
        'trafego-pago' => [
            'title' => 'Tráfego Pago Local com Meta Ads | Pedido Feito 2.0',
            'description' => 'Atraia clientes novos no Instagram e Facebook com gestão do Theo IA, rastreamento Meta Pixel, GTM e pedidos diretos sem comissão. Pixirica Tecnologias.',
            'keywords' => 'tráfego pago para delivery, meta ads restaurante, pixel facebook cardápio digital, anúncios instagram pizzaria, capi meta ads delivery',
        ],
        'disparos-whatsapp' => [
            'title' => 'Disparos no WhatsApp com IA | Pedido Feito 2.0 Brasil',
            'description' => 'Envie campanhas segmentadas no WhatsApp com o nome de cada cliente e cupom rastreável para multiplicar recompras no seu delivery. Pixirica Tecnologias.',
            'keywords' => 'disparos whatsapp restaurante, campanha whatsapp delivery, remarketing clientes pizzaria, crm whatsapp food service, aumentar recompra delivery',
        ],
        'recuperador-clientes' => [
            'title' => 'Recuperador Automático Clientes | Pedido Feito 2.0',
            'description' => 'Identifique clientes inativos há mais de 15 dias e reative vendas automaticamente com cashback e cupons no WhatsApp pela Lorena IA. Pixirica Tecnologias.',
            'keywords' => 'recuperar clientes inativos restaurante, reativação whatsapp delivery, carrinho abandonado cardápio digital, fidelização clientes pizzaria',
        ],
        'programa-fidelidade' => [
            'title' => 'Fidelidade e Cashback Automático | Pedido Feito 2.0',
            'description' => 'Crie seu programa de cashback e pontuação por real gasto para fidelizar clientes sem planilhas direto no seu canal próprio. Pixirica Tecnologias.',
            'keywords' => 'programa fidelidade restaurante, cashback cardápio digital, pontos para pizzaria, retenção clientes delivery próprio',
        ],
        'cupons-inteligentes' => [
            'title' => 'Cupons com Margem Protegida | Pedido Feito 2.0 Brasil',
            'description' => 'Gere cupons percentuais, fixos ou de frete grátis com pedido mínimo e limite de uso para vender mais protegendo seu lucro. Pixirica Tecnologias.',
            'keywords' => 'cupom desconto cardápio digital, frete grátis delivery próprio, promoção restaurante margem lucro, cupom primeira compra pizzaria',
        ],
        'relatorios-lucro' => [
            'title' => 'Relatórios de Lucro e Box Lock | Pedido Feito 2.0 App',
            'description' => 'Audite CMV, lucro líquido real e proteja seu caixa com sangria, suprimento e fechamento blindado pelo Davi IA financeiro. Pixirica Tecnologias.',
            'keywords' => 'controle financeiro restaurante, blindagem de caixa pdv, fechamento de caixa pizzaria, relatório cmv restaurante, lucro líquido delivery',
        ],
        'gestor-pedidos' => [
            'title' => 'Gestor Kanban, KDS e Rota Motoboys | Pedido Feito 2.0',
            'description' => 'Controle seu delivery em 5 etapas ao vivo, tela KDS na cozinha e despacho para motoboys com link Google Maps no WhatsApp. Pixirica Tecnologias.',
            'keywords' => 'gestor de pedidos kanban, kds monitor cozinha restaurante, despacho motoboy whatsapp google maps, controle entregas delivery',
        ],
        'gestao-restaurante' => [
            'title' => 'Gestão de Salão QR Mesa e PDV | Pedido Feito 2.0 Brasil',
            'description' => 'Opere salão com mapa visual de mesas, App do Garçom, QR Code por mesa, divisão de 10% e impressão térmica ESC/POS rápida. Pixirica Tecnologias.',
            'keywords' => 'sistema pdv frente de caixa restaurante, mapa de mesas salão, comanda eletrônica garçom, cardápio qr code mesa, impressão térmica esc pos',
        ],
    ];

    public const PAGE_SEO = [
        'home' => [
            'title' => 'Pedido Feito — Sistema de Delivery, Cardápio Digital e IA',
            'description' => 'Pare de pagar 27% em apps! Pedido Feito: cardápio digital 0% comissão, IA no WhatsApp 24h, PDV, salão e KDS. Teste 15 dias grátis! Pixirica Tecnologias.',
            'keywords' => 'pedido feito, sistema pedido feito, sistema para delivery, sistema para restaurante, sistema para pizzaria, cardápio digital sem comissão, pdv frente de caixa restaurante, atendimento whatsapp ia, kds cozinha, gestão de salão qr mesa, calculadora cmv, torres rs, pixirica tecnologias',
        ],
        'plans' => [
            'title' => 'Preços e Plano Único Sem Comissão | Pedido Feito 2.0 Brasil',
            'description' => 'Confira o Plano Único transparente do Pedido Feito 2.0 de R$ 120 até o teto de R$ 300/mês com todos os recursos e 0% de comissão. Pixirica Tecnologias.',
            'keywords' => 'preço sistema delivery, plano único cardápio digital, sistema restaurante sem comissão, software pizzaria mensalidade fixa, alternativa ifood sem taxa',
        ],
        'cmv' => [
            'title' => 'Calculadora de CMV Grátis para Restaurante | Pedido Feito',
            'description' => 'Calcule o CMV percentual e total do seu restaurante grátis, descubra sua margem real de lucro e simule economia sem comissões. Pixirica Tecnologias.',
            'keywords' => 'calculadora cmv grátis, como calcular cmv restaurante, custo mercadoria vendida pizzaria, margem de lucro food service, ficha técnica restaurante',
        ],
        'integrations' => [
            'title' => 'Integrações Delivery WhatsApp PDV | Pedido Feito 2.0',
            'description' => 'Conecte WhatsApp IA, PIX Mercado Pago, iFood, 99Food, Google Maps, Meta Pixel, GTM e impressoras térmicas ESC/POS no Pedido Feito. Pixirica Tecnologias.',
            'keywords' => 'integração mercado pago pix delivery, integração ifood pdv, impressora térmica esc pos restaurante, meta pixel cardápio digital, google analytics delivery',
        ],
        'about' => [
            'title' => 'Sobre o Pedido Feito 2.0 | Pixirica Tecnologias Brasil',
            'description' => 'Conheça a história, a identidade visual Rubber Hose e os pilares do sistema Pedido Feito 2.0 desenvolvido em Torres-RS por Pixirica Tecnologias.',
            'keywords' => 'pixirica tecnologias torres rs, sobre pedido feito 2.0, empresa tecnologia food service rio grande do sul, software gestão restaurantes brasil',
        ],
        'partners' => [
            'title' => 'Restaurantes Parceiros Oficiais | Pedido Feito 2.0',
            'description' => 'Veja restaurantes e pizzarias que automatizaram salão e delivery com 0% de comissão usando o Pedido Feito 2.0 por Pixirica Tecnologias.',
            'keywords' => 'restaurantes parceiros pedido feito, sr e sra lucchese pizzaria torres, case sucesso delivery próprio, pizzarias usando pedido feito',
        ],
        'privacy' => [
            'title' => 'Política de Privacidade e LGPD | Pedido Feito 2.0 Brasil',
            'description' => 'Conheça a Política de Privacidade, LGPD e uso de dados Google e Meta do Pedido Feito 2.0, sistema de delivery da Pixirica Tecnologias.',
            'keywords' => 'politica de privacidade pedido feito, lgpd sistema delivery, google api limited use pedido feito, pixirica tecnologias privacidade',
        ],
        'terms' => [
            'title' => 'Termos de Uso da Plataforma | Pedido Feito 2.0 no Brasil',
            'description' => 'Leia os Termos de Uso do Pedido Feito 2.0 para restaurantes e pizzarias: plano único, integrações oficiais e suporte da Pixirica Tecnologias.',
            'keywords' => 'termos de uso pedido feito, contrato sistema delivery, plano unico restaurante sem comissao, pixirica tecnologias termos',
        ],
        'data_deletion' => [
            'title' => 'Exclusão de Dados e Revogação OAuth | Pedido Feito 2.0',
            'description' => 'Saiba como revogar integrações Google, Meta e Mercado Pago ou solicitar a exclusão completa dos seus dados no Pedido Feito. Pixirica Tecnologias.',
            'keywords' => 'exclusao de dados pedido feito, revogar oauth google meta, remover dados lgpd restaurante, pixirica tecnologias',
        ],
    ];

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

    public function privacyPolicy(): Response
    {
        return $this->renderLandingPage('Landing/LegalPage', self::PAGE_SEO['privacy'], [
            'pageKey' => 'privacy',
        ]);
    }

    public function termsOfUse(): Response
    {
        return $this->renderLandingPage('Landing/LegalPage', self::PAGE_SEO['terms'], [
            'pageKey' => 'terms',
        ]);
    }

    public function dataDeletion(Request $request): Response
    {
        $code = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $request->query('code', ''));

        return $this->renderLandingPage('Landing/LegalPage', self::PAGE_SEO['data_deletion'], [
            'pageKey' => 'data_deletion',
            'confirmationCode' => $code !== '' ? $code : null,
        ]);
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

    public function registerTrial(Request $request, TenantProvisioningService $provisioningService)
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'whatsapp' => ['required', 'string', 'max:30'],
            'company_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
            'has_computer' => ['nullable', 'in:yes,no'],
            'referral_source' => ['nullable', 'string', 'max:60'],
            'revenue_tier' => ['nullable', 'string', 'max:60'],
            'referral_code' => ['nullable', 'string', 'max:60'],
        ], [
            'email.unique' => 'Este e-mail já possui uma conta cadastrada. Faça login para acessar seu painel.',
            'password.min' => 'A senha deve ter pelo menos 8 caracteres.',
        ]);

        $referralCode = trim((string) ($validated['referral_code'] ?? $request->cookie('pf_referral_code', '')));

        $provisioned = $provisioningService->provisionSelfServiceTrial([
            'name' => $validated['name'],
            'whatsapp' => $validated['whatsapp'],
            'company_name' => $validated['company_name'],
            'email' => $validated['email'],
            'password' => $validated['password'] ?? null,
            'revenue_tier' => $validated['revenue_tier'] ?? null,
            'referral_code' => $referralCode !== '' ? $referralCode : null,
        ]);

        /** @var \App\Models\SaasTenant $tenant */
        $tenant = $provisioned['tenant'];
        /** @var \App\Models\User $user */
        $user = $provisioned['user'];
        /** @var \App\Models\TrialLead $lead */
        $lead = $provisioned['lead'];

        $authenticated = false;
        if ($request->hasSession()) {
            Auth::login($user);
            $request->session()->regenerate();
            $authenticated = true;
        }

        return response()->json([
            'success' => true,
            'authenticated' => $authenticated,
            'redirect_url' => '/dashboard',
            'message' => 'Ambiente de teste gratuito de 15 dias criado e liberado com sucesso!',
            'lead' => $lead,
            'tenant' => [
                'id' => $tenant->id,
                'restaurant_name' => $tenant->restaurant_name,
                'slug' => $tenant->slug,
                'menu_url' => $tenant->menu_url,
                'trial_ends_at' => $tenant->trial_ends_at?->toDateString(),
                'trial_ends_human' => $tenant->trial_ends_at?->format('d/m/Y'),
            ],
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
        ], 201);
    }

    private function renderLandingPage(string $component, array $seo, array $extraProps = []): Response
    {
        $baseUrl = rtrim((string) config('app.url', 'https://www.pedidofeito.tech'), '/');
        $path = request()->getPathInfo();
        $breadcrumbs = [
            ['name' => 'Início', 'url' => $baseUrl.'/'],
        ];
        if ($path !== '/') {
            if (str_starts_with($path, '/funcionalidades/')) {
                $breadcrumbs[] = ['name' => 'Funcionalidades', 'url' => $baseUrl.'/funcionalidades/time-de-agentes'];
            }
            $breadcrumbs[] = ['name' => $seo['title'], 'url' => $baseUrl.$path];
        }

        return Inertia::render($component, array_merge($this->sharedLandingProps(), [
            'seo' => $seo,
        ], $extraProps))->withViewData([
            'customSeoTitle' => $seo['title'],
            'customSeoDescription' => $seo['description'],
            'customSeoKeywords' => $seo['keywords'] ?? null,
            'customBreadcrumbs' => $breadcrumbs,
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
            ])
            ->map(function (PartnerRestaurant $partner): PartnerRestaurant {
                if (is_string($partner->logo_url) && str_starts_with($partner->logo_url, '/images/') && preg_match('/\.(png|jpe?g)$/i', $partner->logo_url)) {
                    $webpPath = preg_replace('/\.(png|jpe?g)$/i', '.webp', $partner->logo_url);
                    if ($webpPath && file_exists(public_path(ltrim($webpPath, '/')))) {
                        $partner->logo_url = $webpPath;
                    }
                }

                return $partner;
            });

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

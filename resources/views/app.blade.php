@php
    $isMenuSlugRoute = request()->routeIs('customer-menu.*');
    $isLandingPage = ! $isMenuSlugRoute && (
        request()->is('/')
        || request()->is('landing*')
        || request()->is('planos')
        || request()->is('calcule-seu-cmv')
        || request()->is('integracoes')
        || request()->is('sobre-nos')
        || request()->is('parceiros')
        || request()->is('funcionalidades*')
    );
    $isAuthPage = request()->is('login') || request()->is('forgot-password') || request()->is('reset-password*');
    $isPublicMenu = $isLandingPage || $isMenuSlugRoute || request()->is('menu*');
    $isSeoIndexable = $isPublicMenu || $isAuthPage;
    $intendedUrl = (string) session('url.intended', '');
    $isWaiterApp = request()->is('waiter*')
        || (request()->is('login') && (request()->query('app') === 'waiter' || str_contains($intendedUrl, '/waiter')));
    $manifestHref = $isWaiterApp
        ? '/manifest-waiter.webmanifest?v=1'
        : ($isPublicMenu ? '/manifest.webmanifest?v=2' : '/manifest-staff.webmanifest?v=1');
    $themeColor = $isWaiterApp ? '#8B5CF6' : ($isLandingPage ? '#7C3AED' : '#0D0D12');
    $appleTitle = $isWaiterApp ? 'Garçom' : 'Pedido Feito';
    $baseUrl = rtrim(config('app.url', 'https://www.pedidofeito.tech'), '/');
    $canonicalUrl = $baseUrl . (request()->getPathInfo() === '/' ? '/' : request()->getPathInfo());
    $seoTitle = $customSeoTitle ?? ($isLandingPage
        ? 'Pedido Feito — Sistema de Delivery, Cardápio Digital e IA'
        : ($isAuthPage
            ? 'Entrar no Pedido Feito | Painel Delivery, Salão e IA 2.0'
            : 'Pedido Feito 2.0 | Cardápio Digital Online e Delivery'));
    $seoDescription = $customSeoDescription ?? ($isLandingPage
        ? 'Pare de pagar 27% em apps! Pedido Feito: cardápio digital 0% comissão, IA no WhatsApp 24h, PDV, salão e KDS. Teste 15 dias grátis! Pixirica Tecnologias.'
        : ($isAuthPage
            ? 'Acesse o painel Pedido Feito por e-mail ou celular para gerenciar delivery, PDV, cozinha, mesas e agentes de IA. Pixirica Tecnologias.'
            : 'Faça seu pedido online pelo Cardápio Digital Pedido Feito com pagamento via PIX instantâneo, entrega rápida, retirada e cashback. Pixirica Tecnologias.'));
    $seoKeywords = $customSeoKeywords ?? ($isLandingPage
        ? 'pedido feito, sistema pedido feito, sistema para delivery, sistema para restaurante, sistema para pizzaria, cardápio digital sem comissão, pdv frente de caixa, atendimento whatsapp ia, kds cozinha, gestão de salão, torres rs, pixirica tecnologias'
        : 'cardápio digital online, pedido online pix, delivery pizzaria, entrega rápida, pedido feito 2.0');
    $ogCover = $baseUrl . '/images/og-cover.jpg';
    $ogSquare = $baseUrl . '/images/og-square.jpg';

    $googleSiteVerification = config('services.seo.google_site_verification');
    $googleAdsId = trim((string) config('services.seo.google_ads_id', ''));
    $ga4Id = trim((string) config('services.seo.ga4_measurement_id', ''));
    $googleTagIds = array_values(array_unique(array_filter([$ga4Id, $googleAdsId])));
    $primaryGoogleTagId = $googleTagIds[0] ?? null;
    $gbpMapsUrl = config('services.seo.gbp_maps_url');
    $gbpStreet = config('services.seo.gbp_street');
    $gbpPostalCode = config('services.seo.gbp_postal_code');
    $gbpCity = config('services.seo.gbp_city', 'Torres');
    $gbpState = config('services.seo.gbp_state', 'RS');
    $gbpLat = config('services.seo.gbp_lat', '-29.3389');
    $gbpLng = config('services.seo.gbp_lng', '-49.7267');
    $rawSocialSameAs = (string) config('services.seo.social_same_as', '');
    $sameAsUrls = array_values(array_unique(array_filter(
        array_merge(
            $gbpMapsUrl ? [trim((string) $gbpMapsUrl)] : [],
            array_map('trim', explode(',', $rawSocialSameAs))
        ),
        fn (string $url): bool => $url !== '' && filter_var($url, FILTER_VALIDATE_URL) !== false
    )));

    $orgAddress = array_filter([
        '@type' => 'PostalAddress',
        'streetAddress' => $gbpStreet ?: null,
        'postalCode' => $gbpPostalCode ?: null,
        'addressLocality' => $gbpCity,
        'addressRegion' => $gbpState,
        'addressCountry' => 'BR',
    ]);

    $graphNodes = [
        array_filter([
            '@type' => 'Organization',
            '@id' => $baseUrl . '/#organization',
            'name' => 'Pedido Feito',
            'alternateName' => ['Pedido Feito 2.0', 'Pedido-Feito', 'pedidofeito.tech'],
            'url' => $baseUrl . '/',
            'logo' => [
                '@type' => 'ImageObject',
                '@id' => $baseUrl . '/#logo',
                'url' => $baseUrl . '/icon.png',
                'contentUrl' => $baseUrl . '/icon.png',
                'width' => 512,
                'height' => 512,
                'caption' => 'Pedido Feito',
            ],
            'image' => [$ogCover, $ogSquare],
            'sameAs' => $sameAsUrls ?: null,
            'contactPoint' => [
                '@type' => 'ContactPoint',
                'telephone' => '+55-51-99700-4458',
                'contactType' => 'customer service',
                'areaServed' => 'BR',
                'availableLanguage' => ['Portuguese', 'English', 'Spanish'],
            ],
            'address' => $orgAddress,
            'creator' => ['@type' => 'Organization', 'name' => 'Pixirica Tecnologias'],
            'publisher' => ['@type' => 'Organization', 'name' => 'Pixirica Tecnologias'],
        ]),
        [
            '@type' => 'WebSite',
            '@id' => $baseUrl . '/#website',
            'url' => $baseUrl . '/',
            'name' => 'Pedido Feito',
            'alternateName' => ['Pedido Feito 2.0', 'Pedido-Feito', 'pedidofeito.tech'],
            'inLanguage' => 'pt-BR',
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => $baseUrl . '/funcionalidades/{search_term_string}',
                'query-input' => 'required name=search_term_string',
            ],
            'publisher' => ['@type' => 'Organization', 'name' => 'Pixirica Tecnologias'],
            'creator' => ['@type' => 'Organization', 'name' => 'Pixirica Tecnologias'],
        ],
        [
            '@type' => 'WebPage',
            '@id' => $canonicalUrl . '#webpage',
            'url' => $canonicalUrl,
            'name' => $seoTitle,
            'description' => $seoDescription,
            'inLanguage' => 'pt-BR',
            'isPartOf' => ['@id' => $baseUrl . '/#website'],
            'about' => ['@id' => $baseUrl . '/#organization'],
            'thumbnailUrl' => $ogSquare,
            'primaryImageOfPage' => [
                '@type' => 'ImageObject',
                '@id' => $canonicalUrl . '#primaryimage',
                'url' => $ogCover,
                'contentUrl' => $ogCover,
                'width' => 1200,
                'height' => 630,
                'caption' => 'Pedido Feito — Sistema de Delivery 0% Comissão, Cardápio Digital, Salão, PDV e IA no WhatsApp',
            ],
            'image' => [
                [
                    '@type' => 'ImageObject',
                    'url' => $ogCover,
                    'width' => 1200,
                    'height' => 630,
                ],
                [
                    '@type' => 'ImageObject',
                    'url' => $ogSquare,
                    'width' => 600,
                    'height' => 600,
                ],
            ],
            'creator' => ['@type' => 'Organization', 'name' => 'Pixirica Tecnologias'],
            'publisher' => ['@type' => 'Organization', 'name' => 'Pixirica Tecnologias'],
        ],
    ];

    if ($isLandingPage) {
        $graphNodes[] = array_filter([
            '@type' => 'LocalBusiness',
            '@id' => $baseUrl . '/#localbusiness',
            'name' => 'Pedido Feito — Pixirica Tecnologias',
            'image' => [$ogCover, $ogSquare],
            'url' => $baseUrl . '/',
            'telephone' => '+55-51-99700-4458',
            'priceRange' => 'R$ 120 - R$ 300',
            'address' => $orgAddress,
            'geo' => [
                '@type' => 'GeoCoordinates',
                'latitude' => (float) $gbpLat,
                'longitude' => (float) $gbpLng,
            ],
            'hasMap' => $gbpMapsUrl ?: null,
            'areaServed' => [
                ['@type' => 'City', 'name' => $gbpCity],
                ['@type' => 'State', 'name' => 'Rio Grande do Sul'],
                ['@type' => 'Country', 'name' => 'Brasil'],
            ],
            'openingHoursSpecification' => [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
                'opens' => '08:00',
                'closes' => '22:00',
            ],
            'creator' => ['@type' => 'Organization', 'name' => 'Pixirica Tecnologias'],
            'publisher' => ['@type' => 'Organization', 'name' => 'Pixirica Tecnologias'],
        ]);

        $graphNodes[] = [
            '@type' => 'SoftwareApplication',
            '@id' => $baseUrl . '/#software',
            'name' => 'Pedido Feito',
            'alternateName' => 'Pedido Feito 2.0',
            'applicationCategory' => 'BusinessApplication',
            'operatingSystem' => 'Web, Windows, Linux, Android, iOS',
            'url' => $baseUrl . '/',
            'image' => [$ogCover, $ogSquare],
            'featureList' => 'Cardápio Digital Próprio 0% Comissão, Atendimento WhatsApp 24h com IA (texto, áudio e imagem), PDV Frente de Caixa, Mapa de Salão e QR Mesa, App Garçom, KDS Cozinha, Despacho WhatsApp com Rota Google Maps para Motoboys, Blindagem de Caixa Box Lock, Calculadora CMV, Cashback e Cupons, Integração PIX/Cartão Mercado Pago e iFood API + Webhooks',
            'offers' => [
                '@type' => 'AggregateOffer',
                'lowPrice' => '120.00',
                'highPrice' => '300.00',
                'priceCurrency' => 'BRL',
                'offerCount' => '3',
                'description' => 'Plano Único por faturamento de R$ 120 a R$ 300/mês com 15 dias grátis e 0% de comissão por pedido',
            ],
            'creator' => ['@type' => 'Organization', 'name' => 'Pixirica Tecnologias'],
            'publisher' => ['@type' => 'Organization', 'name' => 'Pixirica Tecnologias'],
        ];

        $graphNodes[] = [
            '@type' => 'FAQPage',
            '@id' => $baseUrl . '/#faq',
            'mainEntity' => [
                [
                    '@type' => 'Question',
                    'name' => 'O Pedido Feito cobra comissão por pedido no cardápio digital?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'Não. Todos os pedidos feitos pelo seu cardápio digital próprio ou pelo WhatsApp têm 0% de comissão. Você paga apenas o Plano Único mensal conforme o faturamento (de R$ 120 a no máximo R$ 300/mês).',
                    ],
                ],
                [
                    '@type' => 'Question',
                    'name' => 'Como funciona o atendimento automático no WhatsApp com IA?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'A Maya IA atende seus clientes 24 horas por dia no WhatsApp oficial (Coexy/Meta), entende áudios e textos, monta pizzas com múltiplos sabores, sugere adicionais, envia o PIX dinâmico e lança o pedido direto no Kanban e no KDS.',
                    ],
                ],
                [
                    '@type' => 'Question',
                    'name' => 'O sistema funciona para salão, garçom, PDV e impressão térmica?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'Sim. O Pedido Feito 2.0 inclui Mapa Visual de Salão, App do Garçom, QR Code na mesa, PDV balcão, KDS para cozinha e Agente de Impressão ESC/POS compatível com impressoras térmicas 58mm e 80mm USB ou TCP/IP.',
                    ],
                ],
                [
                    '@type' => 'Question',
                    'name' => 'Posso testar gratuitamente antes de contratar?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'Sim, você tem 15 dias de teste gratuito com todos os recursos e os 11 agentes de IA liberados, sem precisar cadastrar cartão de crédito e sem multa de cancelamento.',
                    ],
                ],
            ],
        ];

        if (! empty($customBreadcrumbs) && is_array($customBreadcrumbs)) {
            $graphNodes[] = [
                '@type' => 'BreadcrumbList',
                'itemListElement' => collect($customBreadcrumbs)->values()->map(fn ($b, $idx) => [
                    '@type' => 'ListItem',
                    'position' => $idx + 1,
                    'name' => $b['name'],
                    'item' => $b['url'],
                ])->all(),
            ];
        }
    } elseif ($isPublicMenu) {
        $graphNodes[] = [
            '@type' => 'FAQPage',
            '@id' => $baseUrl . '/#faq',
            'mainEntity' => [
                [
                    '@type' => 'Question',
                    'name' => 'Como montar uma pizza com múltiplos sabores no cardápio digital?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'Selecione a opção de montar pizza, escolha o tamanho Grande (até 3 sabores) ou Broto, personalize os ingredientes por fração e adicione borda recheada opcional.',
                    ],
                ],
                [
                    '@type' => 'Question',
                    'name' => 'Quais formas de pagamento estão disponíveis no pedido online?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'Aceitamos PIX dinâmico online com confirmação automática, cartão de crédito e opções presenciais na entrega ou retirada conforme configuração da loja.',
                    ],
                ],
            ],
        ];
    }
    $jsonLdPayload = json_encode([
        '@context' => 'https://schema.org',
        '@graph' => $graphNodes,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
@endphp
<!DOCTYPE html>
<html class="dark" lang="pt-BR">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="color-scheme" content="light dark" />
    @if (! empty($googleSiteVerification))
        <meta name="google-site-verification" content="{{ $googleSiteVerification }}" />
    @endif
    <script>
        (function() {
            try {
                var isMenu = {{ ($isMenuSlugRoute || request()->is('menu*')) ? 'true' : 'false' }};
                var csMeta = document.querySelector('meta[name="color-scheme"]');
                if (isMenu) {
                    document.documentElement.classList.remove('light');
                    document.documentElement.classList.add('dark');
                    document.documentElement.setAttribute('data-theme', 'dark');
                    if (csMeta) csMeta.setAttribute('content', 'dark');
                } else {
                    var saved = localStorage.getItem('pf_theme');
                    var systemDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                    var t = (saved === 'light' || saved === 'dark') ? saved : (systemDark ? 'dark' : 'light');
                    document.documentElement.classList.remove('light', 'dark');
                    document.documentElement.classList.add(t);
                    document.documentElement.setAttribute('data-theme', t);
                    if (csMeta) csMeta.setAttribute('content', t);
                    var tcMeta = document.querySelector('meta[name="theme-color"]');
                    if (tcMeta) tcMeta.setAttribute('content', t === 'light' ? '#F4F5F7' : '#0D0D12');
                }
            } catch (e) {}
        })();
    </script>

    <title>{{ $seoTitle }}</title>
    <meta name="description" content="{{ $seoDescription }}" />
    <meta name="keywords" content="{{ $seoKeywords }}" />
    <meta name="author" content="Pixirica Tecnologias" />
    <meta name="creator" content="Pixirica Tecnologias" />
    <meta name="publisher" content="Pixirica Tecnologias" />
    <meta name="robots" content="{{ $isSeoIndexable ? 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1' : 'noindex, nofollow' }}" />

    @if ($isSeoIndexable)
        <link rel="canonical" href="{{ $canonicalUrl }}" />
        <link rel="alternate" hreflang="pt-BR" href="{{ $canonicalUrl }}" />
        <link rel="alternate" hreflang="x-default" href="{{ $canonicalUrl }}" />

        {{-- Geo-SEO Local --}}
        <meta name="geo.region" content="BR-{{ $gbpState }}" />
        <meta name="geo.placename" content="{{ $gbpCity }}, Rio Grande do Sul, Brasil" />
        <meta name="geo.position" content="{{ $gbpLat }};{{ $gbpLng }}" />
        <meta name="ICBM" content="{{ $gbpLat }}, {{ $gbpLng }}" />

        {{-- OpenGraph (WhatsApp / Instagram / Facebook / LinkedIn) & SERP Thumbnail --}}
        <meta name="thumbnail" content="{{ $ogSquare }}" />
        <link rel="image_src" href="{{ $ogCover }}" />
        <meta property="og:type" content="website" />
        <meta property="og:locale" content="pt_BR" />
        <meta property="og:site_name" content="Pedido Feito" />
        <meta property="og:title" content="{{ $seoTitle }}" />
        <meta property="og:description" content="{{ $seoDescription }}" />
        <meta property="og:url" content="{{ $canonicalUrl }}" />
        <meta property="og:image" content="{{ $ogCover }}" />
        <meta property="og:image:secure_url" content="{{ $ogCover }}" />
        <meta property="og:image:type" content="image/jpeg" />
        <meta property="og:image:width" content="1200" />
        <meta property="og:image:height" content="630" />
        <meta property="og:image" content="{{ $ogSquare }}" />
        <meta property="og:image:type" content="image/jpeg" />
        <meta property="og:image:width" content="600" />
        <meta property="og:image:height" content="600" />

        {{-- Twitter Card --}}
        <meta name="twitter:card" content="summary_large_image" />
        <meta name="twitter:title" content="{{ $seoTitle }}" />
        <meta name="twitter:description" content="{{ $seoDescription }}" />
        <meta name="twitter:image" content="{{ $ogCover }}" />
    @endif

    {{-- Favicons & PWA Manifest (Clean stable URLs, 48px multiples for Google Favicon Crawler) --}}
    <link rel="icon" href="/favicon.ico" sizes="48x48" />
    <link rel="icon" href="/favicon-48x48.png" type="image/png" sizes="48x48" />
    <link rel="icon" href="/favicon-192x192.png" type="image/png" sizes="192x192" />
    <link rel="icon" href="/icon.png" type="image/png" sizes="512x512" />
    <link rel="shortcut icon" href="/favicon.ico" />
    <link rel="apple-touch-icon" href="/apple-touch-icon.png" sizes="180x180" />
    <link rel="manifest" href="{{ $manifestHref }}" />
    <meta name="theme-color" content="{{ $themeColor }}" />
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-title" content="{{ $appleTitle }}" />
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent" />

    {{-- Non-blocking Google Fonts (Material Symbols only loaded outside public landing pages to save 1.12 MB) --}}
    <link href="https://fonts.googleapis.com" rel="preconnect" />
    <link crossorigin href="https://fonts.gstatic.com" rel="preconnect" />
    @if ($isLandingPage)
        <link rel="preload" as="image" type="image/webp" href="/images/brand/parts/hero-body.webp" fetchpriority="high" />
        <link
            href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Fraunces:ital,wght@1,500;1,600&family=JetBrains+Mono:wght@500;600&display=swap"
            rel="stylesheet"
            media="print"
            onload="this.media='all'"
        />
        <noscript>
            <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Fraunces:ital,wght@1,500;1,600&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet" />
        </noscript>
    @else
        <link
            href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Fraunces:ital,wght@1,500;1,600&family=JetBrains+Mono:wght@500;600&family=Work+Sans:wght@400;500;600;700&display=swap"
            rel="stylesheet"
            media="print"
            onload="this.media='all'"
        />
        <link
            href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap"
            rel="stylesheet"
            media="print"
            onload="this.media='all'"
        />
        <noscript>
            <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Fraunces:ital,wght@1,500;1,600&family=JetBrains+Mono:wght@500;600&family=Work+Sans:wght@400;500;600;700&display=swap" rel="stylesheet" />
            <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet" />
        </noscript>
    @endif

    @if (! empty($primaryGoogleTagId))
        <!-- Google tag (gtag.js) — queued immediately, script loaded on first interaction or idle after load to keep TBT near zero -->
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());
            @foreach ($googleTagIds as $gTagId)
                gtag('config', @js($gTagId));
            @endforeach
            (function() {
                var loaded = false;
                function loadGtagScript() {
                    if (loaded) return;
                    loaded = true;
                    var s = document.createElement('script');
                    s.async = true;
                    s.src = 'https://www.googletagmanager.com/gtag/js?id={{ $primaryGoogleTagId }}';
                    document.head.appendChild(s);
                }
                window.__pfLoadGtag = loadGtagScript;
                ['pointerdown', 'keydown', 'scroll', 'touchstart', 'mousemove'].forEach(function(evt) {
                    window.addEventListener(evt, loadGtagScript, { once: true, passive: true });
                });
                window.addEventListener('load', function() {
                    setTimeout(loadGtagScript, 3500);
                }, { once: true });
            })();
            window.pfTrackEvent = function(eventName, params) {
                try {
                    if (typeof window.__pfLoadGtag === 'function') window.__pfLoadGtag();
                    if (typeof window.gtag === 'function') {
                        window.gtag('event', eventName, params || {});
                    }
                } catch (e) {}
            };
        </script>
        @if (! empty($googleAdsId))
            <!-- Google tag (gtag.js) event - Solicitar cotação & Assinatura conversion helpers -->
            <script>
                function gtagSendEvent(url) {
                    if (typeof window.__pfLoadGtag === 'function') window.__pfLoadGtag();
                    var callback = function () {
                        if (typeof url === 'string' && url) {
                            window.location = url;
                        }
                    };
                    gtag('event', 'ads_conversion_Solicitar_cota_o_1', {
                        'event_callback': callback,
                        'event_timeout': 2000
                    });
                    return false;
                }

                function gtag_report_conversion(url) {
                    if (typeof window.__pfLoadGtag === 'function') window.__pfLoadGtag();
                    var callback = function () {
                        if (typeof(url) !== 'undefined' && url) {
                            window.location = url;
                        }
                    };
                    gtag('event', 'conversion', {
                        'send_to': 'AW-18593867153/K6VnCNbalscdEJHLn6JF',
                        'event_callback': callback
                    });
                    return false;
                }
            </script>
        @endif
    @endif

    @if ($isPublicMenu)
        <script type="application/ld+json">{!! $jsonLdPayload !!}</script>
    @endif

    @viteReactRefresh
    @vite('resources/js/app.jsx')
    @inertiaHead
</head>
<body>
    @inertia
    @if ($isPublicMenu)
        <noscript>
            <section aria-label="Informações do Pedido Feito">
                <h1>Pedido Feito — Sistema de Delivery, Cardápio Digital, Salão, PDV e IA</h1>
                <img src="/images/og-cover.jpg" width="1200" height="630" alt="Pedido Feito — Sistema de Delivery 0% Comissão, Cardápio Digital, PDV, Salão e IA no WhatsApp" />
                <p>Plataforma completa para restaurantes, pizzarias, hamburguerias e lanchonetes operarem com canal próprio de vendas (0% de comissão), atendimento automatizado no WhatsApp 24h com IA, PDV frente de caixa, mapa visual de salão com QR Code por mesa, App do Garçom, monitor de cozinha KDS, despacho de motoboys com rota Google Maps via WhatsApp, blindagem financeira de caixa (Box Lock) e calculadora de CMV.</p>
                <h2>Principais Recursos do Sistema para Restaurantes e Pizzarias</h2>
                <ul>
                    <li>Cardápio digital próprio multilíngue (Português, Inglês e Espanhol) com montador de pizzas até 3 sabores, bordas recheadas, cupons inteligentes e cashback automático.</li>
                    <li>Atendimento 24h no WhatsApp com a Maya IA: interpreta áudios e textos, sugere adicionais, gera PIX dinâmico Mercado Pago e lança o pedido direto no Gestor Kanban e no KDS.</li>
                    <li>Gestão completa de salão e balcão: PDV ágil, mapa de mesas, comanda eletrônica no celular do garçom, taxa de serviço opcional e impressão térmica ESC/POS em 58mm ou 80mm.</li>
                    <li>Time de 11 Agentes de IA integrados: Maya (WhatsApp), Bia (Gestora), Clara (Cardápio), Enzo (Checkout), Lucas (KDS), Theo (Meta Ads), Samuel (Motoboys), Lorena (Recuperação), Davi (Financeiro/CMV), Otávio (Salão) e Rafael (Suporte).</li>
                    <li>Plano Único transparente por faturamento: mínimo de R$ 120/mês até R$ 3.000 de faturamento, 4% entre R$ 3.000 e R$ 7.500, e teto fixo de R$ 300/mês com 15 dias grátis e 0% de comissão.</li>
                </ul>
                <h2>Comparativo: Canal Próprio Pedido Feito 2.0 vs Marketplaces</h2>
                <table>
                    <thead>
                        <tr><th>Recurso Operacional</th><th>Pedido Feito 2.0</th><th>Marketplaces Tradicionais</th></tr>
                    </thead>
                    <tbody>
                        <tr><td>Comissão por pedido próprio</td><td>0% de comissão</td><td>12% a 27% por pedido</td></tr>
                        <tr><td>Atendimento WhatsApp 24h com IA</td><td>Nativo (Maya IA + Coexy/Meta)</td><td>Não possui</td></tr>
                        <tr><td>PDV, Salão, QR Mesa, Garçom e KDS</td><td>Tudo integrado em tempo real</td><td>Não possui</td></tr>
                        <tr><td>Blindagem de Caixa (Box Lock) e CMV</td><td>Auditoria e controle de margem</td><td>Não possui</td></tr>
                        <tr><td>Base de clientes, Cashback e Disparos</td><td>100% do restaurante</td><td>Base retida na plataforma</td></tr>
                    </tbody>
                </table>
                <h2>Perguntas Frequentes (FAQ)</h2>
                <p><strong>O Pedido Feito cobra taxa por pedido?</strong> Não. Todos os pedidos no cardápio digital próprio e no WhatsApp têm 0% de comissão.</p>
                <p><strong>Posso testar grátis antes de assinar?</strong> Sim, são 15 dias grátis sem cartão de crédito e sem multa de cancelamento.</p>
                <p><strong>Onde fica a sede e qual o contato?</strong> Desenvolvido por Pixirica Tecnologias em Torres - RS, Brasil. Atendimento via WhatsApp: +55 (51) 99700-4458.</p>
            </section>
        </noscript>
    @endif
</body>
</html>

@php
    $host = strtolower((string) request()->getHost());
    $isTenantSubdomain = str_ends_with($host, '.pedidofeito.tech')
        && ! in_array($host, ['pedidofeito.tech', 'www.pedidofeito.tech'], true);
    $isMenuSlugRoute = request()->routeIs('customer-menu.*');
    $isLandingPage = ! $isTenantSubdomain && ! $isMenuSlugRoute && (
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
    $isPublicMenu = $isLandingPage || $isTenantSubdomain || $isMenuSlugRoute || request()->is('menu*');
    $isSeoIndexable = $isPublicMenu || $isAuthPage;
    $intendedUrl = (string) session('url.intended', '');
    $isWaiterApp = request()->is('waiter*')
        || (request()->is('login') && (request()->query('app') === 'waiter' || str_contains($intendedUrl, '/waiter')));
    $manifestHref = $isWaiterApp
        ? '/manifest-waiter.webmanifest?v=1'
        : ($isPublicMenu ? '/manifest.webmanifest?v=2' : '/manifest-staff.webmanifest?v=1');
    $themeColor = $isWaiterApp ? '#8B5CF6' : ($isLandingPage ? '#7C3AED' : '#0D0D12');
    $appleTitle = $isWaiterApp ? 'Garçom' : 'Pedido Feito';
    $baseUrl = rtrim(config('app.url', 'https://pedidofeito.tech'), '/');
    $canonicalUrl = $baseUrl . (request()->getPathInfo() === '/' ? '/' : request()->getPathInfo());
    $seoTitle = $customSeoTitle ?? ($isLandingPage
        ? 'Pedido Feito 2.0 | Sistema de Delivery, Salão e IA'
        : ($isAuthPage
            ? 'Entrar no Pedido Feito | Painel Delivery, Salão e IA 2.0'
            : 'Pedido Feito 2.0 | Cardápio Digital Online e Delivery'));
    $seoDescription = $customSeoDescription ?? ($isLandingPage
        ? 'Sistema de delivery próprio, cardápio digital, PDV, salão e agentes de IA no WhatsApp com 0% de comissão em Torres-RS por Pixirica Tecnologias.'
        : ($isAuthPage
            ? 'Acesse o painel Pedido Feito por e-mail ou celular para gerenciar delivery, PDV, cozinha, mesas e agentes de IA. Pixirica Tecnologias.'
            : 'Faça seu pedido online pelo Cardápio Digital Pedido Feito com pagamento via PIX instantâneo, entrega rápida, retirada e cashback. Pixirica Tecnologias.'));
    $ogCover = $baseUrl . '/images/og-cover.jpg';
    $ogSquare = $baseUrl . '/images/og-square.jpg';
@endphp
<!DOCTYPE html>
<html class="dark" lang="pt-BR">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0" />
    <script>
        (function() {
            try {
                var isMenu = {{ ($isTenantSubdomain || $isMenuSlugRoute || request()->is('menu*')) ? 'true' : 'false' }};
                if (isMenu) {
                    document.documentElement.classList.remove('light');
                    document.documentElement.classList.add('dark');
                    document.documentElement.setAttribute('data-theme', 'dark');
                } else {
                    var t = localStorage.getItem('pf_theme') || 'dark';
                    document.documentElement.classList.remove('light', 'dark');
                    document.documentElement.classList.add(t);
                    document.documentElement.setAttribute('data-theme', t);
                }
            } catch (e) {}
        })();
    </script>

    <title data-inertia>{{ $seoTitle }}</title>
    <meta name="description" content="{{ $seoDescription }}" />
    <meta name="author" content="Pixirica Tecnologias" />
    <meta name="creator" content="Pixirica Tecnologias" />
    <meta name="publisher" content="Pixirica Tecnologias" />
    <meta name="robots" content="{{ $isSeoIndexable ? 'index, follow' : 'noindex, nofollow' }}" />

    @if ($isSeoIndexable)
        <link rel="canonical" href="{{ $canonicalUrl }}" />
        <link rel="alternate" hreflang="pt-BR" href="{{ $canonicalUrl }}" />
        <link rel="alternate" hreflang="x-default" href="{{ $canonicalUrl }}" />

        {{-- Geo-SEO Local --}}
        <meta name="geo.region" content="BR-RS" />
        <meta name="geo.placename" content="Torres, Rio Grande do Sul, Brasil" />
        <meta name="geo.position" content="-29.3389;-49.7267" />
        <meta name="ICBM" content="-29.3389, -49.7267" />

        {{-- OpenGraph (WhatsApp / Instagram / Facebook / LinkedIn) --}}
        <meta property="og:type" content="website" />
        <meta property="og:locale" content="pt_BR" />
        <meta property="og:site_name" content="Pedido Feito 2.0" />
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

    {{-- Favicons & PWA Manifest --}}
    <link rel="icon" href="/favicon.ico?v=4" sizes="any" />
    <link rel="icon" href="/icon.png?v=4" type="image/png" />
    <link rel="shortcut icon" href="/favicon.ico?v=4" />
    <link rel="apple-touch-icon" href="/apple-touch-icon.png?v=4" />
    <link rel="manifest" href="{{ $manifestHref }}" />
    <meta name="theme-color" content="{{ $themeColor }}" />
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-title" content="{{ $appleTitle }}" />
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent" />

    {{-- Google Fonts: DM Sans, Fraunces (Editorial Italic), JetBrains Mono & Work Sans --}}
    <link href="https://fonts.googleapis.com" rel="preconnect" />
    <link crossorigin href="https://fonts.gstatic.com" rel="preconnect" />
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400..700;1,9..40,400..700&family=Fraunces:ital,opsz,wght@1,9..144,500;1,9..144,600&family=JetBrains+Mono:wght@500;600&family=Work+Sans:wght@400;500;600;700&display=swap" rel="stylesheet" />

    {{-- Material Symbols Outlined Icons --}}
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet" />

    @if ($isPublicMenu)
        <script type="application/ld+json">
        {!! json_encode([
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    '@id' => $baseUrl . '/#organization',
                    'name' => 'Pedido Feito',
                    'url' => $baseUrl . '/',
                    'logo' => $baseUrl . '/icon.png',
                    'contactPoint' => [
                        '@type' => 'ContactPoint',
                        'telephone' => '+55-51-99700-4459',
                        'contactType' => 'customer service',
                        'areaServed' => 'BR',
                        'availableLanguage' => ['Portuguese', 'English', 'Spanish'],
                    ],
                    'address' => [
                        '@type' => 'PostalAddress',
                        'addressLocality' => 'Torres',
                        'addressRegion' => 'RS',
                        'addressCountry' => 'BR',
                    ],
                    'creator' => ['@type' => 'Organization', 'name' => 'Pixirica Tecnologias'],
                    'publisher' => ['@type' => 'Organization', 'name' => 'Pixirica Tecnologias'],
                ],
                [
                    '@type' => 'WebSite',
                    '@id' => $baseUrl . '/#website',
                    'url' => $baseUrl . '/',
                    'name' => 'Pedido Feito 2.0 — Sistema de Delivery, Salão e IA',
                    'publisher' => ['@type' => 'Organization', 'name' => 'Pixirica Tecnologias'],
                    'creator' => ['@type' => 'Organization', 'name' => 'Pixirica Tecnologias'],
                ],
                [
                    '@type' => 'SoftwareApplication',
                    '@id' => $baseUrl . '/#software',
                    'name' => 'Pedido Feito 2.0',
                    'applicationCategory' => 'BusinessApplication',
                    'operatingSystem' => 'Web, Android, iOS',
                    'url' => $baseUrl . '/',
                    'image' => $ogCover,
                    'offers' => [
                        '@type' => 'Offer',
                        'price' => '0',
                        'priceCurrency' => 'BRL',
                        'description' => 'Teste gratuito por 15 dias com 0% de comissão por pedido',
                    ],
                    'creator' => ['@type' => 'Organization', 'name' => 'Pixirica Tecnologias'],
                    'publisher' => ['@type' => 'Organization', 'name' => 'Pixirica Tecnologias'],
                ],
                [
                    '@type' => 'FAQPage',
                    '@id' => $baseUrl . '/#faq',
                    'mainEntity' => [
                        [
                            '@type' => 'Question',
                            'name' => 'Como montar uma pizza com múltiplos sabores no cardápio digital?',
                            'acceptedAnswer' => [
                                '@type' => 'Answer',
                                'text' => 'Selecione a opção de montar pizza, escolha o tamanho Grande (até 3 sabores) ou Broto (1 sabor), personalize os ingredientes por fração e adicione borda recheada opcional.',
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
                        [
                            '@type' => 'Question',
                            'name' => 'Como acompanhar o status do pedido após finalizar?',
                            'acceptedAnswer' => [
                                '@type' => 'Answer',
                                'text' => 'Após confirmar o pedido, você acompanha em tempo real as etapas de recebimento, preparo na cozinha e entrega diretamente pela página de pedidos.',
                            ],
                        ],
                    ],
                ],
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
        </script>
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
                <h2>Pedido Feito 2.0 — Sistema de Delivery, Salão, PDV e IA</h2>
                <p>Plataforma completa para restaurantes e pizzarias com cardápio digital próprio (0% de comissão), pagamento via PIX online, PDV, salão, KDS e 11 agentes de IA.</p>
                <ul>
                    <li>Cardápio digital próprio com montador de pizzas, cupons e cashback.</li>
                    <li>Delivery por bairro, retirada no balcão e consumo na mesa com QR Code.</li>
                    <li>Acompanhamento de preparo em tempo real no KDS e despacho para motoboys.</li>
                </ul>
                <table>
                    <thead>
                        <tr><th>Módulo</th><th>Benefício</th><th>Comissão</th></tr>
                    </thead>
                    <tbody>
                        <tr><td>Cardápio Digital &amp; Delivery</td><td>Canal próprio com PIX instantâneo</td><td>0%</td></tr>
                        <tr><td>PDV, Salão &amp; 11 IAs</td><td>Operação completa e atendimento 24h</td><td>0%</td></tr>
                    </tbody>
                </table>
                <p>Desenvolvido por Pixirica Tecnologias.</p>
            </section>
        </noscript>
    @endif
</body>
</html>

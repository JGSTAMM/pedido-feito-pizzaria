export const MEGA_MENU_COLUMNS = [
    {
        title: 'Pedido entrando sozinho',
        icon: 'chat_bubble_outline',
        items: [
            {
                slug: 'time-de-agentes',
                title: 'Seu time de agentes',
                subtitle: 'Onze agentes no trabalho pesado por você',
                icon: 'groups',
            },
            {
                slug: 'atendimento-whatsapp',
                title: 'Atendimento no WhatsApp 24h',
                subtitle: 'A Maya fecha o pedido enquanto você janta',
                icon: 'chat',
            },
            {
                slug: 'cardapio-digital',
                title: 'Cardápio digital próprio',
                subtitle: 'Montador de pizzas e 0% de comissão',
                icon: 'restaurant_menu',
            },
            {
                slug: 'trafego-pago',
                title: 'Cliente novo pelo tráfego pago',
                subtitle: 'O Theo anuncia, você vê o pedido chegar',
                icon: 'trending_up',
            },
        ],
    },
    {
        title: 'Cliente que volta sempre',
        icon: 'favorite_border',
        items: [
            {
                slug: 'disparos-whatsapp',
                title: 'Disparos no WhatsApp',
                subtitle: 'Uma mensagem e o cliente pede de novo',
                icon: 'send',
            },
            {
                slug: 'recuperador-clientes',
                title: 'Recuperador de clientes',
                subtitle: 'Aquele cliente que sumiu volta pra casa',
                icon: 'autorenew',
            },
            {
                slug: 'programa-fidelidade',
                title: 'Programa de fidelidade',
                subtitle: 'Cashback que faz ele escolher você de novo',
                icon: 'stars',
            },
            {
                slug: 'cupons-inteligentes',
                title: 'Cupom na hora da fome',
                subtitle: 'O empurrão certo, com a margem protegida',
                icon: 'percent',
            },
        ],
    },
    {
        title: 'Seu lucro à vista',
        icon: 'show_chart',
        items: [
            {
                slug: 'relatorios-lucro',
                title: 'Relatórios de lucro & Box Lock',
                subtitle: 'Descubra qual prato paga o seu sonho',
                icon: 'bar_chart',
            },
            {
                slug: 'gestor-pedidos',
                title: 'Seu delivery ao vivo',
                subtitle: 'Kanban 5 etapas, KDS e rotas motoboys',
                icon: 'schedule',
            },
            {
                slug: 'gestao-restaurante',
                title: 'Gestão do restaurante',
                subtitle: 'Salão, QR Mesa, App Garçom e impressoras',
                icon: 'storefront',
            },
        ],
    },
];

export const FEATURE_PAGES = {
    'time-de-agentes': {
        slug: 'time-de-agentes',
        eyebrow: 'SEU TIME DE AGENTES',
        headline: 'Onze agentes trabalhando.',
        headlineAccent: 'O chefe é você.',
        subtitle:
            'Atendimento no WhatsApp, tráfego pago, cardápio, cozinha (KDS), logística de motoboys, reconquista de clientes, caixa blindado e suporte operando juntos todo dia.',
        agentId: 'bia',
        mascotVariant: 'hero',
        videoSrc: '/videos/features/time-de-agentes.mp4',
        highlights: [
            'Cada agente domina um setor inteiro do restaurante',
            'Conversa em tempo real com os números reais da sua loja',
            'Nada muda no cardápio, preço ou turno sem sua aprovação',
        ],
        steps: [
            {
                num: '01',
                title: 'Pergunte direto para o agente',
                desc: 'Escolha quem cuida do setor — WhatsApp, Meta Ads, Cozinha ou Caixa — e peça um relatório na hora.',
            },
            {
                num: '02',
                title: 'Ações sugeridas com contexto',
                desc: 'Os agentes cruzam pedidos, horários de pico e estoque para propor campanhas, alertas e metas.',
            },
            {
                num: '03',
                title: 'Execução automática 24 horas',
                desc: 'Quando você aprova, os pedidos entram no Kanban, disparam no WhatsApp e atualizam o painel sozinhos.',
            },
        ],
        comparisonLeftTitle: 'Time de 11 IAs Pedido Feito',
        comparisonRightTitle: 'Operação Manual / Planilhas',
        comparisonRows: [
            { topic: 'Cobertura', us: '11 especialistas trabalhando juntos 24h por dia', them: 'Você acumulando caixa, WhatsApp, cozinha e entrega' },
            { topic: 'Respostas', us: 'Consultam pedidos, CMV e recorrência em segundos', them: 'Horas garimpando relatórios e anotações' },
            { topic: 'Custo extra', us: 'Incluído no Plano Único a partir de R$ 120/mês', them: 'Ferramentas separadas cobradas à parte' },
        ],
        relatedSlugs: ['atendimento-whatsapp', 'gestor-pedidos', 'relatorios-lucro'],
    },
    'atendimento-whatsapp': {
        slug: 'atendimento-whatsapp',
        eyebrow: 'ATENDIMENTO NO WHATSAPP 24H',
        headline: 'Nenhum cliente esperando.',
        headlineAccent: 'Nenhuma noite perdida.',
        subtitle:
            'A Maya responde cada cliente na hora, entende áudio e texto, tira dúvidas sobre ingredientes e fecha o pedido com PIX automático sem depender de menu de botão engessado.',
        agentId: 'maya',
        mascotVariant: 'celular',
        videoSrc: '/videos/features/atendimento-whatsapp.mp4',
        highlights: [
            'Responde sexta lotada, madrugada e feriado sem fila de espera',
            'Entende áudios, trocas de ingredientes e sugere bordas e bebidas',
            'Envia o link do cardápio e cobra via PIX integrado ao Kanban',
        ],
        steps: [
            {
                num: '01',
                title: 'Cliente chama no seu WhatsApp',
                desc: 'Com o tom de voz da sua marca, a Maya dá boas-vindas e interpreta o que o cliente pediu.',
            },
            {
                num: '02',
                title: 'Cardápio e adicionais inteligentes',
                desc: 'Sugere sabores meio a meio, borda recheada ou refrigerante gelado aumentando o ticket médio.',
            },
            {
                num: '03',
                title: 'Pedido aprovado cai direto na cozinha',
                desc: 'Após pagamento no PIX ou escolha na entrega, a comanda vai automática para o Kanban e impressora.',
            },
        ],
        comparisonLeftTitle: 'A Maya IA do Pedido Feito',
        comparisonRightTitle: 'Chatbot tradicional de botão (1, 2, 3)',
        comparisonRows: [
            { topic: 'Conversa', us: 'Entende o que o cliente quis dizer, até em áudio', them: 'Saiu do roteiro numérico, o cliente fica travado' },
            { topic: 'Jeito de falar', us: 'Fala com a identidade e acolhimento da sua loja', them: 'Mensagem fria e robotizada igual à de qualquer loja' },
            { topic: 'Imprevistos', us: 'Resolve troca de sabor, entrega ou dúvida na hora', them: 'Empurra o problema para o atendente no balcão' },
            { topic: 'Conexão', us: 'Integrada ao estoque, cardápio digital e KDS', them: 'Não fecha pedido nem confere disponibilidade' },
        ],
        relatedSlugs: ['cardapio-digital', 'disparos-whatsapp', 'recuperador-clientes'],
    },
    'cardapio-digital': {
        slug: 'cardapio-digital',
        eyebrow: 'CARDÁPIO DIGITAL PRÓPRIO',
        headline: 'Um cardápio que é',
        headlineAccent: 'só seu.',
        subtitle:
            'No seu link próprio, rápido até no 4G fraco, com montador de pizzas de até 3 sabores, fotos apetitosas, pedido agendado e 0% de comissão por venda.',
        agentId: 'enzo',
        mascotVariant: 'saboroso',
        videoSrc: '/videos/features/cardapio-digital.mp4',
        highlights: [
            '0% de comissão sobre cada pedido no canal próprio',
            'Montador híbrido de pizzas (1 a 3 sabores + borda recheada)',
            'Checkout com PIX online instantâneo, cartão e cashback automático',
        ],
        steps: [
            {
                num: '01',
                title: 'Vitrine pensada para converter',
                desc: 'O Enzo destaca combos campeões de margem, stories de ofertas e adicionais irresistíveis.',
            },
            {
                num: '02',
                title: 'Bairros e taxas calculadas na hora',
                desc: 'Seletor rápido de bairros calcula tempo estimado e frete exato sem erro no troco.',
            },
            {
                num: '03',
                title: 'Cliente acompanha tudo ao vivo',
                desc: 'Status atualizado passo a passo do recebimento até o motoboy sair para a entrega.',
            },
        ],
        comparisonLeftTitle: 'Cardápio Próprio Pedido Feito',
        comparisonRightTitle: 'Marketplaces (iFood / 99Food)',
        comparisonRows: [
            { topic: 'Comissão por pedido', us: '0% de comissão no seu canal próprio', them: '12% a 27% descontados de cada pedido' },
            { topic: 'Base de clientes', us: 'WhatsApp, histórico e cashback 100% seus', them: 'Dados ocultos e venda competindo com concorrentes' },
            { topic: 'Experiência mobile', us: 'Abre instantâneo no navegador sem baixar app', them: 'Exige download e divide atenção com promoções alheias' },
        ],
        livePreviewUrl: '/menu',
        livePreviewLabel: 'Ver cardápio demonstração ao vivo',
        relatedSlugs: ['atendimento-whatsapp', 'cupons-inteligentes', 'programa-fidelidade'],
    },
    'trafego-pago': {
        slug: 'trafego-pago',
        eyebrow: 'TRÁFEGO PAGO INTELIGENTE',
        headline: 'Cliente novo no bairro',
        headlineAccent: 'todo fim de semana.',
        subtitle:
            'O Theo configura e acompanha campanhas no Instagram e Facebook apontando direto para o seu cardápio 0% comissão com rastreamento Meta Pixel e UTM real.',
        agentId: 'theo',
        mascotVariant: 'prato',
        videoSrc: '/videos/features/trafego-pago.mp4',
        highlights: [
            'Anúncios geolocalizados no raio exato da sua área de entrega',
            'Meta Pixel & Google Tag Manager integrados para medir ROAS real',
            'Serviço opcional de tráfego do Theo a partir de R$ 60/semana',
        ],
        steps: [
            {
                num: '01',
                title: 'Escolha os pratos-isca da semana',
                desc: 'O Theo ajuda a destacar o combo mais desejado no horário em que o público decide o jantar.',
            },
            {
                num: '02',
                title: 'Direcione para o seu próprio link',
                desc: 'Quem clica no anúncio cai direto no seu cardápio digital — sem distrações de concorrentes.',
            },
            {
                num: '03',
                title: 'Acompanhe pedidos atribuídos',
                desc: 'Veja quantos pedidos vieram das campanhas e mantenha o cliente voltando sem pagar novo clique.',
            },
        ],
        comparisonLeftTitle: 'Tráfego Próprio com Theo IA',
        comparisonRightTitle: 'Impulsionamento Aleatório',
        comparisonRows: [
            { topic: 'Destino do clique', us: 'Cardápio próprio 0% taxa com rastreio de compra', them: 'Direct vazio ou link de marketplace com 27% de taxa' },
            { topic: 'Segmentação', us: 'Bairros exatos atendidos pelos seus motoboys', them: 'Impressões desperdiçadas fora da zona de entrega' },
            { topic: 'Mensuração', us: 'Eventos reais de visualização, carrinho e pedido PIX', them: 'Apenas curtidas sem saber se virou faturamento' },
        ],
        relatedSlugs: ['cardapio-digital', 'disparos-whatsapp', 'cupons-inteligentes'],
    },
    'disparos-whatsapp': {
        slug: 'disparos-whatsapp',
        eyebrow: 'DISPAROS INTELIGENTES NO WHATSAPP',
        headline: 'Uma mensagem na hora certa',
        headlineAccent: 'e a chapa volta a ferver.',
        subtitle:
            'Segmente clientes por frequência, prato favorito ou bairro e envie ofertas personalizadas no WhatsApp com o nome de cada cliente — zero spam e retorno mensurável.',
        agentId: 'lucas',
        mascotVariant: 'celular',
        videoSrc: '/videos/features/disparos-whatsapp.mp4',
        highlights: [
            'Segmentação por novos clientes, recorrentes e clientes em pausa',
            'Cupom rastreável para saber quantos reais cada disparo gerou',
            'Envio programado para quarta, quinta ou horários de menor movimento',
        ],
        steps: [
            {
                num: '01',
                title: 'Escolha quem deve receber a oferta',
                desc: 'Filtre quem pediu nos últimos 15 dias ou quem prefere pizza doce, combo família ou esfiha.',
            },
            {
                num: '02',
                title: 'Personalize copy + cupom protegido',
                desc: 'O texto sai com o primeiro nome do cliente e botão direto para o seu cardápio digital.',
            },
            {
                num: '03',
                title: 'Meça cada pedido convertido',
                desc: 'Confira taxa de leitura e faturamento retornado por campanha em tempo real.',
            },
        ],
        comparisonLeftTitle: 'Disparos Pedido Feito',
        comparisonRightTitle: 'Lista de transmissão manual',
        comparisonRows: [
            { topic: 'Segmentação', us: 'Automática por histórico real de pedidos e bairro', them: 'Disparo cego para contatos salvos sem contexto' },
            { topic: 'Conversão', us: 'Link direto pro cardápio + cupom rastreável', them: 'Cliente precisa perguntar preço e cardápio em PDF' },
            { topic: 'Retorno', us: 'Painel mostra pedidos gerados pela campanha', them: 'Impossível saber o lucro da ação' },
        ],
        relatedSlugs: ['recuperador-clientes', 'programa-fidelidade', 'cupons-inteligentes'],
    },
    'recuperador-clientes': {
        slug: 'recuperador-clientes',
        eyebrow: 'RECUPERADOR AUTOMÁTICO DE CLIENTES',
        headline: 'Aquele cliente que sumiu',
        headlineAccent: 'volta pra casa sozinho.',
        subtitle:
            'A Lorena monitora automaticamente quem costumava pedir com você e parou há 15, 30 ou 45 dias — enviando um convite cordial com cashback ou mimo para reativar a compra.',
        agentId: 'lorena',
        mascotVariant: 'prato',
        videoSrc: '/videos/features/recuperador-clientes.mp4',
        highlights: [
            'Detecção automática de clientes inativos sem precisar olhar planilha',
            'Resgate de carrinhos abandonados antes do cliente pedir em outro app',
            'Incentivo inteligente usando saldo de cashback ou cupom exclusivo',
        ],
        steps: [
            {
                num: '01',
                title: 'Identificação silenciosa de inativos',
                desc: 'Quando o intervalo habitual do cliente passa, ele entra na fila de reconquista da Lorena.',
            },
            {
                num: '02',
                title: 'Lembrete amigável com benefício real',
                desc: 'Mensagem com saldo de cashback acumulado ou condição especial de retorno.',
            },
            {
                num: '03',
                title: 'Freguês reativado no seu canal',
                desc: 'Você recupera receita que iria embora pagando 0% de comissão em plataformas terceiras.',
            },
        ],
        comparisonLeftTitle: 'Lorena Reconquista & CRM',
        comparisonRightTitle: 'Esperar o cliente lembrar',
        comparisonRows: [
            { topic: 'Detecção', us: 'Alerta e disparo automático por inatividade (+15d)', them: 'Você só percebe quando o faturamento cai' },
            { topic: 'Carrinhos perdidos', us: 'Abordagem rápida para concluir o checkout no PIX', them: 'Venda abandonada perdida sem ninguém saber' },
            { topic: 'Custo de reaquisição', us: 'Quase zero usando sua própria base CRM', them: 'Pagar anúncio ou taxa de iFood de novo pelo mesmo cliente' },
        ],
        relatedSlugs: ['programa-fidelidade', 'disparos-whatsapp', 'atendimento-whatsapp'],
    },
    'programa-fidelidade': {
        slug: 'programa-fidelidade',
        eyebrow: 'FIDELIDADE & CASHBACK AUTOMÁTICO',
        headline: 'Quem pede uma vez',
        headlineAccent: 'vira freguês da casa.',
        subtitle:
            'Cada compra acumula cashback ou pontos vinculados ao WhatsApp do cliente. Na próxima vez que bater a fome, ele prefere o seu cardápio porque já tem dinheiro esperando por lá.',
        agentId: 'lorena',
        mascotVariant: 'saboroso',
        videoSrc: '/videos/features/programa-fidelidade.mp4',
        highlights: [
            'Cashback percentual configurável com validade programada (ex.: 30 dias)',
            'Pontos por real gasto convertíveis em descontos ou prêmios exclusivos',
            'Saldo visível direto no checkout do cardápio digital',
        ],
        steps: [
            {
                num: '01',
                title: 'Defina percentual e validade',
                desc: 'Escolha devolver 5% em crédito na loja válido por 30 dias — simples e atrativo.',
            },
            {
                num: '02',
                title: 'Crédito cai automático após entrega',
                desc: 'Ao concluir o pedido, o cliente recebe aviso e sabe quanto ganhou para o próximo pedido.',
            },
            {
                num: '03',
                title: 'Resgate em 1 toque no checkout',
                desc: 'Sem cartãozinho de papel furado que sempre se perde: o crédito aparece na tela de compra.',
            },
        ],
        comparisonLeftTitle: 'Cashback Próprio Pedido Feito',
        comparisonRightTitle: 'Fidelidade em cartão de papel',
        comparisonRows: [
            { topic: 'Praticidade', us: 'Vinculado ao telefone/WhatsApp do cliente automaticamente', them: 'Cliente esquece ou perde o cartão impresso' },
            { topic: 'Urgência de volta', us: 'Prazo de validade estimula recompra no mesmo mês', them: 'Sem lembrete e sem prazo de vencimento' },
            { topic: 'Blindagem', us: 'Crédito aplicado direto nas regras configuradas por você', them: 'Risco de fraude ou erro no carimbo manual' },
        ],
        relatedSlugs: ['recuperador-clientes', 'cupons-inteligentes', 'cardapio-digital'],
    },
    'cupons-inteligentes': {
        slug: 'cupons-inteligentes',
        eyebrow: 'CUPONS NA HORA DA FOME',
        headline: 'Empurrão certo na venda,',
        headlineAccent: 'com margem protegida.',
        subtitle:
            'Crie cupons de desconto em reais, percentual ou frete grátis com pedido mínimo obrigatório, limite global de usos e validação automática no checkout antes do PIX.',
        agentId: 'rafael',
        mascotVariant: 'chef',
        videoSrc: '/videos/features/cupons-inteligentes.mp4',
        highlights: [
            'Pedido mínimo garantido para nunca dar desconto em pedido pequeno',
            'Controle de validade, limite de utilizações e primeira compra',
            'Código exibido estrategicamente na vitrine ou exclusivo para disparos',
        ],
        steps: [
            {
                num: '01',
                title: 'Configure regra de proteção',
                desc: 'Ex.: 10% OFF ou Frete Grátis apenas para pedidos acima de R$ 65,00.',
            },
            {
                num: '02',
                title: 'Divulgue nos canais certos',
                desc: 'Use na capa do cardápio digital, em anúncios do Theo ou nos envios segmentados.',
            },
            {
                num: '03',
                title: 'Auditado no relatório financeiro',
                desc: 'Veja quantos pedidos entraram pelo cupom e qual foi o ticket médio resultante.',
            },
        ],
        comparisonLeftTitle: 'Cupons Inteligentes Pedido Feito',
        comparisonRightTitle: 'Promoção sem trava em marketplace',
        comparisonRows: [
            { topic: 'Trava de margem', us: 'Pedido mínimo obrigatório e teto de uso controlados', them: 'Promoções forçadas somadas à comissão do app' },
            { topic: 'Abuso', us: 'Validação automática por código, validade e saldo', them: 'Conferência manual sujeita a erro no balcão' },
            { topic: 'Ticket médio', us: 'Cliente adiciona bebida ou borda para bater o mínimo', them: 'Desconto corrói a margem sem elevar o carrinho' },
        ],
        relatedSlugs: ['relatorios-lucro', 'programa-fidelidade', 'disparos-whatsapp'],
    },
    'relatorios-lucro': {
        slug: 'relatorios-lucro',
        eyebrow: 'RELATÓRIOS DE LUCRO & BOX LOCK',
        headline: 'Descubra qual prato paga o sonho.',
        headlineAccent: 'E blinde cada centavo do caixa.',
        subtitle:
            'O Davi audita faturamento líquido por canal, CMV dos insumos, taxas de entrega e protege o caixa com o Box Lock — impedindo fechamento do turno se houver comanda aberta.',
        agentId: 'davi',
        mascotVariant: 'hero',
        videoSrc: '/videos/features/relatorios-lucro.mp4',
        highlights: [
            'Box Lock: trava fechamento se existir mesa ou pedido sem acerto',
            'Sangria, suprimento e conferência separada (PIX, Cartão, Dinheiro)',
            'Calculadora de CMV integrada com histórico e exportação limpa',
        ],
        steps: [
            {
                num: '01',
                title: 'Abertura e movimentações rastreadas',
                desc: 'Cada sangria, troca de turno e pagamento em balcão ou PIX fica logado com operador.',
            },
            {
                num: '02',
                title: 'Auditoria automática antes de fechar',
                desc: 'O sistema verifica se todas as comandas do salão e motoboys já foram encerradas.',
            },
            {
                num: '03',
                title: 'Visão clara de lucro e CMV',
                desc: 'Compare vendas no canal próprio vs marketplaces e tome decisões sobre preços.',
            },
        ],
        comparisonLeftTitle: 'Box Lock & CMV Pedido Feito',
        comparisonRightTitle: 'Fechamento de caixa manual',
        comparisonRows: [
            { topic: 'Comandas esquecidas', us: 'Bloqueio inteligente avisa antes de fechar o turno', them: 'Prejuízo descoberto só dias depois' },
            { topic: 'Conferência PIX/Cartão', us: 'Conciliação automática por meio de pagamento', them: 'Soma manual de comprovantes em papel' },
            { topic: 'Margem real (CMV)', us: 'Calculadora e relatórios prontos no mesmo painel', them: 'Planilha desatualizada fora do sistema' },
        ],
        relatedSlugs: ['gestao-restaurante', 'gestor-pedidos', 'cupons-inteligentes'],
    },
    'gestor-pedidos': {
        slug: 'gestor-pedidos',
        eyebrow: 'SEU DELIVERY AO VIVO (KANBAN, KDS & ROTAS)',
        headline: 'Do pedido aprovado à entrega',
        headlineAccent: 'sem gritaria no balcão.',
        subtitle:
            'Painel Kanban de 5 etapas, tela KDS na cozinha organizada por tempo de espera com a Clara e despacho em 1 clique mandando o endereço + link Google Maps direto no WhatsApp do motoboy.',
        agentId: 'clara',
        mascotVariant: 'delivery',
        videoSrc: '/videos/features/gestor-pedidos.mp4',
        highlights: [
            'Kanban ao vivo: Em Análise, Em Preparo, Pronto, Em Entrega e Finalizados',
            'KDS na cozinha com alertas de tempo e modo Alta Demanda para picos',
            'Despacho 1 clique com o Otávio enviando link de rota Google Maps e troco no WhatsApp do motoboy',
        ],
        steps: [
            {
                num: '01',
                title: 'Pedido cai organizado com alerta sonoro',
                desc: 'Pedidos do WhatsApp, Cardápio, Salão e integrações chegam unificados no Kanban.',
            },
            {
                num: '02',
                title: 'Cozinha vê exatamente o que preparar',
                desc: 'Tela KDS e impressão na praça certa sem papelzinho rasgado ou perdido.',
            },
            {
                num: '03',
                title: 'Motoboy sai com link da rota e acerto pronto',
                desc: 'O entregador recebe link do Google Maps no WhatsApp e você fecha o repasse de taxas sem calculadora.',
            },
        ],
        comparisonLeftTitle: 'Kanban + KDS + Motoboys Pedido Feito',
        comparisonRightTitle: 'Comandas soltas & grupos de WhatsApp',
        comparisonRows: [
            { topic: 'Fluxo na cozinha', us: 'Monitor KDS em tempo real com cronômetro de preparo', them: 'Papel pregado em espeto ou gritaria' },
            { topic: 'Despacho entrega', us: '1 clique envia pedido completo + link Google Maps no WhatsApp', them: 'Copiar e colar endereço manual no chat' },
            { topic: 'Acerto do entregador', us: 'Soma automática das corridas e taxas do turno', them: 'Conferir canhotos um por um de madrugada' },
        ],
        relatedSlugs: ['gestao-restaurante', 'relatorios-lucro', 'atendimento-whatsapp'],
    },
    'gestao-restaurante': {
        slug: 'gestao-restaurante',
        eyebrow: 'GESTÃO COMPLETA DO RESTAURANTE',
        headline: 'Salão, PDV, QR Mesa e Impressoras',
        headlineAccent: 'rodando no mesmo ritmo.',
        subtitle:
            'Controle mesas com mapa visual, App do Garçom sem aplicativo pesado, QR Code em cada mesa pro cliente pedir do celular, divisão de conta com 10% e impressão térmica ESC/POS.',
        agentId: 'samuel',
        mascotVariant: 'garcom',
        videoSrc: '/videos/features/gestao-restaurante.mp4',
        highlights: [
            'Mapa visual do salão mostrando mesas livres, ocupadas e aguardando conta',
            'App do Garçom leve e responsivo + QR Code individual por mesa',
            'Divisão de conta entre amigos, taxa de 10% e fila de impressão ESC/POS',
        ],
        steps: [
            {
                num: '01',
                title: 'Garçom ou cliente lança direto na mesa',
                desc: 'Seja pelo celular do garçom ou pelo QR Code da mesa, o item vai na hora pro bar e cozinha.',
            },
            {
                num: '02',
                title: 'PDV rápido para balcão e retirada',
                desc: 'Atendimento em 3 cliques no caixa com busca rápida e geração instantânea de QR PIX.',
            },
            {
                num: '03',
                title: 'Impressão automática sem estresse',
                desc: 'Suporte a impressoras térmicas 58mm/80mm com fila estável supervisionada pelo Samuel.',
            },
        ],
        comparisonLeftTitle: 'Salão & PDV Integrado Pedido Feito',
        comparisonRightTitle: 'Sistemas desconectados do delivery',
        comparisonRows: [
            { topic: 'Salão + Delivery', us: 'Mesmo estoque, mesmo KDS e mesmo fechamento de caixa', them: 'Dois sistemas que não conversam e duplicam trabalho' },
            { topic: 'Atendimento na mesa', us: 'App Garçom PWA + QR Mesa autoatendimento com PIX', them: 'Talão de papel e fila para digitar no caixa' },
            { topic: 'Impressão', us: 'Agente local ESC/POS 58mm e 80mm integrado', them: 'Travamentos de spooler na hora do movimento' },
        ],
        relatedSlugs: ['gestor-pedidos', 'relatorios-lucro', 'cardapio-digital'],
    },
};

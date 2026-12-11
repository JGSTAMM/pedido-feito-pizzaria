import { useEffect } from 'react';
import { Link } from '@inertiajs/react';

const TONE_BADGE_CLASSES = {
    emerald: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-300 border-emerald-500/30',
    amber: 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/30',
    rose: 'bg-rose-500/15 text-rose-600 dark:text-rose-300 border-rose-500/30',
    purple: 'bg-purple-500/15 text-purple-700 dark:text-purple-300 border-purple-500/30',
    sky: 'bg-sky-500/15 text-sky-700 dark:text-sky-300 border-sky-500/30',
    slate: 'bg-surface-hover text-text-muted border-border-subtle',
};

const TONE_KPI_VALUE_CLASSES = {
    emerald: 'text-emerald-600 dark:text-emerald-400',
    amber: 'text-amber-500 dark:text-amber-400',
    rose: 'text-rose-600 dark:text-rose-400',
    purple: 'text-purple-600 dark:text-purple-400',
    sky: 'text-sky-600 dark:text-sky-400',
    slate: 'text-text-main',
};

export const MASTER_SECTION_META = {
    attendance: {
        subtitle: 'WhatsApp IA, canais sociais, recuperador e automações.',
        hqSubtitle: 'Central omnichannel de leads B2B no WhatsApp, Instagram e Facebook.',
        itemMeta: {
            '/attendance?tab=configuracoes': { icon: 'smart_toy', desc: 'Maya IA, saudação e regras' },
            '/attendance?tab=conexoes': { icon: 'qr_code_scanner', desc: 'WhatsApp, Instagram e Messenger' },
            '/attendance?tab=informacoes': { icon: 'menu_book', desc: 'Base de dados e horários' },
            '/attendance?tab=recuperador': { icon: 'shopping_cart_checkout', desc: 'Carrinhos abandonados' },
            '/attendance?tab=contatos': { icon: 'contacts', desc: 'Contatos autorizados (Opt-in)' },
            '/attendance?tab=automacoes': { icon: 'auto_mode', desc: 'Pesquisa e pós-venda' },
            '/attendance?tab=bloqueio': { icon: 'block', desc: 'Números silenciados na IA' },
            '/attendance?tab=notificacoes': { icon: 'notifications_active', desc: 'Avisos de status WhatsApp' },
            '/ai-agents?tab=whatsapp': { icon: 'forum', desc: 'Conversas em tempo real' },
            '/ai-agents?tab=social': { icon: 'campaign', desc: 'Posts e redes sociais' },
        },
    },
    financial: {
        subtitle: 'Controle diário de caixa, sangrias e despesas fixas.',
        itemMeta: {
            '/cash-register': { icon: 'point_of_sale', desc: 'Abertura, fechamento e sangria' },
            '/expenses': { icon: 'receipt', desc: 'Contas a pagar e fornecedores' },
        },
    },
    menuEditor: {
        subtitle: 'Produtos, sabores, complementos, estoque e ficha técnica.',
        itemMeta: {
            '/products': { icon: 'restaurant_menu', desc: 'Itens, preços e categorias' },
            '/products?tab=complements': { icon: 'playlist_add', desc: 'Adicionais, bordas e extras' },
            '/products?tab=stock': { icon: 'inventory_2', desc: 'Pausar e controlar estoque' },
            '/products?tab=ingredients': { icon: 'kitchen', desc: 'Insumos e importação NF-e' },
            '/products?tab=consumption': { icon: 'calculate', desc: 'Consumo teórico por venda' },
            '/flavors': { icon: 'local_pizza', desc: 'Sabores tradicionais e doces' },
            '/sizes': { icon: 'straighten', desc: 'Tamanhos e limite de sabores' },
            '/products/banners': { icon: 'auto_awesome', desc: 'Banners promocionais com IA' },
        },
    },
    reports: {
        subtitle: 'Vendas, margem CMV, avaliações e base de clientes.',
        itemMeta: {
            '/dashboard': { icon: 'dashboard', desc: 'KPIs ao vivo de faturamento' },
            '/reports?tab=vendas': { icon: 'trending_up', desc: 'Faturamento, lucro e período' },
            '/reports?tab=qualidade': { icon: 'star', desc: 'Avaliações 1–5 estrelas' },
            '/reports?tab=cmv': { icon: 'pie_chart', desc: 'Custo de mercadoria e margem' },
            '/reports?tab=clientes': { icon: 'groups', desc: 'Base de clientes e CSV' },
            '/reports?tab=produtos': { icon: 'bar_chart', desc: 'Ranking mais vendidos' },
        },
    },
    marketing: {
        subtitle: 'Cupons, disparos WhatsApp, fidelidade e anúncios Meta.',
        hqSubtitle: 'Prospecção Google Places, disparos de leads e tráfego pago SaaS.',
        itemMeta: {
            '/marketing?tab=coupons': { icon: 'confirmation_number', desc: 'Cupons de desconto ativos' },
            '/marketing?tab=broadcasts': { icon: 'send', desc: 'Disparos segmentados WhatsApp' },
            '/marketing?tab=loyalty': { icon: 'loyalty', desc: 'Cashback e pontos fidelidade' },
            '/marketing?tab=traffic&sub=resultados': { icon: 'monitoring', desc: 'Resultados e ROAS Meta Ads' },
            '/marketing?tab=traffic&sub=criar': { icon: 'add_circle', desc: 'Criar campanha guiada por IA' },
            '/marketing?tab=prospector': { icon: 'travel_explore', desc: 'Buscar leads Google Places' },
        },
    },
    admin: {
        subtitle: 'Integrações em 1 clique, loja, entregas, impressoras e equipe.',
        hqSubtitle: 'Conexões oficiais do HQ, identidade e acessos da equipe.',
        itemMeta: {
            '/settings?tab=conexoes': { icon: 'hub', desc: 'Mercado Pago, Meta e Google' },
            '/settings': { icon: 'storefront', desc: 'Perfil, horários e entrega' },
            '/neighborhoods': { icon: 'map', desc: 'Bairros e taxas por região' },
            '/settings?tab=impressoras': { icon: 'print', desc: 'Agente térmico 58mm/80mm' },
            '/couriers': { icon: 'two_wheeler', desc: 'Cadastro de motoboys e rotas' },
            '/users': { icon: 'manage_accounts', desc: 'Logins, cargos e PIN' },
        },
    },
};

export default function NavMasterPanel({
    section,
    isHqMode = false,
    preview = null,
    loading = false,
    onClose,
}) {
    useEffect(() => {
        if (!section) return undefined;
        const onKeyDown = (event) => {
            if (event.key === 'Escape') {
                onClose?.();
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [section, onClose]);

    if (!section) return null;

    const meta = MASTER_SECTION_META[section.key] || { subtitle: '', itemMeta: {} };
    const subtitle = (isHqMode && meta.hqSubtitle) ? meta.hqSubtitle : meta.subtitle;
    const statusPill = preview?.status_pill || null;
    const kpis = Array.isArray(preview?.kpis) ? preview.kpis : [];
    const itemPreviews = preview?.items || {};
    const highlight = preview?.highlight || null;

    return (
        <section
            role="region"
            aria-label={`Painel ${section.label}`}
            className="flex-1 w-full max-w-[1440px] mx-auto px-5 sm:px-7 py-6 space-y-6"
        >
            {/* Section Title Header */}
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-3 min-w-0">
                    <div className="w-11 h-11 rounded-2xl bg-purple-500/12 border border-purple-500/25 text-purple-600 dark:text-purple-400 flex items-center justify-center shrink-0">
                        <span className="material-symbols-outlined text-[24px]">{section.icon}</span>
                    </div>
                    <div className="min-w-0">
                        <div className="flex items-center gap-2.5 flex-wrap">
                            <h1 className="text-xl font-black text-text-main tracking-tight">
                                {section.label}
                            </h1>
                            {statusPill && (
                                <span
                                    className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border ${
                                        TONE_BADGE_CLASSES[statusPill.tone] || TONE_BADGE_CLASSES.slate
                                    }`}
                                >
                                    {statusPill.label}
                                </span>
                            )}
                        </div>
                        {subtitle && (
                            <p className="text-xs text-text-muted mt-0.5">{subtitle}</p>
                        )}
                    </div>
                </div>

                <button
                    type="button"
                    onClick={onClose}
                    aria-label={`Fechar painel ${section.label}`}
                    className="h-9 px-3.5 rounded-xl border border-border-subtle bg-surface hover:bg-surface-hover text-text-muted hover:text-text-main text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer transition-colors"
                >
                    <span className="material-symbols-outlined text-[16px]">arrow_back</span>
                    Voltar
                </button>
            </div>

            {/* Row 1: 4 Big Dashboard-Style KPI Cards */}
            {loading && kpis.length === 0 ? (
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    {[0, 1, 2, 3].map((idx) => (
                        <div key={idx} className="h-[104px] rounded-2xl bg-surface border border-border-subtle animate-pulse" />
                    ))}
                </div>
            ) : kpis.length > 0 ? (
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    {kpis.map((kpi) => (
                        <div
                            key={kpi.label}
                            className="rounded-2xl bg-surface border border-border-subtle px-5 py-4 shadow-xs flex flex-col justify-between min-h-[104px]"
                        >
                            <div className="flex items-center gap-2 text-text-muted">
                                <span className="material-symbols-outlined text-[18px] text-purple-600 dark:text-purple-400">
                                    {kpi.icon || section.icon}
                                </span>
                                <span className="text-[11px] font-bold uppercase tracking-wider truncate">
                                    {kpi.label}
                                </span>
                            </div>
                            <p
                                className={`text-2xl font-black font-mono tracking-tight mt-2 truncate ${
                                    TONE_KPI_VALUE_CLASSES[kpi.tone] || TONE_KPI_VALUE_CLASSES.slate
                                }`}
                            >
                                {kpi.value}
                            </p>
                        </div>
                    ))}
                </div>
            ) : null}

            {/* Row 2: Horizontal Sub-Option Action Cards (Matching Dashboard Quick Tiles) */}
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3.5">
                {section.links.map((item) => {
                    const info = meta.itemMeta?.[item.href] || {};
                    const liveItem = itemPreviews[item.href] || null;
                    return (
                        <Link
                            key={item.href}
                            href={item.href}
                            onClick={onClose}
                            className={`group rounded-2xl border px-4 py-3.5 shadow-xs flex items-center justify-between gap-3 transition-all ${
                                item.active
                                    ? 'bg-purple-500/10 border-purple-500/40 ring-1 ring-purple-500/20'
                                    : 'bg-surface border-border-subtle hover:border-purple-500/45 hover:shadow-sm'
                            }`}
                        >
                            <div className="flex items-center gap-3 min-w-0">
                                <div
                                    className={`w-10 h-10 rounded-xl flex items-center justify-center shrink-0 transition-colors ${
                                        item.active
                                            ? 'bg-purple-600 text-white pf-keep-white'
                                            : 'bg-purple-500/12 text-purple-600 dark:text-purple-400 group-hover:bg-purple-600 group-hover:text-white group-hover:pf-keep-white'
                                    }`}
                                >
                                    <span className="material-symbols-outlined text-[20px]">
                                        {info.icon || section.icon}
                                    </span>
                                </div>
                                <div className="min-w-0">
                                    <p className="text-[13px] font-bold text-text-main truncate leading-tight">
                                        {item.label}
                                    </p>
                                    {info.desc && (
                                        <p className="text-[11px] text-text-muted truncate mt-0.5">
                                            {info.desc}
                                        </p>
                                    )}
                                </div>
                            </div>

                            {liveItem?.badge && (
                                <span
                                    className={`px-2 py-0.5 rounded-full text-[10px] font-bold border whitespace-nowrap shrink-0 ${
                                        TONE_BADGE_CLASSES[liveItem.tone] || TONE_BADGE_CLASSES.slate
                                    }`}
                                >
                                    {liveItem.badge}
                                </span>
                            )}
                        </Link>
                    );
                })}
            </div>

            {/* Row 3: Relevant Live Preview Card */}
            {highlight && (
                <div className="rounded-2xl bg-surface border border-border-subtle p-5 shadow-xs space-y-3">
                    <div className="flex items-center justify-between gap-2">
                        <h2 className="text-xs font-bold uppercase tracking-wider text-text-muted flex items-center gap-2">
                            <span className="w-2 h-2 rounded-full bg-purple-500" />
                            {highlight.title}
                        </h2>
                        {section.links[0] && (
                            <Link
                                href={section.links[0].href}
                                onClick={onClose}
                                className="text-xs font-bold text-purple-600 dark:text-purple-400 hover:underline inline-flex items-center gap-1"
                            >
                                Abrir seção completa
                                <span className="material-symbols-outlined text-[15px]">arrow_forward</span>
                            </Link>
                        )}
                    </div>

                    {Array.isArray(highlight.rows) && highlight.rows.length > 0 ? (
                        <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                            {highlight.rows.map((row, idx) => (
                                <div
                                    key={`${row.primary}-${idx}`}
                                    className="rounded-xl bg-surface-card border border-border-subtle px-3.5 py-3 flex items-center justify-between gap-2.5"
                                >
                                    <div className="min-w-0">
                                        <p className="text-xs font-bold text-text-main truncate">
                                            {row.primary}
                                        </p>
                                        {row.secondary && (
                                            <p className="text-[11px] text-text-muted truncate mt-0.5">
                                                {row.secondary}
                                            </p>
                                        )}
                                    </div>
                                    {row.tag && (
                                        <span
                                            className={`px-2 py-0.5 rounded-full text-[10px] font-bold border shrink-0 ${
                                                TONE_BADGE_CLASSES[row.tone] || TONE_BADGE_CLASSES.slate
                                            }`}
                                        >
                                            {row.tag}
                                        </span>
                                    )}
                                </div>
                            ))}
                        </div>
                    ) : (
                        <p className="text-xs text-text-muted py-2">
                            {highlight.empty || 'Sem atualizações recentes no momento.'}
                        </p>
                    )}
                </div>
            )}
        </section>
    );
}

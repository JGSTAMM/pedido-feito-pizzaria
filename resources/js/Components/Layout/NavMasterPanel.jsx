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
    amber: 'text-amber-600 dark:text-amber-400',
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
            '/attendance?tab=configuracoes': { icon: 'smart_toy', desc: 'Maya IA, saudação e regras de pedido' },
            '/attendance?tab=conexoes': { icon: 'qr_code_scanner', desc: 'WhatsApp QR Code, Instagram e Messenger' },
            '/attendance?tab=informacoes': { icon: 'menu_book', desc: 'Base de conhecimento e horários da IA' },
            '/attendance?tab=recuperador': { icon: 'shopping_cart_checkout', desc: 'Recuperação automática de carrinhos' },
            '/attendance?tab=contatos': { icon: 'contacts', desc: 'Contatos autorizados para campanhas' },
            '/attendance?tab=automacoes': { icon: 'auto_mode', desc: 'Pesquisa de satisfação e pós-venda' },
            '/attendance?tab=bloqueio': { icon: 'block', desc: 'Números silenciados do robô IA' },
            '/attendance?tab=notificacoes': { icon: 'notifications_active', desc: 'Avisos automáticos de status no WhatsApp' },
            '/ai-agents?tab=whatsapp': { icon: 'forum', desc: 'Conversas em tempo real nos canais' },
            '/ai-agents?tab=social': { icon: 'campaign', desc: 'Agenda de posts e redes sociais' },
        },
    },
    financial: {
        subtitle: 'Controle diário de caixa, sangrias e despesas fixas.',
        itemMeta: {
            '/cash-register': { icon: 'point_of_sale', desc: 'Abertura, fechamento, sangria e conferência' },
            '/expenses': { icon: 'receipt', desc: 'Contas a pagar, fornecedores e despesas' },
        },
    },
    menuEditor: {
        subtitle: 'Produtos, sabores, complementos, estoque e ficha técnica.',
        itemMeta: {
            '/products': { icon: 'restaurant_menu', desc: 'Cadastro de itens, preços e categorias' },
            '/products?tab=complements': { icon: 'playlist_add', desc: 'Adicionais, bordas e opcionais' },
            '/products?tab=stock': { icon: 'inventory_2', desc: 'Pausar itens e controle de estoque' },
            '/products?tab=ingredients': { icon: 'kitchen', desc: 'Insumos, custos e importação de NF-e XML' },
            '/products?tab=consumption': { icon: 'calculate', desc: 'Consumo teórico por venda e ficha técnica' },
            '/flavors': { icon: 'local_pizza', desc: 'Sabores tradicionais, especiais e doces' },
            '/sizes': { icon: 'straighten', desc: 'Tamanhos, fatias e limite de sabores' },
            '/products/banners': { icon: 'auto_awesome', desc: 'Banners promocionais gerados com IA' },
        },
    },
    reports: {
        subtitle: 'Vendas, margem CMV, avaliações e base de clientes.',
        itemMeta: {
            '/dashboard': { icon: 'dashboard', desc: 'KPIs ao vivo de faturamento e pedidos' },
            '/reports?tab=vendas': { icon: 'trending_up', desc: 'Faturamento, lucro e comparativos' },
            '/reports?tab=qualidade': { icon: 'star', desc: 'Avaliações 1–5 estrelas e respostas' },
            '/reports?tab=cmv': { icon: 'pie_chart', desc: 'Custo de mercadoria vendida e margem' },
            '/reports?tab=clientes': { icon: 'groups', desc: 'Histórico de clientes e importação CSV' },
            '/reports?tab=produtos': { icon: 'bar_chart', desc: 'Ranking de produtos mais vendidos' },
        },
    },
    marketing: {
        subtitle: 'Cupons, disparos WhatsApp, fidelidade e anúncios Meta.',
        hqSubtitle: 'Prospecção Google Places, disparos de leads e tráfego pago SaaS.',
        itemMeta: {
            '/marketing?tab=coupons': { icon: 'confirmation_number', desc: 'Cupons de desconto e regras de uso' },
            '/marketing?tab=broadcasts': { icon: 'send', desc: 'Campanhas segmentadas no WhatsApp' },
            '/marketing?tab=loyalty': { icon: 'loyalty', desc: 'Cashback automático e pontos fidelidade' },
            '/marketing?tab=traffic&sub=resultados': { icon: 'monitoring', desc: 'Resultados e ROAS no Meta Ads' },
            '/marketing?tab=traffic&sub=criar': { icon: 'add_circle', desc: 'Criar campanha de anúncio guiada por IA' },
            '/marketing?tab=prospector': { icon: 'travel_explore', desc: 'Buscar restaurantes no Google Places' },
        },
    },
    admin: {
        subtitle: 'Integrações em 1 clique, loja, entregas, impressoras e equipe.',
        hqSubtitle: 'Conexões oficiais do HQ, identidade e acessos da equipe.',
        itemMeta: {
            '/settings?tab=conexoes': { icon: 'hub', desc: 'Mercado Pago, Meta, Google e WhatsApp' },
            '/settings': { icon: 'storefront', desc: 'Dados da loja, horários e entrega' },
            '/neighborhoods': { icon: 'map', desc: 'Bairros atendidos e taxas de entrega' },
            '/settings?tab=impressoras': { icon: 'print', desc: 'Agente térmico 58mm/80mm e setores' },
            '/couriers': { icon: 'two_wheeler', desc: 'Cadastro de motoboys e rotas' },
            '/users': { icon: 'manage_accounts', desc: 'Usuários, cargos e PIN de segurança' },
        },
    },
};

export default function NavMasterPanel({
    section,
    collapsed,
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
    const leftOffsetClass = collapsed ? 'left-0 sm:left-[62px]' : 'left-0 sm:left-[224px]';

    return (
        <>
            {/* Subtle click-away backdrop */}
            <div
                className={`fixed inset-y-0 right-0 ${leftOffsetClass} bg-black/35 backdrop-blur-[1px] z-30 transition-opacity`}
                onClick={onClose}
                aria-hidden="true"
            />

            {/* Docked Master Hub Panel right beside the sidebar */}
            <aside
                role="dialog"
                aria-modal="false"
                aria-label={`Painel ${section.label}`}
                className={`fixed inset-y-0 ${leftOffsetClass} w-full sm:w-[400px] max-w-[92vw] bg-surface border-r border-border-subtle shadow-2xl z-40 flex flex-col overflow-hidden`}
            >
                {/* Header */}
                <div className="px-4 py-3.5 border-b border-border-subtle bg-surface-card flex items-start justify-between gap-3 shrink-0">
                    <div className="flex items-start gap-2.5 min-w-0">
                        <div className="w-9 h-9 rounded-xl bg-purple-500/15 border border-purple-500/30 text-purple-600 dark:text-purple-400 flex items-center justify-center shrink-0">
                            <span className="material-symbols-outlined text-[20px]">{section.icon}</span>
                        </div>
                        <div className="min-w-0">
                            <div className="flex items-center gap-2 flex-wrap">
                                <h2 className="text-sm font-black text-text-main tracking-tight truncate">
                                    {section.label}
                                </h2>
                                {statusPill && (
                                    <span
                                        className={`inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border ${
                                            TONE_BADGE_CLASSES[statusPill.tone] || TONE_BADGE_CLASSES.slate
                                        }`}
                                    >
                                        {statusPill.label}
                                    </span>
                                )}
                            </div>
                            {subtitle && (
                                <p className="text-[11px] text-text-muted mt-0.5 leading-snug">
                                    {subtitle}
                                </p>
                            )}
                        </div>
                    </div>

                    <button
                        type="button"
                        onClick={onClose}
                        aria-label={`Fechar painel ${section.label}`}
                        className="w-7 h-7 rounded-lg border border-border-subtle bg-surface hover:bg-surface-hover text-text-muted hover:text-text-main flex items-center justify-center shrink-0 cursor-pointer transition-colors"
                    >
                        <span className="material-symbols-outlined text-[16px]">close</span>
                    </button>
                </div>

                {/* Body */}
                <div className="flex-1 overflow-y-auto p-4 space-y-4">
                    {/* Live KPI Preview Strip */}
                    {loading && kpis.length === 0 ? (
                        <div className="grid grid-cols-3 gap-2">
                            {[0, 1, 2].map((idx) => (
                                <div key={idx} className="h-14 rounded-xl bg-surface-card border border-border-subtle animate-pulse" />
                            ))}
                        </div>
                    ) : kpis.length > 0 ? (
                        <div className="grid grid-cols-3 gap-2">
                            {kpis.map((kpi) => (
                                <div
                                    key={kpi.label}
                                    className="rounded-xl bg-surface-card border border-border-subtle px-2.5 py-2 flex flex-col justify-between"
                                >
                                    <span className="text-[10px] font-semibold text-text-muted leading-tight truncate">
                                        {kpi.label}
                                    </span>
                                    <span
                                        className={`text-sm font-black font-mono mt-1 truncate ${
                                            TONE_KPI_VALUE_CLASSES[kpi.tone] || TONE_KPI_VALUE_CLASSES.slate
                                        }`}
                                    >
                                        {kpi.value}
                                    </span>
                                </div>
                            ))}
                        </div>
                    ) : null}

                    {/* Sub-options Grid/List */}
                    <div className="space-y-1.5">
                        <p className="text-[10px] font-bold uppercase tracking-wider text-text-muted px-0.5">
                            Acesso Rápido ({section.links.length})
                        </p>
                        <div className="space-y-1.5">
                            {section.links.map((item) => {
                                const info = meta.itemMeta?.[item.href] || {};
                                const liveItem = itemPreviews[item.href] || null;
                                return (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        onClick={onClose}
                                        className={`group flex items-center justify-between gap-2.5 px-3 py-2.5 rounded-xl border transition-all ${
                                            item.active
                                                ? 'bg-purple-500/12 border-purple-500/40 shadow-xs'
                                                : 'bg-surface-card border-border-subtle hover:border-purple-500/40 hover:bg-surface-hover'
                                        }`}
                                    >
                                        <div className="flex items-center gap-2.5 min-w-0">
                                            <div
                                                className={`w-8 h-8 rounded-lg flex items-center justify-center shrink-0 transition-colors ${
                                                    item.active
                                                        ? 'bg-purple-600 text-white pf-keep-white'
                                                        : 'bg-purple-500/10 text-purple-600 dark:text-purple-400 group-hover:bg-purple-500/20'
                                                }`}
                                            >
                                                <span className="material-symbols-outlined text-[17px]">
                                                    {info.icon || section.icon}
                                                </span>
                                            </div>
                                            <div className="min-w-0">
                                                <p className="text-xs font-bold text-text-main truncate">
                                                    {item.label}
                                                </p>
                                                {info.desc && (
                                                    <p className="text-[10.5px] text-text-muted truncate mt-0.5">
                                                        {info.desc}
                                                    </p>
                                                )}
                                            </div>
                                        </div>

                                        <div className="flex items-center gap-1.5 shrink-0">
                                            {liveItem?.badge && (
                                                <span
                                                    className={`px-2 py-0.5 rounded-full text-[10px] font-bold border whitespace-nowrap ${
                                                        TONE_BADGE_CLASSES[liveItem.tone] || TONE_BADGE_CLASSES.slate
                                                    }`}
                                                >
                                                    {liveItem.badge}
                                                </span>
                                            )}
                                            <span className="material-symbols-outlined text-[16px] text-text-muted group-hover:text-purple-500 transition-colors">
                                                chevron_right
                                            </span>
                                        </div>
                                    </Link>
                                );
                            })}
                        </div>
                    </div>

                    {/* Live Relevant Preview Feed */}
                    {highlight && (
                        <div className="rounded-2xl bg-surface-card border border-border-subtle p-3 space-y-2">
                            <div className="flex items-center justify-between gap-2">
                                <p className="text-[10.5px] font-bold uppercase tracking-wider text-text-muted">
                                    {highlight.title}
                                </p>
                                <span className="w-1.5 h-1.5 rounded-full bg-purple-500" />
                            </div>
                            {Array.isArray(highlight.rows) && highlight.rows.length > 0 ? (
                                <div className="divide-y divide-border-subtle/70">
                                    {highlight.rows.map((row, idx) => (
                                        <div
                                            key={`${row.primary}-${idx}`}
                                            className="py-2 first:pt-0.5 last:pb-0.5 flex items-center justify-between gap-2"
                                        >
                                            <div className="min-w-0">
                                                <p className="text-xs font-bold text-text-main truncate">
                                                    {row.primary}
                                                </p>
                                                {row.secondary && (
                                                    <p className="text-[10.5px] text-text-muted truncate">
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
                                <p className="text-[11px] text-text-muted leading-snug">
                                    {highlight.empty || 'Sem atualizações recentes.'}
                                </p>
                            )}
                        </div>
                    )}
                </div>
            </aside>
        </>
    );
}

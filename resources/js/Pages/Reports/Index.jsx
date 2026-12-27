import { useState, useMemo, useEffect, useRef } from 'react';
import { router, usePage } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import TabQualidade from './Components/TabQualidade';
import TabClientesCsvModal from './Components/TabClientesCsvModal';

function GlassPanel({ children, className = '' }) {
    return (
        <div
            className={`rounded-2xl p-6 ${className}`}
            style={{
                background: 'rgba(255,255,255,0.03)',
                backdropFilter: 'blur(12px)',
                border: '1px solid rgba(255,255,255,0.08)',
            }}
        >
            {children}
        </div>
    );
}

function StatBox({ label, value, icon, color = 'text-white' }) {
    return (
        <div className="bg-surface border border-border-subtle rounded-xl p-4 space-y-1">
            <p className="text-[11px] font-semibold text-text-muted flex items-center gap-1.5">
                <span className="material-symbols-outlined text-[14px] text-coral">{icon}</span>
                {label}
            </p>
            <p className={`text-lg font-bold font-mono ${color}`}>{value}</p>
        </div>
    );
}

const CHANNEL_LABELS = {
    delivery: 'Delivery',
    pickup: 'Balcão / Retirada',
    salon: 'Mesa / Salão',
    dine_in: 'Mesa / Salão',
};

const CHANNEL_COLORS = {
    delivery: 'bg-primary',
    pickup: 'bg-sky-500',
    salon: 'bg-emerald-500',
    dine_in: 'bg-emerald-500',
};

const SOURCE_CHANNEL_LABELS = {
    digital_menu: 'Cardápio Digital',
    table_qr: 'QR Code Mesa',
    pos: 'PDV / Balcão',
    whatsapp_ai: 'WhatsApp IA',
    salon: 'Salão / Mesas',
    ifood: 'iFood',
    whatsapp: 'WhatsApp',
    instagram: 'Instagram DM',
    instagram_ai: 'Instagram IA',
    facebook: 'Messenger',
    facebook_ai: 'Messenger IA',
};

const PAYMENT_LABELS = {
    dinheiro: 'Dinheiro',
    credito: 'Cartão de Crédito',
    debito: 'Cartão de Débito',
    pix: 'PIX Online (Mercado Pago)',
    pix_balcao: 'PIX Por Fora / Balcão',
    pix_online: 'PIX Online (Delivery)',
};

function formatPizzaQty(val) {
    const num = Number(val || 0);
    return Number.isInteger(num) ? String(num) : num.toFixed(1).replace('.', ',');
}

function shiftDate(isoDate, deltaDays) {
    if (!isoDate) return '';
    const [y, m, d] = isoDate.split('-').map(Number);
    const dt = new Date(y, m - 1, d + deltaDays);
    const yyyy = dt.getFullYear();
    const mm = String(dt.getMonth() + 1).padStart(2, '0');
    const dd = String(dt.getDate()).padStart(2, '0');
    return `${yyyy}-${mm}-${dd}`;
}

function formatDateBR(isoDate) {
    if (!isoDate || !/^\d{4}-\d{2}-\d{2}$/.test(isoDate)) return '';
    const [y, m, d] = isoDate.split('-');
    return `${d}/${m}/${y}`;
}

export default function Index({
    stats = {},
    cmvConfig = {},
    topProducts = [],
    typeDistribution = [],
    channelDistribution = [],
    selectedDate = '',
    selectedDay = null,
    dailyHistory = [],
    qualityStats = {},
    customersDirectory = [],
}) {
    const { url } = usePage();
    const [isCsvModalOpen, setIsCsvModalOpen] = useState(false);

    const queryTab = useMemo(() => {
        try {
            const query = url.includes('?') ? url.split('?')[1] : '';
            const params = new URLSearchParams(query);
            const t = params.get('tab');
            if (t && ['vendas', 'cmv', 'clientes', 'produtos', 'qualidade'].includes(t)) {
                return t;
            }
        } catch {
            // ignore parse error
        }
        return 'vendas';
    }, [url]);

    const [activeTab, setActiveTab] = useState(queryTab);
    const [orderFilter, setOrderFilter] = useState('all'); // 'all' | 'meals' | 'drinks'
    const dateInputRef = useRef(null);

    useEffect(() => {
        setActiveTab(queryTab);
    }, [queryTab]);

    const handleTabChange = (key) => {
        setActiveTab(key);
        router.get(
            selectedDate ? `/reports?tab=${key}&date=${selectedDate}` : `/reports?tab=${key}`,
            {},
            { preserveState: true, preserveScroll: true, replace: true }
        );
    };

    const navigateToDate = (nextDate) => {
        if (!nextDate) return;
        router.get('/reports', { date: nextDate, tab: activeTab }, { preserveState: true, preserveScroll: true });
    };

    // CMV Calculator state persisted in StoreSetting
    const [initialStock, setInitialStock] = useState(String(cmvConfig.initial_stock ?? 0));
    const [monthPurchases, setMonthPurchases] = useState(String(cmvConfig.purchases ?? 0));
    const [finalStock, setFinalStock] = useState(String(cmvConfig.final_stock ?? 0));
    const [monthRevenue, setMonthRevenue] = useState(String(cmvConfig.month_revenue ?? (stats.total_revenue ?? 0)));
    const [savingCmv, setSavingCmv] = useState(false);

    const handleSaveCmv = () => {
        setSavingCmv(true);
        router.post('/reports/cmv', {
            initial_stock: parseFloat(initialStock) || 0,
            purchases: parseFloat(monthPurchases) || 0,
            final_stock: parseFloat(finalStock) || 0,
        }, {
            preserveScroll: true,
            onFinish: () => setSavingCmv(false),
        });
    };

    const formatBRL = (v) => `R$ ${Number(v || 0).toFixed(2).replace('.', ',')}`;
    const maxSales = topProducts.length > 0 ? Math.max(...topProducts.map((p) => Number(p.sales ?? p.total_qty ?? 0))) || 1 : 1;
    const totalDistribution = typeDistribution.reduce((sum, t) => sum + Number(t.count || 0), 0);

    const filteredDayOrders = useMemo(() => {
        const list = selectedDay?.orders || [];
        if (orderFilter === 'meals') return list.filter((o) => o.has_meal);
        if (orderFilter === 'drinks') return list.filter((o) => !o.has_meal);
        return list;
    }, [selectedDay, orderFilter]);

    const paymentEntries = useMemo(() => {
        const map = selectedDay?.by_payment_method || {};
        return Object.entries(map)
            .filter(([, amount]) => Number(amount) > 0)
            .sort((a, b) => Number(b[1]) - Number(a[1]));
    }, [selectedDay]);

    const prevClosed = selectedDay?.previous_days_closed_here;

    const cmvTotal = Math.max(0, (parseFloat(initialStock) || 0) + (parseFloat(monthPurchases) || 0) - (parseFloat(finalStock) || 0));
    const revVal = parseFloat(monthRevenue) || 0;
    const cmvPct = revVal > 0 ? (cmvTotal / revVal) * 100 : 0;
    const cmvStatus = cmvPct === 0 ? 'Preencha os campos' : cmvPct <= 28 ? 'CMV Saudável (Excelente)' : cmvPct <= 32 ? 'CMV em Atenção (Ajustar ficha técnica)' : 'CMV Crítico (Comendo sua margem)';

    return (
        <AppLayout>
            <div className="flex-1 overflow-y-auto">
                {/* Header */}
                <header className="flex flex-wrap items-center justify-between gap-4 px-6 lg:px-10 py-4 sticky top-0 bg-background-dark/90 backdrop-blur-md z-10 border-b border-border-subtle">
                    <div className="flex items-center gap-4">
                        <div className="size-10 bg-primary/20 rounded-xl flex items-center justify-center text-primary">
                            <span className="material-symbols-outlined">analytics</span>
                        </div>
                        <div>
                            <h1 className="text-white text-xl font-bold tracking-tight">Relatórios Analíticos &amp; Diário</h1>
                            <p className="text-text-muted text-xs">
                                Acompanhamento diário de pizzas equivalentes (2 Brotos = 1 Inteira), bebidas, CMV e receita líquida
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2.5">
                        {selectedDate && (
                            <div className="flex items-center gap-1 bg-white/5 border border-white/10 rounded-xl p-1">
                                <button
                                    type="button"
                                    onClick={() => navigateToDate(shiftDate(selectedDate, -1))}
                                    title="Dia anterior"
                                    className="size-8 rounded-lg hover:bg-white/10 text-slate-300 flex items-center justify-center transition-colors"
                                >
                                    <span className="material-symbols-outlined text-[18px]">chevron_left</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => {
                                        if (dateInputRef.current?.showPicker) {
                                            dateInputRef.current.showPicker();
                                        } else {
                                            dateInputRef.current?.focus();
                                            dateInputRef.current?.click();
                                        }
                                    }}
                                    className="relative flex items-center gap-1.5 px-2.5 py-1 rounded-lg hover:bg-white/10 text-white text-xs font-bold font-mono transition-colors"
                                    title="Selecionar data (dia/mês/ano)"
                                >
                                    <span>{formatDateBR(selectedDate) || selectedDay?.date_label || '--/--/----'}</span>
                                    <span className="material-symbols-outlined text-[16px] text-text-muted">calendar_today</span>
                                    <input
                                        ref={dateInputRef}
                                        type="date"
                                        lang="pt-BR"
                                        value={selectedDate || ''}
                                        onChange={(e) => navigateToDate(e.target.value)}
                                        className="absolute inset-0 opacity-0 cursor-pointer [color-scheme:dark]"
                                        aria-label="Selecionar data"
                                    />
                                </button>
                                <button
                                    type="button"
                                    onClick={() => navigateToDate(shiftDate(selectedDate, 1))}
                                    title="Próximo dia"
                                    className="size-8 rounded-lg hover:bg-white/10 text-slate-300 flex items-center justify-center transition-colors"
                                >
                                    <span className="material-symbols-outlined text-[18px]">chevron_right</span>
                                </button>
                            </div>
                        )}

                        {selectedDate && (
                            <a
                                href={`/reports/export?date=${selectedDate}`}
                                target="_blank"
                                rel="noreferrer"
                                className="flex items-center gap-1.5 px-3.5 py-2 bg-emerald-500/15 border border-emerald-500/30 text-emerald-300 text-xs font-bold rounded-xl hover:bg-emerald-500/25 transition-all"
                            >
                                <span className="material-symbols-outlined text-[18px]">download</span>
                                CSV do Dia
                            </a>
                        )}

                        <a
                            href="/reports/export"
                            target="_blank"
                            rel="noreferrer"
                            className="flex items-center gap-1.5 px-3.5 py-2 bg-primary/10 border border-primary/30 text-primary text-xs font-bold rounded-xl hover:bg-primary/20 transition-all"
                        >
                            <span className="material-symbols-outlined text-[18px]">table_view</span>
                            CSV 30 Dias
                        </a>
                    </div>

                    {/* Sub-tabs */}
                    <div className="w-full flex items-center gap-5 pt-1 border-t border-border-subtle/50 overflow-x-auto no-scrollbar">
                        {[
                            { key: 'vendas', label: 'Diário & Vendas' },
                            { key: 'cmv', label: 'Calculadora de CMV' },
                            { key: 'clientes', label: 'Clientes & Retenção' },
                            { key: 'qualidade', label: 'Qualidade ⭐' },
                            { key: 'produtos', label: 'Produtos' },
                        ].map((tab) => (
                            <button
                                key={tab.key}
                                type="button"
                                onClick={() => handleTabChange(tab.key)}
                                className={`pb-1.5 pt-1 text-xs transition-colors whitespace-nowrap cursor-pointer border-b-2 ${
                                    activeTab === tab.key
                                        ? 'border-purple-500 text-purple-400 font-bold'
                                        : 'border-transparent font-medium text-text-muted hover:text-white'
                                }`}
                            >
                                {tab.label}
                            </button>
                        ))}
                    </div>
                </header>

                <div className="p-6 lg:p-10 flex flex-col gap-8">
                    {activeTab === 'vendas' && (
                        <>
                            {/* Selected Day Detailed Section */}
                            {selectedDay && (
                                <section className="space-y-6">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex items-center gap-3">
                                            <span className="px-3 py-1 rounded-full bg-primary/20 border border-primary/30 text-primary text-xs font-black uppercase tracking-wider">
                                                {selectedDay.weekday} • {selectedDay.date_label}
                                            </span>
                                            <h2 className="text-white text-lg font-bold">Resumo Detalhado do Dia</h2>
                                        </div>
                                        <span className="text-xs text-text-muted">
                                            Regra ativa: <strong className="text-white">2 Pizzas Broto = 1 Pizza Inteira</strong>
                                        </span>
                                    </div>

                                    {/* Selected Day KPIs */}
                                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                                        {(() => {
                                            const totalPizzasDay =
                                                Number(selectedDay.pizzas_grande || 0) +
                                                Number(selectedDay.pizzas_broto || 0) +
                                                Number(selectedDay.pizzas_promo || 0);

                                            return (
                                                <GlassPanel className="border-orange-500/30">
                                                    <p className="text-orange-300 text-[11px] font-black uppercase tracking-wider">Total de Pizzas</p>
                                                    <h3 className="text-white text-3xl font-black mt-2 font-mono">
                                                        {totalPizzasDay}
                                                    </h3>
                                                    <p className="text-xs text-text-muted mt-2">
                                                        {selectedDay.pizzas_grande} Grande{selectedDay.pizzas_grande !== 1 ? 's' : ''} • {selectedDay.pizzas_broto} Broto{selectedDay.pizzas_broto !== 1 ? 's' : ''}
                                                        {selectedDay.pizzas_promo > 0 ? ` • ${selectedDay.pizzas_promo} Promo` : ''}
                                                    </p>
                                                    <p className="text-[11px] text-orange-300/80 mt-1 font-mono">
                                                        {formatPizzaQty(selectedDay.pizzas_equivalent)} equiv. em massa
                                                    </p>
                                                </GlassPanel>
                                            );
                                        })()}

                                        <GlassPanel>
                                            <p className="text-emerald-400 text-[11px] font-black uppercase tracking-wider">Receita Líquida</p>
                                            <h3 className="text-emerald-400 text-3xl font-black mt-2 font-mono">
                                                {formatBRL(selectedDay.revenue_net)}
                                            </h3>
                                            <p className="text-xs text-text-muted mt-2">
                                                {selectedDay.service_fee > 0 ? `+${formatBRL(selectedDay.service_fee)} taxa` : 'Sem taxa'}
                                                {selectedDay.discounts > 0 ? ` • -${formatBRL(selectedDay.discounts)} desc.` : ''}
                                            </p>
                                        </GlassPanel>

                                        <GlassPanel>
                                            <p className="text-text-muted text-[11px] font-black uppercase tracking-wider">Pedidos (Refeição)</p>
                                            <h3 className="text-white text-3xl font-black mt-2 font-mono">{selectedDay.orders_count}</h3>
                                            <p className="text-xs text-text-muted mt-2">
                                                {selectedDay.unpaid_orders_count > 0
                                                    ? `${selectedDay.unpaid_orders_count} em aberto (${formatBRL(selectedDay.unpaid_amount)})`
                                                    : 'Todos os pedidos quitados'}
                                            </p>
                                        </GlassPanel>

                                        <GlassPanel>
                                            <p className="text-sky-300 text-[11px] font-black uppercase tracking-wider">Bebidas Vendidas</p>
                                            <h3 className="text-sky-300 text-3xl font-black mt-2 font-mono">{selectedDay.drinks_count}</h3>
                                            <p className="text-xs text-text-muted mt-2">Unidades somadas na receita</p>
                                        </GlassPanel>

                                        <GlassPanel>
                                            <p className="text-blue-300 text-[11px] font-black uppercase tracking-wider">Lucro do Dia</p>
                                            <h3 className="text-blue-400 text-3xl font-black mt-2 font-mono">
                                                {formatBRL(selectedDay.net_profit)}
                                            </h3>
                                            <p className="text-xs text-text-muted mt-2">
                                                Despesas: {formatBRL(selectedDay.expenses)}
                                            </p>
                                        </GlassPanel>
                                    </div>

                                    {/* Previous days closed on this selected date */}
                                    {prevClosed && prevClosed.count > 0 && (
                                        <div className="rounded-2xl p-5 bg-amber-500/10 border border-amber-500/30 space-y-3">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <div className="flex items-center gap-2 text-amber-300">
                                                    <span className="material-symbols-outlined text-[20px]">history</span>
                                                    <span className="text-sm font-bold">
                                                        Mesas / Pedidos de dias anteriores fechados em {selectedDay.date_label}
                                                    </span>
                                                </div>
                                                <span className="text-xs font-black text-amber-200 bg-amber-500/20 px-3 py-1 rounded-full">
                                                    +{formatPizzaQty(prevClosed.pizzas_equivalent)} pizzas equiv. • +{formatBRL(prevClosed.revenue_net)}
                                                </span>
                                            </div>
                                            <div className="grid grid-cols-1 md:grid-cols-2 gap-2">
                                                {prevClosed.orders.map((po, idx) => (
                                                    <div key={idx} className="flex items-center justify-between gap-3 bg-black/30 rounded-xl px-3.5 py-2.5 text-xs border border-amber-500/15">
                                                        <div className="min-w-0">
                                                            <span className="font-mono font-bold text-amber-300 mr-2">#{po.short_code}</span>
                                                            <span className="text-white font-semibold">{po.table_name || po.customer_name}</span>
                                                            <p className="text-[11px] text-text-muted truncate">
                                                                Criado em {po.origin_date} • Pago às {po.paid_time} — {po.items_summary.join(', ')}
                                                            </p>
                                                        </div>
                                                        <span className="font-mono font-bold text-emerald-400 shrink-0">{formatBRL(po.net_total)}</span>
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    )}

                                    {/* Channel & Payment Breakdown for Selected Day */}
                                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                        <GlassPanel>
                                            <h3 className="text-white text-base font-bold mb-4">Vendas por Canal ({selectedDay.date_label})</h3>
                                            {selectedDay.by_channel.length === 0 ? (
                                                <p className="text-text-muted text-sm py-4">Nenhum pedido registrado neste dia.</p>
                                            ) : (
                                                <div className="space-y-3">
                                                    {selectedDay.by_channel.map((ch) => {
                                                        const chPizzasTotal =
                                                            Number(ch.pizzas_grande || 0) +
                                                            Number(ch.pizzas_broto || 0) +
                                                            Number(ch.pizzas_promo || 0);

                                                        return (
                                                            <div key={ch.channel} className="flex items-center justify-between gap-3 bg-white/[0.03] border border-white/5 rounded-xl px-4 py-3">
                                                                <div>
                                                                    <p className="text-sm font-bold text-white">{CHANNEL_LABELS[ch.channel] || ch.channel}</p>
                                                                    <p className="text-xs text-text-muted">
                                                                        {chPizzasTotal} pizza{chPizzasTotal !== 1 ? 's' : ''} ({ch.pizzas_grande}G / {ch.pizzas_broto}B{ch.pizzas_promo > 0 ? ` / ${ch.pizzas_promo}P` : ''}) • {ch.drinks_count} bebidas
                                                                    </p>
                                                                </div>
                                                                <div className="text-right">
                                                                    <p className="text-sm font-black text-emerald-400 font-mono">{formatBRL(ch.revenue_net)}</p>
                                                                    <p className="text-[11px] text-text-muted">{ch.orders_count} pedido{ch.orders_count !== 1 ? 's' : ''}</p>
                                                                </div>
                                                            </div>
                                                        );
                                                    })}
                                                </div>
                                            )}
                                        </GlassPanel>

                                        <GlassPanel>
                                            <h3 className="text-white text-base font-bold mb-4">Formas de Pagamento ({selectedDay.date_label})</h3>
                                            {paymentEntries.length === 0 ? (
                                                <p className="text-text-muted text-sm py-4">Nenhum pagamento registrado neste dia.</p>
                                            ) : (
                                                <div className="space-y-3">
                                                    {paymentEntries.map(([method, amount]) => (
                                                        <div key={method} className="flex items-center justify-between bg-white/[0.03] border border-white/5 rounded-xl px-4 py-3">
                                                            <span className="text-sm font-semibold text-white">{PAYMENT_LABELS[method] || method}</span>
                                                            <span className="text-sm font-black text-emerald-400 font-mono">{formatBRL(amount)}</span>
                                                        </div>
                                                    ))}
                                                </div>
                                            )}
                                        </GlassPanel>
                                    </div>

                                    {/* Detailed Orders Table for Selected Day */}
                                    <GlassPanel>
                                        <div className="flex flex-wrap items-center justify-between gap-3 mb-4">
                                            <div>
                                                <h3 className="text-white text-base font-bold">
                                                    Pedidos do Dia {selectedDay.date_label} ({filteredDayOrders.length})
                                                </h3>
                                                <p className="text-xs text-text-muted">Detalhamento completo de pizzas, bebidas e pagamentos</p>
                                            </div>
                                            <div className="flex items-center gap-1 bg-white/5 border border-white/10 rounded-xl p-1 text-xs">
                                                {[
                                                    { key: 'all', label: 'Todos' },
                                                    { key: 'meals', label: 'Com Pizza/Refeição' },
                                                    { key: 'drinks', label: 'Só Bebidas' },
                                                ].map((tab) => (
                                                    <button
                                                        key={tab.key}
                                                        type="button"
                                                        onClick={() => setOrderFilter(tab.key)}
                                                        className={`px-3 py-1.5 rounded-lg font-bold transition-colors ${
                                                            orderFilter === tab.key
                                                                ? 'bg-primary text-white'
                                                                : 'text-text-muted hover:text-white'
                                                        }`}
                                                    >
                                                        {tab.label}
                                                    </button>
                                                ))}
                                            </div>
                                        </div>

                                        {filteredDayOrders.length === 0 ? (
                                            <p className="text-text-muted text-sm text-center py-8">Nenhum pedido encontrado neste filtro.</p>
                                        ) : (
                                            <div className="overflow-x-auto">
                                                <table className="w-full text-left border-collapse">
                                                    <thead>
                                                        <tr className="border-b border-white/10 text-[11px] uppercase tracking-wider text-text-muted">
                                                            <th className="py-3 pr-3">Código</th>
                                                            <th className="py-3 pr-3">Hora</th>
                                                            <th className="py-3 pr-3">Cliente / Mesa</th>
                                                            <th className="py-3 pr-3">Canal</th>
                                                            <th className="py-3 pr-3">Pizzas (Total / G / B)</th>
                                                            <th className="py-3 pr-3">Itens</th>
                                                            <th className="py-3 pr-3">Status</th>
                                                            <th className="py-3 text-right">Total Líq.</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody className="divide-y divide-white/5 text-xs">
                                                        {filteredDayOrders.map((ord) => (
                                                            <tr key={ord.id} className="hover:bg-white/[0.03]">
                                                                <td className="py-3 pr-3 font-mono font-bold text-primary">#{ord.short_code}</td>
                                                                <td className="py-3 pr-3 text-text-muted font-mono">{ord.time}</td>
                                                                <td className="py-3 pr-3 text-white font-semibold">
                                                                    {ord.table_name || ord.customer_name}
                                                                </td>
                                                                <td className="py-3 pr-3 text-text-muted">
                                                                    {CHANNEL_LABELS[ord.type] || ord.type}
                                                                </td>
                                                                <td className="py-3 pr-3 font-mono">
                                                                    {(() => {
                                                                        const ordPizzasTotal =
                                                                            Number(ord.pizzas_grande || 0) +
                                                                            Number(ord.pizzas_broto || 0) +
                                                                            Number(ord.pizzas_promo || 0);

                                                                        return ordPizzasTotal > 0 ? (
                                                                            <span className="text-orange-300 font-bold">
                                                                                {ordPizzasTotal}{' '}
                                                                                <span className="text-text-muted font-normal">
                                                                                    ({ord.pizzas_grande}G / {ord.pizzas_broto}B{ord.pizzas_promo > 0 ? ` / ${ord.pizzas_promo}P` : ''})
                                                                                </span>
                                                                            </span>
                                                                        ) : (
                                                                            <span className="text-text-muted">—</span>
                                                                        );
                                                                    })()}
                                                                </td>
                                                                <td className="py-3 pr-3 text-slate-300 max-w-xs truncate" title={ord.items_summary.join(', ')}>
                                                                    {ord.items_summary.join(', ')}
                                                                </td>
                                                                <td className="py-3 pr-3">
                                                                    <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold uppercase ${
                                                                        ord.is_paid
                                                                            ? 'bg-emerald-500/15 text-emerald-400'
                                                                            : 'bg-amber-500/15 text-amber-300'
                                                                    }`}>
                                                                        {ord.is_paid ? 'Pago' : 'Em Aberto'}
                                                                    </span>
                                                                </td>
                                                                <td className="py-3 text-right font-mono font-bold text-emerald-400">
                                                                    {formatBRL(ord.net_total)}
                                                                </td>
                                                            </tr>
                                                        ))}
                                                    </tbody>
                                                </table>
                                            </div>
                                        )}
                                    </GlassPanel>
                                </section>
                            )}

                            {/* Daily History Table (Last 30 Days) */}
                            {dailyHistory.length > 0 && (
                                <GlassPanel>
                                    <div className="flex items-center justify-between mb-4">
                                        <div>
                                            <h2 className="text-white text-lg font-bold">Histórico por Dia (Últimos 30 Dias)</h2>
                                            <p className="text-xs text-text-muted">Clique em qualquer dia para abrir todos os detalhes acima</p>
                                        </div>
                                    </div>

                                    <div className="overflow-x-auto">
                                        <table className="w-full text-left border-collapse">
                                            <thead>
                                                <tr className="border-b border-white/10 text-[11px] uppercase tracking-wider text-text-muted">
                                                    <th className="py-3 pr-4">Data</th>
                                                    <th className="py-3 pr-4">Pedidos</th>
                                                    <th className="py-3 pr-4">Grandes</th>
                                                    <th className="py-3 pr-4">Brotos</th>
                                                    <th className="py-3 pr-4">Promo</th>
                                                    <th className="py-3 pr-4 text-orange-300">Total Pizzas</th>
                                                    <th className="py-3 pr-4 text-text-muted">Massas Eq.</th>
                                                    <th className="py-3 pr-4">Bebidas</th>
                                                    <th className="py-3 pr-4 text-right">Receita Líq.</th>
                                                    <th className="py-3 text-right">Lucro Líq.</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-white/5 text-sm">
                                                {dailyHistory.map((row) => {
                                                    const isSelected = row.date === selectedDate;
                                                    return (
                                                        <tr
                                                            key={row.date}
                                                            onClick={() => navigateToDate(row.date)}
                                                            className={`cursor-pointer transition-colors ${
                                                                isSelected
                                                                    ? 'bg-primary/15'
                                                                    : 'hover:bg-white/[0.04]'
                                                            }`}
                                                        >
                                                            <td className="py-3 pr-4 font-bold text-white whitespace-nowrap">
                                                                <span className="text-text-muted font-normal mr-1.5">{row.weekday}</span>
                                                                {row.date_label}
                                                            </td>
                                                            <td className="py-3 pr-4 font-mono text-slate-200">{row.orders_count}</td>
                                                            <td className="py-3 pr-4 font-mono text-slate-200">{row.pizzas_grande}</td>
                                                            <td className="py-3 pr-4 font-mono text-slate-200">{row.pizzas_broto}</td>
                                                            <td className="py-3 pr-4 font-mono text-slate-200">{row.pizzas_promo}</td>
                                                            <td className="py-3 pr-4 font-mono font-black text-orange-300">
                                                                {Number(row.pizzas_grande || 0) + Number(row.pizzas_broto || 0) + Number(row.pizzas_promo || 0)}
                                                            </td>
                                                            <td className="py-3 pr-4 font-mono text-text-muted">
                                                                {formatPizzaQty(row.pizzas_equivalent)}
                                                            </td>
                                                            <td className="py-3 pr-4 font-mono text-sky-300">{row.drinks_count}</td>
                                                            <td className="py-3 pr-4 font-mono font-bold text-emerald-400 text-right">
                                                                {formatBRL(row.revenue_net)}
                                                            </td>
                                                            <td className="py-3 font-mono font-bold text-blue-400 text-right">
                                                                {formatBRL(row.net_profit)}
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        </table>
                                    </div>
                                </GlassPanel>
                            )}

                            {/* 30-Day Consolidated Section */}
                            <section className="space-y-6">
                                <h2 className="text-white text-lg font-bold">Consolidado dos Últimos 30 Dias</h2>

                                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4">
                                    <GlassPanel>
                                        <p className="text-text-muted text-xs font-bold uppercase tracking-wider">Receita Líquida</p>
                                        <h3 className="text-emerald-400 text-2xl font-bold mt-2 font-mono">{formatBRL(stats.total_revenue ?? 0)}</h3>
                                    </GlassPanel>
                                    <GlassPanel>
                                        <p className="text-text-muted text-xs font-bold uppercase tracking-wider">Despesas</p>
                                        <h3 className="text-red-400 text-2xl font-bold mt-2 font-mono">{formatBRL(stats.total_expenses ?? 0)}</h3>
                                    </GlassPanel>
                                    <GlassPanel>
                                        <p className="text-text-muted text-xs font-bold uppercase tracking-wider">Lucro Líquido</p>
                                        <h3 className="text-blue-400 text-2xl font-bold mt-2 font-mono">{formatBRL(stats.net_profit ?? 0)}</h3>
                                        <span className="text-[11px] font-bold text-emerald-400">{Number(stats.profit_margin_pct ?? 0).toFixed(1)}% margem</span>
                                    </GlassPanel>
                                    <GlassPanel>
                                        <p className="text-text-muted text-xs font-bold uppercase tracking-wider">Pedidos (Refeição)</p>
                                        <h3 className="text-white text-2xl font-bold mt-2 font-mono">{stats.total_orders ?? 0}</h3>
                                    </GlassPanel>
                                    <GlassPanel>
                                        <p className="text-text-muted text-xs font-bold uppercase tracking-wider">Ticket Médio</p>
                                        <h3 className="text-primary text-2xl font-bold mt-2 font-mono">{formatBRL(stats.avg_ticket ?? stats.average_ticket ?? 0)}</h3>
                                    </GlassPanel>
                                    <GlassPanel>
                                        <p className="text-text-muted text-xs font-bold uppercase tracking-wider">Pedidos com Cupom</p>
                                        <h3 className="text-amber-300 text-2xl font-bold mt-2 font-mono">{stats.coupon_orders_count ?? 0}</h3>
                                        <span className="text-[11px] font-bold text-text-muted">{formatBRL(stats.coupon_discount_total ?? 0)} em desc.</span>
                                    </GlassPanel>
                                </div>

                                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                    <GlassPanel>
                                        <h3 className="text-white text-base font-bold mb-5">Top Produtos Mais Vendidos (30d)</h3>
                                        <div className="flex flex-col gap-5">
                                            {topProducts.length === 0 ? (
                                                <p className="text-text-muted text-sm text-center py-6">Nenhum dado disponível</p>
                                            ) : (
                                                topProducts.map((product, idx) => {
                                                    const salesCount = Number(product.sales ?? product.total_qty ?? 0);
                                                    return (
                                                        <div key={idx} className="flex items-center gap-4">
                                                            <div className={`size-8 rounded-lg flex items-center justify-center font-bold text-sm ${idx === 0 ? 'bg-primary/20 text-primary' : 'bg-white/5 text-text-muted'}`}>
                                                                {idx + 1}
                                                            </div>
                                                            <div className="flex-1">
                                                                <div className="flex justify-between mb-1.5">
                                                                    <span className="text-slate-100 text-sm font-semibold">{product.name}</span>
                                                                    <span className="text-text-muted text-xs font-bold">{salesCount} vendas</span>
                                                                </div>
                                                                <div className="w-full h-2 bg-white/5 rounded-full overflow-hidden">
                                                                    <div
                                                                        className="h-full bg-primary rounded-full transition-all"
                                                                        style={{ width: `${(salesCount / maxSales) * 100}%`, opacity: 1 - idx * 0.15 }}
                                                                    />
                                                                </div>
                                                            </div>
                                                        </div>
                                                    );
                                                })
                                            )}
                                        </div>
                                    </GlassPanel>

                                    <GlassPanel className="flex flex-col">
                                        <h3 className="text-white text-base font-bold mb-5">Modalidade &amp; Canais (30d)</h3>
                                        <div className="flex-1 flex flex-col justify-center gap-5 w-full">
                                            {typeDistribution.length === 0 ? (
                                                <p className="text-text-muted text-sm text-center py-6">Nenhum dado disponível</p>
                                            ) : (
                                                typeDistribution.map((type, idx) => {
                                                    const pct = totalDistribution > 0 ? ((type.count / totalDistribution) * 100).toFixed(0) : 0;
                                                    const color = CHANNEL_COLORS[type.type] || 'bg-slate-600';
                                                    return (
                                                        <div key={idx} className="flex items-center gap-4">
                                                            <div className={`size-3 rounded-full ${color}`} />
                                                            <div className="flex-1">
                                                                <div className="flex justify-between mb-1">
                                                                    <span className="text-white text-sm font-bold">{CHANNEL_LABELS[type.type] || type.type}</span>
                                                                    <span className="text-text-muted text-xs">{pct}% ({type.count})</span>
                                                                </div>
                                                                <div className="w-full h-2 bg-white/5 rounded-full overflow-hidden">
                                                                    <div className={`h-full ${color} rounded-full`} style={{ width: `${pct}%` }} />
                                                                </div>
                                                            </div>
                                                        </div>
                                                    );
                                                })
                                            )}
                                            {channelDistribution.length > 0 && (
                                                <div className="pt-3 border-t border-white/10 flex flex-wrap gap-2">
                                                    {channelDistribution.map((c) => (
                                                        <span key={c.channel} className="px-2.5 py-1 rounded-full bg-background-dark border border-border-subtle text-[11px] font-semibold text-text-muted">
                                                            {SOURCE_CHANNEL_LABELS[c.channel] || c.channel}: <strong className="text-white">{c.count}</strong>
                                                        </span>
                                                    ))}
                                                </div>
                                            )}
                                        </div>
                                    </GlassPanel>
                                </div>
                            </section>
                        </>
                    )}

                    {activeTab === 'cmv' && (
                        <div className="bg-surface border border-border-subtle rounded-2xl p-6 max-w-3xl space-y-5">
                            <div>
                                <span className="px-2.5 py-0.5 rounded-full bg-coral/10 text-coral text-[10px] font-mono font-bold uppercase">Ferramenta de Margem</span>
                                <h3 className="text-lg font-bold text-white mt-2">Calculadora de CMV Inteligente</h3>
                                <p className="text-xs text-text-muted">Fórmula: Estoque Inicial + Compras do Mês − Estoque Final = CMV</p>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div>
                                    <label className="block text-xs font-semibold text-white mb-1">Estoque inicial (R$)</label>
                                    <input type="number" value={initialStock} onChange={(e) => setInitialStock(e.target.value)} className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-background-dark text-xs text-white font-mono" />
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold text-white mb-1">Compras do mês (R$)</label>
                                    <input type="number" value={monthPurchases} onChange={(e) => setMonthPurchases(e.target.value)} className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-background-dark text-xs text-white font-mono" />
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold text-white mb-1">Estoque final (R$)</label>
                                    <input type="number" value={finalStock} onChange={(e) => setFinalStock(e.target.value)} className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-background-dark text-xs text-white font-mono" />
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold text-white mb-1">Receita do mês (R$)</label>
                                    <input type="number" value={monthRevenue} onChange={(e) => setMonthRevenue(e.target.value)} className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-background-dark text-xs text-white font-mono" />
                                </div>
                            </div>

                            <div className="p-4 rounded-xl bg-background-dark border border-border-subtle space-y-3">
                                <div className="flex items-center justify-between">
                                    <div>
                                        <p className="text-[10px] font-mono text-text-muted uppercase">CMV Percentual</p>
                                        <p className="text-2xl font-black text-white font-mono">{cmvPct.toFixed(1)}%</p>
                                    </div>
                                    <div className="text-right">
                                        <p className="text-[10px] font-mono text-text-muted uppercase">CMV Total</p>
                                        <p className="text-2xl font-black text-coral font-mono">{formatBRL(cmvTotal)}</p>
                                    </div>
                                </div>
                                <div className="h-2.5 w-full rounded-full overflow-hidden flex">
                                    <div className="w-[56%] bg-emerald-500" />
                                    <div className="w-[10%] bg-amber-400" />
                                    <div className="w-[34%] bg-coral" />
                                </div>
                                <div className="flex justify-between text-[10px] font-mono text-text-muted">
                                    <span>0%</span><span>28%</span><span>32%</span><span>50%+</span>
                                </div>
                                <div className="flex items-center justify-between pt-2">
                                    <p className="text-xs font-semibold text-white">{cmvStatus}</p>
                                    <button
                                        type="button"
                                        onClick={handleSaveCmv}
                                        disabled={savingCmv}
                                        className="h-8 px-4 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-semibold cursor-pointer"
                                    >
                                        {savingCmv ? 'Salvando...' : 'Salvar Fechamento de CMV'}
                                    </button>
                                </div>
                            </div>
                        </div>
                    )}

                    {activeTab === 'clientes' && (
                        <div className="space-y-6">
                            <div className="flex flex-wrap items-center justify-between gap-4">
                                <div>
                                    <h2 className="text-lg font-bold text-white">Clientes &amp; Base de Contatos</h2>
                                    <p className="text-xs text-text-muted">Importe clientes via planilha CSV sem spam (disparos ativam após conversa) ou exporte sua base atual.</p>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <a
                                        href="/reports/customers/csv-export"
                                        className="h-9 px-3.5 rounded-xl bg-surface border border-border-subtle text-xs font-bold text-white hover:bg-surface-hover inline-flex items-center gap-1.5"
                                    >
                                        <span className="material-symbols-outlined text-[16px]">download</span>
                                        Exportar CSV
                                    </a>
                                    <button
                                        type="button"
                                        onClick={() => setIsCsvModalOpen(true)}
                                        className="h-9 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer"
                                    >
                                        <span className="material-symbols-outlined text-[16px]">upload_file</span>
                                        + Adicionar Clientes (CSV)
                                    </button>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 max-w-2xl">
                                <StatBox icon="person_add" label="Novos Clientes (1 pedido)" value={stats.new_customers ?? 0} color="text-blue-500" />
                                <StatBox icon="favorite" label="Clientes Recorrentes (2+ pedidos)" value={stats.recurring_customers ?? 0} color="text-emerald-500" />
                            </div>

                            <div className="bg-surface border border-border-subtle rounded-2xl overflow-hidden">
                                <div className="px-5 py-3 border-b border-border-subtle flex items-center justify-between">
                                    <h3 className="text-xs font-bold text-white uppercase tracking-wider">Base de Clientes ({customersDirectory.length})</h3>
                                </div>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left text-xs border-collapse">
                                        <thead>
                                            <tr className="border-b border-border-subtle bg-white/5 text-[10px] uppercase text-text-muted">
                                                <th className="p-3">Cliente</th>
                                                <th className="p-3">Telefone</th>
                                                <th className="p-3">Pedidos</th>
                                                <th className="p-3">Cashback / Pontos</th>
                                                <th className="p-3">Permissões</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border-subtle">
                                            {customersDirectory.length === 0 ? (
                                                <tr>
                                                    <td colSpan={5} className="p-6 text-center text-text-muted">
                                                        Nenhum cliente cadastrado ainda. Clique em "+ Adicionar Clientes (CSV)" para importar sua base.
                                                    </td>
                                                </tr>
                                            ) : (
                                                customersDirectory.map((c) => (
                                                    <tr key={c.id} className="hover:bg-white/[0.02]">
                                                        <td className="p-3 font-semibold text-white">
                                                            {c.name}
                                                            {c.imported_from_csv && (
                                                                <span className="ml-2 px-1.5 py-0.5 rounded bg-purple-500/15 text-purple-300 text-[9px] font-bold">CSV</span>
                                                            )}
                                                        </td>
                                                        <td className="p-3 font-mono text-text-muted">{c.phone}</td>
                                                        <td className="p-3 font-mono text-white">{c.orders_count}</td>
                                                        <td className="p-3 font-mono text-emerald-400">
                                                            {formatBRL(c.cashback_brl)} · {c.points_balance} pts
                                                        </td>
                                                        <td className="p-3">
                                                            <div className="flex flex-wrap gap-1.5">
                                                                <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${c.allow_ai_reply ? 'bg-emerald-500/15 text-emerald-400' : 'bg-white/5 text-text-muted'}`}>
                                                                    {c.allow_ai_reply ? 'IA Ativa' : 'IA Pausada'}
                                                                </span>
                                                                <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${c.allow_marketing_dispatch ? 'bg-blue-500/15 text-blue-300' : 'bg-amber-500/15 text-amber-300'}`}>
                                                                    {c.allow_marketing_dispatch ? 'Opt-in Disparos' : 'Aguardando Interação'}
                                                                </span>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                ))
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <TabClientesCsvModal isOpen={isCsvModalOpen} onClose={() => setIsCsvModalOpen(false)} />
                        </div>
                    )}

                    {activeTab === 'qualidade' && (
                        <TabQualidade qualityStats={qualityStats} />
                    )}

                    {activeTab === 'produtos' && (
                        <div className="bg-surface border border-border-subtle rounded-xl p-5 max-w-2xl">
                            <h3 className="text-sm font-bold text-white mb-3">Ranking de Produtos</h3>
                            {topProducts.length === 0 ? (
                                <p className="text-xs text-text-muted py-6 text-center">
                                    Nenhuma venda de produto registrada nos últimos 30 dias.
                                </p>
                            ) : (
                                topProducts.map((p, i) => (
                                    <div key={i} className="flex items-center justify-between py-2 border-b border-border-subtle last:border-0 text-xs">
                                        <span className="text-white font-semibold">{i + 1}. {p.name}</span>
                                        <span className="font-mono text-emerald-500 font-bold">{p.sales ?? p.total_qty ?? 0} vendidos</span>
                                    </div>
                                ))
                            )}
                        </div>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}

import { useState, useMemo, useEffect } from 'react';
import { router, usePage } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';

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

export default function Index({ stats = {}, cmvConfig = {}, topProducts = [], typeDistribution = [], channelDistribution = [] }) {
    const { url } = usePage();

    const queryTab = useMemo(() => {
        try {
            const query = url.includes('?') ? url.split('?')[1] : '';
            const params = new URLSearchParams(query);
            const t = params.get('tab');
            if (t && ['vendas', 'cmv', 'clientes', 'produtos'].includes(t)) {
                return t;
            }
        } catch {
            // ignore parse error
        }
        return 'vendas';
    }, [url]);

    const [activeTab, setActiveTab] = useState(queryTab);

    useEffect(() => {
        setActiveTab(queryTab);
    }, [queryTab]);

    const handleTabChange = (key) => {
        setActiveTab(key);
        router.get(`/reports?tab=${key}`, {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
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
    const maxSales = topProducts.length > 0 ? Math.max(...topProducts.map((p) => p.sales)) : 1;
    const totalDistribution = typeDistribution.reduce((sum, t) => sum + t.count, 0);

    const typeLabels = { delivery: 'Delivery', pickup: 'Retirada', salon: 'Salão', dine_in: 'Salão' };
    const typeColors = { delivery: 'bg-coral', pickup: 'bg-slate-500', salon: 'bg-emerald-500', dine_in: 'bg-emerald-500' };
    const channelLabels = { digital_menu: 'Cardápio Digital', pos: 'PDV Balcão', whatsapp_ai: 'WhatsApp IA', salon: 'Salão / Mesa', ifood: 'iFood' };

    const cmvTotal = Math.max(0, (parseFloat(initialStock) || 0) + (parseFloat(monthPurchases) || 0) - (parseFloat(finalStock) || 0));
    const revVal = parseFloat(monthRevenue) || 0;
    const cmvPct = revVal > 0 ? (cmvTotal / revVal) * 100 : 0;
    const cmvStatus = cmvPct === 0 ? 'Preencha os campos' : cmvPct <= 28 ? 'CMV Saudável (Excelente)' : cmvPct <= 32 ? 'CMV em Atenção (Ajustar ficha técnica)' : 'CMV Crítico (Comendo sua margem)';

    return (
        <AppLayout>
            <div className="flex-1 overflow-y-auto">
                {/* Compact Sub-tabs Header (Brendi Relatórios style) */}
                <header className="px-6 py-3 sticky top-0 bg-background-dark/95 backdrop-blur-md z-10 border-b border-border-subtle flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-4 overflow-x-auto no-scrollbar">
                        {[
                            { key: 'vendas', label: 'Vendas & Lucro' },
                            { key: 'cmv', label: 'Calculadora de CMV' },
                            { key: 'clientes', label: 'Clientes & Retenção' },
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

                    <a
                        href="/reports/export"
                        target="_blank"
                        download
                        className="h-8 px-3 bg-surface border border-border-subtle hover:border-coral text-white text-xs font-semibold rounded-lg inline-flex items-center gap-1.5 transition-colors"
                    >
                        <span className="material-symbols-outlined text-[15px]">download</span>
                        Exportar CSV
                    </a>
                </header>

                <div className="p-6 max-w-7xl mx-auto space-y-5">
                    {activeTab === 'vendas' && (
                        <>
                            <div>
                                <p className="text-xs font-semibold text-text-muted">Total em vendas (últimos 30 dias)</p>
                                <h2 className="text-2xl font-black text-emerald-500 font-mono tracking-tight">
                                    {formatBRL(stats.total_revenue ?? 0)}
                                </h2>
                            </div>

                            {/* 6 KPI Cards (3x2 Brendi Grid) */}
                            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3.5">
                                <StatBox icon="payments" label="Faturamento bruto" value={formatBRL(stats.total_revenue ?? 0)} color="text-emerald-500" />
                                <StatBox icon="shopping_cart" label="Total de Pedidos" value={stats.total_orders ?? 0} />
                                <StatBox icon="confirmation_number" label="Ticket Médio" value={formatBRL(stats.avg_ticket ?? 0)} color="text-primary" />
                                <StatBox icon="receipt_long" label="Despesas Operacionais" value={formatBRL(stats.total_expenses ?? 0)} color="text-rose-500" />
                                <StatBox icon="trending_up" label={`Lucro Líquido (${Number(stats.profit_margin_pct ?? 0).toFixed(1)}%)`} value={formatBRL(stats.net_profit ?? 0)} color="text-blue-500" />
                                <StatBox icon="local_offer" label="Pedidos com Cupom" value={`${stats.coupon_orders_count ?? 0} (${formatBRL(stats.coupon_discount_total ?? 0)})`} />
                            </div>

                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
                                {/* Top Products */}
                                <div className="bg-surface border border-border-subtle rounded-xl p-5">
                                    <h3 className="text-sm font-bold text-white mb-4">Top Produtos Mais Vendidos</h3>
                                    <div className="space-y-3">
                                        {topProducts.length === 0 ? (
                                            <p className="text-xs text-text-muted py-6 text-center">Nenhum dado disponível</p>
                                        ) : (
                                            topProducts.map((product, idx) => (
                                                <div key={idx} className="space-y-1">
                                                    <div className="flex justify-between text-xs">
                                                        <span className="font-semibold text-white">{idx + 1}. {product.name}</span>
                                                        <span className="text-text-muted font-mono">{product.sales} vendas</span>
                                                    </div>
                                                    <div className="w-full h-2 bg-background-dark rounded-full overflow-hidden">
                                                        <div className="h-full bg-emerald-500 rounded-full" style={{ width: `${(product.sales / maxSales) * 100}%` }} />
                                                    </div>
                                                </div>
                                            ))
                                        )}
                                    </div>
                                </div>

                                {/* Platform & Type Distribution */}
                                <div className="bg-surface border border-border-subtle rounded-xl p-5">
                                    <h3 className="text-sm font-bold text-white mb-4">Distribuição por Modalidade & Canal</h3>
                                    <div className="space-y-3">
                                        {typeDistribution.map((type, idx) => {
                                            const pct = totalDistribution > 0 ? ((type.count / totalDistribution) * 100).toFixed(0) : 0;
                                            const color = typeColors[type.type] || 'bg-slate-500';
                                            return (
                                                <div key={idx} className="space-y-1">
                                                    <div className="flex justify-between text-xs">
                                                        <span className="font-semibold text-white">{typeLabels[type.type] || type.type}</span>
                                                        <span className="text-text-muted font-mono">{pct}% ({type.count})</span>
                                                    </div>
                                                    <div className="w-full h-2 bg-background-dark rounded-full overflow-hidden">
                                                        <div className={`h-full ${color} rounded-full`} style={{ width: `${pct}%` }} />
                                                    </div>
                                                </div>
                                            );
                                        })}
                                        {channelDistribution.length > 0 && (
                                            <div className="pt-3 border-t border-border-subtle flex flex-wrap gap-2">
                                                {channelDistribution.map((c) => (
                                                    <span key={c.channel} className="px-2.5 py-1 rounded-full bg-background-dark border border-border-subtle text-[11px] font-semibold text-text-muted">
                                                        {channelLabels[c.channel] || c.channel}: <strong className="text-white">{c.count}</strong>
                                                    </span>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                </div>
                            </div>
                        </>
                    )}

                    {activeTab === 'cmv' && (
                        /* Brendi Interactive CMV Calculator (Screenshot 10) */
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
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 max-w-2xl">
                            <StatBox icon="person_add" label="Novos Clientes (1 pedido)" value={stats.new_customers ?? 0} color="text-blue-500" />
                            <StatBox icon="favorite" label="Clientes Recorrentes (2+ pedidos)" value={stats.recurring_customers ?? 0} color="text-emerald-500" />
                        </div>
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
                                        <span className="font-mono text-emerald-500 font-bold">{p.sales} vendidos</span>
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

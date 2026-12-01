import { Link } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import useI18n from '@/hooks/useI18n';

function StatCard({ icon, label, value, valueColor = 'text-white', trend = null, trendColor = 'text-emerald-500' }) {
    return (
        <div className="bg-surface border border-border-subtle rounded-xl p-4 flex flex-col gap-1.5 relative overflow-hidden group">
            <div className="flex items-center justify-between">
                <p className="text-text-muted text-[11px] font-semibold uppercase tracking-wider flex items-center gap-1.5">
                    <span className="material-symbols-outlined text-[15px] text-coral">{icon}</span>
                    {label}
                </p>
                {trend && (
                    <span className={`px-2 py-0.5 bg-emerald-500/10 ${trendColor} text-[11px] font-bold rounded-full`}>
                        {trend}
                    </span>
                )}
            </div>
            <h3 className={`${valueColor} text-xl font-bold tracking-tight font-mono`}>{value}</h3>
        </div>
    );
}

export default function Index({ stats = {}, recentOrders = [] }) {
    const { t, formatCurrency } = useI18n();

    const statusConfig = {
        pending: { label: t('status.pending'), color: 'bg-amber-500/15 text-amber-500 border-amber-500/25', icon: 'schedule' },
        accepted: { label: 'Aceito', color: 'bg-blue-500/15 text-blue-500 border-blue-500/25', icon: 'thumb_up' },
        preparing: { label: t('status.preparing'), color: 'bg-blue-500/15 text-blue-500 border-blue-500/25', icon: 'skillet' },
        ready: { label: t('status.ready'), color: 'bg-purple-500/15 text-purple-500 border-purple-500/25', icon: 'done_all' },
        dispatched: { label: 'Em Entrega', color: 'bg-emerald-500/15 text-emerald-500 border-emerald-500/25', icon: 'two_wheeler' },
        paid: { label: t('status.paid'), color: 'bg-emerald-500/15 text-emerald-500 border-emerald-500/25', icon: 'paid' },
        delivered: { label: t('status.delivered'), color: 'bg-emerald-500/15 text-emerald-500 border-emerald-500/25', icon: 'local_shipping' },
    };

    const revDiff = stats.revenue_today - (stats.revenue_yesterday || 0);
    const revTrend = stats.revenue_yesterday > 0
        ? `${revDiff >= 0 ? '+' : ''}${((revDiff / stats.revenue_yesterday) * 100).toFixed(0)}%`
        : null;

    const quickLinks = [
        { href: '/pos', icon: 'point_of_sale', label: t('dashboard.quickActions.openPos'), desc: 'Venda rápida balcão' },
        { href: '/orders', icon: 'view_kanban', label: 'Gestor & Cozinha', desc: 'Kanban + KDS unificado' },
        { href: '/orders?view=kds', icon: 'skillet', label: t('dashboard.quickActions.kitchenKds'), desc: 'Modo Cozinha ao vivo' },
        { href: '/floor', icon: 'table_restaurant', label: t('dashboard.quickActions.floorMap'), desc: 'Mesas e QR Code' },
        { href: '/marketing', icon: 'campaign', label: 'Marketing & Cupons', desc: 'Cashback e disparos' },
        { href: '/ai-agents', icon: 'auto_awesome', label: '11 Agentes IA', desc: 'WhatsApp 24h' },
    ];

    return (
        <AppLayout>
            <div className="flex-1 overflow-y-auto">
                {/* Compact Header */}
                <header className="flex items-center justify-between px-6 py-3.5 sticky top-0 bg-background-dark/90 backdrop-blur-md z-10 border-b border-border-subtle">
                    <div className="flex items-center gap-3">
                        <div className="w-8 h-8 bg-coral/15 rounded-lg flex items-center justify-center text-coral">
                            <span className="material-symbols-outlined text-[18px]">dashboard</span>
                        </div>
                        <div>
                            <h2 className="text-white text-base font-bold tracking-tight leading-tight">{t('dashboard.title')}</h2>
                            <p className="text-text-muted text-[11px]">{t('dashboard.subtitle')}</p>
                        </div>
                    </div>
                    <div className="flex items-center gap-2">
                        <div className={`flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold border ${stats.cash_register_open ? 'bg-emerald-500/10 text-emerald-500 border-emerald-500/20' : 'bg-red-500/10 text-red-500 border-red-500/20'}`}>
                            <span className="w-1.5 h-1.5 rounded-full bg-current animate-pulse" />
                            {stats.cash_register_open ? t('dashboard.cashRegisterOpen') : t('dashboard.cashRegisterClosed')}
                        </div>
                    </div>
                </header>

                <div className="p-6 max-w-7xl mx-auto flex flex-col gap-5">
                    {/* KPI Section */}
                    <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3.5">
                        <StatCard icon="payments" label={t('dashboard.stats.revenueToday')} value={formatCurrency(stats.revenue_today ?? 0)} valueColor="text-emerald-500" trend={revTrend} />
                        <StatCard icon="receipt_long" label={t('dashboard.stats.ordersToday')} value={stats.orders_today ?? 0} />
                        <StatCard icon="pending_actions" label={t('dashboard.stats.inProgress')} value={stats.active_orders ?? 0} valueColor="text-amber-500" />
                        <StatCard icon="inventory_2" label={t('dashboard.stats.activeProducts')} value={(stats.products_count ?? 0) + (stats.flavors_count ?? 0)} valueColor="text-primary" />
                    </div>

                    {/* Compact Quick Actions (All Directions) */}
                    <div className="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-2.5">
                        {quickLinks.map((q) => (
                            <Link
                                key={q.href}
                                href={q.href}
                                className="flex items-center gap-2.5 p-3 rounded-xl border border-border-subtle bg-surface hover:bg-surface-hover hover:border-coral/30 transition-all group"
                            >
                                <div className="w-8 h-8 rounded-lg bg-coral/10 flex items-center justify-center text-coral group-hover:bg-coral group-hover:text-white transition-colors shrink-0">
                                    <span className="material-symbols-outlined text-[18px]">{q.icon}</span>
                                </div>
                                <div className="min-w-0">
                                    <p className="text-xs font-bold text-white truncate">{q.label}</p>
                                    <p className="text-[10px] text-text-muted truncate">{q.desc}</p>
                                </div>
                            </Link>
                        ))}
                    </div>

                    {/* Recent Orders */}
                    <div className="rounded-xl border border-border-subtle bg-surface overflow-hidden">
                        <div className="px-4 py-3 border-b border-border-subtle flex items-center justify-between">
                            <h3 className="text-white text-sm font-bold">{t('dashboard.recentOrders.title')}</h3>
                            <Link href="/orders" className="text-coral text-xs font-semibold hover:underline">{t('dashboard.recentOrders.viewAll')}</Link>
                        </div>
                        {recentOrders.length === 0 ? (
                            <div className="flex flex-col items-center justify-center py-8 text-text-muted">
                                <span className="material-symbols-outlined text-2xl mb-1.5">inbox</span>
                                <p className="text-xs">{t('dashboard.recentOrders.empty')}</p>
                            </div>
                        ) : (
                            recentOrders.map((order, idx) => {
                                const st = statusConfig[order.status] || { label: t('common.unknown'), color: 'bg-zinc-500/15 text-zinc-400 border-zinc-500/25', icon: 'help' };
                                return (
                                    <div key={order.id} className={`flex items-center justify-between px-4 py-2.5 hover:bg-surface-hover transition-colors ${idx < recentOrders.length - 1 ? 'border-b border-border-subtle' : ''}`}>
                                        <div className="flex items-center gap-3 min-w-0">
                                            <span className="text-xs font-bold text-primary font-mono">#{order.short_code || String(order.id).substring(0, 5).toUpperCase()}</span>
                                            <span className="text-xs text-white font-medium truncate">{order.customer_name}</span>
                                        </div>
                                        <div className="flex items-center gap-4 shrink-0">
                                            <span className="text-xs font-bold text-emerald-500 font-mono">{formatCurrency(order.total_amount)}</span>
                                            <span className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold border ${st.color}`}>
                                                <span className="material-symbols-outlined text-[13px]">{st.icon}</span>
                                                {st.label}
                                            </span>
                                            <span className="text-[11px] text-text-muted hidden sm:inline">{order.created_at}</span>
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}

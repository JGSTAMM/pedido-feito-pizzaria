import { useState, useEffect, useMemo } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout';
import TrafficTab from './TrafficTab';
import ProspectorTab from './ProspectorTab';

const MARKETING_TAB_ALIASES = {
    prospector: 'prospector',
    prospectar: 'prospector',
    leads: 'prospector',
    broadcasts: 'broadcasts',
    disparos: 'broadcasts',
    recovery: 'recovery',
    recuperador: 'recovery',
    loyalty: 'loyalty',
    fidelidade: 'loyalty',
    coupons: 'coupons',
    cupons: 'coupons',
    traffic: 'traffic',
    trafego: 'traffic',
};

function parseMarketingQuery(urlStr = '') {
    const queryStr = urlStr.includes('?')
        ? urlStr.split('?')[1]
        : (typeof window !== 'undefined' ? window.location.search.slice(1) : '');
    const params = new URLSearchParams(queryStr);
    const rawTab = (params.get('tab') || '').toLowerCase().trim();
    return {
        tab: MARKETING_TAB_ALIASES[rawTab] || 'broadcasts',
        sub: (params.get('sub') || '').toLowerCase().trim(),
    };
}

export default function Index({
    coupons = [],
    campaigns = [],
    adCampaigns = [],
    campaignDispatches = [],
    loyalty = {},
    smartBroadcasts = {},
    chatRecoveryStats = {},
    abandonedCartStats = {},
    paidTraffic = {},
    prospectorLeads = [],
    googlePlacesConfigured = false,
    saasLeadStats = null,
}) {
    const { url = '', props: pageProps = {} } = usePage();
    const { flash, storeSetting, isSaasHqMode = false } = pageProps;
    const parsedQuery = useMemo(() => parseMarketingQuery(url), [url]);
    const [activeTab, setActiveTab] = useState(
        isSaasHqMode && !url.includes('tab=') ? 'prospector' : parsedQuery.tab
    );

    useEffect(() => {
        if (url.includes('tab=')) {
            setActiveTab(parsedQuery.tab);
        }
    }, [parsedQuery.tab, url]);
    const [isCouponModalOpen, setIsCouponModalOpen] = useState(false);
    const [isCampaignModalOpen, setIsCampaignModalOpen] = useState(false);
    const [isAdCampaignModalOpen, setIsAdCampaignModalOpen] = useState(false);
    const [isDirectDispatchOpen, setIsDirectDispatchOpen] = useState(false);
    const [sendingDirect, setSendingDirect] = useState(false);
    const [smartRulesState, setSmartRulesState] = useState(smartBroadcasts.smart_rules || []);
    const [savingSmartRules, setSavingSmartRules] = useState(false);
    const smartStrategies = smartBroadcasts.strategies || [];

    const handleSaveSmartRules = (runNow = false) => {
        setSavingSmartRules(true);
        router.post('/marketing/smart-rules', {
            rules: smartRulesState,
            run_now: runNow,
        }, {
            preserveScroll: true,
            onFinish: () => setSavingSmartRules(false),
        });
    };
    const [directForm, setDirectForm] = useState({
        customer_name: '',
        phone: '',
        message: isSaasHqMode
            ? 'Olá {nome}! Tudo bem? No Pedido Feito 2.0 seu restaurante tem Cardápio Próprio com 0% comissão + PDV + KDS + 11 IAs no WhatsApp. Teste 15 dias grátis em {link_planos}'
            : 'Olá {nome}! Temos o cupom especial {cupom} com desconto liberado para você pedir hoje em nosso cardápio digital!',
        open_whatsapp_tab: true,
    });

    // Coupon form
    const couponForm = useForm({
        code: '',
        description: '',
        discount_type: 'percentage',
        discount_value: '10',
        min_order_amount: '40',
        max_uses: '',
        show_on_menu: true,
    });

    // Campaign form
    const campaignForm = useForm({
        title: '',
        type: 'smart_dispatch',
        audience_filter: 'all',
        channel: 'whatsapp',
        message_template: isSaasHqMode
            ? 'Olá {nome}! Tudo bem com o restaurante {restaurante}? Saia dos 27% de taxa dos aplicativos e teste 15 dias grátis o Pedido Feito 2.0: {link_planos}'
            : 'Olá {nome}! Temos uma condição especial para você matar a fome hoje: use o cupom e aproveite!',
        coupon_id: coupons[0]?.id || '',
        discount_label: isSaasHqMode ? '15 Dias Grátis' : '10% OFF',
        schedule_type: 'immediate',
        send_hour: '19:00',
        days_of_week: ['fri', 'sat', 'sun'],
    });

    // Ad Campaign form
    const adCampaignForm = useForm({
        name: 'Campanha Meta Ads - Bairro Centro',
        platform: 'meta_ads',
        utm_campaign: `insta_${Date.now().toString().slice(-6)}`,
        daily_budget: '10.00',
        weekly_management_fee: '60.00',
        target_audience: 'Raio 5km - Público 18 a 50 anos',
    });

    // Loyalty form
    const loyaltyForm = useForm({
        cashback_enabled: Boolean(loyalty.cashback_enabled ?? true),
        cashback_percentage: String(loyalty.cashback_percentage ?? 5),
        cashback_valid_days: String(loyalty.cashback_valid_days ?? 30),
        points_enabled: Boolean(loyalty.points_enabled ?? true),
        points_per_real: String(loyalty.points_per_real ?? 1),
        points_reward_goal: String(loyalty.points_reward_goal ?? 100),
        points_reward_name: String(loyalty.points_reward_name ?? 'R$ 25 de Desconto no Próximo Pedido'),
    });

    const formatBRL = (v) => `R$ ${Number(v || 0).toFixed(2).replace('.', ',')}`;

    const handleCreateCoupon = (e) => {
        e.preventDefault();
        couponForm.post('/marketing/coupons', {
            preserveScroll: true,
            onSuccess: () => {
                setIsCouponModalOpen(false);
                couponForm.reset();
            },
        });
    };

    const handleCreateCampaign = (e) => {
        e.preventDefault();
        campaignForm.post('/marketing/campaigns', {
            preserveScroll: true,
            onSuccess: () => {
                setIsCampaignModalOpen(false);
                campaignForm.reset();
            },
        });
    };

    const handleCreateAdCampaign = (e) => {
        e.preventDefault();
        adCampaignForm.post('/marketing/ad-campaigns', {
            preserveScroll: true,
            onSuccess: () => {
                setIsAdCampaignModalOpen(false);
                adCampaignForm.reset();
            },
        });
    };

    const handleSaveLoyalty = (e) => {
        e.preventDefault();
        loyaltyForm.post('/marketing/loyalty', { preserveScroll: true });
    };

    const handleTriggerDispatch = async (campaignId) => {
        try {
            const res = await axios.post(`/marketing/campaigns/${campaignId}/dispatch`);
            if (res.data.success) {
                router.reload({ preserveScroll: true });
            }
        } catch {
            router.post(`/marketing/campaigns/${campaignId}/dispatch`, {}, { preserveScroll: true });
        }
    };

    const handleDirectDispatch = async (e) => {
        e.preventDefault();
        if (!directForm.phone.trim() || sendingDirect) return;
        setSendingDirect(true);
        try {
            const res = await axios.post('/marketing/direct-dispatch', directForm);
            if (res.data.success) {
                if (directForm.open_whatsapp_tab && res.data.wa_me_url && typeof window !== 'undefined') {
                    window.open(res.data.wa_me_url, '_blank', 'noopener,noreferrer');
                }
                setIsDirectDispatchOpen(false);
                setDirectForm({
                    customer_name: '',
                    phone: '',
                    message: 'Olá {nome}! Temos o cupom especial {cupom} com desconto liberado para você pedir hoje em nosso cardápio digital!',
                    open_whatsapp_tab: true,
                });
                router.reload({ preserveScroll: true });
            }
        } catch (err) {
            alert('Erro ao disparar: ' + (err.response?.data?.message || err.message));
        } finally {
            setSendingDirect(false);
        }
    };

    const handleQuickCustomerWhatsApp = async (customer, customMessage) => {
        try {
            const res = await axios.post('/marketing/direct-dispatch', {
                customer_name: customer.name,
                phone: customer.phone,
                message: customMessage,
            });
            if (res.data.wa_me_url && typeof window !== 'undefined') {
                window.open(res.data.wa_me_url, '_blank', 'noopener,noreferrer');
            }
            router.reload({ preserveScroll: true });
        } catch {
            if (customer.wa_me_url && typeof window !== 'undefined') {
                window.open(customer.wa_me_url, '_blank', 'noopener,noreferrer');
            }
        }
    };

    const handleRecoverCart = async (cart) => {
        try {
            const res = await axios.post(`/marketing/abandoned-carts/${cart.id}/recover`);
            if (res.data.wa_me_url && typeof window !== 'undefined') {
                window.open(res.data.wa_me_url, '_blank', 'noopener,noreferrer');
            }
            router.reload({ preserveScroll: true });
        } catch {
            router.post(`/marketing/abandoned-carts/${cart.id}/recover`, {}, { preserveScroll: true });
        }
    };

    const cashbackSimValue = (100 * (parseFloat(loyaltyForm.data.cashback_percentage) || 0)) / 100;

    const currentCampaigns = campaigns.length > 0 ? campaigns : (smartBroadcasts.campaigns || []);
    const recoveredAmount = Number(abandonedCartStats.recovered_amount || 0);
    const abandonedAmount = Number(abandonedCartStats.abandoned_amount || 0);
    const totalCartValue = recoveredAmount + abandonedAmount;
    const recoveryRate = totalCartValue > 0 ? Math.round((recoveredAmount / totalCartValue) * 100) : 0;

    return (
        <AppLayout>
            <div className="flex-1 overflow-y-auto">
                {/* Sub-navigation */}
                <header className="px-6 py-3 border-b border-border-subtle bg-surface flex flex-wrap items-center justify-between gap-3 sticky top-0 z-10">
                    <div className="flex items-center gap-4 overflow-x-auto no-scrollbar">
                        {(isSaasHqMode
                            ? [
                                { key: 'prospector', label: 'Busca Google Places & CRM', icon: 'travel_explore' },
                                { key: 'broadcasts', label: 'Disparos WhatsApp (Leads SaaS)', icon: 'send' },
                                { key: 'traffic', label: 'Tráfego Pago (Meta Ads)', icon: 'trending_up' },
                            ]
                            : [
                                { key: 'broadcasts', label: 'Disparos Inteligentes', icon: 'send' },
                                { key: 'recovery', label: 'Recuperador de Conversas', icon: 'sync' },
                                { key: 'loyalty', label: 'Programas de Fidelidade', icon: 'stars' },
                                { key: 'coupons', label: 'Cupons de Desconto', icon: 'confirmation_number' },
                                { key: 'traffic', label: 'Tráfego Pago', icon: 'trending_up' },
                            ]
                        ).map((tab) => (
                            <button
                                key={tab.key}
                                type="button"
                                onClick={() => setActiveTab(tab.key)}
                                className={`pb-1.5 pt-1 text-xs font-semibold border-b-2 transition-colors whitespace-nowrap cursor-pointer flex items-center gap-1.5 ${
                                    activeTab === tab.key
                                        ? 'border-purple-600 text-purple-600 dark:border-purple-400 dark:text-purple-400'
                                        : 'border-transparent text-text-muted hover:text-text-main'
                                }`}
                            >
                                <span className="material-symbols-outlined text-[15px]">{tab.icon}</span>
                                {tab.label}
                            </button>
                        ))}
                    </div>

                    <div className="flex items-center gap-2">
                        {activeTab === 'broadcasts' && (
                            <>
                                <button
                                    type="button"
                                    onClick={() => setIsDirectDispatchOpen(true)}
                                    className="h-8 px-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-xs font-semibold inline-flex items-center gap-1 cursor-pointer transition-colors shadow-xs"
                                >
                                    <span className="material-symbols-outlined text-[15px]">chat</span>
                                    Disparo Individual / Teste
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setIsCampaignModalOpen(true)}
                                    className="h-8 px-3 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-semibold inline-flex items-center gap-1 cursor-pointer transition-colors shadow-xs"
                                >
                                    <span className="material-symbols-outlined text-[15px]">add</span>
                                    Nova Campanha
                                </button>
                            </>
                        )}
                        {activeTab === 'coupons' && (
                            <button
                                type="button"
                                onClick={() => setIsCouponModalOpen(true)}
                                className="h-8 px-3 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-semibold inline-flex items-center gap-1 cursor-pointer transition-colors shadow-xs"
                            >
                                <span className="material-symbols-outlined text-[15px]">add</span>
                                Novo Cupom
                            </button>
                        )}
                        {activeTab === 'traffic' && (
                            <button
                                type="button"
                                onClick={() => setIsAdCampaignModalOpen(true)}
                                className="h-8 px-3 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-semibold inline-flex items-center gap-1 cursor-pointer transition-colors shadow-xs"
                            >
                                <span className="material-symbols-outlined text-[15px]">add</span>
                                Novo Anúncio
                            </button>
                        )}
                    </div>
                </header>

                <div className="p-6 max-w-7xl mx-auto space-y-5">
                    {/* 0. PROSPECTOR DE LEADS B2B (GOOGLE PLACES + FUNIL SAAS HQ) */}
                    {activeTab === 'prospector' && (
                        <ProspectorTab
                            leads={prospectorLeads}
                            googlePlacesConfigured={googlePlacesConfigured}
                            saasLeadStats={saasLeadStats}
                        />
                    )}

                    {/* 1. DISPAROS INTELIGENTES */}
                    {activeTab === 'broadcasts' && (
                        <div className="space-y-5">
                            <div>
                                <h2 className="text-base font-bold text-text-main">Disparos Inteligentes Automatizados</h2>
                                <p className="text-xs text-text-muted">Campanhas segmentadas com 5 níveis de incentivo, teto semanal de cupons e produtos com divulgação liberada ({smartBroadcasts.promo_products_count ?? 0}).</p>
                            </div>

                            {/* 3 Campanhas Fixas Autônomas (Estilo Brendi) */}
                            {smartRulesState.length > 0 && (
                                <div className="space-y-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <h3 className="text-xs font-bold uppercase tracking-wider text-text-main">
                                            Automações Inteligentes por Ciclo de Vida (3 Campanhas Fixas)
                                        </h3>
                                        <div className="flex items-center gap-2">
                                            <button
                                                type="button"
                                                disabled={savingSmartRules}
                                                onClick={() => handleSaveSmartRules(false)}
                                                className="h-8 px-3 rounded-lg bg-surface border border-border-subtle text-xs font-bold text-text-main hover:bg-surface-hover cursor-pointer"
                                            >
                                                Salvar Regras
                                            </button>
                                            <button
                                                type="button"
                                                disabled={savingSmartRules}
                                                onClick={() => handleSaveSmartRules(true)}
                                                className="h-8 px-3 rounded-lg bg-purple-600 hover:bg-purple-500 pf-keep-white text-white text-xs font-bold cursor-pointer"
                                            >
                                                Salvar &amp; Executar Agora
                                            </button>
                                        </div>
                                    </div>

                                    <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
                                        {smartRulesState.map((rule) => (
                                            <div key={rule.key} className="bg-surface border border-border-subtle rounded-2xl p-4 space-y-3">
                                                <div className="flex items-start justify-between gap-2">
                                                    <div>
                                                        <h4 className="text-sm font-bold text-text-main">{rule.title}</h4>
                                                        <p className="text-[11px] text-text-muted mt-0.5">{rule.subtitle}</p>
                                                    </div>
                                                    <input
                                                        type="checkbox"
                                                        checked={Boolean(rule.enabled)}
                                                        onChange={(e) => setSmartRulesState((prev) => prev.map((r) => (r.key === rule.key ? { ...r, enabled: e.target.checked } : r)))}
                                                        className="w-4 h-4 rounded text-purple-600 cursor-pointer shrink-0 mt-1"
                                                        aria-label={`Ativar ${rule.title}`}
                                                    />
                                                </div>

                                                <div className="space-y-2 text-xs">
                                                    <div>
                                                        <label className="text-[10px] font-bold uppercase text-text-muted block mb-1">Estratégia de Incentivo (1 a 5)</label>
                                                        <select
                                                            value={rule.strategy}
                                                            onChange={(e) => setSmartRulesState((prev) => prev.map((r) => (r.key === rule.key ? { ...r, strategy: Number(e.target.value) } : r)))}
                                                            className="w-full bg-surface-card border border-border-subtle rounded-lg px-2.5 py-1.5 text-text-main"
                                                        >
                                                            {smartStrategies.map((st) => (
                                                                <option key={st.level} value={st.level}>
                                                                    {st.level}. {st.name} ({st.label})
                                                                </option>
                                                            ))}
                                                        </select>
                                                    </div>
                                                    <div className="grid grid-cols-2 gap-2">
                                                        <div>
                                                            <label className="text-[10px] font-bold uppercase text-text-muted block mb-1">Cupom</label>
                                                            <input
                                                                type="text"
                                                                value={rule.coupon_code}
                                                                onChange={(e) => setSmartRulesState((prev) => prev.map((r) => (r.key === rule.key ? { ...r, coupon_code: e.target.value.toUpperCase() } : r)))}
                                                                className="w-full bg-surface-card border border-border-subtle rounded-lg px-2.5 py-1.5 text-text-main font-mono uppercase"
                                                            />
                                                        </div>
                                                        <div>
                                                            <label className="text-[10px] font-bold uppercase text-text-muted block mb-1">Teto/Semana</label>
                                                            <input
                                                                type="number"
                                                                min="1"
                                                                max="1000"
                                                                value={rule.weekly_limit}
                                                                onChange={(e) => setSmartRulesState((prev) => prev.map((r) => (r.key === rule.key ? { ...r, weekly_limit: Number(e.target.value) } : r)))}
                                                                className="w-full bg-surface-card border border-border-subtle rounded-lg px-2.5 py-1.5 text-text-main font-mono"
                                                            />
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}

                            {/* Cards de Métricas */}
                            <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
                                <div className="bg-surface border border-border-subtle rounded-xl p-4 flex items-center justify-between">
                                    <div>
                                        <p className="text-xs text-text-muted">Novos Clientes</p>
                                        <p className="text-lg font-bold font-mono text-text-main">{smartBroadcasts.new_customers_count ?? 0}</p>
                                    </div>
                                    <span className="p-2 rounded-lg bg-purple-500/10 text-purple-600 material-symbols-outlined">person_add</span>
                                </div>
                                <div className="bg-surface border border-border-subtle rounded-xl p-4 flex items-center justify-between">
                                    <div>
                                        <p className="text-xs text-text-muted">Clientes Recorrentes</p>
                                        <p className="text-lg font-bold font-mono text-emerald-600">{smartBroadcasts.recurring_customers_count ?? 0}</p>
                                    </div>
                                    <span className="p-2 rounded-lg bg-emerald-500/10 text-emerald-600 material-symbols-outlined">repeat</span>
                                </div>
                                <div className="bg-surface border border-border-subtle rounded-xl p-4 flex items-center justify-between">
                                    <div>
                                        <p className="text-xs text-text-muted">Inativos (+15 dias)</p>
                                        <p className="text-lg font-bold font-mono text-amber-600">{smartBroadcasts.inactive_customers_count ?? 0}</p>
                                    </div>
                                    <span className="p-2 rounded-lg bg-amber-500/10 text-amber-600 material-symbols-outlined">alarm</span>
                                </div>
                                <div className="bg-surface border border-border-subtle rounded-xl p-4 flex items-center justify-between">
                                    <div>
                                        <p className="text-xs text-text-muted">Pedidos c/ Cupons</p>
                                        <p className="text-lg font-bold font-mono text-purple-600">{smartBroadcasts.coupon_orders_count ?? 0}</p>
                                    </div>
                                    <span className="p-2 rounded-lg bg-purple-500/10 text-purple-600 material-symbols-outlined">local_activity</span>
                                </div>
                            </div>

                            {/* Lista de Campanhas */}
                            <div className="bg-surface border border-border-subtle rounded-xl overflow-hidden">
                                <div className="px-4 py-3 border-b border-border-subtle flex items-center justify-between">
                                    <h3 className="text-xs font-bold text-text-main uppercase tracking-wider">Campanhas Configuradas</h3>
                                    <span className="text-[11px] text-text-muted">{currentCampaigns.length} campanha(s) ativas</span>
                                </div>
                                <div className="divide-y divide-border-subtle">
                                    {currentCampaigns.length === 0 ? (
                                        <div className="p-8 text-center text-text-muted text-xs">
                                            Nenhuma campanha criada ainda. Clique em "+ Nova Campanha" para começar.
                                        </div>
                                    ) : (
                                        currentCampaigns.map((camp) => (
                                            <div key={camp.id} className="p-4 flex flex-col md:flex-row items-start md:items-center justify-between gap-3 hover:bg-surface-hover transition-colors">
                                                <div className="space-y-1 flex-1">
                                                    <div className="flex items-center gap-2">
                                                        <h4 className="text-xs font-bold text-text-main">{camp.title}</h4>
                                                        <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${
                                                            camp.status === 'active' ? 'bg-emerald-500/10 text-emerald-600' : 'bg-slate-500/15 text-text-muted'
                                                        }`}>
                                                            {camp.status === 'active' ? 'Ativa' : 'Pausada'}
                                                        </span>
                                                        <span className="px-2 py-0.5 rounded-full bg-purple-500/10 text-purple-600 text-[10px] font-medium">
                                                            {camp.audience_filter === 'inactive_15d' ? 'Inativos 15d' : camp.audience_filter === 'high_value' ? 'VIPs' : 'Todos'}
                                                        </span>
                                                    </div>
                                                    <p className="text-xs text-text-muted line-clamp-1 italic">"{camp.message_template}"</p>
                                                    <div className="flex items-center gap-4 text-[11px] text-text-muted pt-1">
                                                        <span>Enviados: <strong className="font-mono text-text-main">{camp.total_sent ?? 0}</strong></span>
                                                        <span>Abertos: <strong className="font-mono text-text-main">{camp.total_opened ?? 0}</strong></span>
                                                        <span>Convertidos: <strong className="font-mono text-emerald-600">{camp.total_converted ?? 0}</strong></span>
                                                        <span>Receita: <strong className="font-mono text-text-main">{formatBRL(camp.revenue_generated ?? 0)}</strong></span>
                                                    </div>
                                                </div>

                                                <div className="flex items-center gap-2">
                                                    <button
                                                        type="button"
                                                        onClick={() => handleTriggerDispatch(camp.id)}
                                                        className="h-7 px-3 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-[11px] font-semibold inline-flex items-center gap-1 cursor-pointer transition-colors shadow-xs"
                                                    >
                                                        <span className="material-symbols-outlined text-[14px]">send</span>
                                                        Disparar Agora
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => router.post(`/marketing/campaigns/${camp.id}/toggle`, {}, { preserveScroll: true })}
                                                        className="h-7 px-2.5 rounded-lg border border-border-subtle hover:bg-surface-hover text-text-muted hover:text-text-main text-[11px] font-medium cursor-pointer"
                                                    >
                                                        {camp.status === 'active' ? 'Pausar' : 'Ativar'}
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => confirm('Excluir esta campanha?') && router.delete(`/marketing/campaigns/${camp.id}`)}
                                                        className="h-7 px-2 rounded-lg text-text-muted hover:text-red-500 cursor-pointer"
                                                        title="Excluir"
                                                    >
                                                        <span className="material-symbols-outlined text-[15px]">delete</span>
                                                    </button>
                                                </div>
                                            </div>
                                        ))
                                    )}
                                </div>
                            </div>

                            {/* Clientes Inativos Prontos para Disparo Individual + Histórico de Disparos */}
                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
                                {/* Clientes Inativos */}
                                <div className="bg-surface border border-border-subtle rounded-xl overflow-hidden">
                                    <div className="px-4 py-3 border-b border-border-subtle flex items-center justify-between">
                                        <h3 className="text-xs font-bold text-text-main uppercase tracking-wider">Clientes Inativos Prontos p/ Reativação</h3>
                                        <span className="text-[11px] text-text-muted">{(smartBroadcasts.inactive_customers || []).length} cliente(s)</span>
                                    </div>
                                    <div className="divide-y divide-border-subtle max-h-72 overflow-y-auto">
                                        {(smartBroadcasts.inactive_customers || []).length === 0 ? (
                                            <p className="p-6 text-center text-xs text-text-muted">Nenhum cliente inativo no momento.</p>
                                        ) : (
                                            (smartBroadcasts.inactive_customers || []).map((c) => (
                                                <div key={c.id} className="px-4 py-2.5 flex items-center justify-between gap-2 hover:bg-surface-hover text-xs">
                                                    <div>
                                                        <p className="font-semibold text-text-main">{c.name}</p>
                                                        <p className="text-[10px] text-text-muted font-mono">{c.phone} • {c.last_order_at}</p>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleQuickCustomerWhatsApp(c, 'Olá {nome}! Sentimos sua falta 🍕 Use o cupom {cupom} para pedir hoje com desconto especial!')}
                                                        className="h-7 px-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-[10px] font-semibold inline-flex items-center gap-1 cursor-pointer"
                                                    >
                                                        <span className="material-symbols-outlined text-[13px]">send</span>
                                                        Disparar Cupom
                                                    </button>
                                                </div>
                                            ))
                                        )}
                                    </div>
                                </div>

                                {/* Fila e Histórico de Disparos Realizados */}
                                <div className="bg-surface border border-border-subtle rounded-xl overflow-hidden">
                                    <div className="px-4 py-3 border-b border-border-subtle flex items-center justify-between">
                                        <h3 className="text-xs font-bold text-text-main uppercase tracking-wider">Histórico Real de Disparos (WhatsApp)</h3>
                                        <span className="text-[11px] text-emerald-500 font-semibold">{campaignDispatches.length} registro(s)</span>
                                    </div>
                                    <div className="divide-y divide-border-subtle max-h-72 overflow-y-auto">
                                        {campaignDispatches.length === 0 ? (
                                            <p className="p-6 text-center text-xs text-text-muted">
                                                Nenhum disparo executado ainda. Clique em "Disparar Agora" em uma campanha ou em "Disparo Individual".
                                            </p>
                                        ) : (
                                            campaignDispatches.map((d) => (
                                                <div key={d.id} className="px-4 py-2.5 flex items-center justify-between gap-2 hover:bg-surface-hover text-xs">
                                                    <div className="min-w-0 flex-1">
                                                        <div className="flex items-center gap-1.5">
                                                            <span className="font-bold text-text-main truncate">{d.customer_name}</span>
                                                            <span className="text-[10px] font-mono text-text-muted">({d.customer_phone})</span>
                                                            <span className="px-1.5 py-0.5 rounded bg-emerald-500/10 text-emerald-500 text-[9px] font-bold uppercase">
                                                                {d.status}
                                                            </span>
                                                        </div>
                                                        <p className="text-[11px] text-text-muted truncate">{d.message}</p>
                                                    </div>
                                                    {d.wa_me_url && (
                                                        <a
                                                            href={d.wa_me_url}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="h-7 px-2.5 rounded-lg border border-emerald-500/30 bg-emerald-500/10 text-emerald-500 hover:bg-emerald-600 hover:text-white text-[10px] font-semibold inline-flex items-center gap-1 shrink-0"
                                                        >
                                                            Abrir WhatsApp
                                                        </a>
                                                    )}
                                                </div>
                                            ))
                                        )}
                                    </div>
                                </div>
                            </div>
                        </div>
                    )}

                    {/* 2. RECUPERADOR DE CONVERSAS (ABANDONED CARTS) */}
                    {activeTab === 'recovery' && (
                        <div className="space-y-5">
                            <div>
                                <h2 className="text-base font-bold text-text-main">Recuperador de Conversas WhatsApp &amp; Carrinhos Abandonados</h2>
                                <p className="text-xs text-text-muted">Acompanhe conversas paradas retomadas pela Maya (30 dias) e carrinhos abandonados do cardápio digital.</p>
                            </div>

                            {/* KPIs 30d do Recuperador de Conversas WhatsApp */}
                            <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
                                <div className="bg-surface border border-border-subtle rounded-xl p-4">
                                    <p className="text-[10px] uppercase font-bold text-text-muted">Conversas Retomadas (30d)</p>
                                    <p className="text-xl font-black font-mono text-text-main mt-1">{chatRecoveryStats.resumed_30d ?? 0}</p>
                                </div>
                                <div className="bg-surface border border-border-subtle rounded-xl p-4">
                                    <p className="text-[10px] uppercase font-bold text-text-muted">Conversas Recuperadas (30d)</p>
                                    <p className="text-xl font-black font-mono text-emerald-500 mt-1">{chatRecoveryStats.recovered_30d ?? 0}</p>
                                </div>
                                <div className="bg-surface border border-border-subtle rounded-xl p-4">
                                    <p className="text-[10px] uppercase font-bold text-text-muted">Receita das Retomadas</p>
                                    <p className="text-xl font-black font-mono text-emerald-500 mt-1">{formatBRL(chatRecoveryStats.recovered_value_30d ?? 0)}</p>
                                </div>
                                <div className="bg-surface border border-border-subtle rounded-xl p-4">
                                    <p className="text-[10px] uppercase font-bold text-text-muted">Conversão Conversas %</p>
                                    <p className="text-xl font-black font-mono text-purple-500 mt-1">{chatRecoveryStats.conversion_rate_30d ?? 0}%</p>
                                </div>
                            </div>

                            {/* Termômetro e Estatísticas */}
                            <div className="grid grid-cols-1 md:grid-cols-3 gap-5">
                                <div className="bg-surface border border-border-subtle rounded-xl p-5 flex flex-col justify-between">
                                    <div>
                                        <p className="text-[11px] uppercase tracking-wider font-bold text-text-muted">Taxa de Recuperação</p>
                                        <div className="mt-3 flex items-baseline gap-2">
                                            <span className="text-3xl font-black font-mono text-purple-600 dark:text-purple-400">{recoveryRate}%</span>
                                            <span className="text-xs text-emerald-600 font-semibold">✓ Alta performance</span>
                                        </div>
                                    </div>
                                    <div className="w-full bg-border-subtle h-2.5 rounded-full mt-4 overflow-hidden">
                                        <div className="bg-purple-600 h-full rounded-full transition-all" style={{ width: `${recoveryRate}%` }}></div>
                                    </div>
                                </div>

                                <div className="bg-surface border border-border-subtle rounded-xl p-5">
                                    <p className="text-[11px] uppercase tracking-wider font-bold text-text-muted">Valor Recuperado</p>
                                    <p className="text-2xl font-black font-mono text-emerald-600 mt-2">{formatBRL(recoveredAmount)}</p>
                                    <p className="text-xs text-text-muted mt-1">{abandonedCartStats.recovered_count || 0} cliente(s) que voltaram após convite.</p>
                                </div>

                                <div className="bg-surface border border-border-subtle rounded-xl p-5">
                                    <p className="text-[11px] uppercase tracking-wider font-bold text-text-muted">Valor em Aberto (Pendente)</p>
                                    <p className="text-2xl font-black font-mono text-amber-500 mt-2">{formatBRL(abandonedAmount)}</p>
                                    <p className="text-xs text-text-muted mt-1">{abandonedCartStats.abandoned_count || 0} carrinho(s) aguardando reativação.</p>
                                </div>
                            </div>

                            {/* Tabela de Carrinhos */}
                            <div className="bg-surface border border-border-subtle rounded-xl overflow-hidden">
                                <div className="px-4 py-3 border-b border-border-subtle flex items-center justify-between">
                                    <h3 className="text-xs font-bold text-text-main uppercase tracking-wider">Últimos Clientes para Recuperação</h3>
                                </div>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left border-collapse text-xs">
                                        <thead>
                                            <tr className="border-b border-border-subtle bg-black/5 dark:bg-black/20 text-[11px] font-bold text-text-muted uppercase">
                                                <th className="px-4 py-2.5">Cliente</th>
                                                <th className="px-4 py-2.5">WhatsApp</th>
                                                <th className="px-4 py-2.5">Itens no Carrinho</th>
                                                <th className="px-4 py-2.5">Valor</th>
                                                <th className="px-4 py-2.5">Status</th>
                                                <th className="px-4 py-2.5 text-right">Ação</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border-subtle">
                                            {(abandonedCartStats.carts || []).length === 0 ? (
                                                <tr>
                                                    <td colSpan={6} className="px-4 py-8 text-center text-text-muted">
                                                        Nenhum carrinho abandonado registrado recentemente.
                                                    </td>
                                                </tr>
                                            ) : (
                                                (abandonedCartStats.carts || []).map((cart) => (
                                                    <tr key={cart.id} className="hover:bg-surface-hover transition-colors">
                                                        <td className="px-4 py-2.5 font-semibold text-text-main">{cart.customer_name || 'Cliente em navegação'}</td>
                                                        <td className="px-4 py-2.5 font-mono text-text-muted">{cart.customer_phone || 'Não informado'}</td>
                                                        <td className="px-4 py-2.5 text-text-muted">
                                                            {Array.isArray(cart.items_json) ? cart.items_json.map(i => i.name || i.product_id).join(', ') : 'Itens variados'}
                                                        </td>
                                                        <td className="px-4 py-2.5 font-mono font-bold text-text-main">{formatBRL(cart.total_amount)}</td>
                                                        <td className="px-4 py-2.5">
                                                            <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${
                                                                cart.status === 'recovered' ? 'bg-emerald-500/10 text-emerald-600' : 'bg-amber-500/10 text-amber-600'
                                                            }`}>
                                                                {cart.status === 'recovered' ? 'Recuperado' : 'Pendente'}
                                                            </span>
                                                        </td>
                                                        <td className="px-4 py-2.5 text-right">
                                                            {cart.customer_phone ? (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => handleRecoverCart(cart)}
                                                                    className="h-7 px-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-[11px] font-semibold inline-flex items-center gap-1 cursor-pointer transition-colors shadow-xs"
                                                                >
                                                                    <span className="material-symbols-outlined text-[14px]">chat</span>
                                                                    Enviar WhatsApp
                                                                </button>
                                                            ) : (
                                                                <span className="text-[11px] text-text-muted">Sem WhatsApp</span>
                                                            )}
                                                        </td>
                                                    </tr>
                                                ))
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    )}

                    {/* 3. PROGRAMAS DE FIDELIDADE (CASHBACK & PONTOS) */}
                    {activeTab === 'loyalty' && (
                        <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
                            <form onSubmit={handleSaveLoyalty} className="bg-surface border border-border-subtle rounded-xl p-5 space-y-4">
                                <div className="flex items-center justify-between">
                                    <div>
                                        <h3 className="text-sm font-bold text-text-main">Sistema de Cashback Automático</h3>
                                        <p className="text-xs text-text-muted">O cliente acumula crédito a cada pedido concluído.</p>
                                    </div>
                                    <label className="inline-flex items-center gap-2 cursor-pointer text-xs font-semibold text-text-main">
                                        <input
                                            type="checkbox"
                                            checked={loyaltyForm.data.cashback_enabled}
                                            onChange={(e) => loyaltyForm.setData('cashback_enabled', e.target.checked)}
                                            className="w-4 h-4 rounded text-purple-600 focus:ring-purple-500"
                                        />
                                        Ativado
                                    </label>
                                </div>

                                <div className="grid grid-cols-2 gap-3">
                                    <div>
                                        <label className="block text-xs font-semibold text-text-muted mb-1">Porcentagem (%)</label>
                                        <input
                                            type="number"
                                            step="0.5"
                                            min="0"
                                            max="50"
                                            value={loyaltyForm.data.cashback_percentage}
                                            onChange={(e) => loyaltyForm.setData('cashback_percentage', e.target.value)}
                                            className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-surface text-xs text-text-main font-mono"
                                        />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-text-muted mb-1">Validade (dias)</label>
                                        <input
                                            type="number"
                                            min="1"
                                            max="365"
                                            value={loyaltyForm.data.cashback_valid_days}
                                            onChange={(e) => loyaltyForm.setData('cashback_valid_days', e.target.value)}
                                            className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-surface text-xs text-text-main font-mono"
                                        />
                                    </div>
                                </div>

                                {/* Preview de Simulação */}
                                <div className="p-3.5 rounded-xl bg-purple-500/10 border border-purple-500/20 flex items-center justify-between text-xs">
                                    <div>
                                        <p className="font-bold text-text-main font-mono">R$ 100,00</p>
                                        <p className="text-[10px] text-text-muted">Valor da compra</p>
                                    </div>
                                    <span className="material-symbols-outlined text-purple-600">arrow_forward</span>
                                    <div className="text-right">
                                        <p className="font-bold text-emerald-600 font-mono">{formatBRL(cashbackSimValue)}</p>
                                        <p className="text-[10px] text-text-muted">Cashback retornado ao cliente</p>
                                    </div>
                                </div>

                                <div className="pt-2 border-t border-border-subtle flex items-center justify-between">
                                    <div>
                                        <h4 className="text-xs font-bold text-text-main">Programa de Pontos & Recompensas</h4>
                                        <p className="text-[11px] text-text-muted">Pontos acumulados por cada real gasto.</p>
                                    </div>
                                    <label className="inline-flex items-center gap-2 cursor-pointer text-xs font-semibold text-text-main">
                                        <input
                                            type="checkbox"
                                            checked={loyaltyForm.data.points_enabled}
                                            onChange={(e) => loyaltyForm.setData('points_enabled', e.target.checked)}
                                            className="w-4 h-4 rounded text-purple-600 focus:ring-purple-500"
                                        />
                                        Ativar Pontos
                                    </label>
                                </div>

                                {loyaltyForm.data.points_enabled && (
                                    <div className="grid grid-cols-2 gap-3">
                                        <div>
                                            <label className="block text-xs font-semibold text-text-muted mb-1">Pontos para Meta</label>
                                            <input
                                                type="number"
                                                value={loyaltyForm.data.points_reward_goal}
                                                onChange={(e) => loyaltyForm.setData('points_reward_goal', e.target.value)}
                                                className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-surface text-xs text-text-main font-mono"
                                            />
                                        </div>
                                        <div>
                                            <label className="block text-xs font-semibold text-text-muted mb-1">Prêmio do Resgate</label>
                                            <input
                                                type="text"
                                                value={loyaltyForm.data.points_reward_name}
                                                onChange={(e) => loyaltyForm.setData('points_reward_name', e.target.value)}
                                                className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-surface text-xs text-text-main"
                                            />
                                        </div>
                                    </div>
                                )}

                                <div className="flex justify-end pt-2">
                                    <button
                                        type="submit"
                                        disabled={loyaltyForm.processing}
                                        className="h-8 px-4 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-semibold cursor-pointer transition-colors shadow-xs"
                                    >
                                        Salvar Configurações
                                    </button>
                                </div>
                            </form>

                            {/* Ranking de Clientes com Saldo */}
                            <div className="bg-surface border border-border-subtle rounded-xl p-5 space-y-3">
                                <h3 className="text-sm font-bold text-text-main">Clientes com Saldo Ativo de Cashback</h3>
                                <div className="divide-y divide-border-subtle max-h-96 overflow-y-auto">
                                    {(loyalty.customers_with_cashback || []).length === 0 ? (
                                        <p className="text-xs text-text-muted py-8 text-center">Nenhum cliente possui cashback acumulado no momento.</p>
                                    ) : (
                                        (loyalty.customers_with_cashback || []).map((c) => (
                                            <div key={c.id} className="flex items-center justify-between py-2 text-xs gap-2">
                                                <div>
                                                    <span className="font-semibold text-text-main">{c.name}</span>
                                                    <p className="text-[11px] text-text-muted font-mono">{c.phone} • {c.orders_count} pedidos</p>
                                                </div>
                                                <div className="flex items-center gap-2.5">
                                                    <div className="text-right">
                                                        <span className="font-mono font-bold text-emerald-600">{formatBRL(c.cashback_balance)}</span>
                                                        <p className="text-[10px] text-purple-600 font-semibold">{c.points_balance} pts</p>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleQuickCustomerWhatsApp(c, `Olá {nome}! Você tem ${formatBRL(c.cashback_balance)} de Cashback ativo na {loja}. Peça hoje no nosso cardápio digital e use seu saldo!`)}
                                                        className="h-7 px-2.5 rounded-lg bg-emerald-500/15 hover:bg-emerald-600 text-emerald-500 hover:text-white text-[10px] font-semibold cursor-pointer transition-colors"
                                                    >
                                                        Avisar no Whats
                                                    </button>
                                                </div>
                                            </div>
                                        ))
                                    )}
                                </div>
                            </div>
                        </div>
                    )}

                    {/* 4. CUPONS DE DESCONTO */}
                    {activeTab === 'coupons' && (
                        <div className="bg-surface border border-border-subtle rounded-xl overflow-hidden">
                            <table className="w-full text-left border-collapse text-xs">
                                <thead>
                                    <tr className="border-b border-border-subtle bg-black/5 dark:bg-black/20 text-[11px] font-bold text-text-muted uppercase">
                                        <th className="px-4 py-2.5">Código</th>
                                        <th className="px-4 py-2.5">Tipo</th>
                                        <th className="px-4 py-2.5">Desconto / Regra</th>
                                        <th className="px-4 py-2.5">Usos</th>
                                        <th className="px-4 py-2.5">No Cardápio?</th>
                                        <th className="px-4 py-2.5">Status</th>
                                        <th className="px-4 py-2.5 text-right">Ações</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border-subtle">
                                    {coupons.length === 0 ? (
                                        <tr>
                                            <td colSpan={7} className="px-4 py-8 text-center text-text-muted">
                                                Nenhum cupom cadastrado. Clique em "+ Novo Cupom".
                                            </td>
                                        </tr>
                                    ) : (
                                        coupons.map((cp) => (
                                            <tr key={cp.id} className="hover:bg-surface-hover transition-colors">
                                                <td className="px-4 py-2.5 font-mono font-bold text-purple-600 dark:text-purple-400">{cp.code}</td>
                                                <td className="px-4 py-2.5">
                                                    <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${
                                                        cp.discount_type === 'percentage'
                                                            ? 'bg-blue-500/10 text-blue-600'
                                                            : cp.discount_type === 'fixed'
                                                                ? 'bg-purple-500/10 text-purple-600'
                                                                : 'bg-emerald-500/10 text-emerald-600'
                                                    }`}>
                                                        {cp.discount_type === 'percentage' ? 'Percentual' : cp.discount_type === 'fixed' ? 'Fixo' : 'Frete Grátis'}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-2.5 text-text-muted">
                                                    {cp.discount_type === 'percentage'
                                                        ? `${cp.discount_value}% OFF`
                                                        : cp.discount_type === 'fixed'
                                                            ? `${formatBRL(cp.discount_value)} OFF`
                                                            : 'Frete Grátis'}{' '}
                                                    {cp.min_order_amount > 0 ? `(mín. ${formatBRL(cp.min_order_amount)})` : ''}
                                                </td>
                                                <td className="px-4 py-2.5 font-mono text-text-main">{cp.used_count}</td>
                                                <td className="px-4 py-2.5">
                                                    <span className={`text-[10px] font-semibold ${cp.show_on_menu ? 'text-emerald-600' : 'text-text-muted'}`}>
                                                        {cp.show_on_menu ? 'Sim (banner)' : 'Oculto'}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-2.5">
                                                    <button
                                                        type="button"
                                                        onClick={() => router.patch(`/marketing/coupons/${cp.id}/toggle`, {}, { preserveScroll: true })}
                                                        className={`px-2 py-0.5 rounded-full text-[10px] font-bold cursor-pointer ${
                                                            cp.is_active ? 'bg-emerald-500/10 text-emerald-600' : 'bg-slate-500/15 text-text-muted'
                                                        }`}
                                                    >
                                                        {cp.is_active ? 'Ativo' : 'Pausado'}
                                                    </button>
                                                </td>
                                                <td className="px-4 py-2.5 text-right">
                                                    <button
                                                        type="button"
                                                        onClick={() => confirm('Remover cupom?') && router.delete(`/marketing/coupons/${cp.id}`)}
                                                        className="text-text-muted hover:text-red-500 cursor-pointer p-1"
                                                    >
                                                        <span className="material-symbols-outlined text-[16px]">delete</span>
                                                    </button>
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    )}

                    {/* 5. TRÁFEGO PAGO (META ADS - THEO) */}
                    {activeTab === 'traffic' && (
                        <TrafficTab
                            adCampaigns={adCampaigns}
                            paidTraffic={paidTraffic}
                            storeSetting={storeSetting}
                            subParam={parsedQuery.sub}
                        />
                    )}
                </div>
            </div>

            {/* Modal Novo Cupom */}
            {isCouponModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs" onClick={() => setIsCouponModalOpen(false)}>
                    <div className="bg-surface w-full max-w-md rounded-2xl border border-border-subtle p-5 space-y-4" onClick={(e) => e.stopPropagation()}>
                        <div className="flex items-center justify-between">
                            <h3 className="text-sm font-bold text-text-main">Criar Novo Cupom</h3>
                            <button type="button" onClick={() => setIsCouponModalOpen(false)} className="text-text-muted hover:text-text-main cursor-pointer">
                                <span className="material-symbols-outlined text-[18px]">close</span>
                            </button>
                        </div>
                        <form onSubmit={handleCreateCoupon} className="space-y-3 text-xs">
                            <div>
                                <label className="block font-semibold text-text-muted mb-1">Código do Cupom</label>
                                <input
                                    type="text"
                                    value={couponForm.data.code}
                                    onChange={(e) => couponForm.setData('code', e.target.value.toUpperCase())}
                                    placeholder="EX: PROMO15"
                                    required
                                    className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-surface text-text-main font-mono uppercase"
                                />
                            </div>
                            <div className="grid grid-cols-3 gap-2">
                                {[
                                    { key: 'percentage', label: 'Percentual (%)' },
                                    { key: 'fixed', label: 'Fixo (R$)' },
                                    { key: 'free_shipping', label: 'Frete Grátis' },
                                ].map((tp) => (
                                    <button
                                        key={tp.key}
                                        type="button"
                                        onClick={() => couponForm.setData('discount_type', tp.key)}
                                        className={`h-9 px-2 rounded-lg border text-[11px] font-semibold cursor-pointer ${
                                            couponForm.data.discount_type === tp.key
                                                ? 'border-purple-600 bg-purple-500/10 text-purple-600'
                                                : 'border-border-subtle text-text-muted'
                                        }`}
                                    >
                                        {tp.label}
                                    </button>
                                ))}
                            </div>
                            <div className="grid grid-cols-2 gap-3">
                                <div>
                                    <label className="block font-semibold text-text-muted mb-1">
                                        {couponForm.data.discount_type === 'percentage' ? 'Desconto (%)' : 'Valor (R$)'}
                                    </label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        value={couponForm.data.discount_value}
                                        onChange={(e) => couponForm.setData('discount_value', e.target.value)}
                                        className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-surface text-text-main font-mono"
                                    />
                                </div>
                                <div>
                                    <label className="block font-semibold text-text-muted mb-1">Pedido Mínimo (R$)</label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        value={couponForm.data.min_order_amount}
                                        onChange={(e) => couponForm.setData('min_order_amount', e.target.value)}
                                        className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-surface text-text-main font-mono"
                                    />
                                </div>
                            </div>
                            <label className="inline-flex items-center gap-2 cursor-pointer text-text-main">
                                <input
                                    type="checkbox"
                                    checked={couponForm.data.show_on_menu}
                                    onChange={(e) => couponForm.setData('show_on_menu', e.target.checked)}
                                    className="w-4 h-4 rounded text-purple-600 focus:ring-purple-500"
                                />
                                Exibir banner no Cardápio Digital
                            </label>
                            <div className="flex justify-end gap-2 pt-2">
                                <button type="button" onClick={() => setIsCouponModalOpen(false)} className="h-8 px-3 rounded-lg text-text-muted cursor-pointer">Cancelar</button>
                                <button type="submit" disabled={couponForm.processing} className="h-8 px-4 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white font-semibold cursor-pointer">
                                    Salvar Cupom
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Modal Nova Campanha de Disparo */}
            {isCampaignModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs" onClick={() => setIsCampaignModalOpen(false)}>
                    <div className="bg-surface w-full max-w-md rounded-2xl border border-border-subtle p-5 space-y-4" onClick={(e) => e.stopPropagation()}>
                        <div className="flex items-center justify-between">
                            <h3 className="text-sm font-bold text-text-main">Nova Campanha de Disparo</h3>
                            <button type="button" onClick={() => setIsCampaignModalOpen(false)} className="text-text-muted hover:text-text-main cursor-pointer">
                                <span className="material-symbols-outlined text-[18px]">close</span>
                            </button>
                        </div>
                        <form onSubmit={handleCreateCampaign} className="space-y-3 text-xs">
                            <div>
                                <label className="block font-semibold text-text-muted mb-1">Título da Campanha</label>
                                <input
                                    type="text"
                                    value={campaignForm.data.title}
                                    onChange={(e) => campaignForm.setData('title', e.target.value)}
                                    placeholder="Ex: Sextou com Pizza Especial"
                                    required
                                    className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-surface text-text-main"
                                />
                            </div>
                            <div className="grid grid-cols-2 gap-3">
                                <div>
                                    <label className="block font-semibold text-text-muted mb-1">Audiência Alvo</label>
                                    <select
                                        value={campaignForm.data.audience_filter}
                                        onChange={(e) => campaignForm.setData('audience_filter', e.target.value)}
                                        className="w-full h-9 px-2 rounded-lg border border-border-subtle bg-surface text-text-main"
                                    >
                                        {isSaasHqMode ? (
                                            <>
                                                <option value="all">Todos os TrialLeads em aberto</option>
                                                <option value="prospected">Prospectados (Google Places / Manual)</option>
                                                <option value="new_leads">Novos Leads (Landing & Redes)</option>
                                                <option value="contacted">Já Abordados (Follow-up)</option>
                                                <option value="active_trials">Contas Trial 15d Ativas</option>
                                            </>
                                        ) : (
                                            <>
                                                <option value="all">Todos os Clientes</option>
                                                <option value="inactive_15d">Inativos (+15 dias)</option>
                                                <option value="inactive_30d">Inativos (+30 dias)</option>
                                                <option value="high_value">Clientes VIP (3+ pedidos)</option>
                                                <option value="first_order">Primeiro Pedido</option>
                                            </>
                                        )}
                                    </select>
                                </div>
                                <div>
                                    <label className="block font-semibold text-text-muted mb-1">Vincular Cupom</label>
                                    <select
                                        value={campaignForm.data.coupon_id}
                                        onChange={(e) => campaignForm.setData('coupon_id', e.target.value)}
                                        className="w-full h-9 px-2 rounded-lg border border-border-subtle bg-surface text-text-main"
                                    >
                                        <option value="">Sem cupom</option>
                                        {coupons.map((c) => (
                                            <option key={c.id} value={c.id}>{c.code} ({c.discount_value}{c.discount_type === 'percentage' ? '%' : 'R$'})</option>
                                        ))}
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label className="block font-semibold text-text-muted mb-1">Mensagem do WhatsApp</label>
                                <textarea
                                    rows="3"
                                    value={campaignForm.data.message_template}
                                    onChange={(e) => campaignForm.setData('message_template', e.target.value)}
                                    className="w-full p-2.5 rounded-lg border border-border-subtle bg-surface text-text-main"
                                    placeholder="Use {nome} para personalizar."
                                    required
                                />
                                <span className="text-[10px] text-text-muted">Dica: use {'{nome}'} para inserir o nome do cliente automaticamente.</span>
                            </div>
                            <div className="flex justify-end gap-2 pt-2">
                                <button type="button" onClick={() => setIsCampaignModalOpen(false)} className="h-8 px-3 rounded-lg text-text-muted cursor-pointer">Cancelar</button>
                                <button type="submit" disabled={campaignForm.processing} className="h-8 px-4 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white font-semibold cursor-pointer">
                                    Salvar Campanha
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Modal Novo Anúncio Meta Ads */}
            {isAdCampaignModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs" onClick={() => setIsAdCampaignModalOpen(false)}>
                    <div className="bg-surface w-full max-w-md rounded-2xl border border-border-subtle p-5 space-y-4" onClick={(e) => e.stopPropagation()}>
                        <div className="flex items-center justify-between">
                            <h3 className="text-sm font-bold text-text-main">Nova Campanha Meta Ads</h3>
                            <button type="button" onClick={() => setIsAdCampaignModalOpen(false)} className="text-text-muted hover:text-text-main cursor-pointer">
                                <span className="material-symbols-outlined text-[18px]">close</span>
                            </button>
                        </div>
                        <form onSubmit={handleCreateAdCampaign} className="space-y-3 text-xs">
                            <div>
                                <label className="block font-semibold text-text-muted mb-1">Nome da Campanha</label>
                                <input
                                    type="text"
                                    value={adCampaignForm.data.name}
                                    onChange={(e) => adCampaignForm.setData('name', e.target.value)}
                                    placeholder="Ex: Anúncio Instagram - Bairros Próximos"
                                    required
                                    className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-surface text-text-main"
                                />
                            </div>
                            <div className="grid grid-cols-2 gap-3">
                                <div>
                                    <label className="block font-semibold text-text-muted mb-1">Identificador UTM</label>
                                    <input
                                        type="text"
                                        value={adCampaignForm.data.utm_campaign}
                                        onChange={(e) => adCampaignForm.setData('utm_campaign', e.target.value)}
                                        required
                                        className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-surface text-text-main font-mono"
                                    />
                                </div>
                                <div>
                                    <label className="block font-semibold text-text-muted mb-1">Orçamento Diário (R$)</label>
                                    <input
                                        type="number"
                                        step="1.00"
                                        min="5"
                                        value={adCampaignForm.data.daily_budget}
                                        onChange={(e) => adCampaignForm.setData('daily_budget', e.target.value)}
                                        required
                                        className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-surface text-text-main font-mono"
                                    />
                                </div>
                            </div>
                            <div>
                                <label className="block font-semibold text-text-muted mb-1">Público / Segmentação</label>
                                <input
                                    type="text"
                                    value={adCampaignForm.data.target_audience}
                                    onChange={(e) => adCampaignForm.setData('target_audience', e.target.value)}
                                    className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-surface text-text-main"
                                />
                            </div>
                            <div className="flex justify-end gap-2 pt-2">
                                <button type="button" onClick={() => setIsAdCampaignModalOpen(false)} className="h-8 px-3 rounded-lg text-text-muted cursor-pointer">Cancelar</button>
                                <button type="submit" disabled={adCampaignForm.processing} className="h-8 px-4 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white font-semibold cursor-pointer">
                                    Salvar Campanha
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
            {/* Modal Disparo Individual / Teste Real WhatsApp */}
            {isDirectDispatchOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs" onClick={() => setIsDirectDispatchOpen(false)}>
                    <div className="bg-surface w-full max-w-md rounded-2xl border border-border-subtle p-5 space-y-4" onClick={(e) => e.stopPropagation()}>
                        <div className="flex items-center justify-between">
                            <h3 className="text-sm font-bold text-text-main">Disparo Direto & Teste Real via WhatsApp</h3>
                            <button type="button" onClick={() => setIsDirectDispatchOpen(false)} className="text-text-muted hover:text-text-main cursor-pointer">
                                <span className="material-symbols-outlined text-[18px]">close</span>
                            </button>
                        </div>
                        <form onSubmit={handleDirectDispatch} className="space-y-3 text-xs">
                            <div>
                                <label className="block font-semibold text-text-muted mb-1">Nome do Cliente</label>
                                <input
                                    type="text"
                                    value={directForm.customer_name}
                                    onChange={(e) => setDirectForm({ ...directForm, customer_name: e.target.value })}
                                    placeholder="Ex: João Silva"
                                    className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-background-dark text-text-main"
                                />
                            </div>
                            <div>
                                <label className="block font-semibold text-text-muted mb-1">Número do WhatsApp (com DDD)</label>
                                <input
                                    type="text"
                                    required
                                    value={directForm.phone}
                                    onChange={(e) => setDirectForm({ ...directForm, phone: e.target.value })}
                                    placeholder="Ex: 51999998888"
                                    className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-background-dark text-text-main font-mono"
                                />
                            </div>
                            <div>
                                <label className="block font-semibold text-text-muted mb-1">Mensagem Personalizada</label>
                                <textarea
                                    rows="3"
                                    required
                                    value={directForm.message}
                                    onChange={(e) => setDirectForm({ ...directForm, message: e.target.value })}
                                    className="w-full p-2.5 rounded-lg border border-border-subtle bg-background-dark text-text-main"
                                />
                                <span className="text-[10px] text-text-muted">Variáveis: {'{nome}'}, {'{cupom}'}, {'{loja}'}, {'{link_cardapio}'}</span>
                            </div>
                            <label className="inline-flex items-center gap-2 cursor-pointer text-text-main">
                                <input
                                    type="checkbox"
                                    checked={directForm.open_whatsapp_tab}
                                    onChange={(e) => setDirectForm({ ...directForm, open_whatsapp_tab: e.target.checked })}
                                    className="w-4 h-4 rounded text-emerald-600"
                                />
                                Abrir conversa direta no WhatsApp após registrar disparo
                            </label>
                            <div className="flex justify-end gap-2 pt-2">
                                <button type="button" onClick={() => setIsDirectDispatchOpen(false)} className="h-8 px-3 rounded-lg text-text-muted cursor-pointer">Cancelar</button>
                                <button type="submit" disabled={sendingDirect} className="h-8 px-4 rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white font-semibold cursor-pointer">
                                    {sendingDirect ? 'Enviando...' : 'Disparar Mensagem Agora'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </AppLayout>
    );
}

import { useState, useEffect } from 'react';
import { router, Link, usePage } from '@inertiajs/react';
import axios from 'axios';

export default function TrafficTab({ adCampaigns = [], storeSetting = {}, paidTraffic = {}, subParam = '' }) {
    const { isSaasHqMode = false } = usePage().props;
    const [trafficSubTab, setTrafficSubTab] = useState(subParam === 'resultados' ? 'resultados' : 'anuncios');
    const [autoPilot, setAutoPilot] = useState(Boolean(paidTraffic?.meta_ads_auto_pilot ?? false));
    const [filterMode, setFilterMode] = useState('all'); // 'all' or 'top'
    const [isCreateModalOpen, setIsCreateModalOpen] = useState(subParam === 'criar');

    useEffect(() => {
        if (subParam === 'resultados') {
            setTrafficSubTab('resultados');
            setIsCreateModalOpen(false);
        } else if (subParam === 'criar') {
            setTrafficSubTab('anuncios');
            setIsCreateModalOpen(true);
        } else if (subParam === 'financeiro') {
            setTrafficSubTab('financeiro');
        }
    }, [subParam]);

    // Real catalog products from DB
    const realProducts = Array.isArray(paidTraffic?.top_products) ? paidTraffic.top_products : [];

    // Modal state for ad creation
    const [imageMode, setImageMode] = useState('ai');
    const [selectedProductId, setSelectedProductId] = useState(realProducts[0]?.id || '');
    const [customTitle, setCustomTitle] = useState('');
    const [dailyBudget, setDailyBudget] = useState(String(paidTraffic?.meta_ads_daily_budget || '15.00'));
    const [adCopy, setAdCopy] = useState(
        isSaasHqMode
            ? 'Automatize seu restaurante com Cardápio Digital 0% comissão, PDV, Salão, KDS e 11 IAs no WhatsApp. Teste 15 dias grátis!'
            : ''
    );
    const [creativeUrl, setCreativeUrl] = useState('');
    const [generatingCreative, setGeneratingCreative] = useState(false);
    const [isPublishing, setIsPublishing] = useState(false);
    const [publishedSuccess, setPublishedSuccess] = useState(false);

    const handleGenerateSaasCreative = async () => {
        if (generatingCreative) return;
        setGeneratingCreative(true);
        try {
            const res = await axios.post('/marketing/saas-creative', {
                headline: customTitle.trim() || 'Sistema Completo 0% Comissao',
                subheadline: 'Cardapio Digital + PDV + KDS + 11 IAs no WhatsApp',
                cta_text: 'TESTE 15 DIAS GRATIS >',
            });
            if (res.data?.image_url) {
                setCreativeUrl(res.data.image_url);
            }
        } catch (err) {
            alert('Erro ao gerar criativo SaaS: ' + (err.response?.data?.message || err.message));
        } finally {
            setGeneratingCreative(false);
        }
    };

    const currentProduct = realProducts.find((p) => p.id === selectedProductId) || realProducts[0] || null;

    // 100% Real aggregate metrics from database adCampaigns
    const totalOrdersFromAds = adCampaigns.reduce((sum, c) => sum + Number(c.orders_count || 0), 0);
    const totalClicksFromAds = adCampaigns.reduce((sum, c) => sum + Number(c.clicks_count || 0), 0);
    const totalRevenueFromAds = adCampaigns.reduce((sum, c) => sum + Number(c.revenue_generated || 0), 0);
    const activeDailyBudget = adCampaigns
        .filter((c) => c.status === 'active')
        .reduce((sum, c) => sum + Number(c.daily_budget || 0), 0);
    const estimatedWeeklySpend = activeDailyBudget * 7;
    const costPerOrder = totalOrdersFromAds > 0 ? estimatedWeeklySpend / totalOrdersFromAds : 0;
    const avgTicket = totalOrdersFromAds > 0 ? totalRevenueFromAds / totalOrdersFromAds : 0;
    const roas = estimatedWeeklySpend > 0 ? totalRevenueFromAds / estimatedWeeklySpend : 0;

    const displayedCampaigns = filterMode === 'top'
        ? adCampaigns.toSorted((a, b) => Number(b.orders_count || 0) - Number(a.orders_count || 0))
        : adCampaigns;

    const formatBRL = (v) => `R$ ${Number(v || 0).toFixed(2).replace('.', ',')}`;

    const milestones = [
        { emoji: '🌱', title: '1º Anúncio', goal: '1+ campanha', achieved: adCampaigns.length >= 1 },
        { emoji: '🚀', title: 'Multiplicando', goal: '50+ pedidos', achieved: totalOrdersFromAds >= 50 },
        { emoji: '🔥', title: 'Obrigatório', goal: '100+ pedidos', achieved: totalOrdersFromAds >= 100 },
        { emoji: '💎', title: 'Incomparável', goal: '200+ pedidos', achieved: totalOrdersFromAds >= 200 },
        { emoji: '👑', title: 'Insuperável', goal: '500+ pedidos', achieved: totalOrdersFromAds >= 500 },
    ];

    const handlePublishAd = (e) => {
        e.preventDefault();
        const campaignName = customTitle.trim() || (currentProduct ? `Meta Ads - ${currentProduct.name}` : 'Campanha Meta Ads');
        const slugBase = campaignName.toLowerCase().replace(/[^a-z0-9]+/g, '_').slice(0, 20);
        setIsPublishing(true);

        router.post(
            '/marketing/ad-campaigns',
            {
                name: campaignName,
                platform: 'meta_ads',
                utm_campaign: `meta_${slugBase}_${Date.now().toString().slice(-4)}`,
                daily_budget: dailyBudget || '15.00',
                target_audience: isSaasHqMode
                    ? 'Donos de Restaurantes, Pizzarias e Deliveries (Brasil)'
                    : 'Raio de 5km - Público 18 a 50 anos',
                ad_body: adCopy || undefined,
                creative_image_url: creativeUrl || undefined,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setIsPublishing(false);
                    setPublishedSuccess(true);
                    setCustomTitle('');
                    setTimeout(() => {
                        setPublishedSuccess(false);
                        setIsCreateModalOpen(false);
                    }, 1200);
                },
                onError: () => setIsPublishing(false),
            }
        );
    };

    const handleToggleCampaign = (campaignId) => {
        router.post(`/marketing/ad-campaigns/${campaignId}/toggle`, {}, { preserveScroll: true });
    };

    const handleDeleteCampaign = (campaignId) => {
        if (!confirm('Deseja excluir esta campanha de anúncio?')) return;
        router.delete(`/marketing/ad-campaigns/${campaignId}`, { preserveScroll: true });
    };

    const handleSyncCampaign = (campaignId) => {
        router.post(`/marketing/ad-campaigns/${campaignId}/sync`, {}, { preserveScroll: true });
    };

    const handleSyncAllCampaigns = () => {
        router.post('/marketing/ad-campaigns/sync-all', {}, { preserveScroll: true });
    };

    const isMetaConnected = Boolean(paidTraffic?.meta_ads_configured);

    const resolveCampaignBadge = (camp) => {
        if (camp.last_sync_error || camp.effective_status === 'WITH_ISSUES' || camp.effective_status === 'DISAPPROVED') {
            return { label: 'Erro Meta API', cls: 'bg-red-500/20 text-red-400' };
        }
        if (camp.meta_campaign_id) {
            if (camp.status === 'paused' || camp.effective_status === 'PAUSED') {
                return { label: 'Pausado na Meta', cls: 'bg-slate-500/20 text-text-muted' };
            }
            if (camp.effective_status === 'IN_PROCESS' || camp.effective_status === 'PENDING_REVIEW') {
                return { label: 'Em Análise na Meta', cls: 'bg-amber-500/20 text-amber-400' };
            }
            return { label: 'Veiculando na Meta', cls: 'bg-emerald-500/20 text-emerald-400' };
        }
        return camp.status === 'active'
            ? { label: 'Rastreamento UTM Local', cls: 'bg-purple-500/20 text-purple-400' }
            : { label: 'UTM Pausado', cls: 'bg-slate-500/20 text-text-muted' };
    };

    return (
        <div className="space-y-6">
            {/* Real Gamification Roadmap Bar */}
            <div className="bg-surface border border-border-subtle rounded-2xl p-4 sm:p-5 shadow-lg">
                <div className="flex items-center justify-between mb-3">
                    <p className="text-[11px] font-extrabold uppercase tracking-widest text-text-muted flex items-center gap-1.5">
                        <span className="material-symbols-outlined text-[15px] text-purple-400">route</span>
                        Sua Trilha de Conquistas
                    </p>
                    <span className="text-xs font-bold text-emerald-500 font-mono">
                        {totalOrdersFromAds} venda(s) pelo Meta Ads
                    </span>
                </div>

                <div className="grid grid-cols-2 sm:grid-cols-5 gap-2 pt-1">
                    {milestones.map((m) => (
                        <div
                            key={m.title}
                            className={`p-2.5 rounded-xl border flex items-center gap-2 ${
                                m.achieved
                                    ? 'bg-purple-500/15 border-purple-500/30'
                                    : 'bg-background-dark/50 border-border-subtle opacity-70'
                            }`}
                        >
                            <span className="text-xl">{m.emoji}</span>
                            <div>
                                <p className="text-xs font-bold text-white leading-tight">{m.title}</p>
                                <p className={`text-[10px] font-semibold ${m.achieved ? 'text-emerald-400' : 'text-text-muted'}`}>
                                    {m.achieved ? '✓ Concluído' : m.goal}
                                </p>
                            </div>
                        </div>
                    ))}
                </div>
            </div>

            {/* Subtabs bar */}
            <div className="flex items-center justify-between border-b border-border-subtle pb-2 gap-2 overflow-x-auto no-scrollbar">
                <div className="flex items-center gap-1 sm:gap-2">
                    {[
                        { key: 'resultados', label: 'Resultados' },
                        { key: 'anuncios', label: 'Anúncios' },
                        { key: 'financeiro', label: 'Financeiro' },
                    ].map((tab) => (
                        <button
                            key={tab.key}
                            type="button"
                            onClick={() => setTrafficSubTab(tab.key)}
                            className={`px-3 py-1.5 rounded-lg text-xs font-bold transition-colors cursor-pointer ${
                                trafficSubTab === tab.key
                                    ? 'bg-purple-600 pf-keep-white text-white'
                                    : 'text-text-muted hover:bg-surface-hover hover:text-white'
                            }`}
                        >
                            {tab.label}
                        </button>
                    ))}
                </div>

                <div className="flex items-center gap-3 shrink-0">
                    <label className="flex items-center gap-2 text-xs font-semibold text-text-muted cursor-pointer">
                        <input
                            type="checkbox"
                            checked={autoPilot}
                            onChange={() => setAutoPilot(!autoPilot)}
                            className="rounded text-purple-600 focus:ring-0 w-3.5 h-3.5 bg-surface-card border-border-subtle"
                        />
                        <span>Gerenciamento Automático</span>
                    </label>

                    <button
                        type="button"
                        onClick={() => setIsCreateModalOpen(true)}
                        className="h-8 px-3.5 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold flex items-center gap-1.5 shadow-sm transition-all cursor-pointer"
                    >
                        <span className="material-symbols-outlined text-[16px]">add</span>
                        <span>Criar Anúncio</span>
                    </button>
                </div>
            </div>

            {/* Main Content: Anúncios view (100% real from database) */}
            {trafficSubTab === 'anuncios' && (
                <div className="space-y-4">
                    {/* Meta Marketing API Connection Status Banner */}
                    <div
                        className={`rounded-2xl p-4 border flex flex-wrap items-center justify-between gap-3 text-xs ${
                            isMetaConnected
                                ? 'bg-emerald-500/10 border-emerald-500/25 text-emerald-400'
                                : 'bg-purple-500/10 border-purple-500/25 text-text-main'
                        }`}
                    >
                        <div className="space-y-0.5">
                            <p className="font-bold flex items-center gap-1.5">
                                <span className="material-symbols-outlined text-[16px]">
                                    {isMetaConnected ? 'verified' : 'link'}
                                </span>
                                {isMetaConnected
                                    ? `Meta Marketing API Conectada (${paidTraffic.meta_ad_account_id})`
                                    : 'Modo Rastreamento UTM Local (Meta Marketing API não conectada)'}
                            </p>
                            <p className="text-[11px] text-text-muted">
                                {isMetaConnected
                                    ? 'Novas campanhas são criadas automaticamente na sua conta Meta Ads e sincronizadas com cliques e gasto real.'
                                    : 'As campanhas já rastreiam pedidos reais via link UTM. Conecte seu Token Meta para publicar e pausar anúncios direto no Instagram e Facebook.'}
                            </p>
                        </div>
                        {isMetaConnected ? (
                            <button
                                type="button"
                                onClick={handleSyncAllCampaigns}
                                className="h-8 px-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white font-bold inline-flex items-center gap-1.5 cursor-pointer shrink-0"
                            >
                                <span className="material-symbols-outlined text-[15px]">sync</span>
                                Sincronizar Tudo com Meta Ads
                            </button>
                        ) : (
                            <Link
                                href="/settings?tab=integracoes"
                                className="h-8 px-3.5 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white font-bold inline-flex items-center gap-1.5 shrink-0"
                            >
                                Conectar Meta Marketing API →
                            </Link>
                        )}
                    </div>

                    <div className="flex items-center gap-2">
                        <button
                            type="button"
                            onClick={() => setFilterMode('all')}
                            className={`px-3 py-1 rounded-full text-xs font-semibold cursor-pointer ${
                                filterMode === 'all'
                                    ? 'bg-surface border border-purple-500 text-purple-400 font-bold'
                                    : 'text-text-muted hover:text-white'
                            }`}
                        >
                            Todos ({adCampaigns.length})
                        </button>
                        <button
                            type="button"
                            onClick={() => setFilterMode('top')}
                            className={`px-3 py-1 rounded-full text-xs font-semibold cursor-pointer ${
                                filterMode === 'top'
                                    ? 'bg-surface border border-purple-500 text-purple-400 font-bold'
                                    : 'text-text-muted hover:text-white'
                            }`}
                        >
                            Mais pedidos
                        </button>
                    </div>

                    {displayedCampaigns.length === 0 ? (
                        <div className="bg-surface border border-border-subtle rounded-2xl p-10 text-center space-y-3">
                            <span className="material-symbols-outlined text-4xl text-purple-400">campaign</span>
                            <h3 className="text-sm font-bold text-white">Nenhuma campanha de tráfego pago criada ainda</h3>
                            <p className="text-xs text-text-muted max-w-md mx-auto">
                                Crie sua primeira campanha com link UTM rastreável para acompanhar cliques, pedidos reais e retorno sobre investimento no seu cardápio próprio.
                            </p>
                            <button
                                type="button"
                                onClick={() => setIsCreateModalOpen(true)}
                                className="h-9 px-4 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[16px]">add</span>
                                Criar primeira campanha
                            </button>
                        </div>
                    ) : (
                        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                            {displayedCampaigns.map((camp) => {
                                const badge = resolveCampaignBadge(camp);
                                const fullUtmUrl = typeof window !== 'undefined'
                                    ? `${window.location.origin}/menu?utm_campaign=${camp.utm_campaign}`
                                    : `/menu?utm_campaign=${camp.utm_campaign}`;

                                return (
                                    <div
                                        key={camp.id}
                                        className="bg-surface border border-border-subtle rounded-2xl overflow-hidden shadow-lg flex flex-col justify-between p-4 space-y-3"
                                    >
                                        <div className="space-y-2">
                                            <div className="flex items-start justify-between gap-2">
                                                <h4 className="text-sm font-bold text-white leading-tight">{camp.name}</h4>
                                                <span className={`px-2 py-0.5 rounded text-[10px] font-bold shrink-0 ${badge.cls}`}>
                                                    {badge.label}
                                                </span>
                                            </div>
                                            <div className="flex items-center justify-between gap-2">
                                                <p className="text-[11px] font-mono text-purple-400 truncate">
                                                    /menu?utm_campaign={camp.utm_campaign}
                                                </p>
                                                <button
                                                    type="button"
                                                    onClick={() => navigator.clipboard?.writeText(fullUtmUrl)}
                                                    className="text-[10px] text-text-muted hover:text-white font-semibold shrink-0 cursor-pointer"
                                                >
                                                    Copiar UTM
                                                </button>
                                            </div>
                                            <p className="text-[11px] text-text-muted">
                                                Público: {camp.target_audience || 'Público local'}
                                            </p>
                                            {camp.meta_campaign_id && (
                                                <p className="text-[10px] font-mono text-emerald-400">
                                                    Meta ID: {camp.meta_campaign_id}
                                                </p>
                                            )}
                                            {camp.last_sync_error && (
                                                <p className="text-[10px] text-red-400 bg-red-500/10 border border-red-500/20 rounded-lg p-1.5">
                                                    {camp.last_sync_error}
                                                </p>
                                            )}
                                        </div>

                                        <div className="grid grid-cols-3 gap-2 pt-2 border-t border-border-subtle text-center">
                                            <div>
                                                <p className="text-[10px] text-text-muted">Orçamento</p>
                                                <p className="text-xs font-bold font-mono text-white">{formatBRL(camp.daily_budget)}/dia</p>
                                            </div>
                                            <div>
                                                <p className="text-[10px] text-text-muted">Cliques</p>
                                                <p className="text-xs font-bold font-mono text-purple-400">{camp.clicks_count ?? 0}</p>
                                            </div>
                                            <div>
                                                <p className="text-[10px] text-text-muted">Gasto Meta</p>
                                                <p className="text-xs font-bold font-mono text-white">{formatBRL(camp.spend_amount)}</p>
                                            </div>
                                            <div>
                                                <p className="text-[10px] text-text-muted">Impressões</p>
                                                <p className="text-xs font-bold font-mono text-white">{camp.impressions_count ?? 0}</p>
                                            </div>
                                            <div>
                                                <p className="text-[10px] text-text-muted">Pedidos</p>
                                                <p className="text-xs font-bold font-mono text-emerald-400">{camp.orders_count ?? 0}</p>
                                            </div>
                                            <div>
                                                <p className="text-[10px] text-text-muted">Receita</p>
                                                <p className="text-xs font-bold font-mono text-white">{formatBRL(camp.revenue_generated)}</p>
                                            </div>
                                        </div>

                                        <div className="flex items-center justify-between pt-2 border-t border-border-subtle text-xs gap-2">
                                            <button
                                                type="button"
                                                onClick={() => handleToggleCampaign(camp.id)}
                                                className="text-purple-400 hover:underline font-semibold cursor-pointer"
                                            >
                                                {camp.status === 'active' ? 'Pausar' : 'Ativar'}
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => handleSyncCampaign(camp.id)}
                                                className="text-emerald-400 hover:underline font-semibold cursor-pointer"
                                            >
                                                {camp.meta_campaign_id ? 'Sincronizar' : 'Publicar Meta'}
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => handleDeleteCampaign(camp.id)}
                                                className="text-red-400 hover:underline font-semibold cursor-pointer"
                                            >
                                                Excluir
                                            </button>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </div>
            )}

            {/* Subtab: Resultados (100% calculated from DB) */}
            {trafficSubTab === 'resultados' && (
                <div className="grid grid-cols-1 sm:grid-cols-4 gap-4">
                    <div className="p-4 rounded-xl bg-surface border border-border-subtle">
                        <p className="text-xs text-text-muted">Orçamento Semanal Ativo</p>
                        <p className="text-xl font-bold font-mono text-white mt-1">{formatBRL(estimatedWeeklySpend)}</p>
                        <p className="text-[11px] text-emerald-400 mt-1">{formatBRL(activeDailyBudget)} / dia</p>
                    </div>
                    <div className="p-4 rounded-xl bg-surface border border-border-subtle">
                        <p className="text-xs text-text-muted">Pedidos Gerados (UTM)</p>
                        <p className="text-xl font-bold font-mono text-emerald-400 mt-1">{totalOrdersFromAds} pedidos</p>
                        <p className="text-[11px] text-text-muted mt-1">
                            Custo/pedido: {totalOrdersFromAds > 0 ? formatBRL(costPerOrder) : 'R$ 0,00'}
                        </p>
                    </div>
                    <div className="p-4 rounded-xl bg-surface border border-border-subtle">
                        <p className="text-xs text-text-muted">Faturamento Rastreado</p>
                        <p className="text-xl font-bold font-mono text-white mt-1">{formatBRL(totalRevenueFromAds)}</p>
                        <p className="text-[11px] text-purple-400 mt-1">Ticket Médio: {formatBRL(avgTicket)}</p>
                    </div>
                    <div className="p-4 rounded-xl bg-surface border border-border-subtle">
                        <p className="text-xs text-text-muted">ROAS / Cliques</p>
                        <p className="text-xl font-bold font-mono text-amber-400 mt-1">{roas.toFixed(1)}x</p>
                        <p className="text-[11px] text-text-muted mt-1">{totalClicksFromAds} clique(s) registrados</p>
                    </div>
                </div>
            )}

            {/* Subtab: Financeiro */}
            {trafficSubTab === 'financeiro' && (
                <div className="bg-surface border border-border-subtle rounded-xl p-5 space-y-3">
                    <h3 className="text-sm font-bold text-white">Orçamento de Tráfego Pago</h3>
                    <p className="text-xs text-text-muted">
                        A cobrança de mídia é gerenciada diretamente na sua conta oficial do Meta Business / Facebook Ads. Aqui você acompanha o orçamento diário configurado nas suas campanhas UTM.
                    </p>
                    <div className="p-4 rounded-xl bg-surface-card border border-border-subtle flex items-center justify-between text-xs">
                        <div>
                            <p className="font-bold text-white">Orçamento Diário Somado (Campanhas Ativas)</p>
                            <p className="text-text-muted">{adCampaigns.filter((c) => c.status === 'active').length} campanha(s) ativa(s)</p>
                        </div>
                        <span className="font-mono font-extrabold text-emerald-400 text-sm">{formatBRL(activeDailyBudget)}/dia</span>
                    </div>
                </div>
            )}

            {/* Modal: Criar Anúncio */}
            {isCreateModalOpen && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm"
                    onClick={() => setIsCreateModalOpen(false)}
                >
                    <div
                        className="bg-white dark:bg-[#181824] w-full max-w-2xl rounded-2xl border border-slate-200 dark:border-white/10 p-6 shadow-2xl space-y-5 text-slate-900 dark:text-white"
                        onClick={(e) => e.stopPropagation()}
                    >
                        <div className="flex items-center justify-between border-b border-border-subtle pb-3">
                            <h3 className="text-base font-bold text-white flex items-center gap-2">
                                <span className="material-symbols-outlined text-purple-500">campaign</span>
                                Criar campanha de anúncio (UTM)
                            </h3>
                            <button
                                type="button"
                                onClick={() => setIsCreateModalOpen(false)}
                                className="text-text-muted hover:text-white cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[18px]">close</span>
                            </button>
                        </div>

                        <form onSubmit={handlePublishAd} className="space-y-4 text-xs">
                            <div className="space-y-1.5">
                                <label className="font-semibold text-text-muted block">Nome da campanha</label>
                                <input
                                    type="text"
                                    value={customTitle}
                                    onChange={(e) => setCustomTitle(e.target.value)}
                                    placeholder={currentProduct ? `Meta Ads - ${currentProduct.name}` : 'Ex: Promoção de Final de Semana'}
                                    required={!currentProduct}
                                    className="w-full p-2.5 rounded-xl bg-surface-card border border-border-subtle text-white"
                                />
                            </div>

                            <div className="space-y-1.5">
                                <label className="font-semibold text-text-muted block">Orçamento diário (R$)</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    min="5"
                                    value={dailyBudget}
                                    onChange={(e) => setDailyBudget(e.target.value)}
                                    className="w-full p-2.5 rounded-xl bg-surface-card border border-border-subtle text-white font-mono"
                                />
                            </div>

                            <div className="space-y-2">
                                {isSaasHqMode ? (
                                    <div className="p-3 rounded-xl bg-surface-card border border-border-subtle space-y-2">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div>
                                                <p className="font-bold text-white">Criativo Oficial Pedido Feito 2.0</p>
                                                <p className="text-[11px] text-text-muted">Destino automático: pedidofeito.tech/planos (UTM rastreada)</p>
                                            </div>
                                            <button
                                                type="button"
                                                onClick={handleGenerateSaasCreative}
                                                disabled={generatingCreative}
                                                className="h-8 px-3 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold cursor-pointer"
                                            >
                                                {generatingCreative ? 'Gerando...' : 'Gerar Banner SaaS 1080x1080'}
                                            </button>
                                        </div>
                                        {creativeUrl && (
                                            <img src={creativeUrl} alt="Criativo SaaS Pedido Feito" className="w-36 h-36 rounded-lg object-cover border border-border-subtle" />
                                        )}
                                    </div>
                                ) : (
                                    <>
                                        <label className="font-semibold text-text-muted block">Produto destaque do cardápio (opcional)</label>
                                        {realProducts.length === 0 ? (
                                            <div className="p-3 rounded-xl bg-surface-card border border-border-subtle flex items-center justify-between">
                                                <span className="text-text-muted">Nenhum produto cadastrado no cardápio ainda.</span>
                                                <Link href="/products" className="text-purple-400 font-bold hover:underline">
                                                    Cadastrar produtos →
                                                </Link>
                                            </div>
                                        ) : (
                                            <div className="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                                {realProducts.map((prod) => (
                                                    <button
                                                        type="button"
                                                        key={prod.id}
                                                        onClick={() => setSelectedProductId(prod.id)}
                                                        className={`p-2.5 rounded-xl border text-left transition-all cursor-pointer ${
                                                            selectedProductId === prod.id
                                                                ? 'border-purple-500 bg-purple-500/10'
                                                                : 'border-border-subtle bg-surface-card hover:bg-surface-hover'
                                                        }`}
                                                    >
                                                        <p className="font-bold text-white truncate">{prod.name}</p>
                                                        <p className="text-[10px] text-emerald-400 font-mono">{formatBRL(prod.promotional_price || prod.price)}</p>
                                                    </button>
                                                ))}
                                            </div>
                                        )}
                                    </>
                                )}
                            </div>

                            <div className="space-y-1.5">
                                <label className="font-semibold text-text-muted block">Texto do anúncio</label>
                                <textarea
                                    rows={3}
                                    value={adCopy}
                                    onChange={(e) => setAdCopy(e.target.value)}
                                    placeholder="Digite a chamada promocional da sua campanha..."
                                    className="w-full p-2.5 rounded-xl bg-surface-card border border-border-subtle text-white resize-none"
                                />
                            </div>

                            <div className="flex justify-end gap-2 pt-2">
                                <button
                                    type="button"
                                    onClick={() => setIsCreateModalOpen(false)}
                                    className="px-4 py-2 rounded-xl bg-surface-card text-text-muted hover:text-white cursor-pointer"
                                >
                                    Cancelar
                                </button>
                                <button
                                    type="submit"
                                    disabled={isPublishing}
                                    className="px-5 py-2 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white font-bold cursor-pointer disabled:opacity-50"
                                >
                                    {isPublishing ? 'Salvando...' : 'Criar campanha'}
                                </button>
                            </div>

                            {publishedSuccess && (
                                <div className="p-2.5 rounded-xl bg-emerald-500/15 border border-emerald-500/30 text-emerald-400 font-bold text-center">
                                    ✓ Campanha criada com link UTM rastreável!
                                </div>
                            )}
                        </form>
                    </div>
                </div>
            )}
        </div>
    );
}

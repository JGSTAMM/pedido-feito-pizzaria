import { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import useI18n from '@/hooks/useI18n';

const SOURCE_LABELS = {
    landing: { label: 'Landing Page', color: 'bg-purple-500/15 text-purple-700 dark:text-purple-300 border-purple-500/30' },
    google_places: { label: 'Google Places', color: 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/30' },
    whatsapp: { label: 'WhatsApp', color: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/30' },
    instagram: { label: 'Instagram', color: 'bg-pink-500/15 text-pink-700 dark:text-pink-300 border-pink-500/30' },
    facebook: { label: 'Facebook', color: 'bg-blue-500/15 text-blue-700 dark:text-blue-300 border-blue-500/30' },
    tiktok: { label: 'TikTok', color: 'bg-cyan-500/15 text-cyan-700 dark:text-cyan-300 border-cyan-500/30' },
    google_business: { label: 'Google Negócios', color: 'bg-orange-500/15 text-orange-700 dark:text-orange-300 border-orange-500/30' },
    manual: { label: 'Manual', color: 'bg-zinc-500/15 text-zinc-700 dark:text-zinc-300 border-zinc-500/30' },
};

function HqStatCard({ icon, label, value, sublabel, accent = 'text-purple-400', valueColor = 'text-white' }) {
    return (
        <div className="bg-surface border border-border-subtle rounded-xl p-4 flex flex-col gap-1.5">
            <div className="flex items-center justify-between gap-2">
                <span className="text-[11px] font-semibold uppercase tracking-wider text-text-muted flex items-center gap-1.5">
                    <span className={`material-symbols-outlined text-[15px] ${accent}`}>{icon}</span>
                    {label}
                </span>
            </div>
            <p className={`text-xl font-bold font-mono tracking-tight ${valueColor}`}>{value}</p>
            {sublabel && <p className="text-[11px] text-text-muted">{sublabel}</p>}
        </div>
    );
}

export default function HqIndex({
    hqStats = {},
    recentLeads = [],
    integrationsStatus = {},
    hqWebhookUrl = '',
}) {
    const { props } = usePage();
    const { formatCurrency } = useI18n();
    const demoTenants = props.demoTenants || [];
    const [copiedUrl, setCopiedUrl] = useState(false);

    const handleImpersonate = (tenantId) => {
        router.post(`/saas-admin/tenants/${tenantId}/impersonate`);
    };

    const copyText = (text) => {
        if (typeof navigator !== 'undefined' && navigator.clipboard) {
            navigator.clipboard.writeText(text);
            setCopiedUrl(true);
            setTimeout(() => setCopiedUrl(false), 2000);
        }
    };

    const integrationsList = [
        { key: 'whatsapp_coexy', label: 'WhatsApp Oficial (Coexy)', icon: 'chat', hint: 'Atendimento Maya & Disparos B2B' },
        { key: 'meta_ads', label: 'Meta Ads (Tráfego Pago)', icon: 'ads_click', hint: 'Anúncios para pedidofeito.tech' },
        { key: 'instagram_facebook', label: 'Instagram & Facebook', icon: 'photo_camera', hint: 'Posts & Direct / Messenger' },
        { key: 'tiktok', label: 'TikTok Content API', icon: 'music_note', hint: 'Vídeos & Postagens SaaS' },
        { key: 'google_places', label: 'Google Places / Maps API', icon: 'travel_explore', hint: 'Buscador ativo de restaurantes' },
        { key: 'google_business', label: 'Google Meu Negócio', icon: 'storefront', hint: 'Perfil Pedido Feito no Google' },
        { key: 'ai_llm', label: 'IA Generativa (Gemini / OpenAI)', icon: 'auto_awesome', hint: 'Copys, Áudio & Qualificação B2B' },
    ];

    const connectedCount = integrationsList.filter((i) => integrationsStatus[i.key]).length;

    const quickActions = [
        { href: '/marketing?tab=prospector', icon: 'travel_explore', label: 'Buscar Restaurantes', desc: 'Prospecção Google Places' },
        { href: '/ai-agents?tab=social', icon: 'campaign', label: 'Criar Post SaaS', desc: 'IG, FB, TikTok e Google' },
        { href: '/ai-agents?tab=whatsapp', icon: 'forum', label: 'Central de Leads', desc: 'WhatsApp, Direct e Messenger' },
        { href: '/marketing?tab=traffic', icon: 'ads_click', label: 'Tráfego Meta Ads', desc: 'Anúncios pedidofeito.tech' },
        { href: '/marketing?tab=broadcasts', icon: 'send', label: 'Disparos B2B', desc: 'Cadência em TrialLeads' },
        { href: '/ai-agents/team', icon: 'auto_awesome', label: '11 IAs SaaS', desc: 'Equipe Growth autônoma' },
    ];

    return (
        <AppLayout>
            <div className="flex-1 overflow-y-auto">
                <header className="flex flex-wrap items-center justify-between gap-3 px-6 py-4 sticky top-0 bg-background-dark/90 backdrop-blur-md z-10 border-b border-border-subtle">
                    <div className="flex items-center gap-3">
                        <div className="w-9 h-9 rounded-xl bg-purple-600/20 border border-purple-500/30 flex items-center justify-center text-purple-400">
                            <span className="material-symbols-outlined text-[20px]">rocket_launch</span>
                        </div>
                        <div>
                            <h1 className="text-white text-base font-bold tracking-tight leading-tight">
                                Pedido Feito HQ — Central Comercial SaaS
                            </h1>
                            <p className="text-text-muted text-[11px]">
                                Workspace exclusivo para marketing, prospecção, atendimento omnichannel e vendas do SaaS (isolado dos restaurantes clientes)
                            </p>
                        </div>
                    </div>

                    <div className="flex items-center gap-2 flex-wrap">
                        {demoTenants.length > 0 && (
                            <button
                                type="button"
                                onClick={() => handleImpersonate(demoTenants[0].id)}
                                className="h-8 px-3 rounded-lg border border-amber-500/40 bg-amber-500/15 hover:bg-amber-500/25 text-amber-700 dark:text-amber-300 text-xs font-bold inline-flex items-center gap-1.5 transition-colors cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[15px]">storefront</span>
                                Demo Restaurante ({demoTenants[0].name})
                            </button>
                        )}
                        <Link
                            href="/saas-admin"
                            className="h-8 px-3 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold inline-flex items-center gap-1.5 transition-colors"
                        >
                            <span className="material-symbols-outlined text-[15px]">domain</span>
                            Clientes & MRR
                        </Link>
                    </div>
                </header>

                <div className="p-6 max-w-7xl mx-auto space-y-5">
                    {/* SaaS Financial + Growth KPIs */}
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3.5">
                        <HqStatCard
                            icon="payments"
                            label="MRR Ativo"
                            value={formatCurrency(hqStats.mrr ?? 0)}
                            valueColor="text-emerald-400"
                            accent="text-emerald-400"
                            sublabel={`Recebido no mês: ${formatCurrency(hqStats.month_received ?? 0)}`}
                        />
                        <HqStatCard
                            icon="store"
                            label="Clientes Ativos"
                            value={hqStats.active_clients ?? 0}
                            sublabel={`Inadimplentes/Bloqueados: ${hqStats.overdue_clients ?? 0}`}
                        />
                        <HqStatCard
                            icon="hourglass_top"
                            label="Trials 15 Dias"
                            value={hqStats.trial_clients ?? 0}
                            valueColor="text-amber-400"
                            accent="text-amber-400"
                            sublabel="Contas em período de teste"
                        />
                        <HqStatCard
                            icon="person_search"
                            label="Leads B2B no Funil"
                            value={hqStats.open_leads ?? 0}
                            valueColor="text-purple-400"
                            sublabel={`Total: ${hqStats.total_leads ?? 0} (${hqStats.conversion_rate ?? 0}% conv.)`}
                        />
                        <HqStatCard
                            icon="share"
                            label="Social & Anúncios"
                            value={`${hqStats.social_posts_published ?? 0} pub / ${hqStats.social_posts_scheduled ?? 0} ag`}
                            accent="text-cyan-400"
                            sublabel={`Ads: ${hqStats.ad_clicks ?? 0} cliques · WhatsApp: ${hqStats.whatsapp_sent ?? 0}`}
                        />
                    </div>

                    {/* Quick Growth Actions */}
                    <div className="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-2.5">
                        {quickActions.map((q) => (
                            <Link
                                key={q.href}
                                href={q.href}
                                className="flex items-center gap-2.5 p-3 rounded-xl border border-border-subtle bg-surface hover:bg-surface-hover hover:border-purple-500/40 transition-all group"
                            >
                                <div className="w-8 h-8 rounded-lg bg-purple-500/15 flex items-center justify-center text-purple-400 group-hover:bg-purple-600 group-hover:text-white transition-colors shrink-0">
                                    <span className="material-symbols-outlined text-[18px]">{q.icon}</span>
                                </div>
                                <div className="min-w-0">
                                    <p className="text-xs font-bold text-white truncate">{q.label}</p>
                                    <p className="text-[10px] text-text-muted truncate">{q.desc}</p>
                                </div>
                            </Link>
                        ))}
                    </div>

                    <div className="grid grid-cols-1 lg:grid-cols-3 gap-5">
                        {/* Recent B2B Leads Table */}
                        <div className="lg:col-span-2 rounded-xl border border-border-subtle bg-surface overflow-hidden">
                            <div className="px-4 py-3 border-b border-border-subtle flex items-center justify-between">
                                <div>
                                    <h2 className="text-sm font-bold text-white">Últimos Leads & Prospecções SaaS</h2>
                                    <p className="text-[11px] text-text-muted">
                                        Origem combinada: Landing Page, Google Places, WhatsApp, Instagram, Facebook e TikTok
                                    </p>
                                </div>
                                <Link href="/marketing?tab=prospector" className="text-xs font-semibold text-purple-400 hover:underline">
                                    Abrir Prospector →
                                </Link>
                            </div>

                            {recentLeads.length === 0 ? (
                                <div className="py-10 px-4 text-center text-text-muted space-y-2">
                                    <span className="material-symbols-outlined text-3xl text-purple-400">travel_explore</span>
                                    <p className="text-xs font-semibold text-white">Nenhum lead capturado no funil HQ ainda</p>
                                    <p className="text-[11px]">Use o Buscador Google Places ou conecte o WhatsApp / Meta Ads do HQ para iniciar a captação.</p>
                                </div>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left border-collapse">
                                        <thead>
                                            <tr className="border-b border-border-subtle text-[10.5px] uppercase tracking-wider text-text-muted bg-background-dark/40">
                                                <th className="py-2.5 px-4">Restaurante / Contato</th>
                                                <th className="py-2.5 px-3">Origem</th>
                                                <th className="py-2.5 px-3">Status</th>
                                                <th className="py-2.5 px-4 text-right">Data</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border-subtle text-xs">
                                            {recentLeads.map((lead) => {
                                                const src = SOURCE_LABELS[lead.source] || SOURCE_LABELS.manual;
                                                return (
                                                    <tr key={lead.id} className="hover:bg-surface-hover/50">
                                                        <td className="py-2.5 px-4">
                                                            <p className="font-bold text-white truncate max-w-[240px]">{lead.restaurant_name}</p>
                                                            <p className="text-[11px] text-text-muted truncate max-w-[240px]">
                                                                {lead.name} {lead.city ? `· ${lead.city}` : ''}
                                                            </p>
                                                        </td>
                                                        <td className="py-2.5 px-3">
                                                            <span className={`px-2 py-0.5 rounded-full text-[10px] font-semibold border ${src.color}`}>
                                                                {src.label}
                                                            </span>
                                                        </td>
                                                        <td className="py-2.5 px-3">
                                                            <span className={`px-2 py-0.5 rounded-full text-[10px] font-semibold ${lead.converted_tenant_id ? 'bg-emerald-500/15 text-emerald-400' : 'bg-amber-500/15 text-amber-300'}`}>
                                                                {lead.converted_tenant_id ? 'Convertido Trial' : (lead.status || 'Novo')}
                                                            </span>
                                                        </td>
                                                        <td className="py-2.5 px-4 text-right text-[11px] text-text-muted font-mono">
                                                            {lead.created_human}
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>

                        {/* HQ Integrations Checklist & Webhook Card */}
                        <div className="rounded-xl border border-border-subtle bg-surface p-4 space-y-3">
                            <div className="flex items-center justify-between">
                                <h2 className="text-sm font-bold text-white">Integrações Oficiais do HQ</h2>
                                <span className="text-[11px] font-mono px-2 py-0.5 rounded-full bg-purple-500/15 text-purple-300">
                                    {connectedCount}/{integrationsList.length} ativas
                                </span>
                            </div>

                            <div className="space-y-2">
                                {integrationsList.map((item) => {
                                    const ok = Boolean(integrationsStatus[item.key]);
                                    return (
                                        <div key={item.key} className="flex items-center justify-between gap-2 p-2 rounded-lg bg-background-dark/50 border border-border-subtle">
                                            <div className="flex items-center gap-2 min-w-0">
                                                <span className={`material-symbols-outlined text-[16px] ${ok ? 'text-emerald-400' : 'text-text-muted'}`}>{item.icon}</span>
                                                <div className="min-w-0">
                                                    <p className="text-xs font-semibold text-white truncate">{item.label}</p>
                                                    <p className="text-[10px] text-text-muted truncate">{item.hint}</p>
                                                </div>
                                            </div>
                                            <span className={`text-[10px] font-bold px-2 py-0.5 rounded-full shrink-0 ${ok ? 'bg-emerald-500/15 text-emerald-400' : 'bg-zinc-500/15 text-text-muted'}`}>
                                                {ok ? 'Conectado' : 'Pendente'}
                                            </span>
                                        </div>
                                    );
                                })}
                            </div>

                            <div className="pt-2 border-t border-border-subtle space-y-1.5">
                                <p className="text-[10.5px] font-semibold text-text-muted">Webhook Exclusivo Coexy / WhatsApp do HQ</p>
                                <div className="flex items-center gap-1.5">
                                    <code className="flex-1 text-[10px] px-2 py-1.5 rounded bg-background-dark border border-border-subtle text-purple-300 truncate">
                                        {hqWebhookUrl}
                                    </code>
                                    <button
                                        type="button"
                                        onClick={() => copyText(hqWebhookUrl)}
                                        className="px-2 py-1.5 rounded bg-surface-card border border-border-subtle text-[10px] font-bold text-white hover:bg-surface-hover cursor-pointer shrink-0"
                                    >
                                        {copiedUrl ? 'Copiado!' : 'Copiar'}
                                    </button>
                                </div>
                            </div>

                            <Link
                                href="/settings?tab=integracoes"
                                className="w-full h-8 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold flex items-center justify-center gap-1.5 transition-colors"
                            >
                                <span className="material-symbols-outlined text-[15px]">settings</span>
                                Configurar Credenciais do HQ
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}

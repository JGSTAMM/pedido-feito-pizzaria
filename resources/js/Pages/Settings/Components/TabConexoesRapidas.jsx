import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { Card } from './Shared';
import WhatsAppQrConnectCard from '@/Components/WhatsAppQrConnectCard';

export default function TabConexoesRapidas({
    settings = {},
    platformConnections = {},
    whatsappBridge = null,
    isSaasHqMode = false,
    defaultShowAdvanced = false,
    children = null,
}) {
    const aiUsage = platformConnections?.ai_usage || {
        used: 0,
        limit: 1000,
        percent: 0,
        byok_active: false,
        platform_ai_configured: false,
        provider: 'native_nlp',
        model: 'native_nlp',
    };

    const googleMapsActive = Boolean(platformConnections?.google_maps_active);
    const googleMapsViaPlatform = Boolean(platformConnections?.google_maps_via_platform);
    const oauthReady = platformConnections?.oauth_apps_ready || {};
    const metaAssets = platformConnections?.meta_assets || { pages: [], instagrams: [], ad_accounts: [], pixels: [] };
    const googleLocations = platformConnections?.google_locations || { accounts: [], locations: [] };

    const mpConnected = Boolean(settings?.mercadopago_access_token);
    const metaConnected = Boolean(settings?.meta_access_token);
    const googleBusinessConnected = Boolean(settings?.google_oauth_refresh_token || settings?.google_business_agent_token);
    const whatsappConnected = Boolean(whatsappBridge?.connected || settings?.whatsapp_phone_number || settings?.whatsapp_gateway_token);

    const [metaForm, setMetaForm] = useState({
        meta_page_id: settings?.meta_page_id || '',
        meta_ig_user_id: settings?.meta_ig_user_id || '',
        meta_ad_account_id: settings?.meta_ad_account_id || '',
        meta_pixel_id: settings?.meta_pixel_id || '',
    });

    const [googleForm, setGoogleForm] = useState({
        google_business_account_id: settings?.google_business_account_id || '',
        google_business_location_id: settings?.google_business_location_id || '',
    });

    const [savingAssets, setSavingAssets] = useState(null);
    const [showAdvanced, setShowAdvanced] = useState(Boolean(defaultShowAdvanced));
    const [showWhatsAppQr, setShowWhatsAppQr] = useState(false);
    const advancedRef = useRef(null);

    useEffect(() => {
        if (defaultShowAdvanced) {
            setShowAdvanced(true);
        }
    }, [defaultShowAdvanced]);

    const openAdvancedAndScroll = () => {
        setShowAdvanced(true);
        setTimeout(() => {
            advancedRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }, 60);
    };

    const checklistItems = [
        { label: 'IA (11 Agentes & Maya)', ready: true },
        { label: 'Frete por KM (Maps)', ready: googleMapsActive },
        { label: 'Mercado Pago PIX/Cartão', ready: mpConnected },
        { label: 'Instagram / Facebook / Ads', ready: metaConnected },
        { label: 'Google Meu Negócio', ready: googleBusinessConnected },
    ];
    const readyCount = checklistItems.filter((item) => item.ready).length;

    const handleSaveMetaAssets = (e) => {
        e.preventDefault();
        setSavingAssets('meta');
        router.post('/oauth/meta/select-assets', metaForm, {
            preserveScroll: true,
            onFinish: () => setSavingAssets(null),
        });
    };

    const handleSaveGoogleAssets = (e) => {
        e.preventDefault();
        setSavingAssets('google_business');
        router.post('/oauth/google_business/select-assets', googleForm, {
            preserveScroll: true,
            onFinish: () => setSavingAssets(null),
        });
    };

    const handleDisconnect = (provider) => {
        setSavingAssets(provider);
        router.post(`/oauth/${provider}/disconnect`, {}, {
            preserveScroll: true,
            onFinish: () => setSavingAssets(null),
        });
    };

    return (
        <div className="space-y-6">
            <Card>
                <div className="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-6 border-b border-border-subtle">
                    <div>
                        <div className="inline-flex items-center gap-2 px-2.5 py-1 rounded-full bg-primary/15 border border-primary/30 text-primary text-[11px] font-bold uppercase tracking-wider mb-2">
                            <span className="material-symbols-outlined text-[14px]">bolt</span>
                            Configuração Zero-Atrito
                        </div>
                        <h3 className="text-xl font-bold text-white">Conexões Rápidas em 1 Clique</h3>
                        <p className="text-xs text-text-muted mt-1">
                            IA e Frete por KM já vêm ativados pela Pedido Feito. Conecte Mercado Pago, Meta e Google com um clique sem copiar tokens.
                        </p>
                    </div>

                    <div className="shrink-0 px-4 py-3 rounded-2xl bg-background-dark/60 border border-border-subtle text-right">
                        <p className="text-[11px] uppercase tracking-wider text-text-muted font-bold">Checklist da Loja</p>
                        <p className="text-lg font-black text-emerald-400">
                            {readyCount} de {checklistItems.length} prontas
                        </p>
                    </div>
                </div>

                {/* Progress Checklist Strip */}
                <div className="grid grid-cols-2 sm:grid-cols-5 gap-2.5 my-5">
                    {checklistItems.map((item) => (
                        <div
                            key={item.label}
                            className={`px-3 py-2.5 rounded-xl border text-xs font-semibold flex items-center gap-2 ${
                                item.ready
                                    ? 'bg-emerald-500/10 border-emerald-500/25 text-emerald-300'
                                    : 'bg-background-dark/50 border-border-subtle text-text-muted'
                            }`}
                        >
                            <span className="material-symbols-outlined text-[16px] shrink-0">
                                {item.ready ? 'check_circle' : 'radio_button_unchecked'}
                            </span>
                            <span className="truncate">{item.label}</span>
                        </div>
                    ))}
                </div>

                <div className="space-y-4">
                    {/* 1. Platform Master AI Card */}
                    <div className="p-5 rounded-2xl border border-emerald-500/25 bg-emerald-500/5">
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div className="flex items-start gap-3">
                                <div className="size-10 rounded-xl bg-purple-500/20 text-purple-300 flex items-center justify-center shrink-0">
                                    <span className="material-symbols-outlined">smart_toy</span>
                                </div>
                                <div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h4 className="text-sm font-bold text-white">IA dos 11 Agentes &amp; Maya WhatsApp</h4>
                                        <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                                            Ativo pela Pedido Feito — Zero configuração
                                        </span>
                                    </div>
                                    <p className="text-xs text-text-muted mt-1">
                                        {aiUsage.byok_active
                                            ? `Chave própria ativa (${aiUsage.provider} · ${aiUsage.model}) — sem consumir cota da plataforma.`
                                            : aiUsage.platform_ai_configured
                                                ? `Motor inteligente (${aiUsage.model}) ativo e conectado aos dados reais da loja.`
                                                : 'Motor NLP Nativo ativo no catálogo (adicione chave master da plataforma no servidor para raciocínio generativo com ferramentas).'}
                                    </p>
                                </div>
                            </div>

                            <div className="sm:text-right shrink-0 min-w-[170px]">
                                <p className="text-xs font-bold text-white">
                                    {aiUsage.used} / {aiUsage.limit} mensagens este mês
                                </p>
                                <div className="w-full h-2 rounded-full bg-background-dark border border-border-subtle overflow-hidden mt-1.5">
                                    <div
                                        className={`h-full transition-all ${aiUsage.percent >= 90 ? 'bg-amber-400' : 'bg-emerald-400'}`}
                                        style={{ width: `${Math.min(100, aiUsage.percent || 0)}%` }}
                                    />
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* 2. Google Maps Platform Card */}
                    <div className="p-5 rounded-2xl border border-border-subtle bg-background-dark/40">
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div className="flex items-start gap-3">
                                <div className="size-10 rounded-xl bg-blue-500/20 text-blue-300 flex items-center justify-center shrink-0">
                                    <span className="material-symbols-outlined">distance</span>
                                </div>
                                <div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h4 className="text-sm font-bold text-white">Cálculo de Frete por KM (Google Maps)</h4>
                                        <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold border ${
                                            googleMapsActive
                                                ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30'
                                                : 'bg-amber-500/15 text-amber-300 border-amber-500/30'
                                        }`}>
                                            {googleMapsActive
                                                ? (googleMapsViaPlatform ? 'Ativo pela Pedido Feito (cache 30d)' : 'Ativo com chave própria (cache 30d)')
                                                : 'Tabela de Bairros ativa'}
                                        </span>
                                    </div>
                                    <p className="text-xs text-text-muted mt-1">
                                        Distância real de condução com cache inteligente de 30 dias por endereço para economizar consultas.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* 3. Mercado Pago 1-Click OAuth */}
                    {!isSaasHqMode && (
                        <div className="p-5 rounded-2xl border border-border-subtle bg-background-dark/40">
                            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                <div className="flex items-start gap-3">
                                    <div className="size-10 rounded-xl bg-sky-500/20 text-sky-300 flex items-center justify-center shrink-0">
                                        <span className="material-symbols-outlined">payments</span>
                                    </div>
                                    <div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <h4 className="text-sm font-bold text-white">Mercado Pago (PIX &amp; Cartão Online)</h4>
                                            {mpConnected && (
                                                <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                                                    Conectado — recebendo direto na sua conta
                                                </span>
                                            )}
                                        </div>
                                        <p className="text-xs text-text-muted mt-1">
                                            O dinheiro cai 100% direto na sua conta Mercado Pago, sem intermediários e com baixa automática no KDS.
                                        </p>
                                    </div>
                                </div>

                                <div className="flex items-center gap-2 shrink-0">
                                    {mpConnected ? (
                                        <button
                                            type="button"
                                            disabled={savingAssets === 'mercadopago'}
                                            onClick={() => handleDisconnect('mercadopago')}
                                            className="px-4 py-2.5 rounded-xl text-xs font-bold bg-red-500/15 text-red-300 border border-red-500/30 hover:bg-red-500/25 transition-colors cursor-pointer"
                                        >
                                            Desconectar
                                        </button>
                                    ) : oauthReady.mercadopago ? (
                                        <a
                                            href="/oauth/mercadopago/redirect"
                                            className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold bg-sky-600 text-white hover:bg-sky-500 transition-colors"
                                        >
                                            <span className="material-symbols-outlined text-[16px]">link</span>
                                            Conectar com Mercado Pago
                                        </a>
                                    ) : (
                                        <button
                                            type="button"
                                            onClick={openAdvancedAndScroll}
                                            className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold bg-sky-600/80 text-white hover:bg-sky-600 transition-colors cursor-pointer"
                                        >
                                            <span className="material-symbols-outlined text-[16px]">vpn_key</span>
                                            Configurar no Modo Avançado
                                        </button>
                                    )}
                                </div>
                            </div>
                        </div>
                    )}

                    {/* 4. Meta (Instagram, Facebook, Meta Ads & Pixel) 1-Click OAuth + Dropdowns */}
                    <div className="p-5 rounded-2xl border border-border-subtle bg-background-dark/40 space-y-4">
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <div className="flex items-start gap-3">
                                <div className="size-10 rounded-xl bg-fuchsia-500/20 text-fuchsia-300 flex items-center justify-center shrink-0">
                                    <span className="material-symbols-outlined">campaign</span>
                                </div>
                                <div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h4 className="text-sm font-bold text-white">Meta (Instagram, Facebook, Ads &amp; Pixel)</h4>
                                        {metaConnected && (
                                            <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                                                Conectado{settings?.meta_user_name ? ` (${settings.meta_user_name})` : ''}
                                            </span>
                                        )}
                                    </div>
                                    <p className="text-xs text-text-muted mt-1">
                                        Autorize em 1 clique para Lucas publicar posts e Theo gerenciar anúncios locais na sua própria conta Meta Ads.
                                    </p>
                                </div>
                            </div>

                            <div className="flex items-center gap-2 shrink-0">
                                {metaConnected ? (
                                    <button
                                        type="button"
                                        disabled={savingAssets === 'meta'}
                                        onClick={() => handleDisconnect('meta')}
                                        className="px-4 py-2.5 rounded-xl text-xs font-bold bg-red-500/15 text-red-300 border border-red-500/30 hover:bg-red-500/25 transition-colors cursor-pointer"
                                    >
                                        Desconectar
                                    </button>
                                ) : oauthReady.meta ? (
                                    <a
                                        href="/oauth/meta/redirect"
                                        className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold bg-fuchsia-600 text-white hover:bg-fuchsia-500 transition-colors"
                                    >
                                        <span className="material-symbols-outlined text-[16px]">link</span>
                                        Conectar com Facebook / Instagram
                                    </a>
                                ) : (
                                    <button
                                        type="button"
                                        onClick={openAdvancedAndScroll}
                                        className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold bg-fuchsia-600/80 text-white hover:bg-fuchsia-600 transition-colors cursor-pointer"
                                    >
                                        <span className="material-symbols-outlined text-[16px]">vpn_key</span>
                                        Configurar no Modo Avançado
                                    </button>
                                )}
                            </div>
                        </div>

                        {metaConnected && (
                            <form onSubmit={handleSaveMetaAssets} className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 pt-3 border-t border-border-subtle">
                                <div>
                                    <label className="text-[11px] font-bold text-text-muted uppercase block mb-1">Página do Facebook</label>
                                    <select
                                        value={metaForm.meta_page_id}
                                        onChange={(e) => setMetaForm((p) => ({ ...p, meta_page_id: e.target.value }))}
                                        className="w-full bg-surface border border-border-subtle rounded-xl px-3 py-2 text-xs text-white"
                                    >
                                        <option value="">Selecionar página...</option>
                                        {(metaAssets.pages || []).map((pg) => (
                                            <option key={pg.id} value={pg.id}>{pg.name}</option>
                                        ))}
                                        {metaForm.meta_page_id && !(metaAssets.pages || []).some((pg) => pg.id === metaForm.meta_page_id) && (
                                            <option value={metaForm.meta_page_id}>{metaForm.meta_page_id}</option>
                                        )}
                                    </select>
                                </div>

                                <div>
                                    <label className="text-[11px] font-bold text-text-muted uppercase block mb-1">Instagram Business</label>
                                    <select
                                        value={metaForm.meta_ig_user_id}
                                        onChange={(e) => setMetaForm((p) => ({ ...p, meta_ig_user_id: e.target.value }))}
                                        className="w-full bg-surface border border-border-subtle rounded-xl px-3 py-2 text-xs text-white"
                                    >
                                        <option value="">Selecionar Instagram...</option>
                                        {(metaAssets.instagrams || []).map((ig) => (
                                            <option key={ig.id} value={ig.id}>@{ig.username}</option>
                                        ))}
                                        {metaForm.meta_ig_user_id && !(metaAssets.instagrams || []).some((ig) => ig.id === metaForm.meta_ig_user_id) && (
                                            <option value={metaForm.meta_ig_user_id}>{metaForm.meta_ig_user_id}</option>
                                        )}
                                    </select>
                                </div>

                                <div>
                                    <label className="text-[11px] font-bold text-text-muted uppercase block mb-1">Conta de Anúncios</label>
                                    <select
                                        value={metaForm.meta_ad_account_id}
                                        onChange={(e) => setMetaForm((p) => ({ ...p, meta_ad_account_id: e.target.value }))}
                                        className="w-full bg-surface border border-border-subtle rounded-xl px-3 py-2 text-xs text-white"
                                    >
                                        <option value="">Selecionar conta de anúncios...</option>
                                        {(metaAssets.ad_accounts || []).map((acc) => (
                                            <option key={acc.id} value={acc.id}>{acc.name}</option>
                                        ))}
                                        {metaForm.meta_ad_account_id && !(metaAssets.ad_accounts || []).some((acc) => acc.id === metaForm.meta_ad_account_id) && (
                                            <option value={metaForm.meta_ad_account_id}>{metaForm.meta_ad_account_id}</option>
                                        )}
                                    </select>
                                </div>

                                <div className="flex items-end gap-2">
                                    <div className="flex-1 min-w-0">
                                        <label className="text-[11px] font-bold text-text-muted uppercase block mb-1">Meta Pixel</label>
                                        <select
                                            value={metaForm.meta_pixel_id}
                                            onChange={(e) => setMetaForm((p) => ({ ...p, meta_pixel_id: e.target.value }))}
                                            className="w-full bg-surface border border-border-subtle rounded-xl px-3 py-2 text-xs text-white"
                                        >
                                            <option value="">Selecionar Pixel...</option>
                                            {(metaAssets.pixels || []).map((px) => (
                                                <option key={px.id} value={px.id}>{px.name}</option>
                                            ))}
                                            {metaForm.meta_pixel_id && !(metaAssets.pixels || []).some((px) => px.id === metaForm.meta_pixel_id) && (
                                                <option value={metaForm.meta_pixel_id}>{metaForm.meta_pixel_id}</option>
                                            )}
                                        </select>
                                    </div>
                                    <button
                                        type="submit"
                                        disabled={savingAssets === 'meta'}
                                        className="px-3.5 py-2 rounded-xl text-xs font-bold bg-primary text-white hover:bg-primary-dark transition-colors cursor-pointer shrink-0"
                                    >
                                        Salvar
                                    </button>
                                </div>
                            </form>
                        )}
                    </div>

                    {/* 5. Google Meu Negócio 1-Click OAuth */}
                    <div className="p-5 rounded-2xl border border-border-subtle bg-background-dark/40 space-y-4">
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <div className="flex items-start gap-3">
                                <div className="size-10 rounded-xl bg-rose-500/20 text-rose-300 flex items-center justify-center shrink-0">
                                    <span className="material-symbols-outlined">store</span>
                                </div>
                                <div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h4 className="text-sm font-bold text-white">Google Meu Negócio</h4>
                                        {googleBusinessConnected && (
                                            <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                                                Conectado{settings?.google_business_account_name ? ` (${settings.google_business_account_name})` : ''}
                                            </span>
                                        )}
                                    </div>
                                    <p className="text-xs text-text-muted mt-1">
                                        Publique ofertas no Google Maps/Busca e direcione clientes satisfeitos para avaliar sua loja com 5 estrelas.
                                    </p>
                                </div>
                            </div>

                            <div className="flex items-center gap-2 shrink-0">
                                {googleBusinessConnected ? (
                                    <button
                                        type="button"
                                        disabled={savingAssets === 'google_business'}
                                        onClick={() => handleDisconnect('google_business')}
                                        className="px-4 py-2.5 rounded-xl text-xs font-bold bg-red-500/15 text-red-300 border border-red-500/30 hover:bg-red-500/25 transition-colors cursor-pointer"
                                    >
                                        Desconectar
                                    </button>
                                ) : oauthReady.google_business ? (
                                    <a
                                        href="/oauth/google_business/redirect"
                                        className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold bg-rose-600 text-white hover:bg-rose-500 transition-colors"
                                    >
                                        <span className="material-symbols-outlined text-[16px]">link</span>
                                        Conectar com Google
                                    </a>
                                ) : (
                                    <button
                                        type="button"
                                        onClick={openAdvancedAndScroll}
                                        className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold bg-rose-600/80 text-white hover:bg-rose-600 transition-colors cursor-pointer"
                                    >
                                        <span className="material-symbols-outlined text-[16px]">vpn_key</span>
                                        Configurar no Modo Avançado
                                    </button>
                                )}
                            </div>
                        </div>

                        {googleBusinessConnected && (
                            <form onSubmit={handleSaveGoogleAssets} className="flex flex-col sm:flex-row sm:items-end gap-3 pt-3 border-t border-border-subtle">
                                <div className="flex-1">
                                    <label className="text-[11px] font-bold text-text-muted uppercase block mb-1">Ficha do Google Meu Negócio</label>
                                    <select
                                        value={googleForm.google_business_location_id}
                                        onChange={(e) => {
                                            const locId = e.target.value;
                                            const found = (googleLocations.locations || []).find((l) => l.id === locId);
                                            setGoogleForm({
                                                google_business_location_id: locId,
                                                google_business_account_id: found?.account_id || googleForm.google_business_account_id,
                                            });
                                        }}
                                        className="w-full bg-surface border border-border-subtle rounded-xl px-3 py-2 text-xs text-white"
                                    >
                                        <option value="">Selecionar ficha da loja...</option>
                                        {(googleLocations.locations || []).map((loc) => (
                                            <option key={loc.id} value={loc.id}>{loc.title}</option>
                                        ))}
                                        {googleForm.google_business_location_id && !(googleLocations.locations || []).some((l) => l.id === googleForm.google_business_location_id) && (
                                            <option value={googleForm.google_business_location_id}>{googleForm.google_business_location_id}</option>
                                        )}
                                    </select>
                                </div>
                                <button
                                    type="submit"
                                    disabled={savingAssets === 'google_business'}
                                    className="px-4 py-2 rounded-xl text-xs font-bold bg-primary text-white hover:bg-primary-dark transition-colors cursor-pointer shrink-0"
                                >
                                    Salvar Ficha
                                </button>
                            </form>
                        )}
                    </div>

                    {/* 6. WhatsApp Direct QR & Cloud API Card */}
                    <div className="p-5 rounded-2xl border border-border-subtle bg-background-dark/40 space-y-4">
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <div className="flex items-start gap-3">
                                <div className="size-10 rounded-xl bg-emerald-500/20 text-emerald-300 flex items-center justify-center shrink-0">
                                    <span className="material-symbols-outlined">chat</span>
                                </div>
                                <div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h4 className="text-sm font-bold text-white">WhatsApp (QR Code / Coexy Cloud API)</h4>
                                        <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold border ${
                                            whatsappConnected
                                                ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30'
                                                : 'bg-surface text-text-muted border-border-subtle'
                                        }`}>
                                            {whatsappConnected ? 'Canal Configurado' : 'Aguardando Pareamento'}
                                        </span>
                                    </div>
                                    <p className="text-xs text-text-muted mt-1">
                                        Pareie seu WhatsApp por QR Code em segundos ou configure a API Oficial no Modo Avançado.
                                    </p>
                                </div>
                            </div>

                            <button
                                type="button"
                                onClick={() => setShowWhatsAppQr((prev) => !prev)}
                                className="px-4 py-2.5 rounded-xl text-xs font-bold bg-emerald-600 text-white hover:bg-emerald-500 transition-colors cursor-pointer shrink-0"
                            >
                                {showWhatsAppQr ? 'Ocultar QR Code' : 'Parear WhatsApp (QR Code)'}
                            </button>
                        </div>

                        {showWhatsAppQr && (
                            <div className="pt-2 border-t border-border-subtle">
                                <WhatsAppQrConnectCard initialBridge={whatsappBridge} />
                            </div>
                        )}
                    </div>
                </div>
            </Card>

            {/* Collapsed Advanced Accordion for Manual Keys/Tokens */}
            {children && (
                <div ref={advancedRef} className="rounded-2xl border border-border-subtle bg-surface overflow-hidden">
                    <button
                        type="button"
                        onClick={() => setShowAdvanced((prev) => !prev)}
                        className="w-full px-6 py-4 flex items-center justify-between text-left hover:bg-surface-hover transition-colors cursor-pointer"
                    >
                        <div className="flex items-center gap-3">
                            <span className="material-symbols-outlined text-text-muted text-[20px]">tune</span>
                            <div>
                                <p className="text-sm font-bold text-white">Modo Avançado (Chaves e Tokens Manuais)</p>
                                <p className="text-xs text-text-muted">Para suporte técnico, chave própria de IA (BYOK), iFood OAuth, TikTok ou servidor SMTP.</p>
                            </div>
                        </div>
                        <span className="material-symbols-outlined text-text-muted">
                            {showAdvanced ? 'expand_less' : 'expand_more'}
                        </span>
                    </button>

                    {showAdvanced && (
                        <div className="border-t border-border-subtle">
                            {children}
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}

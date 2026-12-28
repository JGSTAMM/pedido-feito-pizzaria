import { useCallback, useEffect, useRef, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import axios from 'axios';
import useI18n from '@/hooks/useI18n';
import ThemeToggle from '@/Components/ThemeToggle';
import PedidoFeitoMark from '@/Components/Brand/PedidoFeitoBrand';
import AgentAvatar from '@/Components/Brand/AgentAvatar';
import NavMasterPanel from '@/Components/Layout/NavMasterPanel';

const EMPTY_GROUPS = {
    financial: false,
    menuEditor: false,
    attendance: false,
    reports: false,
    marketing: false,
    admin: false,
};

export default function AppLayout({ children, topBar = null }) {
    const { url, props } = usePage();
    const { t } = useI18n();
    const [collapsed, setCollapsed] = useState(false);
    const [showQrModal, setShowQrModal] = useState(false);
    const [showReferralModal, setShowReferralModal] = useState(false);
    const [showSupportModal, setShowSupportModal] = useState(false);
    const [showStoreSwitcher, setShowStoreSwitcher] = useState(false);
    const [togglingStore, setTogglingStore] = useState(false);
    const [togglingDemand, setTogglingDemand] = useState(false);
    const [togglingPreorder, setTogglingPreorder] = useState(false);
    const [soundAlerts, setSoundAlerts] = useState(() => {
        if (typeof window !== 'undefined') {
            return localStorage.getItem('pf_sound_alerts') !== 'false';
        }
        return true;
    });

    const [openGroups, setOpenGroups] = useState(EMPTY_GROUPS);
    const [activeMasterPanelKey, setActiveMasterPanelKey] = useState(null);
    const [masterPreviewCache, setMasterPreviewCache] = useState({});
    const [loadingMasterKey, setLoadingMasterKey] = useState(null);
    const masterSectionsMapRef = useRef({});
    const masterPreviewFetchedAtRef = useRef({});

    const storeSetting = props.storeSetting || {};
    const isStoreOpen = storeSetting.is_open ?? true;
    const isHighDemand = Boolean(storeSetting.high_demand_active);
    const isPreorderEnabled = Boolean(storeSetting.allow_preorder_when_closed);
    const isAdmin = (props.auth?.user?.role || '').toLowerCase() === 'admin';
    const isSuperAdmin = Boolean(props.auth?.user?.is_super_admin);
    const isSaasHqMode = Boolean(props.isSaasHqMode);
    const demoTenants = props.demoTenants || [];
    const [copiedPlanLink, setCopiedPlanLink] = useState(false);
    const [globalFlash, setGlobalFlash] = useState(null);

    useEffect(() => {
        if (props.flash?.success) {
            setGlobalFlash({ type: 'success', text: props.flash.success });
        } else if (props.flash?.error) {
            setGlobalFlash({ type: 'error', text: props.flash.error });
        }
    }, [props.flash?.success, props.flash?.error]);

    useEffect(() => {
        if (!globalFlash) return undefined;
        const timer = setTimeout(() => setGlobalFlash(null), 4500);
        return () => clearTimeout(timer);
    }, [globalFlash]);

    const handleImpersonateTenant = (tenantId) => {
        setShowStoreSwitcher(false);
        router.post(`/saas-admin/tenants/${tenantId}/impersonate`);
    };

    const handleCopyPlanLink = () => {
        if (typeof window !== 'undefined' && navigator.clipboard) {
            navigator.clipboard.writeText(`${window.location.origin}/planos`);
            setCopiedPlanLink(true);
            setTimeout(() => setCopiedPlanLink(false), 2000);
        }
    };

    const fetchMasterPreview = useCallback(async (key) => {
        const lastFetched = masterPreviewFetchedAtRef.current[key] || 0;
        if (Date.now() - lastFetched < 25000 && masterPreviewCache[key]) {
            return;
        }
        setLoadingMasterKey(key);
        try {
            const res = await axios.get(`/nav-previews/${key}`);
            if (res?.data) {
                masterPreviewFetchedAtRef.current[key] = Date.now();
                setMasterPreviewCache((prev) => ({ ...prev, [key]: res.data }));
            }
        } catch {
            // Keep static sub-options visible even if preview fetch fails
        } finally {
            setLoadingMasterKey((current) => (current === key ? null : current));
        }
    }, [masterPreviewCache]);

    // Single-accordion toggle + docked side master hub panel with live previews
    const toggleGroup = (key) => {
        setActiveMasterPanelKey((prevPanel) => {
            const willOpen = prevPanel !== key;
            if (willOpen) {
                setOpenGroups({ ...EMPTY_GROUPS, [key]: true });
                fetchMasterPreview(key);
                return key;
            }
            setOpenGroups((prevGroups) => ({ ...EMPTY_GROUPS, [key]: !prevGroups[key] }));
            return null;
        });
    };

    useEffect(() => {
        setActiveMasterPanelKey(null);
        const path = url.split('?')[0];
        const query = url.split('?')[1] || '';

        const next = { ...EMPTY_GROUPS };
        if (path === '/cash-register' || path.startsWith('/expenses')) {
            next.financial = true;
        } else if (path.startsWith('/products') || path === '/flavors' || path === '/sizes') {
            next.menuEditor = true;
        } else if (path.startsWith('/attendance') || (path === '/ai-agents' && query.includes('tab=whatsapp'))) {
            next.attendance = true;
        } else if (path.startsWith('/reports') || path === '/dashboard') {
            next.reports = true;
        } else if (path.startsWith('/marketing')) {
            next.marketing = true;
        } else if (path.startsWith('/settings') || path === '/neighborhoods' || path === '/users' || path === '/couriers') {
            next.admin = true;
        }
        setOpenGroups(next);
    }, [url]);

    const handleToggleStore = () => {
        if (togglingStore) return;
        setTogglingStore(true);
        router.post(
            '/settings/status',
            { is_open: !isStoreOpen },
            {
                preserveScroll: true,
                onFinish: () => setTogglingStore(false),
            }
        );
    };

    const handleToggleHighDemand = () => {
        if (togglingDemand) return;
        setTogglingDemand(true);
        router.post(
            '/settings/high-demand',
            { high_demand_active: !isHighDemand },
            {
                preserveScroll: true,
                onFinish: () => setTogglingDemand(false),
            }
        );
    };

    const handleTogglePreorder = () => {
        if (togglingPreorder) return;
        setTogglingPreorder(true);
        router.post(
            '/settings/preorder',
            { allow_preorder_when_closed: !isPreorderEnabled },
            {
                preserveScroll: true,
                onFinish: () => setTogglingPreorder(false),
            }
        );
    };

    const handleToggleSound = (e) => {
        e.preventDefault();
        e.stopPropagation();
        const nextVal = !soundAlerts;
        setSoundAlerts(nextVal);
        if (typeof window !== 'undefined') {
            localStorage.setItem('pf_sound_alerts', String(nextVal));
        }
    };

    const activeSlug = props.activeTenant?.slug;
    const storeMenuPath = activeSlug ? `/${activeSlug}` : '/menu';
    const menuUrl = typeof window !== 'undefined' ? `${window.location.origin}${storeMenuPath}` : storeMenuPath;
    const referralStats = props.referralStats || {};
    const referralCode = referralStats.code || `PF-${(props.auth?.user?.name || 'STORE').substring(0, 4).toUpperCase()}-15`;
    const referralUrl = typeof window !== 'undefined'
        ? `${window.location.origin}/r/${referralCode}`
        : `/r/${referralCode}`;
    const supportPhoneDigits = String(storeSetting.whatsapp_phone_number || '51997004458').replace(/\D/g, '');
    const supportWhatsappHref = `https://wa.me/${supportPhoneDigits.startsWith('55') ? supportPhoneDigits : `55${supportPhoneDigits}`}?text=${encodeURIComponent(
        'Olá, preciso de ajuda com o painel Pedido Feito.'
    )}`;

    const navItemClass = (active) =>
        `flex items-center gap-2 px-2 h-7 rounded-lg text-[11.5px] transition-all ${
            active
                ? 'bg-purple-500/15 text-purple-400 font-semibold'
                : 'text-text-muted hover:bg-surface-hover hover:text-white font-medium'
        }`;

    const subItemClass = (active) =>
        `block py-1 px-2 rounded-md text-[11px] leading-tight transition-colors ${
            active ? 'text-purple-400 font-bold bg-purple-500/10' : 'text-text-muted hover:text-white'
        }`;

    const renderGroupSection = (key, icon, label, isActive, links) => {
        masterSectionsMapRef.current[key] = { key, icon, label, isActive, links };
        const isPanelOpen = activeMasterPanelKey === key;

        return (
            <div key={key}>
                <button
                    type="button"
                    onClick={() => toggleGroup(key)}
                    title={collapsed ? label : undefined}
                    aria-expanded={isPanelOpen || openGroups[key]}
                    aria-haspopup="dialog"
                    className={`w-full flex items-center justify-between px-2 h-7 rounded-lg text-[11.5px] transition-colors cursor-pointer ${
                        isPanelOpen
                            ? 'text-white font-semibold bg-purple-600/20 ring-1 ring-purple-500/40'
                            : isActive
                                ? 'text-white font-semibold bg-purple-500/10'
                                : 'text-text-muted hover:bg-surface-hover hover:text-white font-medium'
                    }`}
                >
                    <span className="flex items-center gap-2 min-w-0">
                        <span className={`material-symbols-outlined text-[16px] shrink-0 ${isPanelOpen ? 'text-purple-400' : 'text-text-muted'}`}>{icon}</span>
                        {!collapsed && <span className="truncate">{label}</span>}
                    </span>
                    {!collapsed && (
                        <span className="material-symbols-outlined text-[14px] text-text-muted shrink-0">
                            {isPanelOpen ? 'chevron_right' : (openGroups[key] ? 'expand_less' : 'expand_more')}
                        </span>
                    )}
                </button>
                {openGroups[key] && !collapsed && (
                    <div className="ml-5 pl-2 border-l border-border-subtle my-0.5 space-y-0.5">
                        {links.map((item) => (
                            <Link
                                key={item.href}
                                href={item.href}
                                onClick={() => setActiveMasterPanelKey(null)}
                                className={subItemClass(item.active)}
                            >
                                {item.label}
                            </Link>
                        ))}
                    </div>
                )}
            </div>
        );
    };

    return (
        <div className="pf-app-shell bg-background-dark text-white h-screen flex overflow-hidden selection:bg-purple-600 selection:text-white">
            {/* Compact Brendi-style Sidebar (Zero-scroll day-to-day fit) */}
            <nav
                onClickCapture={(e) => {
                    if (e.target.closest('a[href]')) {
                        setActiveMasterPanelKey(null);
                    }
                }}
                className={`${collapsed ? 'w-[62px]' : 'w-[224px]'} flex-shrink-0 flex flex-col bg-surface border-r border-border-subtle h-full transition-all duration-200 select-none z-20`}
            >
                {/* Top Header (~128px) */}
                <div className="px-2.5 pt-2.5 pb-2 border-b border-border-subtle space-y-1.5 shrink-0">
                    {/* Row 1: Brand Wordmark + Compact Theme & Collapse Controls */}
                    <div className="flex items-center justify-between gap-1">
                        <Link
                            href={isSaasHqMode ? '/dashboard' : '/orders'}
                            className="flex items-center gap-1.5 min-w-0 hover:opacity-90 transition-opacity"
                        >
                            <PedidoFeitoMark size="xs" showWordmark={!collapsed} />
                        </Link>

                        <div className="flex items-center gap-1 shrink-0">
                            {!collapsed && <ThemeToggle compact />}
                            <button
                                type="button"
                                onClick={() => setCollapsed(!collapsed)}
                                title={collapsed ? 'Expandir menu' : 'Recolher menu'}
                                aria-label={collapsed ? 'Expandir menu' : 'Recolher menu'}
                                className="w-6 h-6 rounded-md hover:bg-surface-hover flex items-center justify-center text-text-muted hover:text-white transition-colors cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[15px]">
                                    {collapsed ? 'chevron_right' : 'chevron_left'}
                                </span>
                            </button>
                        </div>
                    </div>

                    {!collapsed && (
                        <>
                            {/* Row 2: Workspace / Store Selector Pill + Quick CTA */}
                            <div className="flex items-center gap-1.5 relative">
                                <button
                                    type="button"
                                    onClick={() => setShowStoreSwitcher(!showStoreSwitcher)}
                                    className="flex-1 h-7 px-2.5 rounded-lg border border-border-subtle bg-surface-card hover:bg-surface-hover flex items-center justify-between gap-1 min-w-0 cursor-pointer transition-colors"
                                >
                                    <span className="text-[11px] font-bold text-white truncate">
                                        {isSaasHqMode ? 'Pedido Feito HQ' : (storeSetting.store_name || 'Pedido Feito')}
                                    </span>
                                    <span className="material-symbols-outlined text-[14px] text-text-muted shrink-0">
                                        {showStoreSwitcher ? 'expand_less' : 'expand_more'}
                                    </span>
                                </button>

                                <Link
                                    href={isSaasHqMode ? '/marketing?tab=prospector' : '/pos'}
                                    title={isSaasHqMode ? 'Buscar Leads de Restaurantes' : 'Novo pedido no PDV'}
                                    className="w-7 h-7 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white flex items-center justify-center shrink-0 transition-colors shadow-xs"
                                >
                                    <span className="material-symbols-outlined text-[16px]">
                                        {isSaasHqMode ? 'person_add' : 'add'}
                                    </span>
                                </Link>

                                {showStoreSwitcher && (
                                    <>
                                        <div
                                            className="fixed inset-0 z-40"
                                            onClick={() => setShowStoreSwitcher(false)}
                                        />
                                        <div className="absolute top-8 left-0 right-0 bg-surface-card border border-border-subtle rounded-xl shadow-2xl p-1.5 z-50 text-xs space-y-1 max-h-72 overflow-y-auto">
                                            <div className="px-2.5 py-1.5 rounded-lg bg-purple-500/15 text-purple-400 font-bold flex items-center justify-between">
                                                <span className="truncate">
                                                    {isSaasHqMode ? 'Pedido Feito HQ (SaaS)' : (storeSetting.store_name || 'Pedido Feito')}
                                                </span>
                                                <span className="material-symbols-outlined text-[14px]">check</span>
                                            </div>
                                            {isSuperAdmin && demoTenants.length > 0 && (
                                                <>
                                                    <p className="px-2 pt-1 text-[9.5px] font-bold uppercase tracking-wider text-text-muted">
                                                        Modo Demo / Suporte Cliente
                                                    </p>
                                                    {demoTenants.map((tenant) => (
                                                        <button
                                                            key={tenant.id}
                                                            type="button"
                                                            onClick={() => handleImpersonateTenant(tenant.id)}
                                                            className="w-full text-left px-2.5 py-1.5 rounded-lg hover:bg-surface-hover text-text-muted hover:text-white flex items-center justify-between gap-2 font-medium transition-colors cursor-pointer"
                                                        >
                                                            <span className="truncate">{tenant.name}</span>
                                                            <span className="text-[9px] font-mono text-amber-400 shrink-0">DEMO</span>
                                                        </button>
                                                    ))}
                                                </>
                                            )}
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setShowStoreSwitcher(false);
                                                    router.visit('/settings');
                                                }}
                                                className="w-full text-left px-2.5 py-1.5 rounded-lg hover:bg-surface-hover text-text-muted hover:text-white flex items-center gap-2 font-medium transition-colors cursor-pointer border-t border-border-subtle mt-1 pt-1.5"
                                            >
                                                <span className="material-symbols-outlined text-[15px] text-purple-400">settings</span>
                                                <span>{isSaasHqMode ? 'Integrações do HQ...' : 'Configurar filial...'}</span>
                                            </button>
                                        </div>
                                    </>
                                )}
                            </div>

                            {isSaasHqMode ? (
                                <>
                                    {/* Row 3: HQ Operational Pill */}
                                    <div className="w-full h-6.5 px-2.5 rounded-lg text-[10.5px] font-semibold border bg-purple-500/10 text-purple-700 dark:text-purple-300 border-purple-500/25 flex items-center justify-between">
                                        <span className="flex items-center gap-1.5">
                                            <span className="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse" />
                                            Operação SaaS Ativa
                                        </span>
                                        <span className="text-[9px] font-mono text-purple-600 dark:text-purple-400">HQ</span>
                                    </div>

                                    {/* Row 4: Quick SaaS Links */}
                                    <div className="grid grid-cols-2 gap-1.5">
                                        <a
                                            href="/"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="flex flex-col items-center justify-center py-1 px-1 rounded-lg border border-border-subtle bg-surface-card hover:bg-surface-hover text-[9.5px] font-semibold text-text-muted hover:text-white transition-colors text-center"
                                        >
                                            <span className="material-symbols-outlined text-[14px] text-purple-400">language</span>
                                            <span className="leading-tight">Site Público</span>
                                        </a>
                                        <button
                                            type="button"
                                            onClick={handleCopyPlanLink}
                                            className="flex flex-col items-center justify-center py-1 px-1 rounded-lg border border-border-subtle bg-surface-card hover:bg-surface-hover text-[9.5px] font-semibold text-text-muted hover:text-white transition-colors text-center cursor-pointer"
                                        >
                                            <span className="material-symbols-outlined text-[14px] text-emerald-400">content_copy</span>
                                            <span className="leading-tight">{copiedPlanLink ? 'Copiado!' : 'Link Trial 15d'}</span>
                                        </button>
                                    </div>
                                </>
                            ) : (
                                <>
                                    {/* Row 3: Store Open / Paused Pill */}
                                    <button
                                        type="button"
                                        onClick={handleToggleStore}
                                        disabled={togglingStore}
                                        className={`w-full h-6.5 px-2.5 rounded-lg text-[10.5px] font-semibold border flex items-center justify-between transition-colors cursor-pointer ${
                                            isStoreOpen
                                                ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border-emerald-500/20 hover:bg-emerald-500/20'
                                                : 'bg-red-500/10 text-red-600 dark:text-red-400 border-red-500/20 hover:bg-red-500/20'
                                        }`}
                                        title="Clique para abrir ou pausar o recebimento de pedidos"
                                    >
                                        <span className="flex items-center gap-1.5">
                                            <span className={`w-1.5 h-1.5 rounded-full ${isStoreOpen ? 'bg-emerald-500 animate-pulse' : 'bg-red-500'}`} />
                                            {isStoreOpen ? 'Loja aberta' : 'Loja pausada'}
                                        </span>
                                        <span className="material-symbols-outlined text-[13px]">sync</span>
                                    </button>

                                    {/* Row 4: Two Compact Action Tiles */}
                                    <div className="grid grid-cols-2 gap-1.5">
                                        <a
                                            href={storeMenuPath}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="flex flex-col items-center justify-center py-1 px-1 rounded-lg border border-border-subtle bg-surface-card hover:bg-surface-hover text-[9.5px] font-semibold text-text-muted hover:text-white transition-colors text-center"
                                        >
                                            <span className="material-symbols-outlined text-[14px] text-purple-400">menu_book</span>
                                            <span className="leading-tight">Acessar cardápio</span>
                                        </a>
                                        <button
                                            type="button"
                                            onClick={() => setShowQrModal(true)}
                                            className="flex flex-col items-center justify-center py-1 px-1 rounded-lg border border-border-subtle bg-surface-card hover:bg-surface-hover text-[9.5px] font-semibold text-text-muted hover:text-white transition-colors text-center cursor-pointer"
                                        >
                                            <span className="material-symbols-outlined text-[14px] text-purple-400">qr_code_2</span>
                                            <span className="leading-tight">QR Code & Links</span>
                                        </button>
                                    </div>
                                </>
                            )}
                        </>
                    )}
                </div>

                {/* Day-to-Day Navigation List (Fits 100% without scrolling) */}
                <div className="flex-1 overflow-y-auto py-1.5 px-2 space-y-0.5 no-scrollbar">
                    {isSaasHqMode ? (
                        <>
                            <Link
                                href="/dashboard"
                                title={collapsed ? 'Dashboard Comercial HQ' : undefined}
                                className={navItemClass(url === '/dashboard')}
                            >
                                <span className="material-symbols-outlined text-[16px] text-purple-400 shrink-0">rocket_launch</span>
                                {!collapsed && <span className="truncate">Dashboard HQ</span>}
                            </Link>

                            <Link
                                href="/ai-agents/team"
                                title={collapsed ? 'Bia & 11 IAs SaaS' : undefined}
                                className={`flex items-center gap-2 px-2 h-7 rounded-lg text-[11.5px] font-semibold transition-all ${
                                    url.startsWith('/ai-agents/team')
                                        ? 'bg-purple-600 pf-keep-white text-white shadow-xs'
                                        : 'text-text-muted hover:bg-surface-hover hover:text-white'
                                }`}
                            >
                                <span className="material-symbols-outlined text-[16px] text-purple-400 shrink-0">auto_awesome</span>
                                {!collapsed && (
                                    <div className="flex items-center justify-between flex-1 min-w-0">
                                        <span className="truncate">Bia & 11 IAs SaaS</span>
                                        <span className="px-1.5 py-0.2 text-[8.5px] font-bold rounded bg-purple-500/20 text-purple-700 dark:text-purple-300">
                                            B2B
                                        </span>
                                    </div>
                                )}
                            </Link>

                            {renderGroupSection(
                                'attendance',
                                'forum',
                                'Central de Leads',
                                url.startsWith('/attendance') || url === '/ai-agents' || url.includes('tab=whatsapp') || url.includes('tab=social'),
                                [
                                    { href: '/ai-agents?tab=whatsapp', label: 'Inbox WhatsApp / IG / FB / TikTok', active: url.includes('tab=whatsapp') },
                                    { href: '/ai-agents?tab=social', label: 'Posts & Redes Sociais', active: url.includes('tab=social') },
                                    { href: '/attendance?tab=configuracoes', label: 'Configurações Maya B2B', active: url.startsWith('/attendance') && !url.includes('tab=conexoes') },
                                    { href: '/attendance?tab=conexoes', label: 'Conexões & Webhooks', active: url.includes('tab=conexoes') },
                                ]
                            )}

                            {renderGroupSection(
                                'marketing',
                                'campaign',
                                'Aquisição & Marketing',
                                url.startsWith('/marketing'),
                                [
                                    { href: '/marketing?tab=prospector', label: 'Busca Google Places', active: url.includes('tab=prospector') },
                                    { href: '/marketing?tab=broadcasts', label: 'Disparos WhatsApp Leads', active: url.includes('tab=broadcasts') || (url === '/marketing' && !url.includes('tab=')) },
                                    { href: '/marketing?tab=traffic&sub=resultados', label: 'Tráfego Pago (Meta Ads)', active: url.includes('tab=traffic') && !url.includes('sub=criar') },
                                    { href: '/marketing?tab=traffic&sub=criar', label: 'Criar Anúncio SaaS', active: url.includes('sub=criar') },
                                ]
                            )}

                            {renderGroupSection(
                                'admin',
                                'settings',
                                'Configurações HQ',
                                url.startsWith('/settings') || url.startsWith('/users'),
                                [
                                    { href: '/settings?tab=conexoes', label: 'Conexões & Integrações', active: url.includes('tab=conexoes') || url.includes('tab=integracoes') },
                                    { href: '/settings', label: 'Identidade do HQ', active: url === '/settings' || url.includes('tab=perfil') },
                                    { href: '/users', label: 'Acessos da Equipe HQ', active: url.startsWith('/users') },
                                ]
                            )}

                            <Link
                                href="/saas-admin"
                                title={collapsed ? 'Clientes & Planos SaaS' : undefined}
                                className={`flex items-center gap-2 px-2 h-7 rounded-lg text-[11.5px] font-bold transition-all border ${
                                    url.startsWith('/saas-admin')
                                        ? 'bg-purple-600 pf-keep-white text-white border-purple-500 shadow-xs'
                                        : 'bg-purple-500/10 text-purple-400 border-purple-500/25 hover:bg-purple-500/20'
                                }`}
                            >
                                <span className="material-symbols-outlined text-[16px] shrink-0">domain</span>
                                {!collapsed && (
                                    <div className="flex items-center justify-between flex-1 min-w-0">
                                        <span className="truncate">Clientes & Faturas</span>
                                        <span className="px-1 py-0.2 text-[8.5px] font-mono rounded bg-purple-500/25 text-purple-200">
                                            MRR
                                        </span>
                                    </div>
                                )}
                            </Link>

                            {demoTenants.length > 0 && (
                                <button
                                    type="button"
                                    onClick={() => handleImpersonateTenant(demoTenants[0].id)}
                                    title={collapsed ? `Demo: ${demoTenants[0].name}` : undefined}
                                    className="w-full flex items-center gap-2 px-2 h-7 rounded-lg text-[11.5px] font-bold border border-amber-500/30 bg-amber-500/15 hover:bg-amber-500/25 text-amber-700 dark:text-amber-300 transition-all cursor-pointer mt-1"
                                >
                                    <span className="material-symbols-outlined text-[16px] shrink-0">storefront</span>
                                    {!collapsed && <span className="truncate">Ver Demo Restaurante</span>}
                                </button>
                            )}
                        </>
                    ) : (
                        <>
                    {/* 1. Bia Gestora (#1 at the top) */}
                    <Link
                        href="/ai-agents/team"
                        title={collapsed ? 'Bia Gestora (11 IAs)' : undefined}
                        className={`flex items-center gap-2 px-2 h-7 rounded-lg text-[11.5px] font-semibold transition-all ${
                            url.startsWith('/ai-agents/team') || url === '/ai-agents'
                                ? 'bg-purple-600 pf-keep-white text-white shadow-xs'
                                : 'text-text-muted hover:bg-surface-hover hover:text-white'
                        }`}
                    >
                        <span className="material-symbols-outlined text-[16px] text-purple-400 shrink-0">
                            auto_awesome
                        </span>
                        {!collapsed && (
                            <div className="flex items-center justify-between flex-1 min-w-0">
                                <span className="truncate">Bia Gestora</span>
                                <span className="px-1.5 py-0.2 text-[8.5px] font-bold rounded bg-purple-500/20 text-purple-300">
                                    11 IAs
                                </span>
                            </div>
                        )}
                    </Link>

                    {/* 2. Gestor de pedidos (+ Sound Alert Toggle) */}
                    <div className="flex items-center justify-between rounded-lg hover:bg-surface-hover group pr-1">
                        <Link
                            href="/orders"
                            title={collapsed ? 'Gestor de pedidos' : undefined}
                            className={`flex-1 min-w-0 ${navItemClass(url.startsWith('/orders'))}`}
                        >
                            <span className="material-symbols-outlined text-[16px] shrink-0">receipt_long</span>
                            {!collapsed && <span className="truncate">Gestor de pedidos</span>}
                        </Link>
                        {!collapsed && (
                            <button
                                type="button"
                                onClick={handleToggleSound}
                                title={soundAlerts ? 'Alertas sonoros ativados' : 'Alertas sonoros silenciados'}
                                className={`p-0.5 rounded transition-colors cursor-pointer ${
                                    soundAlerts ? 'text-purple-400 hover:bg-purple-500/20' : 'text-text-muted hover:text-white'
                                }`}
                            >
                                <span className="material-symbols-outlined text-[14px]">
                                    {soundAlerts ? 'volume_up' : 'volume_off'}
                                </span>
                            </button>
                        )}
                    </div>

                    {/* 3. PDV / Balcão */}
                    <Link
                        href="/pos"
                        title={collapsed ? 'PDV / Balcão' : undefined}
                        className={navItemClass(url.startsWith('/pos'))}
                    >
                        <span className="material-symbols-outlined text-[16px] shrink-0">point_of_sale</span>
                        {!collapsed && <span className="truncate">PDV / Balcão</span>}
                    </Link>

                    {/* 4. Mapa de Salão */}
                    <Link
                        href="/floor"
                        title={collapsed ? 'Mapa de Salão' : undefined}
                        className={navItemClass(url.startsWith('/floor'))}
                    >
                        <span className="material-symbols-outlined text-[16px] shrink-0">table_restaurant</span>
                        {!collapsed && <span className="truncate">Mapa de Salão</span>}
                    </Link>

                    {/* 5. Caixa & Financeiro */}
                    {renderGroupSection(
                        'financial',
                        'account_balance_wallet',
                        'Caixa & Financeiro',
                        url.startsWith('/cash-register') || url.startsWith('/expenses'),
                        [
                            { href: '/cash-register', label: 'Caixa do Dia', active: url.startsWith('/cash-register') },
                            { href: '/expenses', label: 'Despesas', active: url.startsWith('/expenses') },
                        ]
                    )}

                    {/* 7. Editor de cardápio */}
                    {renderGroupSection(
                        'menuEditor',
                        'edit_note',
                        'Editor de cardápio',
                        url.startsWith('/products') || url === '/flavors' || url === '/sizes',
                        [
                            { href: '/products', label: 'Produtos & Categorias', active: url === '/products' || url.includes('tab=products') || url.includes('tab=categorias') },
                            { href: '/products?tab=complements', label: 'Complementos', active: url.includes('tab=complements') },
                            { href: '/products?tab=stock', label: 'Estoque do Cardápio', active: url.includes('tab=stock') },
                            { href: '/products?tab=ingredients', label: 'Insumos & NF-e (XML)', active: url.includes('tab=ingredients') },
                            { href: '/products?tab=consumption', label: 'Consumo Teórico', active: url.includes('tab=consumption') },
                            { href: '/flavors', label: 'Sabores de Pizza', active: url === '/flavors' },
                            { href: '/sizes', label: 'Tamanhos', active: url === '/sizes' },
                            { href: '/products/banners', label: 'Banners com IA', active: url.startsWith('/products/banners') },
                        ]
                    )}

                    {/* 8. Atendimento */}
                    {renderGroupSection(
                        'attendance',
                        'chat',
                        'Atendimento',
                        url.startsWith('/attendance') || (url.startsWith('/ai-agents') && url.includes('tab=whatsapp')),
                        [
                            { href: '/ai-agents?tab=whatsapp', label: 'Inbox WhatsApp (Chat)', active: url.startsWith('/ai-agents') && url.includes('tab=whatsapp') },
                            { href: '/attendance?tab=configuracoes', label: 'Configurações', active: url.startsWith('/attendance') && (url.includes('tab=configuracoes') || url === '/attendance') },
                            { href: '/attendance?tab=conexoes', label: 'Conexões', active: url.includes('tab=conexoes') },
                            { href: '/attendance?tab=informacoes', label: 'Informações', active: url.includes('tab=informacoes') },
                            { href: '/attendance?tab=recuperador', label: 'Recuperador', active: url.includes('tab=recuperador') },
                            { href: '/attendance?tab=contatos', label: 'Contatos (Opt-in)', active: url.includes('tab=contatos') },
                            { href: '/attendance?tab=automacoes', label: 'Automações & Pesquisa', active: url.includes('tab=automacoes') },
                            { href: '/attendance?tab=bloqueio', label: 'Lista de bloqueio', active: url.includes('tab=bloqueio') },
                            { href: '/attendance?tab=notificacoes', label: 'Notificações', active: url.includes('tab=notificacoes') },
                        ]
                    )}

                    {/* 9. Relatórios */}
                    {renderGroupSection(
                        'reports',
                        'analytics',
                        'Relatórios',
                        url.startsWith('/reports') || url === '/dashboard',
                        [
                            { href: '/dashboard', label: 'Visão Geral', active: url === '/dashboard' },
                            { href: '/reports?tab=vendas', label: 'Vendas & Lucro', active: url.includes('tab=vendas') || url === '/reports' },
                            { href: '/reports?tab=qualidade', label: 'Qualidade (1–5 ★)', active: url.includes('tab=qualidade') },
                            { href: '/reports?tab=cmv', label: 'CMV', active: url.includes('tab=cmv') },
                            { href: '/reports?tab=clientes', label: 'Clientes & CSV', active: url.includes('tab=clientes') },
                            { href: '/reports?tab=produtos', label: 'Produtos', active: url.includes('tab=produtos') },
                        ]
                    )}

                    {/* 10. Marketing & Cupons */}
                    {renderGroupSection(
                        'marketing',
                        'campaign',
                        'Marketing & Cupons',
                        url.startsWith('/marketing'),
                        [
                            { href: '/marketing?tab=coupons', label: 'Cupons de Desconto', active: url.includes('tab=coupons') },
                            { href: '/marketing?tab=broadcasts', label: 'Disparos WhatsApp', active: url.includes('tab=broadcasts') || url.includes('tab=disparos') || (url === '/marketing' && !url.includes('tab=')) },
                            { href: '/marketing?tab=loyalty', label: 'Fidelidade & Cashback', active: url.includes('tab=loyalty') },
                            { href: '/marketing?tab=traffic&sub=resultados', label: 'Tráfego Pago (Meta)', active: url.includes('tab=traffic') && !url.includes('sub=criar') },
                            { href: '/marketing?tab=traffic&sub=criar', label: 'Criar Anúncio', active: url.includes('sub=criar') },
                        ]
                    )}

                    {/* 11. Administrar loja */}
                    {renderGroupSection(
                        'admin',
                        'settings',
                        'Administrar loja',
                        url.startsWith('/settings') || url === '/neighborhoods' || url.startsWith('/users') || url.startsWith('/couriers'),
                        [
                            { href: '/settings?tab=conexoes', label: 'Conexões & Integrações', active: url.includes('tab=conexoes') || url.includes('tab=integracoes') },
                            { href: '/settings', label: 'Perfil & Horários', active: url === '/settings' || url.includes('tab=perfil') },
                            { href: '/neighborhoods', label: 'Bairros e Taxas', active: url.startsWith('/neighborhoods') },
                            { href: '/settings?tab=impressoras', label: 'Impressoras Térmicas', active: url.includes('tab=impressoras') || url.includes('tab=printers') },
                            { href: '/couriers', label: 'Motoboys', active: url.startsWith('/couriers') },
                            ...(isAdmin ? [{ href: '/users', label: 'Logins & Equipe', active: url.startsWith('/users') }] : []),
                        ]
                    )}

                    {/* 12. Clientes SaaS (Exclusivo Super Admin) */}
                    {isSuperAdmin && (
                        <Link
                            href="/saas-admin"
                            title={collapsed ? 'Clientes SaaS (Mensal)' : undefined}
                            className={`flex items-center gap-2 px-2 h-7 rounded-lg text-[11.5px] font-bold transition-all border ${
                                url.startsWith('/saas-admin')
                                    ? 'bg-purple-600 pf-keep-white text-white border-purple-500 shadow-xs'
                                    : 'bg-purple-500/10 text-purple-400 border-purple-500/25 hover:bg-purple-500/20'
                            }`}
                        >
                            <span className="material-symbols-outlined text-[16px] shrink-0">domain</span>
                            {!collapsed && (
                                <div className="flex items-center justify-between flex-1 min-w-0">
                                    <span className="truncate">Clientes SaaS</span>
                                    <span className="px-1 py-0.2 text-[8.5px] font-mono rounded bg-purple-500/25 text-purple-200">
                                        MASTER
                                    </span>
                                </div>
                            )}
                        </Link>
                    )}
                        </>
                    )}
                </div>

                {/* Compact Footer (~96px — Mirrors Brendi Reference + Profile/Logout + Pixirica) */}
                <div className="p-2 border-t border-border-subtle space-y-1.5 shrink-0">
                    {!collapsed ? (
                        <>
                            <button
                                type="button"
                                onClick={() => setShowReferralModal(true)}
                                className="w-full h-7.5 bg-emerald-600 hover:bg-emerald-500 pf-keep-white text-white font-bold px-2.5 rounded-lg flex items-center justify-center gap-1.5 text-[11px] shadow-xs transition-all cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[14px]">emoji_events</span>
                                <span>Indique e ganhe</span>
                            </button>

                            <div className="flex items-center gap-1">
                                <button
                                    type="button"
                                    onClick={() => setShowSupportModal(true)}
                                    className="flex-1 h-7 border border-purple-500/30 bg-surface-card hover:bg-surface-hover text-purple-400 hover:text-purple-300 px-2 rounded-lg flex items-center justify-center gap-1 text-[11px] font-semibold transition-colors cursor-pointer"
                                >
                                    <span className="material-symbols-outlined text-[14px]">help</span>
                                    <span>Suporte</span>
                                </button>

                                <Link
                                    href="/settings"
                                    title={props.auth?.user?.name || t('layout.defaultAdmin')}
                                    className="w-7 h-7 rounded-lg border border-border-subtle bg-surface-card hover:bg-surface-hover flex items-center justify-center text-[10px] font-bold text-purple-400 shrink-0"
                                >
                                    {props.auth?.user?.name ? props.auth.user.name.substring(0, 2).toUpperCase() : 'AD'}
                                </Link>

                                <Link
                                    href="/logout"
                                    method="post"
                                    as="button"
                                    title={t('layout.logoutTitle')}
                                    className="w-7 h-7 rounded-lg border border-border-subtle bg-surface-card hover:bg-red-500/15 text-text-muted hover:text-red-500 flex items-center justify-center shrink-0 cursor-pointer"
                                >
                                    <span className="material-symbols-outlined text-[15px]">logout</span>
                                </Link>
                            </div>

                            <p className="text-[9px] text-text-muted text-center leading-none pt-0.5">
                                Desenvolvido por <span className="font-semibold text-white">Pixirica Tecnologias</span>
                            </p>
                        </>
                    ) : (
                        <div className="flex flex-col items-center gap-1.5">
                            <ThemeToggle compact />
                            <button
                                type="button"
                                onClick={() => setShowSupportModal(true)}
                                title="Suporte"
                                className="w-7 h-7 rounded-lg border border-border-subtle bg-surface-card flex items-center justify-center text-purple-400 cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[15px]">help</span>
                            </button>
                            <Link
                                href="/logout"
                                method="post"
                                as="button"
                                title={t('layout.logoutTitle')}
                                className="w-7 h-7 rounded-lg border border-border-subtle bg-surface-card hover:bg-red-500/15 text-text-muted hover:text-red-500 flex items-center justify-center cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[15px]">logout</span>
                            </Link>
                        </div>
                    )}
                </div>
            </nav>

            {/* Main Content Area */}
            <main className="flex-1 flex flex-col h-full min-w-0 bg-background-dark relative">
                {globalFlash && (
                    <div
                        role="status"
                        aria-live="polite"
                        className={`fixed top-4 right-4 z-[999] max-w-md px-4 py-3 rounded-xl shadow-2xl border text-xs font-bold flex items-center gap-2.5 backdrop-blur-md ${
                            globalFlash.type === 'error'
                                ? 'bg-red-600/95 border-red-400/50 text-white'
                                : 'bg-emerald-600/95 border-emerald-400/50 text-white'
                        }`}
                    >
                        <span className="material-symbols-outlined text-[18px] shrink-0">
                            {globalFlash.type === 'error' ? 'error' : 'check_circle'}
                        </span>
                        <span className="flex-1 leading-snug">{globalFlash.text}</span>
                        <button
                            type="button"
                            onClick={() => setGlobalFlash(null)}
                            className="text-white/80 hover:text-white cursor-pointer shrink-0"
                            aria-label="Fechar aviso"
                        >
                            <span className="material-symbols-outlined text-[16px]">close</span>
                        </button>
                    </div>
                )}
                {props.impersonatingTenant && (
                    <div className="px-4 py-1.5 bg-purple-600/20 border-b border-purple-500/40 text-purple-200 text-xs font-semibold flex items-center justify-between gap-2 shrink-0">
                        <div className="flex items-center gap-2 min-w-0">
                            <span className="material-symbols-outlined text-[16px] text-purple-400 shrink-0">support_agent</span>
                            <span className="truncate">
                                Modo Suporte Ativo: <strong className="text-white">{props.impersonatingTenant.name}</strong>{' '}
                                <span className="font-mono text-purple-300">(/{props.impersonatingTenant.slug})</span>
                            </span>
                        </div>
                        <button
                            type="button"
                            onClick={() => router.post('/saas-admin/stop-impersonation', { redirect_to: '/dashboard' })}
                            className="px-2.5 py-1 rounded-md bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-[11px] font-bold shrink-0 cursor-pointer"
                        >
                            Voltar ao Pedido Feito HQ
                        </button>
                    </div>
                )}

                {topBar ? (
                    topBar
                ) : isSaasHqMode ? (
                    <div className="h-12 px-5 border-b border-border-subtle bg-surface flex items-center justify-between gap-3 shrink-0 overflow-hidden">
                        <div className="flex items-center gap-2 overflow-x-auto overflow-y-hidden no-scrollbar shrink min-w-0 py-1">
                            <Link
                                href="/dashboard"
                                className={`h-7 px-2.5 rounded-md text-xs font-medium inline-flex items-center gap-1.5 transition-colors whitespace-nowrap ${
                                    url === '/dashboard' ? 'bg-purple-500/15 text-purple-400 font-semibold' : 'text-text-muted hover:bg-surface-hover hover:text-white'
                                }`}
                            >
                                <span className="material-symbols-outlined text-[15px]">rocket_launch</span>
                                Dashboard HQ
                            </Link>
                            <Link
                                href="/marketing?tab=prospector"
                                className={`h-7 px-2.5 rounded-md text-xs font-medium inline-flex items-center gap-1.5 transition-colors whitespace-nowrap ${
                                    url.includes('tab=prospector') ? 'bg-purple-500/15 text-purple-400 font-semibold' : 'text-text-muted hover:bg-surface-hover hover:text-white'
                                }`}
                            >
                                <span className="material-symbols-outlined text-[15px]">travel_explore</span>
                                Buscar Restaurantes
                            </Link>
                            <Link
                                href="/ai-agents?tab=whatsapp"
                                className={`h-7 px-2.5 rounded-md text-xs font-medium inline-flex items-center gap-1.5 transition-colors whitespace-nowrap ${
                                    url.startsWith('/ai-agents') && !url.startsWith('/ai-agents/team') ? 'bg-purple-500/15 text-purple-400 font-semibold' : 'text-text-muted hover:bg-surface-hover hover:text-white'
                                }`}
                            >
                                <span className="material-symbols-outlined text-[15px]">forum</span>
                                Leads & Posts
                            </Link>
                            <Link
                                href="/ai-agents/team"
                                className={`h-7 px-2.5 rounded-md text-xs font-medium inline-flex items-center gap-1.5 transition-colors whitespace-nowrap ${
                                    url.startsWith('/ai-agents/team') ? 'bg-purple-500/15 text-purple-400 font-semibold' : 'text-text-muted hover:bg-surface-hover hover:text-white'
                                }`}
                            >
                                <span className="material-symbols-outlined text-[15px]">auto_awesome</span>
                                11 IAs SaaS
                            </Link>
                            <Link
                                href="/saas-admin"
                                className={`h-7 px-2.5 rounded-md text-xs font-medium inline-flex items-center gap-1.5 transition-colors whitespace-nowrap ${
                                    url.startsWith('/saas-admin') ? 'bg-purple-500/15 text-purple-400 font-semibold' : 'text-text-muted hover:bg-surface-hover hover:text-white'
                                }`}
                            >
                                <span className="material-symbols-outlined text-[15px]">domain</span>
                                Clientes & MRR
                            </Link>
                        </div>

                        <div className="flex items-center gap-2 shrink-0">
                            {demoTenants.length > 0 && (
                                <button
                                    type="button"
                                    onClick={() => handleImpersonateTenant(demoTenants[0].id)}
                                    className="h-7 px-2.5 rounded-md bg-amber-500/15 hover:bg-amber-500/25 border border-amber-500/30 text-amber-700 dark:text-amber-300 text-xs font-bold inline-flex items-center gap-1 transition-colors cursor-pointer"
                                >
                                    <span className="material-symbols-outlined text-[14px]">storefront</span>
                                    Demo Restaurante
                                </button>
                            )}
                            <Link
                                href="/settings?tab=integracoes"
                                className="h-7 px-3 rounded-md bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold inline-flex items-center gap-1 shadow-sm transition-colors"
                            >
                                <span className="material-symbols-outlined text-[14px]">settings</span>
                                Integrações HQ
                            </Link>
                        </div>
                    </div>
                ) : (
                    <div
                        onClickCapture={(e) => {
                            if (e.target.closest('a[href]')) {
                                setActiveMasterPanelKey(null);
                            }
                        }}
                        className="h-12 px-5 border-b border-border-subtle bg-surface flex items-center justify-between gap-3 shrink-0 overflow-hidden"
                    >
                        <div className="flex items-center gap-2 overflow-x-auto overflow-y-hidden no-scrollbar shrink min-w-0 py-1">
                            <Link
                                href="/dashboard"
                                className={`h-7 px-2.5 rounded-md text-xs font-medium inline-flex items-center gap-1.5 transition-colors whitespace-nowrap ${
                                    url === '/dashboard' ? 'bg-purple-500/15 text-purple-400 font-semibold' : 'text-text-muted hover:bg-surface-hover hover:text-white'
                                }`}
                            >
                                <span className="material-symbols-outlined text-[15px]">dashboard</span>
                                Visão Geral
                            </Link>
                            <Link
                                href="/orders"
                                className={`h-7 px-2.5 rounded-md text-xs font-medium inline-flex items-center gap-1.5 transition-colors whitespace-nowrap ${
                                    url.startsWith('/orders') || url.startsWith('/kds') ? 'bg-purple-500/15 text-purple-400 font-semibold' : 'text-text-muted hover:bg-surface-hover hover:text-white'
                                }`}
                            >
                                <span className="material-symbols-outlined text-[15px]">view_kanban</span>
                                Gestor & Cozinha
                            </Link>
                            <Link
                                href="/pos"
                                className="h-7 px-2.5 rounded-md text-xs font-medium inline-flex items-center gap-1.5 text-text-muted hover:bg-surface-hover hover:text-white transition-colors whitespace-nowrap"
                            >
                                <span className="material-symbols-outlined text-[15px]">point_of_sale</span>
                                PDV
                            </Link>
                            <Link
                                href="/floor"
                                className={`h-7 px-2.5 rounded-md text-xs font-medium inline-flex items-center gap-1.5 transition-colors whitespace-nowrap ${
                                    url.startsWith('/floor') ? 'bg-purple-500/15 text-purple-400 font-semibold' : 'text-text-muted hover:bg-surface-hover hover:text-white'
                                }`}
                            >
                                <span className="material-symbols-outlined text-[15px]">table_restaurant</span>
                                Salão
                            </Link>
                            <Link
                                href="/"
                                className="h-7 px-2.5 rounded-md text-xs font-medium inline-flex items-center gap-1.5 text-text-muted hover:bg-surface-hover hover:text-white transition-colors whitespace-nowrap"
                            >
                                <span className="material-symbols-outlined text-[15px]">language</span>
                                Landing Page
                            </Link>
                        </div>

                        <div className="flex items-center gap-2 shrink-0">
                            <button
                                type="button"
                                onClick={handleTogglePreorder}
                                disabled={togglingPreorder}
                                className={`h-7 px-2.5 rounded-md text-xs font-semibold inline-flex items-center gap-1 border transition-colors cursor-pointer ${
                                    isPreorderEnabled
                                        ? 'bg-purple-600/15 text-purple-700 dark:bg-purple-500/20 dark:text-purple-300 border-purple-500/45 shadow-xs'
                                        : 'bg-surface hover:bg-surface-hover text-text-muted border-border-subtle opacity-80'
                                }`}
                                title="Permite que a Maya receba pré-reservas identificadas quando a loja estiver fechada"
                            >
                                <span className={`material-symbols-outlined text-[14px] ${isPreorderEnabled ? 'text-purple-600 dark:text-purple-300' : 'text-text-muted'}`}>event_available</span>
                                {isPreorderEnabled ? 'Pré-reserva ativa' : 'Pré-reserva'}
                            </button>

                            <button
                                type="button"
                                onClick={handleToggleHighDemand}
                                disabled={togglingDemand}
                                className={`h-7 px-2.5 rounded-md text-xs font-semibold inline-flex items-center gap-1 border transition-colors cursor-pointer ${
                                    isHighDemand
                                        ? 'bg-amber-500/15 text-amber-400 border-amber-500/30'
                                        : 'bg-surface hover:bg-surface-hover text-text-muted border-border-subtle'
                                }`}
                                title="Altera o tempo estimado exibido para os clientes no cardápio"
                            >
                                <span className="material-symbols-outlined text-[14px]">local_fire_department</span>
                                {isHighDemand ? 'Alta demanda ativa (+20m)' : 'Alta demanda'}
                            </button>

                            <Link
                                href="/pos"
                                className="h-7 px-3 rounded-md bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold inline-flex items-center gap-1 shadow-sm transition-colors"
                            >
                                <span className="material-symbols-outlined text-[14px]">add</span>
                                Novo pedido
                            </Link>
                        </div>
                    </div>
                )}

                {/* Grace Period Subscription Alert */}
                {props.subscriptionAlert && (
                    <div className="px-4 py-2 bg-amber-500/15 border-b border-amber-500/30 text-amber-500 text-xs font-semibold flex items-center justify-between gap-2 shrink-0">
                        <div className="flex items-center gap-2 min-w-0">
                            <span className="material-symbols-outlined text-[16px] shrink-0">warning</span>
                            <span className="truncate">{props.subscriptionAlert.message}</span>
                        </div>
                        <button
                            type="button"
                            onClick={() => setShowSupportModal(true)}
                            className="px-2.5 py-1 rounded-md bg-amber-500 pf-keep-white text-white text-[11px] font-bold shrink-0 cursor-pointer"
                        >
                            Regularizar
                        </button>
                    </div>
                )}

                {/* Page View Slot */}
                <div className="flex-1 flex flex-col min-h-0 overflow-y-auto min-w-0 bg-background-dark">
                    {activeMasterPanelKey && masterSectionsMapRef.current[activeMasterPanelKey] ? (
                        <NavMasterPanel
                            section={masterSectionsMapRef.current[activeMasterPanelKey]}
                            isHqMode={isSaasHqMode}
                            preview={masterPreviewCache[activeMasterPanelKey] || null}
                            loading={loadingMasterKey === activeMasterPanelKey}
                            onClose={() => setActiveMasterPanelKey(null)}
                        />
                    ) : (
                        children
                    )}
                </div>
            </main>

            {/* QR Code & Links Modal */}
            {showQrModal && (
                <div
                    className="fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4"
                    onClick={(e) => {
                        if (e.target === e.currentTarget) setShowQrModal(false);
                    }}
                >
                    <div className="bg-surface-card border border-border-subtle rounded-2xl max-w-sm w-full p-5 shadow-2xl space-y-4">
                        <div className="flex items-center justify-between">
                            <h3 className="font-bold text-white text-sm flex items-center gap-2">
                                <span className="material-symbols-outlined text-purple-400 text-lg">qr_code_2</span>
                                QR Code & Links do Cardápio
                            </h3>
                            <button
                                type="button"
                                onClick={() => setShowQrModal(false)}
                                className="text-text-muted hover:text-white cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-sm">close</span>
                            </button>
                        </div>

                        <div className="flex flex-col items-center justify-center p-4 bg-surface rounded-xl border border-border-subtle">
                            <img
                                src={`https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=${encodeURIComponent(menuUrl)}`}
                                alt="QR Code do Cardápio Digital Pedido Feito"
                                className="w-40 h-40 bg-white p-2 rounded-lg shadow-sm"
                            />
                            <p className="text-white text-xs font-bold mt-2 text-center">
                                {storeSetting.store_name || 'Pedido Feito'}
                            </p>
                        </div>

                        <div className="space-y-1.5">
                            <label className="text-[11px] font-semibold text-text-muted">Link direto do Cardápio</label>
                            <div className="flex items-center gap-1.5">
                                <input
                                    type="text"
                                    readOnly
                                    value={menuUrl}
                                    className="flex-1 bg-surface border border-border-subtle rounded-lg px-2.5 py-1.5 text-xs text-white select-all font-mono"
                                />
                                <button
                                    type="button"
                                    onClick={() => navigator.clipboard?.writeText(menuUrl)}
                                    className="h-8 px-3 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-semibold cursor-pointer shrink-0"
                                >
                                    Copiar
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {/* Indique e Ganhe Modal */}
            {showReferralModal && (
                <div
                    className="fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4"
                    onClick={(e) => {
                        if (e.target === e.currentTarget) setShowReferralModal(false);
                    }}
                >
                    <div className="bg-surface-card border border-border-subtle rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
                        <div className="flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <div className="w-9 h-9 rounded-xl bg-emerald-500/20 text-emerald-500 flex items-center justify-center">
                                    <span className="material-symbols-outlined text-[20px]">redeem</span>
                                </div>
                                <div>
                                    <h3 className="font-bold text-white text-base">Indique e Ganhe</h3>
                                    <p className="text-xs text-text-muted">Ganhe R$ 100 de desconto na sua mensalidade</p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setShowReferralModal(false)}
                                className="text-text-muted hover:text-white cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-sm">close</span>
                            </button>
                        </div>

                        <div className="bg-surface border border-border-subtle rounded-xl p-4 space-y-2 text-xs">
                            <p className="text-white font-medium">Como funciona:</p>
                            <ul className="space-y-1.5 text-text-muted list-disc list-inside">
                                <li>Envie seu link de indicação para donos de restaurantes ou delivery.</li>
                                <li>Seu amigo ganha <strong className="text-emerald-500">15 dias grátis + 20% off</strong> na 1ª mensalidade.</li>
                                <li>Você recebe <strong className="text-emerald-500">R$ 100,00 de crédito</strong> a cada indicação confirmada.</li>
                            </ul>
                        </div>

                        <div className="grid grid-cols-3 gap-2 text-center">
                            <div className="bg-surface border border-border-subtle rounded-xl p-2.5">
                                <p className="text-[10px] text-text-muted uppercase font-bold">Indicados</p>
                                <p className="text-base font-black text-white font-mono">{referralStats.leads_count ?? 0}</p>
                            </div>
                            <div className="bg-surface border border-border-subtle rounded-xl p-2.5">
                                <p className="text-[10px] text-text-muted uppercase font-bold">Convertidos</p>
                                <p className="text-base font-black text-emerald-500 font-mono">{referralStats.converted_count ?? 0}</p>
                            </div>
                            <div className="bg-surface border border-border-subtle rounded-xl p-2.5">
                                <p className="text-[10px] text-text-muted uppercase font-bold">Crédito</p>
                                <p className="text-base font-black text-emerald-500 font-mono">R$ {referralStats.credits_earned ?? 0}</p>
                            </div>
                        </div>

                        <div className="flex items-center gap-2">
                            <input
                                type="text"
                                readOnly
                                value={referralUrl}
                                className="flex-1 bg-surface border border-border-subtle rounded-lg px-3 py-2 text-xs text-white select-all font-mono"
                            />
                            <button
                                type="button"
                                onClick={() => navigator.clipboard?.writeText(referralUrl)}
                                className="px-3.5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 pf-keep-white text-white text-xs font-bold cursor-pointer shrink-0"
                            >
                                Copiar
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* Suporte Especialista Samuel Modal */}
            {showSupportModal && (
                <div
                    className="fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4"
                    onClick={(e) => {
                        if (e.target === e.currentTarget) setShowSupportModal(false);
                    }}
                >
                    <div className="bg-surface-card border border-border-subtle rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
                        <div className="flex items-center justify-between">
                            <div className="flex items-center gap-2.5">
                                <AgentAvatar agentId="samuel" name="Samuel" size="sm" />
                                <div>
                                    <h3 className="font-bold text-white text-sm">Samuel · Suporte Especialista 24h</h3>
                                    <p className="text-xs text-text-muted">Dúvidas do painel, impressoras e cardápio a qualquer hora</p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setShowSupportModal(false)}
                                className="text-text-muted hover:text-white cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-sm">close</span>
                            </button>
                        </div>

                        <div className="p-3.5 rounded-xl bg-surface border border-border-subtle text-xs text-text-muted space-y-2">
                            <p className="text-white">
                                Olá! Sou o <strong>Samuel</strong>, seu assistente de suporte técnico. Como posso ajudar hoje?
                            </p>
                            <div className="grid grid-cols-1 gap-1.5 pt-1">
                                <Link
                                    href="/ai-agents/team"
                                    className="p-2 rounded-lg bg-purple-500/15 hover:bg-purple-500/25 text-purple-400 font-semibold text-[11.5px] flex items-center justify-between"
                                    onClick={() => setShowSupportModal(false)}
                                >
                                    <span>Conversar comigo no Time de IAs ›</span>
                                    <span className="material-symbols-outlined text-[14px]">arrow_forward</span>
                                </Link>
                                <a
                                    href={supportWhatsappHref}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="p-2 rounded-lg bg-emerald-500/15 hover:bg-emerald-500/25 text-emerald-500 font-semibold text-[11.5px] flex items-center justify-between"
                                >
                                    <span>Falar com suporte humano via WhatsApp ›</span>
                                    <span className="material-symbols-outlined text-[14px]">open_in_new</span>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}

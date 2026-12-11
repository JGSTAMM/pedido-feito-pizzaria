import { useCallback, useEffect, useRef, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import useI18n from '@/hooks/useI18n';
import useTheme from '@/hooks/useTheme';

const PULL_THRESHOLD = 56;
const MAX_PULL_DISTANCE = 84;
const AUTO_REFRESH_COOLDOWN_MS = 3000;
const MIN_REFRESH_DISPLAY_MS = 650;
const REFRESH_DONE_DISPLAY_MS = 600;

const navTabs = [
    { href: '/waiter', icon: 'table_restaurant', labelKey: 'nav.tables' },
    { href: '/waiter/counter', icon: 'storefront', labelKey: 'nav.counter' },
    { href: '/waiter/orders', icon: 'receipt_long', labelKey: 'nav.tabsOrders' },
    { href: '/waiter/profile', icon: 'person', labelKey: 'nav.profile' },
];

export default function MobileLayout({ children, activeTab = '/waiter', onScroll, refreshOnly }) {
    const { url, props } = usePage();
    const { t } = useI18n();
    useTheme();

    const [flashToast, setFlashToast] = useState(null);

    useEffect(() => {
        if (props?.flash?.success) {
            setFlashToast({ type: 'success', text: props.flash.success });
        } else if (props?.flash?.error) {
            setFlashToast({ type: 'error', text: props.flash.error });
        }
    }, [props?.flash?.success, props?.flash?.error]);

    useEffect(() => {
        if (!flashToast) return undefined;
        const timer = setTimeout(() => setFlashToast(null), 4000);
        return () => clearTimeout(timer);
    }, [flashToast]);

    const mainRef = useRef(null);
    const pullStartYRef = useRef(null);
    const pullDistanceRef = useRef(0);
    const isRefreshingRef = useRef(false);
    const lastAutoRefreshRef = useRef(0);
    const safetyTimerRef = useRef(null);
    const minHoldTimerRef = useRef(null);
    const doneTimerRef = useRef(null);

    const [pullDistance, setPullDistance] = useState(0);
    const [refreshStatus, setRefreshStatus] = useState('idle');

    useEffect(() => {
        const manifestLink = document.querySelector('link[rel="manifest"]');
        if (manifestLink) {
            manifestLink.setAttribute('href', '/manifest-waiter.webmanifest?v=1');
        }
    }, []);

    const clearRefreshTimers = useCallback(() => {
        if (safetyTimerRef.current) {
            clearTimeout(safetyTimerRef.current);
            safetyTimerRef.current = null;
        }
        if (minHoldTimerRef.current) {
            clearTimeout(minHoldTimerRef.current);
            minHoldTimerRef.current = null;
        }
        if (doneTimerRef.current) {
            clearTimeout(doneTimerRef.current);
            doneTimerRef.current = null;
        }
    }, []);

    useEffect(() => clearRefreshTimers, [clearRefreshTimers]);

    const triggerRefresh = useCallback((isAuto = false) => {
        if (isRefreshingRef.current) return;

        const now = Date.now();
        if (isAuto && now - lastAutoRefreshRef.current < AUTO_REFRESH_COOLDOWN_MS) {
            return;
        }
        lastAutoRefreshRef.current = now;

        if (isAuto) {
            const reloadOptions = {
                preserveState: true,
                preserveScroll: true,
            };
            if (Array.isArray(refreshOnly) && refreshOnly.length > 0) {
                reloadOptions.only = refreshOnly;
            }
            router.reload(reloadOptions);
            return;
        }

        clearRefreshTimers();
        const startedAt = Date.now();
        let finalized = false;

        const collapsePullBar = () => {
            clearRefreshTimers();
            isRefreshingRef.current = false;
            setRefreshStatus('idle');
            pullDistanceRef.current = 0;
            setPullDistance(0);
        };

        const showDoneThenCollapse = () => {
            if (finalized) return;
            finalized = true;
            const elapsed = Date.now() - startedAt;
            const waitMinHold = Math.max(0, MIN_REFRESH_DISPLAY_MS - elapsed);

            minHoldTimerRef.current = setTimeout(() => {
                setRefreshStatus('done');
                doneTimerRef.current = setTimeout(collapsePullBar, REFRESH_DONE_DISPLAY_MS);
            }, waitMinHold);
        };

        isRefreshingRef.current = true;
        setRefreshStatus('refreshing');
        pullDistanceRef.current = 56;
        setPullDistance(56);
        safetyTimerRef.current = setTimeout(collapsePullBar, 6000);

        const reloadOptions = {
            preserveState: true,
            preserveScroll: true,
            onFinish: showDoneThenCollapse,
        };
        if (Array.isArray(refreshOnly) && refreshOnly.length > 0) {
            reloadOptions.only = refreshOnly;
        }

        router.reload(reloadOptions);
    }, [clearRefreshTimers, Array.isArray(refreshOnly) ? refreshOnly.join(',') : '']); // eslint-disable-line react-hooks/exhaustive-deps

    useEffect(() => {
        const handleVisibility = () => {
            if (document.visibilityState === 'visible') {
                triggerRefresh(true);
            }
        };
        const handleFocus = () => {
            triggerRefresh(true);
        };

        document.addEventListener('visibilitychange', handleVisibility);
        window.addEventListener('focus', handleFocus);
        return () => {
            document.removeEventListener('visibilitychange', handleVisibility);
            window.removeEventListener('focus', handleFocus);
        };
    }, [triggerRefresh]);

    const handleTouchStart = (e) => {
        if (isRefreshingRef.current || e.touches.length !== 1) return;
        const scrollTop = mainRef.current?.scrollTop ?? 0;
        if (scrollTop <= 0) {
            pullStartYRef.current = e.touches[0].clientY;
        } else {
            pullStartYRef.current = null;
        }
    };

    const handleTouchMove = (e) => {
        if (pullStartYRef.current === null || isRefreshingRef.current || e.touches.length !== 1) return;

        const scrollTop = mainRef.current?.scrollTop ?? 0;
        if (scrollTop > 0) {
            pullStartYRef.current = null;
            pullDistanceRef.current = 0;
            setPullDistance(0);
            return;
        }

        const dy = e.touches[0].clientY - pullStartYRef.current;
        if (dy > 6) {
            const damped = Math.min(MAX_PULL_DISTANCE, Math.round(dy * 0.45));
            pullDistanceRef.current = damped;
            setPullDistance(damped);
        } else if (dy < 0) {
            pullStartYRef.current = null;
            pullDistanceRef.current = 0;
            setPullDistance(0);
        }
    };

    const handleTouchEnd = () => {
        if (pullStartYRef.current === null) return;
        pullStartYRef.current = null;

        if (pullDistanceRef.current >= PULL_THRESHOLD && !isRefreshingRef.current) {
            triggerRefresh(false);
        } else {
            pullDistanceRef.current = 0;
            setPullDistance(0);
        }
    };

    const isActive = (href) => {
        if (href === '/waiter') return url === '/waiter';
        return url.startsWith(href);
    };

    const readyToRefresh = pullDistance >= PULL_THRESHOLD;
    const isBusyOrDone = refreshStatus !== 'idle';
    const showPullBar = isBusyOrDone || pullDistance > 0;

    return (
        <div className="pf-app-shell bg-background-dark text-white h-[100dvh] flex flex-col overflow-hidden selection:bg-primary selection:text-white">
            {flashToast && (
                <div
                    role="status"
                    className={`fixed top-3 left-3 right-3 z-[10050] px-4 py-3 rounded-2xl border shadow-2xl flex items-center justify-between gap-2 text-xs font-bold ${
                        flashToast.type === 'success'
                            ? 'bg-emerald-950/95 border-emerald-500/40 text-emerald-200'
                            : 'bg-red-950/95 border-red-500/40 text-red-200'
                    }`}
                >
                    <div className="flex items-center gap-2 min-w-0">
                        <span className="material-symbols-outlined text-[18px] shrink-0">
                            {flashToast.type === 'success' ? 'check_circle' : 'error'}
                        </span>
                        <span className="truncate">{flashToast.text}</span>
                    </div>
                    <button
                        type="button"
                        onClick={() => setFlashToast(null)}
                        aria-label="Fechar aviso"
                        className="shrink-0 opacity-80 hover:opacity-100"
                    >
                        <span className="material-symbols-outlined text-[16px]">close</span>
                    </button>
                </div>
            )}
            {/* Main Content — scrollable with Pull-to-Refresh */}
            <main
                ref={mainRef}
                data-testid="waiter-pull-container"
                className="flex-1 overflow-y-auto overflow-x-hidden overscroll-y-contain"
                onScroll={onScroll}
                onTouchStart={handleTouchStart}
                onTouchMove={handleTouchMove}
                onTouchEnd={handleTouchEnd}
                onTouchCancel={handleTouchEnd}
            >
                <div
                    aria-live="polite"
                    data-testid="pull-refresh-indicator"
                    style={{ height: showPullBar ? `${pullDistance}px` : '0px' }}
                    className={`flex items-center justify-center overflow-hidden transition-[height,opacity] duration-200 ${
                        showPullBar ? 'opacity-100' : 'opacity-0'
                    }`}
                >
                    {refreshStatus === 'done' ? (
                        <div className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full bg-emerald-500/15 border border-emerald-500/30 text-emerald-700 dark:text-emerald-400 text-xs font-bold">
                            <span className="material-symbols-outlined text-[16px]">check_circle</span>
                            <span>Atualizado!</span>
                        </div>
                    ) : refreshStatus === 'refreshing' ? (
                        <div className="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-primary/15 border border-primary/25 text-primary text-xs font-bold">
                            <span className="size-3.5 border-2 border-primary/30 border-t-primary rounded-full animate-spin" />
                            <span>Atualizando...</span>
                        </div>
                    ) : (
                        <div className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full bg-surface border border-border-subtle text-primary text-xs font-bold shadow-xs">
                            <span
                                className={`material-symbols-outlined text-[16px] transition-transform duration-150 ${
                                    readyToRefresh ? 'rotate-180' : ''
                                }`}
                            >
                                arrow_downward
                            </span>
                            <span>{readyToRefresh ? 'Solte para atualizar' : 'Puxe para atualizar'}</span>
                        </div>
                    )}
                </div>
                {children}
            </main>

            {/* ─── Bottom Navigation Bar ─── */}
            <nav className="flex-shrink-0 bg-surface/95 dark:bg-[#111118]/95 backdrop-blur-xl border-t border-border-subtle"
                style={{ paddingBottom: 'max(env(safe-area-inset-bottom, 0px), 8px)' }}>
                <div className="flex items-stretch justify-around h-16">
                    {navTabs.map((tab) => {
                        const active = isActive(tab.href);
                        return (
                            <Link
                                key={tab.href}
                                href={tab.href}
                                className={`flex flex-col items-center justify-center flex-1 gap-0.5 transition-all duration-200 relative ${active ? 'text-primary' : 'text-text-muted active:text-white'
                                    }`}
                            >
                                {/* Active Indicator */}
                                {active && (
                                    <div className="absolute top-0 left-1/2 -translate-x-1/2 w-12 h-1 bg-primary rounded-b-full shadow-[0_0_12px_rgba(139,92,246,0.6)]" />
                                )}

                                <span className={`material-symbols-outlined transition-all duration-200 ${active ? 'text-[28px] scale-110' : 'text-[24px]'
                                    }`}>
                                    {tab.icon}
                                </span>
                                <span className={`text-[10px] font-bold tracking-wide uppercase transition-all ${active ? 'text-primary' : 'text-text-muted'
                                    }`}>
                                    {t(tab.labelKey)}
                                </span>
                            </Link>
                        );
                    })}
                </div>
            </nav>
        </div>
    );
}

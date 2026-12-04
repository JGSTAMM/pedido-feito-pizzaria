import { useCallback, useEffect, useRef, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import useI18n from '@/hooks/useI18n';
import useTheme from '@/hooks/useTheme';

const PULL_THRESHOLD = 60;
const MAX_PULL_DISTANCE = 84;
const AUTO_REFRESH_COOLDOWN_MS = 3000;

const navTabs = [
    { href: '/waiter', icon: 'table_restaurant', labelKey: 'nav.tables' },
    { href: '/waiter/counter', icon: 'storefront', labelKey: 'nav.counter' },
    { href: '/waiter/orders', icon: 'receipt_long', labelKey: 'nav.tabsOrders' },
    { href: '/waiter/profile', icon: 'person', labelKey: 'nav.profile' },
];

export default function MobileLayout({ children, activeTab = '/waiter', onScroll, refreshOnly }) {
    const { url } = usePage();
    const { t } = useI18n();
    useTheme();

    const mainRef = useRef(null);
    const pullStartYRef = useRef(null);
    const pullDistanceRef = useRef(0);
    const isRefreshingRef = useRef(false);
    const lastAutoRefreshRef = useRef(0);
    const safetyTimerRef = useRef(null);

    const [pullDistance, setPullDistance] = useState(0);
    const [isRefreshing, setIsRefreshing] = useState(false);

    useEffect(() => {
        const manifestLink = document.querySelector('link[rel="manifest"]');
        if (manifestLink) {
            manifestLink.setAttribute('href', '/manifest-waiter.webmanifest?v=1');
        }
    }, []);

    useEffect(() => () => {
        if (safetyTimerRef.current) {
            clearTimeout(safetyTimerRef.current);
        }
    }, []);

    const triggerRefresh = useCallback((isAuto = false) => {
        if (isRefreshingRef.current) return;

        const now = Date.now();
        if (isAuto && now - lastAutoRefreshRef.current < AUTO_REFRESH_COOLDOWN_MS) {
            return;
        }
        lastAutoRefreshRef.current = now;

        const finishRefresh = () => {
            if (safetyTimerRef.current) {
                clearTimeout(safetyTimerRef.current);
                safetyTimerRef.current = null;
            }
            isRefreshingRef.current = false;
            setIsRefreshing(false);
            pullDistanceRef.current = 0;
            setPullDistance(0);
        };

        if (!isAuto) {
            isRefreshingRef.current = true;
            setIsRefreshing(true);
            pullDistanceRef.current = 52;
            setPullDistance(52);
            safetyTimerRef.current = setTimeout(finishRefresh, 6000);
        }

        const reloadOptions = {
            preserveState: true,
            preserveScroll: true,
            onFinish: finishRefresh,
        };
        if (Array.isArray(refreshOnly) && refreshOnly.length > 0) {
            reloadOptions.only = refreshOnly;
        }

        router.reload(reloadOptions);
    }, [Array.isArray(refreshOnly) ? refreshOnly.join(',') : '']); // eslint-disable-line react-hooks/exhaustive-deps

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
    const showPullBar = isRefreshing || pullDistance > 0;

    return (
        <div className="pf-app-shell bg-background-dark text-white h-[100dvh] flex flex-col overflow-hidden selection:bg-primary selection:text-white">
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
                    className={`flex items-center justify-center gap-2 overflow-hidden transition-[height,opacity] duration-150 text-xs font-bold text-primary ${
                        showPullBar ? 'opacity-100' : 'opacity-0'
                    }`}
                >
                    {isRefreshing ? (
                        <>
                            <span className="size-4 border-2 border-primary/30 border-t-primary rounded-full animate-spin" />
                            <span>Atualizando...</span>
                        </>
                    ) : (
                        <>
                            <span
                                className={`material-symbols-outlined text-[18px] transition-transform duration-150 ${
                                    readyToRefresh ? 'rotate-180' : ''
                                }`}
                            >
                                arrow_downward
                            </span>
                            <span>{readyToRefresh ? 'Solte para atualizar' : 'Puxe para atualizar'}</span>
                        </>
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

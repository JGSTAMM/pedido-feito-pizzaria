import { useEffect, useCallback, useRef } from 'react';
import { router, usePage } from '@inertiajs/react';
import { getEcho } from '@/echo';

/**
 * useOrderChannel — subscribes to the tenant-scoped 'orders.{tenantId}' WebSocket channel
 * and triggers an Inertia partial reload when any order event fires.
 * Also adds mobile/tab wakeup resync (visibilitychange/focus/online) and adaptive
 * fallback polling so Kanban, Floor, and Waiter App stay live even on spotty Wi-Fi.
 */
export function useOrderChannel({ only = [], onEvent } = {}) {
    const page = usePage();
    const tenantId = page?.props?.activeTenant?.id || page?.props?.auth?.user?.saas_tenant_id || null;
    const channelName = tenantId ? `orders.${tenantId}` : 'orders';
    const onlyKey = only.join(',');

    const onEventRef = useRef(onEvent);
    onEventRef.current = onEvent;

    const reloadTimerRef = useRef(null);
    const inFlightRef = useRef(false);

    const handleReload = useCallback(() => {
        if (typeof document !== 'undefined' && document.visibilityState === 'hidden') {
            return;
        }
        if (inFlightRef.current) {
            return;
        }

        if (reloadTimerRef.current) {
            clearTimeout(reloadTimerRef.current);
        }

        reloadTimerRef.current = setTimeout(() => {
            inFlightRef.current = true;
            router.reload({
                only,
                preserveState: true,
                preserveScroll: true,
                onFinish: () => {
                    inFlightRef.current = false;
                },
            });
        }, 180);
    }, [onlyKey]); // eslint-disable-line react-hooks/exhaustive-deps

    useEffect(() => {
        const echo = window.Echo || getEcho();
        let channel = null;

        if (echo) {
            channel = echo.private(channelName);

            channel
                .listen('.order.created', (e) => {
                    onEventRef.current?.('created', e);
                    handleReload();
                })
                .listen('.order.status.updated', (e) => {
                    onEventRef.current?.('statusUpdated', e);
                    handleReload();
                })
                .listen('.table.bill.printed', (e) => {
                    onEventRef.current?.('billPrinted', e);
                });
        }

        // Immediate resync when returning to the tab or unlocking phone (Waiter App)
        const handleWakeup = () => {
            if (typeof document === 'undefined' || document.visibilityState === 'visible') {
                handleReload();
            }
        };

        window.addEventListener('focus', handleWakeup);
        window.addEventListener('online', handleWakeup);
        document.addEventListener('visibilitychange', handleWakeup);

        // Adaptive safety-net polling:
        // - If Reverb WebSocket is NOT connected -> poll every 5s
        // - If Reverb WebSocket IS connected -> light 25s safety resync in case of silent mobile socket drop
        let ticks = 0;
        const pollInterval = setInterval(() => {
            if (typeof document !== 'undefined' && document.visibilityState === 'hidden') {
                return;
            }
            ticks += 1;
            const wsState = (window.Echo || echo)?.connector?.pusher?.connection?.state;
            const isConnected = wsState === 'connected';
            if (!isConnected || ticks % 5 === 0) {
                handleReload();
            }
        }, 5000);

        return () => {
            clearInterval(pollInterval);
            if (reloadTimerRef.current) {
                clearTimeout(reloadTimerRef.current);
            }
            window.removeEventListener('focus', handleWakeup);
            window.removeEventListener('online', handleWakeup);
            document.removeEventListener('visibilitychange', handleWakeup);
            if (echo) {
                try {
                    echo.leave(channelName);
                } catch {
                    // ignore if already disconnected
                }
            }
        };
    }, [channelName, handleReload]);
}

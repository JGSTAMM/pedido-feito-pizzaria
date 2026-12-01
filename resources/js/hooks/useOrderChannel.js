import { useEffect, useCallback } from 'react';
import { router, usePage } from '@inertiajs/react';
import { getEcho } from '@/echo';

/**
 * useOrderChannel — subscribes to the tenant-scoped 'orders.{tenantId}' WebSocket channel
 * and triggers an Inertia partial reload when any order event fires.
 */
export function useOrderChannel({ only = [], onEvent } = {}) {
    const page = usePage();
    const tenantId = page?.props?.activeTenant?.id || page?.props?.auth?.user?.saas_tenant_id || null;
    const channelName = tenantId ? `orders.${tenantId}` : 'orders';

    const handleReload = useCallback(() => {
        router.reload({
            only,
            preserveState: true,
            preserveScroll: true,
        });
    }, [only.join(',')]); // eslint-disable-line react-hooks/exhaustive-deps

    useEffect(() => {
        const echo = window.Echo || getEcho();
        if (!echo) return;

        const channel = echo.private(channelName);

        channel
            .listen('.order.created', (e) => {
                onEvent?.('created', e);
                handleReload();
            })
            .listen('.order.status.updated', (e) => {
                onEvent?.('statusUpdated', e);
                handleReload();
            })
            .listen('.table.bill.printed', (e) => {
                onEvent?.('billPrinted', e);
            });

        return () => {
            try {
                echo.leaveChannel(channelName);
            } catch {
                // ignore if already disconnected
            }
        };
    }, [channelName, handleReload, onEvent]);
}

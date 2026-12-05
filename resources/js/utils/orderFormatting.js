const ONLINE_CHANNELS = new Set([
    'digital_menu',
    'whatsapp',
    'whatsapp_ai',
    'ifood',
    '99food',
    'rappi',
    'instagram',
    'facebook',
]);

export function isOrderOnline(order) {
    if (!order) return false;
    if (typeof order.is_online === 'boolean') return order.is_online;
    if (order.table_name || order.type === 'salon' || order.type === 'dine_in') return false;
    if (order.type === 'delivery') return true;

    const channel = String(order.source_channel || '').toLowerCase().trim();
    if (channel === 'pos') return false;
    if (order.payment_method_online || order.external_order_id) return true;

    return ONLINE_CHANNELS.has(channel);
}

export function getOrderFulfillmentInfo(order) {
    if (!order) {
        return { key: 'counter', label: 'BALCÃO', uiLabel: 'Balcão', icon: 'storefront' };
    }

    const rawTableName = order.table_name ? String(order.table_name).trim() : '';
    if (rawTableName) {
        const upper = rawTableName.toUpperCase();
        const printLabel = /^MESA\b/i.test(upper) ? upper : `MESA ${upper}`;
        const uiLabel = /^mesa\b/i.test(rawTableName) ? rawTableName : `Mesa ${rawTableName}`;
        return { key: 'salon', label: printLabel, uiLabel, icon: 'table_bar' };
    }

    if (order.fulfillment_type === 'delivery' || order.type === 'delivery') {
        return { key: 'delivery', label: 'TELE', uiLabel: 'Tele', icon: 'delivery_dining' };
    }

    if (order.fulfillment_type === 'salon' || order.type === 'salon' || order.type === 'dine_in') {
        return { key: 'salon', label: 'SALÃO', uiLabel: 'Salão', icon: 'table_bar' };
    }

    if (order.fulfillment_type === 'pickup' || isOrderOnline(order)) {
        return { key: 'pickup', label: 'RETIRADA', uiLabel: 'Retirada', icon: 'storefront' };
    }

    return { key: 'counter', label: 'BALCÃO', uiLabel: 'Balcão', icon: 'point_of_sale' };
}

export function getOrderPaymentDisplay(order) {
    if (!order) {
        return { isPaid: false, label: 'NÃO PAGO - COBRAR NO LOCAL', changeAmount: 0 };
    }

    const isPaid = Boolean(
        order.is_paid
        || order.paid_at
        || order.online_payment_status === 'approved'
        || order.status === 'paid'
    );

    if (order.payment_status_label) {
        return {
            isPaid,
            label: String(order.payment_status_label),
            changeAmount: Number(order.change_amount || 0),
        };
    }

    const isDelivery = order.type === 'delivery' || order.fulfillment_type === 'delivery';
    const methodRaw = order.payment_method_online
        || (Array.isArray(order.payments) && order.payments.length > 0 ? order.payments.map((p) => p.method).join(' + ') : '');
    const methodUpper = methodRaw ? String(methodRaw).replace(/_/g, ' ').toUpperCase() : '';

    if (isPaid) {
        return {
            isPaid: true,
            label: methodUpper ? `PAGO (${methodUpper})` : 'PAGO',
            changeAmount: Number(order.change_amount || 0),
        };
    }

    const collectHint = isDelivery ? 'COBRAR NA ENTREGA' : 'COBRAR NO LOCAL';
    return {
        isPaid: false,
        label: methodUpper ? `NÃO PAGO - ${collectHint} (${methodUpper})` : `NÃO PAGO - ${collectHint}`,
        changeAmount: Number(order.change_amount || 0),
    };
}

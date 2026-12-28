import { useState, useMemo, useEffect, useRef, useCallback } from 'react';
import axios from 'axios';
import { Link, router, usePage } from '@inertiajs/react';
import { norm } from '@/utils/normalize';
import AppLayout from '@/Layouts/AppLayout';
import PinDeleteConfirmModal from '@/Components/PinDeleteConfirmModal';
import ReceiveOrderPaymentModal from '@/Components/ReceiveOrderPaymentModal';
import CancelRefundOrderModal from '@/Components/Orders/CancelRefundOrderModal';
import CallCourierModal from '@/Components/CallCourierModal';
import KitchenReceiptPrint from '@/Components/KitchenReceiptPrint';
import ReceiptPrint from '@/Components/ReceiptPrint';
import { useOrderChannel } from '@/hooks/useOrderChannel';
import useI18n from '@/hooks/useI18n';
import { getOrderFulfillmentInfo } from '@/utils/orderFormatting';
import { aggregatePizzaFlavors } from '@/utils/pizzaFlavors';

const getStatusConfig = (t) => ({
    pending: { label: t('orders.status.pending'), color: 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border-amber-500/25', icon: 'schedule' },
    preparing: { label: t('orders.status.preparing'), color: 'bg-blue-500/15 text-blue-600 dark:text-blue-400 border-blue-500/25', icon: 'skillet' },
    ready: { label: t('orders.status.ready'), color: 'bg-purple-500/15 text-purple-600 dark:text-purple-400 border-purple-500/25', icon: 'done_all' },
    dispatched: { label: 'Em Entrega', color: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border-emerald-500/25', icon: 'two_wheeler' },
    paid: { label: t('orders.status.paid'), color: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border-emerald-500/25', icon: 'paid' },
    delivered: { label: t('orders.status.delivered'), color: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border-emerald-500/25', icon: 'local_shipping' },
    completed: { label: t('orders.status.completed'), color: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border-emerald-500/25', icon: 'check_circle' },
    accepted: { label: t('orders.status.accepted'), color: 'bg-blue-500/15 text-blue-600 dark:text-blue-400 border-blue-500/25', icon: 'thumb_up' },
    rejected: { label: t('orders.status.rejected'), color: 'bg-red-500/15 text-red-600 dark:text-red-400 border-red-500/25', icon: 'cancel' },
    awaiting_payment: { label: t('orders.status.awaiting_payment'), color: 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border-amber-500/25', icon: 'hourglass_top' },
    paid_online: { label: t('orders.status.paid_online'), color: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border-emerald-500/25', icon: 'cloud_done' },
});

const getTypeConfig = (t) => ({
    pickup: { label: t('orders.types.pickup'), icon: 'storefront' },
    delivery: { label: t('orders.types.delivery'), icon: 'delivery_dining' },
    counter: { label: t('orders.types.counter') || 'Balcão', icon: 'point_of_sale' },
    salon: { label: t('orders.types.salon'), icon: 'table_bar' },
    dine_in: { label: t('orders.types.dine_in'), icon: 'table_bar' },
});

const SOURCE_CHANNEL_LABELS = {
    whatsapp: { label: 'WhatsApp IA', cls: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border-emerald-500/25' },
    whatsapp_ai: { label: 'WhatsApp IA', cls: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border-emerald-500/25' },
    digital_menu: { label: 'Cardápio Digital', cls: 'bg-purple-500/15 text-purple-600 dark:text-purple-400 border-purple-500/25' },
    table_qr: { label: 'QR Code Mesa', cls: 'bg-teal-500/15 text-teal-600 dark:text-teal-400 border-teal-500/25' },
    ifood: { label: 'iFood', cls: 'bg-rose-500/15 text-rose-600 dark:text-rose-400 border-rose-500/25' },
    '99food': { label: '99Food', cls: 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border-amber-500/25' },
    rappi: { label: 'Rappi', cls: 'bg-orange-500/15 text-orange-600 dark:text-orange-400 border-orange-500/25' },
    pos: { label: 'PDV / Balcão', cls: 'bg-blue-500/15 text-blue-600 dark:text-blue-400 border-blue-500/25' },
    salon: { label: 'Salão / Mesa', cls: 'bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 border-indigo-500/25' },
    instagram: { label: 'Instagram DM', cls: 'bg-pink-500/15 text-pink-600 dark:text-pink-400 border-pink-500/25' },
    instagram_ai: { label: 'Instagram IA', cls: 'bg-pink-500/15 text-pink-600 dark:text-pink-400 border-pink-500/25' },
    facebook: { label: 'Messenger', cls: 'bg-sky-500/15 text-sky-600 dark:text-sky-400 border-sky-500/25' },
    facebook_ai: { label: 'Messenger IA', cls: 'bg-sky-500/15 text-sky-600 dark:text-sky-400 border-sky-500/25' },
};

const KANBAN_COLUMNS = [
    {
        key: 'analysis',
        title: 'Em Análise',
        statuses: ['pending', 'awaiting_payment', 'paid_online'],
        headerClass: 'bg-purple-500/10 border-purple-500/30 text-purple-600 dark:text-purple-400',
        nextStatus: 'preparing',
        nextLabel: 'Aceitar',
        nextBtnClass: 'bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white',
    },
    {
        key: 'preparing',
        title: 'Em Preparo',
        statuses: ['accepted', 'preparing'],
        headerClass: 'bg-amber-500/10 border-amber-500/30 text-amber-600 dark:text-amber-400',
        nextStatus: 'ready',
        nextLabel: 'Pronto',
        nextBtnClass: 'bg-blue-600 hover:bg-blue-700 pf-keep-white text-white',
    },
    {
        key: 'ready',
        title: 'Pronto',
        statuses: ['ready'],
        headerClass: 'bg-blue-500/10 border-blue-500/30 text-blue-600 dark:text-blue-400',
        nextStatus: 'dispatched',
        nextLabel: 'Despachar',
        nextBtnClass: 'bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white',
    },
    {
        key: 'dispatched',
        title: 'Em Entrega',
        statuses: ['dispatched'],
        headerClass: 'bg-emerald-500/10 border-emerald-500/30 text-emerald-600 dark:text-emerald-400',
        nextStatus: 'delivered',
        nextLabel: 'Finalizar',
        nextBtnClass: 'bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white',
    },
    {
        key: 'finished',
        title: 'Finalizados',
        statuses: ['delivered', 'completed', 'paid'],
        headerClass: 'bg-slate-500/10 border-border-subtle text-text-muted',
        nextStatus: null,
        nextLabel: null,
        nextBtnClass: '',
    },
];

const KDS_COLUMNS = [
    {
        key: 'analysis',
        title: 'Pendentes (Cozinha)',
        statuses: ['pending', 'paid_online'],
        headerClass: 'bg-amber-500/10 border-amber-500/30 text-amber-600 dark:text-amber-400',
        nextStatus: 'preparing',
        nextLabel: 'INICIAR',
        nextBtnClass: 'bg-purple-600 hover:bg-purple-700 pf-keep-white text-white',
    },
    {
        key: 'preparing',
        title: 'Em Preparo',
        statuses: ['accepted', 'preparing'],
        headerClass: 'bg-purple-500/10 border-purple-500/30 text-purple-600 dark:text-purple-400',
        nextStatus: 'ready',
        nextLabel: 'PRONTO',
        nextBtnClass: 'bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white',
    },
    {
        key: 'ready',
        title: 'Prontos para Saída',
        statuses: ['ready'],
        headerClass: 'bg-emerald-500/10 border-emerald-500/30 text-emerald-600 dark:text-emerald-400',
        nextStatus: 'delivered',
        nextLabel: 'ENTREGUE',
        nextBtnClass: 'bg-blue-600 hover:bg-blue-700 pf-keep-white text-white',
    },
];

function StatusBadge({ status, statusConfig }) {
    const config = statusConfig[status] || { label: status, color: 'bg-zinc-500/15 text-text-muted border-border-subtle', icon: 'help' };
    return (
        <span className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold border ${config.color}`}>
            <span className="material-symbols-outlined text-[13px]">{config.icon}</span>
            {config.label}
        </span>
    );
}

function LiveElapsedBadge({ createdAtIso, fallbackText }) {
    const [nowMs, setNowMs] = useState(() => Date.now());

    useEffect(() => {
        if (!createdAtIso) return undefined;
        const timer = setInterval(() => setNowMs(Date.now()), 1000);
        return () => clearInterval(timer);
    }, [createdAtIso]);

    if (!createdAtIso) {
        return <span className="text-[10px] text-text-muted">{fallbackText}</span>;
    }

    const diffSec = Math.max(0, Math.floor((nowMs - new Date(createdAtIso).getTime()) / 1000));
    const mm = String(Math.floor(diffSec / 60)).padStart(2, '0');
    const ss = String(diffSec % 60).padStart(2, '0');
    const isLate = diffSec >= 1800;

    return (
        <span className={`inline-flex items-center gap-1 text-[10px] font-mono font-bold ${isLate ? 'text-rose-500' : 'text-text-muted'}`}>
            <span className="material-symbols-outlined text-[12px]">schedule</span>
            {mm}:{ss}
        </span>
    );
}

function OrderDetailsModal({
    order,
    couriers = [],
    tables = [],
    onClose,
    onDeleteOrder,
    onCancelRefundOrder,
    onReceivePayment,
    onTransferToTable,
    onAssignCourier,
    onAdvanceStatus,
    onPrintOrder,
    onPrintBill,
    printingOrderId,
    t,
    statusConfig,
    typeConfig,
    formatCurrency,
}) {
    const [selectedCourier, setSelectedCourier] = useState(
        order?.courier_id || (couriers.length === 1 ? couriers[0].id : '')
    );
    useEffect(() => {
        setSelectedCourier(order?.courier_id || (couriers.length === 1 ? couriers[0].id : ''));
    }, [order, couriers]);
    if (!order) return null;

    const fulfillmentInfo = getOrderFulfillmentInfo(order);
    const typeInfo = typeConfig[fulfillmentInfo.key] || typeConfig[order.type] || { label: fulfillmentInfo.uiLabel, icon: fulfillmentInfo.icon };
    const channelInfo = SOURCE_CHANNEL_LABELS[order.source_channel] || {
        label: String(order.source_channel || 'Canal Próprio').toUpperCase(),
        cls: 'bg-surface-hover text-text-muted border-border-subtle',
    };
    const isAwaitingPayment = order.status === 'awaiting_payment';
    const canDelete = !['cancelled', 'rejected'].includes(order.status);
    const canReceivePayment = !order.is_paid && canDelete && !isAwaitingPayment;
    const canTransferToTable = !order.table_name && !['salon', 'dine_in'].includes(order.type) && canDelete && !isAwaitingPayment && tables.length > 0;

    const allItems = Array.isArray(order.items) ? order.items : [];
    const beverages = allItems.filter((i) => Boolean(i.is_beverage));
    const kitchenItems = allItems.filter((i) => !i.is_beverage);

    const phoneDigits = String(order.customer_phone || '').replace(/\D/g, '');
    const waHref = phoneDigits
        ? `https://wa.me/${phoneDigits.startsWith('55') ? phoneDigits : `55${phoneDigits}`}?text=${encodeURIComponent(
              `Olá ${order.customer_name}! Sobre o seu pedido #${order.short_code}:`
          )}`
        : null;
    const mapsHref = order.delivery_address
        ? `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(
              `${order.delivery_address}${order.neighborhood ? `, ${order.neighborhood}` : ''}`
          )}`
        : null;

    const paymentSummary = order.payment_method_online
        ? `${String(order.payment_method_online).toUpperCase()} (Online)`
        : Array.isArray(order.payments) && order.payments.length > 0
            ? order.payments.map((p) => `${String(p.method).toUpperCase()}: ${formatCurrency(p.amount)}`).join(' • ')
            : 'Local / A Definir';

    const nextStepMap = {
        pending: { status: 'preparing', label: 'Aceitar & Iniciar Preparo' },
        paid_online: { status: 'preparing', label: 'Iniciar Preparo' },
        accepted: { status: 'preparing', label: 'Iniciar Preparo' },
        preparing: { status: 'ready', label: 'Marcar Pronto' },
        ready: { status: order.type === 'delivery' ? 'dispatched' : 'delivered', label: order.type === 'delivery' ? 'Saiu p/ Entrega' : 'Entregue' },
        dispatched: { status: 'delivered', label: 'Confirmar Entrega' },
    };
    const nextStep = nextStepMap[order.status] || null;

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-xs" onClick={onClose}>
            <div
                className="bg-surface w-full max-w-4xl rounded-3xl border border-border-subtle shadow-2xl flex flex-col max-h-[92vh] overflow-hidden"
                onClick={(e) => e.stopPropagation()}
            >
                {/* Header */}
                <div className="flex flex-wrap items-center justify-between gap-3 px-6 py-4 border-b border-border-subtle bg-surface-card">
                    <div className="flex items-center gap-3 flex-wrap">
                        <div className="w-10 h-10 rounded-xl bg-purple-500/15 border border-purple-500/30 flex items-center justify-center text-purple-600 dark:text-purple-400">
                            <span className="material-symbols-outlined text-[22px]">receipt_long</span>
                        </div>
                        <div>
                            <div className="flex items-center gap-2 flex-wrap">
                                <h2 className="text-lg font-black text-text-main tracking-tight">
                                    {t('orders.modal.orderCode')} #{order.short_code || String(order.id).substring(0, 5).toUpperCase()}
                                </h2>
                                <StatusBadge status={order.status} statusConfig={statusConfig} />
                                <span
                                    className={`px-2 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider border ${
                                        order.is_refunded
                                            ? 'bg-rose-500/15 text-rose-600 dark:text-rose-400 border-rose-500/30'
                                            : order.is_paid
                                                ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border-emerald-500/30'
                                                : 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border-amber-500/30'
                                    }`}
                                >
                                    {order.is_refunded ? 'ESTORNADO' : order.is_paid ? 'PAGO' : 'PAGAMENTO PENDENTE'}
                                </span>
                                <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold border ${channelInfo.cls}`}>
                                    {channelInfo.label}
                                </span>
                                {order.coupon_code && (
                                    <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-purple-500/15 text-purple-600 dark:text-purple-400 border border-purple-500/25">
                                        Cupom: {order.coupon_code}
                                    </span>
                                )}
                                {order.utm_campaign && (
                                    <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-500/15 text-blue-600 dark:text-blue-400 border border-blue-500/25">
                                        Ads: {order.utm_campaign}
                                    </span>
                                )}
                            </div>
                            <p className="text-xs text-text-muted mt-0.5">
                                Criado em {order.created_at} {order.external_order_id ? `• ID Externo: ${order.external_order_id}` : ''}
                            </p>
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        {!isAwaitingPayment && (
                            <>
                                <button
                                    type="button"
                                    onClick={() => onPrintOrder?.(order, 'receipt')}
                                    className="h-8 px-3 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer"
                                >
                                    <span className="material-symbols-outlined text-[15px]">print</span>
                                    Imprimir Cupom
                                </button>
                                <button
                                    type="button"
                                    onClick={() => onPrintOrder?.(order, 'kitchen')}
                                    className="h-8 px-3 rounded-xl border border-border-subtle bg-surface hover:bg-surface-hover text-text-main text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer"
                                >
                                    <span className="material-symbols-outlined text-[15px]">skillet</span>
                                    Imprimir Cozinha
                                </button>
                            </>
                        )}
                        <button
                            type="button"
                            onClick={onClose}
                            className="w-8 h-8 rounded-xl border border-border-subtle bg-surface hover:bg-surface-hover text-text-muted hover:text-text-main flex items-center justify-center cursor-pointer"
                        >
                            <span className="material-symbols-outlined text-[18px]">close</span>
                        </button>
                    </div>
                </div>

                {/* Body */}
                <div className="flex-1 overflow-y-auto p-6 space-y-5">
                    {/* 4 Summary Cards */}
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <div className="bg-surface-card p-3.5 rounded-2xl border border-border-subtle space-y-1">
                            <span className="text-[10px] font-bold text-text-muted uppercase tracking-wider block">Canal / Tipo</span>
                            <p className="text-sm font-bold text-text-main flex items-center gap-1.5">
                                <span className="material-symbols-outlined text-purple-500 text-[18px]">{typeInfo.icon}</span>
                                {typeInfo.label} {order.table_name ? `- ${order.table_name}` : ''}
                            </p>
                            {order.scheduled_for && (
                                <p className="text-[11px] font-semibold text-amber-500">Agendado: {order.scheduled_for}</p>
                            )}
                        </div>

                        <div className="bg-surface-card p-3.5 rounded-2xl border border-border-subtle space-y-1">
                            <span className="text-[10px] font-bold text-text-muted uppercase tracking-wider block">Pagamento</span>
                            <p className="text-xs font-bold text-text-main">{paymentSummary}</p>
                            {Number(order.change_amount || 0) > 0 && (
                                <p className="text-[11px] font-semibold text-amber-500">Troco p/ cliente: {formatCurrency(order.change_amount)}</p>
                            )}
                        </div>

                        <div className="bg-surface-card p-3.5 rounded-2xl border border-border-subtle space-y-1">
                            <span className="text-[10px] font-bold text-text-muted uppercase tracking-wider block">Linha do Tempo</span>
                            <div className="text-[11px] text-text-muted space-y-0.5">
                                <p>Aceite: <strong className="text-text-main">{order.accepted_at || '—'}</strong> • Despacho: <strong className="text-text-main">{order.dispatched_at || '—'}</strong></p>
                                <p>Pago às: <strong className="text-text-main">{order.paid_at || 'Pendente'}</strong></p>
                            </div>
                        </div>

                        <div className="bg-surface-card p-3.5 rounded-2xl border border-border-subtle space-y-1">
                            <span className="text-[10px] font-bold text-text-muted uppercase tracking-wider block">Resumo Financeiro</span>
                            <div className="text-[11px] text-text-muted space-y-0.5">
                                <p>Itens: <strong className="text-text-main">{formatCurrency(order.items_subtotal ?? order.total_amount)}</strong> {Number(order.delivery_fee || 0) > 0 ? `• Frete: ${formatCurrency(order.delivery_fee)}` : ''}</p>
                                {Number(order.discount_amount || 0) > 0 && (
                                    <p className="text-emerald-500">Desconto: -{formatCurrency(order.discount_amount)}</p>
                                )}
                                <p className="text-base font-black text-emerald-500 font-mono">{formatCurrency(order.total_amount)}</p>
                            </div>
                        </div>
                    </div>

                    {/* Customer & Delivery / Table */}
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div className="bg-surface-card p-4 rounded-2xl border border-border-subtle space-y-2">
                            <span className="text-[10px] font-bold text-text-muted uppercase tracking-wider block">{t('orders.table.customer')}</span>
                            <div className="flex items-start justify-between gap-2">
                                <div>
                                    <p className="text-sm font-bold text-text-main">{order.customer_name}</p>
                                    {order.customer_phone && <p className="text-xs text-text-muted font-mono">{order.customer_phone}</p>}
                                    {order.payer_email && <p className="text-xs text-text-muted">{order.payer_email}</p>}
                                </div>
                                {waHref && (
                                    <a
                                        href={waHref}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="h-8 px-3 rounded-xl bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-500/30 text-xs font-bold inline-flex items-center gap-1 shrink-0"
                                    >
                                        <span className="material-symbols-outlined text-[15px]">chat</span>
                                        WhatsApp
                                    </a>
                                )}
                            </div>
                        </div>

                        <div className="bg-surface-card p-4 rounded-2xl border border-border-subtle space-y-2">
                            <span className="text-[10px] font-bold text-text-muted uppercase tracking-wider block">{t('orders.modal.deliveryDetails')}</span>
                            {order.type === 'delivery' ? (
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <p className="text-sm font-bold text-text-main leading-snug">{order.delivery_address || 'Endereço não informado'}</p>
                                        {order.delivery_complement && <p className="text-xs text-text-muted">Comp: {order.delivery_complement}</p>}
                                        {order.neighborhood && <p className="text-xs font-bold text-purple-500 uppercase mt-0.5">{order.neighborhood}</p>}
                                    </div>
                                    {mapsHref && (
                                        <a
                                            href={mapsHref}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="h-8 px-3 rounded-xl bg-blue-500/15 text-blue-600 dark:text-blue-400 border border-blue-500/30 text-xs font-bold inline-flex items-center gap-1 shrink-0"
                                        >
                                            <span className="material-symbols-outlined text-[15px]">location_on</span>
                                            Maps
                                        </a>
                                    )}
                                </div>
                            ) : order.type === 'salon' || order.table_name ? (
                                <p className="text-lg font-black text-text-main italic">
                                    {String(order.table_name || '').toUpperCase().startsWith('MESA') ? String(order.table_name).toUpperCase() : `MESA ${order.table_name || ''}`}
                                </p>
                                ) : fulfillmentInfo.key === 'pickup' ? (
                                    <p className="text-base font-black text-text-main uppercase tracking-wide">RETIRADA</p>
                                ) : (
                                    <p className="text-base font-black text-text-main uppercase tracking-wide">BALCÃO</p>
                                )}
                        </div>
                        {order.notes && (
                            <div className="mt-3 p-3 bg-amber-50 dark:bg-amber-500/10 border border-amber-300 dark:border-amber-500/25 rounded-xl flex items-start gap-2">
                                <span className="material-symbols-outlined text-amber-700 dark:text-amber-400 text-[18px] mt-0.5 shrink-0">sticky_note_2</span>
                                <div className="min-w-0">
                                    <p className="text-[10px] font-black uppercase tracking-wider text-amber-800 dark:text-amber-300">Observação do Pedido</p>
                                    <p className="text-xs font-semibold text-amber-950 dark:text-amber-100 mt-0.5 leading-relaxed">{order.notes}</p>
                                </div>
                            </div>
                        )}
                    </div>

                    {/* Courier Dispatch */}
                    {order.type === 'delivery' && couriers.length > 0 && (
                        <div className="bg-surface-card p-4 rounded-2xl border border-border-subtle flex flex-wrap items-center justify-between gap-3">
                            <div className="flex items-center gap-2">
                                <span className="material-symbols-outlined text-emerald-500 text-[20px]">two_wheeler</span>
                                <span className="text-xs font-bold text-text-main">Motoboy / Entregador:</span>
                                {order.courier_name && (
                                    <span className="text-xs font-semibold text-emerald-500">({order.courier_name})</span>
                                )}
                            </div>
                            <div className="flex items-center gap-2 flex-wrap">
                                <select
                                    value={selectedCourier}
                                    onChange={(e) => setSelectedCourier(e.target.value)}
                                    className="h-8 px-2.5 rounded-lg border border-border-subtle bg-surface text-xs text-text-main"
                                >
                                    <option value="">Selecionar entregador...</option>
                                    {couriers.map((c) => (
                                        <option key={c.id} value={c.id}>{c.name}</option>
                                    ))}
                                </select>
                                <button
                                    type="button"
                                    disabled={!selectedCourier}
                                    onClick={() => onAssignCourier(order.id, selectedCourier)}
                                    className="h-8 px-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-xs font-semibold disabled:opacity-50 cursor-pointer"
                                >
                                    Despachar e Avisar Motoboy
                                </button>
                                {order.whatsapp_route_url && (
                                    <a
                                        href={order.whatsapp_route_url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="h-8 px-3 rounded-lg bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-500/30 text-xs font-semibold inline-flex items-center gap-1"
                                    >
                                        <span className="material-symbols-outlined text-[15px]">share_location</span>
                                        Rota WhatsApp
                                    </a>
                                )}
                            </div>
                        </div>
                    )}

                    {/* Order Notes */}
                    {order.notes && (
                        <div className="bg-amber-50 dark:bg-amber-500/10 border border-amber-300 dark:border-amber-500/30 rounded-2xl p-3.5">
                            <span className="text-[10px] font-black text-amber-800 dark:text-amber-400 uppercase tracking-widest block mb-1">
                                Observações Gerais do Pedido
                            </span>
                            <p className="text-xs font-bold text-amber-950 dark:text-text-main">{order.notes}</p>
                        </div>
                    )}

                    {/* Kitchen Items Section */}
                    <div className="space-y-2.5">
                        <h3 className="text-xs font-bold text-text-muted uppercase tracking-wider flex items-center gap-2">
                            <span className="w-2 h-2 rounded-full bg-purple-500"></span>
                            Itens da Cozinha ({kitchenItems.length})
                        </h3>
                        {kitchenItems.length === 0 ? (
                            <p className="text-xs text-text-muted italic bg-surface-card p-3 rounded-xl border border-border-subtle">
                                Pedido contém apenas bebidas.
                            </p>
                        ) : (
                            kitchenItems.map((item) => (
                                <div key={item.id} className="flex items-start justify-between p-3.5 bg-surface-card rounded-2xl border border-border-subtle gap-3">
                                    <div className="flex gap-3 min-w-0">
                                        <span className="px-2.5 py-1 rounded-lg bg-purple-500/15 text-purple-600 dark:text-purple-400 font-mono text-sm font-black h-fit shrink-0">
                                            {item.quantity}x
                                        </span>
                                        <div className="min-w-0">
                                            <p className="text-sm font-black text-text-main uppercase tracking-tight">{item.name}</p>
                                            {Array.isArray(item.flavor_names) && item.flavor_names.length > 0 && (
                                                <ul className="mt-1 space-y-0.5">
                                                    {aggregatePizzaFlavors(item.flavor_names).map((flavor, idx) => (
                                                        <li key={idx} className="text-xs font-bold text-amber-600 dark:text-amber-400 uppercase">
                                                            • {flavor.label}
                                                        </li>
                                                    ))}
                                                </ul>
                                            )}
                                            {item.description && !item.is_pizza && (
                                                <p className="text-[11px] text-text-muted mt-0.5">{item.description}</p>
                                            )}
                                            {item.notes && (
                                                <div className="mt-1.5 bg-red-500/10 border border-red-500/30 rounded-lg px-2.5 py-1.5 space-y-0.5">
                                                    {item.notes.split('|').map((n, idx) => (
                                                        <p key={idx} className="text-[11px] font-black text-red-600 dark:text-red-400 uppercase">
                                                            ⚠ {n.trim().replace(/^[⚠️❌]\s*/u, '')}
                                                        </p>
                                                    ))}
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                    <span className="text-sm font-bold text-text-main font-mono shrink-0">
                                        {formatCurrency(item.total_price)}
                                    </span>
                                </div>
                            ))
                        )}
                    </div>
                    {/* Beverages Section */}
                    {beverages.length > 0 && (
                        <div className="space-y-2">
                            <h3 className="text-xs font-bold text-text-muted uppercase tracking-wider flex items-center gap-2">
                                <span className="w-2 h-2 rounded-full bg-blue-500"></span>
                                Bebidas ({beverages.length})
                            </h3>
                            {beverages.map((item) => (
                                <div key={item.id} className="flex items-center justify-between p-3 bg-blue-500/5 rounded-xl border border-blue-500/20">
                                    <div className="flex items-center gap-2.5">
                                        <span className="px-2 py-0.5 rounded bg-blue-500/15 text-blue-600 dark:text-blue-400 font-mono text-xs font-black">
                                            {item.quantity}x
                                        </span>
                                        <div>
                                            <p className="text-xs font-bold text-text-main uppercase">{item.name}</p>
                                            {item.notes && <p className="text-[11px] text-text-muted">{item.notes}</p>}
                                        </div>
                                    </div>
                                    <span className="text-xs font-bold text-text-main font-mono">{formatCurrency(item.total_price)}</span>
                                </div>
                            ))}
                        </div>
                    )}
                </div>

                {/* Operational Footer */}
                <div className="px-6 py-4 border-t border-border-subtle bg-surface-card flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-2 flex-wrap">
                        {isAwaitingPayment && (
                            <span className="h-9 px-3.5 rounded-xl bg-amber-500/15 border border-amber-500/30 text-amber-700 dark:text-amber-300 text-xs font-bold inline-flex items-center gap-1.5">
                                <span className="material-symbols-outlined text-[16px]">hourglass_top</span>
                                Aguardando pagamento online (entra na cozinha automaticamente ao pagar)
                            </span>
                        )}
                        {nextStep && (
                            <button
                                type="button"
                                onClick={() => {
                                    onAdvanceStatus?.(order, nextStep.status);
                                    onClose();
                                }}
                                className="h-9 px-4 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[16px]">arrow_forward</span>
                                {nextStep.label}
                            </button>
                        )}
                        {!isAwaitingPayment && (
                            <button
                                type="button"
                                onClick={() => onPrintBill?.(order)}
                                disabled={printingOrderId === order.id}
                                className="h-9 px-3.5 rounded-xl bg-sky-500/15 hover:bg-sky-500/25 disabled:opacity-40 text-sky-600 dark:text-sky-300 border border-sky-500/30 text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[16px]">print</span>
                                {printingOrderId === order.id ? 'Enviando...' : 'Imprimir Conta (58mm)'}
                            </button>
                        )}
                        {canReceivePayment && (
                            <button
                                type="button"
                                onClick={() => onReceivePayment?.(order)}
                                className="h-9 px-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[16px]">payments</span>
                                Receber Pagamento
                            </button>
                        )}
                        {canTransferToTable && (
                            <button
                                type="button"
                                onClick={() => onTransferToTable?.(order)}
                                className="h-9 px-3.5 rounded-xl bg-teal-600 hover:bg-teal-700 pf-keep-white text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[16px]">table_restaurant</span>
                                Transferir p/ Mesa
                            </button>
                        )}
                        {canDelete && (
                            <button
                                type="button"
                                onClick={() => onCancelRefundOrder?.(order)}
                                className="h-9 px-3.5 rounded-xl bg-amber-500/15 hover:bg-amber-500/25 text-amber-700 dark:text-amber-300 border border-amber-500/30 text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[16px]">currency_exchange</span>
                                {order.can_refund_online ? 'Cancelar e Estornar (MP)' : 'Cancelar Pedido'}
                            </button>
                        )}
                        {canDelete && !order.can_refund_online && (
                            <button
                                type="button"
                                onClick={() => onDeleteOrder?.(order)}
                                className="h-9 px-3.5 rounded-xl bg-red-500/10 hover:bg-red-500/20 text-red-600 dark:text-red-400 border border-red-500/25 text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[16px]">delete</span>
                                Apagar (PIN)
                            </button>
                        )}
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="h-9 px-4 rounded-xl border border-border-subtle bg-surface hover:bg-surface-hover text-text-main text-xs font-bold cursor-pointer"
                    >
                        Fechar Detalhes
                    </button>
                </div>
            </div>
        </div>
    );
}

export default function Index({
    orders = { data: [], links: [], total: 0 },
    stats = {},
    couriers = [],
    tables = [],
    printAgent = {},
    initialViewMode = 'kanban',
}) {
    const { t, formatCurrency } = useI18n();
    const { storeSetting } = usePage().props;
    const statusConfig = getStatusConfig(t);
    const typeConfig = getTypeConfig(t);

    const [viewMode, setViewMode] = useState(initialViewMode || 'kanban'); // 'kanban' | 'kds' | 'list'
    const [searchTerm, setSearchTerm] = useState('');
    const [statusFilter, setStatusFilter] = useState('all');
    const [hideValues, setHideValues] = useState(false);
    const [selectedOrder, setSelectedOrder] = useState(null);
    const [orderToDelete, setOrderToDelete] = useState(null);
    const [orderToCancelRefund, setOrderToCancelRefund] = useState(null);
    const [orderToPay, setOrderToPay] = useState(null);
    const [orderToTransferTable, setOrderToTransferTable] = useState(null);
    const [transferringTableId, setTransferringTableId] = useState(null);
    const [orderToDispatch, setOrderToDispatch] = useState(null);
    const [isCallCourierOpen, setIsCallCourierOpen] = useState(false);
    const [printingOrderId, setPrintingOrderId] = useState(null);
    const [printFeedback, setPrintFeedback] = useState(null);

    const handleTransferOrderToTable = async (order, targetTable) => {
        if (!order || !targetTable || transferringTableId) return;
        setTransferringTableId(targetTable.id);
        setPrintFeedback(null);
        try {
            const res = await axios.post(`/orders/${order.id}/transfer-to-table`, {
                target_table_id: targetTable.id,
            });
            setOrderToTransferTable(null);
            setPrintFeedback({
                type: 'success',
                text: res?.data?.message || `Pedido transferido para ${targetTable.name}!`,
            });
            setTimeout(() => setPrintFeedback(null), 5000);
            router.reload({ preserveScroll: true });
        } catch (err) {
            setPrintFeedback({
                type: 'error',
                text: err?.response?.data?.message || 'Não foi possível transferir o pedido para a mesa.',
            });
            setTimeout(() => setPrintFeedback(null), 5000);
        } finally {
            setTransferringTableId(null);
        }
    };

    const handlePrintOrderBill = async (order) => {
        if (!order || printingOrderId) return;
        setPrintingOrderId(order.id);
        setPrintFeedback(null);
        try {
            const res = await axios.post(`/orders/${order.id}/print-bill`);
            setPrintFeedback({ type: 'success', text: res?.data?.message || 'Conta enviada para impressão!' });
            setTimeout(() => setPrintFeedback(null), 4000);
        } catch (err) {
            setPrintFeedback({
                type: 'error',
                text: err?.response?.data?.message || 'Erro ao enviar conta para impressão.',
            });
            setTimeout(() => setPrintFeedback(null), 4000);
        } finally {
            setPrintingOrderId(null);
        }
    };

    // Thermal Print Agent & Browser Print Fallback State (migrated from legacy KDS)
    const [agentStatus, setAgentStatus] = useState(printAgent || {});
    const isAgentOnline = Boolean(agentStatus?.is_online);
    const [printToast, setPrintToast] = useState(null);
    const [receiptPrintOrder, setReceiptPrintOrder] = useState(null);
    const [kitchenPrintOrder, setKitchenPrintOrder] = useState(null);
    const [autoPrint, setAutoPrint] = useState(() => {
        if (typeof window === 'undefined') return true;
        return window.localStorage.getItem('kds_auto_print') !== 'false';
    });
    const [paperWidth, setPaperWidth] = useState(() => {
        if (typeof window === 'undefined') return '58mm';
        return window.localStorage.getItem('thermal_paper_width') || '58mm';
    });

    const printTimeoutRef = useRef(null);
    const knownOrderIdsRef = useRef(new Set((orders.data || []).map((o) => o.id)));
    const pendingPrintIdsRef = useRef(new Set());

    const isStoreOpen = storeSetting?.is_open ?? true;
    const isHighDemand = Boolean(storeSetting?.high_demand_active);
    const isPreorderEnabled = Boolean(storeSetting?.allow_preorder_when_closed);

    // Sync viewMode if URL changes (e.g. /orders?view=kds or /kds)
    useEffect(() => {
        if (initialViewMode) {
            setViewMode(initialViewMode);
        }
    }, [initialViewMode]);

    // Poll Thermal Print Agent heartbeat every 10 seconds
    useEffect(() => {
        const interval = setInterval(async () => {
            try {
                const res = await axios.get('/kds/print-agent-status');
                if (res.data) setAgentStatus(res.data);
            } catch {
                // Keep last known status
            }
        }, 10000);
        return () => clearInterval(interval);
    }, []);

    useEffect(() => () => {
        if (printTimeoutRef.current) clearTimeout(printTimeoutRef.current);
    }, []);

    const showPrintToast = useCallback((msg) => {
        setPrintToast(msg);
        setTimeout(() => setPrintToast(null), 4000);
    }, []);

    const triggerBrowserPrint = useCallback((order, target = 'receipt') => {
        if (target === 'kitchen') {
            setReceiptPrintOrder(null);
            setKitchenPrintOrder(order);
        } else {
            setKitchenPrintOrder(null);
            setReceiptPrintOrder(order);
        }
        if (printTimeoutRef.current) clearTimeout(printTimeoutRef.current);
        printTimeoutRef.current = setTimeout(() => {
            if (typeof window !== 'undefined' && typeof window.print === 'function') {
                window.print();
            }
        }, 120);
    }, []);

    const handlePrintOrder = useCallback(async (order, target = 'both') => {
        if (!order) return;
        try {
            const res = await axios.post(`/orders/${order.id}/print`, { target });
            const data = res?.data || {};
            if (data.agent_online) {
                showPrintToast(data.message || `Pedido #${order.short_code} enviado ao Agente Térmico!`);
                return;
            }
        } catch {
            // Fall through cleanly to browser thermal print
        }

        const fallbackTarget = target === 'kitchen' ? 'kitchen' : 'receipt';
        triggerBrowserPrint(order, fallbackTarget);
        showPrintToast(`Agente offline — abrindo impressão térmica (${paperWidth}) do pedido #${order.short_code}.`);
    }, [paperWidth, showPrintToast, triggerBrowserPrint]);

    const handleOrderEvent = useCallback((eventName, payload) => {
        if (eventName === 'created' && payload?.order_id) {
            pendingPrintIdsRef.current.add(payload.order_id);
        }
    }, []);

    // Real-time WebSocket subscription (Laravel Reverb)
    useOrderChannel({ only: ['orders', 'stats'], onEvent: handleOrderEvent });

    useEffect(() => {
        const list = orders.data || [];
        const newOrdersToPrint = list.filter((order) => {
            if (order.status === 'awaiting_payment') {
                return false;
            }
            const isPendingOrPreparing = order.status === 'pending' || order.status === 'preparing';
            const wasSignaled = pendingPrintIdsRef.current.has(order.id);
            const isUnknown = !knownOrderIdsRef.current.has(order.id);
            return wasSignaled || (isUnknown && isPendingOrPreparing);
        });

        list.forEach((order) => {
            knownOrderIdsRef.current.add(order.id);
            pendingPrintIdsRef.current.delete(order.id);
        });

        if (autoPrint && newOrdersToPrint.length > 0 && !isAgentOnline) {
            triggerBrowserPrint(newOrdersToPrint[newOrdersToPrint.length - 1], 'kitchen');
        }
    }, [orders, autoPrint, isAgentOnline, triggerBrowserPrint]);

    const toggleAutoPrint = () => {
        setAutoPrint((prev) => {
            const next = !prev;
            try {
                window.localStorage.setItem('kds_auto_print', String(next));
            } catch {
                // Ignore storage errors
            }
            return next;
        });
    };

    const togglePaperWidth = () => {
        setPaperWidth((prev) => {
            const next = prev === '58mm' ? '80mm' : '58mm';
            try {
                window.localStorage.setItem('thermal_paper_width', next);
            } catch {
                // Ignore storage errors
            }
            return next;
        });
    };

    const filteredOrders = useMemo(() => {
        let items = orders.data || [];

        if (statusFilter !== 'all') {
            if (statusFilter === 'paid') {
                items = items.filter((o) => o.is_paid);
            } else {
                items = items.filter((o) => o.status === statusFilter);
            }
        }

        if (searchTerm.trim()) {
            const term = norm(searchTerm);
            items = items.filter(
                (o) =>
                    norm(o.customer_name).includes(term) ||
                    norm(o.short_code || '').includes(term) ||
                    norm(o.customer_phone || '').includes(term) ||
                    String(o.id).includes(term)
            );
        }

        return items;
    }, [orders, statusFilter, searchTerm]);

    const activeDeliveryOrders = useMemo(
        () => (orders.data || []).filter((o) => o.type === 'delivery' && ['pending', 'accepted', 'preparing', 'ready', 'dispatched'].includes(o.status)),
        [orders]
    );

    const handleAdvanceStatus = (order, nextStatus) => {
        if (!nextStatus) return;

        // Pickup / non-delivery orders NEVER pass through "dispatched" (courier delivery)
        const resolvedNextStatus = (nextStatus === 'dispatched' && order.type !== 'delivery')
            ? 'delivered'
            : nextStatus;

        // Smart courier dispatch for delivery orders ("tele"):
        // 1 active courier -> assign & notify automatically via WhatsApp
        // 2+ active couriers -> open 1-click quick picker modal
        if (resolvedNextStatus === 'dispatched' && order.type === 'delivery' && couriers.length > 0) {
            if (couriers.length === 1) {
                handleAssignCourier(order.id, couriers[0].id);
                return;
            }
            setOrderToDispatch(order);
            return;
        }

        router.post(`/orders/${order.id}/status`, { status: resolvedNextStatus }, { preserveScroll: true });
    };

    const handleRejectOrder = (order) => {
        if (order?.can_refund_online) {
            setOrderToCancelRefund(order);
            return;
        }
        router.post(`/orders/${order.id}/status`, { status: 'rejected' }, { preserveScroll: true });
    };

    const handleAssignCourier = (orderId, courierId) => {
        if (!courierId) return;
        router.post(`/orders/${orderId}/assign-courier`, { courier_id: courierId }, {
            preserveScroll: true,
            onSuccess: (page) => {
                setSelectedOrder(null);
                setOrderToDispatch(null);
                const msg = page?.props?.flash?.success || 'Pedido despachado e aviso enviado ao motoboy!';
                setPrintFeedback({ type: 'success', text: msg });
                setTimeout(() => setPrintFeedback(null), 5000);
            },
        });
    };

    const money = (v) => (hideValues ? 'R$ •••' : formatCurrency(v));
    const activeColumns = viewMode === 'kds' ? KDS_COLUMNS : KANBAN_COLUMNS;

    return (
        <AppLayout>
            <div className="flex-1 flex flex-col min-h-0 overflow-hidden">
                {/* Unified Orders & KDS Top Action Bar */}
                <header className="px-5 py-3 border-b border-border-subtle bg-surface flex flex-wrap items-center justify-between gap-2.5 shrink-0">
                    <div className="flex items-center gap-2.5 flex-1 min-w-[240px]">
                        <div className="relative flex-1 max-w-sm">
                            <span className="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-text-muted text-[16px]">search</span>
                            <input
                                type="text"
                                placeholder="Buscar (Nome, Telefone ou Código)"
                                value={searchTerm}
                                onChange={(e) => setSearchTerm(e.target.value)}
                                className="w-full h-8 pl-9 pr-3 rounded-lg border border-border-subtle bg-background-dark text-xs text-text-main focus:outline-none focus:border-purple-500"
                            />
                        </div>

                        {/* Thermal Print Agent Controls (Unified from KDS) */}
                        <Link
                            href="/settings?tab=impressoras"
                            title={isAgentOnline ? `Agente Ativo (${agentStatus.active_printer || 'Térmica'})` : 'Agente de impressão local offline — clique para configurar'}
                            className={`h-8 px-2.5 rounded-lg border text-[11px] font-bold inline-flex items-center gap-1.5 whitespace-nowrap ${
                                isAgentOnline
                                    ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-600 dark:text-emerald-400'
                                    : 'bg-amber-500/10 border-amber-500/30 text-amber-600 dark:text-amber-400'
                            }`}
                        >
                            <span className={`w-2 h-2 rounded-full ${isAgentOnline ? 'bg-emerald-500 animate-pulse' : 'bg-amber-500'}`} />
                            <span>Agente: {isAgentOnline ? 'ONLINE' : 'OFFLINE'}</span>
                        </Link>

                        <button
                            type="button"
                            onClick={toggleAutoPrint}
                            className={`h-8 px-2.5 rounded-lg border text-[11px] font-bold inline-flex items-center gap-1 cursor-pointer whitespace-nowrap ${
                                autoPrint
                                    ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-600 dark:text-emerald-400'
                                    : 'bg-surface border-border-subtle text-text-muted hover:text-text-main'
                            }`}
                            title="Ativar ou pausar impressão automática de novos pedidos"
                        >
                            <span className="material-symbols-outlined text-[15px]">{autoPrint ? 'print' : 'print_disabled'}</span>
                            <span className="hidden xl:inline">Auto: {autoPrint ? 'ATIVA' : 'PAUSADA'}</span>
                        </button>

                        <button
                            type="button"
                            onClick={togglePaperWidth}
                            className="h-8 px-2.5 rounded-lg border border-purple-500/30 bg-purple-500/10 text-purple-600 dark:text-purple-400 text-[11px] font-bold inline-flex items-center gap-1 cursor-pointer whitespace-nowrap"
                            title="Alternar largura da bobina térmica (58mm ou 80mm)"
                        >
                            <span className="material-symbols-outlined text-[15px]">straighten</span>
                            <span>{paperWidth}</span>
                        </button>
                    </div>

                    <div className="flex items-center gap-2 flex-wrap">
                        {/* Quick Stage Counters */}
                        <div className="hidden 2xl:flex items-center gap-1.5 mr-1 text-[11px] font-bold">
                            <span className="px-2 py-1 rounded-lg bg-purple-500/10 text-purple-600 dark:text-purple-400">
                                Análise: {stats.pending_count ?? 0}
                            </span>
                            <span className="px-2 py-1 rounded-lg bg-amber-500/10 text-amber-600 dark:text-amber-400">
                                Preparo: {stats.preparing_count ?? 0}
                            </span>
                            <span className="px-2 py-1 rounded-lg bg-blue-500/10 text-blue-600 dark:text-blue-400">
                                Pronto: {stats.ready_count ?? 0}
                            </span>
                        </div>

                        <button
                            type="button"
                            onClick={() => router.post('/settings/status', { is_open: !isStoreOpen }, { preserveScroll: true })}
                            className="h-8 px-2.5 rounded-lg border border-border-subtle bg-surface hover:bg-surface-hover text-xs font-semibold text-text-main inline-flex items-center gap-1 cursor-pointer"
                        >
                            <span className="material-symbols-outlined text-[15px]">{isStoreOpen ? 'pause_circle' : 'play_circle'}</span>
                            <span className="hidden md:inline">{isStoreOpen ? 'Pausar loja' : 'Abrir loja'}</span>
                        </button>

                        <button
                            type="button"
                            onClick={() => router.post('/settings/preorder', { allow_preorder_when_closed: !isPreorderEnabled }, { preserveScroll: true })}
                            className={`h-8 px-2.5 rounded-lg border text-xs font-semibold inline-flex items-center gap-1 transition-colors cursor-pointer ${
                                isPreorderEnabled
                                    ? 'bg-purple-600/15 text-purple-700 dark:bg-purple-500/20 dark:text-purple-300 border-purple-500/45 shadow-xs'
                                    : 'border-border-subtle bg-surface hover:bg-surface-hover text-text-muted opacity-80'
                            }`}
                            title="Permite pré-reserva de pedidos no WhatsApp com a loja fechada"
                        >
                            <span className={`material-symbols-outlined text-[15px] ${isPreorderEnabled ? 'text-purple-600 dark:text-purple-300' : 'text-text-muted'}`}>event_available</span>
                            <span className="hidden xl:inline">{isPreorderEnabled ? 'Pré-reserva ativa' : 'Pré-reserva'}</span>
                        </button>

                        <button
                            type="button"
                            onClick={() => router.post('/settings/high-demand', { high_demand_active: !isHighDemand }, { preserveScroll: true })}
                            className={`h-8 px-2.5 rounded-lg border text-xs font-semibold inline-flex items-center gap-1 cursor-pointer ${
                                isHighDemand
                                    ? 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border-amber-500/30'
                                    : 'border-border-subtle bg-surface hover:bg-surface-hover text-text-main'
                            }`}
                        >
                            <span className="material-symbols-outlined text-[15px] text-coral">local_fire_department</span>
                            <span className="hidden lg:inline">Alta demanda</span>
                        </button>

                        <button
                            type="button"
                            onClick={() => setIsCallCourierOpen(true)}
                            className="h-8 px-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-xs font-semibold inline-flex items-center gap-1 cursor-pointer shadow-xs"
                            title="Enviar mensagem no WhatsApp para o motoboy"
                        >
                            <span className="material-symbols-outlined text-[15px]">two_wheeler</span>
                            <span>Chamar Motoboy</span>
                        </button>

                        <Link
                            href="/pos"
                            className="h-8 px-3 rounded-lg bg-coral-btn hover:bg-coral-hover pf-keep-white text-white text-xs font-semibold inline-flex items-center gap-1"
                        >
                            <span className="material-symbols-outlined text-[15px]">add</span>
                            Novo pedido
                        </Link>

                        {/* 3-Mode View Switcher: Kanban 5 col | Cozinha KDS 3 col | Lista */}
                        <div className="flex items-center rounded-lg border border-border-subtle overflow-hidden">
                            <button
                                type="button"
                                onClick={() => setViewMode('kanban')}
                                className={`h-8 px-2.5 text-xs font-semibold cursor-pointer ${viewMode === 'kanban' ? 'bg-purple-600 pf-keep-white text-white' : 'text-text-muted hover:text-text-main'}`}
                            >
                                Kanban
                            </button>
                            <button
                                type="button"
                                onClick={() => setViewMode('kds')}
                                className={`h-8 px-2.5 text-xs font-semibold cursor-pointer ${viewMode === 'kds' ? 'bg-purple-600 pf-keep-white text-white' : 'text-text-muted hover:text-text-main'}`}
                            >
                                Cozinha (KDS)
                            </button>
                            <button
                                type="button"
                                onClick={() => setViewMode('list')}
                                className={`h-8 px-2.5 text-xs font-semibold cursor-pointer ${viewMode === 'list' ? 'bg-purple-600 pf-keep-white text-white' : 'text-text-muted hover:text-text-main'}`}
                            >
                                Lista
                            </button>
                        </div>

                        <button
                            type="button"
                            onClick={() => setHideValues(!hideValues)}
                            title={hideValues ? 'Mostrar valores' : 'Ocultar valores'}
                            className="h-8 w-8 rounded-lg border border-border-subtle bg-surface hover:bg-surface-hover text-text-muted hover:text-text-main flex items-center justify-center cursor-pointer"
                        >
                            <span className="material-symbols-outlined text-[16px]">{hideValues ? 'visibility_off' : 'visibility'}</span>
                        </button>
                    </div>
                </header>

                {printToast && (
                    <div className="mx-5 mt-3 px-4 py-2 rounded-xl bg-emerald-500/15 border border-emerald-500/30 text-emerald-600 dark:text-emerald-400 text-xs font-bold flex items-center justify-between">
                        <span>✓ {printToast}</span>
                        <button type="button" onClick={() => setPrintToast(null)} className="text-xs opacity-70 hover:opacity-100 cursor-pointer">✕</button>
                    </div>
                )}

                {/* Kanban Board (5-Column Manager or 3-Column Kitchen KDS) */}
                {viewMode === 'kanban' || viewMode === 'kds' ? (
                    <div className="flex-1 overflow-x-auto overflow-y-hidden p-4">
                        <div className={`grid ${viewMode === 'kds' ? 'grid-cols-3 min-w-[820px]' : 'grid-cols-5 min-w-[1040px]'} gap-3 h-full`}>
                            {activeColumns.map((col) => {
                                const stageOrders = filteredOrders.filter((o) => col.statuses.includes(o.status));
                                const colOrders = col.key === 'finished'
                                    ? stageOrders.filter((o) => o.is_current_shift !== false)
                                    : stageOrders;
                                const archivedFinishedCount = col.key === 'finished'
                                    ? stageOrders.length - colOrders.length
                                    : 0;
                                const colSum = colOrders.reduce((acc, o) => acc + Number(o.total_amount || 0), 0);

                                return (
                                    <div key={col.key} className="flex flex-col h-full min-h-0">
                                        <div className={`px-3 py-2 rounded-xl border mb-2.5 shrink-0 ${col.headerClass}`}>
                                            <div className="flex items-center justify-between">
                                                <span className="text-xs font-bold">{col.title}</span>
                                                <span className="px-1.5 py-0.5 rounded-full bg-current/15 text-[10px] font-bold">
                                                    {colOrders.length}
                                                </span>
                                            </div>
                                            <p className="text-[11px] font-mono font-semibold mt-0.5 opacity-90">
                                                {money(colSum)}
                                            </p>
                                        </div>

                                        <div className="flex-1 overflow-y-auto space-y-2.5 pr-1">
                                            {colOrders.length === 0 ? (
                                                <div className="p-4 rounded-xl border border-dashed border-border-subtle text-center text-[11px] text-text-muted space-y-2">
                                                    <p>Sem pedidos nesta etapa</p>
                                                    {archivedFinishedCount > 0 && (
                                                        <button
                                                            type="button"
                                                            onClick={() => setViewMode('list')}
                                                            className="text-[11px] font-semibold text-purple-600 dark:text-purple-400 hover:underline cursor-pointer"
                                                        >
                                                            Ver {archivedFinishedCount} de turnos anteriores na Lista
                                                        </button>
                                                    )}
                                                </div>
                                            ) : (
                                                colOrders.map((order) => {
                                                    const previewItems = Array.isArray(order.items) ? order.items.slice(0, 3) : [];
                                                    const hasNotes = Boolean(order.notes) || (order.items || []).some((it) => Boolean(it.notes));
                                                    const isAwaitingPayment = order.status === 'awaiting_payment';

                                                    return (
                                                        <div
                                                            key={order.id}
                                                            onClick={() => setSelectedOrder(order)}
                                                            className="bg-surface border border-border-subtle hover:border-purple-500/40 rounded-xl p-3 space-y-2 cursor-pointer transition-all shadow-xs"
                                                        >
                                                            <div className="flex items-start justify-between gap-2">
                                                                <div>
                                                                    <div className="flex items-center gap-1.5">
                                                                        <span className="text-xs font-black text-text-main font-mono">
                                                                            #{order.short_code || String(order.id).substring(0, 5).toUpperCase()}
                                                                        </span>
                                                                        {hasNotes && (
                                                                            <span className="text-[10px] text-amber-500" title="Contém observações">⚠</span>
                                                                        )}
                                                                    </div>
                                                                    {col.key === 'finished' ? (
                                                                        <span className="inline-flex items-center gap-1 text-[10px] font-mono font-semibold text-emerald-600 dark:text-emerald-400">
                                                                            <span className="material-symbols-outlined text-[12px]">check_circle</span>
                                                                            {order.paid_at ? `Finalizado ${order.paid_at}` : order.created_at}
                                                                        </span>
                                                                    ) : (
                                                                        <LiveElapsedBadge createdAtIso={order.created_at_iso} fallbackText={order.created_at_relative || order.created_at} />
                                                                    )}
                                                                </div>
                                                                <div className="flex items-center gap-1">
                                                                    {!isAwaitingPayment && (
                                                                        <button
                                                                            type="button"
                                                                            onClick={(e) => {
                                                                                e.stopPropagation();
                                                                                handlePrintOrder(order, viewMode === 'kds' ? 'kitchen' : 'both');
                                                                            }}
                                                                            className="w-7 h-7 rounded-lg bg-purple-500/10 hover:bg-purple-500/20 text-purple-600 dark:text-purple-400 flex items-center justify-center cursor-pointer"
                                                                            title="Imprimir Cupom / Comanda"
                                                                            aria-label={`Imprimir pedido ${order.short_code}`}
                                                                        >
                                                                            <span className="material-symbols-outlined text-[15px]">print</span>
                                                                        </button>
                                                                    )}
                                                                    <span className="text-[10px] px-1.5 py-0.5 rounded bg-surface-hover text-text-muted font-medium">
                                                                        {order.ui_type_label || getOrderFulfillmentInfo(order).uiLabel}
                                                                    </span>
                                                                </div>
                                                            </div>

                                                            <div>
                                                                <p className="text-xs font-semibold text-text-main truncate">{order.customer_name}</p>
                                                                {order.scheduled_for && (
                                                                    <p className="inline-flex items-center gap-1 mt-0.5 mb-0.5 px-1.5 py-0.5 rounded bg-amber-500/15 text-amber-600 dark:text-amber-300 border border-amber-500/30 text-[10px] font-bold">
                                                                        <span className="material-symbols-outlined text-[12px]">event_available</span>
                                                                        Pré-reserva: {order.scheduled_for}
                                                                    </p>
                                                                )}
                                                                <p className="text-[11px] text-text-muted truncate">
                                                                    {order.delivery_address || (order.table_name ? `Mesa ${order.table_name}` : (getOrderFulfillmentInfo(order).key === 'pickup' ? 'Retirada no local' : 'Balcão'))}
                                                                </p>
                                                                {previewItems.length > 0 && (
                                                                    <div className="mt-1.5 space-y-0.5 border-t border-border-subtle/60 pt-1.5">
                                                                        {previewItems.map((it) => (
                                                                            <p key={it.id} className="text-[11px] text-text-main truncate">
                                                                                <strong className="text-purple-500 font-mono">{it.quantity}x</strong> {it.name}
                                                                            </p>
                                                                        ))}
                                                                        {(order.items?.length || 0) > 3 && (
                                                                            <p className="text-[10px] text-text-muted">+ {(order.items?.length || 0) - 3} item(ns)...</p>
                                                                        )}
                                                                    </div>
                                                                )}
                                                                {order.courier_name && (
                                                                    <p className="text-[10px] text-emerald-500 font-semibold mt-1 flex items-center gap-1">
                                                                        <span className="material-symbols-outlined text-[12px]">two_wheeler</span>
                                                                        {order.courier_name}
                                                                    </p>
                                                                )}
                                                            </div>

                                                            <div className="flex items-center justify-between pt-2 border-t border-border-subtle gap-1.5">
                                                                <div>
                                                                    <p className="text-xs font-bold text-text-main font-mono">{money(order.total_amount)}</p>
                                                                    <span className={`text-[9.5px] font-bold px-1.5 py-0.5 rounded ${
                                                                        order.is_paid
                                                                            ? 'bg-emerald-500/10 text-emerald-500'
                                                                            : isAwaitingPayment
                                                                                ? 'bg-amber-500/15 text-amber-600 dark:text-amber-400'
                                                                                : 'bg-rose-500/10 text-rose-500'
                                                                    }`}>
                                                                        {order.is_paid ? 'Pago' : isAwaitingPayment ? 'Aguard. Pgto' : 'A Cobrar'}
                                                                    </span>
                                                                </div>

                                                                {col.nextStatus && (() => {
                                                                    const cardNextStatus = (col.key === 'ready' && order.type !== 'delivery')
                                                                        ? 'delivered'
                                                                        : col.nextStatus;
                                                                    const cardNextLabel = (col.key === 'ready' && order.type !== 'delivery')
                                                                        ? 'Confirmar Retirada'
                                                                        : col.nextLabel;

                                                                    return (
                                                                        <div className="flex items-center gap-1" onClick={(e) => e.stopPropagation()}>
                                                                            {viewMode !== 'kds' && (
                                                                                <button
                                                                                    type="button"
                                                                                    onClick={() => handleRejectOrder(order)}
                                                                                    className="h-7 px-2 rounded-md border border-border-subtle text-[10px] font-semibold text-text-muted hover:text-red-500 hover:border-red-500/30 cursor-pointer"
                                                                                >
                                                                                    Recusar
                                                                                </button>
                                                                            )}
                                                                            {!isAwaitingPayment && (
                                                                                <button
                                                                                    type="button"
                                                                                    onClick={() => handleAdvanceStatus(order, cardNextStatus)}
                                                                                    className={`h-7 px-2.5 rounded-md text-[10px] font-semibold cursor-pointer ${col.nextBtnClass}`}
                                                                                >
                                                                                    {cardNextLabel}
                                                                                </button>
                                                                            )}
                                                                        </div>
                                                                    );
                                                                })()}
                                                            </div>
                                                        </div>
                                                    );
                                                })
                                            )}
                                            {colOrders.length > 0 && archivedFinishedCount > 0 && (
                                                <button
                                                    type="button"
                                                    onClick={() => setViewMode('list')}
                                                    className="w-full py-2 px-3 rounded-xl border border-dashed border-border-subtle text-center text-[11px] font-semibold text-purple-600 dark:text-purple-400 hover:bg-surface-hover cursor-pointer"
                                                >
                                                    +{archivedFinishedCount} pedido(s) de turnos anteriores na Lista
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                ) : (
                    /* Compact Table Mode */
                    <div className="flex-1 overflow-y-auto p-5 space-y-4">
                        <div className="flex items-center gap-2 flex-wrap">
                            {[
                                { key: 'all', label: 'Todos' },
                                { key: 'pending', label: 'Em Análise' },
                                { key: 'preparing', label: 'Em Preparo' },
                                { key: 'ready', label: 'Pronto' },
                                { key: 'dispatched', label: 'Em Entrega' },
                                { key: 'paid', label: 'Pagos' },
                            ].map((tab) => (
                                <button
                                    key={tab.key}
                                    type="button"
                                    onClick={() => setStatusFilter(tab.key)}
                                    className={`h-7 px-3 rounded-full text-xs font-semibold border transition-colors cursor-pointer ${
                                        statusFilter === tab.key
                                            ? 'bg-purple-600/15 text-purple-600 dark:text-purple-400 border-purple-500/30'
                                            : 'bg-surface text-text-muted border-border-subtle hover:text-text-main'
                                    }`}
                                >
                                    {tab.label}
                                </button>
                            ))}
                        </div>

                        <div className="bg-surface border border-border-subtle rounded-xl overflow-hidden">
                            <table className="w-full text-left border-collapse">
                                <thead>
                                    <tr className="border-b border-border-subtle bg-black/5 dark:bg-black/20 text-[11px] font-bold text-text-muted uppercase">
                                        <th className="px-4 py-2.5">Pedido</th>
                                        <th className="px-4 py-2.5">Cliente</th>
                                        <th className="px-4 py-2.5">Tipo</th>
                                        <th className="px-4 py-2.5">Status</th>
                                        <th className="px-4 py-2.5">Total</th>
                                        <th className="px-4 py-2.5 text-right">Ações</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border-subtle">
                                    {filteredOrders.map((order) => (
                                        <tr
                                            key={order.id}
                                            onClick={() => setSelectedOrder(order)}
                                            className="hover:bg-surface-hover cursor-pointer transition-colors"
                                        >
                                            <td className="px-4 py-2.5 text-xs font-bold text-primary font-mono">#{order.short_code}</td>
                                            <td className="px-4 py-2.5 text-xs text-text-main font-medium">{order.customer_name}</td>
                                            <td className="px-4 py-2.5 text-xs text-text-muted font-semibold">{order.ui_type_label || getOrderFulfillmentInfo(order).uiLabel}</td>
                                            <td className="px-4 py-2.5"><StatusBadge status={order.status} statusConfig={statusConfig} /></td>
                                            <td className="px-4 py-2.5 text-xs font-bold text-emerald-500 font-mono">{money(order.total_amount)}</td>
                                            <td className="px-4 py-2.5 text-right text-xs text-purple-600 dark:text-purple-400 font-semibold">Detalhes</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}
            </div>
            {printFeedback && (
                <div className={`fixed bottom-6 right-6 z-[10060] px-4 py-3 rounded-xl border text-xs font-bold shadow-2xl flex items-center gap-2 ${
                    printFeedback.type === 'success'
                        ? 'bg-emerald-950/90 border-emerald-500/40 text-emerald-300'
                        : 'bg-red-950/90 border-red-500/40 text-red-300'
                }`}>
                    <span className="material-symbols-outlined text-[18px]">
                        {printFeedback.type === 'success' ? 'print' : 'error'}
                    </span>
                    <span>{printFeedback.text}</span>
                </div>
            )}

            <OrderDetailsModal
                order={selectedOrder}
                couriers={couriers}
                tables={tables}
                onClose={() => setSelectedOrder(null)}
                onDeleteOrder={(ord) => {
                    setSelectedOrder(null);
                    setOrderToDelete(ord);
                }}
                onCancelRefundOrder={(ord) => {
                    setSelectedOrder(null);
                    setOrderToCancelRefund(ord);
                }}
                onReceivePayment={(ord) => {
                    setSelectedOrder(null);
                    setOrderToPay(ord);
                }}
                onTransferToTable={(ord) => {
                    setSelectedOrder(null);
                    setOrderToTransferTable(ord);
                }}
                onAssignCourier={handleAssignCourier}
                onAdvanceStatus={handleAdvanceStatus}
                onPrintOrder={handlePrintOrder}
                onPrintBill={handlePrintOrderBill}
                printingOrderId={printingOrderId}
                t={t}
                statusConfig={statusConfig}
                typeConfig={typeConfig}
                formatCurrency={formatCurrency}
            />

            <PinDeleteConfirmModal
                isOpen={!!orderToDelete}
                onClose={() => setOrderToDelete(null)}
                title="Apagar Pedido (PIN)"
                targetLabel={orderToDelete ? `Pedido #${orderToDelete.short_code || String(orderToDelete.id || '').slice(0, 6)} — ${orderToDelete.customer_name || 'Cliente'}` : ''}
                endpoint={orderToDelete ? `/orders/${orderToDelete.id}/delete-with-pin` : null}
            />

            <ReceiveOrderPaymentModal
                isOpen={!!orderToPay}
                onClose={() => setOrderToPay(null)}
                order={orderToPay}
            />

            <CancelRefundOrderModal
                isOpen={!!orderToCancelRefund}
                order={orderToCancelRefund}
                onClose={() => setOrderToCancelRefund(null)}
                formatCurrency={formatCurrency}
                onSuccessMessage={(text) => {
                    setPrintFeedback({ type: 'success', text });
                    setTimeout(() => setPrintFeedback(null), 5000);
                }}
            />

            {orderToTransferTable && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-xs"
                    onClick={() => !transferringTableId && setOrderToTransferTable(null)}
                    role="dialog"
                    aria-modal="true"
                >
                    <div
                        className="bg-surface w-full max-w-lg rounded-2xl border border-border-subtle shadow-2xl overflow-hidden"
                        onClick={(e) => e.stopPropagation()}
                    >
                        <div className="px-5 py-4 border-b border-border-subtle bg-surface-card flex items-center justify-between gap-2">
                            <div className="flex items-center gap-2.5">
                                <span className="material-symbols-outlined text-teal-600 dark:text-teal-400 text-[22px]">table_restaurant</span>
                                <div>
                                    <h3 className="text-sm font-black text-text-main">
                                        Transferir Pedido #{orderToTransferTable.short_code} para Mesa
                                    </h3>
                                    <p className="text-[11px] text-text-muted">
                                        Escolha a mesa onde o cliente vai sentar (livre ou já ocupada)
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                disabled={Boolean(transferringTableId)}
                                onClick={() => setOrderToTransferTable(null)}
                                className="w-8 h-8 rounded-lg border border-border-subtle text-text-muted hover:text-text-main flex items-center justify-center cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[18px]">close</span>
                            </button>
                        </div>

                        <div className="p-5 space-y-4">
                            <div className="p-3 rounded-xl bg-surface-card border border-border-subtle text-xs flex items-center justify-between gap-3">
                                <div className="min-w-0">
                                    <p className="font-bold text-text-main truncate">{orderToTransferTable.customer_name}</p>
                                    <p className="text-text-muted truncate">
                                        {(orderToTransferTable.items_summary || []).join(' • ') || `${orderToTransferTable.items_count} item(ns)`}
                                    </p>
                                </div>
                                <span className="font-mono font-black text-text-main shrink-0">
                                    {formatCurrency(orderToTransferTable.total_amount)}
                                </span>
                            </div>

                            {orderToTransferTable.is_paid && (
                                <div className="p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-xs text-emerald-700 dark:text-emerald-300 flex items-start gap-2">
                                    <span className="material-symbols-outlined text-[18px] shrink-0 mt-0.5">verified</span>
                                    <div>
                                        <p className="font-bold">Pedido já está pago ({formatCurrency(orderToTransferTable.total_amount)})</p>
                                        <p className="text-[11px] opacity-90 mt-0.5">
                                            Ao transferir para a mesa, esse valor fica registrado como já quitado e <strong>não será cobrado novamente</strong> quando você fechar a conta da mesa.
                                        </p>
                                    </div>
                                </div>
                            )}

                            <div className="grid grid-cols-2 sm:grid-cols-3 gap-2 max-h-64 overflow-y-auto pr-1">
                                {tables.map((tbl) => {
                                    const isOccupied = tbl.status === 'occupied';
                                    const isBusy = transferringTableId === tbl.id;

                                    return (
                                        <button
                                            key={tbl.id}
                                            type="button"
                                            disabled={Boolean(transferringTableId)}
                                            onClick={() => handleTransferOrderToTable(orderToTransferTable, tbl)}
                                            className={`p-3 rounded-xl border text-left transition-all cursor-pointer disabled:opacity-50 ${
                                                isOccupied
                                                    ? 'bg-purple-500/10 border-purple-500/30 hover:border-purple-500/60'
                                                    : 'bg-surface-card border-border-subtle hover:border-teal-500/60 hover:bg-teal-500/5'
                                            }`}
                                        >
                                            <div className="flex items-center justify-between gap-1">
                                                <span className="text-xs font-black text-text-main truncate">{tbl.name}</span>
                                                <span className={`text-[9px] font-black uppercase px-1.5 py-0.5 rounded-full ${
                                                    isOccupied
                                                        ? 'bg-purple-500/20 text-purple-600 dark:text-purple-300'
                                                        : 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                                }`}>
                                                    {isOccupied ? 'Ocupada' : 'Livre'}
                                                </span>
                                            </div>
                                            <p className="text-[10px] text-text-muted mt-1">
                                                {isBusy ? 'Transferindo...' : (isOccupied ? 'Juntar à comanda' : 'Abrir esta mesa')}
                                            </p>
                                        </button>
                                    );
                                })}
                            </div>

                            <div className="pt-2 border-t border-border-subtle flex justify-end">
                                <button
                                    type="button"
                                    disabled={Boolean(transferringTableId)}
                                    onClick={() => setOrderToTransferTable(null)}
                                    className="h-8 px-3.5 rounded-lg border border-border-subtle text-xs font-semibold text-text-main cursor-pointer"
                                >
                                    Cancelar
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {orderToDispatch && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-xs"
                    onClick={() => setOrderToDispatch(null)}
                    role="dialog"
                    aria-modal="true"
                >
                    <div
                        className="bg-surface w-full max-w-md rounded-2xl border border-border-subtle shadow-2xl overflow-hidden"
                        onClick={(e) => e.stopPropagation()}
                    >
                        <div className="px-5 py-4 border-b border-border-subtle bg-surface-card flex items-center justify-between gap-2">
                            <div className="flex items-center gap-2">
                                <span className="material-symbols-outlined text-emerald-600 dark:text-emerald-400 text-[20px]">two_wheeler</span>
                                <div>
                                    <h3 className="text-sm font-black text-text-main">
                                        Despachar Tele #{orderToDispatch.short_code}
                                    </h3>
                                    <p className="text-[11px] text-text-muted">
                                        Escolha o motoboy para receber o endereço e vir buscar
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setOrderToDispatch(null)}
                                className="w-8 h-8 rounded-lg border border-border-subtle text-text-muted hover:text-text-main flex items-center justify-center cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[18px]">close</span>
                            </button>
                        </div>

                        <div className="p-5 space-y-3">
                            <div className="p-3 rounded-xl bg-surface-card border border-border-subtle text-xs space-y-0.5">
                                <p className="font-bold text-text-main">{orderToDispatch.customer_name}</p>
                                <p className="text-text-muted">{orderToDispatch.delivery_address || 'Endereço não informado'}</p>
                                {orderToDispatch.neighborhood && (
                                    <p className="text-[11px] font-bold text-purple-600 dark:text-purple-400 uppercase">{orderToDispatch.neighborhood}</p>
                                )}
                            </div>

                            <div className="space-y-2">
                                {couriers.map((c) => (
                                    <button
                                        key={c.id}
                                        type="button"
                                        onClick={() => handleAssignCourier(orderToDispatch.id, c.id)}
                                        className="w-full px-3.5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-xs font-bold flex items-center justify-between gap-2 cursor-pointer shadow-xs"
                                    >
                                        <span className="flex items-center gap-2">
                                            <span className="material-symbols-outlined text-[18px]">two_wheeler</span>
                                            <span>{c.name}</span>
                                        </span>
                                        <span className="text-[10px] opacity-90">Enviar WhatsApp →</span>
                                    </button>
                                ))}
                            </div>

                            <div className="pt-2 border-t border-border-subtle flex items-center justify-between gap-2">
                                <button
                                    type="button"
                                    onClick={() => {
                                        const ord = orderToDispatch;
                                        setOrderToDispatch(null);
                                        router.post(`/orders/${ord.id}/status`, { status: 'dispatched' }, { preserveScroll: true });
                                    }}
                                    className="text-xs font-semibold text-text-muted hover:text-text-main underline cursor-pointer"
                                >
                                    Despachar sem vincular motoboy
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setOrderToDispatch(null)}
                                    className="h-8 px-3 rounded-lg border border-border-subtle text-xs font-semibold text-text-main cursor-pointer"
                                >
                                    Cancelar
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            )}

            <CallCourierModal
                isOpen={isCallCourierOpen}
                onClose={() => setIsCallCourierOpen(false)}
                couriers={couriers}
                activeDeliveryOrders={activeDeliveryOrders}
                onSent={(data) => {
                    if (data?.sent) {
                        setPrintFeedback({
                            type: 'success',
                            text: `WhatsApp enviado para ${data.courier?.name || 'o motoboy'}!`,
                        });
                        setTimeout(() => setPrintFeedback(null), 4000);
                    }
                }}
            />

            {receiptPrintOrder && (
                <ReceiptPrint order={receiptPrintOrder} paperWidth={paperWidth} />
            )}
            {kitchenPrintOrder && (
                <KitchenReceiptPrint order={kitchenPrintOrder} paperWidth={paperWidth} />
            )}
        </AppLayout>
    );
}

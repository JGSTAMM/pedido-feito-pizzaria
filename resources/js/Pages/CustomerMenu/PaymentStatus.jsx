import { Link, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import useI18n from '@/hooks/useI18n';
import { usePaymentStatusPolling } from './hooks/usePaymentStatusPolling';
import { luccheseMenuTheme } from './theme/luccheseMenuTheme';
import { menuPath } from './utils/menuHelpers';
import { resolveStatusKey, resolveActiveStep, getStatusConfig } from './utils/orderStatusHelpers';

// Components
import TabStatus from './components/checkout/TabStatus';
import TabOrder from './components/checkout/TabOrder';
import TabPayment from './components/checkout/TabPayment';

export default function PaymentStatus() {
    const { t, formatCurrency } = useI18n();
    const { orderId, orderDetail, qrTable, whatsappSupportNumber, storeName } = usePage().props;
    const { status, paymentData, isLoading, error } = usePaymentStatusPolling(orderId);
    const isTableComandaOrder = orderDetail?.type === 'salon' || orderDetail?.source_channel === 'table_qr';
    const tableLabel = orderDetail?.table_name || qrTable?.name || '';

    const [activeTab, setActiveTab] = useState('status'); // 'status', 'order', 'payment'

    const statusKey = useMemo(() => resolveStatusKey(status), [status]);
    const activeStep = useMemo(() => resolveActiveStep(statusKey), [statusKey]);
    const statusCfg = useMemo(() => {
        const isOnlinePaid = paymentData?.paymentMethodOnline || orderDetail.payment_method_online;
        const config = getStatusConfig(t, isOnlinePaid);
        return config[statusKey] ?? config.awaiting_payment;
    }, [statusKey, t, paymentData, orderDetail]);

    const pixQrCode = paymentData?.pixQrCode ?? orderDetail.pix_qr_code ?? null;
    const pixQrCodeBase64 = paymentData?.pixQrCodeBase64 ?? orderDetail.pix_qr_code_base64 ?? null;

    // Fallback pra exibição: code do polling > code initial > fallback slice id
    const displayCode = paymentData?.orderCode
        ? `#${paymentData.orderCode}`
        : (orderDetail?.short_code ? `#${orderDetail.short_code}` : `#${String(orderId).slice(0, 5).toUpperCase()}`);

    const whatsappConfirmUrl = useMemo(() => {
        const cleanPhone = String(whatsappSupportNumber || '').replace(/\D+/g, '');
        if (!cleanPhone || isTableComandaOrder) return null;
        const normalizedPhone = (cleanPhone.length >= 10 && cleanPhone.length <= 11 && !cleanPhone.startsWith('55'))
            ? `55${cleanPhone}`
            : cleanPhone;
        const customerLabel = orderDetail?.customer_name ? ` (${orderDetail.customer_name})` : '';
        const prefill = `Oi! Acabei de fazer o pedido ${displayCode} pelo site${customerLabel}. Pode confirmar e me mandar o acompanhamento?`;
        return `https://wa.me/${normalizedPhone}?text=${encodeURIComponent(prefill)}`;
    }, [whatsappSupportNumber, isTableComandaOrder, displayCode, orderDetail?.customer_name]);

    return (
        <main className="min-h-screen bg-[#0D0D12] text-white flex flex-col">

            {/* Header / Nav */}
            <header className={`${luccheseMenuTheme.glass} sticky top-0 z-30 flex items-center justify-between px-6 py-4 border-b border-white/5`}>
                <div className="flex items-center gap-4">
                    <Link 
                        href={menuPath('/orders')} 
                        className="flex h-10 w-10 items-center justify-center rounded-full bg-white/5 hover:bg-white/10 transition-colors"
                        aria-label={t('digital_menu.identity.back_action')}
                    >
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                            <path d="M15 18l-6-6 6-6" />
                        </svg>
                    </Link>
                    <div>
                        <h1 className="text-xl font-black italic tracking-tight">{t('digital_menu.payment.details_header')}</h1>
                        <div className="flex items-center gap-2">
                            <p className="text-xs font-bold text-primary tracking-widest">{displayCode}</p>
                            <span className="w-1 h-1 rounded-full bg-white/20"></span>
                            <p className="text-xs text-white/40">{orderDetail.created_at_formatted}</p>
                        </div>
                    </div>
                </div>
            </header>

            <div className="flex-1 w-full max-w-lg mx-auto p-4 pb-24">

                {/* Status Hero Card */}
                <div className={`rounded-3xl border p-6 text-center shadow-lg mb-6 ${statusCfg.bg}`}>
                    <div className="text-4xl mb-3">{statusCfg.icon}</div>
                    {isTableComandaOrder && tableLabel && (
                        <div className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-500/20 border border-emerald-400/35 text-emerald-200 text-xs font-black uppercase tracking-wider mb-3">
                            <span className="material-symbols-outlined text-[15px]">table_restaurant</span>
                            {tableLabel} • Comanda
                        </div>
                    )}
                    <h1 className={`text-[22px] font-black leading-tight ${statusCfg.color}`}>{statusCfg.label}</h1>
                    {isTableComandaOrder && (
                        <p className="text-xs text-white/75 mt-2 leading-relaxed">
                            Pedido enviado para a cozinha! O valor foi lançado na comanda{tableLabel ? ` da ${tableLabel}` : ''} para pagamento no final.
                        </p>
                    )}

                    {isLoading && (
                        <div className="flex items-center justify-center gap-2 mt-3" aria-live="polite">
                            <div className="w-3 h-3 rounded-full border-2 border-t-transparent border-emerald-400 animate-spin" aria-hidden="true" />
                            <span className="text-xs text-white/50 font-medium">{t('digital_menu.payment.polling_loading')}</span>
                        </div>
                    )}
                    {error && <p className="text-xs text-red-300 mt-3 font-medium bg-red-900/20 py-2 px-3 rounded-lg inline-block" aria-live="assertive">{t('digital_menu.payment.polling_error')}</p>}

                    {isTableComandaOrder && (
                        <Link
                            href={menuPath('')}
                            className="mt-5 inline-flex items-center justify-center gap-2 rounded-full bg-primary px-6 py-3 text-xs font-black uppercase tracking-widest text-[#0D0D12] hover:bg-primary-dark transition-all shadow-[0_0_20px_rgba(90,90,246,0.3)]"
                        >
                            <span className="material-symbols-outlined text-[16px]">add_circle</span>
                            Pedir mais itens{tableLabel ? ` • ${tableLabel}` : ''}
                        </Link>
                    )}
                </div>

                {/* WhatsApp 1-Click Confirmation & Live Updates CTA */}
                {whatsappConfirmUrl && statusKey !== 'cancelled' && statusKey !== 'rejected' && (
                    <section className="rounded-3xl border border-emerald-500/35 bg-emerald-950/40 p-5 mb-6 flex flex-col gap-3">
                        <div className="flex items-start gap-3">
                            <div className="w-10 h-10 rounded-2xl bg-emerald-500/20 border border-emerald-400/35 flex items-center justify-center shrink-0 text-emerald-300">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                    <path d="M12.031 2C6.508 2 2.025 6.483 2.025 12.006c0 1.766.461 3.49 1.337 5.012L2 22l5.118-1.342a9.97 9.97 0 0 0 4.913 1.29h.004c5.522 0 10.006-4.484 10.006-10.007C22.041 6.483 17.554 2 12.031 2Zm5.839 14.129c-.248.698-1.448 1.335-2.01 1.418-.522.078-1.183.111-1.91-.12-.442-.141-1.01-.328-1.737-.642-3.058-1.32-5.055-4.398-5.207-4.601-.152-.203-1.242-1.653-1.242-3.154 0-1.5.786-2.238 1.066-2.543.279-.305.61-.381.813-.381.203 0 .406.002.584.011.188.009.439-.071.686.524.254.61.864 2.11.94 2.262.076.152.127.33.025.533-.102.203-.152.33-.305.508-.152.178-.32.398-.457.534-.152.152-.31.317-.133.622.178.305.789 1.302 1.694 2.109 1.164 1.038 2.145 1.36 2.45 1.512.305.152.482.127.66-.076.178-.203.762-.89.965-1.195.203-.305.406-.254.686-.152.279.102 1.778.838 2.083.99.305.152.508.229.584.356.076.127.076.737-.172 1.435Z" />
                                </svg>
                            </div>
                            <div className="min-w-0">
                                <h2 className="text-sm font-black text-white leading-snug">
                                    Confirme e acompanhe no WhatsApp
                                </h2>
                                <p className="text-xs text-emerald-100/85 mt-1 leading-relaxed">
                                    Envie seu pedido <strong className="text-white">{displayCode}</strong> no WhatsApp da {storeName || 'loja'} — nossa assistente confirma na hora e te avisa em cada etapa.
                                </p>
                            </div>
                        </div>
                        <a
                            href={whatsappConfirmUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="w-full inline-flex items-center justify-center gap-2 rounded-2xl bg-emerald-500 hover:bg-emerald-400 text-[#052e16] font-black text-xs uppercase tracking-wider py-3.5 px-4 transition-colors shadow-md"
                        >
                            <span>Enviar pedido {displayCode} no WhatsApp</span>
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                <path d="M5 12h14" />
                                <path d="m12 5 7 7-7 7" />
                            </svg>
                        </a>
                    </section>
                )}

                {/* Tabs Navigation */}
                <div className="flex p-1 bg-white/5 rounded-2xl mb-6 border border-white/5" role="tablist">
                    {[
                        { id: 'status', icon: 'location_on', label: t('digital_menu.payment.status_tab') },
                        { id: 'order', icon: 'receipt_long', label: t('digital_menu.payment.order_tab') },
                        { id: 'payment', icon: 'payments', label: t('digital_menu.payment.payment_tab') }
                    ].map(tab => (
                        <button
                            key={tab.id}
                            role="tab"
                            id={`${tab.id}-tab`}
                            aria-selected={activeTab === tab.id}
                            aria-controls={`${tab.id}-panel`}
                            onClick={() => setActiveTab(tab.id)}
                            className={`flex-1 flex flex-col items-center justify-center py-2.5 rounded-xl text-xs font-bold transition-all ${activeTab === tab.id
                                    ? 'bg-white/10 text-white shadow-sm border border-white/5'
                                    : 'text-white/40 hover:text-white/80 hover:bg-white/5'
                                }`}
                        >
                            <span className="material-symbols-outlined text-[18px] mb-0.5">{tab.icon}</span>
                            {tab.label}
                        </button>
                    ))}
                </div>

                {/* Tab Content */}
                <div className="min-h-[300px]">
                    {activeTab === 'status' && (
                        <div id="status-panel" role="tabpanel" aria-labelledby="status-tab">
                            <TabStatus
                                activeStep={activeStep}
                                statusKey={statusKey}
                                pixQrCode={pixQrCode}
                                pixQrCodeBase64={pixQrCodeBase64}
                                t={t}
                            />
                        </div>
                    )}

                    {activeTab === 'order' && (
                        <div id="order-panel" role="tabpanel" aria-labelledby="order-tab">
                            <TabOrder
                                orderDetail={orderDetail}
                                formatCurrency={formatCurrency}
                                t={t}
                            />
                        </div>
                    )}

                    {activeTab === 'payment' && (
                        <div id="payment-panel" role="tabpanel" aria-labelledby="payment-tab">
                            <TabPayment
                                statusKey={statusKey}
                                paymentData={paymentData}
                                orderDetail={orderDetail}
                                formatCurrency={formatCurrency}
                                t={t}
                            />
                        </div>
                    )}
                </div>

            </div>

        </main>
    );
}

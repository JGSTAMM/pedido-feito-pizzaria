import { Link, usePage } from '@inertiajs/react';
import useI18n from '@/hooks/useI18n';
import { useCart } from './hooks/useCart';
import { useCheckout } from './hooks/useCheckout';
import { useDigitalMenuQuery } from './hooks/useDigitalMenuQuery';
import CheckoutFormPremium from './components/checkout/CheckoutFormPremium';
import StoreClosedBanner from './components/shared/StoreClosedBanner';
import { luccheseMenuTheme } from './theme/luccheseMenuTheme';
import { menuPath } from './utils/menuHelpers';
import { useEffect, useState } from 'react';
import { initMetaPixel, trackPixelEvent } from '@/utils/metaPixel';

export default function Checkout() {
    const { t, formatCurrency } = useI18n();
    const { checkoutEndpoint, storeAvailability, storeSetting, qrTable } = usePage().props;
    const { items, clearCart, cartTotal, cartItemCount } = useCart();

    const [couponInput, setCouponInput] = useState('');
    const [appliedCoupon, setAppliedCoupon] = useState(null);
    const [couponError, setCouponError] = useState('');
    const [isValidatingCoupon, setIsValidatingCoupon] = useState(false);
    const [scheduleEnabled, setScheduleEnabled] = useState(false);
    const [customerLoyalty, setCustomerLoyalty] = useState(null);
    const [useCashback, setUseCashback] = useState(false);

    const { data: catalogData, isLoading: isCatalogLoading, error: catalogLoadFailed, refetch: retryLoadCatalog } = useDigitalMenuQuery();
    const rawAvailability = catalogData?.store_availability ?? storeAvailability ?? null;
    const canOrderOnQrTable = rawAvailability
        ? Boolean(rawAvailability.is_accepting_table_qr ?? rawAvailability.is_cash_register_open)
        : true;
    const effectiveAvailability = qrTable && rawAvailability
        ? {
            ...rawAvailability,
            is_accepting_orders: canOrderOnQrTable,
            reason: canOrderOnQrTable ? null : 'cash_register_closed',
            message: canOrderOnQrTable ? null : rawAvailability.message,
        }
        : rawAvailability;
    const isStoreClosed = Boolean(effectiveAvailability && !effectiveAvailability.is_accepting_orders);

    const {
        formValues,
        fieldErrors,
        submitError,
        isSubmitting,
        isCartEmpty,
        updateField,
        handleSubmit,
        handleCreditCardToken,
        handleCreditCardError,
    } = useCheckout({ items, clearCart, t, qrTable });

    const neighborhoods = catalogData?.neighborhoods || [];
    let deliveryFee = 0;
    if (formValues.fulfillmentType === 'delivery') {
        if (formValues.neighborhoodId === 'custom') {
            deliveryFee = 15;
        } else if (formValues.neighborhoodId) {
            const foundNode = neighborhoods.find(n => String(n.id) === String(formValues.neighborhoodId));
            if (foundNode) {
                deliveryFee = Number(foundNode.delivery_fee) || 0;
            }
        }
    }
    const couponDiscount = appliedCoupon ? Number(appliedCoupon.discount || 0) : 0;
    const availableCashback = customerLoyalty?.cashback_balance_reais || 0;
    const preCashbackTotal = Math.max(0, cartTotal + deliveryFee - couponDiscount);
    const cashbackDiscount = useCashback ? Math.min(availableCashback, preCashbackTotal) : 0;
    const grandTotal = Math.max(0.01, preCashbackTotal - cashbackDiscount);
    const cashbackPct = storeSetting?.cashback_enabled ? Number(storeSetting?.cashback_percentage ?? 5) : 0;
    const cashbackEarned = cashbackPct > 0 ? (grandTotal * cashbackPct) / 100 : 0;

    useEffect(() => {
        if (storeSetting?.meta_pixel_id) {
            initMetaPixel(storeSetting.meta_pixel_id);
            if (items.length > 0) {
                trackPixelEvent('InitiateCheckout', {
                    currency: 'BRL',
                    value: Number(grandTotal.toFixed(2)),
                    num_items: cartItemCount,
                });
            }
        }
    }, [storeSetting?.meta_pixel_id]);

    useEffect(() => {
        const cleanPhone = (formValues.customerPhone || '').replace(/\D+/g, '');
        if (cleanPhone.length >= 10) {
            fetch(`/api/digital-menu/customer-loyalty?phone=${cleanPhone}`)
                .then(r => r.json())
                .then(data => {
                    if (data?.loyalty) {
                        setCustomerLoyalty(data.loyalty);
                    } else {
                        setCustomerLoyalty(null);
                        setUseCashback(false);
                        updateField('useCashback', false);
                    }
                })
                .catch(() => {});
        } else {
            setCustomerLoyalty(null);
            setUseCashback(false);
            updateField('useCashback', false);
        }
    }, [formValues.customerPhone]);

    // Abandoned Cart Heartbeat
    useEffect(() => {
        if (items.length === 0) return;
        const sessId = typeof window !== 'undefined'
            ? (sessionStorage.getItem('cart_session_id') || `sess_${Date.now()}_${Math.random().toString(36).slice(2, 7)}`)
            : 'sess_default';
        if (typeof window !== 'undefined') sessionStorage.setItem('cart_session_id', sessId);
        updateField('sessionId', sessId);

        const timer = setTimeout(() => {
            fetch('/api/digital-menu/cart-heartbeat', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({
                    session_id: sessId,
                    customer_name: formValues.customerName || null,
                    customer_phone: formValues.customerPhone || null,
                    items: items.map(i => ({ id: i.id, name: i.name, quantity: i.quantity, price: i.price })),
                    total_amount: grandTotal,
                    current_step: 'checkout',
                }),
            }).catch(() => {});
        }, 1000);

        return () => clearTimeout(timer);
    }, [items, formValues.customerName, formValues.customerPhone, grandTotal]);

    // UTM tracking from URL
    useEffect(() => {
        if (typeof window !== 'undefined') {
            const params = new URLSearchParams(window.location.search);
            const utm = params.get('utm_campaign');
            if (utm) {
                sessionStorage.setItem('utm_campaign', utm);
                updateField('utmCampaign', utm);
            } else {
                const saved = sessionStorage.getItem('utm_campaign');
                if (saved) updateField('utmCampaign', saved);
            }
        }
    }, []);

    const handleApplyCoupon = async () => {
        if (!couponInput.trim() || isValidatingCoupon) return;
        setCouponError('');
        setIsValidatingCoupon(true);
        try {
            const res = await fetch('/api/digital-menu/validate-coupon', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ code: couponInput.trim(), subtotal: cartTotal, delivery_fee: deliveryFee }),
            });
            const data = await res.json();
            if (!res.ok || !data.valid) {
                setAppliedCoupon(null);
                setCouponError(data.message || 'Cupom inválido.');
            } else {
                setAppliedCoupon({ code: data.coupon.code, discount: data.discount });
                updateField('couponCode', data.coupon.code);
            }
        } catch {
            setCouponError('Erro ao validar cupom.');
        } finally {
            setIsValidatingCoupon(false);
        }
    };

    return (
        <main className="min-h-screen bg-[#0D0D12] text-white pb-20">
            <header className={`${luccheseMenuTheme.glass} sticky top-0 z-30 flex items-center gap-4 px-6 py-4 border-b border-white/5`}>
                <Link 
                    href={menuPath('/cart')} 
                    className="flex h-10 w-10 items-center justify-center rounded-full bg-white/5 hover:bg-white/10 transition-colors"
                    aria-label={t('digital_menu.common.back')}
                >
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round"><path d="M15 18l-6-6 6-6" /></svg>
                </Link>
                <div>
                    <h1 className="text-xl font-black italic tracking-tight">
                        {qrTable ? `Pedido — ${qrTable.name}` : t('digital_menu.checkout.title')}
                    </h1>
                    <p className="text-xs font-bold text-primary tracking-widest uppercase">
                        {qrTable ? 'Comanda direta para a cozinha' : t('digital_menu.checkout.subtitle')}
                    </p>
                </div>
            </header>

            <div className="mx-auto max-w-lg px-4 py-8 space-y-6">
                <StoreClosedBanner storeAvailability={effectiveAvailability} />

                <div className={`${luccheseMenuTheme.glass} rounded-3xl p-6 relative animate-in fade-in zoom-in-95 duration-500`}>
                    <div className="absolute top-0 right-0 p-4 opacity-5 pointer-events-none">
                        <span className="material-symbols-outlined text-8xl">shopping_cart_checkout</span>
                    </div>

                    <h2 className="text-[11px] font-black uppercase tracking-[0.2em] text-primary italic mb-6">
                        {t('digital_menu.checkout.order_info')}
                    </h2>

                    <CheckoutFormPremium
                        formValues={formValues}
                        fieldErrors={fieldErrors}
                        submitError={submitError}
                        isCatalogLoading={isCatalogLoading}
                        catalogLoadFailed={catalogLoadFailed}
                        retryLoadCatalog={retryLoadCatalog}
                        updateField={updateField}
                        setFulfillmentType={(type) => updateField('fulfillmentType', type)}
                        neighborhoods={catalogData?.neighborhoods || []}
                        tables={catalogData?.tables || []}
                        storeSetting={catalogData?.storeSetting}
                        qrTable={qrTable}
                        handleSubmit={(e) => {
                            if (isStoreClosed) {
                                e?.preventDefault?.();
                                return;
                            }
                            handleSubmit(e);
                        }}
                        handleCreditCardToken={handleCreditCardToken}
                        handleCreditCardError={handleCreditCardError}
                        totalAmount={grandTotal}
                    />
                </div>

                <div className={`${luccheseMenuTheme.glass} rounded-3xl p-6 mt-8 space-y-4 animate-in slide-in-from-bottom-4 duration-500 delay-100 fill-mode-both`}>
                    <div className="flex items-center justify-between mb-4">
                        <h3 className="text-[11px] font-black uppercase tracking-[0.2em] text-primary italic">{t('digital_menu.checkout.summary')}</h3>
                        <Link
                            href={menuPath('')}
                            className="flex items-center gap-1.5 text-[10px] font-black text-primary hover:text-primary-hover uppercase tracking-widest transition-colors"
                        >
                            <span className="material-symbols-outlined text-[14px]">add_circle</span>
                            {t('digital_menu.checkout.add_more_items') || 'Mais itens'}
                        </Link>
                    </div>

                    <div className="space-y-4 mb-6 pt-2">
                        {items.map((item) => (
                            <div key={item.id} className="flex justify-between items-start gap-3 text-sm">
                                <div className="flex flex-col gap-1 flex-1">
                                    <span className="text-white font-semibold leading-tight">
                                        <span className="text-primary mr-1">{item.quantity}x</span> {item.name}
                                    </span>
                                    {item.observation && (
                                        <div className="mt-1 flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-amber-500/10 border border-amber-500/50 text-[10px] text-amber-500 font-black uppercase tracking-wider w-fit">
                                            <span className="material-symbols-outlined text-[12px]">info</span>
                                            {item.observation}
                                        </div>
                                    )}
                                </div>
                                <span className="text-text-muted whitespace-nowrap font-bold">
                                    {formatCurrency(item.price * item.quantity)}
                                </span>
                            </div>
                        ))}
                    </div>

                    <div className="flex items-center justify-between text-sm font-bold text-text-muted border-t border-white/5 pt-4">
                        <span>{t('digital_menu.cart.subtotal')} ({t('digital_menu.cart.items_count', { count: cartItemCount })})</span>
                        <span>{formatCurrency(cartTotal)}</span>
                    </div>

                    {!qrTable && (
                        <div className="flex items-center justify-between text-sm font-bold text-text-muted">
                            <span>{t('digital_menu.checkout.delivery_fee')}</span>
                            {formValues.fulfillmentType === 'delivery' ? (
                                <span className={deliveryFee > 0 ? "text-white" : "text-emerald-400"}>
                                    {deliveryFee > 0 ? formatCurrency(deliveryFee) : t('digital_menu.checkout.to_calculate')}
                                </span>
                            ) : (
                                <span className="text-emerald-400">{t('digital_menu.checkout.free')}</span>
                            )}
                        </div>
                    )}

                    {/* Cupom de Desconto & Pedido Agendado */}
                    <div className="pt-3 border-t border-white/5 space-y-2.5">
                        <div className="flex gap-2">
                            <input
                                type="text"
                                value={couponInput}
                                onChange={(e) => setCouponInput(e.target.value.toUpperCase())}
                                placeholder="Cupom de desconto (ex: VOLTA10)"
                                className="flex-1 h-9 px-3 rounded-xl bg-white/5 border border-white/10 text-xs text-white font-mono uppercase placeholder-white/40"
                            />
                            <button
                                type="button"
                                onClick={handleApplyCoupon}
                                disabled={isValidatingCoupon}
                                className="h-9 px-3.5 rounded-xl bg-primary/20 hover:bg-primary/30 text-primary border border-primary/30 text-xs font-bold cursor-pointer"
                            >
                                {isValidatingCoupon ? '...' : 'Aplicar'}
                            </button>
                        </div>
                        {couponError && <p className="text-[11px] text-red-400 font-semibold">{couponError}</p>}
                        {appliedCoupon && (
                            <div className="flex items-center justify-between text-xs text-emerald-400 font-bold">
                                <span>Cupom {appliedCoupon.code} aplicado</span>
                                <span>-{formatCurrency(couponDiscount)}</span>
                            </div>
                        )}

                        {/* Saldo de Cashback Disponível para Resgate */}
                        {customerLoyalty && customerLoyalty.cashback_balance_reais > 0 && (
                            <div className="p-3 rounded-xl bg-purple-500/10 border border-purple-500/20 flex items-center justify-between text-xs">
                                <label className="flex items-center gap-2 cursor-pointer text-white">
                                    <input
                                        type="checkbox"
                                        checked={useCashback}
                                        onChange={(e) => {
                                            setUseCashback(e.target.checked);
                                            updateField('useCashback', e.target.checked);
                                        }}
                                        className="w-4 h-4 rounded text-purple-600 focus:ring-purple-500"
                                    />
                                    <span>Usar meu saldo de Cashback</span>
                                </label>
                                <span className="font-mono font-bold text-emerald-400">
                                    {useCashback ? `-${formatCurrency(cashbackDiscount)}` : `Disponível: ${formatCurrency(customerLoyalty.cashback_balance_reais)}`}
                                </span>
                            </div>
                        )}

                        {!qrTable && (
                            <div className="flex items-center justify-between pt-1">
                                <label className="flex items-center gap-2 text-xs text-white/80 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={scheduleEnabled}
                                        onChange={(e) => {
                                            setScheduleEnabled(e.target.checked);
                                            if (!e.target.checked) updateField('scheduledFor', '');
                                        }}
                                        className="w-3.5 h-3.5 rounded"
                                    />
                                    Agendar entrega / retirada
                                </label>
                                {scheduleEnabled && (
                                    <input
                                        type="datetime-local"
                                        value={formValues.scheduledFor || ''}
                                        onChange={(e) => updateField('scheduledFor', e.target.value)}
                                        className="h-8 px-2 rounded-lg bg-white/5 border border-white/10 text-[11px] text-white"
                                    />
                                )}
                            </div>
                        )}

                        {cashbackEarned > 0 && (
                            <div className="px-3 py-2 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-[11px] text-emerald-400 font-semibold flex items-center justify-between">
                                <span>Cashback neste pedido ({cashbackPct}%)</span>
                                <span className="font-mono font-bold">+{formatCurrency(cashbackEarned)}</span>
                            </div>
                        )}
                    </div>

                    <hr className="border-white/10 my-4" />

                    <div className="flex items-center justify-between text-lg font-black text-white">
                        <span>{t('digital_menu.checkout.summary')}</span>
                        <span>{formatCurrency(grandTotal)}</span>
                    </div>
                </div>

                <div className="pt-4 animate-in slide-in-from-bottom-4 duration-500 delay-200 fill-mode-both">
                    <button
                        onClick={handleSubmit}
                        disabled={isSubmitting || isCartEmpty || isStoreClosed}
                        className="w-full rounded-full bg-primary py-5 font-black uppercase tracking-[0.15em] text-[#0D0D12] text-xs hover:bg-primary-dark hover:scale-[1.02] active:scale-[0.98] transition-all shadow-[0_0_24px_rgba(90,90,246,0.35)] disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:scale-100 disabled:shadow-none"
                    >
                        {isStoreClosed
                            ? t('digital_menu.availability.checkout_blocked_btn')
                            : (isSubmitting
                                ? t('digital_menu.checkout.submitting_order')
                                : (qrTable
                                    ? `Enviar pedido para a cozinha • ${qrTable.name}`
                                    : t('digital_menu.checkout.submit_order')))}
                    </button>

                    <Link
                        href={menuPath('')}
                        className="w-full mt-3 block text-center rounded-full bg-white/5 py-4 font-bold border border-white/10 uppercase tracking-widest text-white text-xs hover:bg-white/10 transition-colors"
                    >
                        {t('digital_menu.cart.continue_shopping')}
                    </Link>
                    {!isSubmitting && isCartEmpty && (
                        <p className="text-center text-xs text-red-400 mt-4 font-bold">{t('digital_menu.checkout.empty_cart_message')}</p>
                    )}
                </div>
            </div>
        </main >
    );
}

import { useState, useEffect, useCallback } from 'react';
import { Head } from '@inertiajs/react';
import axios from 'axios';

const STATUS_META = {
    awaiting_payment: { label: 'Aguardando Pagamento', color: 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/30', icon: 'hourglass_top' },
    pending: { label: 'Pedido Recebido', color: 'bg-purple-500/15 text-purple-700 dark:text-purple-300 border-purple-500/30', icon: 'receipt_long' },
    accepted: { label: 'Confirmado pela Cozinha', color: 'bg-blue-500/15 text-blue-700 dark:text-blue-300 border-blue-500/30', icon: 'thumb_up' },
    preparing: { label: 'Em Preparo no Forno', color: 'bg-orange-500/15 text-orange-700 dark:text-orange-300 border-orange-500/30', icon: 'local_fire_department' },
    ready: { label: 'Pronto!', color: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/30', icon: 'check_circle' },
    dispatched: { label: 'Saiu para Entrega', color: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/30', icon: 'two_wheeler' },
    delivered: { label: 'Entregue', color: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/30', icon: 'verified' },
    completed: { label: 'Finalizado', color: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/30', icon: 'verified' },
    cancelled: { label: 'Cancelado', color: 'bg-red-500/15 text-red-700 dark:text-red-300 border-red-500/30', icon: 'cancel' },
    rejected: { label: 'Recusado', color: 'bg-red-500/15 text-red-700 dark:text-red-300 border-red-500/30', icon: 'cancel' },
};

function formatBrl(value) {
    return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(Number(value || 0));
}

function resolveLiveStages(orderType, status) {
    const isPickup = orderType === 'pickup';
    const stages = isPickup
        ? [
            { key: 'received', label: 'Recebido', desc: 'Pedido confirmado na loja' },
            { key: 'preparing', label: 'Em Preparo', desc: 'Sua pizza está no forno' },
            { key: 'ready', label: 'Pronto', desc: 'Pode vir retirar no balcão' },
            { key: 'delivered', label: 'Retirado', desc: 'Pedido finalizado' },
        ]
        : [
            { key: 'received', label: 'Recebido', desc: 'Pedido confirmado na cozinha' },
            { key: 'preparing', label: 'Em Preparo', desc: 'Sua pizza está no forno' },
            { key: 'ready', label: 'Pronto', desc: 'Saindo da cozinha' },
            { key: 'dispatched', label: 'A Caminho', desc: 'Entregador saiu até você' },
            { key: 'delivered', label: 'Entregue', desc: 'Bom apetite!' },
        ];

    const stepMap = isPickup
        ? { awaiting_payment: -1, pending: 0, accepted: 0, preparing: 1, ready: 2, dispatched: 2, delivered: 3, completed: 3 }
        : { awaiting_payment: -1, pending: 0, accepted: 0, preparing: 1, ready: 2, dispatched: 3, delivered: 4, completed: 4 };

    return {
        stages,
        currentIndex: stepMap[status] ?? 0,
    };
}

function buildStoreWhatsappUrl(rawPhone, shortCode, customerName) {
    const clean = String(rawPhone || '').replace(/\D+/g, '');
    if (!clean) return null;
    const normalized = (clean.length >= 10 && clean.length <= 11 && !clean.startsWith('55')) ? `55${clean}` : clean;
    const namePart = customerName ? ` (${customerName})` : '';
    const text = `Oi! Estou acompanhando o pedido #${shortCode}${namePart} pelo link e queria falar sobre ele.`;
    return `https://wa.me/${normalized}?text=${encodeURIComponent(text)}`;
}

export default function OrderPaymentLink({
    store = {},
    order: initialOrder,
    hasOnlineGateway = false,
    endpoints = {},
}) {
    const [order, setOrder] = useState(initialOrder);
    const [activeMethod, setActiveMethod] = useState(
        initialOrder?.payment_method_online === 'checkout_pro' ? 'card' : 'pix'
    );
    const [copiedPix, setCopiedPix] = useState(false);
    const [busyPix, setBusyPix] = useState(false);
    const [busyCard, setBusyCard] = useState(false);
    const [errorMsg, setErrorMsg] = useState('');

    const isTerminal = ['delivered', 'completed', 'cancelled', 'rejected'].includes(order?.status);
    const needsOnlinePayment = !order?.is_paid && order?.status === 'awaiting_payment' && hasOnlineGateway;

    const pollStatus = useCallback(async () => {
        if (!endpoints?.status) return;
        try {
            const res = await axios.get(endpoints.status);
            if (res.data?.order) {
                setOrder(res.data.order);
            }
        } catch {
            // Keep last known order state
        }
    }, [endpoints?.status]);

    useEffect(() => {
        if (isTerminal || !endpoints?.status) return undefined;
        const interval = setInterval(pollStatus, 5000);
        return () => clearInterval(interval);
    }, [isTerminal, endpoints?.status, pollStatus]);

    const handleCopyPix = async () => {
        if (!order?.pix_qr_code) return;
        try {
            await navigator.clipboard?.writeText(order.pix_qr_code);
            setCopiedPix(true);
            setTimeout(() => setCopiedPix(false), 2500);
        } catch {
            setErrorMsg('Não foi possível copiar automaticamente. Selecione o código acima e copie manualmente.');
        }
    };

    const handleGeneratePix = async () => {
        if (!endpoints?.generatePix || busyPix) return;
        setBusyPix(true);
        setErrorMsg('');
        try {
            const res = await axios.post(endpoints.generatePix);
            if (res.data?.order) {
                setOrder(res.data.order);
            }
        } catch (err) {
            setErrorMsg(err?.response?.data?.error || 'Não foi possível gerar o código PIX agora.');
        } finally {
            setBusyPix(false);
        }
    };

    const handlePayByCard = async () => {
        if (!endpoints?.createCardLink || busyCard) return;
        setBusyCard(true);
        setErrorMsg('');
        try {
            const res = await axios.post(endpoints.createCardLink);
            if (res.data?.already_paid) {
                await pollStatus();
                return;
            }
            if (res.data?.checkout_url) {
                window.location.href = res.data.checkout_url;
                return;
            }
            setErrorMsg('Link de pagamento com cartão indisponível no momento.');
        } catch (err) {
            setErrorMsg(err?.response?.data?.error || 'Erro ao gerar link de pagamento com cartão.');
        } finally {
            setBusyCard(false);
        }
    };

    const statusInfo = STATUS_META[order?.status] || STATUS_META.pending;
    const isCancelled = ['cancelled', 'rejected'].includes(order?.status);
    const { stages, currentIndex } = resolveLiveStages(order?.type, order?.status);
    const storeWhatsappUrl = buildStoreWhatsappUrl(store?.phone, order?.short_code || '', order?.customer_name || '');

    return (
        <div className="min-h-screen bg-slate-50 dark:bg-zinc-950 text-slate-900 dark:text-zinc-100 flex flex-col">
            <Head title={`Pedido #${order?.short_code || ''} — ${store?.name || 'Pedido Feito'}`} />

            <main className="flex-1 w-full max-w-lg mx-auto px-4 py-6 space-y-5">
                {/* Store & Order Header */}
                <header className="bg-white dark:bg-zinc-900 border border-slate-200 dark:border-zinc-800 rounded-2xl p-5 shadow-xs space-y-3">
                    <div className="flex items-center justify-between gap-3">
                        <div className="flex items-center gap-3 min-w-0">
                            {store?.logo_url ? (
                                <img
                                    src={store.logo_url}
                                    alt={`Logo de ${store.name}`}
                                    className="w-11 h-11 rounded-xl object-cover border border-slate-200 dark:border-zinc-700 shrink-0"
                                />
                            ) : (
                                <div className="w-11 h-11 rounded-xl bg-purple-600 text-white flex items-center justify-center font-black text-lg shrink-0">
                                    🍕
                                </div>
                            )}
                            <div className="min-w-0">
                                <h1 className="text-base font-extrabold truncate">{store?.name || 'Pedido Feito'}</h1>
                                <p className="text-xs text-slate-500 dark:text-zinc-400">
                                    Pedido <span className="font-mono font-bold text-purple-600 dark:text-purple-400">#{order?.short_code}</span> • {order?.created_at}
                                </p>
                            </div>
                        </div>

                        <span className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold border shrink-0 ${statusInfo.color}`}>
                            <span className="material-symbols-outlined text-[14px]">{statusInfo.icon}</span>
                            {statusInfo.label}
                        </span>
                    </div>

                    {order?.is_paid && (
                        <div className="p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-emerald-700 dark:text-emerald-300 text-xs font-bold flex items-center gap-2">
                            <span className="material-symbols-outlined text-[18px]">verified</span>
                            <span>
                                Pagamento confirmado{order?.paid_at ? ` às ${order.paid_at}` : ''}! Seu pedido já está com a cozinha.
                            </span>
                        </div>
                    )}
                </header>

                {/* Live Order Stages Stepper */}
                {!isCancelled && (
                    <section
                        aria-label="Etapas do pedido ao vivo"
                        className="bg-white dark:bg-zinc-900 border border-slate-200 dark:border-zinc-800 rounded-2xl p-5 shadow-xs space-y-4"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <h2 className="text-sm font-extrabold">Etapas do Pedido ao Vivo</h2>
                            {!isTerminal && (
                                <span className="inline-flex items-center gap-1.5 text-[11px] font-semibold text-emerald-700 dark:text-emerald-400">
                                    <span className="w-2 h-2 rounded-full bg-emerald-500 animate-pulse" aria-hidden="true" />
                                    Ao vivo
                                </span>
                            )}
                        </div>

                        {order?.status === 'awaiting_payment' ? (
                            <p className="text-xs text-amber-800 dark:text-amber-300 bg-amber-500/10 border border-amber-500/30 rounded-xl p-3 font-semibold">
                                Aguardando confirmação do pagamento para iniciar o preparo na cozinha.
                            </p>
                        ) : (
                            <ol className="space-y-3">
                                {stages.map((stage, idx) => {
                                    const done = idx < currentIndex;
                                    const active = idx === currentIndex;
                                    return (
                                        <li key={stage.key} className="flex items-start gap-3">
                                            <div className="flex flex-col items-center">
                                                <div
                                                    className={`w-6 h-6 rounded-full flex items-center justify-center text-xs font-black border ${
                                                        done
                                                            ? 'bg-emerald-600 border-emerald-600 text-white'
                                                            : active
                                                                ? 'bg-purple-600 border-purple-600 text-white ring-4 ring-purple-500/20'
                                                                : 'bg-slate-100 dark:bg-zinc-800 border-slate-300 dark:border-zinc-700 text-slate-400 dark:text-zinc-500'
                                                    }`}
                                                >
                                                    {done ? '✓' : idx + 1}
                                                </div>
                                                {idx < stages.length - 1 && (
                                                    <div
                                                        className={`w-0.5 h-5 mt-1 ${
                                                            done ? 'bg-emerald-500' : 'bg-slate-200 dark:bg-zinc-800'
                                                        }`}
                                                        aria-hidden="true"
                                                    />
                                                )}
                                            </div>
                                            <div className="pt-0.5 min-w-0">
                                                <p
                                                    className={`text-xs font-extrabold ${
                                                        active
                                                            ? 'text-purple-700 dark:text-purple-300'
                                                            : done
                                                                ? 'text-slate-900 dark:text-zinc-100'
                                                                : 'text-slate-400 dark:text-zinc-500'
                                                    }`}
                                                >
                                                    {stage.label}
                                                </p>
                                                <p className="text-[11px] text-slate-500 dark:text-zinc-400">
                                                    {stage.desc}
                                                </p>
                                            </div>
                                        </li>
                                    );
                                })}
                            </ol>
                        )}
                    </section>
                )}

                {/* Online Payment Section (when awaiting payment) */}
                {needsOnlinePayment && (
                    <section className="bg-white dark:bg-zinc-900 border border-slate-200 dark:border-zinc-800 rounded-2xl p-5 shadow-xs space-y-4">
                        <div>
                            <h2 className="text-sm font-extrabold">Finalize o pagamento para iniciar o preparo</h2>
                            <p className="text-xs text-slate-500 dark:text-zinc-400 mt-0.5">
                                Assim que o pagamento for confirmado, seu pedido entra automaticamente na cozinha.
                            </p>
                        </div>

                        <div className="grid grid-cols-2 gap-2 p-1 rounded-xl bg-slate-100 dark:bg-zinc-800">
                            <button
                                type="button"
                                onClick={() => setActiveMethod('pix')}
                                className={`py-2 px-3 rounded-lg text-xs font-bold transition-colors cursor-pointer ${
                                    activeMethod === 'pix'
                                        ? 'bg-emerald-600 text-white shadow-xs'
                                        : 'text-slate-600 dark:text-zinc-300 hover:text-slate-900'
                                }`}
                            >
                                PIX Instantâneo
                            </button>
                            <button
                                type="button"
                                onClick={() => setActiveMethod('card')}
                                className={`py-2 px-3 rounded-lg text-xs font-bold transition-colors cursor-pointer ${
                                    activeMethod === 'card'
                                        ? 'bg-purple-600 text-white shadow-xs'
                                        : 'text-slate-600 dark:text-zinc-300 hover:text-slate-900'
                                }`}
                            >
                                Cartão Online
                            </button>
                        </div>

                        {errorMsg && (
                            <div className="p-3 rounded-xl bg-red-500/10 border border-red-500/30 text-red-600 dark:text-red-400 text-xs font-semibold">
                                {errorMsg}
                            </div>
                        )}

                        {activeMethod === 'pix' ? (
                            <div className="space-y-3 text-center">
                                {order?.pix_qr_code ? (
                                    <>
                                        {order?.pix_qr_code_base64 && (
                                            <div className="inline-block p-3 bg-white rounded-xl border border-slate-200">
                                                <img
                                                    src={`data:image/png;base64,${order.pix_qr_code_base64}`}
                                                    alt={`QR Code PIX do pedido #${order.short_code}`}
                                                    className="w-48 h-48 mx-auto"
                                                />
                                            </div>
                                        )}
                                        <div className="text-left space-y-1.5">
                                            <p className="text-[11px] font-bold text-slate-500 dark:text-zinc-400 uppercase">
                                                PIX Copia e Cola
                                            </p>
                                            <div className="p-2.5 rounded-xl bg-slate-100 dark:bg-zinc-800 border border-slate-200 dark:border-zinc-700 font-mono text-[11px] break-all max-h-24 overflow-y-auto select-all">
                                                {order.pix_qr_code}
                                            </div>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={handleCopyPix}
                                            className="w-full py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm transition-colors cursor-pointer"
                                        >
                                            {copiedPix ? '✓ Código PIX Copiado!' : 'Copiar Código PIX'}
                                        </button>
                                        <button
                                            type="button"
                                            onClick={pollStatus}
                                            className="w-full py-2 rounded-xl border border-slate-200 dark:border-zinc-700 text-xs font-semibold text-slate-600 dark:text-zinc-300 hover:bg-slate-50 dark:hover:bg-zinc-800 cursor-pointer"
                                        >
                                            Já paguei — verificar confirmação agora
                                        </button>
                                    </>
                                ) : (
                                    <button
                                        type="button"
                                        disabled={busyPix}
                                        onClick={handleGeneratePix}
                                        className="w-full py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 text-white font-bold text-sm transition-colors cursor-pointer"
                                    >
                                        {busyPix ? 'Gerando PIX...' : `Gerar PIX de ${formatBrl(order?.total_amount)}`}
                                    </button>
                                )}
                            </div>
                        ) : (
                            <div className="space-y-3">
                                <p className="text-xs text-slate-600 dark:text-zinc-300">
                                    Você será redirecionado para o ambiente seguro do <strong>Mercado Pago</strong> para concluir o pagamento com Cartão de Crédito ou Débito.
                                </p>
                                <button
                                    type="button"
                                    disabled={busyCard}
                                    onClick={handlePayByCard}
                                    className="w-full py-3 rounded-xl bg-purple-600 hover:bg-purple-700 disabled:opacity-60 text-white font-bold text-sm transition-colors cursor-pointer"
                                >
                                    {busyCard ? 'Abrindo Mercado Pago...' : `Pagar ${formatBrl(order?.total_amount)} com Cartão`}
                                </button>
                            </div>
                        )}
                    </section>
                )}

                {/* Order Summary */}
                <section className="bg-white dark:bg-zinc-900 border border-slate-200 dark:border-zinc-800 rounded-2xl p-5 shadow-xs space-y-3">
                    <h2 className="text-sm font-extrabold">Resumo do Pedido</h2>
                    <ul className="divide-y divide-slate-100 dark:divide-zinc-800">
                        {(order?.items || []).map((item) => (
                            <li key={item.id} className="py-2.5 flex items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <p className="text-xs font-bold">
                                        <span className="text-purple-600 dark:text-purple-400 font-mono">{item.quantity}x</span> {item.name}
                                    </p>
                                    {item.notes && (
                                        <p className="text-[11px] text-slate-500 dark:text-zinc-400 mt-0.5">{item.notes}</p>
                                    )}
                                </div>
                                <span className="text-xs font-mono font-bold shrink-0">{formatBrl(item.subtotal)}</span>
                            </li>
                        ))}
                    </ul>

                    <div className="pt-3 border-t border-slate-200 dark:border-zinc-800 space-y-1.5 text-xs">
                        {order?.type === 'delivery' && (
                            <div className="flex justify-between text-slate-500 dark:text-zinc-400">
                                <span>Entrega{order?.neighborhood_name ? ` (${order.neighborhood_name})` : ''}</span>
                                <span className="font-mono">{formatBrl(order?.delivery_fee)}</span>
                            </div>
                        )}
                        {Number(order?.discount_amount || 0) > 0 && (
                            <div className="flex justify-between text-emerald-600 dark:text-emerald-400">
                                <span>Desconto</span>
                                <span className="font-mono">- {formatBrl(order.discount_amount)}</span>
                            </div>
                        )}
                        <div className="flex justify-between text-sm font-black pt-1">
                            <span>Total</span>
                            <span className="font-mono text-purple-600 dark:text-purple-400">{formatBrl(order?.total_amount)}</span>
                        </div>
                    </div>

                    <div className="pt-3 border-t border-slate-100 dark:border-zinc-800 text-xs text-slate-500 dark:text-zinc-400 space-y-1">
                        <p><strong>Cliente:</strong> {order?.customer_name}</p>
                        <p>
                            <strong>{order?.type === 'pickup' ? 'Modalidade:' : 'Endereço:'}</strong>{' '}
                            {order?.type === 'pickup' ? 'Retirada no Balcão' : order?.delivery_address}
                        </p>
                        {order?.notes && <p><strong>Observações:</strong> {order.notes}</p>}
                    </div>

                    {storeWhatsappUrl && (
                        <div className="pt-3 border-t border-slate-100 dark:border-zinc-800">
                            <a
                                href={storeWhatsappUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="w-full inline-flex items-center justify-center gap-2 py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs transition-colors"
                            >
                                <span>Falar com {store?.name || 'a loja'} no WhatsApp</span>
                            </a>
                        </div>
                    )}
                </section>
            </main>

            <footer className="py-4 text-center text-[11px] text-slate-400 dark:text-zinc-500">
                Desenvolvido com excelência por <strong className="text-slate-600 dark:text-zinc-300">Pixirica Tecnologias</strong>
            </footer>
        </div>
    );
}

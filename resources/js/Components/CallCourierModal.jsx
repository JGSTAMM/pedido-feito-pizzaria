import { useEffect, useMemo, useState } from 'react';
import { Link } from '@inertiajs/react';
import axios from 'axios';

export const QUICK_COURIER_PRESETS = [
    {
        id: 'tele_saindo',
        label: 'Pode vir buscar',
        text: '🛵 Tem tele saindo, pode vir buscar!',
    },
    {
        id: 'forno_5min',
        label: 'Saindo em 5 min',
        text: '🍕 Pedido saindo do forno em 5 min, pode vir!',
    },
    {
        id: 'entregas_prontas',
        label: 'Entregas prontas',
        text: '📦 Temos entregas prontas aqui, pode vir buscar!',
    },
];

export default function CallCourierModal({
    isOpen,
    onClose,
    couriers = [],
    preselectedCourier = null,
    activeDeliveryOrders = [],
    onSent = null,
}) {
    const activeCouriers = useMemo(
        () => (Array.isArray(couriers) ? couriers.filter((c) => c && c.is_active !== false) : []),
        [couriers]
    );

    const [selectedCourierId, setSelectedCourierId] = useState('');
    const [selectedOrderId, setSelectedOrderId] = useState('');
    const [message, setMessage] = useState(QUICK_COURIER_PRESETS[0].text);
    const [sending, setSending] = useState(false);
    const [result, setResult] = useState(null);
    const [error, setError] = useState(null);

    useEffect(() => {
        if (!isOpen) return;
        setResult(null);
        setError(null);
        setSelectedOrderId('');
        setMessage(QUICK_COURIER_PRESETS[0].text);

        if (preselectedCourier?.id) {
            setSelectedCourierId(preselectedCourier.id);
        } else if (activeCouriers.length >= 1) {
            setSelectedCourierId(activeCouriers[0].id);
        } else {
            setSelectedCourierId('');
        }
    }, [isOpen, preselectedCourier?.id, activeCouriers]);

    if (!isOpen) return null;

    const selectedCourier = activeCouriers.find((c) => c.id === selectedCourierId) || preselectedCourier || null;

    const handleSubmit = async (e) => {
        e.preventDefault();
        if (!selectedCourierId || !message.trim() || sending) return;

        setSending(true);
        setError(null);
        setResult(null);

        try {
            const res = await axios.post(`/couriers/${selectedCourierId}/call`, {
                message: message.trim(),
                order_id: selectedOrderId || null,
            });
            setResult(res.data);
            if (typeof onSent === 'function') {
                onSent(res.data);
            }
        } catch (err) {
            setError(err.response?.data?.message || 'Não foi possível enviar o aviso ao motoboy.');
        } finally {
            setSending(false);
        }
    };

    return (
        <div
            className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-xs"
            onClick={onClose}
            role="dialog"
            aria-modal="true"
            aria-labelledby="call-courier-modal-title"
        >
            <div
                className="bg-surface w-full max-w-lg rounded-2xl border border-border-subtle shadow-2xl overflow-hidden"
                onClick={(e) => e.stopPropagation()}
            >
                <div className="px-5 py-4 border-b border-border-subtle bg-surface-card flex items-center justify-between gap-3">
                    <div className="flex items-center gap-2.5">
                        <div className="w-9 h-9 rounded-xl bg-emerald-500/15 border border-emerald-500/30 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                            <span className="material-symbols-outlined text-[20px]">two_wheeler</span>
                        </div>
                        <div>
                            <h3 id="call-courier-modal-title" className="text-sm font-black text-text-main leading-tight">
                                Chamar Motoboy no WhatsApp
                            </h3>
                            <p className="text-[11px] text-text-muted">
                                Envie um aviso rápido direto pelo WhatsApp conectado da loja
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        aria-label="Fechar modal"
                        className="w-8 h-8 rounded-lg border border-border-subtle bg-surface hover:bg-surface-hover text-text-muted hover:text-text-main flex items-center justify-center cursor-pointer"
                    >
                        <span className="material-symbols-outlined text-[18px]">close</span>
                    </button>
                </div>

                {activeCouriers.length === 0 ? (
                    <div className="p-6 text-center space-y-3">
                        <span className="material-symbols-outlined text-4xl text-text-muted">two_wheeler</span>
                        <p className="text-sm font-bold text-text-main">Nenhum motoboy ativo cadastrado</p>
                        <p className="text-xs text-text-muted">
                            Cadastre o nome e WhatsApp do seu entregador para chamar e enviar rotas em 1 clique.
                        </p>
                        <div className="flex items-center justify-center gap-2 pt-2">
                            <button
                                type="button"
                                onClick={onClose}
                                className="h-9 px-4 rounded-xl border border-border-subtle text-xs font-semibold text-text-muted cursor-pointer"
                            >
                                Fechar
                            </button>
                            <Link
                                href="/couriers"
                                className="h-9 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-xs font-bold inline-flex items-center gap-1.5"
                            >
                                <span className="material-symbols-outlined text-[16px]">add</span>
                                Cadastrar Motoboy
                            </Link>
                        </div>
                    </div>
                ) : (
                    <form onSubmit={handleSubmit} className="p-5 space-y-4">
                        <div>
                            <label htmlFor="courier-select" className="block text-xs font-bold text-text-main mb-1.5">
                                Motoboy / Entregador
                            </label>
                            <select
                                id="courier-select"
                                value={selectedCourierId}
                                onChange={(e) => setSelectedCourierId(e.target.value)}
                                className="w-full h-9 px-3 rounded-xl border border-border-subtle bg-background-dark text-xs font-semibold text-text-main"
                                required
                            >
                                {activeCouriers.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name} {c.phone ? `(${c.phone})` : ''}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <span className="block text-xs font-bold text-text-main mb-1.5">Mensagens rápidas (1 clique)</span>
                            <div className="flex flex-wrap gap-1.5">
                                {QUICK_COURIER_PRESETS.map((preset) => (
                                    <button
                                        key={preset.id}
                                        type="button"
                                        onClick={() => setMessage(preset.text)}
                                        className={`px-2.5 py-1.5 rounded-lg text-[11px] font-bold border transition-colors cursor-pointer ${
                                            message === preset.text
                                                ? 'bg-emerald-600 border-emerald-600 text-white pf-keep-white'
                                                : 'bg-surface-card border-border-subtle text-text-main hover:border-emerald-500/40'
                                        }`}
                                    >
                                        {preset.label}
                                    </button>
                                ))}
                            </div>
                        </div>

                        {activeDeliveryOrders.length > 0 && (
                            <div>
                                <label htmlFor="courier-order-select" className="block text-xs font-bold text-text-main mb-1.5">
                                    Anexar endereço + GPS de uma tele (opcional)
                                </label>
                                <select
                                    id="courier-order-select"
                                    value={selectedOrderId}
                                    onChange={(e) => setSelectedOrderId(e.target.value)}
                                    className="w-full h-9 px-3 rounded-xl border border-border-subtle bg-background-dark text-xs text-text-main"
                                >
                                    <option value="">Enviar somente o aviso (sem anexar pedido)</option>
                                    {activeDeliveryOrders.map((ord) => (
                                        <option key={ord.id} value={ord.id}>
                                            #{ord.short_code} — {ord.customer_name} ({ord.delivery_address || 'Entrega'})
                                        </option>
                                    ))}
                                </select>
                            </div>
                        )}

                        <div>
                            <label htmlFor="courier-message-input" className="block text-xs font-bold text-text-main mb-1.5">
                                Mensagem para {selectedCourier?.name || 'o motoboy'}
                            </label>
                            <textarea
                                id="courier-message-input"
                                rows={3}
                                value={message}
                                onChange={(e) => setMessage(e.target.value)}
                                required
                                maxLength={1000}
                                placeholder="Digite o recado para o motoboy..."
                                className="w-full p-3 rounded-xl border border-border-subtle bg-background-dark text-xs text-text-main resize-none"
                            />
                        </div>

                        {error && (
                            <div className="p-3 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-300 dark:border-red-700/60 text-red-900 dark:text-red-200 text-xs font-semibold">
                                {error}
                            </div>
                        )}

                        {result && (
                            <div className={`p-3.5 rounded-xl border text-xs font-semibold space-y-2 ${
                                result.sent
                                    ? 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-300 dark:border-emerald-700/60 text-emerald-900 dark:text-emerald-200'
                                    : 'bg-amber-50 dark:bg-amber-950/40 border-amber-300 dark:border-amber-700/60 text-amber-900 dark:text-amber-200'
                            }`}>
                                <p className="flex items-center gap-1.5">
                                    <span className="material-symbols-outlined text-[16px]">
                                        {result.sent ? 'check_circle' : 'info'}
                                    </span>
                                    {result.sent
                                        ? `WhatsApp enviado com sucesso para ${result.courier?.name || 'o motoboy'}!`
                                        : 'WhatsApp da loja offline no momento — abra o link abaixo para enviar direto:'}
                                </p>
                                {!result.sent && result.whatsapp_fallback_url && (
                                    <a
                                        href={result.whatsapp_fallback_url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="h-8 px-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-xs font-bold inline-flex items-center gap-1.5"
                                    >
                                        <span className="material-symbols-outlined text-[15px]">open_in_new</span>
                                        Abrir no WhatsApp Web
                                    </a>
                                )}
                            </div>
                        )}

                        <div className="flex items-center justify-end gap-2 pt-1">
                            <button
                                type="button"
                                onClick={onClose}
                                className="h-9 px-4 rounded-xl border border-border-subtle bg-surface hover:bg-surface-hover text-xs font-semibold text-text-main cursor-pointer"
                            >
                                Fechar
                            </button>
                            <button
                                type="submit"
                                disabled={sending || !selectedCourierId || !message.trim()}
                                className="h-9 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 pf-keep-white text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer shadow-xs"
                            >
                                <span className="material-symbols-outlined text-[16px]">send</span>
                                {sending ? 'Enviando...' : 'Enviar no WhatsApp'}
                            </button>
                        </div>
                    </form>
                )}
            </div>
        </div>
    );
}

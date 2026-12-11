import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import axios from 'axios';

const QUICK_REASONS = [
    'Acabou a massa',
    'Faltou ingrediente',
    'Cozinha sobrecarregada',
    'Cliente pediu cancelamento',
    'Fora da área de entrega',
];

export default function CancelRefundOrderModal({ isOpen, order, onClose, formatCurrency, onSuccessMessage }) {
    const [reason, setReason] = useState('Acabou a massa');
    const [pin, setPin] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        if (isOpen) {
            setReason('Acabou a massa');
            setPin('');
            setError('');
            setSubmitting(false);
        }
    }, [isOpen, order?.id]);

    if (!isOpen || !order) return null;

    const isOnlinePaid = Boolean(order.can_refund_online);
    const shortCode = order.short_code || String(order.id).slice(0, 5).toUpperCase();
    const formattedTotal = typeof formatCurrency === 'function'
        ? formatCurrency(order.total_amount)
        : `R$ ${Number(order.total_amount || 0).toFixed(2).replace('.', ',')}`;

    const handleSubmit = async (e) => {
        e.preventDefault();
        if (submitting) return;
        const cleanReason = reason.trim();
        if (cleanReason.length < 3) {
            setError('Informe o motivo do cancelamento.');
            return;
        }
        if (!/^\d{4}$/.test(pin)) {
            setError('Informe o PIN de 4 dígitos do administrador/supervisor.');
            return;
        }

        setSubmitting(true);
        setError('');
        try {
            const res = await axios.post(`/orders/${order.id}/cancel-refund`, {
                pin,
                reason: cleanReason,
            });
            const msg = res?.data?.message || 'Pedido cancelado com sucesso.';
            onSuccessMessage?.(msg);
            onClose?.();
            router.reload({ only: ['orders', 'stats'] });
        } catch (err) {
            setError(err?.response?.data?.message || 'Não foi possível concluir o cancelamento/estorno.');
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <div
            className="fixed inset-0 z-[10050] flex items-center justify-center p-4 bg-black/75 backdrop-blur-xs"
            onClick={onClose}
        >
            <div
                role="dialog"
                aria-modal="true"
                aria-label={isOnlinePaid ? 'Cancelar e Estornar Pedido' : 'Cancelar Pedido'}
                className="bg-surface w-full max-w-md rounded-2xl border border-border-subtle shadow-2xl overflow-hidden"
                onClick={(e) => e.stopPropagation()}
            >
                <div className="px-5 py-4 border-b border-border-subtle bg-surface-card flex items-center justify-between gap-2">
                    <div className="flex items-center gap-2.5">
                        <div className="w-9 h-9 rounded-xl bg-rose-500/15 border border-rose-500/30 text-rose-500 flex items-center justify-center shrink-0">
                            <span className="material-symbols-outlined text-[20px]">currency_exchange</span>
                        </div>
                        <div>
                            <h3 className="text-sm font-black text-text-main">
                                {isOnlinePaid ? 'Cancelar e Estornar' : 'Cancelar Pedido'} #{shortCode}
                            </h3>
                            <p className="text-[11px] text-text-muted">
                                {order.customer_name} • {formattedTotal}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        aria-label="Fechar modal"
                        className="w-7 h-7 rounded-lg border border-border-subtle text-text-muted hover:text-text-main flex items-center justify-center cursor-pointer"
                    >
                        <span className="material-symbols-outlined text-[16px]">close</span>
                    </button>
                </div>

                <form onSubmit={handleSubmit} className="p-5 space-y-4">
                    {isOnlinePaid ? (
                        <div className="p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-xs text-emerald-700 dark:text-emerald-300 space-y-1">
                            <p className="font-bold flex items-center gap-1.5">
                                <span className="material-symbols-outlined text-[16px]">verified</span>
                                Estorno automático no Mercado Pago
                            </p>
                            <p className="text-[11px] leading-snug">
                                O valor de <strong>{formattedTotal}</strong> será devolvido automaticamente (PIX volta na hora / Cartão na fatura) e o cliente será avisado no WhatsApp.
                            </p>
                        </div>
                    ) : (
                        <div className="p-3 rounded-xl bg-amber-500/10 border border-amber-500/30 text-[11px] text-amber-700 dark:text-amber-300">
                            Pedido sem pagamento online aprovado. O pedido será cancelado, o estoque restaurado e o cliente avisado no WhatsApp.
                        </div>
                    )}

                    {/* Quick Reasons */}
                    <div className="space-y-1.5">
                        <label className="text-[11px] font-bold uppercase tracking-wider text-text-muted block">
                            Motivo (enviado ao cliente)
                        </label>
                        <div className="flex flex-wrap gap-1.5">
                            {QUICK_REASONS.map((preset) => (
                                <button
                                    key={preset}
                                    type="button"
                                    onClick={() => setReason(preset)}
                                    className={`px-2.5 py-1 rounded-full text-[11px] font-semibold border transition-colors cursor-pointer ${
                                        reason === preset
                                            ? 'bg-purple-600 pf-keep-white text-white border-purple-600'
                                            : 'bg-surface-card text-text-muted border-border-subtle hover:text-text-main'
                                    }`}
                                >
                                    {preset}
                                </button>
                            ))}
                        </div>
                        <input
                            type="text"
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            placeholder="Digite o motivo..."
                            maxLength={255}
                            className="w-full h-9 px-3 rounded-xl border border-border-subtle bg-surface-card text-xs text-text-main focus:outline-none focus:border-purple-500"
                        />
                    </div>

                    {/* PIN */}
                    <div className="space-y-1">
                        <label htmlFor="cancel-refund-pin" className="text-[11px] font-bold uppercase tracking-wider text-text-muted block">
                            PIN de Autorização (4 dígitos)
                        </label>
                        <input
                            id="cancel-refund-pin"
                            type="password"
                            inputMode="numeric"
                            maxLength={4}
                            value={pin}
                            onChange={(e) => setPin(e.target.value.replace(/\D/g, '').slice(0, 4))}
                            placeholder="••••"
                            className="w-full h-10 px-3 rounded-xl border border-border-subtle bg-surface-card text-sm font-mono tracking-[0.4em] text-center text-text-main focus:outline-none focus:border-purple-500"
                        />
                    </div>

                    {error && (
                        <div className="p-2.5 rounded-xl bg-rose-500/15 border border-rose-500/30 text-xs font-semibold text-rose-600 dark:text-rose-300">
                            {error}
                        </div>
                    )}

                    <div className="flex items-center justify-end gap-2 pt-2 border-t border-border-subtle">
                        <button
                            type="button"
                            onClick={onClose}
                            className="h-9 px-3.5 rounded-xl border border-border-subtle bg-surface hover:bg-surface-hover text-xs font-bold text-text-muted hover:text-text-main cursor-pointer"
                        >
                            Voltar
                        </button>
                        <button
                            type="submit"
                            disabled={submitting || pin.length !== 4}
                            className="h-9 px-4 rounded-xl bg-rose-600 hover:bg-rose-700 pf-keep-white text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                        >
                            <span className="material-symbols-outlined text-[16px]">currency_exchange</span>
                            {submitting
                                ? 'Processando...'
                                : isOnlinePaid
                                    ? 'Confirmar Cancelamento e Estorno'
                                    : 'Confirmar Cancelamento'}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}

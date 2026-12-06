import { useState, useEffect, useMemo } from 'react';
import useI18n from '@/hooks/useI18n';

export default function ProductVariationModal({ isOpen, onClose, onConfirm, product }) {
    const { t, formatCurrency } = useI18n();
    const [quantities, setQuantities] = useState({});
    const [observation, setObservation] = useState('');

    // Reset selection when product changes or modal opens
    useEffect(() => {
        if (isOpen) {
            setQuantities({});
            setObservation('');
        }
    }, [isOpen, product]);

    // Safety: backend (Inertia/Laravel) may serialize variations as a JSON string.
    const variations = useMemo(() => {
        if (!product) return [];
        let raw = product.variations;
        if (typeof raw === 'string') {
            try { raw = JSON.parse(raw); } catch { raw = []; }
        }
        return Array.isArray(raw) ? raw : [];
    }, [product]);

    const selectedEntries = useMemo(() => {
        return variations
            .map((variation) => ({
                variation,
                quantity: Number(quantities[variation.name] || 0),
            }))
            .filter((entry) => entry.quantity > 0);
    }, [variations, quantities]);

    const totalCount = useMemo(
        () => selectedEntries.reduce((sum, entry) => sum + entry.quantity, 0),
        [selectedEntries]
    );

    const totalPrice = useMemo(
        () => selectedEntries.reduce((sum, entry) => sum + Number(entry.variation.price || 0) * entry.quantity, 0),
        [selectedEntries]
    );

    if (!isOpen || !product) return null;

    const adjustQuantity = (variationName, delta) => {
        setQuantities((prev) => {
            const current = Number(prev[variationName] || 0);
            const next = Math.max(0, Math.min(50, current + delta));
            if (next === 0) {
                const { [variationName]: _removed, ...rest } = prev;
                return rest;
            }
            return { ...prev, [variationName]: next };
        });
    };

    const clearVariation = (variationName) => {
        setQuantities((prev) => {
            const { [variationName]: _removed, ...rest } = prev;
            return rest;
        });
    };

    const handleConfirm = () => {
        if (selectedEntries.length === 0) return;
        onConfirm(product, selectedEntries, observation);
    };

    return (
        <div className="fixed inset-0 z-[9999] flex items-center justify-center p-4">
            {/* Backdrop */}
            <div
                className="fixed inset-0 bg-black/60 backdrop-blur-sm animate-fade-in"
                onClick={onClose}
            />

            {/* Modal Container */}
            <div className="pf-app-shell relative w-full max-w-xl max-h-[88vh] bg-[#120F1D] rounded-3xl border border-white/10 shadow-[0_32px_64px_-16px_rgba(0,0,0,0.6)] flex flex-col overflow-hidden animate-scale-in">

                {/* Header */}
                <div className="p-5 sm:p-6 border-b border-white/5 flex items-start justify-between bg-white/[0.02]">
                    <div className="flex items-center gap-4 flex-1 min-w-0 pr-4">
                        {product.image_url && (
                            <img
                                src={product.image_url.startsWith('http') ? product.image_url : `/storage/${product.image_url}`}
                                alt={product.name}
                                className="w-14 h-14 rounded-xl object-cover shrink-0 border border-white/10"
                            />
                        )}
                        <div className="min-w-0">
                            <p className="text-[10px] font-black text-primary uppercase tracking-[0.2em] mb-0.5">
                                {product.category || 'PRODUTO'}
                            </p>
                            <h3 className="text-xl sm:text-2xl font-black text-white tracking-tight leading-tight truncate">
                                {product.name}
                            </h3>
                            <p className="text-[11px] text-slate-400 mt-0.5">
                                Toque nas opções ou use + / - para adicionar várias de uma vez
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        aria-label="Fechar"
                        className="size-10 flex items-center justify-center rounded-full bg-white/5 text-text-muted hover:text-white hover:bg-white/10 transition-all border border-white/5 shrink-0 cursor-pointer"
                    >
                        <span className="material-symbols-outlined text-[20px]">close</span>
                    </button>
                </div>

                {/* Content - Multi-Selection Variation List */}
                <div className="p-5 sm:p-6 space-y-2.5 overflow-y-auto flex-1 custom-scrollbar">
                    <div className="flex items-center justify-between px-1 mb-2">
                        <p className="text-xs font-bold text-text-muted uppercase tracking-wider">
                            {t('digital_menu.catalog.select_variation_subtitle') || 'Selecione uma ou mais opções'}
                        </p>
                        {totalCount > 0 && (
                            <button
                                type="button"
                                onClick={() => setQuantities({})}
                                className="text-[11px] font-bold text-rose-400 hover:text-rose-300 transition-colors cursor-pointer"
                            >
                                Limpar ({totalCount})
                            </button>
                        )}
                    </div>

                    {variations.length > 0 ? (
                        variations.map((v, idx) => {
                            const qty = Number(quantities[v.name] || 0);
                            const isSelected = qty > 0;

                            return (
                                <div
                                    key={v.name || idx}
                                    role="button"
                                    tabIndex={0}
                                    onClick={() => adjustQuantity(v.name, 1)}
                                    onKeyDown={(e) => {
                                        if (e.key === 'Enter' || e.key === ' ') {
                                            e.preventDefault();
                                            adjustQuantity(v.name, 1);
                                        }
                                    }}
                                    className={`w-full p-3.5 sm:p-4 rounded-2xl border text-left transition-all duration-200 flex items-center justify-between gap-3 group relative overflow-hidden cursor-pointer select-none ${
                                        isSelected
                                            ? 'bg-primary/15 border-primary shadow-[0_0_20px_rgba(139,92,246,0.18)]'
                                            : 'bg-white/5 border-white/5 hover:bg-white/[0.08] hover:border-white/10'
                                    }`}
                                >
                                    <div className="flex items-center gap-3 min-w-0 flex-1 relative z-10">
                                        <div className={`size-6 rounded-full border-2 flex items-center justify-center shrink-0 transition-all ${
                                            isSelected
                                                ? 'border-primary bg-primary shadow-[0_0_10px_rgba(139,92,246,0.5)]'
                                                : 'border-white/20 group-hover:border-white/40'
                                        }`}>
                                            {isSelected ? (
                                                <span className="pf-keep-white text-[11px] font-black text-white leading-none">{qty}</span>
                                            ) : (
                                                <span className="material-symbols-outlined text-[14px] text-white/40 group-hover:text-white/70">add</span>
                                            )}
                                        </div>
                                        <div className="min-w-0">
                                            <span className={`block text-sm sm:text-base font-bold transition-colors truncate ${
                                                isSelected ? 'text-white' : 'text-slate-200 group-hover:text-white'
                                            }`}>
                                                {v.name}
                                            </span>
                                            <span className={`text-xs font-black font-mono ${
                                                isSelected ? 'text-emerald-400' : 'text-slate-400'
                                            }`}>
                                                {formatCurrency(Number(v.price))}
                                                {qty > 1 && ` • ${formatCurrency(Number(v.price) * qty)}`}
                                            </span>
                                        </div>
                                    </div>

                                    {/* Inline Stepper (- qty +) */}
                                    <div
                                        className="flex items-center gap-1.5 relative z-10 shrink-0"
                                        onClick={(e) => e.stopPropagation()}
                                    >
                                        {isSelected && (
                                            <>
                                                <button
                                                    type="button"
                                                    onClick={() => adjustQuantity(v.name, -1)}
                                                    aria-label={`Diminuir ${v.name}`}
                                                    className="size-8 rounded-xl bg-white/10 hover:bg-rose-500/30 text-white font-black flex items-center justify-center transition-colors cursor-pointer"
                                                >
                                                    <span className="material-symbols-outlined text-[18px]">remove</span>
                                                </button>
                                                <span
                                                    data-testid={`variation-qty-${v.name}`}
                                                    className="min-w-[24px] text-center text-sm font-black font-mono text-white"
                                                >
                                                    {qty}
                                                </span>
                                            </>
                                        )}
                                        <button
                                            type="button"
                                            onClick={() => adjustQuantity(v.name, 1)}
                                            aria-label={`Adicionar ${v.name}`}
                                            className={`size-8 rounded-xl font-black flex items-center justify-center transition-colors cursor-pointer ${
                                                isSelected
                                                    ? 'pf-keep-white bg-primary hover:bg-primary/90 text-white'
                                                    : 'bg-white/10 hover:bg-primary/80 text-white'
                                            }`}
                                        >
                                            <span className="material-symbols-outlined text-[18px]">add</span>
                                        </button>
                                    </div>
                                </div>
                            );
                        })
                    ) : (
                        <div className="py-10 text-center bg-white/5 rounded-2xl border border-dashed border-white/10">
                            <span className="material-symbols-outlined text-4xl text-text-muted/30 mb-2">inventory_2</span>
                            <p className="text-sm text-text-muted font-medium">Nenhuma variação disponível.</p>
                        </div>
                    )}

                    {/* Free-text Observation */}
                    {totalCount > 0 && (
                        <div className="pt-4 border-t border-white/5 mt-4 space-y-2 animate-fade-in">
                            <label className="text-[10px] font-black text-text-muted uppercase tracking-[0.2em] px-1">
                                {t('digital_menu.catalog.observation_title') || 'Observações'}
                            </label>
                            <textarea
                                value={observation}
                                onChange={(e) => setObservation(e.target.value)}
                                maxLength={250}
                                rows={2}
                                placeholder={t('digital_menu.catalog.observation_placeholder') || 'Ex: Gelo e limão, bem gelada...'}
                                className="w-full bg-white/5 border border-white/10 rounded-2xl p-3.5 text-sm text-slate-200 placeholder-slate-500 focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all resize-none"
                            />
                            <div className="flex justify-between items-center px-1">
                                <span className="text-[9px] text-text-muted font-bold">
                                    {t('digital_menu.catalog.observation_char_limit') || 'Opcional (aplicada aos itens selecionados)'}
                                </span>
                                <span className="text-[9px] text-text-muted font-bold">
                                    {observation.length} / 250
                                </span>
                            </div>
                        </div>
                    )}
                </div>

                {/* Footer */}
                <div className="p-5 sm:p-6 pt-3 bg-white/[0.02] border-t border-white/5 space-y-3">
                    {selectedEntries.length > 0 && (
                        <div className="flex flex-wrap gap-1.5 max-h-20 overflow-y-auto">
                            {selectedEntries.map(({ variation, quantity }) => (
                                <span
                                    key={variation.name}
                                    className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-primary/20 border border-primary/40 text-xs font-bold text-white"
                                >
                                    <span>{quantity}x {variation.name}</span>
                                    <button
                                        type="button"
                                        onClick={() => clearVariation(variation.name)}
                                        aria-label={`Remover ${variation.name}`}
                                        className="text-white/70 hover:text-white leading-none cursor-pointer"
                                    >
                                        ×
                                    </button>
                                </span>
                            ))}
                        </div>
                    )}

                    <button
                        type="button"
                        onClick={handleConfirm}
                        disabled={totalCount === 0}
                        className={`w-full py-4 rounded-2xl font-black text-sm sm:text-base transition-all flex items-center justify-center gap-2.5 relative overflow-hidden group active:scale-95 ${
                            totalCount > 0
                                ? 'pf-keep-white bg-gradient-to-r from-primary to-[#06b6d4] text-white shadow-[0_20px_40px_-12px_rgba(139,92,246,0.4)] cursor-pointer'
                                : 'bg-white/5 text-text-muted cursor-not-allowed opacity-60'
                        }`}
                    >
                        {totalCount > 0 && (
                            <div className="absolute inset-0 bg-white/20 translate-y-full group-hover:translate-y-0 transition-transform duration-500" />
                        )}
                        <span className="material-symbols-outlined text-[22px] relative z-10">add_shopping_cart</span>
                        <span className="relative z-10 uppercase tracking-wider">
                            {totalCount > 1
                                ? `Adicionar ${totalCount} itens • ${formatCurrency(totalPrice)}`
                                : totalCount === 1
                                    ? `${t('digital_menu.catalog.add_variation_to_order') || 'Adicionar ao Pedido'} • ${formatCurrency(totalPrice)}`
                                    : (t('digital_menu.catalog.add_variation_to_order') || 'Adicionar ao Pedido')}
                        </span>
                    </button>
                </div>
            </div>
        </div>
    );
}

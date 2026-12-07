import { useEffect, useMemo, useState } from 'react';

const formatBRL = (value) =>
    `R$ ${Number(value || 0)
        .toFixed(2)
        .replace('.', ',')}`;

export default function ProductComplementModal({ isOpen, onClose, product, onConfirm }) {
    const [selectedVariationIdx, setSelectedVariationIdx] = useState(0);
    // Map: { [groupId]: { [optionId]: quantity } }
    const [selections, setSelections] = useState({});
    const [itemQuantity, setItemQuantity] = useState(1);
    const [observation, setObservation] = useState('');

    const variations = useMemo(() => {
        if (!product) return [];
        let raw = product.variations;
        if (typeof raw === 'string') {
            try {
                raw = JSON.parse(raw);
            } catch {
                raw = [];
            }
        }
        return Array.isArray(raw) ? raw : [];
    }, [product]);

    const groups = useMemo(() => {
        if (!product || !Array.isArray(product.complement_groups)) return [];
        return product.complement_groups;
    }, [product]);

    useEffect(() => {
        if (isOpen) {
            setSelectedVariationIdx(0);
            setSelections({});
            setItemQuantity(1);
            setObservation('');
        }
    }, [isOpen, product]);

    const basePrice = useMemo(() => {
        if (!product) return 0;
        if (variations.length > 0 && variations[selectedVariationIdx]) {
            return Number(variations[selectedVariationIdx].price || 0);
        }
        const promo = Number(product.promotional_price || 0);
        const regular = Number(product.price || 0);
        return promo > 0 && promo < regular ? promo : regular;
    }, [product, variations, selectedVariationIdx]);

    const groupStats = useMemo(() => {
        return groups.map((group) => {
            const groupMap = selections[group.id] || {};
            const totalSelected = Object.values(groupMap).reduce((sum, q) => sum + Number(q || 0), 0);
            const minQty = Math.max(0, Number(group.min_qty || 0));
            const maxQty = Math.max(0, Number(group.max_qty || 0));
            const validMin = totalSelected >= minQty;
            const validMax = maxQty === 0 || totalSelected <= maxQty;
            return {
                id: group.id,
                totalSelected,
                minQty,
                maxQty,
                isValid: validMin && validMax,
                missingCount: Math.max(0, minQty - totalSelected),
            };
        });
    }, [groups, selections]);

    const allGroupsValid = useMemo(() => groupStats.every((g) => g.isValid), [groupStats]);

    const complementsExtraUnit = useMemo(() => {
        let sum = 0;
        groups.forEach((group) => {
            const groupMap = selections[group.id] || {};
            (group.options || []).forEach((opt) => {
                const qty = Number(groupMap[opt.id] || 0);
                if (qty > 0) {
                    sum += Number(opt.price || 0) * qty;
                }
            });
        });
        return Math.round(sum * 100) / 100;
    }, [groups, selections]);

    const unitPrice = useMemo(() => Math.round((basePrice + complementsExtraUnit) * 100) / 100, [basePrice, complementsExtraUnit]);
    const totalPrice = useMemo(() => Math.round(unitPrice * itemQuantity * 100) / 100, [unitPrice, itemQuantity]);

    if (!isOpen || !product) return null;

    const getGroupTotal = (groupId, currentState = selections) => {
        const groupMap = currentState[groupId] || {};
        return Object.values(groupMap).reduce((sum, q) => sum + Number(q || 0), 0);
    };

    const handleSingleSelect = (group, option) => {
        setSelections((prev) => {
            const currentGroup = prev[group.id] || {};
            const isAlready = Number(currentGroup[option.id] || 0) > 0;
            if (isAlready && Number(group.min_qty || 0) === 0) {
                return { ...prev, [group.id]: {} };
            }
            return { ...prev, [group.id]: { [option.id]: 1 } };
        });
    };

    const handleMultipleToggle = (group, option) => {
        setSelections((prev) => {
            const currentGroup = { ...(prev[group.id] || {}) };
            const currentQty = Number(currentGroup[option.id] || 0);
            const maxQty = Math.max(0, Number(group.max_qty || 0));

            if (currentQty > 0) {
                delete currentGroup[option.id];
                return { ...prev, [group.id]: currentGroup };
            }

            const totalInGroup = getGroupTotal(group.id, prev);
            if (maxQty > 0 && totalInGroup >= maxQty) {
                return prev;
            }

            currentGroup[option.id] = 1;
            return { ...prev, [group.id]: currentGroup };
        });
    };

    const handleSummableDelta = (group, option, delta) => {
        setSelections((prev) => {
            const currentGroup = { ...(prev[group.id] || {}) };
            const currentQty = Number(currentGroup[option.id] || 0);
            const nextQty = currentQty + delta;

            if (nextQty <= 0) {
                delete currentGroup[option.id];
                return { ...prev, [group.id]: currentGroup };
            }

            const optMax = option.max_qty_per_option ? Number(option.max_qty_per_option) : 99;
            if (nextQty > optMax) return prev;

            const groupMax = Math.max(0, Number(group.max_qty || 0));
            const totalInGroup = getGroupTotal(group.id, prev);
            if (delta > 0 && groupMax > 0 && totalInGroup >= groupMax) {
                return prev;
            }

            currentGroup[option.id] = nextQty;
            return { ...prev, [group.id]: currentGroup };
        });
    };

    const handleConfirm = () => {
        if (!allGroupsValid) return;

        const selectedComplements = [];
        const summaryParts = [];

        groups.forEach((group) => {
            const groupMap = selections[group.id] || {};
            const labels = [];
            (group.options || []).forEach((opt) => {
                const qty = Number(groupMap[opt.id] || 0);
                if (qty > 0) {
                    selectedComplements.push({
                        group_id: group.id,
                        group_title: group.title,
                        option_id: opt.id,
                        option_name: opt.name,
                        pdv_code: opt.pdv_code || null,
                        quantity: qty,
                        unit_price: Number(opt.price || 0),
                    });
                    labels.push(qty > 1 ? `${qty}x ${opt.name}` : opt.name);
                }
            });
            if (labels.length > 0) {
                summaryParts.push(`${group.title}: ${labels.join(', ')}`);
            }
        });

        const chosenVar = variations[selectedVariationIdx] || null;
        const cleanObs = observation.trim();
        let rawObs = '';
        if (chosenVar?.name) {
            rawObs = cleanObs ? `${chosenVar.name} | Obs: ${cleanObs}` : chosenVar.name;
        } else {
            rawObs = cleanObs;
        }

        const displayName = chosenVar?.name ? `${product.name} (${chosenVar.name})` : product.name;

        onConfirm({
            product,
            quantity: itemQuantity,
            unitPrice,
            observation: rawObs,
            displayName,
            complementSummary: summaryParts.join(' • '),
            selectedComplements,
        });
    };

    return (
        <div className="fixed inset-0 z-[9999] flex items-center justify-center p-4" role="dialog" aria-modal="true">
            <div className="fixed inset-0 bg-black/65 backdrop-blur-sm" onClick={onClose} />

            <div className="relative w-full max-w-xl max-h-[90vh] bg-surface border border-border-subtle rounded-3xl shadow-2xl flex flex-col overflow-hidden text-text-main">
                {/* Header */}
                <div className="p-5 border-b border-border-subtle flex items-start justify-between gap-3 bg-surface-card">
                    <div className="flex items-center gap-3.5 min-w-0">
                        {product.image_url && (
                            <img
                                src={product.image_url.startsWith('http') ? product.image_url : `/storage/${product.image_url}`}
                                alt={product.name}
                                className="w-14 h-14 rounded-2xl object-cover border border-border-subtle shrink-0"
                            />
                        )}
                        <div className="min-w-0">
                            <span className="text-[10px] font-black uppercase tracking-widest text-purple-600 dark:text-purple-400">
                                {product.category || 'Produto'}
                            </span>
                            <h3 className="text-lg font-black text-text-main truncate">{product.name}</h3>
                            {product.description && (
                                <p className="text-xs text-text-muted line-clamp-2 mt-0.5">{product.description}</p>
                            )}
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        aria-label="Fechar complementos"
                        className="w-9 h-9 rounded-full bg-surface-hover text-text-muted hover:text-text-main flex items-center justify-center shrink-0 cursor-pointer"
                    >
                        <span className="material-symbols-outlined text-[18px]">close</span>
                    </button>
                </div>

                {/* Body */}
                <div className="p-5 overflow-y-auto flex-1 space-y-5 custom-scrollbar">
                    {/* Optional Variation Picker */}
                    {variations.length > 0 && (
                        <div className="space-y-2">
                            <div className="flex items-center justify-between">
                                <h4 className="text-xs font-black uppercase tracking-wider text-text-main">Tamanho / Opção</h4>
                                <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-purple-500/15 text-purple-600 dark:text-purple-400">
                                    Obrigatório
                                </span>
                            </div>
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                {variations.map((v, idx) => {
                                    const active = idx === selectedVariationIdx;
                                    return (
                                        <button
                                            key={v.name || idx}
                                            type="button"
                                            onClick={() => setSelectedVariationIdx(idx)}
                                            className={`p-3 rounded-xl border text-left transition-all flex items-center justify-between cursor-pointer ${
                                                active
                                                    ? 'border-purple-500 bg-purple-500/10 text-text-main'
                                                    : 'border-border-subtle bg-surface-card text-text-muted hover:border-purple-500/40'
                                            }`}
                                        >
                                            <span className="text-xs font-bold">{v.name}</span>
                                            <span className="text-xs font-mono font-bold text-emerald-600 dark:text-emerald-400">
                                                {formatBRL(v.price)}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    )}

                    {/* Complement Groups */}
                    {groups.map((group) => {
                        const stat = groupStats.find((s) => s.id === group.id) || {
                            totalSelected: 0,
                            minQty: 0,
                            maxQty: 1,
                            isValid: true,
                        };
                        const groupMap = selections[group.id] || {};
                        const isRequired = Number(group.min_qty || 0) >= 1;
                        const typeLabel =
                            group.selection_type === 'single'
                                ? 'Escolha 1 opção'
                                : group.selection_type === 'summable'
                                ? `Escolha até ${group.max_qty} unidade(s) (- / +)`
                                : `Escolha até ${group.max_qty} opção(ões)`;

                        return (
                            <div key={group.id} className="space-y-2.5 border-t border-border-subtle pt-4 first:border-t-0 first:pt-0">
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <h4 className="text-sm font-black text-text-main">{group.title}</h4>
                                        <p className="text-[11px] text-text-muted">{typeLabel}</p>
                                    </div>
                                    <div className="flex items-center gap-1.5 shrink-0">
                                        {isRequired ? (
                                            <span
                                                className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${
                                                    stat.isValid
                                                        ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                                        : 'bg-amber-500/15 text-amber-600 dark:text-amber-400'
                                                }`}
                                            >
                                                {stat.isValid
                                                    ? 'Ok'
                                                    : `Obrigatório (${stat.totalSelected}/${stat.minQty})`}
                                            </span>
                                        ) : (
                                            <span className="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-surface-hover text-text-muted">
                                                Opcional
                                            </span>
                                        )}
                                    </div>
                                </div>

                                <div className="space-y-2">
                                    {(group.options || []).map((option) => {
                                        const qty = Number(groupMap[option.id] || 0);
                                        const isSelected = qty > 0;
                                        const optionPrice = Number(option.price || 0);

                                        if (group.selection_type === 'summable') {
                                            return (
                                                <div
                                                    key={option.id}
                                                    className={`p-3 rounded-xl border flex items-center justify-between gap-3 transition-colors ${
                                                        isSelected
                                                            ? 'border-purple-500/60 bg-purple-500/10'
                                                            : 'border-border-subtle bg-surface-card'
                                                    }`}
                                                >
                                                    <div className="flex items-center gap-3 min-w-0">
                                                        {option.image_url && (
                                                            <img
                                                                src={option.image_url}
                                                                alt={option.name}
                                                                className="w-10 h-10 rounded-lg object-cover border border-border-subtle shrink-0"
                                                            />
                                                        )}
                                                        <div className="min-w-0">
                                                            <p className="text-xs font-bold text-text-main truncate">{option.name}</p>
                                                            {option.description && (
                                                                <p className="text-[11px] text-text-muted line-clamp-1">{option.description}</p>
                                                            )}
                                                            <p className="text-[11px] font-mono font-bold text-emerald-600 dark:text-emerald-400">
                                                                {optionPrice > 0 ? `+ ${formatBRL(optionPrice)}` : 'Grátis'}
                                                            </p>
                                                        </div>
                                                    </div>

                                                    <div className="flex items-center gap-1.5 shrink-0">
                                                        <button
                                                            type="button"
                                                            aria-label={`Diminuir ${option.name}`}
                                                            onClick={() => handleSummableDelta(group, option, -1)}
                                                            disabled={qty <= 0}
                                                            className="w-7 h-7 rounded-lg bg-surface-hover text-text-main font-bold flex items-center justify-center disabled:opacity-35 cursor-pointer"
                                                        >
                                                            -
                                                        </button>
                                                        <span className="w-6 text-center text-xs font-mono font-bold text-text-main">
                                                            {qty}
                                                        </span>
                                                        <button
                                                            type="button"
                                                            aria-label={`Adicionar ${option.name}`}
                                                            onClick={() => handleSummableDelta(group, option, 1)}
                                                            className="w-7 h-7 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white font-bold flex items-center justify-center cursor-pointer"
                                                        >
                                                            +
                                                        </button>
                                                    </div>
                                                </div>
                                            );
                                        }

                                        return (
                                            <button
                                                key={option.id}
                                                type="button"
                                                onClick={() =>
                                                    group.selection_type === 'single'
                                                        ? handleSingleSelect(group, option)
                                                        : handleMultipleToggle(group, option)
                                                }
                                                className={`w-full p-3 rounded-xl border text-left flex items-center justify-between gap-3 transition-colors cursor-pointer ${
                                                    isSelected
                                                        ? 'border-purple-500 bg-purple-500/10'
                                                        : 'border-border-subtle bg-surface-card hover:border-purple-500/40'
                                                }`}
                                            >
                                                <div className="flex items-center gap-3 min-w-0">
                                                    <span
                                                        className={`w-5 h-5 flex items-center justify-center border-2 shrink-0 ${
                                                            group.selection_type === 'single' ? 'rounded-full' : 'rounded-md'
                                                        } ${
                                                            isSelected
                                                                ? 'border-purple-600 bg-purple-600 pf-keep-white text-white'
                                                                : 'border-border-subtle'
                                                        }`}
                                                    >
                                                        {isSelected && (
                                                            <span className="material-symbols-outlined text-[13px]">check</span>
                                                        )}
                                                    </span>
                                                    {option.image_url && (
                                                        <img
                                                            src={option.image_url}
                                                            alt={option.name}
                                                            className="w-10 h-10 rounded-lg object-cover border border-border-subtle shrink-0"
                                                        />
                                                    )}
                                                    <div className="min-w-0">
                                                        <p className="text-xs font-bold text-text-main truncate">{option.name}</p>
                                                        {option.description && (
                                                            <p className="text-[11px] text-text-muted line-clamp-1">{option.description}</p>
                                                        )}
                                                    </div>
                                                </div>

                                                <span className="text-xs font-mono font-bold text-emerald-600 dark:text-emerald-400 shrink-0">
                                                    {optionPrice > 0 ? `+ ${formatBRL(optionPrice)}` : 'Grátis'}
                                                </span>
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>
                        );
                    })}

                    {/* Observation */}
                    <div className="pt-2 border-t border-border-subtle space-y-1.5">
                        <label className="text-[11px] font-bold uppercase tracking-wider text-text-muted">
                            Observação (opcional)
                        </label>
                        <textarea
                            value={observation}
                            onChange={(e) => setObservation(e.target.value)}
                            maxLength={250}
                            rows={2}
                            placeholder="Ex: Sem cebola, enviar talher..."
                            className="w-full rounded-xl bg-surface-card border border-border-subtle p-2.5 text-xs text-text-main placeholder:text-text-muted focus:outline-none focus:border-purple-500 resize-none"
                        />
                    </div>
                </div>

                {/* Footer */}
                <div className="p-4 border-t border-border-subtle bg-surface-card flex items-center justify-between gap-3">
                    <div className="flex items-center gap-1.5 bg-surface border border-border-subtle rounded-xl p-1">
                        <button
                            type="button"
                            onClick={() => setItemQuantity((q) => Math.max(1, q - 1))}
                            aria-label="Diminuir quantidade do item"
                            className="w-8 h-8 rounded-lg hover:bg-surface-hover font-bold text-text-main cursor-pointer"
                        >
                            -
                        </button>
                        <span className="w-7 text-center text-xs font-mono font-bold text-text-main">{itemQuantity}</span>
                        <button
                            type="button"
                            onClick={() => setItemQuantity((q) => Math.min(50, q + 1))}
                            aria-label="Aumentar quantidade do item"
                            className="w-8 h-8 rounded-lg hover:bg-surface-hover font-bold text-text-main cursor-pointer"
                        >
                            +
                        </button>
                    </div>

                    <button
                        type="button"
                        onClick={handleConfirm}
                        disabled={!allGroupsValid}
                        className="flex-1 h-11 px-4 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white font-bold text-xs flex items-center justify-between disabled:opacity-45 cursor-pointer shadow-sm"
                    >
                        <span>{allGroupsValid ? 'Adicionar ao pedido' : 'Complete os itens obrigatórios'}</span>
                        <span className="font-mono font-black">{formatBRL(totalPrice)}</span>
                    </button>
                </div>
            </div>
        </div>
    );
}

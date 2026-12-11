import { useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { norm } from '@/utils/normalize';

const defaultFormatCurrency = (val) =>
    `R$ ${Number(val || 0).toFixed(2).replace('.', ',')}`;

export default function TransferTableModal({
    isOpen,
    onClose,
    table,
    tables = [],
    isMobile = false,
    formatCurrency = defaultFormatCurrency,
    onTransferred,
}) {
    const activeOrders = useMemo(() => {
        if (!table) return [];
        if (Array.isArray(table.active_orders) && table.active_orders.length > 0) {
            return table.active_orders;
        }
        return table.active_order ? [table.active_order] : [];
    }, [table]);

    const allItems = useMemo(() => {
        const list = [];
        for (const order of activeOrders) {
            const code = order.short_code || String(order.id || '').substring(0, 5).toUpperCase();
            for (const item of order.items || []) {
                if (!item?.id) continue;
                list.push({
                    id: String(item.id),
                    quantity: Number(item.quantity || 1),
                    name: item.name || 'Item',
                    is_pizza: Boolean(item.is_pizza),
                    flavor_names: Array.isArray(item.flavor_names) ? item.flavor_names : [],
                    subtotal: Number(item.subtotal || 0),
                    orderCode: code,
                    orderStatus: order.status || 'pending',
                });
            }
        }
        return list;
    }, [activeOrders]);

    const freeTables = useMemo(() => {
        if (!table) return [];
        return (tables || []).filter(
            (candidate) => String(candidate.id) !== String(table.id) && candidate.status === 'free'
        );
    }, [tables, table]);

    const hasKitchenInProgress = useMemo(
        () => activeOrders.some((o) => ['pending', 'accepted', 'preparing'].includes(String(o.status || ''))),
        [activeOrders]
    );

    const [targetTableId, setTargetTableId] = useState('');
    const [tableSearch, setTableSearch] = useState('');
    const [selectedItemIds, setSelectedItemIds] = useState([]);
    const [notifyKitchen, setNotifyKitchen] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [errorMessage, setErrorMessage] = useState('');

    // Reset modal state whenever opened for a table
    useEffect(() => {
        if (!isOpen || !table) return;
        setTargetTableId('');
        setTableSearch('');
        setSelectedItemIds(allItems.map((it) => it.id));
        setNotifyKitchen(false);
        setSubmitting(false);
        setErrorMessage('');
    }, [isOpen, table?.id]); // eslint-disable-line react-hooks/exhaustive-deps

    // Close on ESC
    useEffect(() => {
        if (!isOpen) return undefined;
        const onKeyDown = (e) => {
            if (e.key === 'Escape' && !submitting) {
                onClose?.();
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [isOpen, submitting, onClose]);

    const filteredFreeTables = useMemo(() => {
        const q = norm(tableSearch);
        if (!q) return freeTables;
        return freeTables.filter((t) => norm(t.name).includes(q));
    }, [freeTables, tableSearch]);

    if (!isOpen || !table) return null;

    const selectedSet = new Set(selectedItemIds);
    const totalItemsCount = allItems.length;
    const selectedCount = selectedItemIds.length;
    const allSelected = totalItemsCount > 0 && selectedCount === totalItemsCount;
    const noneSelected = selectedCount === 0;
    const isPartial = selectedCount > 0 && selectedCount < totalItemsCount;
    const transferItemsChecked = selectedCount > 0;

    const selectedTotal = allItems.reduce(
        (sum, it) => (selectedSet.has(it.id) ? sum + Math.round(it.subtotal * 100) : sum),
        0
    ) / 100;
    const remainingTotal = allItems.reduce(
        (sum, it) => (!selectedSet.has(it.id) ? sum + Math.round(it.subtotal * 100) : sum),
        0
    ) / 100;

    const selectedTarget = freeTables.find((t) => String(t.id) === String(targetTableId));
    const targetNameLabel = selectedTarget?.name || 'nova mesa';

    const handleMasterToggle = (checked) => {
        if (checked) {
            setSelectedItemIds(allItems.map((it) => it.id));
        } else {
            setSelectedItemIds([]);
        }
    };

    const handleItemToggle = (itemId) => {
        setSelectedItemIds((prev) =>
            prev.includes(itemId)
                ? prev.filter((id) => id !== itemId)
                : [...prev, itemId]
        );
    };

    const handleConfirm = () => {
        if (!targetTableId || submitting) return;
        setSubmitting(true);
        setErrorMessage('');

        router.post(
            `/floor/${table.id}/transfer`,
            {
                target_table_id: targetTableId,
                transfer_items: transferItemsChecked,
                item_ids: transferItemsChecked ? selectedItemIds : [],
                notify_kitchen: notifyKitchen,
            },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    const flashErr = page?.props?.flash?.error;
                    if (flashErr) {
                        setErrorMessage(flashErr);
                        return;
                    }
                    onTransferred?.(targetTableId);
                    onClose?.();
                },
                onError: (errors) => {
                    const firstError =
                        errors?.target_table_id ||
                        errors?.item_ids ||
                        errors?.error ||
                        Object.values(errors || {})[0] ||
                        'Não foi possível transferir a mesa.';
                    setErrorMessage(String(firstError));
                },
                onFinish: () => {
                    setSubmitting(false);
                },
            }
        );
    };

    return (
        <div
            className="fixed inset-0 z-[10001] flex items-end sm:items-center justify-center sm:p-4"
            role="dialog"
            aria-modal="true"
            aria-label={`Transferir ${table.name}`}
        >
            {/* Backdrop */}
            <div
                className="absolute inset-0 bg-black/70 backdrop-blur-sm"
                onClick={() => !submitting && onClose?.()}
            />

            {/* Container */}
            <div
                onClick={(e) => e.stopPropagation()}
                className={`pf-app-shell relative z-10 w-full bg-background-dark border-border-subtle flex flex-col overflow-hidden shadow-2xl ${
                    isMobile
                        ? 'h-[94dvh] rounded-t-3xl border-t'
                        : 'sm:max-w-xl max-h-[90vh] rounded-t-3xl sm:rounded-2xl border'
                }`}
            >
                {/* Header */}
                <div className="px-5 py-4 bg-surface border-b border-border-subtle flex items-center justify-between gap-3 shrink-0">
                    <div className="flex items-center gap-3 min-w-0">
                        <div className="size-10 rounded-xl bg-primary/15 border border-primary/30 text-primary flex items-center justify-center shrink-0">
                            <span className="material-symbols-outlined text-[22px]">swap_horiz</span>
                        </div>
                        <div className="min-w-0">
                            <h3 className="text-base sm:text-lg font-black text-white truncate">
                                Transferir {table.name}
                            </h3>
                            <p className="text-xs text-text-muted truncate">
                                {totalItemsCount > 0
                                    ? `${totalItemsCount} ${totalItemsCount === 1 ? 'consumo ativo' : 'consumos ativos'} • ${formatCurrency(selectedTotal + remainingTotal)}`
                                    : 'Mesa aberta sem consumos lançados'}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={() => !submitting && onClose?.()}
                        aria-label="Fechar transferência"
                        className="size-9 rounded-xl bg-background-dark hover:bg-surface-hover border border-border-subtle text-text-muted hover:text-white flex items-center justify-center transition-colors shrink-0 cursor-pointer"
                    >
                        <span className="material-symbols-outlined text-[20px]">close</span>
                    </button>
                </div>

                {/* Body */}
                <div className="flex-1 overflow-y-auto custom-scrollbar p-5 space-y-5">
                    {errorMessage && (
                        <div className="p-3 rounded-xl bg-red-500/10 border border-red-500/30 text-red-400 text-xs font-bold flex items-center gap-2">
                            <span className="material-symbols-outlined text-[18px] shrink-0">error</span>
                            <span>{errorMessage}</span>
                        </div>
                    )}

                    {/* Step 1: Select Free Destination Table */}
                    <section className="space-y-3">
                        <div className="flex items-center justify-between gap-2">
                            <label className="text-xs font-black uppercase tracking-wider text-text-muted">
                                1. Escolha a mesa de destino (somente livres)
                            </label>
                            <span className="text-[11px] font-bold text-emerald-600 dark:text-emerald-400">
                                {freeTables.length} {freeTables.length === 1 ? 'livre' : 'livres'}
                            </span>
                        </div>

                        {freeTables.length > 8 && (
                            <div className="relative">
                                <span className="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-text-muted text-[18px]">
                                    search
                                </span>
                                <input
                                    type="text"
                                    value={tableSearch}
                                    onChange={(e) => setTableSearch(e.target.value)}
                                    placeholder="Buscar mesa livre..."
                                    className="w-full bg-surface border border-border-subtle rounded-xl pl-10 pr-3 py-2.5 text-sm text-white placeholder:text-text-muted focus:outline-none focus:border-primary/50"
                                />
                            </div>
                        )}

                        {freeTables.length === 0 ? (
                            <div className="p-5 rounded-2xl bg-surface border border-dashed border-border-subtle text-center space-y-1">
                                <span className="material-symbols-outlined text-3xl text-text-muted/60">event_busy</span>
                                <p className="text-sm font-bold text-white">Nenhuma mesa livre disponível</p>
                                <p className="text-xs text-text-muted">
                                    A transferência só é permitida para mesas livres no momento.
                                </p>
                            </div>
                        ) : filteredFreeTables.length === 0 ? (
                            <p className="text-xs text-text-muted text-center py-4 bg-surface rounded-xl border border-border-subtle">
                                Nenhuma mesa livre encontrada para "{tableSearch}".
                            </p>
                        ) : (
                            <div className="grid grid-cols-2 sm:grid-cols-3 gap-2.5 max-h-48 overflow-y-auto custom-scrollbar pr-1">
                                {filteredFreeTables.map((candidate) => {
                                    const isSelected = String(candidate.id) === String(targetTableId);
                                    return (
                                        <button
                                            key={candidate.id}
                                            type="button"
                                            onClick={() => setTargetTableId(String(candidate.id))}
                                            className={`p-3 rounded-xl border-2 text-left transition-all cursor-pointer flex items-center justify-between gap-2 ${
                                                isSelected
                                                    ? 'bg-primary/15 border-primary text-white shadow-sm'
                                                    : 'bg-surface border-border-subtle hover:border-emerald-500/50 text-white'
                                            }`}
                                        >
                                            <div className="min-w-0">
                                                <p className="text-sm font-black truncate">{candidate.name}</p>
                                                <p className="text-[11px] text-text-muted">
                                                    {candidate.seats || candidate.capacity || 4} lugares
                                                </p>
                                            </div>
                                            <span
                                                className={`size-5 rounded-full flex items-center justify-center shrink-0 ${
                                                    isSelected
                                                        ? 'bg-primary text-white'
                                                        : 'bg-emerald-500/15 text-emerald-500'
                                                }`}
                                            >
                                                <span className="material-symbols-outlined text-[14px]">
                                                    {isSelected ? 'check' : 'table_restaurant'}
                                                </span>
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                        )}
                    </section>

                    {/* Step 2: Consumptions Checkbox + Item-by-Item Picker */}
                    {totalItemsCount > 0 && (
                        <section className="space-y-3 pt-1 border-t border-border-subtle">
                            <p className="text-xs font-black uppercase tracking-wider text-text-muted">
                                2. Consumos da mesa
                            </p>

                            {/* Master Checkbox */}
                            <label className="flex items-start gap-3 p-3.5 rounded-2xl bg-surface border border-border-subtle cursor-pointer hover:border-primary/40 transition-colors select-none">
                                <input
                                    type="checkbox"
                                    checked={transferItemsChecked}
                                    onChange={(e) => handleMasterToggle(e.target.checked)}
                                    className="mt-0.5 size-5 rounded border-border-subtle accent-primary cursor-pointer shrink-0"
                                />
                                <div className="flex-1 min-w-0">
                                    <span className="block text-sm font-bold text-white">
                                        Levar consumos para a nova mesa
                                    </span>
                                    <span className="block text-xs text-text-muted mt-0.5 leading-snug">
                                        {allSelected
                                            ? `Todos os ${totalItemsCount} ${totalItemsCount === 1 ? 'item' : 'itens'} (${formatCurrency(selectedTotal)}) vão para ${targetNameLabel} e ${table.name} ficará livre.`
                                            : isPartial
                                                ? `Levando ${selectedCount} de ${totalItemsCount} itens (${formatCurrency(selectedTotal)}). Os outros ${totalItemsCount - selectedCount} (${formatCurrency(remainingTotal)}) ficam na ${table.name}.`
                                                : `Desmarcado: os consumos ficam na ${table.name} para fechamento separado e ${targetNameLabel} abre ocupada zerada (R$ 0,00).`}
                                    </span>
                                </div>
                            </label>

                            {/* Item-by-item selection list */}
                            <div className="space-y-2">
                                <div className="flex items-center justify-between text-[11px] font-bold text-text-muted px-1">
                                    <span>Selecione item por item (opcional):</span>
                                    <div className="flex items-center gap-2">
                                        {!allSelected && (
                                            <button
                                                type="button"
                                                onClick={() => handleMasterToggle(true)}
                                                className="text-primary hover:underline cursor-pointer"
                                            >
                                                Marcar todos
                                            </button>
                                        )}
                                        {!noneSelected && (
                                            <button
                                                type="button"
                                                onClick={() => handleMasterToggle(false)}
                                                className="text-text-muted hover:text-white hover:underline cursor-pointer"
                                            >
                                                Desmarcar todos
                                            </button>
                                        )}
                                    </div>
                                </div>

                                <div className="space-y-1.5 max-h-52 overflow-y-auto custom-scrollbar pr-1">
                                    {allItems.map((item) => {
                                        const checked = selectedSet.has(item.id);
                                        return (
                                            <label
                                                key={item.id}
                                                className={`flex items-start gap-3 p-3 rounded-xl border transition-all cursor-pointer select-none ${
                                                    checked
                                                        ? 'bg-primary/10 border-primary/40'
                                                        : 'bg-surface/60 border-border-subtle opacity-75 hover:opacity-100'
                                                }`}
                                            >
                                                <input
                                                    type="checkbox"
                                                    checked={checked}
                                                    onChange={() => handleItemToggle(item.id)}
                                                    className="mt-0.5 size-4 rounded border-border-subtle accent-primary cursor-pointer shrink-0"
                                                />
                                                <div className="flex-1 min-w-0">
                                                    <div className="flex items-center gap-1.5">
                                                        <span className="text-xs font-black text-primary">
                                                            {item.quantity}x
                                                        </span>
                                                        <span className="text-xs sm:text-sm font-semibold text-white truncate">
                                                            {item.is_pizza ? '🍕 ' : ''}{item.name}
                                                        </span>
                                                    </div>
                                                    {item.is_pizza && item.flavor_names.length > 0 && (
                                                        <p className="text-[11px] text-text-muted truncate mt-0.5">
                                                            {item.flavor_names.join(', ')}
                                                        </p>
                                                    )}
                                                </div>
                                                <span className="text-xs font-bold font-mono text-emerald-600 dark:text-emerald-400 shrink-0">
                                                    {formatCurrency(item.subtotal)}
                                                </span>
                                            </label>
                                        );
                                    })}
                                </div>
                            </div>
                        </section>
                    )}

                    {/* Step 3: Optional Kitchen Print Notice */}
                    <section className="pt-1 border-t border-border-subtle">
                        <label className="flex items-start gap-3 p-3.5 rounded-2xl bg-surface border border-border-subtle cursor-pointer hover:border-amber-500/40 transition-colors select-none">
                            <input
                                type="checkbox"
                                checked={notifyKitchen}
                                onChange={(e) => setNotifyKitchen(e.target.checked)}
                                className="mt-0.5 size-5 rounded border-border-subtle accent-amber-500 cursor-pointer shrink-0"
                            />
                            <div className="flex-1 min-w-0">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="text-sm font-bold text-white">
                                        Imprimir aviso de troca de mesa na cozinha
                                    </span>
                                    {hasKitchenInProgress && (
                                        <span className="px-2 py-0.5 rounded-full bg-amber-500/15 border border-amber-500/30 text-amber-500 dark:text-amber-300 text-[10px] font-black uppercase">
                                            Pedido em preparo
                                        </span>
                                    )}
                                </div>
                                <span className="block text-xs text-text-muted mt-0.5 leading-snug">
                                    O monitor KDS atualiza automaticamente. Marque esta opção se quiser enviar também um bilhete térmico "TROCA DE MESA — NÃO REFAZER" na impressora da cozinha.
                                </span>
                            </div>
                        </label>
                    </section>
                </div>

                {/* Footer */}
                <div className="px-5 py-4 bg-surface border-t border-border-subtle flex items-center justify-end gap-3 shrink-0">
                    <button
                        type="button"
                        onClick={() => !submitting && onClose?.()}
                        disabled={submitting}
                        className="px-4 py-3 rounded-xl text-sm font-bold text-text-muted hover:text-white hover:bg-white/5 transition-colors cursor-pointer disabled:opacity-50"
                    >
                        Cancelar
                    </button>
                    <button
                        type="button"
                        onClick={handleConfirm}
                        disabled={!targetTableId || submitting || freeTables.length === 0}
                        className="pf-keep-white flex-1 sm:flex-none px-5 py-3 rounded-xl bg-primary hover:bg-primary/90 text-white text-sm font-bold transition-all flex items-center justify-center gap-2 shadow-lg shadow-primary/25 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <span className="material-symbols-outlined text-[20px]">swap_horiz</span>
                        <span>
                            {submitting
                                ? 'Transferindo...'
                                : targetTableId
                                    ? `Confirmar para ${targetNameLabel}`
                                    : 'Selecione a mesa de destino'}
                        </span>
                    </button>
                </div>
            </div>
        </div>
    );
}

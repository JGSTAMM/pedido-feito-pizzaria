import { useState, useMemo, useEffect } from 'react';
import { useI18n } from '@/hooks/useI18n';
import { norm } from '@/utils/normalize';
import { extractFlavorIngredients } from '@/utils/pizzaIngredients';
import { aggregatePizzaFlavors, formatPizzaFlavorsSummary } from '@/utils/pizzaFlavors';

const BORDER_PRICE = 20.00;
const SWEET_FLAVOR_HINTS = [
    'doce', 'chocolate', 'nutella', 'morango', 'banana', 'prestigio',
    'romeu', 'brigadeiro', 'sensacao', 'confete', 'm&m', 'beijinho', 'pacoca', 'banoffee',
];

function isSweetFlavor(flavor) {
    const cat = norm(flavor?.flavor_category || '');
    if (cat === 'doce' || cat === 'sweet') return true;
    if (cat === 'salgada' || cat === 'tradicional' || cat === 'especial') return false;
    const name = norm(flavor?.name || '');
    return SWEET_FLAVOR_HINTS.some((hint) => name.includes(hint));
}

function getFlavorIngredientsPreview(flavor) {
    const raw = String(flavor?.ingredients || flavor?.description || '').trim();
    if (raw) return raw;
    const extracted = extractFlavorIngredients(flavor);
    return extracted.length > 0 ? extracted.join(', ') : '';
}

/**
 * Calculate pizza price mirroring PizzaPriceService exactly.
 *  Grande: max(flavor.base_price)
 *  Broto:  (flavor.base_price / 2) + 5
 */
function calculatePizzaPrice(size, selectedFlavors, selectedBorder) {
    if (!size || selectedFlavors.length === 0) return 0;

    let price = 0;

    if (size.is_broto) {
        // Broto: (price / 2) + 5
        price = (selectedFlavors[0].price / 2) + 5;
    } else {
        // Grande: max of all selected flavors
        price = Math.max(...selectedFlavors.map(f => f.price));
    }

    if (selectedBorder && !size.is_broto) {
        price += selectedBorder.price;
    }

    return price;
}

function formatBRL(value) {
    return `R$ ${value.toFixed(2).replace('.', ',')}`;
}

export default function PizzaBuilderModal({ isOpen, onClose, onConfirm, pizzaFlavors = [], pizzaSizes = [], borderOptions = [], initialFlavor = null }) {
    const { t } = useI18n();
    // Steps: 1 = Size, 2 = Flavors, 3 = Border + Resumo
    const [step, setStep] = useState(1);
    const [selectedSize, setSelectedSize] = useState(null);
    const [selectedFlavors, setSelectedFlavors] = useState([]);
    const [selectedBorder, setSelectedBorder] = useState(null);
    const [searchTerm, setSearchTerm] = useState('');
    const [flavorFilter, setFlavorFilter] = useState('all');
    const [observation, setObservation] = useState('');
    
    // Sub-modals states
    const [customizingFlavor, setCustomizingFlavor] = useState(null);
    const [editingFlavorIndex, setEditingFlavorIndex] = useState(null);
    const [tempExcluded, setTempExcluded] = useState(new Set());
    const [viewingInfoFlavor, setViewingInfoFlavor] = useState(null);
    const [inspectedFlavorIds, setInspectedFlavorIds] = useState(() => new Set());
    const [lastInspectedFlavorId, setLastInspectedFlavorId] = useState(null);
    
    // Track if the smart shortcut flavor has been processed
    const [consumedInitialFlavor, setConsumedInitialFlavor] = useState(false);

    useEffect(() => {
        if (isOpen) {
            setStep(1);
            setConsumedInitialFlavor(false);
        } else {
            reset();
        }
    }, [isOpen]);

    // Derived
    const maxFlavors = selectedSize?.max_flavors ?? 0;
    const totalPrice = useMemo(
        () => calculatePizzaPrice(selectedSize, selectedFlavors, selectedBorder),
        [selectedSize, selectedFlavors, selectedBorder]
    );

    const hasSweetAndSavory = useMemo(() => {
        let hasSweet = false;
        let hasSavory = false;
        for (const f of pizzaFlavors) {
            if (isSweetFlavor(f)) hasSweet = true;
            else hasSavory = true;
            if (hasSweet && hasSavory) return true;
        }
        return false;
    }, [pizzaFlavors]);

    const filteredFlavors = useMemo(() => {
        let list = pizzaFlavors;

        if (flavorFilter === 'doce') {
            list = list.filter((f) => isSweetFlavor(f));
        } else if (flavorFilter === 'salgada') {
            list = list.filter((f) => !isSweetFlavor(f));
        }

        if (!searchTerm.trim()) return list;
        const term = norm(searchTerm);
        return list.filter((f) => {
            const haystack = `${norm(f.name)} ${norm(f.ingredients)} ${norm(f.description)}`;
            return haystack.includes(term);
        });
    }, [pizzaFlavors, searchTerm, flavorFilter]);

    const flavorIngredientsToToggle = useMemo(
        () => extractFlavorIngredients(customizingFlavor),
        [customizingFlavor]
    );

    // Handlers
    const reset = () => {
        setStep(1);
        setSelectedSize(null);
        setSelectedFlavors([]);
        setSelectedBorder(null);
        setSearchTerm('');
        setFlavorFilter('all');
        setObservation('');
        setCustomizingFlavor(null);
        setEditingFlavorIndex(null);
        setTempExcluded(new Set());
        setViewingInfoFlavor(null);
        setInspectedFlavorIds(new Set());
        setLastInspectedFlavorId(null);
    };

    const handleClose = () => {
        reset();
        onClose();
    };

    const handleInspectFlavor = (flavor) => {
        setViewingInfoFlavor(flavor);
        setLastInspectedFlavorId(flavor.id);
        setInspectedFlavorIds((prev) => {
            const next = new Set(prev);
            next.add(flavor.id);
            return next;
        });
    };

    const handleSelectSize = (size) => {
        setSelectedSize(size);
        setSelectedFlavors([]);
        setSelectedBorder(null); // Reset border on size change
        setFlavorFilter('all');
        setSearchTerm('');
        setInspectedFlavorIds(new Set());
        setLastInspectedFlavorId(null);
        setStep(2);
        
        if (initialFlavor && !consumedInitialFlavor && !initialFlavor.is_out_of_stock && initialFlavor.is_available !== false) {
            setCustomizingFlavor(initialFlavor);
            setTempExcluded(new Set());
            setConsumedInitialFlavor(true);
        }
    };

    const isFlavorUnavailable = (flavor) => Boolean(flavor?.is_out_of_stock) || flavor?.is_available === false;

    const addFlavorWithCustomization = (flavor) => {
        if (isFlavorUnavailable(flavor) || selectedFlavors.length >= maxFlavors) return;

        setEditingFlavorIndex(null);
        setCustomizingFlavor(flavor);
        setTempExcluded(new Set());
    };

    const addFlavorQuick = (flavor) => {
        if (isFlavorUnavailable(flavor) || selectedFlavors.length >= maxFlavors) return;
        setSelectedFlavors((prev) => [...prev, { ...flavor, excludedIngredients: new Set() }]);
    };

    const removeFlavorAtIndex = (index) => {
        setSelectedFlavors((prev) => prev.filter((_, idx) => idx !== index));
    };

    const removeLastFlavorById = (flavorId) => {
        setSelectedFlavors((prev) => {
            const lastIdx = prev.map((f) => f.id).lastIndexOf(flavorId);
            if (lastIdx === -1) return prev;
            return prev.filter((_, idx) => idx !== lastIdx);
        });
    };

    const groupedSummaryFlavors = useMemo(() => {
        const total = selectedFlavors.length;
        if (total === 0) return [];

        const grouped = new Map();
        selectedFlavors.forEach((f) => {
            const excludedSorted = f.excludedIngredients && f.excludedIngredients.size > 0
                ? [...f.excludedIngredients].sort()
                : [];
            const key = `${f.id}::${excludedSorted.join('|')}`;
            const existing = grouped.get(key);
            if (existing) {
                existing.count += 1;
            } else {
                grouped.set(key, {
                    key,
                    id: f.id,
                    name: f.name,
                    excluded: excludedSorted,
                    count: 1,
                });
            }
        });

        return Array.from(grouped.values()).map((entry) => ({
            ...entry,
            total,
            fraction: entry.count === total ? null : `${entry.count}/${total}`,
        }));
    }, [selectedFlavors]);

    const aggregatedFlavorPreview = useMemo(
        () => aggregatePizzaFlavors(selectedFlavors.map((f) => f.name)),
        [selectedFlavors]
    );

    const editSelectedFlavorIngredients = (flavor, index) => {
        setEditingFlavorIndex(index);
        setCustomizingFlavor(flavor);
        setTempExcluded(new Set(flavor.excludedIngredients || []));
    };

    const confirmFlavorCustomization = () => {
        if (editingFlavorIndex !== null) {
            setSelectedFlavors(prev => prev.map((item, idx) => (
                idx === editingFlavorIndex
                    ? { ...item, excludedIngredients: new Set(tempExcluded) }
                    : item
            )));
        } else {
            setSelectedFlavors(prev => [...prev, { ...customizingFlavor, excludedIngredients: new Set(tempExcluded) }]);
        }
        setEditingFlavorIndex(null);
        setCustomizingFlavor(null);
    };

    const handleConfirm = () => {
        if (!selectedSize || selectedFlavors.length === 0) return;

        const sizeName = selectedSize.is_broto ? 'Broto' : `Grande (35cm)`;
        const fractionLabel = formatPizzaFlavorsSummary(selectedFlavors.map(f => f.name));

        // Build observation with exclusions PER FLAVOR using pipe separator
        let obsParts = [];
        selectedFlavors.forEach(f => {
            if (f.excludedIngredients && f.excludedIngredients.size > 0) {
                const prefix = t('digital_menu.pizza_builder.modification_prefix');
                f.excludedIngredients.forEach(ingredient => {
                    obsParts.push(`⚠️ ${f.name}: ${prefix} ${ingredient}`);
                });
            }
        });
        
        let finalObservation = '';
        if (obsParts.length > 0) {
            finalObservation = obsParts.join('|');
        }

        if (observation.trim()) {
            finalObservation = finalObservation 
                ? `${finalObservation}|Obs: ${observation.trim()}` 
                : `Obs: ${observation.trim()}`;
        }

        const pizzaItem = {
            key: `pizza_custom_${Date.now()}`,
            type: 'pizza_custom',
            name: `Pizza ${sizeName}`,
            description: fractionLabel,
            border: (selectedBorder && !selectedSize?.is_broto) ? selectedBorder.name : null,
            price: totalPrice,
            quantity: 1,
            image_url: null,
            category: 'Pizzas',
            observation: finalObservation || null,
            // Backend payload
            size_id: selectedSize.id,
            flavor_ids: selectedFlavors.map(f => f.id),
            border_id: (!selectedSize?.is_broto) ? selectedBorder?.id : null,
        };

        onConfirm(pizzaItem);
        handleClose();
    };

    if (!isOpen) return null;

    return (
        <div
            className="fixed inset-0 z-[9999] bg-black/60 sm:flex sm:items-center sm:justify-center sm:p-4 sm:backdrop-blur-sm"
            onClick={handleClose}
        >
            <div
                className="pf-app-shell w-full h-[100dvh] bg-[#120F1D] flex flex-col overflow-hidden sm:relative sm:w-full sm:max-w-5xl sm:min-h-[600px] sm:max-h-[92vh] sm:rounded-2xl sm:border sm:border-border-subtle sm:shadow-2xl sm:animate-scale-in"
                onClick={e => e.stopPropagation()}
            >
                {/* Header */}
                <div className="flex items-center justify-between p-4 sm:p-6 border-b border-border-subtle shrink-0">
                    <div className="flex items-center gap-3">
                        <div className="size-9 sm:w-10 sm:h-10 rounded-xl bg-primary/20 flex items-center justify-center text-primary">
                            <span className="material-symbols-outlined text-[20px] sm:text-[24px]">local_pizza</span>
                        </div>
                        <div>
                            <h2 className="text-lg sm:text-xl font-bold text-white tracking-tight">Montar Pizza</h2>
                            <p className="text-xs text-text-muted">
                                {step === 1 && 'Escolha o tamanho da pizza'}
                                {step === 2 && `Escolha até ${maxFlavors} sabor${maxFlavors > 1 ? 'es' : ''}`}
                                {step === 3 && 'Escolha a borda e confirme'}
                            </p>
                        </div>
                    </div>
                    <div className="flex items-center gap-3">
                        {/* Step Indicators */}
                        <div className="hidden sm:flex items-center gap-1.5 border-r border-border-subtle pr-4 mr-1">
                            {[1, 2, 3].map(s => (
                                <div
                                    key={s}
                                    className={`w-2.5 h-2.5 rounded-full transition-all ${s <= step ? 'bg-primary shadow-[0_0_6px_rgba(139,92,246,0.5)]' : 'bg-surface-hover'}`}
                                />
                            ))}
                        </div>
                        <button onClick={handleClose} className="size-9 flex items-center justify-center rounded-xl bg-surface hover:bg-surface-hover text-text-muted hover:text-white border border-border-subtle transition-all">
                            <span className="material-symbols-outlined text-[20px]">close</span>
                        </button>
                    </div>
                </div>

                {/* Content */}
                <div className="flex-1 overflow-y-auto p-4 sm:p-6 custom-scrollbar relative">
                    
                    {/* ─── Step 1: Size Selection ─── */}
                    {step === 1 && (
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            {pizzaSizes.map(size => (
                                <button
                                    key={size.id}
                                    onClick={() => handleSelectSize(size)}
                                    className="group bg-surface border border-border-subtle rounded-2xl p-5 text-left hover:border-primary/40 hover:shadow-lg hover:shadow-primary/10 transition-all flex items-center gap-4 sm:flex-col sm:items-start sm:gap-4 active:scale-[0.98]"
                                >
                                    <div className="size-14 sm:w-16 sm:h-16 rounded-2xl bg-primary/10 flex items-center justify-center text-primary group-hover:bg-primary/20 transition-colors flex-shrink-0">
                                        <span className="material-symbols-outlined text-2xl sm:text-3xl">{size.is_broto ? 'circle' : 'panorama_fish_eye'}</span>
                                    </div>
                                    <div className="flex-1 sm:flex-none">
                                        <h3 className="text-base sm:text-lg font-bold text-white mb-1">{size.name}</h3>
                                        <p className="text-sm text-text-muted">
                                            {size.slices} fatias • Até {size.max_flavors} sabor{size.max_flavors > 1 ? 'es' : ''}
                                        </p>
                                    </div>
                                    <div className="hidden sm:block mt-auto pt-3 border-t border-border-subtle w-full text-right">
                                        <span className="text-xs text-primary font-bold uppercase tracking-wider group-hover:tracking-widest transition-all">Selecionar →</span>
                                    </div>
                                </button>
                            ))}
                        </div>
                    )}

                    {/* ─── Step 2: Flavor Selection ─── */}
                    {step === 2 && (
                        <div>
                            {/* Actions Header */}
                            <div className="flex items-center justify-between mb-4 flex-wrap gap-3">
                                <div className="flex items-center gap-2">
                                    <button onClick={() => { setStep(1); setSelectedSize(null); setSelectedFlavors([]); }} className="p-2 rounded-xl border border-border-subtle bg-surface hover:bg-surface-hover hover:border-primary/30 text-text-muted hover:text-white transition-all">
                                        <span className="material-symbols-outlined text-[20px]">arrow_back</span>
                                    </button>
                                    <span className="text-white font-bold text-sm bg-surface px-3 py-2 rounded-xl border border-border-subtle">
                                        {selectedSize?.name} <span className="text-text-muted/50 mx-1">|</span> <span className="text-primary">{selectedFlavors.length}/{maxFlavors}</span>
                                    </span>
                                </div>
                                {/* Search */}
                                <div className="relative w-full sm:w-auto flex-1 sm:max-w-[300px]">
                                    <span className="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-text-muted text-[18px]">search</span>
                                    <input
                                        type="text"
                                        placeholder="Buscar sabor ou ingrediente..."
                                        value={searchTerm}
                                        onChange={e => setSearchTerm(e.target.value)}
                                        className="w-full bg-surface border border-border-subtle rounded-xl pl-10 pr-9 py-2.5 text-sm text-white placeholder-text-muted/50 focus:outline-none focus:border-primary/50 transition-all"
                                    />
                                    {searchTerm && (
                                        <button
                                            type="button"
                                            onClick={() => setSearchTerm('')}
                                            aria-label="Limpar busca de sabor"
                                            className="absolute right-2.5 top-1/2 -translate-y-1/2 size-6 rounded-full flex items-center justify-center text-text-muted hover:text-white hover:bg-white/10 transition-colors"
                                        >
                                            <span className="material-symbols-outlined text-[16px]">close</span>
                                        </button>
                                    )}
                                </div>
                            </div>

                            {/* Quick Type Filters (Salgadas / Doces) */}
                            {hasSweetAndSavory && (
                                <div className="flex gap-2 mb-4 overflow-x-auto scrollbar-hide pb-0.5">
                                    {[
                                        { id: 'all', label: 'Todos' },
                                        { id: 'salgada', label: 'Salgadas' },
                                        { id: 'doce', label: 'Doces' },
                                    ].map((tab) => {
                                        const active = flavorFilter === tab.id;
                                        return (
                                            <button
                                                key={tab.id}
                                                type="button"
                                                onClick={() => setFlavorFilter(tab.id)}
                                                className={`px-3.5 py-1.5 rounded-xl text-xs font-bold whitespace-nowrap transition-all border cursor-pointer ${
                                                    active
                                                        ? 'bg-primary/15 text-primary border-primary/35'
                                                        : 'bg-surface text-text-muted border-border-subtle hover:bg-surface-hover hover:text-white'
                                                }`}
                                            >
                                                {tab.label}
                                            </button>
                                        );
                                    })}
                                </div>
                            )}

                            {/* Selected Flavors Chips */}
                            {selectedFlavors.length > 0 && (
                                <div className="mb-5 space-y-2">
                                    <div className="flex flex-wrap gap-2">
                                        {selectedFlavors.map((f, idx) => (
                                            <span key={`${f.id}-${idx}`} className="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-primary/15 text-primary border border-primary/20 text-sm font-bold shadow-sm">
                                                <span className="text-primary/70">{selectedFlavors.length > 1 ? `1/${selectedFlavors.length}` : 'Inteira'}</span> {f.name}
                                                {f.excludedIngredients && f.excludedIngredients.size > 0 && (
                                                    <span className="text-xs text-red-400 bg-red-400/10 px-1.5 py-0.5 rounded ml-0.5" title="Restrições aplicadas">
                                                        -{f.excludedIngredients.size}
                                                    </span>
                                                )}
                                                <button
                                                    type="button"
                                                    onClick={() => editSelectedFlavorIngredients(f, idx)}
                                                    title="Personalizar ingredientes"
                                                    className="text-primary/80 hover:text-white ml-1 flex items-center cursor-pointer"
                                                >
                                                    <span className="material-symbols-outlined text-[15px]">edit</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => removeFlavorAtIndex(idx)}
                                                    aria-label={`Remover parte ${idx + 1} (${f.name})`}
                                                    className="text-primary/60 hover:text-red-400 flex items-center cursor-pointer"
                                                >
                                                    <span className="material-symbols-outlined text-[16px]">close</span>
                                                </button>
                                            </span>
                                        ))}
                                    </div>
                                    {aggregatedFlavorPreview.some((g) => g.count > 1) && (
                                        <p className="text-xs font-bold text-emerald-700 dark:text-emerald-400">
                                            Divisão da pizza: {aggregatedFlavorPreview.map((g) => g.label).join(' + ')}
                                        </p>
                                    )}
                                </div>
                            )}

                            {/* Flavor Grid */}
                            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5 sm:gap-3">
                                {filteredFlavors.length === 0 ? (
                                    <div className="col-span-full py-10 text-center bg-surface border border-border-subtle rounded-2xl">
                                        <span className="material-symbols-outlined text-4xl text-text-muted/50 mb-2">search_off</span>
                                        <p className="text-sm text-text-muted font-medium">Nenhum sabor encontrado para "{searchTerm}".</p>
                                    </div>
                                ) : filteredFlavors.map(flavor => {
                                    const isUnavailable = isFlavorUnavailable(flavor);
                                    const selectedCount = selectedFlavors.filter(f => f.id === flavor.id).length;
                                    const isSelected = selectedCount > 0;
                                    const limitReached = selectedFlavors.length >= maxFlavors;
                                    const isFull = limitReached && !isSelected;
                                    const isInspected = inspectedFlavorIds.has(flavor.id);
                                    const isLastInspected = lastInspectedFlavorId === flavor.id;
                                    const ingredientsPreview = getFlavorIngredientsPreview(flavor);

                                    return (
                                        <div
                                            key={flavor.id}
                                            data-flavor-card={flavor.id}
                                            data-out-of-stock={isUnavailable ? 'true' : undefined}
                                            className={`relative flex items-start gap-2.5 border rounded-2xl p-3.5 sm:p-4 transition-all ${
                                                isUnavailable
                                                    ? 'bg-red-500/[0.04] border-red-500/30 opacity-65'
                                                    : isSelected
                                                        ? 'bg-surface border-primary shadow-[0_0_15px_rgba(139,92,246,0.15)] bg-primary/5'
                                                        : isFull
                                                            ? 'bg-surface border-border-subtle opacity-40'
                                                            : isLastInspected
                                                                ? 'border-primary/70 bg-primary/10 ring-2 ring-primary/40 shadow-[0_0_15px_rgba(139,92,246,0.12)] hover:bg-primary/15'
                                                                : isInspected
                                                                    ? 'border-primary/40 bg-primary/[0.05] hover:bg-surface-hover'
                                                                    : 'bg-surface border-border-subtle hover:border-primary/30 hover:bg-surface-hover'
                                            }`}
                                        >
                                            <button
                                                type="button"
                                                onClick={() => !isUnavailable && !limitReached && addFlavorWithCustomization(flavor)}
                                                disabled={isUnavailable || limitReached}
                                                aria-disabled={isUnavailable ? 'true' : undefined}
                                                className="flex-1 min-w-0 text-left flex flex-col gap-1 disabled:cursor-not-allowed cursor-pointer"
                                            >
                                                <div className="flex items-center flex-wrap gap-1.5">
                                                    <h4 className={`font-semibold text-sm sm:text-[15px] leading-snug break-words ${isUnavailable ? 'text-text-muted' : 'text-white'}`}>
                                                        {flavor.name}
                                                    </h4>
                                                    {isUnavailable && (
                                                        <span className="inline-flex items-center gap-0.5 px-2 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-red-500/15 text-red-500 dark:text-red-400 border border-red-500/35">
                                                            <span className="material-symbols-outlined text-[12px]">block</span>
                                                            Em falta
                                                        </span>
                                                    )}
                                                </div>
                                                {isUnavailable ? (
                                                    <p className="text-xs font-semibold text-red-500/80 dark:text-red-400/85 leading-snug">
                                                        Sabor em falta — indisponível
                                                    </p>
                                                ) : (
                                                    ingredientsPreview && (
                                                        <p className="text-xs text-text-muted leading-snug line-clamp-2">
                                                            {ingredientsPreview}
                                                        </p>
                                                    )
                                                )}
                                                <p className={`font-bold text-[13px] mt-0.5 font-mono ${isUnavailable ? 'text-text-muted line-through' : 'text-emerald-700 dark:text-emerald-400'}`}>
                                                    {formatBRL(flavor.price)}
                                                </p>
                                            </button>

                                            <div className="flex flex-col items-end gap-1.5 shrink-0">
                                                <button
                                                    type="button"
                                                    onClick={() => handleInspectFlavor(flavor)}
                                                    aria-label={`Ver ingredientes de ${flavor.name}`}
                                                    title="Ver Ingredientes"
                                                    className={`size-8 rounded-full border flex items-center justify-center transition-all shadow-sm cursor-pointer ${
                                                        isInspected
                                                            ? 'bg-primary/15 border-primary/40 text-primary'
                                                            : 'bg-white/5 border-white/10 text-text-muted hover:text-white hover:bg-white/10'
                                                    }`}
                                                >
                                                    <span className="material-symbols-outlined text-[17px]">info</span>
                                                </button>
                                                {isSelected && (
                                                    <div className="flex items-center gap-1 rounded-full bg-primary/15 border border-primary/40 p-0.5">
                                                        <button
                                                            type="button"
                                                            onClick={() => removeLastFlavorById(flavor.id)}
                                                            aria-label={`Remover uma parte de ${flavor.name}`}
                                                            title="Remover 1 parte"
                                                            className="size-6 rounded-full bg-surface hover:bg-red-500/20 text-white hover:text-red-400 flex items-center justify-center cursor-pointer transition-colors"
                                                        >
                                                            <span className="material-symbols-outlined text-[15px]">remove</span>
                                                        </button>
                                                        <span className="min-w-[22px] text-center text-xs font-black text-primary px-0.5">
                                                            {selectedCount}x
                                                        </span>
                                                        {maxFlavors > 1 && (
                                                            <button
                                                                type="button"
                                                                onClick={() => addFlavorQuick(flavor)}
                                                                disabled={limitReached}
                                                                aria-label={`Adicionar mais uma parte de ${flavor.name}`}
                                                                title="Repetir sabor (+1 parte)"
                                                                className="pf-keep-white size-6 rounded-full bg-primary hover:bg-primary/80 text-white flex items-center justify-center cursor-pointer transition-colors disabled:opacity-35 disabled:cursor-not-allowed"
                                                            >
                                                                <span className="material-symbols-outlined text-[15px]">add</span>
                                                            </button>
                                                        )}
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    )}

                    {/* ─── Step 3: Border + Confirmation ─── */}
                    {step === 3 && (
                        <div>
                            <button onClick={() => setStep(2)} className="flex items-center gap-2 px-3 py-2 bg-surface hover:bg-surface-hover border border-border-subtle rounded-xl text-text-muted hover:text-white mb-6 transition-all w-fit">
                                <span className="material-symbols-outlined text-[18px]">arrow_back</span>
                                <span className="text-sm font-bold">Voltar aos Sabores</span>
                            </button>

                            {/* Order Summary */}
                            <div className="bg-gradient-to-br from-surface to-background-dark rounded-2xl border border-border-subtle p-5 sm:p-6 mb-6">
                                <h3 className="text-xs font-bold text-text-muted uppercase tracking-wider mb-4 border-b border-border-subtle pb-2">Resumo da Pizza</h3>
                                <div className="space-y-4">
                                    <div className="flex justify-between items-center">
                                        <span className="text-text-muted font-medium text-sm">Tamanho</span>
                                        <span className="text-white font-bold">{selectedSize?.name} <span className="text-text-muted/60 font-normal">({selectedSize?.slices} fatias)</span></span>
                                    </div>
                                    <div className="flex justify-between items-start">
                                        <span className="text-text-muted font-medium text-sm mt-0.5">Sabores</span>
                                        <div className="text-right max-w-[70%] flex flex-col gap-2">
                                            {groupedSummaryFlavors.map((entry) => (
                                                <div key={entry.key} className="flex flex-col items-end">
                                                    <span className="text-white font-bold">
                                                        {entry.fraction && <span className="text-primary font-mono text-sm mr-1">{entry.fraction}</span>}
                                                        {entry.name}
                                                    </span>
                                                    {entry.excluded.length > 0 && (
                                                        <span className="text-red-400 font-semibold text-xs bg-red-400/10 px-2 py-0.5 rounded border border-red-400/20 mt-1">
                                                            - Sem {entry.excluded.join(', ')}
                                                        </span>
                                                    )}
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                    <div className="pt-3 border-t border-border-subtle text-xs text-text-muted font-mono bg-black/20 p-2 rounded-lg break-words">
                                        {selectedSize?.is_broto
                                            ? `Regra Broto: (Maior Sabor / 2) + R$ 5,00`
                                            : `Regra Grande: Valor baseia-se no sabor mais caro`
                                        }
                                    </div>
                                </div>
                            </div>

                            {/* Border Selection */}
                            <h3 className="text-xs font-bold text-text-muted uppercase tracking-wider mb-3">Borda Recheada <span className="font-normal normal-case">(Opcional)</span></h3>

                            {selectedSize?.is_broto ? (
                                <div className="p-4 rounded-2xl border border-orange-500/20 bg-orange-500/10 text-orange-700 dark:text-orange-400 text-sm flex items-start gap-3">
                                    <span className="material-symbols-outlined mt-0.5">info</span>
                                    <p className="font-medium leading-relaxed">Bordas recheadas não estão disponíveis para o tamanho Broto.</p>
                                </div>
                            ) : (
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <button
                                        onClick={() => setSelectedBorder(null)}
                                        className={`p-4 rounded-2xl border text-left transition-all relative overflow-hidden ${!selectedBorder
                                            ? 'border-primary bg-primary/10 shadow-[0_0_15px_rgba(139,92,246,0.1)]'
                                            : 'border-border-subtle bg-surface hover:border-primary/30 hover:bg-surface-hover'
                                            }`}
                                    >
                                        <div className="flex items-center gap-3">
                                            <div className={`w-5 h-5 rounded-full border-2 flex items-center justify-center shrink-0 ${!selectedBorder ? 'border-primary' : 'border-text-muted/50'}`}>
                                                {!selectedBorder && <div className="w-2.5 h-2.5 rounded-full bg-primary" />}
                                            </div>
                                            <div>
                                                <p className="text-white font-bold text-sm">Sem Borda</p>
                                                <p className="text-[11px] text-text-muted mt-0.5">Assamento tradicional</p>
                                            </div>
                                        </div>
                                    </button>

                                    {borderOptions.map(border => (
                                        <button
                                            key={border.id}
                                            onClick={() => setSelectedBorder(border)}
                                            className={`p-4 rounded-2xl border text-left transition-all ${selectedBorder?.id === border.id
                                                ? 'border-primary bg-primary/10 shadow-[0_0_15px_rgba(139,92,246,0.1)]'
                                                : 'border-border-subtle bg-surface hover:border-primary/30 hover:bg-surface-hover'
                                                }`}
                                        >
                                            <div className="flex items-center gap-3">
                                                <div className={`w-5 h-5 rounded-full border-2 flex items-center justify-center shrink-0 ${selectedBorder?.id === border.id ? 'border-primary' : 'border-text-muted/50'}`}>
                                                    {selectedBorder?.id === border.id && <div className="w-2.5 h-2.5 rounded-full bg-primary" />}
                                                </div>
                                                <div className="flex-1 min-w-0">
                                                    <p className="text-white font-bold text-sm leading-snug break-words">{border.name}</p>
                                                    <p className="text-[11px] text-emerald-700 dark:text-emerald-400 font-mono font-bold mt-0.5">+ {formatBRL(border.price)}</p>
                                                </div>
                                            </div>
                                        </button>
                                    ))}
                                </div>
                            )}

                            {/* Observation Field */}
                            <div className="mt-6">
                                <h3 className="text-xs font-bold text-text-muted uppercase tracking-wider mb-3">Observações Gerais <span className="font-normal normal-case">(Opcional)</span></h3>
                                <textarea
                                    value={observation}
                                    onChange={e => setObservation(e.target.value)}
                                    placeholder="Ex: Ponto da massa, cortar diferente..."
                                    rows={2}
                                    className="w-full bg-surface border border-border-subtle rounded-2xl px-4 py-3 text-white text-sm placeholder:text-text-muted/50 focus:border-primary/50 focus:ring-1 focus:ring-primary/50 outline-none transition-all resize-none shadow-inner"
                                />
                            </div>
                        </div>
                    )}
                </div>

                {/* Footer with price and actions */}
                <div className="p-4 sm:p-5 border-t border-border-subtle bg-surface shrink-0 flex items-center justify-between">
                    <div>
                        <p className="text-[11px] font-bold text-text-muted uppercase tracking-wider mb-0.5">Total da pizza</p>
                        <p className="text-xl sm:text-2xl font-black text-emerald-700 dark:text-emerald-400 font-mono tracking-tight">{formatBRL(totalPrice)}</p>
                    </div>
                    <div className="flex gap-3">
                        {step === 2 && selectedFlavors.length > 0 && (
                            <button
                                onClick={() => setStep(3)}
                                className="pf-keep-white px-6 py-3 rounded-xl bg-primary hover:bg-[#0891b2] text-white font-bold text-sm shadow-[0_0_15px_rgba(139,92,246,0.2)] transition-all flex items-center gap-2"
                            >
                                Avançar
                                <span className="material-symbols-outlined text-[20px]">arrow_forward</span>
                            </button>
                        )}
                        {step === 3 && (
                            <button
                                onClick={handleConfirm}
                                className="pf-keep-white px-6 py-3.5 rounded-xl bg-primary hover:bg-[#0891b2] text-white font-bold text-sm shadow-[0_0_15px_rgba(139,92,246,0.3)] transition-all flex items-center gap-2"
                            >
                                <span className="material-symbols-outlined text-[20px]">add_shopping_cart</span>
                                Adicionar
                            </button>
                        )}
                    </div>
                </div>

                {/* ─── Customization Sub-Modal (Step 2.5) ─── */}
                {customizingFlavor && (
                    <div className="absolute inset-0 z-50 bg-[#120F1D] flex flex-col animate-slide-in-right">
                        <div className="w-full h-48 sm:h-56 bg-surface-hover flex items-center justify-center relative shrink-0 overflow-hidden">
                            {customizingFlavor.image_url ? (
                                <img src={customizingFlavor.image_url.startsWith('http') ? customizingFlavor.image_url : `/storage/${customizingFlavor.image_url}`} alt={customizingFlavor.name} className="w-full h-full object-cover" />
                            ) : (
                                <div className="w-full h-full flex items-center justify-center bg-[radial-gradient(circle_at_top,rgba(139,92,246,0.2),rgba(18,15,29,0.8)_60%)]">
                                    <span className="material-symbols-outlined text-5xl text-primary/40">local_pizza</span>
                                </div>
                            )}
                            <div className="pf-keep-white absolute inset-0 bg-gradient-to-t from-[#120F1D] via-[#120F1D]/60 to-black/25 z-10 pointer-events-none"></div>
                            <button onClick={() => setCustomizingFlavor(null)} className="pf-keep-white absolute top-4 right-4 size-9 flex items-center justify-center rounded-full bg-black/50 backdrop-blur-md text-white hover:text-white transition-colors border border-white/20 z-20">
                                <span className="material-symbols-outlined text-[20px]">close</span>
                            </button>
                            <div className="pf-keep-white absolute bottom-0 left-0 w-full p-5 z-20">
                                <h3 className="text-xl font-black text-white leading-tight uppercase tracking-tight drop-shadow-[0_2px_8px_rgba(0,0,0,0.8)]">
                                    {customizingFlavor.name}
                                </h3>
                            </div>
                        </div>
                        <div className="p-5 flex-1 overflow-y-auto custom-scrollbar">
                            {flavorIngredientsToToggle.length > 0 ? (
                                <div>
                                    <p className="text-[11px] font-bold text-text-muted uppercase tracking-wider mb-4 border-b border-border-subtle pb-2">
                                        Personalizar Ingredientes <span className="text-primary normal-case ml-1 font-semibold block sm:inline mt-1 sm:mt-0">(Toque para remover)</span>
                                    </p>
                                    <div className="flex flex-wrap gap-2.5">
                                        {flavorIngredientsToToggle.map((ing, idx) => {
                                            const isExcluded = tempExcluded.has(ing);
                                            return (
                                                <button
                                                    key={idx}
                                                    onClick={() => {
                                                        const next = new Set(tempExcluded);
                                                        if (next.has(ing)) next.delete(ing); else next.add(ing);
                                                        setTempExcluded(next);
                                                    }}
                                                    className={`px-3.5 py-2 rounded-xl text-xs font-bold transition-all border shadow-sm flex items-center gap-1.5 ${
                                                        isExcluded
                                                            ? 'bg-red-500/10 border-red-500/30 text-red-400 line-through opacity-70 hover:opacity-100'
                                                            : 'bg-emerald-500/10 border-emerald-500/30 text-emerald-400 hover:bg-emerald-500/20'
                                                    }`}
                                                >
                                                    {isExcluded ? (
                                                        <span className="material-symbols-outlined text-[14px]">close</span>
                                                    ) : (
                                                        <span className="material-symbols-outlined text-[14px]">check</span>
                                                    )}
                                                    {ing}
                                                </button>
                                            );
                                        })}
                                    </div>
                                    {tempExcluded.size > 0 && (
                                        <div className="mt-5 p-3 rounded-xl bg-red-400/10 border border-red-400/20 flex items-start gap-2 text-red-400">
                                            <span className="material-symbols-outlined text-[18px]">info</span>
                                            <p className="text-xs font-bold leading-relaxed">Atenção: A cozinha removerá {tempExcluded.size} ingrediente(s) desta parte da pizza.</p>
                                        </div>
                                    )}
                                </div>
                            ) : (
                                <p className="text-sm text-text-muted bg-surface p-4 rounded-xl border border-border-subtle">Este sabor não possui lista de ingredientes para personalizar.</p>
                            )}
                        </div>
                        <div className="p-4 border-t border-border-subtle bg-surface shrink-0">
                            <button onClick={confirmFlavorCustomization} className="pf-keep-white w-full py-4 bg-primary hover:bg-[#0891b2] text-white font-bold rounded-xl transition-all shadow-[0_0_15px_rgba(139,92,246,0.3)] flex items-center justify-center gap-2">
                                <span className="material-symbols-outlined text-[20px]">check_circle</span>
                                Confirmar Sabor
                            </button>
                        </div>
                    </div>
                )}

                {/* ─── Info Modal (read-only + quick select) ─── */}
                {viewingInfoFlavor && (() => {
                    const isViewingUnavailable = isFlavorUnavailable(viewingInfoFlavor);
                    const selectedCount = selectedFlavors.filter(f => f.id === viewingInfoFlavor.id).length;
                    const limitReached = selectedFlavors.length >= maxFlavors;
                    const fullIngredients = getFlavorIngredientsPreview(viewingInfoFlavor) || 'Nenhum ingrediente base listado.';

                    return (
                        <div className="absolute inset-0 z-[60] bg-black/60 backdrop-blur-sm flex items-center justify-center p-4 animate-fade-in" onClick={() => setViewingInfoFlavor(null)}>
                            <div className="bg-surface border border-border-subtle rounded-3xl p-6 w-full max-w-md shadow-2xl animate-scale-in" onClick={e => e.stopPropagation()}>
                                <div className="flex items-start justify-between mb-4">
                                    <div className="pr-4">
                                        <div className="flex items-center flex-wrap gap-2">
                                            <h3 className="text-lg font-bold text-white leading-snug break-words">{viewingInfoFlavor.name}</h3>
                                            {isViewingUnavailable && (
                                                <span className="inline-flex items-center gap-0.5 px-2 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-red-500/15 text-red-500 dark:text-red-400 border border-red-500/35">
                                                    Em falta
                                                </span>
                                            )}
                                        </div>
                                        <p className={`text-sm font-bold font-mono mt-1 ${isViewingUnavailable ? 'text-text-muted line-through' : 'text-emerald-700 dark:text-emerald-400'}`}>
                                            {formatBRL(viewingInfoFlavor.price)}
                                        </p>
                                    </div>
                                    <button type="button" aria-label="Fechar detalhes" onClick={() => setViewingInfoFlavor(null)} className="size-8 rounded-full bg-white/5 text-text-muted hover:text-white hover:bg-white/10 flex items-center justify-center shrink-0 transition-colors">
                                        <span className="material-symbols-outlined text-[18px]">close</span>
                                    </button>
                                </div>
                                <div className="bg-background-dark p-4 rounded-2xl border border-border-subtle">
                                    <p className="text-[11px] font-bold text-text-muted uppercase tracking-wider mb-2">Composição</p>
                                    <p className="text-sm text-white/80 leading-relaxed break-words">
                                        {fullIngredients}
                                    </p>
                                </div>
                                <div className="mt-4 flex flex-wrap gap-2">
                                    <button
                                        type="button"
                                        onClick={() => setViewingInfoFlavor(null)}
                                        className="flex-1 py-3 rounded-xl bg-white/5 hover:bg-white/10 border border-border-subtle text-white font-bold text-sm transition-colors cursor-pointer"
                                    >
                                        Fechar
                                    </button>
                                    {selectedCount > 0 && (
                                        <button
                                            type="button"
                                            onClick={() => {
                                                removeLastFlavorById(viewingInfoFlavor.id);
                                                setViewingInfoFlavor(null);
                                            }}
                                            className="flex-1 py-3 px-3 rounded-xl font-bold text-sm bg-red-500/15 hover:bg-red-500/25 border border-red-500/30 text-red-600 dark:text-red-400 transition-all flex items-center justify-center gap-1 cursor-pointer"
                                        >
                                            <span className="material-symbols-outlined text-[17px]">remove_circle_outline</span>
                                            Remover ({selectedCount}x)
                                        </button>
                                    )}
                                    {isViewingUnavailable ? (
                                        <button
                                            type="button"
                                            disabled
                                            aria-disabled="true"
                                            className="flex-[2] py-3 px-3 rounded-xl font-bold text-sm flex items-center justify-center gap-1.5 cursor-not-allowed bg-red-500/15 border border-red-500/35 text-red-500 dark:text-red-400"
                                        >
                                            <span className="material-symbols-outlined text-[18px]">block</span>
                                            Sabor em falta — Indisponível
                                        </button>
                                    ) : (
                                        <button
                                            type="button"
                                            disabled={limitReached}
                                            onClick={() => {
                                                const flavor = viewingInfoFlavor;
                                                setViewingInfoFlavor(null);
                                                addFlavorWithCustomization(flavor);
                                            }}
                                            className="flex-[2] py-3 px-3 rounded-xl font-bold text-sm transition-all flex items-center justify-center gap-1.5 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed pf-keep-white bg-primary hover:bg-[#0891b2] text-white shadow-[0_0_15px_rgba(139,92,246,0.25)]"
                                        >
                                            <span className="material-symbols-outlined text-[18px]">add_circle_outline</span>
                                            {limitReached
                                                ? 'Limite atingido'
                                                : selectedCount > 0
                                                    ? `+ Outra parte (${selectedCount + 1}/${maxFlavors})`
                                                    : 'Selecionar este sabor'}
                                        </button>
                                    )}
                                </div>
                            </div>
                        </div>
                    );
                })()}
            </div>
        </div>
    );
}

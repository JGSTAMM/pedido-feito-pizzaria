import { useState, useMemo } from 'react';
import { router, usePage } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import { norm } from '@/utils/normalize';
import PizzaBuilderModal from './PizzaBuilderModal';
import PaymentModal from './PaymentModal';
import ProductVariationModal from './ProductVariationModal';
import ProductComplementModal from '@/Components/ProductComplementModal';
import MascotAnimator from '@/Components/Brand/MascotAnimator';

const CartItem = ({ item, getCartImageSrc, formatBRL, updateQuantity }) => {
    const [isExpanded, setIsExpanded] = useState(false);

    return (
        <div className="flex flex-col gap-2 bg-surface p-3 rounded-xl border border-transparent hover:border-border-subtle transition-all group">
            <div className="flex gap-3">
                <div className="w-16 h-16 rounded-lg bg-[#2D2D3A] overflow-hidden flex-shrink-0">
                    <img
                        alt="Thumb"
                        className="w-full h-full object-cover opacity-80 group-hover:opacity-100 transition-opacity"
                        src={getCartImageSrc(item)}
                    />
                </div>
                <div className="flex-1 flex flex-col justify-between min-w-0">
                    <div className="flex justify-between items-start">
                        <div className="flex-1 min-w-0 pr-2">
                            <div className="flex items-center gap-2">
                                <h4 className="text-sm font-semibold text-white leading-tight truncate">{item.name}</h4>
                                {item.type === 'pizza_custom' && (
                                    <button 
                                        onClick={() => setIsExpanded(!isExpanded)}
                                        className="text-text-muted hover:text-white transition-colors flex items-center justify-center"
                                        title="Ver detalhes"
                                    >
                                        <span className="material-symbols-outlined text-[16px]">{isExpanded ? 'expand_less' : 'info'}</span>
                                    </button>
                                )}
                            </div>
                            {item.type === 'pizza_custom' && (
                                <div className="mt-1">
                                    <p className="text-xs text-primary/90 leading-snug break-words whitespace-normal">{item.description}</p>
                                    {item.border && <p className="text-xs text-amber-400/80 mt-0.5 truncate">{item.border}</p>}
                                </div>
                            )}
                        </div>
                        <p className="text-sm font-bold text-white whitespace-nowrap">{formatBRL(item.price * item.quantity)}</p>
                    </div>
                    <div className="flex items-center justify-between mt-1">
                        <p className="text-xs text-text-muted">{item.category}</p>
                        <div className="flex items-center bg-[#0A0A0B] rounded-lg p-1 gap-2 border border-border-subtle">
                            <button
                                onClick={() => updateQuantity(item.key, -1)}
                                className="w-5 h-5 flex items-center justify-center text-text-muted hover:text-white rounded hover:bg-surface"
                            >
                                <span className="material-symbols-outlined text-[14px]">remove</span>
                            </button>
                            <span className="text-xs font-bold w-4 text-center">{item.quantity}</span>
                            <button
                                onClick={() => updateQuantity(item.key, 1)}
                                className="w-5 h-5 flex items-center justify-center text-text-muted hover:text-white rounded hover:bg-surface"
                            >
                                <span className="material-symbols-outlined text-[14px]">add</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            {/* Expanded Details Block */}
            {isExpanded && (
                <div className="mt-1 bg-white/5 p-2.5 rounded border border-white/10 flex flex-col gap-1.5 animate-in slide-in-from-top-2">
                    {item.observation ? (
                        item.observation.split('|').map((obs, idx) => {
                            const trimmed = obs.trim();
                            if (!trimmed) return null;
                            
                            const isPizza = item.type === 'pizza_custom';

                            return (
                                <div 
                                    key={idx} 
                                    className={`flex items-start gap-1.5 text-xs font-bold uppercase tracking-wide px-2 py-1 rounded
                                        ${isPizza 
                                            ? 'bg-red-500/10 text-red-500 border border-red-500/50 shadow-[0_0_10px_rgba(239,68,68,0.1)]' 
                                            : 'bg-amber-500/10 text-amber-400 border border-amber-500/20'}`}
                                >
                                    <span className="material-symbols-outlined text-[14px] mt-0.5">
                                        {isPizza ? 'warning' : 'info'}
                                    </span>
                                    <span className="leading-snug">{trimmed}</span>
                                </div>
                            );
                        })
                    ) : (
                        <div className="text-xs text-gray-500 italic">Nenhuma observação ou exclusão.</div>
                    )}
                </div>
            )}
        </div>
    );
};

export default function Index({ products = [], pizzaFlavors = [], pizzaSizes = [], categories = [], cashRegister = null, borderOptions = [] }) {
    const { flash } = usePage().props;

    // ── State ──
    const [cart, setCart] = useState([]);
    const [activeCategory, setActiveCategory] = useState('Pizzas');
    const [searchTerm, setSearchTerm] = useState('');
    const [selectedCategory, setSelectedCategory] = useState('all');
    const [processing, setProcessing] = useState(false);
    const [showPaymentModal, setShowPaymentModal] = useState(false);
    const [showSuccess, setShowSuccess] = useState(flash?.success || null);
    const [showPizzaBuilder, setShowPizzaBuilder] = useState(false);
    const [showVariationModal, setShowVariationModal] = useState(false);
    const [productToVariate, setProductToVariate] = useState(null);
    const [complementProduct, setComplementProduct] = useState(null);

    // ── Catalog: merge products + pizza flavors into one list ──
    const allItems = useMemo(() => {
        return [...pizzaFlavors, ...products];
    }, [products, pizzaFlavors]);

    // ── Filtered catalog ──
    const filteredItems = useMemo(() => {
        let items = allItems;

        if (selectedCategory !== 'all') {
            items = items.filter(item => item.category === selectedCategory);
        }

        if (searchTerm.trim()) {
            const term = norm(searchTerm);
            items = items.filter(item => norm(item.name).includes(term));
        }

        return items;
    }, [allItems, selectedCategory, searchTerm]);

    // ── Cart operations ──
    const addToCart = (item) => {
        setCart(prev => {
            const key = `${item.type}_${item.id}`;
            const existing = prev.find(c => c.key === key);

            if (existing) {
                return prev.map(c =>
                    c.key === key ? { ...c, quantity: c.quantity + 1 } : c
                );
            }

            return [...prev, {
                key,
                id: item.id,
                type: item.type,
                name: item.name,
                price: item.price,
                quantity: 1,
                image_url: item.image_url,
                category: item.category,
            }];
        });
    };

    const addPizzaToCart = (pizzaItem) => {
        setCart(prev => [...prev, pizzaItem]);
    };

    const handleItemClick = (item) => {
        if (Boolean(item?.is_out_of_stock) || item?.is_available === false) {
            return;
        }
        if (item.type === 'pizza_flavor') {
            setShowPizzaBuilder(true);
        } else if (Array.isArray(item.complement_groups) && item.complement_groups.length > 0) {
            setComplementProduct(item);
        } else if (item.variations && Array.isArray(item.variations) && item.variations.length > 0) {
            setProductToVariate(item);
            setShowVariationModal(true);
        } else {
            addToCart(item);
        }
    };

    const handleComplementConfirm = ({ product, quantity, unitPrice, observation, displayName, complementSummary, selectedComplements }) => {
        const compKey = (selectedComplements || []).map((c) => `${c.option_id}x${c.quantity}`).sort().join(',');
        const key = `${product.type}_${product.id}_comp_${compKey}_${observation || ''}`;
        setCart((prev) => {
            const existing = prev.find((c) => c.key === key);
            if (existing) {
                return prev.map((c) => (c.key === key ? { ...c, quantity: c.quantity + quantity } : c));
            }
            return [
                ...prev,
                {
                    key,
                    id: product.id,
                    type: product.type,
                    name: complementSummary ? `${displayName} (${complementSummary})` : displayName,
                    price: unitPrice,
                    quantity,
                    image_url: product.image_url,
                    category: product.category,
                    observation: observation || null,
                    selected_complements: selectedComplements,
                },
            ];
        });
        setComplementProduct(null);
    };

    const handleVariationConfirm = (product, selections, observationText = '') => {
        const normalizedSelections = Array.isArray(selections)
            ? selections
            : [{ variation: selections, quantity: 1 }];
        const cleanObs = observationText && observationText.trim() ? observationText.trim() : '';

        setCart((prev) => {
            let nextCart = [...prev];

            normalizedSelections.forEach(({ variation, quantity = 1 }) => {
                if (!variation) return;
                const qty = Math.max(1, Number(quantity || 1));
                const variationNote = cleanObs
                    ? `${variation.name} | Obs: ${cleanObs}`
                    : variation.name;
                const key = `${product.type}_${product.id}_var_${variationNote}`;
                const existingIndex = nextCart.findIndex((c) => c.key === key);

                if (existingIndex >= 0) {
                    nextCart[existingIndex] = {
                        ...nextCart[existingIndex],
                        quantity: nextCart[existingIndex].quantity + qty,
                    };
                } else {
                    nextCart.push({
                        key,
                        id: product.id,
                        type: product.type,
                        name: `${product.name} (${variation.name})`,
                        price: Number(variation.price),
                        quantity: qty,
                        image_url: product.image_url,
                        category: product.category,
                        observation: variationNote,
                    });
                }
            });

            return nextCart;
        });

        setShowVariationModal(false);
        setProductToVariate(null);
    };

    const updateQuantity = (key, delta) => {
        setCart(prev => {
            return prev
                .map(item => item.key === key ? { ...item, quantity: item.quantity + delta } : item)
                .filter(item => item.quantity > 0);
        });
    };

    const removeFromCart = (key) => {
        setCart(prev => prev.filter(item => item.key !== key));
    };

    const clearCart = () => setCart([]);

    // ── Totals ──
    const subtotal = useMemo(() => {
        return cart.reduce((sum, item) => sum + (item.price * item.quantity), 0);
    }, [cart]);

    const total = subtotal;

    // ── Format currency ──
    const formatBRL = (value) => {
        return `R$ ${value.toFixed(2).replace('.', ',')}`;
    };

    // ── Submit order ──
    const handleOpenPayment = () => {
        if (cart.length === 0 || processing) return;
        setShowPaymentModal(true);
    };

    const handleConfirmPayment = (payments, customerName, customerPhone, extraOptions = {}) => {
        setShowPaymentModal(false);
        setProcessing(true);

        const payload = {
            items: cart.map(item => {
                if (item.type === 'pizza_custom') {
                    return {
                        type: 'pizza_custom',
                        quantity: item.quantity,
                        price: item.price,
                        size_id: item.size_id,
                        flavor_ids: item.flavor_ids,
                        border_id: item.border_id,
                        observation: item.observation || null,
                    };
                }
                return {
                    id: item.id,
                    type: item.type,
                    quantity: item.quantity,
                    price: item.price,
                    observation: item.observation || null,
                    selected_complements: Array.isArray(item.selected_complements) ? item.selected_complements : null,
                };
            }),
            customer_name: customerName,
            customer_phone: customerPhone,
            payments,
        };

        if (extraOptions?.discount_cents > 0) {
            payload.discount_cents = extraOptions.discount_cents;
        }
        if (extraOptions?.print_receipt) {
            payload.print_receipt = true;
        }
        if (extraOptions?.notify_whatsapp) {
            payload.notify_whatsapp = true;
        }

        router.post('/pos/order', payload, {
            onSuccess: () => {
                setCart([]);
                setProcessing(false);
                setShowSuccess('Venda finalizada com sucesso!');
                setTimeout(() => setShowSuccess(null), 4000);
            },
            onError: () => {
                setProcessing(false);
            },
            preserveScroll: true,
        });
    };

    const getImageSrc = (item) => {
        if (item.image_url) return item.image_url;
        if (item.type === 'pizza_flavor' || item.type === 'pizza_custom') {
            return 'https://lh3.googleusercontent.com/aida-public/AB6AXuDvfLHZJRt6Q6SsDDN_n9CVWpe6gtId25goqKpVoKhtGREzaMVWf4BpO-_CJ8UaR0lHUsN5kvSE9RceHQ4tTi7X5_GhsLQatLFfqIRMTzLQ6vRWIQ33qUgWqR2AvFGOtHmssKyViyDSEh8Gi5BLNgTL0al77fo7BcFsIQaczF-7LR5BruYqhAwDPpd7TSYdhYOwVpRMeRubUOz2E42WQtr92NOD3xLgFsabpM3vmYNVnM18USlQvtIc85h-hFjILkH0iiExC7wovw';
        }
        return 'https://lh3.googleusercontent.com/aida-public/AB6AXuCXPOUGMNqr5RObsiOlVQN0mjaApDCRpCh_Grcb7YSY2OY_MTzZsNp4bxP3g7cvGWFGB-QpBs1H8HlxhwTFuYhy_K7MZ7bd20jCqKsof5eC9FMiZPE4F-4QUXuo1Jt7121fIzge_lJTaY8oIHiykX0-oDCGxct2kFMVG1hrrkmNE7xwB9ncQsyjNz6DqnDQgz4VcWFhhGsn6eEusFxRq6evmAcY3C-1WqdmGfhT1OlB9Q4pHFRjr6td_iWUqI2c6HPhQLBhGkxgKQ';
    };

    const getCartImageSrc = (item) => {
        if (item.image_url) return item.image_url;
        return getImageSrc(item);
    };

    // ── POS Top Bar (Compact Brendi Style) ──
    const posTopBar = (
        <header className="h-12 flex items-center justify-between px-5 border-b border-border-subtle bg-surface sticky top-0 z-10 shrink-0">
            <div className="flex items-center gap-4 min-w-0">
                <div className="flex items-center gap-2 shrink-0">
                    {cashRegister ? (
                        <>
                            <span className="w-2 h-2 rounded-full bg-emerald-500 animate-pulse" />
                            <span className="text-emerald-500 font-semibold text-xs">Caixa Aberto</span>
                        </>
                    ) : (
                        <>
                            <span className="w-2 h-2 rounded-full bg-red-500" />
                            <span className="text-red-500 font-semibold text-xs">Caixa Fechado</span>
                        </>
                    )}
                </div>
                <div className="h-5 w-[1px] bg-border-subtle shrink-0" />
                <div className="flex items-center gap-4 text-xs overflow-x-auto no-scrollbar">
                    <span className="text-text-muted whitespace-nowrap">Inicial: <strong className="text-white font-mono">{formatBRL(cashRegister?.opening_balance ?? 0)}</strong></span>
                    <span className="text-text-muted whitespace-nowrap">Vendas: <strong className="text-white font-mono">{cashRegister?.order_count ?? 0}</strong></span>
                    <span className="text-text-muted whitespace-nowrap">Gaveta: <strong className="text-emerald-500 font-mono">{formatBRL(cashRegister?.total_in_drawer ?? 0)}</strong></span>
                </div>
            </div>
            {cashRegister ? (
                <a href="/cash-register" className="h-7 px-3 rounded-lg bg-red-500/10 hover:bg-red-500/20 border border-red-500/20 text-red-500 text-xs font-semibold inline-flex items-center gap-1.5 transition-all shrink-0">
                    <span className="material-symbols-outlined text-[15px]">lock</span>
                    Fechar Caixa
                </a>
            ) : (
                <a href="/cash-register" className="h-7 px-3 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-semibold inline-flex items-center gap-1.5 transition-all shrink-0">
                    <span className="material-symbols-outlined text-[15px]">key</span>
                    Abrir Caixa
                </a>
            )}
        </header>
    );

    return (
        <AppLayout topBar={posTopBar}>
            {/* Success Toast */}
            {showSuccess && (
                <div className="fixed top-6 right-6 z-50 flex items-center gap-3 bg-emerald-500/20 border border-emerald-500/30 text-emerald-soft px-6 py-4 rounded-xl backdrop-blur-lg shadow-2xl animate-pulse">
                    <span className="material-symbols-outlined">check_circle</span>
                    <span className="font-semibold text-sm">{showSuccess}</span>
                </div>
            )}

            {/* Content Grid */}
            <div className="flex flex-1 min-h-0 h-full overflow-hidden relative">

                {/* Cash Register Closed Overlay */}
                {!cashRegister && (
                    <div className="absolute inset-0 z-40 bg-background-dark/90 backdrop-blur-md flex items-center justify-center p-4 sm:p-6 overflow-y-auto">
                        <div className="bg-surface-card border border-border-subtle rounded-2xl p-6 sm:p-8 max-w-md w-full text-center flex flex-col items-center gap-3 shadow-2xl my-auto">
                            <div className="w-24 h-24 flex items-center justify-center overflow-visible">
                                <MascotAnimator variant="hero" className="w-24 h-24" />
                            </div>
                            <h2 className="text-2xl sm:text-3xl font-black text-white">Caixa Fechado</h2>
                            <p className="text-sm text-text-muted mt-1">Você precisa abrir o caixa para iniciar as vendas e acessar o PDV.</p>
                            <a href="/cash-register" className="mt-4 w-full py-3.5 bg-primary hover:bg-primary-dark pf-keep-white text-white font-bold rounded-xl transition-all shadow-lg shadow-primary/20 flex items-center justify-center gap-2">
                                <span className="material-symbols-outlined text-[20px]">key</span>
                                Abrir Caixa Agora
                            </a>
                        </div>
                    </div>
                )}

                {/* Product Catalog (Left) */}
                <div className={`flex-1 min-h-0 flex flex-col border-r border-border-subtle overflow-hidden ${!cashRegister ? 'pointer-events-none opacity-50' : ''}`}>
                    {/* Tabs & Search */}
                    <div className="px-5 pt-4 pb-0 flex flex-col gap-3">
                        <div className="flex items-center justify-between gap-3">
                            <h2 className="text-base font-bold text-white">Catálogo</h2>
                            <div className="relative">
                                <span className="material-symbols-outlined absolute left-2.5 top-1/2 -translate-y-1/2 text-text-muted text-[16px]">search</span>
                                <input
                                    className="bg-surface border border-border-subtle rounded-lg pl-8 pr-3 h-8 text-xs text-white placeholder-text-muted focus:outline-none focus:border-coral w-56 transition-all"
                                    placeholder="Buscar item..."
                                    type="text"
                                    value={searchTerm}
                                    onChange={(e) => setSearchTerm(e.target.value)}
                                />
                            </div>
                        </div>
                        <div className="flex gap-4 border-b border-border-subtle overflow-x-auto">
                            <button
                                onClick={() => setSelectedCategory('all')}
                                className={`pb-2.5 px-1 border-b-2 font-semibold text-xs transition-colors whitespace-nowrap cursor-pointer ${selectedCategory === 'all'
                                    ? 'border-coral text-coral'
                                    : 'border-transparent text-text-muted hover:text-white'
                                    }`}
                            >
                                Todos
                            </button>
                            {categories.map((cat) => (
                                <button
                                    key={cat}
                                    onClick={() => setSelectedCategory(cat)}
                                    className={`pb-2.5 px-1 border-b-2 font-semibold text-xs transition-colors whitespace-nowrap cursor-pointer ${selectedCategory === cat
                                        ? 'border-coral text-coral'
                                        : 'border-transparent text-text-muted hover:text-white'
                                        }`}
                                >
                                    {cat}
                                </button>
                            ))}
                        </div>
                    </div>

                    {/* Compact 4-Column Product Grid */}
                    <div className="p-4 overflow-y-auto grid grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-2.5 pb-16" style={{ alignContent: 'start' }}>
                        {filteredItems.length === 0 ? (
                            <div className="col-span-full flex flex-col items-center justify-center py-12 text-text-muted">
                                <span className="material-symbols-outlined text-3xl mb-2">search_off</span>
                                <p className="text-xs font-semibold">Nenhum item encontrado</p>
                            </div>
                        ) : (
                            filteredItems.map((item) => {
                                const isOutOfStock = Boolean(item?.is_out_of_stock) || item?.is_available === false;

                                return (
                                    <div
                                        key={`${item.type}_${item.id ?? item.key}`}
                                        onClick={() => !isOutOfStock && handleItemClick(item)}
                                        aria-disabled={isOutOfStock ? 'true' : undefined}
                                        className={`group border rounded-xl p-2.5 transition-all flex flex-col gap-2 ${
                                            isOutOfStock
                                                ? 'bg-red-500/[0.04] border-red-500/30 opacity-65 cursor-not-allowed'
                                                : 'bg-surface hover:bg-surface-hover border-border-subtle cursor-pointer hover:border-coral/40'
                                        }`}
                                    >
                                        <div className="relative h-24 w-full rounded-lg overflow-hidden bg-[#1E1E24]">
                                            <img
                                                alt={item.name}
                                                className={`w-full h-full object-cover transition-transform duration-300 ${
                                                    isOutOfStock ? 'grayscale opacity-55' : 'group-hover:scale-105'
                                                }`}
                                                src={getImageSrc(item)}
                                            />
                                            {isOutOfStock ? (
                                                <div className="absolute top-1.5 right-1.5 bg-red-600/90 px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-wider pf-keep-white text-white">
                                                    Em falta
                                                </div>
                                            ) : item.type === 'pizza_flavor' && (
                                                <div className="absolute top-1.5 right-1.5 bg-black/70 px-1.5 py-0.5 rounded text-[10px] font-bold pf-keep-white text-white">
                                                    Montar
                                                </div>
                                            )}
                                        </div>
                                        <div className="flex flex-col gap-0.5 flex-1">
                                            <h3 className={`font-semibold text-xs leading-snug line-clamp-2 ${isOutOfStock ? 'text-text-muted' : 'text-white'}`}>
                                                {item.name}
                                            </h3>
                                            <p className={`text-[10px] truncate ${isOutOfStock ? 'text-red-500 dark:text-red-400 font-bold' : 'text-text-muted'}`}>
                                                {isOutOfStock ? 'Sabor em falta' : item.category}
                                            </p>
                                            <div className="mt-auto pt-1.5 flex items-center justify-between">
                                                <span className={`font-bold text-xs font-mono ${isOutOfStock ? 'text-text-muted line-through' : 'text-emerald-500'}`}>
                                                    {formatBRL(item.price)}
                                                </span>
                                                <button
                                                    type="button"
                                                    disabled={isOutOfStock}
                                                    className={`w-6 h-6 rounded-full flex items-center justify-center transition-colors ${
                                                        isOutOfStock
                                                            ? 'bg-red-500/15 text-red-500 cursor-not-allowed'
                                                            : 'bg-coral/15 text-coral group-hover:bg-coral-btn group-hover:text-white'
                                                    }`}
                                                >
                                                    <span className="material-symbols-outlined text-[15px]">{isOutOfStock ? 'block' : 'add'}</span>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </div>
                </div>

                {/* Compact Cart Section (Right) */}
                <div className="w-[310px] shrink-0 min-h-0 flex flex-col bg-surface border-l border-border-subtle">
                    {/* Cart Header */}
                    <div className="px-4 py-3 border-b border-border-subtle flex items-center justify-between">
                        <div className="flex items-center gap-2.5">
                            <div className="w-7 h-7 rounded-lg bg-purple-500/15 flex items-center justify-center text-purple-600 dark:text-purple-400">
                                <span className="material-symbols-outlined text-[16px]">shopping_cart</span>
                            </div>
                            <div>
                                <h2 className="text-sm font-bold text-white leading-tight">Carrinho</h2>
                                <p className="text-[10px] text-text-muted">{cart.length} {cart.length === 1 ? 'item' : 'itens'}</p>
                            </div>
                        </div>
                        <button
                            onClick={clearCart}
                            className="text-text-muted hover:text-red-500 transition-colors cursor-pointer"
                            title="Limpar carrinho"
                        >
                            <span className="material-symbols-outlined text-[18px]">delete_sweep</span>
                        </button>
                    </div>

                    {/* Cart Items List */}
                    <div className="flex-1 overflow-y-auto p-3 space-y-2">
                        {cart.length === 0 ? (
                            <div className="h-full flex flex-col justify-center items-center text-text-muted gap-2 py-6">
                                <div className="w-20 h-20 flex items-center justify-center overflow-visible opacity-95">
                                    <MascotAnimator variant="prato" className="w-20 h-20" />
                                </div>
                                <p className="text-xs font-medium opacity-75">Carrinho vazio</p>
                            </div>
                        ) : (
                            cart.map((item) => (
                                <CartItem
                                    key={item.key}
                                    item={item}
                                    getCartImageSrc={getCartImageSrc}
                                    formatBRL={formatBRL}
                                    updateQuantity={updateQuantity}
                                />
                            ))
                        )}
                    </div>

                    {/* Cart Footer */}
                    <div className="p-4 border-t border-border-subtle bg-surface space-y-3">
                        <div className="space-y-1">
                            <div className="flex justify-between text-xs text-text-muted">
                                <span>Subtotal</span>
                                <span className="font-mono">{formatBRL(subtotal)}</span>
                            </div>
                            <div className="flex justify-between text-base font-bold text-white pt-1.5 border-t border-dashed border-border-subtle">
                                <span>Total</span>
                                <span className="font-mono text-emerald-500">{formatBRL(total)}</span>
                            </div>
                        </div>
                        <button
                            onClick={handleOpenPayment}
                            disabled={cart.length === 0 || processing || !cashRegister}
                            className={`w-full h-9 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white font-semibold text-xs transition-all flex items-center justify-center gap-1.5 cursor-pointer shadow-xs ${cart.length === 0 || processing || !cashRegister ? 'opacity-50 cursor-not-allowed' : ''
                                }`}
                        >
                            {processing ? (
                                <span>Processando...</span>
                            ) : (
                                <>
                                    <span className="material-symbols-outlined text-[16px]">point_of_sale</span>
                                    Finalizar Venda
                                </>
                            )}
                        </button>
                    </div>
                </div>
            </div>
            {/* Payment Modal */}
            <PaymentModal
                isOpen={showPaymentModal}
                onClose={() => setShowPaymentModal(false)}
                onConfirm={handleConfirmPayment}
                total={total}
            />
            {/* Pizza Builder Modal */}
            <PizzaBuilderModal
                isOpen={showPizzaBuilder}
                onClose={() => setShowPizzaBuilder(false)}
                onConfirm={addPizzaToCart}
                pizzaFlavors={pizzaFlavors}
                pizzaSizes={pizzaSizes}
                borderOptions={borderOptions}
            />
            {/* Product Variation Modal */}
            {showVariationModal && (
                <ProductVariationModal
                    isOpen={showVariationModal}
                    onClose={() => {
                        setShowVariationModal(false);
                        setProductToVariate(null);
                    }}
                    onConfirm={handleVariationConfirm}
                    product={productToVariate}
                />
            )}
            <ProductComplementModal
                isOpen={!!complementProduct}
                onClose={() => setComplementProduct(null)}
                onConfirm={handleComplementConfirm}
                product={complementProduct}
            />
        </AppLayout>
    );
}

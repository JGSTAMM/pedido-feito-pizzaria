import { useEffect, useMemo, useState } from 'react';
import { Link, useForm, router, usePage } from '@inertiajs/react';
import { norm } from '@/utils/normalize';
import AppLayout from '@/Layouts/AppLayout';
import useI18n from '@/hooks/useI18n';
import CustomNumberInput from '@/Components/CustomNumberInput';
import TabComplementos from './Components/TabComplementos';
import TabEstoque from './Components/TabEstoque';
import ScheduleEditor from './Components/ScheduleEditor';
import TabInsumos from './Components/TabInsumos';
import TabConsumo from './Components/TabConsumo';
import RecipeEditorSection from './Components/RecipeEditorSection';

function Modal({ isOpen, onClose, title, children }) {
    if (!isOpen) return null;
    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs" onClick={onClose}>
            <div
                className="bg-surface w-full max-w-2xl rounded-2xl border border-border-subtle shadow-2xl flex flex-col max-h-[90vh] overflow-hidden"
                onClick={(e) => e.stopPropagation()}
            >
                <div className="flex justify-between items-center px-5 py-3.5 border-b border-border-subtle">
                    <h3 className="text-base font-bold text-text-main">{title}</h3>
                    <button onClick={onClose} className="text-text-muted hover:text-text-main transition-colors cursor-pointer">
                        <span className="material-symbols-outlined text-[18px]">close</span>
                    </button>
                </div>
                <div className="p-5 overflow-y-auto">{children}</div>
            </div>
        </div>
    );
}

const VALID_PRODUCT_TABS = new Set(['products', 'complements', 'stock', 'ingredients', 'consumption']);

function resolveProductsTab(urlStr = '') {
    const queryStr = urlStr.includes('?')
        ? urlStr.split('?')[1]
        : (typeof window !== 'undefined' ? window.location.search.slice(1) : '');
    const tab = (new URLSearchParams(queryStr).get('tab') || '').toLowerCase().trim();
    return VALID_PRODUCT_TABS.has(tab) ? tab : 'products';
}

export default function Index({
    products = [],
    categoryStatuses = {},
    complementGroups = [],
    categorySchedules = {},
    ingredients = [],
    cmvSummary = {},
    theoreticalConsumption = {},
    nfeImports = [],
}) {
    const { t } = useI18n();
    const { url = '', props: pageProps = {} } = usePage();
    const { storeSetting } = pageProps;
    const [activeTab, setActiveTab] = useState(() => resolveProductsTab(url));

    useEffect(() => {
        setActiveTab(resolveProductsTab(url));
    }, [url]);

    const handleTabChange = (nextTab) => {
        setActiveTab(nextTab);
        if (typeof window !== 'undefined' && window.history?.replaceState) {
            window.history.replaceState(null, '', nextTab === 'products' ? '/products' : `/products?tab=${nextTab}`);
        }
    };
    const [searchTerm, setSearchTerm] = useState('');
    const [selectedCategory, setSelectedCategory] = useState('all');
    const [isFormOpen, setIsFormOpen] = useState(false);
    const [editingId, setEditingId] = useState(null);
    const [scheduleModalCategory, setScheduleModalCategory] = useState(null);
    const [scheduleDraft, setScheduleDraft] = useState([]);

    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        name: '',
        category: '',
        price: '',
        promotional_price: '',
        description: '',
        is_active_delivery: true,
        is_active_pos: true,
        allow_promotion: true,
        pdv_code: '',
        track_stock: false,
        stock_quantity: 0,
        stock_alert_threshold: 5,
        is_out_of_stock: false,
        availability_schedule: [],
        complement_group_ids: [],
        variations: [],
        image: null,
        clear_image: false,
    });

    const formatBRL = (v) => `R$ ${Number(v).toFixed(2).replace('.', ',')}`;

    const categories = useMemo(() => {
        const cats = new Set(products.map((p) => p.category).filter(Boolean));
        return Array.from(cats);
    }, [products]);

    const filtered = products.filter((p) => {
        const matchesCat = selectedCategory === 'all' || p.category === selectedCategory;
        const matchesSearch = norm(p.name).includes(norm(searchTerm)) || norm(p.category).includes(norm(searchTerm));
        return matchesCat && matchesSearch;
    });

    const openCreate = (defaultCategory = '') => {
        clearErrors();
        reset();
        if (defaultCategory && defaultCategory !== 'all') {
            setData((prev) => ({ ...prev, category: defaultCategory }));
        }
        setEditingId(null);
        setIsFormOpen(true);
    };

    const openEdit = (product) => {
        clearErrors();
        setData({
            name: product.name,
            category: product.category,
            price: product.price,
            promotional_price: product.promotional_price ?? '',
            description: product.description || '',
            is_active_delivery: Boolean(product.is_active_delivery ?? true),
            is_active_pos: Boolean(product.is_active_pos ?? true),
            allow_promotion: Boolean(product.allow_promotion ?? true),
            pdv_code: product.pdv_code || '',
            track_stock: Boolean(product.track_stock ?? false),
            stock_quantity: product.stock_quantity ?? 0,
            stock_alert_threshold: product.stock_alert_threshold ?? 5,
            is_out_of_stock: Boolean(product.is_out_of_stock ?? false),
            availability_schedule: Array.isArray(product.availability_schedule) ? product.availability_schedule : [],
            complement_group_ids: Array.isArray(product.complement_group_ids) ? product.complement_group_ids : [],
            variations: Array.isArray(product.variations) ? product.variations : [],
            image: null,
            clear_image: false,
        });
        setEditingId(product.id);
        setIsFormOpen(true);
    };

    const handleDelete = (id) => {
        if (confirm(t('products.messages.confirmDelete'))) {
            router.delete(`/products/${id}`);
        }
    };

    const toggleStatus = (id) => {
        router.patch(`/products/${id}/toggle-status`, {}, { preserveScroll: true });
    };

    const toggleCategory = (cat) => {
        router.post('/products/toggle-category', { category: cat }, { preserveScroll: true });
    };

    const removeCategoryDiscounts = (cat) => {
        if (confirm(`Remover todos os preços promocionais da categoria '${cat}'?`)) {
            router.post('/products/remove-category-discounts', { category: cat }, { preserveScroll: true });
        }
    };

    const handleCreateCategory = () => {
        const catName = prompt('Nome da nova categoria (ex: Sobremesas, Bebidas, Entradas):');
        if (catName && catName.trim()) {
            openCreate(catName.trim());
        }
    };

    const addVariation = () => {
        setData('variations', [...(data.variations || []), { name: '', price: '' }]);
    };

    const removeVariation = (index) => {
        setData('variations', data.variations.filter((_, i) => i !== index));
    };

    const updateVariation = (index, field, value) => {
        setData(
            'variations',
            data.variations.map((v, i) => (i === index ? { ...v, [field]: value } : v))
        );
    };

    const submit = (e) => {
        e.preventDefault();
        const payload = {
            name: data.name,
            category: data.category,
            price: data.price,
            promotional_price: data.promotional_price || null,
            description: data.description,
            is_active_delivery: data.is_active_delivery,
            is_active_pos: data.is_active_pos,
            allow_promotion: Boolean(data.allow_promotion ?? true),
            pdv_code: data.pdv_code || null,
            track_stock: Boolean(data.track_stock),
            stock_quantity: data.track_stock ? Number(data.stock_quantity ?? 0) : null,
            stock_alert_threshold: Number(data.stock_alert_threshold ?? 5),
            is_out_of_stock: Boolean(data.is_out_of_stock),
            availability_schedule: JSON.stringify(data.availability_schedule || []),
            complement_group_ids: JSON.stringify(data.complement_group_ids || []),
            variations: data.variations,
            image: data.image,
            clear_image: data.clear_image,
        };

        if (editingId) {
            router.post(
                `/products/${editingId}`,
                { _method: 'PUT', ...payload },
                {
                    forceFormData: true,
                    onSuccess: () => setIsFormOpen(false),
                }
            );
        } else {
            router.post('/products', payload, {
                forceFormData: true,
                onSuccess: () => setIsFormOpen(false),
            });
        }
    };

    const currentProduct = products.find((p) => p.id === editingId);
    const cashbackPct = storeSetting?.cashback_enabled ? Number(storeSetting?.cashback_percentage ?? 5) : 0;

    return (
        <AppLayout>
            <div className="flex-1 flex flex-col min-h-0 overflow-hidden">
                {/* Sub-navigation bar */}
                <header className="px-6 py-3 border-b border-border-subtle bg-surface flex flex-wrap items-center justify-between gap-3 shrink-0">
                    <div className="flex items-center gap-4 flex-wrap">
                        <h2 className="text-sm font-bold text-text-main flex items-center gap-2">
                            <span className="material-symbols-outlined text-[18px] text-purple-600">edit_note</span>
                            {t('products.header.title')}
                        </h2>
                        <div className="flex items-center gap-1 border-l border-border-subtle pl-4 flex-wrap">
                            <button
                                type="button"
                                onClick={() => handleTabChange('products')}
                                className={`h-7 px-2.5 rounded-md text-xs font-semibold inline-flex items-center cursor-pointer ${
                                    activeTab === 'products'
                                        ? 'bg-purple-500/10 text-purple-600 dark:text-purple-400'
                                        : 'text-text-muted hover:text-text-main hover:bg-surface-hover'
                                }`}
                            >
                                Produtos
                            </button>
                            <button
                                type="button"
                                onClick={() => handleTabChange('complements')}
                                className={`h-7 px-2.5 rounded-md text-xs font-semibold inline-flex items-center gap-1 cursor-pointer ${
                                    activeTab === 'complements'
                                        ? 'bg-purple-500/10 text-purple-600 dark:text-purple-400'
                                        : 'text-text-muted hover:text-text-main hover:bg-surface-hover'
                                }`}
                            >
                                Complementos ({complementGroups.length})
                            </button>
                            <button
                                type="button"
                                onClick={() => handleTabChange('stock')}
                                className={`h-7 px-2.5 rounded-md text-xs font-semibold inline-flex items-center gap-1 cursor-pointer ${
                                    activeTab === 'stock'
                                        ? 'bg-purple-500/10 text-purple-600 dark:text-purple-400'
                                        : 'text-text-muted hover:text-text-main hover:bg-surface-hover'
                                }`}
                            >
                                Estoque
                            </button>
                            <button
                                type="button"
                                onClick={() => handleTabChange('ingredients')}
                                className={`h-7 px-2.5 rounded-md text-xs font-semibold inline-flex items-center gap-1 cursor-pointer ${
                                    activeTab === 'ingredients'
                                        ? 'bg-purple-500/10 text-purple-600 dark:text-purple-400'
                                        : 'text-text-muted hover:text-text-main hover:bg-surface-hover'
                                }`}
                            >
                                Insumos ({ingredients.length})
                            </button>
                            <button
                                type="button"
                                onClick={() => handleTabChange('consumption')}
                                className={`h-7 px-2.5 rounded-md text-xs font-semibold inline-flex items-center gap-1 cursor-pointer ${
                                    activeTab === 'consumption'
                                        ? 'bg-purple-500/10 text-purple-600 dark:text-purple-400'
                                        : 'text-text-muted hover:text-text-main hover:bg-surface-hover'
                                }`}
                            >
                                Consumo
                            </button>
                            <Link href="/products/banners" className="h-7 px-2.5 rounded-md text-xs font-medium text-text-muted hover:text-text-main hover:bg-surface-hover inline-flex items-center">
                                Banners
                            </Link>
                            <Link href="/flavors" className="h-7 px-2.5 rounded-md text-xs font-medium text-text-muted hover:text-text-main hover:bg-surface-hover inline-flex items-center">
                                Sabores de Pizza
                            </Link>
                            <Link href="/sizes" className="h-7 px-2.5 rounded-md text-xs font-medium text-text-muted hover:text-text-main hover:bg-surface-hover inline-flex items-center">
                                Tamanhos
                            </Link>
                            <Link href="/neighborhoods" className="h-7 px-2.5 rounded-md text-xs font-medium text-text-muted hover:text-text-main hover:bg-surface-hover inline-flex items-center">
                                Bairros & Taxas
                            </Link>
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        <div className="relative">
                            <span className="material-symbols-outlined absolute left-2.5 top-1/2 -translate-y-1/2 text-text-muted text-[15px]">search</span>
                            <input
                                type="text"
                                placeholder={t('products.search.placeholder')}
                                value={searchTerm}
                                onChange={(e) => setSearchTerm(e.target.value)}
                                className="h-8 w-52 bg-surface border border-border-subtle rounded-lg pl-8 pr-3 text-xs text-text-main focus:outline-none focus:border-purple-600"
                            />
                        </div>
                        <button
                            onClick={() => openCreate(selectedCategory)}
                            className="h-8 px-3 bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-semibold rounded-lg inline-flex items-center gap-1 transition-colors cursor-pointer shadow-xs"
                        >
                            <span className="material-symbols-outlined text-[16px]">add</span>
                            {t('products.actions.new')}
                        </button>
                    </div>
                </header>

                {activeTab === 'complements' && (
                    <div className="flex-1 overflow-y-auto p-5 max-w-[1440px] w-full mx-auto">
                        <TabComplementos complementGroups={complementGroups} products={products} />
                    </div>
                )}

                {activeTab === 'stock' && (
                    <div className="flex-1 overflow-y-auto p-5 max-w-[1440px] w-full mx-auto">
                        <TabEstoque products={products} />
                    </div>
                )}

                {activeTab === 'ingredients' && (
                    <div className="flex-1 overflow-y-auto p-5 max-w-[1440px] w-full mx-auto">
                        <TabInsumos ingredients={ingredients} nfeImports={nfeImports} cmvSummary={cmvSummary} />
                    </div>
                )}

                {activeTab === 'consumption' && (
                    <div className="flex-1 overflow-y-auto p-5 max-w-[1440px] w-full mx-auto">
                        <TabConsumo initialConsumption={theoreticalConsumption} />
                    </div>
                )}

                {activeTab === 'products' && (
                /* 3-Column Workspace */
                <div className="flex-1 overflow-hidden grid grid-cols-1 lg:grid-cols-[240px_1fr_290px] gap-4 p-5 max-w-[1440px] w-full mx-auto">
                    {/* Column 1: Categories */}
                    <aside className="bg-surface border border-border-subtle rounded-xl p-3 flex flex-col gap-1.5 overflow-y-auto">
                        <div className="flex items-center justify-between px-2 pb-1">
                            <p className="text-[11px] font-bold text-text-muted uppercase tracking-wider">Categorias</p>
                            <button
                                type="button"
                                onClick={handleCreateCategory}
                                className="text-[11px] font-bold text-purple-600 hover:underline inline-flex items-center gap-0.5 cursor-pointer"
                                title="Criar nova categoria"
                            >
                                <span className="material-symbols-outlined text-[13px]">add</span>
                                Nova
                            </button>
                        </div>

                        <button
                            type="button"
                            onClick={() => setSelectedCategory('all')}
                            className={`flex items-center justify-between px-3 py-2 rounded-lg text-xs font-semibold border transition-colors cursor-pointer ${
                                selectedCategory === 'all'
                                    ? 'bg-purple-500/10 text-purple-600 dark:text-purple-400 border-purple-500/30'
                                    : 'border-transparent text-text-muted hover:bg-surface-hover hover:text-text-main'
                            }`}
                        >
                            <span>Todas as categorias</span>
                            <span className="text-[10px] font-mono">{products.length}</span>
                        </button>

                        {categories.map((cat) => {
                            const isPaused = categoryStatuses[cat] === false;
                            return (
                                <div
                                    key={cat}
                                    className={`group flex items-center justify-between px-3 py-2 rounded-lg text-xs font-semibold border transition-colors ${
                                        selectedCategory === cat
                                            ? 'bg-purple-500/10 text-purple-600 dark:text-purple-400 border-purple-500/30'
                                            : 'border-transparent text-text-muted hover:bg-surface-hover hover:text-text-main'
                                    }`}
                                >
                                    <button
                                        type="button"
                                        onClick={() => setSelectedCategory(cat)}
                                        className="flex-1 text-left truncate capitalize cursor-pointer flex items-center gap-1.5"
                                    >
                                        <span>{cat}</span>
                                        {isPaused && (
                                            <span className="px-1.5 py-0.2 rounded text-[9px] bg-amber-500/10 text-amber-600 font-bold">Pausada</span>
                                        )}
                                    </button>

                                    <div className="flex items-center gap-1 shrink-0">
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setScheduleModalCategory(cat);
                                                setScheduleDraft(Array.isArray(categorySchedules[cat]) ? categorySchedules[cat] : []);
                                            }}
                                            className={`text-[10px] hover:text-purple-600 cursor-pointer p-0.5 ${
                                                categorySchedules[cat]?.length > 0 ? 'text-purple-600' : 'opacity-0 group-hover:opacity-100 text-text-muted'
                                            }`}
                                            title="Horário desta categoria"
                                        >
                                            <span className="material-symbols-outlined text-[14px]">schedule</span>
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => toggleCategory(cat)}
                                            className="opacity-0 group-hover:opacity-100 text-[10px] text-text-muted hover:text-purple-600 cursor-pointer p-0.5"
                                            title={isPaused ? 'Ativar categoria' : 'Pausar categoria inteira'}
                                        >
                                            <span className="material-symbols-outlined text-[14px]">
                                                {isPaused ? 'play_arrow' : 'pause'}
                                            </span>
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => removeCategoryDiscounts(cat)}
                                            className="opacity-0 group-hover:opacity-100 text-[10px] text-text-muted hover:text-red-500 cursor-pointer p-0.5"
                                            title="Remover descontos desta categoria"
                                        >
                                            <span className="material-symbols-outlined text-[14px]">percent</span>
                                        </button>
                                        <span className="text-[10px] font-mono">{products.filter((p) => p.category === cat).length}</span>
                                    </div>
                                </div>
                            );
                        })}
                    </aside>

                    {/* Column 2: Compact Product List */}
                    <section className="bg-surface border border-border-subtle rounded-xl overflow-y-auto divide-y divide-border-subtle">
                        {filtered.length === 0 ? (
                            <div className="p-10 text-center text-xs text-text-muted">{t('products.empty')}</div>
                        ) : (
                            filtered.map((product) => {
                                const isActive = product.is_active_delivery || product.is_active_pos;
                                const hasPromo = product.promotional_price !== null && Number(product.promotional_price) > 0;
                                return (
                                    <div key={product.id} className="flex items-center justify-between gap-3 px-4 py-2.5 hover:bg-surface-hover transition-colors">
                                        <div className="flex items-center gap-3 min-w-0">
                                            <button
                                                type="button"
                                                onClick={() => toggleStatus(product.id)}
                                                aria-label={t('products.table.toggleStatus')}
                                                className={`relative inline-flex h-5 w-9 shrink-0 cursor-pointer items-center rounded-full transition-colors ${
                                                    isActive ? 'bg-purple-600' : 'bg-slate-400/40'
                                                }`}
                                            >
                                                <span className={`inline-block size-3.5 transform rounded-full bg-white transition ${isActive ? 'translate-x-4.5' : 'translate-x-0.5'}`} />
                                            </button>

                                            <div className="w-10 h-10 rounded-lg bg-surface border border-border-subtle overflow-hidden flex items-center justify-center shrink-0">
                                                {product.image_url ? (
                                                    <img src={product.image_url} alt={product.name} className="w-full h-full object-cover" />
                                                ) : (
                                                    <span className="material-symbols-outlined text-text-muted text-[18px]">image</span>
                                                )}
                                            </div>

                                            <div className="min-w-0">
                                                <div className="flex items-center gap-2">
                                                    <p className="text-xs font-semibold text-text-main truncate">{product.name}</p>
                                                    {hasPromo && (
                                                        <span className="px-1.5 py-0.2 rounded text-[9px] font-bold bg-purple-500/10 text-purple-600 dark:text-purple-400">
                                                            PROMO
                                                        </span>
                                                    )}
                                                </div>
                                                <div className="flex items-center gap-2 mt-0.5">
                                                    {hasPromo ? (
                                                        <div className="flex items-center gap-1.5 font-mono text-xs">
                                                            <span className="font-bold text-purple-600 dark:text-purple-400">{formatBRL(product.promotional_price)}</span>
                                                            <span className="text-[10px] text-text-muted line-through">{formatBRL(product.price)}</span>
                                                        </div>
                                                    ) : (
                                                        <span className="text-xs font-bold text-emerald-600 font-mono">{formatBRL(product.price)}</span>
                                                    )}
                                                    <span className="text-[10px] text-text-muted capitalize">• {product.category}</span>
                                                    {product.variations?.length > 0 && (
                                                        <span className="text-[10px] text-purple-600 font-semibold">• {product.variations.length} variações</span>
                                                    )}
                                                    {product.complement_group_ids?.length > 0 && (
                                                        <span className="text-[10px] text-indigo-600 dark:text-indigo-400 font-semibold">• {product.complement_group_ids.length} grupo(s)</span>
                                                    )}
                                                    {product.is_out_of_stock && (
                                                        <span className="px-1.5 py-0.2 rounded text-[9px] font-bold bg-red-500/15 text-red-600">Em falta</span>
                                                    )}
                                                    {product.schedule_summary && (
                                                        <span className="text-[10px] text-amber-600 font-semibold">• {product.schedule_summary}</span>
                                                    )}
                                                    {cmvSummary?.products?.[product.id]?.recipes_count > 0 && (
                                                        <span
                                                            className={`px-1.5 py-0.2 rounded text-[9px] font-bold ${
                                                                cmvSummary.products[product.id].has_unit_incompatibility
                                                                    ? 'bg-red-500/15 text-red-600'
                                                                    : 'bg-emerald-500/10 text-emerald-600'
                                                            }`}
                                                        >
                                                            {cmvSummary.products[product.id].has_unit_incompatibility
                                                                ? 'Ficha: Erro Unidade'
                                                                : `CMV ${cmvSummary.products[product.id].cmv_percent}%`}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                        </div>

                                        <div className="flex items-center gap-1.5 shrink-0">
                                            <button
                                                type="button"
                                                onClick={() => openEdit(product)}
                                                className="w-7 h-7 rounded-md hover:bg-surface-hover text-text-muted hover:text-text-main flex items-center justify-center cursor-pointer"
                                                title="Editar"
                                            >
                                                <span className="material-symbols-outlined text-[16px]">edit</span>
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => handleDelete(product.id)}
                                                className="w-7 h-7 rounded-md hover:bg-red-500/10 text-text-muted hover:text-red-500 flex items-center justify-center cursor-pointer"
                                                title="Excluir"
                                            >
                                                <span className="material-symbols-outlined text-[16px]">delete</span>
                                            </button>
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </section>

                    {/* Column 3: Live Mobile Menu Preview */}
                    <aside className="hidden lg:flex flex-col items-center justify-start">
                        <div className="w-full max-w-[265px] rounded-[28px] border-[5px] border-slate-900 bg-white text-slate-900 shadow-xl overflow-hidden flex flex-col max-h-[540px]">
                            <div className="h-20 bg-gradient-to-r from-purple-700 to-indigo-800 relative p-3 flex items-end">
                                <span className="px-2 py-0.5 rounded-full bg-emerald-500 text-white text-[9px] font-bold">
                                    {storeSetting?.is_open ? 'Aberto' : 'Fechado'}
                                </span>
                            </div>
                            <div className="p-3 border-b border-slate-100">
                                <p className="text-xs font-bold text-slate-900 truncate">{storeSetting?.store_name || 'Pedido Feito'}</p>
                                <div className="grid grid-cols-3 gap-1 mt-2 text-center bg-slate-50 rounded-lg p-1.5">
                                    <div>
                                        <p className="text-[9px] font-bold text-purple-700">{cashbackPct}% Cashback</p>
                                    </div>
                                    <div>
                                        <p className="text-[9px] text-slate-500">{storeSetting?.estimated_delivery_minutes || 45} min</p>
                                    </div>
                                    <div>
                                        <p className="text-[9px] text-slate-500">Min R$ {((storeSetting?.min_order_amount || 1500) / 100).toFixed(0)}</p>
                                    </div>
                                </div>
                            </div>
                            <div className="flex-1 overflow-y-auto p-3 space-y-2.5">
                                <p className="text-[10px] font-bold text-slate-400 uppercase">Cardápio ao Vivo</p>
                                {filtered.slice(0, 5).map((item) => (
                                    <div key={item.id} className="flex items-center justify-between gap-2 pb-2 border-b border-slate-100 last:border-0">
                                        <div className="min-w-0">
                                            <p className="text-[11px] font-bold text-slate-900 truncate">{item.name}</p>
                                            {item.promotional_price > 0 ? (
                                                <div className="flex items-center gap-1 font-mono text-[10px]">
                                                    <span className="font-bold text-purple-700">{formatBRL(item.promotional_price)}</span>
                                                    <span className="text-slate-400 line-through text-[9px]">{formatBRL(item.price)}</span>
                                                </div>
                                            ) : (
                                                <p className="text-[10px] font-bold text-emerald-600 font-mono">{formatBRL(item.price)}</p>
                                            )}
                                        </div>
                                        <div className="w-10 h-10 rounded-lg bg-slate-100 overflow-hidden shrink-0">
                                            {item.image_url && <img src={item.image_url} alt={item.name} className="w-full h-full object-cover" />}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </aside>
                </div>
                )}
            </div>

            {/* Form Modal */}
            <Modal isOpen={isFormOpen} onClose={() => setIsFormOpen(false)} title={editingId ? t('products.modal.editTitle') : t('products.modal.newTitle')}>
                <form onSubmit={submit} className="flex flex-col gap-3.5">
                    <div>
                        <label className="block text-xs font-bold text-text-muted uppercase tracking-wider mb-1">{t('products.form.name')}</label>
                        <input
                            type="text"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            placeholder={t('products.form.namePlaceholder')}
                            className="w-full bg-surface border border-border-subtle rounded-lg px-3 h-9 text-xs text-text-main focus:border-purple-600 outline-none"
                            required
                        />
                        {errors.name && <div className="text-red-500 text-xs mt-1">{errors.name}</div>}
                    </div>

                    <div className="grid grid-cols-3 gap-3">
                        <div>
                            <label className="block text-xs font-bold text-text-muted uppercase tracking-wider mb-1">{t('products.form.category')}</label>
                            <input
                                type="text"
                                value={data.category}
                                onChange={(e) => setData('category', e.target.value)}
                                placeholder="Ex: Bebidas"
                                className="w-full bg-surface border border-border-subtle rounded-lg px-3 h-9 text-xs text-text-main focus:border-purple-600 outline-none"
                                required
                            />
                            {errors.category && <div className="text-red-500 text-xs mt-1">{errors.category}</div>}
                        </div>
                        <div>
                            <label className="block text-xs font-bold text-text-muted uppercase tracking-wider mb-1">Preço Regular (R$)</label>
                            <CustomNumberInput value={data.price} onChange={(val) => setData('price', val)} step={0.01} min={0} className="h-9" />
                            {errors.price && <div className="text-red-500 text-xs mt-1">{errors.price}</div>}
                        </div>
                        <div>
                            <label className="block text-xs font-bold text-purple-600 uppercase tracking-wider mb-1">Preço Promo (R$)</label>
                            <CustomNumberInput
                                value={data.promotional_price}
                                onChange={(val) => setData('promotional_price', val)}
                                step={0.01}
                                min={0}
                                placeholder="Opcional"
                                className="h-9 border-purple-500/30"
                            />
                        </div>
                    </div>

                    <div>
                        <label className="block text-xs font-bold text-text-muted uppercase tracking-wider mb-1">{t('products.form.description')}</label>
                        <textarea
                            value={data.description}
                            onChange={(e) => setData('description', e.target.value)}
                            className="w-full bg-surface border border-border-subtle rounded-lg px-3 py-2 text-xs text-text-main focus:border-purple-600 outline-none resize-none h-16"
                        />
                    </div>

                    <div className="bg-surface border border-border-subtle p-3 rounded-xl flex items-center gap-3">
                        <div className="w-12 h-12 rounded-lg bg-surface border border-border-subtle overflow-hidden flex items-center justify-center shrink-0">
                            {data.image ? (
                                <img src={URL.createObjectURL(data.image)} alt="Preview" className="w-full h-full object-cover" />
                            ) : currentProduct?.image_url && !data.clear_image ? (
                                <img src={currentProduct.image_url} alt="Preview" className="w-full h-full object-cover" />
                            ) : (
                                <span className="material-symbols-outlined text-text-muted text-xl">image</span>
                            )}
                        </div>
                        <div className="flex gap-2">
                            <label className="cursor-pointer h-8 px-3 bg-surface-hover border border-border-subtle text-text-main text-xs font-semibold rounded-lg inline-flex items-center gap-1.5">
                                <span className="material-symbols-outlined text-[15px]">upload</span>
                                <span>Selecionar Imagem</span>
                                <input
                                    type="file"
                                    accept="image/*"
                                    onChange={(e) => {
                                        const file = e.target.files[0];
                                        if (file) setData((prev) => ({ ...prev, image: file, clear_image: false }));
                                    }}
                                    className="hidden"
                                />
                            </label>
                            {((currentProduct?.image_url && !data.clear_image) || data.image) && (
                                <button
                                    type="button"
                                    onClick={() => setData((prev) => ({ ...prev, image: null, clear_image: true }))}
                                    className="h-8 px-3 bg-red-500/10 text-red-500 border border-red-500/20 text-xs font-semibold rounded-lg cursor-pointer"
                                >
                                    Remover
                                </button>
                            )}
                        </div>
                    </div>

                    <div className="flex flex-wrap gap-5 p-3 rounded-xl border border-border-subtle bg-surface">
                        <label className="flex items-center gap-2 cursor-pointer text-xs text-text-main">
                            <input
                                type="checkbox"
                                checked={data.is_active_delivery}
                                onChange={(e) => setData('is_active_delivery', e.target.checked)}
                                className="w-4 h-4 rounded text-purple-600 focus:ring-purple-500"
                            />
                            Ativo para Delivery
                        </label>
                        <label className="flex items-center gap-2 cursor-pointer text-xs text-text-main">
                            <input
                                type="checkbox"
                                checked={data.is_active_pos}
                                onChange={(e) => setData('is_active_pos', e.target.checked)}
                                className="w-4 h-4 rounded text-purple-600 focus:ring-purple-500"
                            />
                            Ativo para Balcão / Salão
                        </label>
                        <label className="flex items-center gap-2 cursor-pointer text-xs text-text-main">
                            <input
                                type="checkbox"
                                checked={Boolean(data.allow_promotion ?? true)}
                                onChange={(e) => setData('allow_promotion', e.target.checked)}
                                className="w-4 h-4 rounded text-purple-600 focus:ring-purple-500"
                            />
                            Permitir divulgação (Disparos IA &amp; Ads)
                        </label>
                    </div>

                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 p-3 rounded-xl border border-border-subtle bg-surface">
                        <div>
                            <label className="block text-[10px] font-bold text-text-muted uppercase mb-1">Cód. PDV (opcional)</label>
                            <input
                                type="text"
                                value={data.pdv_code}
                                onChange={(e) => setData('pdv_code', e.target.value)}
                                placeholder="Ex: ACAI-500"
                                className="w-full h-8 px-2.5 rounded-lg bg-surface-card border border-border-subtle text-xs text-text-main"
                            />
                        </div>
                        <div>
                            <label className="flex items-center gap-2 text-xs font-bold text-text-main mb-1 cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={Boolean(data.track_stock)}
                                    onChange={(e) => setData('track_stock', e.target.checked)}
                                    className="rounded text-purple-600 focus:ring-purple-500"
                                />
                                Controlar estoque
                            </label>
                            <input
                                type="number"
                                min={0}
                                disabled={!data.track_stock}
                                value={data.stock_quantity}
                                onChange={(e) => setData('stock_quantity', Number(e.target.value))}
                                placeholder="Qtd atual"
                                className="w-full h-8 px-2.5 rounded-lg bg-surface-card border border-border-subtle text-xs text-text-main disabled:opacity-40"
                            />
                        </div>
                        <div>
                            <label className="block text-[10px] font-bold text-text-muted uppercase mb-1">Alerta estoque mínimo</label>
                            <input
                                type="number"
                                min={0}
                                disabled={!data.track_stock}
                                value={data.stock_alert_threshold}
                                onChange={(e) => setData('stock_alert_threshold', Number(e.target.value))}
                                className="w-full h-8 px-2.5 rounded-lg bg-surface-card border border-border-subtle text-xs text-text-main disabled:opacity-40"
                            />
                        </div>
                    </div>

                    {complementGroups.length > 0 && (
                        <div className="p-3 rounded-xl border border-border-subtle bg-surface space-y-2">
                            <p className="text-xs font-bold text-text-main">Grupos de Complementos Vinculados</p>
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-1.5 max-h-28 overflow-y-auto">
                                {complementGroups.map((g) => {
                                    const checked = Array.isArray(data.complement_group_ids) && data.complement_group_ids.includes(g.id);
                                    return (
                                        <label key={g.id} className="flex items-center gap-2 text-xs text-text-main cursor-pointer">
                                            <input
                                                type="checkbox"
                                                checked={checked}
                                                onChange={() => {
                                                    const curr = Array.isArray(data.complement_group_ids) ? data.complement_group_ids : [];
                                                    setData(
                                                        'complement_group_ids',
                                                        checked ? curr.filter((id) => id !== g.id) : [...curr, g.id]
                                                    );
                                                }}
                                                className="rounded text-purple-600 focus:ring-purple-500"
                                            />
                                            <span className="truncate">{g.title}</span>
                                        </label>
                                    );
                                })}
                            </div>
                        </div>
                    )}

                    <ScheduleEditor
                        windows={data.availability_schedule}
                        onChange={(val) => setData('availability_schedule', val)}
                        title="Horários do Produto (Cardápio Digital)"
                    />

                    <div>
                        <div className="flex items-center justify-between mb-1.5">
                            <label className="text-xs font-bold text-text-muted uppercase tracking-wider">{t('products.form.variationsLabel')}</label>
                            <button type="button" onClick={addVariation} className="text-xs font-bold text-purple-600 hover:underline inline-flex items-center gap-1 cursor-pointer">
                                <span className="material-symbols-outlined text-[14px]">add</span>
                                {t('products.form.addVariation')}
                            </button>
                        </div>
                        <div className="space-y-1.5 max-h-36 overflow-y-auto">
                            {data.variations.map((v, idx) => (
                                <div key={idx} className="flex gap-2 items-center">
                                    <input
                                        type="text"
                                        value={v.name}
                                        onChange={(e) => updateVariation(idx, 'name', e.target.value)}
                                        placeholder={t('products.form.variationPlaceholder')}
                                        className="flex-1 bg-surface border border-border-subtle rounded-lg px-2.5 h-8 text-xs text-text-main"
                                    />
                                    <div className="w-28">
                                        <CustomNumberInput value={v.price} onChange={(val) => updateVariation(idx, 'price', val)} step={0.01} min={0} className="h-8" />
                                    </div>
                                    <button type="button" onClick={() => removeVariation(idx)} className="text-text-muted hover:text-red-500 p-1 cursor-pointer">
                                        <span className="material-symbols-outlined text-[16px]">delete</span>
                                    </button>
                                </div>
                            ))}
                        </div>
                    </div>

                    <RecipeEditorSection
                        recipeableType="product"
                        recipeableId={editingId}
                        itemName={data.name}
                        itemDescription={data.description}
                        salePrice={data.promotional_price || data.price}
                        ingredients={ingredients}
                        initialEvaluation={editingId ? cmvSummary?.products?.[editingId] : null}
                    />

                    <div className="flex justify-end gap-2 pt-3 border-t border-border-subtle">
                        <button type="button" onClick={() => setIsFormOpen(false)} className="h-8 px-3 rounded-lg text-xs font-semibold text-text-muted hover:text-text-main cursor-pointer">
                            {t('products.form.cancel')}
                        </button>
                        <button type="submit" disabled={processing} className="h-8 px-4 rounded-lg text-xs font-semibold bg-purple-600 hover:bg-purple-700 pf-keep-white text-white disabled:opacity-50 cursor-pointer shadow-xs">
                            {processing ? 'Salvando...' : t('products.form.save')}
                        </button>
                    </div>
                </form>
            </Modal>

            {/* Modal Horário da Categoria */}
            <Modal
                isOpen={Boolean(scheduleModalCategory)}
                onClose={() => setScheduleModalCategory(null)}
                title={`Horários da Categoria: ${scheduleModalCategory || ''}`}
            >
                <div className="space-y-4">
                    <ScheduleEditor
                        windows={scheduleDraft}
                        onChange={setScheduleDraft}
                        title={`Quando exibir '${scheduleModalCategory || ''}' no Cardápio Digital`}
                    />
                    <div className="flex justify-end gap-2">
                        <button
                            type="button"
                            onClick={() => setScheduleModalCategory(null)}
                            className="h-8 px-3 rounded-lg text-xs font-semibold text-text-muted hover:text-text-main cursor-pointer"
                        >
                            Cancelar
                        </button>
                        <button
                            type="button"
                            onClick={() => {
                                router.post(
                                    '/products/category-schedules',
                                    { category: scheduleModalCategory, schedule: scheduleDraft },
                                    { preserveScroll: true, onSuccess: () => setScheduleModalCategory(null) }
                                );
                            }}
                            className="h-8 px-4 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold cursor-pointer"
                        >
                            Salvar Horário da Categoria
                        </button>
                    </div>
                </div>
            </Modal>
        </AppLayout>
    );
}

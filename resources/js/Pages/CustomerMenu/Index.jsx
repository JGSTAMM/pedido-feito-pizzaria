import { Link, usePage } from '@inertiajs/react';
import { useMemo, useState, useEffect } from 'react';
import useI18n from '@/hooks/useI18n';
import { useCart } from './hooks/useCart';
import { useDigitalMenuQuery } from './hooks/useDigitalMenuQuery';
import { useStoreHours } from './hooks/useStoreHours';
import ProductVariationModal from '@/Pages/POS/ProductVariationModal';
import ProductComplementModal from '@/Components/ProductComplementModal';
import { buildCatalogCategories, buildFeaturedProducts } from './utils/menuHelpers';
import { initMetaPixel, trackPixelEvent } from '@/utils/metaPixel';

// Layout Components
import MenuHeader from './components/layout/MenuHeader';
import BottomNav from './components/navigation/BottomNav';
import StoreClosedBanner from './components/shared/StoreClosedBanner';

// Identity Components
import IdentityModal from './components/identity/IdentityModal';
import ProfileModal from './components/identity/ProfileModal';

// Menu Components
import CategoryTabs from './components/menu/CategoryTabs';
import CatalogList from './components/menu/CatalogList';
import FeaturedSection from './components/menu/FeaturedSection';
import PizzaBuilderModal from './components/menu/PizzaBuilderModal';
import FlavorDetailModal from './components/menu/FlavorDetailModal';
import MenuBannerCarousel from './components/menu/MenuBannerCarousel';
import PedidoFeitoMark from '@/Components/Brand/PedidoFeitoBrand';

export default function CustomerMenu() {
    const { t, formatCurrency, translateDynamic } = useI18n();
    const { storeSetting, storeAvailability, lastOrder, qrTable } = usePage().props;
    const { data, isLoading } = useDigitalMenuQuery();
    const rawAvailability = data?.store_availability ?? storeAvailability ?? null;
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

    // UI State
    const [isIdentityModalOpen, setIsIdentityModalOpen] = useState(false);
    const [isProfileModalOpen, setIsProfileModalOpen] = useState(false);
    const [identity, setIdentity] = useState(null);
    const [activeCategory, setActiveCategory] = useState('all');
    const [isPizzaBuilderOpen, setIsPizzaBuilderOpen] = useState(false);
    const [flavorDetailProduct, setFlavorDetailProduct] = useState(null);
    const [variationProduct, setVariationProduct] = useState(null);
    const [complementProduct, setComplementProduct] = useState(null);
    const [preSelectedPizzaInstance, setPreSelectedPizzaInstance] = useState(null);
    const [scrolled, setScrolled] = useState(false);



    const { addItem, cartItemCount, cartTotal } = useCart();
    const { todayHours, dynamicHoursSummary } = useStoreHours(storeSetting?.opening_hours);

    useEffect(() => {
        if (storeSetting?.meta_pixel_id) {
            initMetaPixel(storeSetting.meta_pixel_id);
        }
    }, [storeSetting?.meta_pixel_id]);

    useEffect(() => {
        const stored = localStorage.getItem('customerIdentity');
        if (stored) {
            try { setIdentity(JSON.parse(stored)); } catch (e) { console.error(e); }
        }
    }, []);

    const catalogCategories = useMemo(
        () => buildCatalogCategories(data, t, translateDynamic),
        [data, t, translateDynamic]
    );

    const featuredProducts = useMemo(
        () => buildFeaturedProducts(data?.products, translateDynamic),
        [data?.products, translateDynamic]
    );

    const filteredCategories = useMemo(() => {
        if (activeCategory === 'all') return catalogCategories;
        return catalogCategories.filter(c => c.id === activeCategory);
    }, [catalogCategories, activeCategory]);

    const repeatLastOrder = () => {
        if (!lastOrder || !lastOrder.items) return;
        lastOrder.items.forEach(item => {
            addItem({
                id: item.id || `historical-${Math.random()}`,
                name: translateDynamic(item.name),
                price: parseFloat(item.price || 0),
                type: 'product',
                observation: item.notes
            }, item.quantity);
        });
    };

    const handleVariationConfirm = (product, selections, observationText) => {
        const normalizedSelections = Array.isArray(selections)
            ? selections
            : [{ variation: selections, quantity: 1 }];

        const cleanObs = observationText && observationText.trim() ? observationText.trim() : '';

        normalizedSelections.forEach(({ variation, quantity = 1 }) => {
            if (!variation) return;
            const qty = Math.max(1, Number(quantity || 1));
            const finalNotes = cleanObs
                ? `${variation.name} | 📝 Obs: ${cleanObs}`
                : variation.name;

            addItem({
                ...product,
                product_id: product.id,
                name: `${product.name} (${variation.name})`,
                price: Number(variation.price),
                observation: finalNotes,
                description: `${product.name} (${variation.name})`,
            }, qty);
        });

        setVariationProduct(null);
    };

    const handleProductTrigger = (p) => {
        if (!p) return;
        let variations = p.variations;
        if (typeof variations === 'string') {
            try { variations = JSON.parse(variations); } catch { variations = []; }
        }
        const hasComplements = Array.isArray(p.complement_groups) && p.complement_groups.length > 0;
        if (hasComplements) {
            setComplementProduct({ ...p, variations: Array.isArray(variations) ? variations : [] });
        } else if (Array.isArray(variations) && variations.length > 0) {
            setVariationProduct({ ...p, variations });
        } else {
            addItem(p, 1);
        }
    };

    const handleComplementConfirm = ({ product, quantity, unitPrice, observation, displayName, complementSummary, selectedComplements }) => {
        const compKey = (selectedComplements || []).map((c) => `${c.option_id}x${c.quantity}`).sort().join(',');
        const finalNotes = observation || undefined;
        const desc = complementSummary ? `${displayName} • ${complementSummary}` : displayName;

        addItem({
            ...product,
            product_id: product.id,
            name: displayName,
            price: unitPrice,
            observation: finalNotes,
            description: desc,
            selected_complements: selectedComplements,
            cartKey: `${product.id}::comp:${compKey}::${finalNotes || ''}`,
        }, quantity);

        setComplementProduct(null);
    };

    return (
        <main
            className="h-[100dvh] overflow-y-auto custom-scrollbar bg-[#0D0D12] text-slate-100 pb-24 font-sans overflow-x-clip"
            onScroll={(e) => setScrolled(e.currentTarget.scrollTop > 180)}
        >
            <style dangerouslySetInnerHTML={{
                __html: `
                header { will-change: height, padding, background-color; }
                .no-scrollbar::-webkit-scrollbar { display: none; }
                .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
                @media (min-width: 768px) {
                    .custom-scrollbar::-webkit-scrollbar { width: 6px; }
                    .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
                    .custom-scrollbar::-webkit-scrollbar-thumb { background: rgba(90, 90, 246, 0.4); border-radius: 10px; }
                    .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #5a5af6; }
                }
            `}} />

            <MenuHeader
                storeSetting={storeSetting}
                storeAvailability={effectiveAvailability}
                t={t}
                todayHours={todayHours}
                dynamicHoursSummary={dynamicHoursSummary}
                scrolled={scrolled}
            />

            {qrTable && (
                <div className="sticky top-0 z-30 bg-emerald-950/95 backdrop-blur-md border-b border-emerald-500/30 px-4 py-2.5 shadow-lg">
                    <div className="max-w-3xl mx-auto flex items-center justify-between gap-3">
                        <div className="flex items-center gap-2.5 min-w-0">
                            <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-emerald-500/20 border border-emerald-400/30 text-emerald-300">
                                <span className="material-symbols-outlined text-[18px]">table_restaurant</span>
                            </span>
                            <div className="min-w-0">
                                <p className="text-xs font-black uppercase tracking-wider text-emerald-300 truncate">
                                    Você está na {qrTable.name}
                                </p>
                                <p className="text-[11px] text-emerald-100/80 truncate">
                                    Escolha seus sabores e envie direto para a cozinha
                                </p>
                            </div>
                        </div>
                        <span className="shrink-0 whitespace-nowrap rounded-full bg-emerald-500/20 border border-emerald-400/40 px-2.5 py-1 text-[10px] font-black uppercase tracking-wider text-emerald-200">
                            Comanda
                        </span>
                    </div>
                </div>
            )}

            <div className="px-4 mt-4">
                <StoreClosedBanner storeAvailability={effectiveAvailability} />
            </div>

            <MenuBannerCarousel
                banners={data?.banners}
                onSelectBanner={(banner) => {
                    const target = (data?.products ?? []).find((p) => p.id === banner.product_id);
                    if (target) {
                        handleProductTrigger(target);
                    }
                }}
            />

            <CategoryTabs
                catalogCategories={catalogCategories}
                activeCategory={activeCategory}
                setActiveCategory={setActiveCategory}
                scrolled={scrolled}
                t={t}
            />

            <FeaturedSection
                lastOrder={lastOrder}
                featuredProducts={featuredProducts}
                t={t}
                formatCurrency={formatCurrency}
                onAddItem={(p) => handleProductTrigger(p)}
                onRepeatLastOrder={repeatLastOrder}
                activeCategory={activeCategory}
            />

            <div className="px-4 mt-10">
                <CatalogList
                    filteredCategories={filteredCategories}
                    t={t}
                    formatCurrency={formatCurrency}
                    onAddItem={(p) => handleProductTrigger(p)}
                    onOpenFlavorDetail={setFlavorDetailProduct}
                    onOpenPizzaBuilder={() => setIsPizzaBuilderOpen(true)}
                />
            </div>

            <footer className="mx-auto max-w-lg px-6 pt-10 pb-6 text-center space-y-2.5 text-xs text-white/40 flex flex-col items-center">
                <PedidoFeitoMark size="xs" lightWordmark />
                <p className="font-semibold text-white/50">
                    Desenvolvido com excelência por <span className="text-white/75 font-bold">Pixirica Tecnologias</span>
                </p>
            </footer>

            {/* Float Cart Button Mobile */}
            {cartItemCount > 0 && (
                <div className="fixed bottom-24 left-4 right-4 z-40 animate-in slide-in-from-bottom-10 fade-in duration-500">
                    <Link
                        href="/menu/cart"
                        className="w-full bg-primary hover:bg-primary-hover text-white rounded-2xl py-3.5 px-5 flex items-center justify-between shadow-[0_8px_30px_rgba(139,92,246,0.3)] transition-transform active:scale-95"
                    >
                        <div className="flex items-center gap-2">
                            <div className="w-8 h-8 rounded-full bg-black/20 flex items-center justify-center font-black text-sm">
                                {cartItemCount}
                            </div>
                            <span className="text-sm font-bold tracking-wide">{t('digital_menu.cart.open_cart')?.toUpperCase()}</span>
                        </div>
                        <span className="font-black text-lg">{formatCurrency(cartTotal)}</span>
                    </Link>
                </div>
            )}

            {/* Modals and Nav */}
            <PizzaBuilderModal
                isOpen={isPizzaBuilderOpen}
                onClose={() => {
                    setIsPizzaBuilderOpen(false);
                    setPreSelectedPizzaInstance(null);
                }}
                pizzaSizeOptions={(data?.pizza_sizes ?? []).map(s => ({ ...s, name: translateDynamic(s.name) }))}
                pizzaBorderOptions={(data?.products ?? []).filter(p => String(p.category || '').toLowerCase().includes('extra')).map(p => ({ ...p, name: translateDynamic(p.name) }))}
                pizzaFlavorProducts={(data?.pizza_flavors ?? []).map(f => ({
                    ...f,
                    name: translateDynamic(f.name),
                    description: translateDynamic(f.description || f.ingredients),
                    ingredients: translateDynamic(f.ingredients)
                }))}
                preSelectedInstance={preSelectedPizzaInstance}
            />

            <FlavorDetailModal
                isOpen={!!flavorDetailProduct}
                onClose={() => setFlavorDetailProduct(null)}
                product={flavorDetailProduct}
                onAddFlavor={(p, removedIngredients) => {
                    setPreSelectedPizzaInstance({ flavorId: p.id, removed: removedIngredients });
                    setFlavorDetailProduct(null);
                    setIsPizzaBuilderOpen(true);
                }}
            />

            <ProductVariationModal
                isOpen={!!variationProduct}
                onClose={() => setVariationProduct(null)}
                product={variationProduct}
                onConfirm={handleVariationConfirm}
            />

            <ProductComplementModal
                isOpen={!!complementProduct}
                onClose={() => setComplementProduct(null)}
                product={complementProduct}
                onConfirm={handleComplementConfirm}
            />


            <BottomNav onOpenProfile={() => {
                if (identity) setIsProfileModalOpen(true);
                else setIsIdentityModalOpen(true);
            }} />

            <IdentityModal
                isOpen={isIdentityModalOpen}
                onClose={() => setIsIdentityModalOpen(false)}
                onSuccess={(cust) => { setIdentity(cust); setIsIdentityModalOpen(false); }}
            />

            <ProfileModal
                isOpen={isProfileModalOpen}
                onClose={() => setIsProfileModalOpen(false)}
                onSuccess={(cust) => { setIdentity(cust); setIsProfileModalOpen(false); }}
                customer={identity}
            />
        </main>
    );
}

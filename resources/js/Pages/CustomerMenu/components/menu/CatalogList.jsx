import React from 'react';
import { luccheseMenuTheme } from '../../theme/luccheseMenuTheme';

export default function CatalogList({ filteredCategories, t, formatCurrency, onAddItem, onOpenFlavorDetail, onOpenPizzaBuilder }) {
    return (
        <div className="space-y-8 pb-10">
            {filteredCategories.map(category => (
                <section key={category.id} className="scroll-mt-32" id={category.id}>
                    <h2 className="text-xl font-black text-white mb-1 uppercase tracking-widest">{category.name}</h2>
                    {(category.isPizzaFlavorGroup || category.name?.toLowerCase()?.includes('pizza')) && (
                        <p className="text-sm text-slate-400 mb-5">{t('digital_menu.home.pizza_custom_subtitle')}</p>
                    )}

                    <div className="space-y-4 pt-2">
                        {(category.isPizzaFlavorGroup || category.name?.toLowerCase()?.includes('pizza')) && (
                            <button
                                onClick={onOpenPizzaBuilder}
                                className="w-full flex items-center gap-4 bg-gradient-to-r from-primary/10 to-transparent border border-primary/20 rounded-3xl p-4 text-left transition-all hover:bg-primary/20 hover:scale-[1.01] active:scale-95 group mb-6"
                            >
                                <div className="w-24 h-24 rounded-2xl bg-[#52301c] border-2 border-[#382012] flex items-center justify-center flex-shrink-0 shadow-lg relative overflow-hidden">
                                    <div className="absolute inset-0 opacity-40 bg-[url('https://www.transparenttextures.com/patterns/wood-pattern.png')]"></div>
                                    <span className="material-symbols-outlined text-4xl text-primary drop-shadow-md relative z-10">pie_chart</span>
                                </div>
                                <div className="flex-1 pr-2">
                                    <h3 className="text-base font-black text-white mb-1 leading-tight group-hover:text-primary transition-colors">{t('digital_menu.home.pizza_custom_btn')}</h3>
                                    <p className="text-xs text-slate-400 line-clamp-2">{t('digital_menu.home.pizza_custom_desc')}</p>
                                </div>
                            </button>
                        )}

                        {category.products.map(product => {
                            const isOutOfStock = Boolean(product.is_out_of_stock) || product.is_available === false;

                            return (
                                <button
                                    key={product.id}
                                    type="button"
                                    disabled={isOutOfStock}
                                    aria-disabled={isOutOfStock ? 'true' : undefined}
                                    onClick={() => {
                                        if (isOutOfStock) return;
                                        if (product.type === 'pizza_flavor' || category.isPizzaFlavorGroup) {
                                            onOpenFlavorDetail(product);
                                        } else {
                                            onAddItem(product, 1);
                                        }
                                    }}
                                    className={`w-full flex items-start gap-4 border rounded-3xl p-4 text-left transition-all shadow-lg ${
                                        isOutOfStock
                                            ? 'bg-[#14141F] border-red-500/25 opacity-65 cursor-not-allowed'
                                            : 'bg-[#161622] hover:bg-[#1E1E2D] border-white/10 hover:border-purple-500/40 active:scale-[0.98] cursor-pointer'
                                    }`}
                                >
                                    <div className="flex-1 min-w-0 pr-2">
                                        <div className="flex items-center flex-wrap gap-2 mb-1">
                                            <h3 className={`text-sm font-bold leading-snug ${isOutOfStock ? 'text-slate-300' : 'text-white'}`}>
                                                {product.name}
                                            </h3>
                                            {isOutOfStock && (
                                                <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-red-500/15 text-red-400 border border-red-500/35">
                                                    <span className="material-symbols-outlined text-[12px]">block</span>
                                                    Em falta
                                                </span>
                                            )}
                                        </div>
                                        <p className="text-xs text-slate-400 line-clamp-2 mb-3 leading-relaxed">
                                            {isOutOfStock
                                                ? 'Sabor em falta no momento — indisponível para pedidos.'
                                                : (product.description || product.ingredients || t('digital_menu.home.click_to_add'))}
                                        </p>
                                        <p className={`text-sm font-black ${isOutOfStock ? 'text-slate-500 line-through' : 'text-purple-400'}`}>
                                            {formatCurrency(product.price)}
                                        </p>
                                    </div>
                                    <div className="relative w-28 h-28 bg-[#101018] rounded-2xl flex-shrink-0 flex items-center justify-center overflow-hidden border border-white/10">
                                        {product.image_url ? (
                                            <img
                                                src={product.image_url}
                                                alt={product.name}
                                                className={`w-full h-full object-cover ${isOutOfStock ? 'grayscale opacity-50' : ''}`}
                                            />
                                        ) : (
                                            <span className="material-symbols-outlined text-3xl text-white/20">fastfood</span>
                                        )}
                                        {isOutOfStock && (
                                            <span className="absolute inset-x-1.5 bottom-1.5 rounded-lg bg-black/80 border border-red-500/40 px-1.5 py-0.5 text-center text-[9px] font-black uppercase tracking-wider text-red-300">
                                                Em falta
                                            </span>
                                        )}
                                    </div>
                                </button>
                            );
                        })}
                    </div>
                </section>
            ))}
        </div>
    );
}

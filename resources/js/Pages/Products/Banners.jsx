import { useState } from 'react';
import { Head, router, Link } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';

export default function Banners({ banners = [], products = [] }) {
    const [selectedProductId, setSelectedProductId] = useState(products[0]?.id || '');
    const [themePrompt, setThemePrompt] = useState('Iluminação de estúdio gastronômica, contraste quente');
    const [isGenerating, setIsGenerating] = useState(false);
    const [tab, setTab] = useState('ai');
    const [draggedBannerId, setDraggedBannerId] = useState(null);

    const selectedProduct = products.find((p) => p.id === selectedProductId) || products[0];
    const activeBanners = banners.filter((b) => b.is_active);
    const libraryBanners = banners.filter((b) => !b.is_active);

    const handleGenerate = (e) => {
        e.preventDefault();
        if (!selectedProductId || isGenerating) return;

        setIsGenerating(true);
        router.post(
            '/products/banners/generate',
            {
                product_id: selectedProductId,
                theme: themePrompt,
            },
            {
                preserveScroll: true,
                onFinish: () => setIsGenerating(false),
            }
        );
    };

    const handleGenerateAnother = (banner) => {
        if (banner.product_id) {
            setSelectedProductId(banner.product_id);
        }
        if (banner.theme_prompt) {
            setThemePrompt(banner.theme_prompt);
        }
        setTab('ai');
        if (typeof window !== 'undefined') {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    };

    const handleToggle = (banner, field = 'is_active') => {
        router.post(
            `/products/banners/${banner.id}/toggle`,
            { field },
            { preserveScroll: true }
        );
    };

    const handleReorder = (targetBannerId) => {
        if (!draggedBannerId || draggedBannerId === targetBannerId) return;
        const currentIds = banners.map((b) => b.id);
        const fromIdx = currentIds.indexOf(draggedBannerId);
        const toIdx = currentIds.indexOf(targetBannerId);
        if (fromIdx === -1 || toIdx === -1) return;

        const nextIds = [...currentIds];
        const [moved] = nextIds.splice(fromIdx, 1);
        nextIds.splice(toIdx, 0, moved);

        setDraggedBannerId(null);
        router.post('/products/banners/reorder', { ordered_ids: nextIds }, { preserveScroll: true });
    };

    const handleDelete = (banner) => {
        if (!confirm('Deseja excluir este banner?')) return;
        router.delete(`/products/banners/${banner.id}`, { preserveScroll: true });
    };

    const renderBannerCard = (banner) => {
        const linkedProduct = banner.product || products.find((p) => p.id === banner.product_id);
        const hasSchedule = Array.isArray(linkedProduct?.availability_schedule) && linkedProduct.availability_schedule.length > 0;

        return (
            <div
                key={banner.id}
                draggable
                onDragStart={() => setDraggedBannerId(banner.id)}
                onDragOver={(e) => e.preventDefault()}
                onDrop={() => handleReorder(banner.id)}
                className={`bg-surface border rounded-2xl overflow-hidden shadow-lg flex flex-col transition-all ${
                    draggedBannerId === banner.id
                        ? 'border-purple-500 opacity-60'
                        : 'border-border-subtle hover:border-purple-500/40'
                }`}
            >
                <div className="relative aspect-video bg-zinc-900 overflow-hidden cursor-grab active:cursor-grabbing">
                    <img
                        src={banner.image_url}
                        alt={banner.title}
                        className="w-full h-full object-cover"
                    />
                    <span className="absolute top-2.5 left-2.5 px-2 py-0.5 rounded bg-black/70 text-[10px] font-bold text-white inline-flex items-center gap-1">
                        <span className="material-symbols-outlined text-[12px]">drag_indicator</span>
                        Arraste
                    </span>
                    {banner.price && (
                        <span className="absolute top-2.5 right-2.5 px-2.5 py-1 rounded-lg bg-black/80 backdrop-blur-xs font-black text-xs text-amber-400 shadow-md">
                            R$ {Number(banner.price).toFixed(2).replace('.', ',')}
                        </span>
                    )}
                </div>

                <div className="p-3.5 space-y-2.5 flex-1 flex flex-col justify-between">
                    <div>
                        <h3 className="text-xs font-bold text-text-main truncate">{banner.title}</h3>
                        <p className="text-[11px] text-text-muted line-clamp-1 mt-0.5">
                            {banner.subtitle || 'Banner promocional com IA'}
                        </p>
                        {linkedProduct && (
                            <div className="flex items-center gap-1.5 flex-wrap mt-1.5">
                                <span className="px-2 py-0.5 rounded bg-purple-500/10 text-purple-600 dark:text-purple-400 text-[10px] font-semibold">
                                    Segue produto: {linkedProduct.name}
                                </span>
                                {hasSchedule && (
                                    <span className="px-1.5 py-0.5 rounded bg-amber-500/10 text-amber-600 text-[9.5px] font-bold">
                                        Herda horário
                                    </span>
                                )}
                            </div>
                        )}
                    </div>

                    <div className="flex items-center justify-between pt-2 border-t border-border-subtle gap-2 flex-wrap">
                        <label className="flex items-center gap-2 cursor-pointer">
                            <input
                                type="checkbox"
                                checked={banner.is_active}
                                onChange={() => handleToggle(banner, 'is_active')}
                                className="rounded text-purple-600 focus:ring-0 w-3.5 h-3.5 bg-surface-card border-border-subtle"
                            />
                            <span className="text-[11px] font-semibold text-text-main">
                                No topo
                            </span>
                        </label>

                        <div className="flex items-center gap-1.5">
                            <button
                                type="button"
                                onClick={() => handleGenerateAnother(banner)}
                                className="px-2 py-1 rounded-lg bg-surface-card hover:bg-surface-hover border border-border-subtle text-text-main text-[10.5px] font-bold flex items-center gap-1 cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[13px]">refresh</span>
                                Gerar outro
                            </button>

                            <Link
                                href="/marketing?tab=traffic&sub=criar"
                                className="px-2 py-1 rounded-lg bg-purple-500/15 hover:bg-purple-500/25 text-purple-600 dark:text-purple-300 text-[10.5px] font-bold flex items-center gap-1 transition-colors"
                            >
                                <span className="material-symbols-outlined text-[13px]">campaign</span>
                                Virar anúncio
                            </Link>

                            <button
                                type="button"
                                onClick={() => handleDelete(banner)}
                                className="p-1 rounded-lg text-text-muted hover:text-red-500 hover:bg-red-500/10 transition-colors cursor-pointer"
                                title="Excluir banner"
                            >
                                <span className="material-symbols-outlined text-[15px]">delete</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        );
    };

    return (
        <AppLayout>
            <Head>
                <title>Banners com IA no Cardápio | Pedido Feito</title>
                <meta
                    name="description"
                    content="Gere banners gastronômicos de alta conversão para o topo do seu cardápio digital e transforme em anúncios automáticos."
                />
            </Head>

            <div className="p-4 md:p-6 max-w-7xl mx-auto space-y-6">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <div className="flex items-center gap-2">
                            <span className="w-2 h-2 rounded-full bg-purple-500" />
                            <span className="text-[11px] font-bold uppercase tracking-wider text-purple-600 dark:text-purple-400">
                                Editor de Cardápio
                            </span>
                        </div>
                        <h1 className="text-xl md:text-2xl font-black text-text-main tracking-tight flex items-center gap-2">
                            Banners no topo do cardápio
                        </h1>
                        <p className="text-xs text-text-muted mt-0.5">
                            Ao clicar, o cliente vai direto pro produto — e o banner herda automaticamente os horários e estoque do prato vinculado.
                        </p>
                    </div>

                    <div className="flex items-center gap-2">
                        <Link
                            href="/products"
                            className="px-3 py-1.5 rounded-lg border border-border-subtle bg-surface text-xs font-semibold text-text-main hover:bg-surface-hover"
                        >
                            ← Voltar ao Cardápio
                        </Link>
                        <span className="px-3 py-1 rounded-full text-xs font-semibold bg-purple-500/10 text-purple-600 dark:text-purple-300 border border-purple-500/20">
                            {activeBanners.length}/3 ativos no topo
                        </span>
                    </div>
                </div>

                <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
                    {/* Left Form */}
                    <div className="lg:col-span-5 bg-surface border border-border-subtle rounded-2xl p-5 shadow-xl space-y-4">
                        <div className="flex items-center justify-between border-b border-border-subtle pb-3">
                            <h2 className="text-sm font-bold text-text-main flex items-center gap-2">
                                <span className="material-symbols-outlined text-[18px] text-purple-500">auto_fix_high</span>
                                Criar Banner
                            </h2>
                            <div className="flex items-center gap-1 bg-surface-card p-0.5 rounded-lg border border-border-subtle text-[11px]">
                                <button
                                    type="button"
                                    onClick={() => setTab('ai')}
                                    className={`px-2.5 py-1 rounded-md font-semibold transition-colors cursor-pointer ${
                                        tab === 'ai'
                                            ? 'bg-purple-600 pf-keep-white text-white'
                                            : 'text-text-muted hover:text-text-main'
                                    }`}
                                >
                                    Gerar com IA
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setTab('upload')}
                                    className={`px-2.5 py-1 rounded-md font-semibold transition-colors cursor-pointer ${
                                        tab === 'upload'
                                            ? 'bg-purple-600 pf-keep-white text-white'
                                            : 'text-text-muted hover:text-text-main'
                                    }`}
                                >
                                    Dicas
                                </button>
                            </div>
                        </div>

                        <form onSubmit={handleGenerate} className="space-y-4">
                            <div className="space-y-1.5">
                                <label className="text-xs font-semibold text-text-muted">
                                    Selecione o produto vinculado (clique no banner abre o prato)
                                </label>
                                <select
                                    value={selectedProductId}
                                    onChange={(e) => setSelectedProductId(e.target.value)}
                                    className="w-full bg-surface-card border border-border-subtle rounded-xl px-3 py-2 text-xs text-text-main focus:border-purple-500 focus:ring-0"
                                >
                                    {products.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name} — R$ {Number(p.promotional_price || p.price).toFixed(2).replace('.', ',')}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            {selectedProduct && (
                                <div className="p-3 rounded-xl bg-surface-card border border-border-subtle flex items-center justify-between text-xs">
                                    <div>
                                        <p className="font-bold text-text-main">{selectedProduct.name}</p>
                                        <p className="text-text-muted text-[11px]">{selectedProduct.category}</p>
                                    </div>
                                    <span className="font-extrabold text-amber-500">
                                        R$ {Number(selectedProduct.promotional_price || selectedProduct.price).toFixed(2).replace('.', ',')}
                                    </span>
                                </div>
                            )}

                            <div className="space-y-1.5">
                                <label className="text-xs font-semibold text-text-muted">Tema visual do banner</label>
                                <input
                                    type="text"
                                    value={themePrompt}
                                    onChange={(e) => setThemePrompt(e.target.value)}
                                    placeholder="Ex: Restaurante japonês, luz quente ou Hamburgueria artesanal"
                                    className="w-full bg-surface-card border border-border-subtle rounded-xl px-3 py-2 text-xs text-text-main placeholder-text-muted focus:border-purple-500 focus:ring-0"
                                />
                            </div>

                            <button
                                type="submit"
                                disabled={isGenerating || !selectedProductId}
                                className="w-full bg-rose-500 hover:bg-rose-600 pf-keep-white text-white font-bold py-2.5 px-4 rounded-xl text-xs flex items-center justify-center gap-2 shadow-sm transition-all cursor-pointer disabled:opacity-50"
                            >
                                <span className="material-symbols-outlined text-[16px]">
                                    {isGenerating ? 'sync' : 'add'}
                                </span>
                                <span>{isGenerating ? 'Gerando banner gastronômico...' : '+ Gerar banner'}</span>
                            </button>
                        </form>
                    </div>

                    {/* Right Column: Top Active (3 max) + Library */}
                    <div className="lg:col-span-7 space-y-6">
                        <div className="space-y-3">
                            <div className="flex items-center justify-between">
                                <h2 className="text-sm font-bold text-text-main flex items-center gap-2">
                                    <span className="material-symbols-outlined text-[18px] text-purple-500">view_carousel</span>
                                    Ativos no Topo do Cardápio (máx. 3 — arraste para reordenar)
                                </h2>
                                <Link
                                    href="/menu"
                                    target="_blank"
                                    className="text-xs font-semibold text-purple-600 dark:text-purple-400 hover:underline flex items-center gap-1"
                                >
                                    <span>Ver cardápio ao vivo</span>
                                    <span className="material-symbols-outlined text-[14px]">open_in_new</span>
                                </Link>
                            </div>

                            {activeBanners.length === 0 ? (
                                <div className="p-6 rounded-2xl bg-surface border border-border-subtle text-center text-xs text-text-muted">
                                    Nenhum banner publicado no topo ainda. Gere um ao lado ou ative da biblioteca abaixo.
                                </div>
                            ) : (
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    {activeBanners.map(renderBannerCard)}
                                </div>
                            )}
                        </div>

                        {libraryBanners.length > 0 && (
                            <div className="space-y-3 pt-2 border-t border-border-subtle">
                                <h2 className="text-sm font-bold text-text-main flex items-center gap-2">
                                    <span className="material-symbols-outlined text-[18px] text-text-muted">collections_bookmark</span>
                                    Biblioteca de Banners ({libraryBanners.length})
                                </h2>
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    {libraryBanners.map(renderBannerCard)}
                                </div>
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}

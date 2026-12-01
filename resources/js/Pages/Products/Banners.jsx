import { useState } from 'react';
import { Head, router, Link } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';

export default function Banners({ banners = [], products = [] }) {
    const [selectedProductId, setSelectedProductId] = useState(products[0]?.id || '');
    const [themePrompt, setThemePrompt] = useState('Iluminação de estúdio gastronômica, contraste quente');
    const [isGenerating, setIsGenerating] = useState(false);
    const [tab, setTab] = useState('ai'); // 'ai' or 'upload'

    const selectedProduct = products.find((p) => p.id === selectedProductId) || products[0];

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

    const handleToggle = (banner, field = 'is_active') => {
        router.post(
            `/products/banners/${banner.id}/toggle`,
            { field },
            { preserveScroll: true }
        );
    };

    const handleDelete = (banner) => {
        if (!confirm('Deseja excluir este banner?')) return;
        router.delete(`/products/banners/${banner.id}`, { preserveScroll: true });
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
                {/* Header */}
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <div className="flex items-center gap-2">
                            <span className="w-2 h-2 rounded-full bg-purple-500" />
                            <span className="text-[11px] font-bold uppercase tracking-wider text-purple-400">
                                Editor de Cardápio
                            </span>
                        </div>
                        <h1 className="text-xl md:text-2xl font-black text-white tracking-tight flex items-center gap-2">
                            Banners no topo do cardápio
                        </h1>
                        <p className="text-xs text-text-muted mt-0.5">
                            A IA cria o banner a partir da foto do produto. Ele aparece no topo do cardápio, leva direto pro prato e ainda pode virar anúncio.
                        </p>
                    </div>

                    <div className="flex items-center gap-2">
                        <span className="px-3 py-1 rounded-full text-xs font-semibold bg-purple-500/10 text-purple-300 border border-purple-500/20">
                            Até 3 no cardápio ({banners.filter((b) => b.is_active).length}/3 ativos)
                        </span>
                    </div>
                </div>

                {/* 2-Column Grid: Generator Form on Left + Preview & Existing Banners on Right */}
                <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
                    {/* Left Form: Generator card */}
                    <div className="lg:col-span-5 bg-surface border border-border-subtle rounded-2xl p-5 shadow-xl space-y-4">
                        <div className="flex items-center justify-between border-b border-border-subtle pb-3">
                            <h2 className="text-sm font-bold text-white flex items-center gap-2">
                                <span className="material-symbols-outlined text-[18px] text-purple-400">auto_fix_high</span>
                                Criar Banner
                            </h2>
                            <div className="flex items-center gap-1 bg-surface-card p-0.5 rounded-lg border border-border-subtle text-[11px]">
                                <button
                                    type="button"
                                    onClick={() => setTab('ai')}
                                    className={`px-2.5 py-1 rounded-md font-semibold transition-colors cursor-pointer ${
                                        tab === 'ai'
                                            ? 'bg-purple-600 text-white'
                                            : 'text-text-muted hover:text-white'
                                    }`}
                                >
                                    Gerar com IA
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setTab('upload')}
                                    className={`px-2.5 py-1 rounded-md font-semibold transition-colors cursor-pointer ${
                                        tab === 'upload'
                                            ? 'bg-purple-600 text-white'
                                            : 'text-text-muted hover:text-white'
                                    }`}
                                >
                                    Usar imagem pronta
                                </button>
                            </div>
                        </div>

                        <form onSubmit={handleGenerate} className="space-y-4">
                            {/* Product Selector */}
                            <div className="space-y-1.5">
                                <label className="text-xs font-semibold text-text-muted">
                                    Selecione o produto que deseja promover
                                </label>
                                <select
                                    value={selectedProductId}
                                    onChange={(e) => setSelectedProductId(e.target.value)}
                                    className="w-full bg-surface-card border border-border-subtle rounded-xl px-3 py-2 text-xs text-white focus:border-purple-500 focus:ring-0"
                                >
                                    {products.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name} — R$ {Number(p.promotional_price || p.price).toFixed(2).replace('.', ',')}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            {/* Product mini preview tile */}
                            {selectedProduct && (
                                <div className="p-3 rounded-xl bg-surface-card border border-border-subtle flex items-center justify-between text-xs">
                                    <div>
                                        <p className="font-bold text-white">{selectedProduct.name}</p>
                                        <p className="text-text-muted text-[11px]">{selectedProduct.category}</p>
                                    </div>
                                    <span className="font-extrabold text-amber-400">
                                        R$ {Number(selectedProduct.promotional_price || selectedProduct.price).toFixed(2).replace('.', ',')}
                                    </span>
                                </div>
                            )}

                            {/* Theme prompt */}
                            <div className="space-y-1.5">
                                <label className="text-xs font-semibold text-text-muted">Tema visual do banner</label>
                                <input
                                    type="text"
                                    value={themePrompt}
                                    onChange={(e) => setThemePrompt(e.target.value)}
                                    placeholder="Ex: Restaurante japonês, luz quente ou Hamburgueria artesanal"
                                    className="w-full bg-surface-card border border-border-subtle rounded-xl px-3 py-2 text-xs text-white placeholder-text-muted focus:border-purple-500 focus:ring-0"
                                />
                            </div>

                            {/* Submit button */}
                            <button
                                type="submit"
                                disabled={isGenerating || !selectedProductId}
                                className="w-full bg-rose-500 hover:bg-rose-600 active:scale-98 text-white font-bold py-2.5 px-4 rounded-xl text-xs flex items-center justify-center gap-2 shadow-sm transition-all cursor-pointer disabled:opacity-50"
                            >
                                <span className="material-symbols-outlined text-[16px]">
                                    {isGenerating ? 'sync' : 'add'}
                                </span>
                                <span>{isGenerating ? 'Gerando banner gastronômico...' : '+ Gerar banner'}</span>
                            </button>
                        </form>
                    </div>

                    {/* Right Column: Existing Banners List */}
                    <div className="lg:col-span-7 space-y-4">
                        <div className="flex items-center justify-between">
                            <h2 className="text-sm font-bold text-white flex items-center gap-2">
                                <span className="material-symbols-outlined text-[18px] text-purple-400">view_carousel</span>
                                Banners Gerados
                            </h2>
                            <Link
                                href="/menu"
                                target="_blank"
                                className="text-xs font-semibold text-purple-400 hover:text-purple-300 flex items-center gap-1"
                            >
                                <span>Ver cardápio ao vivo</span>
                                <span className="material-symbols-outlined text-[14px]">open_in_new</span>
                            </Link>
                        </div>

                        {banners.length === 0 ? (
                            <div className="p-8 rounded-2xl bg-surface border border-border-subtle text-center space-y-3">
                                <div className="w-12 h-12 rounded-full bg-purple-500/10 text-purple-400 mx-auto flex items-center justify-center">
                                    <span className="material-symbols-outlined text-[24px]">collections</span>
                                </div>
                                <p className="text-sm font-bold text-white">Nenhum banner ativo no momento</p>
                                <p className="text-xs text-text-muted max-w-sm mx-auto">
                                    Escolha um produto ao lado e clique em "+ Gerar banner" para que a IA crie sua peça promocional automaticamente.
                                </p>
                            </div>
                        ) : (
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                {banners.map((banner) => (
                                    <div
                                        key={banner.id}
                                        className="bg-surface border border-border-subtle rounded-2xl overflow-hidden shadow-lg flex flex-col"
                                    >
                                        <div className="relative aspect-video bg-zinc-900 overflow-hidden">
                                            <img
                                                src={banner.image_url}
                                                alt={banner.title}
                                                className="w-full h-full object-cover"
                                            />
                                            {banner.price && (
                                                <span className="absolute top-2.5 right-2.5 px-2.5 py-1 rounded-lg bg-black/80 backdrop-blur-xs font-black text-xs text-amber-400 shadow-md">
                                                    R$ {Number(banner.price).toFixed(2).replace('.', ',')}
                                                </span>
                                            )}
                                        </div>

                                        <div className="p-3.5 space-y-3 flex-1 flex flex-col justify-between">
                                            <div>
                                                <h3 className="text-xs font-bold text-white truncate">{banner.title}</h3>
                                                <p className="text-[11px] text-text-muted line-clamp-1 mt-0.5">
                                                    {banner.subtitle || 'Banner promocional com IA'}
                                                </p>
                                            </div>

                                            <div className="flex items-center justify-between pt-2 border-t border-border-subtle">
                                                {/* No cardápio toggle */}
                                                <label className="flex items-center gap-2 cursor-pointer">
                                                    <input
                                                        type="checkbox"
                                                        checked={banner.is_active}
                                                        onChange={() => handleToggle(banner, 'is_active')}
                                                        className="rounded text-purple-600 focus:ring-0 w-3.5 h-3.5 bg-surface-card border-border-subtle"
                                                    />
                                                    <span className="text-[11px] font-semibold text-zinc-300">
                                                        No cardápio
                                                    </span>
                                                </label>

                                                {/* Virar anúncio button */}
                                                <div className="flex items-center gap-1.5">
                                                    <Link
                                                        href="/marketing?tab=traffic&sub=criar"
                                                        className="px-2.5 py-1 rounded-lg bg-purple-500/15 hover:bg-purple-500/25 text-purple-300 text-[10.5px] font-bold flex items-center gap-1 transition-colors"
                                                    >
                                                        <span className="material-symbols-outlined text-[13px]">campaign</span>
                                                        Virar anúncio
                                                    </Link>

                                                    <button
                                                        type="button"
                                                        onClick={() => handleDelete(banner)}
                                                        className="p-1 rounded-lg text-text-muted hover:text-red-400 hover:bg-red-500/10 transition-colors cursor-pointer"
                                                        title="Excluir banner"
                                                    >
                                                        <span className="material-symbols-outlined text-[15px]">delete</span>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}

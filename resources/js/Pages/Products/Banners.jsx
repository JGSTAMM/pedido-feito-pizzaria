import { useState, useEffect } from 'react';
import { Head, router, Link, usePage } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';

const STUDIO_PRESETS = [
    { slug: '', label: 'Automático (Foto do produto / IA / Estúdio)', thumb: null },
    { slug: 'pizza-salgada', label: 'Pizza Salgada Artesanal', thumb: '/images/banners/studio/pizza-salgada.webp' },
    { slug: 'pizza-doce', label: 'Pizza Doce Chocolate & Morango', thumb: '/images/banners/studio/pizza-doce.webp' },
    { slug: 'combo-bebida', label: 'Combo Pizza + Bebida Gelada', thumb: '/images/banners/studio/combo-bebida.webp' },
    { slug: 'burger-artesanal', label: 'Hambúrguer Artesanal + Fritas', thumb: '/images/banners/studio/burger-artesanal.webp' },
    { slug: 'porcao-lanche', label: 'Porção Crocante & Molho', thumb: '/images/banners/studio/porcao-lanche.webp' },
    { slug: 'prato-gourmet', label: 'Prato Gourmet / Massas', thumb: '/images/banners/studio/prato-gourmet.webp' },
];

export default function Banners({ banners = [], products = [] }) {
    const { flash } = usePage().props;
    const [selectedProductId, setSelectedProductId] = useState(products[0]?.id || '');
    const [themePrompt, setThemePrompt] = useState('Iluminação de estúdio gastronômica, contraste quente');
    const [badgeText, setBadgeText] = useState('');
    const [customSubtitle, setCustomSubtitle] = useState('');
    const [studioPreset, setStudioPreset] = useState('');
    const [customFile, setCustomFile] = useState(null);
    const [customPreviewUrl, setCustomPreviewUrl] = useState(null);
    const [isGenerating, setIsGenerating] = useState(false);
    const [regeneratingId, setRegeneratingId] = useState(null);
    const [tab, setTab] = useState('ai'); // 'ai' | 'upload'
    const [draggedBannerId, setDraggedBannerId] = useState(null);

    const selectedProduct = products.find((p) => p.id === selectedProductId) || products[0];
    const activeBanners = banners.filter((b) => b.is_active);
    const libraryBanners = banners.filter((b) => !b.is_active);

    useEffect(() => {
        if (!customFile) {
            setCustomPreviewUrl(null);
            return undefined;
        }
        const objUrl = URL.createObjectURL(customFile);
        setCustomPreviewUrl(objUrl);
        return () => URL.revokeObjectURL(objUrl);
    }, [customFile]);

    const handleGenerate = (e) => {
        e.preventDefault();
        if (!selectedProductId || isGenerating) return;

        setIsGenerating(true);
        const payload = {
            product_id: selectedProductId,
            theme: themePrompt,
            badge_text: badgeText.trim() || undefined,
            subtitle: customSubtitle.trim() || undefined,
            studio_preset: tab === 'ai' ? (studioPreset || undefined) : undefined,
            image: tab === 'upload' && customFile ? customFile : undefined,
        };

        router.post('/products/banners/generate', payload, {
            forceFormData: tab === 'upload' && Boolean(customFile),
            preserveScroll: true,
            onSuccess: () => {
                setCustomFile(null);
                setBadgeText('');
                setCustomSubtitle('');
            },
            onFinish: () => setIsGenerating(false),
        });
    };

    const handleRegenerate = (banner) => {
        if (regeneratingId) return;
        setRegeneratingId(banner.id);
        router.post(
            `/products/banners/${banner.id}/regenerate`,
            { theme: banner.theme_prompt || themePrompt },
            {
                preserveScroll: true,
                onFinish: () => setRegeneratingId(null),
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

    const previewImageSrc = tab === 'upload' && customPreviewUrl
        ? customPreviewUrl
        : studioPreset
            ? `/images/banners/studio/${studioPreset}.webp`
            : selectedProduct?.image
                ? (String(selectedProduct.image).startsWith('/') || String(selectedProduct.image).startsWith('http')
                    ? selectedProduct.image
                    : `/storage/${selectedProduct.image}`)
                : '/images/banners/studio/pizza-salgada.webp';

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
                <div className="relative aspect-[16/8] bg-zinc-950 overflow-hidden cursor-grab active:cursor-grabbing">
                    <img
                        src={banner.image_url}
                        alt={banner.title}
                        className="w-full h-full object-cover object-right"
                    />
                    <div className="absolute inset-0 bg-gradient-to-r from-black/85 via-black/45 to-transparent" />
                    <div className="absolute inset-0 bg-gradient-to-t from-black/75 via-transparent to-transparent" />

                    <span className="absolute top-2 left-2 px-2 py-0.5 rounded bg-black/70 text-[10px] font-bold text-white inline-flex items-center gap-1">
                        <span className="material-symbols-outlined text-[12px]">drag_indicator</span>
                        Arraste
                    </span>

                    <div className="absolute inset-x-3 bottom-2.5 flex items-end justify-between gap-2">
                        <div className="min-w-0 max-w-[70%]">
                            <span className="inline-block px-2 py-0.5 rounded-full bg-amber-400 text-zinc-950 text-[9px] font-black uppercase tracking-wider">
                                {banner.badge_text || 'Destaque'}
                            </span>
                            <p className="text-xs font-black text-white leading-tight line-clamp-2 mt-1 drop-shadow">
                                {banner.title}
                            </p>
                        </div>
                        {banner.price && (
                            <span className="px-2 py-1 rounded-lg bg-black/75 backdrop-blur-xs font-black text-[11px] text-amber-300 border border-amber-400/35 shrink-0">
                                R$ {Number(banner.price).toFixed(2).replace('.', ',')}
                            </span>
                        )}
                    </div>
                </div>

                <div className="p-3.5 space-y-2.5 flex-1 flex flex-col justify-between">
                    <div>
                        <h3 className="text-xs font-bold text-text-main truncate">{banner.title}</h3>
                        <p className="text-[11px] text-text-muted line-clamp-1 mt-0.5">
                            {banner.subtitle || 'Banner gastronômico HD'}
                        </p>
                        {linkedProduct && (
                            <div className="flex items-center gap-1.5 flex-wrap mt-1.5">
                                <span className="px-2 py-0.5 rounded bg-purple-500/10 text-purple-600 dark:text-purple-400 text-[10px] font-semibold">
                                    Segue produto: {linkedProduct.name}
                                </span>
                                {hasSchedule && (
                                    <span className="px-1.5 py-0.5 rounded bg-amber-500/10 text-amber-700 dark:text-amber-400 text-[9.5px] font-bold">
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
                                onClick={() => handleRegenerate(banner)}
                                disabled={regeneratingId === banner.id}
                                className="px-2 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-[10.5px] font-bold flex items-center gap-1 cursor-pointer disabled:opacity-50"
                                title="Substituir por fotografia gastronômica HD sem texto pixelado"
                            >
                                <span className="material-symbols-outlined text-[13px]">auto_awesome</span>
                                {regeneratingId === banner.id ? 'Atualizando...' : 'Foto HD'}
                            </button>

                            <Link
                                href="/marketing?tab=traffic&sub=criar"
                                className="px-2 py-1 rounded-lg bg-purple-500/15 hover:bg-purple-500/25 text-purple-600 dark:text-purple-300 text-[10.5px] font-bold flex items-center gap-1 transition-colors"
                            >
                                <span className="material-symbols-outlined text-[13px]">campaign</span>
                                Anúncio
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
                    content="Gere banners gastronômicos HD para o topo do seu cardápio digital ou envie sua própria foto e transforme em anúncios automáticos."
                />
            </Head>

            <div className="p-4 md:p-6 max-w-7xl mx-auto space-y-6">
                {flash?.success && (
                    <div className="p-3.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-300 dark:border-emerald-700/60 text-emerald-900 dark:text-emerald-200 text-xs font-semibold flex items-center gap-2">
                        <span className="material-symbols-outlined text-[18px]">check_circle</span>
                        <span>{flash.success}</span>
                    </div>
                )}
                {flash?.error && (
                    <div className="p-3.5 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-300 dark:border-red-700/60 text-red-900 dark:text-red-200 text-xs font-semibold flex items-center gap-2">
                        <span className="material-symbols-outlined text-[18px]">error</span>
                        <span>{flash.error}</span>
                    </div>
                )}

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
                            Fotografia gastronômica HD com texto nítido no cardápio — ao clicar, o cliente vai direto pro produto.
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
                                Criar Banner HD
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
                                    Estúdio / IA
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
                                    Enviar minha foto
                                </button>
                            </div>
                        </div>

                        {/* Live Preview */}
                        {selectedProduct && (
                            <div className="relative rounded-xl overflow-hidden aspect-[16/8] bg-zinc-950 border border-border-subtle">
                                <img
                                    src={previewImageSrc}
                                    alt="Pré-visualização do banner"
                                    className="w-full h-full object-cover object-right"
                                />
                                <div className="absolute inset-0 bg-gradient-to-r from-black/90 via-black/50 to-transparent" />
                                <div className="absolute inset-0 p-3.5 flex flex-col justify-between">
                                    <div className="max-w-[70%] space-y-1">
                                        <span className="inline-block px-2 py-0.5 rounded-full bg-amber-400 text-zinc-950 text-[9px] font-black uppercase tracking-wider">
                                            {badgeText.trim() || 'OFERTA DO DIA'}
                                        </span>
                                        <p className="text-xs sm:text-sm font-black text-white leading-tight line-clamp-2 drop-shadow">
                                            {selectedProduct.name}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <span className="px-2.5 py-1 rounded-lg bg-black/75 text-amber-300 border border-amber-400/35 text-xs font-black">
                                            R$ {Number(selectedProduct.promotional_price || selectedProduct.price).toFixed(2).replace('.', ',')}
                                        </span>
                                        <span className="px-2.5 py-1 rounded-lg bg-amber-400 text-zinc-950 text-[10px] font-black">
                                            Pedir agora →
                                        </span>
                                    </div>
                                </div>
                            </div>
                        )}

                        <form onSubmit={handleGenerate} className="space-y-3.5">
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-text-muted">
                                    Produto vinculado (clique no banner abre o prato)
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

                            {tab === 'ai' ? (
                                <div className="space-y-2">
                                    <label className="text-xs font-semibold text-text-muted block">
                                        Escolha a fotografia de estúdio (ou deixe Automático)
                                    </label>
                                    <div className="grid grid-cols-3 gap-2">
                                        {STUDIO_PRESETS.map((preset) => (
                                            <button
                                                key={preset.slug || 'auto'}
                                                type="button"
                                                onClick={() => setStudioPreset(preset.slug)}
                                                className={`rounded-xl border overflow-hidden text-left transition-all cursor-pointer ${
                                                    studioPreset === preset.slug
                                                        ? 'border-purple-500 ring-2 ring-purple-500/30'
                                                        : 'border-border-subtle hover:border-purple-500/40'
                                                }`}
                                            >
                                                {preset.thumb ? (
                                                    <img
                                                        src={preset.thumb}
                                                        alt={preset.label}
                                                        className="w-full h-12 object-cover"
                                                    />
                                                ) : (
                                                    <div className="w-full h-12 bg-purple-500/10 flex items-center justify-center text-purple-600 dark:text-purple-400">
                                                        <span className="material-symbols-outlined text-[20px]">auto_awesome</span>
                                                    </div>
                                                )}
                                                <span className="block px-1.5 py-1 text-[10px] font-bold text-text-main truncate bg-surface-card">
                                                    {preset.slug === '' ? 'Automático' : preset.label.split(' ')[0] + ' ' + (preset.label.split(' ')[1] || '')}
                                                </span>
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            ) : (
                                <div className="space-y-1.5">
                                    <label className="text-xs font-semibold text-text-muted block">
                                        Foto real do seu prato (JPG, PNG ou WebP até 5 MB)
                                    </label>
                                    <input
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        onChange={(e) => setCustomFile(e.target.files?.[0] || null)}
                                        className="w-full text-xs text-text-main file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-purple-600 file:text-white file:text-xs file:font-bold file:cursor-pointer bg-surface-card border border-border-subtle rounded-xl p-1.5"
                                    />
                                </div>
                            )}

                            <div className="grid grid-cols-2 gap-2.5">
                                <div className="space-y-1">
                                    <label className="text-xs font-semibold text-text-muted">Selo (opcional)</label>
                                    <input
                                        type="text"
                                        value={badgeText}
                                        onChange={(e) => setBadgeText(e.target.value)}
                                        maxLength={30}
                                        placeholder="Ex: OFERTA DO DIA"
                                        className="w-full bg-surface-card border border-border-subtle rounded-xl px-3 py-2 text-xs text-text-main"
                                    />
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-semibold text-text-muted">Estilo / Luz</label>
                                    <input
                                        type="text"
                                        value={themePrompt}
                                        onChange={(e) => setThemePrompt(e.target.value)}
                                        placeholder="Luz quente de estúdio"
                                        className="w-full bg-surface-card border border-border-subtle rounded-xl px-3 py-2 text-xs text-text-main"
                                    />
                                </div>
                            </div>

                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-text-muted">Frase curta (opcional)</label>
                                <input
                                    type="text"
                                    value={customSubtitle}
                                    onChange={(e) => setCustomSubtitle(e.target.value)}
                                    maxLength={120}
                                    placeholder="Ex: Massa artesanal assada em forno de pedra, entregue quentinha!"
                                    className="w-full bg-surface-card border border-border-subtle rounded-xl px-3 py-2 text-xs text-text-main"
                                />
                            </div>

                            <button
                                type="submit"
                                disabled={isGenerating || !selectedProductId || (tab === 'upload' && !customFile)}
                                className="w-full bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white font-bold py-2.5 px-4 rounded-xl text-xs flex items-center justify-center gap-2 shadow-sm transition-all cursor-pointer disabled:opacity-50"
                            >
                                <span className="material-symbols-outlined text-[16px]">
                                    {isGenerating ? 'sync' : 'add_photo_alternate'}
                                </span>
                                <span>
                                    {isGenerating
                                        ? 'Criando banner HD...'
                                        : tab === 'upload'
                                            ? 'Publicar banner com minha foto'
                                            : '+ Criar banner gastronômico HD'}
                                </span>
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
                                    Nenhum banner publicado no topo ainda. Crie um ao lado ou ative da biblioteca abaixo.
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

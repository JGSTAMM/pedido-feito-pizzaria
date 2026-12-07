import { useState } from 'react';
import { router } from '@inertiajs/react';

const SELECTION_TYPE_LABELS = {
    single: 'Opção única',
    multiple: 'Opção múltipla',
    summable: 'Opção somável (- / +)',
};

const EMPTY_OPTION = () => ({
    name: '',
    description: '',
    price: 0,
    pdv_code: '',
    max_qty_per_option: '',
    is_active: true,
});

export default function TabComplementos({ complementGroups = [], products = [] }) {
    const [editingGroupId, setEditingGroupId] = useState(null);
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [saving, setSaving] = useState(false);
    const [productFilter, setProductFilter] = useState('');

    const [form, setForm] = useState({
        title: '',
        selection_type: 'single',
        min_qty: 0,
        max_qty: 1,
        status: 'active',
        options: [EMPTY_OPTION()],
        product_ids: [],
    });

    const openNew = () => {
        setEditingGroupId(null);
        setProductFilter('');
        setForm({
            title: '',
            selection_type: 'multiple',
            min_qty: 0,
            max_qty: 3,
            status: 'active',
            options: [EMPTY_OPTION()],
            product_ids: [],
        });
        setIsModalOpen(true);
    };

    const openEdit = (group) => {
        setEditingGroupId(group.id);
        setProductFilter('');
        setForm({
            title: group.title || '',
            selection_type: group.selection_type || 'single',
            min_qty: Number(group.min_qty ?? 0),
            max_qty: Number(group.max_qty ?? 1),
            status: group.status || 'active',
            options: Array.isArray(group.options) && group.options.length > 0
                ? group.options.map((o) => ({
                    id: o.id,
                    name: o.name || '',
                    description: o.description || '',
                    price: Number(o.price ?? 0),
                    pdv_code: o.pdv_code || '',
                    max_qty_per_option: o.max_qty_per_option ?? '',
                    is_active: o.is_active !== false,
                }))
                : [EMPTY_OPTION()],
            product_ids: Array.isArray(group.products) ? group.products.map((p) => p.id) : [],
        });
        setIsModalOpen(true);
    };

    const updateOption = (idx, field, val) => {
        setForm((prev) => ({
            ...prev,
            options: prev.options.map((o, i) => (i === idx ? { ...o, [field]: val } : o)),
        }));
    };

    const addOption = () => {
        setForm((prev) => ({ ...prev, options: [...prev.options, EMPTY_OPTION()] }));
    };

    const removeOption = (idx) => {
        setForm((prev) => ({
            ...prev,
            options: prev.options.filter((_, i) => i !== idx),
        }));
    };

    const toggleProductLink = (productId) => {
        setForm((prev) => {
            const exists = prev.product_ids.includes(productId);
            return {
                ...prev,
                product_ids: exists
                    ? prev.product_ids.filter((id) => id !== productId)
                    : [...prev.product_ids, productId],
            };
        });
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        if (saving) return;
        setSaving(true);

        const payload = {
            ...form,
            options: form.options
                .filter((o) => o.name && o.name.trim() !== '')
                .map((o) => ({
                    ...o,
                    price: Number(o.price || 0),
                    max_qty_per_option: o.max_qty_per_option !== '' ? Number(o.max_qty_per_option) : null,
                })),
        };

        const url = editingGroupId
            ? `/products/complement-groups/${editingGroupId}`
            : '/products/complement-groups';

        router.post(
            url,
            editingGroupId ? { _method: 'PUT', ...payload } : payload,
            {
                preserveScroll: true,
                onSuccess: () => setIsModalOpen(false),
                onFinish: () => setSaving(false),
            }
        );
    };

    const handleToggleStatus = (group) => {
        router.patch(
            `/products/complement-groups/${group.id}/status`,
            {},
            { preserveScroll: true }
        );
    };

    const handleDelete = (group) => {
        if (!confirm(`Excluir o grupo '${group.title}'?`)) return;
        router.delete(`/products/complement-groups/${group.id}`, { preserveScroll: true });
    };

    const filteredProducts = products.filter((p) =>
        !productFilter.trim()
        || String(p.name || '').toLowerCase().includes(productFilter.toLowerCase())
    );

    return (
        <div className="space-y-4">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-surface border border-border-subtle rounded-xl p-4">
                <div>
                    <h3 className="text-sm font-black text-text-main flex items-center gap-2">
                        <span className="material-symbols-outlined text-[18px] text-purple-600">tune</span>
                        Grupos de Complementos Reutilizáveis
                    </h3>
                    <p className="text-xs text-text-muted mt-0.5">
                        Crie grupos de adicionais, acompanhamentos, caldas ou ponto da carne (Única, Múltipla ou Somável -/+) e vincule a quantos produtos quiser.
                    </p>
                </div>
                <button
                    type="button"
                    onClick={openNew}
                    className="h-9 px-3.5 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer shrink-0"
                >
                    <span className="material-symbols-outlined text-[16px]">add</span>
                    + Novo Grupo de Complementos
                </button>
            </div>

            {complementGroups.length === 0 ? (
                <div className="bg-surface border border-dashed border-border-subtle rounded-xl p-10 text-center space-y-2">
                    <span className="material-symbols-outlined text-3xl text-text-muted">playlist_add</span>
                    <p className="text-sm font-bold text-text-main">Nenhum grupo de complementos criado ainda</p>
                    <p className="text-xs text-text-muted max-w-md mx-auto">
                        Ideal para açaí, hambúrgueres, combos e porções: configure uma vez e reutilize em vários produtos sem digitar novamente.
                    </p>
                </div>
            ) : (
                <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                    {complementGroups.map((group) => (
                        <div key={group.id} className="bg-surface border border-border-subtle rounded-xl p-4 flex flex-col justify-between gap-3">
                            <div className="space-y-2">
                                <div className="flex items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <h4 className="text-sm font-black text-text-main truncate">{group.title}</h4>
                                        <div className="flex items-center gap-1.5 flex-wrap mt-1">
                                            <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-purple-500/15 text-purple-600 dark:text-purple-400">
                                                {SELECTION_TYPE_LABELS[group.selection_type] || group.selection_type}
                                            </span>
                                            <span className="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-surface-card border border-border-subtle text-text-muted">
                                                {group.min_qty > 0 ? `Obrigatório (${group.min_qty}..${group.max_qty})` : `Opcional (até ${group.max_qty})`}
                                            </span>
                                        </div>
                                    </div>

                                    <button
                                        type="button"
                                        onClick={() => handleToggleStatus(group)}
                                        className={`px-2 py-0.5 rounded-full text-[10px] font-bold cursor-pointer ${
                                            group.status === 'active'
                                                ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                                : 'bg-amber-500/15 text-amber-600 dark:text-amber-400'
                                        }`}
                                    >
                                        {group.status === 'active' ? 'Ativo' : 'Pausado'}
                                    </button>
                                </div>

                                <div className="space-y-1 max-h-28 overflow-y-auto pr-1">
                                    {(group.options || []).map((opt) => (
                                        <div key={opt.id} className="flex items-center justify-between text-xs py-1 border-b border-border-subtle/50 last:border-0">
                                            <span className="text-text-main truncate">{opt.name}</span>
                                            <span className="font-mono font-bold text-emerald-600 dark:text-emerald-400 shrink-0">
                                                {Number(opt.price) > 0 ? `+ R$ ${Number(opt.price).toFixed(2).replace('.', ',')}` : 'Grátis'}
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            </div>

                            <div className="pt-2 border-t border-border-subtle flex items-center justify-between gap-2 text-[11px]">
                                <span className="text-text-muted font-medium">
                                    Vinculado a <strong className="text-text-main">{group.products?.length || 0}</strong> produto(s)
                                </span>
                                <div className="flex items-center gap-1">
                                    <button
                                        type="button"
                                        onClick={() => openEdit(group)}
                                        className="h-7 px-2.5 rounded-lg bg-surface-card hover:bg-surface-hover border border-border-subtle text-text-main font-semibold cursor-pointer"
                                    >
                                        Editar
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => handleDelete(group)}
                                        className="h-7 px-2 rounded-lg text-text-muted hover:text-red-500 hover:bg-red-500/10 cursor-pointer"
                                        title="Excluir"
                                    >
                                        <span className="material-symbols-outlined text-[15px]">delete</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    ))}
                </div>
            )}

            {/* Modal Criar/Editar Grupo */}
            {isModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs" onClick={() => setIsModalOpen(false)}>
                    <div
                        className="bg-surface w-full max-w-3xl rounded-2xl border border-border-subtle shadow-2xl flex flex-col max-h-[92vh] overflow-hidden"
                        onClick={(e) => e.stopPropagation()}
                    >
                        <div className="px-5 py-3.5 border-b border-border-subtle flex items-center justify-between">
                            <h3 className="text-sm font-black text-text-main">
                                {editingGroupId ? 'Editar Grupo de Complementos' : 'Novo Grupo de Complementos'}
                            </h3>
                            <button type="button" onClick={() => setIsModalOpen(false)} className="text-text-muted hover:text-text-main cursor-pointer">
                                <span className="material-symbols-outlined text-[18px]">close</span>
                            </button>
                        </div>

                        <form onSubmit={handleSubmit} className="p-5 overflow-y-auto space-y-4">
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label className="block text-[11px] font-bold uppercase text-text-muted mb-1">Nome do Grupo</label>
                                    <input
                                        type="text"
                                        required
                                        value={form.title}
                                        onChange={(e) => setForm({ ...form, title: e.target.value })}
                                        placeholder="Ex: Escolha seus adicionais"
                                        className="w-full h-9 px-3 rounded-lg bg-surface-card border border-border-subtle text-xs text-text-main"
                                    />
                                </div>
                                <div>
                                    <label className="block text-[11px] font-bold uppercase text-text-muted mb-1">Modo de Seleção</label>
                                    <select
                                        value={form.selection_type}
                                        onChange={(e) => {
                                            const type = e.target.value;
                                            setForm((prev) => ({
                                                ...prev,
                                                selection_type: type,
                                                max_qty: type === 'single' ? 1 : Math.max(2, prev.max_qty),
                                            }));
                                        }}
                                        className="w-full h-9 px-3 rounded-lg bg-surface-card border border-border-subtle text-xs text-text-main"
                                    >
                                        <option value="single">Opção única (ex: ponto da carne)</option>
                                        <option value="multiple">Opção múltipla (marcar várias)</option>
                                        <option value="summable">Opção somável (- / + repetir item)</option>
                                    </select>
                                </div>
                            </div>

                            <div className="grid grid-cols-3 gap-3">
                                <div>
                                    <label className="block text-[11px] font-bold uppercase text-text-muted mb-1">Mínimo (0 = opcional)</label>
                                    <input
                                        type="number"
                                        min={0}
                                        max={50}
                                        value={form.min_qty}
                                        onChange={(e) => setForm({ ...form, min_qty: Number(e.target.value) })}
                                        className="w-full h-9 px-3 rounded-lg bg-surface-card border border-border-subtle text-xs text-text-main"
                                    />
                                </div>
                                <div>
                                    <label className="block text-[11px] font-bold uppercase text-text-muted mb-1">Máximo</label>
                                    <input
                                        type="number"
                                        min={1}
                                        max={99}
                                        disabled={form.selection_type === 'single'}
                                        value={form.selection_type === 'single' ? 1 : form.max_qty}
                                        onChange={(e) => setForm({ ...form, max_qty: Number(e.target.value) })}
                                        className="w-full h-9 px-3 rounded-lg bg-surface-card border border-border-subtle text-xs text-text-main disabled:opacity-50"
                                    />
                                </div>
                                <div>
                                    <label className="block text-[11px] font-bold uppercase text-text-muted mb-1">Status</label>
                                    <select
                                        value={form.status}
                                        onChange={(e) => setForm({ ...form, status: e.target.value })}
                                        className="w-full h-9 px-3 rounded-lg bg-surface-card border border-border-subtle text-xs text-text-main"
                                    >
                                        <option value="active">Ativo</option>
                                        <option value="inactive">Pausado</option>
                                        <option value="out_of_stock">Em falta</option>
                                    </select>
                                </div>
                            </div>

                            {/* Opções */}
                            <div className="space-y-2 border-t border-border-subtle pt-3">
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-black uppercase text-text-main">Opções do Grupo</span>
                                    <button
                                        type="button"
                                        onClick={addOption}
                                        className="h-7 px-2.5 rounded-lg bg-purple-500/10 text-purple-600 dark:text-purple-400 text-xs font-bold cursor-pointer"
                                    >
                                        + Adicionar opção
                                    </button>
                                </div>

                                <div className="space-y-2 max-h-56 overflow-y-auto pr-1">
                                    {form.options.map((opt, idx) => (
                                        <div key={idx} className="p-2.5 rounded-xl bg-surface-card border border-border-subtle grid grid-cols-12 gap-2 items-center">
                                            <input
                                                type="text"
                                                required
                                                placeholder="Nome da opção"
                                                value={opt.name}
                                                onChange={(e) => updateOption(idx, 'name', e.target.value)}
                                                className="col-span-12 sm:col-span-4 h-8 px-2.5 rounded-lg bg-surface border border-border-subtle text-xs text-text-main"
                                            />
                                            <input
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                placeholder="Preço R$"
                                                value={opt.price}
                                                onChange={(e) => updateOption(idx, 'price', e.target.value)}
                                                className="col-span-4 sm:col-span-2 h-8 px-2 rounded-lg bg-surface border border-border-subtle text-xs text-text-main font-mono"
                                            />
                                            <input
                                                type="text"
                                                placeholder="Cód. PDV"
                                                value={opt.pdv_code}
                                                onChange={(e) => updateOption(idx, 'pdv_code', e.target.value)}
                                                className="col-span-4 sm:col-span-2 h-8 px-2 rounded-lg bg-surface border border-border-subtle text-xs text-text-main"
                                            />
                                            <input
                                                type="number"
                                                min="1"
                                                placeholder="Máx un."
                                                title="Limite máximo por opção (somável)"
                                                value={opt.max_qty_per_option}
                                                onChange={(e) => updateOption(idx, 'max_qty_per_option', e.target.value)}
                                                className="col-span-3 sm:col-span-2 h-8 px-2 rounded-lg bg-surface border border-border-subtle text-xs text-text-main"
                                            />
                                            <div className="col-span-1 sm:col-span-2 flex items-center justify-end gap-1">
                                                <button
                                                    type="button"
                                                    onClick={() => updateOption(idx, 'is_active', !opt.is_active)}
                                                    className={`px-2 py-1 rounded text-[10px] font-bold cursor-pointer ${
                                                        opt.is_active
                                                            ? 'bg-emerald-500/15 text-emerald-600'
                                                            : 'bg-slate-500/15 text-text-muted'
                                                    }`}
                                                >
                                                    {opt.is_active ? 'Ativo' : 'Off'}
                                                </button>
                                                {form.options.length > 1 && (
                                                    <button
                                                        type="button"
                                                        onClick={() => removeOption(idx)}
                                                        className="text-text-muted hover:text-red-500 p-1 cursor-pointer"
                                                    >
                                                        <span className="material-symbols-outlined text-[15px]">delete</span>
                                                    </button>
                                                )}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </div>

                            {/* Vincular a produtos */}
                            <div className="space-y-2 border-t border-border-subtle pt-3">
                                <div className="flex items-center justify-between gap-2">
                                    <span className="text-xs font-black uppercase text-text-main">
                                        Vincular a Produtos ({form.product_ids.length} selecionado(s))
                                    </span>
                                    <input
                                        type="text"
                                        placeholder="Filtrar produtos..."
                                        value={productFilter}
                                        onChange={(e) => setProductFilter(e.target.value)}
                                        className="h-7 px-2.5 rounded-lg bg-surface-card border border-border-subtle text-xs text-text-main w-44"
                                    />
                                </div>

                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-1.5 max-h-36 overflow-y-auto p-2 rounded-xl bg-surface-card border border-border-subtle">
                                    {filteredProducts.map((p) => {
                                        const checked = form.product_ids.includes(p.id);
                                        return (
                                            <label key={p.id} className="flex items-center gap-2 text-xs text-text-main cursor-pointer py-1 px-1.5 rounded hover:bg-surface">
                                                <input
                                                    type="checkbox"
                                                    checked={checked}
                                                    onChange={() => toggleProductLink(p.id)}
                                                    className="rounded text-purple-600 focus:ring-purple-500"
                                                />
                                                <span className="truncate">{p.name}</span>
                                            </label>
                                        );
                                    })}
                                </div>
                            </div>

                            <div className="flex justify-end gap-2 pt-3 border-t border-border-subtle">
                                <button
                                    type="button"
                                    onClick={() => setIsModalOpen(false)}
                                    className="h-9 px-3 rounded-lg text-xs font-semibold text-text-muted hover:text-text-main cursor-pointer"
                                >
                                    Cancelar
                                </button>
                                <button
                                    type="submit"
                                    disabled={saving}
                                    className="h-9 px-4 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                                >
                                    {saving ? 'Salvando...' : 'Salvar Grupo'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </div>
    );
}

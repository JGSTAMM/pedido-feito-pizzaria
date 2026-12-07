import { useState } from 'react';
import axios from 'axios';
import { router } from '@inertiajs/react';

const formatBRL = (v, decimals = 2) =>
    `R$ ${Number(v || 0)
        .toFixed(decimals)
        .replace('.', ',')}`;

const effectiveUnitCost = (ing) => {
    const raw = Number(ing.unit_cost ?? ((ing.unit_cost_cents || 0) / 100));
    const loss = Math.max(0, Math.min(95, Number(ing.prep_loss_percent || 0)));
    return raw / ((100 - loss) / 100);
};

export default function TabInsumos({ ingredients = [], nfeImports = [], cmvSummary = {} }) {
    const [search, setSearch] = useState('');
    const [kindFilter, setKindFilter] = useState('all'); // all | purchased | prepared
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingId, setEditingId] = useState(null);
    const [saving, setSaving] = useState(false);

    const [form, setForm] = useState({
        name: '',
        kind: 'purchased',
        unit: 'kg',
        unit_cost: 0,
        prep_loss_percent: 0,
        yield_quantity: 1,
        yield_unit: 'kg',
        sub_recipes: [],
    });

    // NF-e XML Import Modal state
    const [isNfeOpen, setIsNfeOpen] = useState(false);
    const [nfeXmlText, setNfeXmlText] = useState('');
    const [nfePreview, setNfePreview] = useState(null);
    const [nfeLoading, setNfeLoading] = useState(false);
    const [nfeError, setNfeError] = useState('');

    const purchasedIngredients = ingredients.filter((i) => i.kind === 'purchased' && i.id !== editingId);

    const openNew = () => {
        setEditingId(null);
        setForm({
            name: '',
            kind: 'purchased',
            unit: 'kg',
            unit_cost: 0,
            prep_loss_percent: 0,
            yield_quantity: 1,
            yield_unit: 'kg',
            sub_recipes: [],
        });
        setIsModalOpen(true);
    };

    const openEdit = (ing) => {
        setEditingId(ing.id);
        setForm({
            name: ing.name || '',
            kind: ing.kind || 'purchased',
            unit: ing.unit || 'kg',
            unit_cost: Number(ing.unit_cost ?? ((ing.unit_cost_cents || 0) / 100)),
            prep_loss_percent: Number(ing.prep_loss_percent || 0),
            yield_quantity: Number(ing.yield_quantity || 1),
            yield_unit: ing.yield_unit || ing.unit || 'kg',
            sub_recipes: Array.isArray(ing.sub_recipes)
                ? ing.sub_recipes.map((sr) => ({
                    child_ingredient_id: sr.child_ingredient_id,
                    quantity: Number(sr.quantity || 0),
                    unit: sr.unit || 'kg',
                }))
                : [],
        });
        setIsModalOpen(true);
    };

    const addSubRecipe = () => {
        const firstChild = purchasedIngredients[0];
        if (!firstChild) return;
        setForm((prev) => ({
            ...prev,
            sub_recipes: [
                ...prev.sub_recipes,
                { child_ingredient_id: firstChild.id, quantity: 0.1, unit: firstChild.unit || 'kg' },
            ],
        }));
    };

    const updateSubRecipe = (idx, field, val) => {
        setForm((prev) => ({
            ...prev,
            sub_recipes: prev.sub_recipes.map((sr, i) => (i === idx ? { ...sr, [field]: val } : sr)),
        }));
    };

    const removeSubRecipe = (idx) => {
        setForm((prev) => ({
            ...prev,
            sub_recipes: prev.sub_recipes.filter((_, i) => i !== idx),
        }));
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        if (saving) return;
        setSaving(true);

        const url = editingId ? `/products/ingredients/${editingId}` : '/products/ingredients';
        router.post(
            url,
            editingId ? { _method: 'PUT', ...form } : form,
            {
                preserveScroll: true,
                onSuccess: () => setIsModalOpen(false),
                onFinish: () => setSaving(false),
            }
        );
    };

    const handleDelete = (ing) => {
        if (!confirm(`Excluir o insumo '${ing.name}'?`)) return;
        router.delete(`/products/ingredients/${ing.id}`, { preserveScroll: true });
    };

    const handleNfeFile = async (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        setNfeError('');
        setNfeLoading(true);
        try {
            const fd = new FormData();
            fd.append('xml_file', file);
            const res = await axios.post('/products/nfe/preview', fd);
            setNfePreview(res.data?.preview || null);
        } catch (err) {
            setNfeError(err.response?.data?.error || 'Falha ao ler arquivo XML da NF-e.');
        } finally {
            setNfeLoading(false);
        }
    };

    const handleNfeTextPreview = async () => {
        if (!nfeXmlText.trim()) return;
        setNfeError('');
        setNfeLoading(true);
        try {
            const res = await axios.post('/products/nfe/preview', { xml_content: nfeXmlText });
            setNfePreview(res.data?.preview || null);
        } catch (err) {
            setNfeError(err.response?.data?.error || 'XML inválido.');
        } finally {
            setNfeLoading(false);
        }
    };

    const updateNfeRow = (idx, field, val) => {
        setNfePreview((prev) => {
            if (!prev) return prev;
            return {
                ...prev,
                items: prev.items.map((row, i) => (i === idx ? { ...row, [field]: val } : row)),
            };
        });
    };

    const handleApplyNfe = async () => {
        if (!nfePreview || nfeLoading) return;
        setNfeLoading(true);
        setNfeError('');
        try {
            await axios.post('/products/nfe/apply', {
                access_key: nfePreview.access_key,
                supplier_name: nfePreview.supplier_name,
                issued_at: nfePreview.issued_at,
                total_amount: nfePreview.total_amount,
                mappings: nfePreview.items,
            });
            setIsNfeOpen(false);
            setNfePreview(null);
            setNfeXmlText('');
            router.reload({ preserveScroll: true });
        } catch (err) {
            setNfeError(err.response?.data?.error || 'Erro ao aplicar NF-e.');
        } finally {
            setNfeLoading(false);
        }
    };

    const filtered = ingredients.filter((ing) => {
        if (kindFilter !== 'all' && ing.kind !== kindFilter) return false;
        if (search.trim() && !String(ing.name || '').toLowerCase().includes(search.toLowerCase())) return false;
        return true;
    });

    return (
        <div className="space-y-4">
            {/* Summary strip */}
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <div className="bg-surface border border-border-subtle rounded-xl p-3.5">
                    <p className="text-[11px] font-bold uppercase text-text-muted">Insumos Cadastrados</p>
                    <p className="text-xl font-black text-text-main mt-1">{ingredients.length}</p>
                </div>
                <div className="bg-surface border border-border-subtle rounded-xl p-3.5">
                    <p className="text-[11px] font-bold uppercase text-text-muted">Fichas Configuradas</p>
                    <p className="text-xl font-black text-purple-600 dark:text-purple-400 mt-1">
                        {cmvSummary?.configured_items_count ?? 0}
                    </p>
                </div>
                <div className="bg-surface border border-border-subtle rounded-xl p-3.5">
                    <p className="text-[11px] font-bold uppercase text-text-muted">CMV Médio das Fichas</p>
                    <p className="text-xl font-black text-emerald-600 dark:text-emerald-400 mt-1">
                        {Number(cmvSummary?.average_cmv_percent ?? 0).toFixed(1)}%
                    </p>
                </div>
                <div className="bg-surface border border-border-subtle rounded-xl p-3.5">
                    <p className="text-[11px] font-bold uppercase text-text-muted">Alertas de Unidade</p>
                    <p className={`text-xl font-black mt-1 ${(cmvSummary?.incompatible_items_count ?? 0) > 0 ? 'text-red-500' : 'text-text-main'}`}>
                        {cmvSummary?.incompatible_items_count ?? 0}
                    </p>
                </div>
            </div>

            {/* Action toolbar */}
            <div className="bg-surface border border-border-subtle rounded-xl p-4 flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div className="flex items-center gap-2 flex-wrap">
                    {[
                        { id: 'all', label: `Todos (${ingredients.length})` },
                        { id: 'purchased', label: 'Comprados' },
                        { id: 'prepared', label: 'Preparados' },
                    ].map((tab) => (
                        <button
                            key={tab.id}
                            type="button"
                            onClick={() => setKindFilter(tab.id)}
                            className={`h-8 px-3 rounded-lg text-xs font-bold border cursor-pointer ${
                                kindFilter === tab.id
                                    ? 'bg-purple-600 border-purple-600 pf-keep-white text-white'
                                    : 'bg-surface-card border-border-subtle text-text-main hover:bg-surface-hover'
                            }`}
                        >
                            {tab.label}
                        </button>
                    ))}
                    <input
                        type="text"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Buscar insumo..."
                        className="h-8 px-3 rounded-lg bg-surface-card border border-border-subtle text-xs text-text-main w-48"
                    />
                </div>

                <div className="flex items-center gap-2 flex-wrap">
                    <button
                        type="button"
                        onClick={() => {
                            setNfeError('');
                            setIsNfeOpen(true);
                        }}
                        className="h-9 px-3.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer"
                    >
                        <span className="material-symbols-outlined text-[16px]">upload_file</span>
                        Importar NF-e (XML)
                    </button>
                    <button
                        type="button"
                        onClick={openNew}
                        className="h-9 px-3.5 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer"
                    >
                        <span className="material-symbols-outlined text-[16px]">add</span>
                        + Novo Insumo
                    </button>
                </div>
            </div>

            {/* Table */}
            <div className="bg-surface border border-border-subtle rounded-xl overflow-hidden">
                <table className="w-full text-left border-collapse">
                    <thead>
                        <tr className="border-b border-border-subtle bg-surface-card text-[11px] font-bold uppercase text-text-muted">
                            <th className="py-2.5 px-4">Insumo</th>
                            <th className="py-2.5 px-3">Tipo</th>
                            <th className="py-2.5 px-3">Unidade</th>
                            <th className="py-2.5 px-3">Custo Bruto</th>
                            <th className="py-2.5 px-3">Perda Preparo</th>
                            <th className="py-2.5 px-3">Custo Real Líquido</th>
                            <th className="py-2.5 px-4 text-right">Ações</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border-subtle text-xs">
                        {filtered.length === 0 ? (
                            <tr>
                                <td colSpan={7} className="py-8 text-center text-text-muted">
                                    Nenhum insumo cadastrado ainda. Comece adicionando insumos ou importando uma NF-e XML.
                                </td>
                            </tr>
                        ) : (
                            filtered.map((ing) => (
                                <tr key={ing.id} className="hover:bg-surface-hover/50">
                                    <td className="py-2.5 px-4">
                                        <p className="font-bold text-text-main">{ing.name}</p>
                                        {ing.kind === 'prepared' && ing.yield_quantity && (
                                            <p className="text-[10.5px] text-purple-600 dark:text-purple-400">
                                                Rendimento: {ing.yield_quantity} {ing.yield_unit || ing.unit}
                                            </p>
                                        )}
                                    </td>
                                    <td className="py-2.5 px-3">
                                        <span
                                            className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${
                                                ing.kind === 'prepared'
                                                    ? 'bg-indigo-500/15 text-indigo-600 dark:text-indigo-400'
                                                    : 'bg-surface-card border border-border-subtle text-text-main'
                                            }`}
                                        >
                                            {ing.kind === 'prepared' ? 'Preparado' : 'Comprado'}
                                        </span>
                                    </td>
                                    <td className="py-2.5 px-3 font-mono font-bold text-text-main">{ing.unit}</td>
                                    <td className="py-2.5 px-3 font-mono text-text-main">
                                        {formatBRL(ing.unit_cost)} / {ing.unit}
                                    </td>
                                    <td className="py-2.5 px-3 font-mono text-text-muted">
                                        {Number(ing.prep_loss_percent || 0).toFixed(0)}%
                                    </td>
                                    <td className="py-2.5 px-3 font-mono font-bold text-emerald-600 dark:text-emerald-400">
                                        {formatBRL(effectiveUnitCost(ing))} / {ing.unit}
                                    </td>
                                    <td className="py-2.5 px-4 text-right space-x-1.5">
                                        <button
                                            type="button"
                                            onClick={() => openEdit(ing)}
                                            className="h-7 px-2.5 rounded-lg bg-surface-card border border-border-subtle text-text-main font-semibold hover:bg-surface-hover cursor-pointer"
                                        >
                                            Editar
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => handleDelete(ing)}
                                            className="h-7 px-2 rounded-lg text-text-muted hover:text-red-500 hover:bg-red-500/10 cursor-pointer"
                                        >
                                            <span className="material-symbols-outlined text-[15px]">delete</span>
                                        </button>
                                    </td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </div>

            {nfeImports.length > 0 && (
                <div className="bg-surface border border-border-subtle rounded-xl p-4 space-y-2">
                    <h4 className="text-xs font-black uppercase text-text-muted">Últimas NF-e Importadas</h4>
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 text-xs">
                        {nfeImports.slice(0, 6).map((imp) => (
                            <div key={imp.id} className="p-2.5 rounded-lg bg-surface-card border border-border-subtle flex items-center justify-between gap-2">
                                <div className="min-w-0">
                                    <p className="font-bold text-text-main truncate">{imp.supplier_name || 'NF-e'}</p>
                                    <p className="text-[10.5px] text-text-muted">{imp.items_matched} item(ns) atualizados</p>
                                </div>
                                <span className="font-mono font-bold text-emerald-600 shrink-0">
                                    {formatBRL((imp.total_amount_cents || 0) / 100)}
                                </span>
                            </div>
                        ))}
                    </div>
                </div>
            )}

            {/* Modal Criar/Editar Insumo */}
            {isModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs" onClick={() => setIsModalOpen(false)}>
                    <div
                        className="bg-surface w-full max-w-2xl rounded-2xl border border-border-subtle shadow-2xl flex flex-col max-h-[90vh] overflow-hidden"
                        onClick={(e) => e.stopPropagation()}
                    >
                        <div className="px-5 py-3.5 border-b border-border-subtle flex items-center justify-between">
                            <h3 className="text-sm font-black text-text-main">
                                {editingId ? 'Editar Insumo' : 'Novo Insumo'}
                            </h3>
                            <button type="button" onClick={() => setIsModalOpen(false)} className="text-text-muted hover:text-text-main cursor-pointer">
                                <span className="material-symbols-outlined text-[18px]">close</span>
                            </button>
                        </div>

                        <form onSubmit={handleSubmit} className="p-5 overflow-y-auto space-y-4">
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div className="sm:col-span-2">
                                    <label className="block text-[11px] font-bold uppercase text-text-muted mb-1">Nome do Insumo</label>
                                    <input
                                        type="text"
                                        required
                                        value={form.name}
                                        onChange={(e) => setForm({ ...form, name: e.target.value })}
                                        placeholder="Ex: Mussarela / Molho de Tomate"
                                        className="w-full h-9 px-3 rounded-lg bg-surface-card border border-border-subtle text-xs text-text-main"
                                    />
                                </div>
                                <div>
                                    <label className="block text-[11px] font-bold uppercase text-text-muted mb-1">Classificação</label>
                                    <select
                                        value={form.kind}
                                        onChange={(e) => setForm({ ...form, kind: e.target.value })}
                                        className="w-full h-9 px-3 rounded-lg bg-surface-card border border-border-subtle text-xs text-text-main"
                                    >
                                        <option value="purchased">Comprado (matéria-prima)</option>
                                        <option value="prepared">Preparado (receita interna)</option>
                                    </select>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div>
                                    <label className="block text-[11px] font-bold uppercase text-text-muted mb-1">Unidade Padrão</label>
                                    <select
                                        value={form.unit}
                                        onChange={(e) => setForm({ ...form, unit: e.target.value, yield_unit: e.target.value })}
                                        className="w-full h-9 px-3 rounded-lg bg-surface-card border border-border-subtle text-xs text-text-main"
                                    >
                                        <option value="kg">kg (Quilograma)</option>
                                        <option value="g">g (Grama)</option>
                                        <option value="l">l (Litro)</option>
                                        <option value="ml">ml (Mililitro)</option>
                                        <option value="un">un (Unidade)</option>
                                    </select>
                                </div>

                                {form.kind === 'purchased' ? (
                                    <div>
                                        <label className="block text-[11px] font-bold uppercase text-text-muted mb-1">Custo por {form.unit} (R$)</label>
                                        <input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            value={form.unit_cost}
                                            onChange={(e) => setForm({ ...form, unit_cost: Number(e.target.value) })}
                                            className="w-full h-9 px-3 rounded-lg bg-surface-card border border-border-subtle text-xs text-text-main font-mono"
                                        />
                                    </div>
                                ) : (
                                    <div>
                                        <label className="block text-[11px] font-bold uppercase text-text-muted mb-1">Rendimento da Receita</label>
                                        <input
                                            type="number"
                                            step="0.01"
                                            min="0.01"
                                            value={form.yield_quantity}
                                            onChange={(e) => setForm({ ...form, yield_quantity: Number(e.target.value) })}
                                            className="w-full h-9 px-3 rounded-lg bg-surface-card border border-border-subtle text-xs text-text-main font-mono"
                                        />
                                    </div>
                                )}

                                <div>
                                    <label className="block text-[11px] font-bold uppercase text-text-muted mb-1">Perda no Preparo (%)</label>
                                    <input
                                        type="number"
                                        step="1"
                                        min="0"
                                        max="95"
                                        value={form.prep_loss_percent}
                                        onChange={(e) => setForm({ ...form, prep_loss_percent: Number(e.target.value) })}
                                        className="w-full h-9 px-3 rounded-lg bg-surface-card border border-border-subtle text-xs text-text-main font-mono"
                                    />
                                </div>
                            </div>

                            {form.kind === 'prepared' && (
                                <div className="p-3 rounded-xl border border-border-subtle bg-surface-card space-y-2.5">
                                    <div className="flex items-center justify-between">
                                        <span className="text-xs font-black text-text-main">Sub-insumos da Receita</span>
                                        <button
                                            type="button"
                                            onClick={addSubRecipe}
                                            disabled={purchasedIngredients.length === 0}
                                            className="h-7 px-2.5 rounded-lg bg-purple-500/10 text-purple-600 text-xs font-bold cursor-pointer disabled:opacity-40"
                                        >
                                            + Adicionar Sub-insumo
                                        </button>
                                    </div>
                                    {form.sub_recipes.map((sr, idx) => (
                                        <div key={idx} className="grid grid-cols-12 gap-2 items-center">
                                            <select
                                                value={sr.child_ingredient_id}
                                                onChange={(e) => updateSubRecipe(idx, 'child_ingredient_id', e.target.value)}
                                                className="col-span-6 h-8 px-2 rounded-lg bg-surface border border-border-subtle text-xs text-text-main"
                                            >
                                                {purchasedIngredients.map((ci) => (
                                                    <option key={ci.id} value={ci.id}>
                                                        {ci.name} ({ci.unit})
                                                    </option>
                                                ))}
                                            </select>
                                            <input
                                                type="number"
                                                step="0.001"
                                                min="0.001"
                                                value={sr.quantity}
                                                onChange={(e) => updateSubRecipe(idx, 'quantity', Number(e.target.value))}
                                                className="col-span-3 h-8 px-2 rounded-lg bg-surface border border-border-subtle text-xs text-text-main font-mono"
                                            />
                                            <select
                                                value={sr.unit}
                                                onChange={(e) => updateSubRecipe(idx, 'unit', e.target.value)}
                                                className="col-span-2 h-8 px-2 rounded-lg bg-surface border border-border-subtle text-xs text-text-main"
                                            >
                                                <option value="kg">kg</option>
                                                <option value="g">g</option>
                                                <option value="l">l</option>
                                                <option value="ml">ml</option>
                                                <option value="un">un</option>
                                            </select>
                                            <button
                                                type="button"
                                                onClick={() => removeSubRecipe(idx)}
                                                className="col-span-1 text-text-muted hover:text-red-500 cursor-pointer"
                                            >
                                                <span className="material-symbols-outlined text-[15px]">delete</span>
                                            </button>
                                        </div>
                                    ))}
                                </div>
                            )}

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
                                    {saving ? 'Salvando...' : 'Salvar Insumo'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Modal Importar NF-e XML */}
            {isNfeOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs" onClick={() => setIsNfeOpen(false)}>
                    <div
                        className="bg-surface w-full max-w-4xl rounded-2xl border border-border-subtle shadow-2xl flex flex-col max-h-[92vh] overflow-hidden"
                        onClick={(e) => e.stopPropagation()}
                    >
                        <div className="px-5 py-3.5 border-b border-border-subtle flex items-center justify-between">
                            <h3 className="text-sm font-black text-text-main">Importar Nota Fiscal Eletrônica (NF-e XML)</h3>
                            <button type="button" onClick={() => setIsNfeOpen(false)} className="text-text-muted hover:text-text-main cursor-pointer">
                                <span className="material-symbols-outlined text-[18px]">close</span>
                            </button>
                        </div>

                        <div className="p-5 overflow-y-auto space-y-4">
                            {nfeError && (
                                <div className="p-3 rounded-xl bg-red-500/10 border border-red-500/30 text-xs font-semibold text-red-600 dark:text-red-400">
                                    {nfeError}
                                </div>
                            )}

                            {!nfePreview ? (
                                <div className="space-y-4">
                                    <label className="block p-6 rounded-2xl border-2 border-dashed border-border-subtle hover:border-emerald-500 text-center cursor-pointer bg-surface-card">
                                        <span className="material-symbols-outlined text-3xl text-emerald-600 mb-1">upload_file</span>
                                        <p className="text-xs font-bold text-text-main">Selecione o arquivo .XML da NF-e do fornecedor</p>
                                        <p className="text-[11px] text-text-muted mt-0.5">Casamos os itens com seus insumos e recalculamos o CMV automático</p>
                                        <input type="file" accept=".xml,text/xml,application/xml" onChange={handleNfeFile} className="hidden" />
                                    </label>

                                    <div className="space-y-1.5">
                                        <label className="text-[11px] font-bold uppercase text-text-muted">Ou cole o XML diretamente</label>
                                        <textarea
                                            rows={4}
                                            value={nfeXmlText}
                                            onChange={(e) => setNfeXmlText(e.target.value)}
                                            placeholder="<nfeProc>...</nfeProc>"
                                            className="w-full rounded-xl bg-surface-card border border-border-subtle p-3 text-xs font-mono text-text-main"
                                        />
                                        <button
                                            type="button"
                                            onClick={handleNfeTextPreview}
                                            disabled={nfeLoading || !nfeXmlText.trim()}
                                            className="h-8 px-3 rounded-lg bg-purple-600 pf-keep-white text-white text-xs font-bold cursor-pointer disabled:opacity-45"
                                        >
                                            {nfeLoading ? 'Processando XML...' : 'Ler Itens do XML'}
                                        </button>
                                    </div>
                                </div>
                            ) : (
                                <div className="space-y-4">
                                    <div className="p-3 rounded-xl bg-surface-card border border-border-subtle flex flex-wrap items-center justify-between gap-2 text-xs">
                                        <div>
                                            <p className="font-black text-text-main">{nfePreview.supplier_name}</p>
                                            <p className="text-[11px] text-text-muted font-mono">{nfePreview.access_key || 'Chave não informada'}</p>
                                        </div>
                                        <span className="font-mono font-black text-emerald-600 text-sm">
                                            Total NF-e: {formatBRL(nfePreview.total_amount)}
                                        </span>
                                    </div>

                                    <div className="overflow-x-auto border border-border-subtle rounded-xl">
                                        <table className="w-full text-left border-collapse text-xs">
                                            <thead>
                                                <tr className="bg-surface-card border-b border-border-subtle text-[10.5px] font-bold uppercase text-text-muted">
                                                    <th className="py-2 px-3">Item da Nota</th>
                                                    <th className="py-2 px-2">Unid.</th>
                                                    <th className="py-2 px-2">Custo Unit.</th>
                                                    <th className="py-2 px-3">Ação no Cardápio</th>
                                                    <th className="py-2 px-3">Insumo Destino</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-border-subtle">
                                                {(nfePreview.items || []).map((row, idx) => (
                                                    <tr key={idx}>
                                                        <td className="py-2 px-3 font-semibold text-text-main">{row.name}</td>
                                                        <td className="py-2 px-2 font-mono">{row.unit}</td>
                                                        <td className="py-2 px-2 font-mono">{formatBRL(row.unit_price)}</td>
                                                        <td className="py-2 px-3">
                                                            <select
                                                                value={row.action}
                                                                onChange={(e) => updateNfeRow(idx, 'action', e.target.value)}
                                                                className="h-7 px-2 rounded bg-surface-card border border-border-subtle text-xs text-text-main"
                                                            >
                                                                <option value="match">Atualizar insumo existente</option>
                                                                <option value="create">Criar novo insumo</option>
                                                                <option value="ignore">Ignorar item</option>
                                                            </select>
                                                        </td>
                                                        <td className="py-2 px-3">
                                                            {row.action === 'match' ? (
                                                                <select
                                                                    value={row.ingredient_id || ''}
                                                                    onChange={(e) => updateNfeRow(idx, 'ingredient_id', e.target.value)}
                                                                    className="h-7 px-2 rounded bg-surface-card border border-border-subtle text-xs text-text-main w-full"
                                                                >
                                                                    <option value="">-- Escolha --</option>
                                                                    {ingredients
                                                                        .filter((i) => i.kind === 'purchased')
                                                                        .map((ing) => (
                                                                            <option key={ing.id} value={ing.id}>
                                                                                {ing.name} ({ing.unit})
                                                                            </option>
                                                                        ))}
                                                                </select>
                                                            ) : row.action === 'create' ? (
                                                                <span className="text-[11px] text-emerald-600 font-semibold">Novo: {row.name}</span>
                                                            ) : (
                                                                <span className="text-[11px] text-text-muted">Ignorado</span>
                                                            )}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>

                                    <div className="flex justify-end gap-2">
                                        <button
                                            type="button"
                                            onClick={() => setNfePreview(null)}
                                            className="h-9 px-3 rounded-lg text-xs font-semibold text-text-muted hover:text-text-main cursor-pointer"
                                        >
                                            Voltar
                                        </button>
                                        <button
                                            type="button"
                                            disabled={nfeLoading}
                                            onClick={handleApplyNfe}
                                            className="h-9 px-4 rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                                        >
                                            {nfeLoading ? 'Atualizando Custos...' : 'Aplicar Atualização de Custos'}
                                        </button>
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}

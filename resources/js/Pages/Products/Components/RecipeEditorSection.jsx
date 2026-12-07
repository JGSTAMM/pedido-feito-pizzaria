import { useEffect, useMemo, useState } from 'react';
import axios from 'axios';

const UNIT_FAMILY = {
    g: { family: 'mass', factor: 1 },
    kg: { family: 'mass', factor: 1000 },
    ml: { family: 'volume', factor: 1 },
    l: { family: 'volume', factor: 1000 },
    un: { family: 'count', factor: 1 },
};

const convertQtyClient = (qty, fromUnit, toUnit) => {
    const f = UNIT_FAMILY[String(fromUnit || '').toLowerCase()];
    const t = UNIT_FAMILY[String(toUnit || '').toLowerCase()];
    if (!f || !t || f.family !== t.family) return null;
    return (Number(qty || 0) * f.factor) / t.factor;
};

const formatBRL = (v) =>
    `R$ ${Number(v || 0)
        .toFixed(2)
        .replace('.', ',')}`;

export default function RecipeEditorSection({
    recipeableType = 'product',
    recipeableId = null,
    itemName = '',
    itemDescription = '',
    salePrice = 0,
    ingredients = [],
    initialEvaluation = null,
    onSaved = null,
}) {
    const [rows, setRows] = useState([]);
    const [aiHint, setAiHint] = useState(false);
    const [loadingAi, setLoadingAi] = useState(false);
    const [saving, setSaving] = useState(false);
    const [feedback, setFeedback] = useState('');

    useEffect(() => {
        const items = Array.isArray(initialEvaluation?.items)
            ? initialEvaluation.items.map((it) => ({
                ingredient_id: it.ingredient_id,
                quantity: Number(it.quantity || 0),
                unit: it.unit || 'kg',
            }))
            : [];
        setRows(items);
        setAiHint(false);
        setFeedback('');
    }, [recipeableId, initialEvaluation]);

    const ingredientMap = useMemo(() => {
        const map = {};
        ingredients.forEach((i) => {
            map[i.id] = i;
        });
        return map;
    }, [ingredients]);

    const liveEvaluation = useMemo(() => {
        let totalCost = 0;
        let incompatible = false;

        const details = rows.map((row) => {
            const ing = ingredientMap[row.ingredient_id];
            if (!ing) {
                return { lineCost: 0, incompatible: false };
            }
            const conv = convertQtyClient(row.quantity, row.unit, ing.unit);
            if (conv === null) {
                incompatible = true;
                return {
                    lineCost: 0,
                    incompatible: true,
                    error: `Unidade '${row.unit}' incompatível com '${ing.name}' (${ing.unit}).`,
                };
            }
            const raw = Number(ing.unit_cost ?? ((ing.unit_cost_cents || 0) / 100));
            const loss = Math.max(0, Math.min(95, Number(ing.prep_loss_percent || 0)));
            const effCost = raw / ((100 - loss) / 100);
            const lineCost = conv * effCost;
            totalCost += lineCost;
            return { lineCost, incompatible: false };
        });

        const costRounded = Math.round(totalCost * 100) / 100;
        const price = Number(salePrice || 0);
        const cmvPct = price > 0 ? Math.round((costRounded / price) * 1000) / 10 : 0;
        const marginBrl = Math.round((price - costRounded) * 100) / 100;
        const marginPct = price > 0 ? Math.round((marginBrl / price) * 1000) / 10 : 0;

        return { costRounded, cmvPct, marginBrl, marginPct, incompatible, details };
    }, [rows, ingredientMap, salePrice]);

    if (!recipeableId) {
        return (
            <div className="p-3 rounded-xl border border-dashed border-border-subtle text-[11px] text-text-muted">
                Salve o item primeiro para montar sua Ficha Técnica e calcular o CMV real.
            </div>
        );
    }

    const addRow = () => {
        const first = ingredients[0];
        if (!first) return;
        setRows((prev) => [...prev, { ingredient_id: first.id, quantity: 0.1, unit: first.unit || 'kg' }]);
    };

    const updateRow = (idx, field, val) => {
        setRows((prev) =>
            prev.map((r, i) => {
                if (i !== idx) return r;
                if (field === 'ingredient_id' && ingredientMap[val]) {
                    return { ...r, ingredient_id: val, unit: ingredientMap[val].unit || r.unit };
                }
                return { ...r, [field]: val };
            })
        );
    };

    const removeRow = (idx) => {
        setRows((prev) => prev.filter((_, i) => i !== idx));
    };

    const handleSuggestAi = async () => {
        if (loadingAi) return;
        setLoadingAi(true);
        setFeedback('');
        try {
            const res = await axios.post('/products/recipes/suggest-ai', {
                recipeable_type: recipeableType,
                recipeable_id: recipeableId,
                name: itemName,
                description: itemDescription,
            });
            if (Array.isArray(res.data?.items)) {
                setRows(
                    res.data.items.map((it) => ({
                        ingredient_id: it.ingredient_id,
                        quantity: Number(it.quantity || 0.1),
                        unit: it.unit || 'kg',
                    }))
                );
                setAiHint(true);
            }
        } catch (err) {
            setFeedback(err.response?.data?.error || 'Não foi possível gerar sugestão de ficha.');
        } finally {
            setLoadingAi(false);
        }
    };

    const handleSaveRecipe = async () => {
        if (saving) return;
        setSaving(true);
        setFeedback('');
        try {
            const res = await axios.post('/products/recipes', {
                recipeable_type: recipeableType,
                recipeable_id: recipeableId,
                items: rows,
            });
            setAiHint(false);
            setFeedback('Ficha técnica salva com sucesso!');
            if (onSaved && res.data?.evaluation) {
                onSaved(res.data.evaluation);
            }
        } catch (err) {
            setFeedback(err.response?.data?.error || 'Erro ao salvar ficha técnica.');
        } finally {
            setSaving(false);
        }
    };

    return (
        <div className="p-3.5 rounded-xl border border-border-subtle bg-surface-card space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h4 className="text-xs font-black text-text-main flex items-center gap-1.5">
                        <span className="material-symbols-outlined text-[16px] text-purple-600">receipt_long</span>
                        Ficha Técnica & CMV Real
                    </h4>
                    <div className="flex items-center gap-3 mt-1 text-[11px] font-mono">
                        <span className="text-text-muted">
                            Custo: <strong className="text-text-main">{formatBRL(liveEvaluation.costRounded)}</strong>
                        </span>
                        <span className={liveEvaluation.cmvPct > 40 ? 'text-amber-600 font-bold' : 'text-purple-600 font-bold'}>
                            CMV: {liveEvaluation.cmvPct}%
                        </span>
                        <span className="text-emerald-600 font-bold">
                            Margem: {formatBRL(liveEvaluation.marginBrl)} ({liveEvaluation.marginPct}%)
                        </span>
                    </div>
                </div>

                <div className="flex items-center gap-1.5">
                    <button
                        type="button"
                        onClick={handleSuggestAi}
                        disabled={loadingAi || ingredients.length === 0}
                        className="h-7 px-2.5 rounded-lg bg-purple-600/15 hover:bg-purple-600/25 text-purple-600 dark:text-purple-400 text-[11px] font-bold inline-flex items-center gap-1 cursor-pointer disabled:opacity-40"
                    >
                        <span className="material-symbols-outlined text-[14px]">auto_awesome</span>
                        {loadingAi ? 'Gerando...' : 'Sugerir Ficha com IA'}
                    </button>
                    <button
                        type="button"
                        onClick={addRow}
                        disabled={ingredients.length === 0}
                        className="h-7 px-2.5 rounded-lg bg-surface border border-border-subtle text-text-main text-[11px] font-bold cursor-pointer disabled:opacity-40"
                    >
                        + Insumo
                    </button>
                </div>
            </div>

            {liveEvaluation.incompatible && (
                <div className="p-2.5 rounded-lg bg-red-500/15 border border-red-500/40 text-xs font-bold text-red-600 dark:text-red-400">
                    ⚠ Incompatibilidade de unidade detectada! Ajuste a unidade destacada em vermelho para calcular o CMV corretamente.
                </div>
            )}

            {rows.length === 0 ? (
                <p className="text-[11px] text-text-muted italic">
                    Nenhum ingrediente adicionado na ficha técnica deste item.
                </p>
            ) : (
                <div className="space-y-2 max-h-48 overflow-y-auto pr-1">
                    {rows.map((row, idx) => {
                        const detail = liveEvaluation.details[idx] || {};
                        return (
                            <div
                                key={idx}
                                className={`grid grid-cols-12 gap-2 items-center p-1.5 rounded-lg border ${
                                    detail.incompatible
                                        ? 'border-red-500 bg-red-500/10'
                                        : 'border-border-subtle bg-surface'
                                }`}
                            >
                                <select
                                    value={row.ingredient_id}
                                    onChange={(e) => updateRow(idx, 'ingredient_id', e.target.value)}
                                    className="col-span-5 h-8 px-2 rounded bg-surface-card border border-border-subtle text-xs text-text-main"
                                >
                                    {ingredients.map((ing) => (
                                        <option key={ing.id} value={ing.id}>
                                            {ing.name} ({ing.unit})
                                        </option>
                                    ))}
                                </select>
                                <input
                                    type="number"
                                    step="0.001"
                                    min="0.001"
                                    value={row.quantity}
                                    onChange={(e) => updateRow(idx, 'quantity', Number(e.target.value))}
                                    className="col-span-2 h-8 px-2 rounded bg-surface-card border border-border-subtle text-xs text-text-main font-mono"
                                />
                                <select
                                    value={row.unit}
                                    onChange={(e) => updateRow(idx, 'unit', e.target.value)}
                                    className={`col-span-2 h-8 px-1.5 rounded border text-xs ${
                                        detail.incompatible
                                            ? 'bg-red-500/20 border-red-500 text-red-600 font-bold'
                                            : 'bg-surface-card border-border-subtle text-text-main'
                                    }`}
                                >
                                    <option value="kg">kg</option>
                                    <option value="g">g</option>
                                    <option value="l">l</option>
                                    <option value="ml">ml</option>
                                    <option value="un">un</option>
                                </select>
                                <span className="col-span-2 text-right font-mono text-[11px] font-bold text-emerald-600 dark:text-emerald-400">
                                    {detail.incompatible ? 'Erro' : formatBRL(detail.lineCost)}
                                </span>
                                <button
                                    type="button"
                                    onClick={() => removeRow(idx)}
                                    className="col-span-1 text-text-muted hover:text-red-500 text-center cursor-pointer"
                                >
                                    <span className="material-symbols-outlined text-[15px]">delete</span>
                                </button>
                            </div>
                        );
                    })}
                </div>
            )}

            <div className="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-border-subtle">
                <span className="text-[11px] font-semibold text-purple-600 dark:text-purple-400">
                    {aiHint ? 'Sugestão pronta — revise e confirme abaixo.' : feedback}
                </span>
                <button
                    type="button"
                    onClick={handleSaveRecipe}
                    disabled={saving}
                    className="h-8 px-3.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-xs font-bold cursor-pointer disabled:opacity-45"
                >
                    {saving ? 'Salvando...' : aiHint ? 'Está tudo certo (Salvar Ficha)' : 'Salvar Ficha Técnica'}
                </button>
            </div>
        </div>
    );
}

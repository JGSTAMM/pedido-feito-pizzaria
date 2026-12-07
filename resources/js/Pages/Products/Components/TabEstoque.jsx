import { useState } from 'react';
import { router } from '@inertiajs/react';

export default function TabEstoque({ products = [] }) {
    const [filter, setFilter] = useState('all'); // all | tracked | low | out
    const [search, setSearch] = useState('');
    const [savingId, setSavingId] = useState(null);

    const saveStockField = (product, overrides) => {
        setSavingId(product.id);
        router.patch(
            `/products/${product.id}/stock`,
            {
                track_stock: overrides.track_stock ?? Boolean(product.track_stock),
                stock_quantity: overrides.stock_quantity !== undefined ? overrides.stock_quantity : product.stock_quantity,
                stock_alert_threshold: overrides.stock_alert_threshold ?? Number(product.stock_alert_threshold ?? 5),
                is_out_of_stock: overrides.is_out_of_stock !== undefined ? overrides.is_out_of_stock : Boolean(product.is_out_of_stock),
            },
            {
                preserveScroll: true,
                onFinish: () => setSavingId(null),
            }
        );
    };

    const filtered = products.filter((p) => {
        if (search.trim() && !String(p.name || '').toLowerCase().includes(search.toLowerCase())) {
            return false;
        }
        const qty = p.stock_quantity !== null && p.stock_quantity !== undefined ? Number(p.stock_quantity) : null;
        const threshold = Number(p.stock_alert_threshold ?? 5);
        const isOut = Boolean(p.is_out_of_stock) || (Boolean(p.track_stock) && qty !== null && qty <= 0);
        const isLow = Boolean(p.track_stock) && qty !== null && qty > 0 && qty <= threshold;

        if (filter === 'tracked') return Boolean(p.track_stock);
        if (filter === 'low') return isLow;
        if (filter === 'out') return isOut;
        return true;
    });

    const lowCount = products.filter(
        (p) => p.track_stock && p.stock_quantity !== null && Number(p.stock_quantity) > 0 && Number(p.stock_quantity) <= Number(p.stock_alert_threshold ?? 5)
    ).length;
    const outCount = products.filter(
        (p) => p.is_out_of_stock || (p.track_stock && p.stock_quantity !== null && Number(p.stock_quantity) <= 0)
    ).length;

    return (
        <div className="space-y-4">
            <div className="bg-surface border border-border-subtle rounded-xl p-4 flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div className="flex items-center gap-2 flex-wrap">
                    {[
                        { id: 'all', label: `Todos (${products.length})` },
                        { id: 'tracked', label: 'Controlados' },
                        { id: 'low', label: `Acabando (${lowCount})`, badgeClass: 'text-amber-600 dark:text-amber-400' },
                        { id: 'out', label: `Zerado / Em falta (${outCount})`, badgeClass: 'text-red-600 dark:text-red-400' },
                    ].map((tab) => (
                        <button
                            key={tab.id}
                            type="button"
                            onClick={() => setFilter(tab.id)}
                            className={`h-8 px-3 rounded-lg text-xs font-bold border transition-colors cursor-pointer ${
                                filter === tab.id
                                    ? 'bg-purple-600 border-purple-600 pf-keep-white text-white'
                                    : `bg-surface-card border-border-subtle hover:bg-surface-hover ${tab.badgeClass || 'text-text-main'}`
                            }`}
                        >
                            {tab.label}
                        </button>
                    ))}
                </div>

                <input
                    type="text"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    placeholder="Buscar produto no estoque..."
                    className="h-8 px-3 rounded-lg bg-surface-card border border-border-subtle text-xs text-text-main w-full md:w-60"
                />
            </div>

            <div className="bg-surface border border-border-subtle rounded-xl overflow-hidden">
                <table className="w-full text-left border-collapse">
                    <thead>
                        <tr className="border-b border-border-subtle bg-surface-card text-[11px] font-bold uppercase text-text-muted">
                            <th className="py-2.5 px-4">Produto</th>
                            <th className="py-2.5 px-3">Controlar Estoque</th>
                            <th className="py-2.5 px-3">Quantidade Atual</th>
                            <th className="py-2.5 px-3">Alerta Mínimo</th>
                            <th className="py-2.5 px-4 text-right">Status no Cardápio</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border-subtle text-xs">
                        {filtered.length === 0 ? (
                            <tr>
                                <td colSpan={5} className="py-8 text-center text-text-muted">
                                    Nenhum item encontrado neste filtro de estoque.
                                </td>
                            </tr>
                        ) : (
                            filtered.map((product) => {
                                const tracked = Boolean(product.track_stock);
                                const qty = Number(product.stock_quantity ?? 0);
                                const threshold = Number(product.stock_alert_threshold ?? 5);
                                const isOut = Boolean(product.is_out_of_stock) || (tracked && qty <= 0);
                                const isLow = tracked && !isOut && qty <= threshold;
                                const busy = savingId === product.id;

                                return (
                                    <tr key={product.id} className="hover:bg-surface-hover/50 transition-colors">
                                        <td className="py-2.5 px-4">
                                            <p className="font-bold text-text-main">{product.name}</p>
                                            <p className="text-[11px] text-text-muted capitalize">{product.category}</p>
                                        </td>

                                        <td className="py-2.5 px-3">
                                            <label className="inline-flex items-center gap-2 cursor-pointer">
                                                <input
                                                    type="checkbox"
                                                    checked={tracked}
                                                    disabled={busy}
                                                    onChange={(e) =>
                                                        saveStockField(product, {
                                                            track_stock: e.target.checked,
                                                            stock_quantity: e.target.checked && product.stock_quantity === null ? 10 : product.stock_quantity,
                                                        })
                                                    }
                                                    className="rounded text-purple-600 focus:ring-purple-500"
                                                />
                                                <span className="font-medium text-text-main">
                                                    {tracked ? 'Ativo' : 'Ilimitado'}
                                                </span>
                                            </label>
                                        </td>

                                        <td className="py-2.5 px-3">
                                            <div className="inline-flex items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    disabled={!tracked || busy || qty <= 0}
                                                    aria-label={`Diminuir estoque ${product.name}`}
                                                    onClick={() => saveStockField(product, { stock_quantity: Math.max(0, qty - 1) })}
                                                    className="w-7 h-7 rounded-lg bg-surface-card border border-border-subtle font-bold text-text-main disabled:opacity-40 cursor-pointer"
                                                >
                                                    -
                                                </button>
                                                <input
                                                    type="number"
                                                    min={0}
                                                    disabled={!tracked || busy}
                                                    defaultValue={tracked ? qty : 0}
                                                    key={`${product.id}-${product.stock_quantity}`}
                                                    onBlur={(e) => {
                                                        const nextVal = Math.max(0, Number(e.target.value || 0));
                                                        if (nextVal !== qty) {
                                                            saveStockField(product, { stock_quantity: nextVal });
                                                        }
                                                    }}
                                                    className="w-16 h-7 text-center font-mono font-bold rounded-lg bg-surface-card border border-border-subtle text-text-main disabled:opacity-40"
                                                />
                                                <button
                                                    type="button"
                                                    disabled={!tracked || busy}
                                                    aria-label={`Aumentar estoque ${product.name}`}
                                                    onClick={() => saveStockField(product, { stock_quantity: qty + 1, is_out_of_stock: false })}
                                                    className="w-7 h-7 rounded-lg bg-purple-600 pf-keep-white text-white font-bold disabled:opacity-40 cursor-pointer"
                                                >
                                                    +
                                                </button>
                                            </div>
                                        </td>

                                        <td className="py-2.5 px-3">
                                            <input
                                                type="number"
                                                min={0}
                                                disabled={!tracked || busy}
                                                defaultValue={threshold}
                                                key={`${product.id}-thr-${product.stock_alert_threshold}`}
                                                onBlur={(e) => {
                                                    const nextThr = Math.max(0, Number(e.target.value || 0));
                                                    if (nextThr !== threshold) {
                                                        saveStockField(product, { stock_alert_threshold: nextThr });
                                                    }
                                                }}
                                                className="w-16 h-7 text-center font-mono rounded-lg bg-surface-card border border-border-subtle text-text-main disabled:opacity-40"
                                            />
                                        </td>

                                        <td className="py-2.5 px-4 text-right">
                                            <button
                                                type="button"
                                                disabled={busy}
                                                onClick={() => saveStockField(product, { is_out_of_stock: !isOut })}
                                                className={`px-2.5 py-1 rounded-full text-[11px] font-bold cursor-pointer ${
                                                    isOut
                                                        ? 'bg-red-500/15 text-red-600 dark:text-red-400'
                                                        : isLow
                                                        ? 'bg-amber-500/15 text-amber-600 dark:text-amber-400'
                                                        : 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                                }`}
                                            >
                                                {isOut ? 'Em falta (Oculto)' : isLow ? 'Acabando' : 'Disponível'}
                                            </button>
                                        </td>
                                    </tr>
                                );
                            })
                        )}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

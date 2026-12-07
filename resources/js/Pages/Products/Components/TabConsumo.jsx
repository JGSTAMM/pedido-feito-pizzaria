import { useState } from 'react';
import axios from 'axios';

const formatBRL = (v) =>
    `R$ ${Number(v || 0)
        .toFixed(2)
        .replace('.', ',')}`;

export default function TabConsumo({ initialConsumption = { days: 30, total_estimated_cost_brl: 0, items: [], warnings: [] } }) {
    const [data, setData] = useState(initialConsumption);
    const [days, setDays] = useState(initialConsumption?.days || 30);
    const [loading, setLoading] = useState(false);

    const changePeriod = async (nextDays) => {
        setDays(nextDays);
        setLoading(true);
        try {
            const res = await axios.get(`/products/cmv/consumption?days=${nextDays}`);
            if (res.data?.consumption) {
                setData(res.data.consumption);
            }
        } catch {
            // Keep prior snapshot on transient error
        } finally {
            setLoading(false);
        }
    };

    const items = Array.isArray(data?.items) ? data.items : [];
    const warnings = Array.isArray(data?.warnings) ? data.warnings : [];

    return (
        <div className="space-y-4">
            <div className="bg-surface border border-border-subtle rounded-xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h3 className="text-sm font-black text-text-main flex items-center gap-2">
                        <span className="material-symbols-outlined text-[18px] text-purple-600">analytics</span>
                        Consumo Teórico de Insumos (até 31 dias)
                    </h3>
                    <p className="text-xs text-text-muted mt-0.5">
                        Calculado automaticamente cruzando vendas realizadas com as fichas técnicas e perdas de preparo.
                    </p>
                </div>

                <div className="flex items-center gap-1.5 flex-wrap">
                    {[7, 15, 30, 31].map((d) => (
                        <button
                            key={d}
                            type="button"
                            disabled={loading}
                            onClick={() => changePeriod(d)}
                            className={`h-8 px-3 rounded-lg text-xs font-bold border cursor-pointer ${
                                days === d
                                    ? 'bg-purple-600 border-purple-600 pf-keep-white text-white'
                                    : 'bg-surface-card border-border-subtle text-text-main hover:bg-surface-hover'
                            }`}
                        >
                            {d} dias
                        </button>
                    ))}
                </div>
            </div>

            {warnings.length > 0 && (
                <div className="p-3 rounded-xl bg-red-500/10 border border-red-500/30 text-xs text-red-600 dark:text-red-400 space-y-1">
                    {warnings.map((w, idx) => (
                        <p key={idx} className="font-semibold">⚠ {w}</p>
                    ))}
                </div>
            )}

            <div className="bg-surface border border-border-subtle rounded-xl p-4 flex items-center justify-between">
                <span className="text-xs font-bold uppercase text-text-muted">Custo Teórico Total ({days} dias)</span>
                <span className="text-lg font-black font-mono text-emerald-600 dark:text-emerald-400">
                    {formatBRL(data?.total_estimated_cost_brl)}
                </span>
            </div>

            <div className="bg-surface border border-border-subtle rounded-xl overflow-hidden">
                <table className="w-full text-left border-collapse">
                    <thead>
                        <tr className="border-b border-border-subtle bg-surface-card text-[11px] font-bold uppercase text-text-muted">
                            <th className="py-2.5 px-4">Insumo</th>
                            <th className="py-2.5 px-3">Qtd. Teórica Consumida</th>
                            <th className="py-2.5 px-3">Custo Unitário</th>
                            <th className="py-2.5 px-3">Uso em Itens</th>
                            <th className="py-2.5 px-4 text-right">Custo Estimado</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border-subtle text-xs">
                        {items.length === 0 ? (
                            <tr>
                                <td colSpan={5} className="py-8 text-center text-text-muted">
                                    Nenhum consumo calculado neste período. Configure a Ficha Técnica dos produtos ou sabores mais vendidos.
                                </td>
                            </tr>
                        ) : (
                            items.map((row) => (
                                <tr key={row.ingredient_id} className="hover:bg-surface-hover/50">
                                    <td className="py-2.5 px-4 font-bold text-text-main">{row.name}</td>
                                    <td className="py-2.5 px-3 font-mono font-bold text-purple-600 dark:text-purple-400">
                                        {Number(row.total_quantity).toFixed(3)} {row.unit}
                                    </td>
                                    <td className="py-2.5 px-3 font-mono text-text-muted">
                                        {formatBRL(row.unit_cost_brl)} / {row.unit}
                                    </td>
                                    <td className="py-2.5 px-3 font-mono text-text-muted">{row.orders_hits}x</td>
                                    <td className="py-2.5 px-4 text-right font-mono font-bold text-emerald-600 dark:text-emerald-400">
                                        {formatBRL(row.estimated_cost_brl)}
                                    </td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

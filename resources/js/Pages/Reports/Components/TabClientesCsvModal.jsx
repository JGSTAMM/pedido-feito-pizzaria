import { useState } from 'react';
import axios from 'axios';
import { router } from '@inertiajs/react';

export default function TabClientesCsvModal({ isOpen, onClose }) {
    const [step, setStep] = useState(1); // 1 = upload, 2 = review
    const [csvText, setCsvText] = useState('');
    const [csvFile, setCsvFile] = useState(null);
    const [rows, setRows] = useState([]);
    const [onlyErrors, setOnlyErrors] = useState(false);
    const [loading, setLoading] = useState(false);
    const [errorMsg, setErrorMsg] = useState('');

    if (!isOpen) return null;

    const handlePreview = async (e) => {
        e.preventDefault();
        setLoading(true);
        setErrorMsg('');
        try {
            const formData = new FormData();
            if (csvFile) {
                formData.append('csv_file', csvFile);
            } else {
                formData.append('csv_text', csvText);
            }

            const res = await axios.post('/reports/customers/csv-preview', formData);
            if (res.data?.success) {
                setRows(res.data.rows || []);
                setStep(2);
            }
        } catch (err) {
            setErrorMsg(err.response?.data?.message || 'Erro ao analisar arquivo CSV.');
        } finally {
            setLoading(false);
        }
    };

    const handleUpdateRow = (idx, field, value) => {
        setRows((prev) => prev.map((r, i) => {
            if (i !== idx) return r;
            const next = { ...r, [field]: value };
            const digits = String(next.phone || '').replace(/\D+/g, '');
            const errs = [];
            if (!String(next.name || '').trim()) errs.push('Nome obrigatório');
            if (digits.length < 10) errs.push('Telefone inválido');
            return { ...next, errors: errs, valid: errs.length === 0 };
        }));
    };

    const handleRemoveRow = (idx) => {
        setRows((prev) => prev.filter((_, i) => i !== idx));
    };

    const handleCommit = async () => {
        setLoading(true);
        setErrorMsg('');
        try {
            const validRows = rows.filter((r) => r.valid);
            const res = await axios.post('/reports/customers/csv-import', { rows: validRows });
            if (res.data?.success) {
                onClose();
                setStep(1);
                setRows([]);
                setCsvText('');
                setCsvFile(null);
                router.reload({ preserveScroll: true });
            }
        } catch (err) {
            setErrorMsg(err.response?.data?.message || 'Erro ao importar base de clientes.');
        } finally {
            setLoading(false);
        }
    };

    const visibleRows = onlyErrors ? rows.filter((r) => !r.valid) : rows;
    const validCount = rows.filter((r) => r.valid).length;
    const errorCount = rows.length - validCount;

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/75 backdrop-blur-sm" onClick={onClose}>
            <div className="bg-[#18181F] border border-border-subtle rounded-2xl w-full max-w-4xl max-h-[90vh] flex flex-col overflow-hidden shadow-2xl" onClick={(e) => e.stopPropagation()}>
                <div className="px-6 py-4 border-b border-border-subtle flex items-center justify-between">
                    <div>
                        <h3 className="text-base font-bold text-white">
                            {step === 1 ? 'Importar Base de Clientes (CSV)' : 'Revisão dos Clientes Antes de Salvar'}
                        </h3>
                        <p className="text-xs text-text-muted">
                            Proteção anti-spam: contatos importados ficam com disparos bloqueados até iniciarem conversa no WhatsApp.
                        </p>
                    </div>
                    <button type="button" onClick={onClose} className="text-text-muted hover:text-white cursor-pointer">
                        <span className="material-symbols-outlined">close</span>
                    </button>
                </div>

                <div className="p-6 overflow-y-auto flex-1 space-y-4">
                    {errorMsg && (
                        <div className="p-3 rounded-xl bg-red-500/15 border border-red-500/30 text-red-300 text-xs font-bold">
                            {errorMsg}
                        </div>
                    )}

                    {step === 1 && (
                        <form onSubmit={handlePreview} className="space-y-4">
                            <div className="p-4 rounded-xl bg-white/5 border border-border-subtle flex flex-wrap items-center justify-between gap-3 text-xs">
                                <div>
                                    <p className="font-bold text-white">1. Baixe a planilha modelo (5 colunas)</p>
                                    <p className="text-text-muted">Colunas: nome;telefone;cashback;pontos;numero_de_pedidos (até 50MB)</p>
                                </div>
                                <a
                                    href="/reports/customers/csv-template"
                                    className="px-3.5 py-2 rounded-xl bg-purple-600 hover:bg-purple-500 text-white font-bold inline-flex items-center gap-1.5"
                                >
                                    <span className="material-symbols-outlined text-[16px]">download</span>
                                    Baixar Modelo CSV
                                </a>
                            </div>

                            <div>
                                <label className="block text-xs font-bold text-white mb-1.5">2. Enviar arquivo CSV</label>
                                <input
                                    type="file"
                                    accept=".csv,.txt"
                                    onChange={(e) => setCsvFile(e.target.files?.[0] || null)}
                                    className="w-full text-xs text-text-muted file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-primary file:text-white hover:file:bg-primary-dark"
                                />
                            </div>

                            <div>
                                <label className="block text-xs font-bold text-white mb-1.5">Ou cole o CSV diretamente abaixo</label>
                                <textarea
                                    rows={6}
                                    value={csvText}
                                    onChange={(e) => setCsvText(e.target.value)}
                                    placeholder={'nome;telefone;cashback;pontos;numero_de_pedidos\nMaria Silva;51999998888;15.00;120;5'}
                                    className="w-full bg-surface border border-border-subtle rounded-xl p-3 text-xs text-white font-mono"
                                />
                            </div>

                            <div className="flex justify-end gap-2">
                                <button type="button" onClick={onClose} className="px-4 py-2 rounded-xl text-xs font-bold text-text-muted hover:text-white cursor-pointer">
                                    Cancelar
                                </button>
                                <button
                                    type="submit"
                                    disabled={loading || (!csvFile && !csvText.trim())}
                                    className="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                                >
                                    {loading ? 'Validando...' : 'Validar Planilha →'}
                                </button>
                            </div>
                        </form>
                    )}

                    {step === 2 && (
                        <div className="space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="flex items-center gap-3 text-xs">
                                    <span className="px-2.5 py-1 rounded-full bg-emerald-500/15 text-emerald-300 font-bold">
                                        {validCount} válida(s)
                                    </span>
                                    <span className="px-2.5 py-1 rounded-full bg-red-500/15 text-red-300 font-bold">
                                        {errorCount} com erro
                                    </span>
                                </div>

                                <label className="flex items-center gap-2 text-xs text-white cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={onlyErrors}
                                        onChange={(e) => setOnlyErrors(e.target.checked)}
                                        className="rounded text-primary"
                                    />
                                    <span>Só linhas com problemas</span>
                                </label>
                            </div>

                            <div className="overflow-x-auto border border-border-subtle rounded-xl">
                                <table className="w-full text-left text-xs border-collapse">
                                    <thead>
                                        <tr className="bg-white/5 border-b border-border-subtle text-[10px] uppercase text-text-muted">
                                            <th className="p-2.5">Nome</th>
                                            <th className="p-2.5">Telefone</th>
                                            <th className="p-2.5">Cashback (R$)</th>
                                            <th className="p-2.5">Pontos</th>
                                            <th className="p-2.5">Pedidos</th>
                                            <th className="p-2.5">Status</th>
                                            <th className="p-2.5 text-right">Excluir</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border-subtle">
                                        {visibleRows.map((row) => {
                                            const realIdx = rows.indexOf(row);
                                            return (
                                                <tr key={realIdx} className={!row.valid ? 'bg-red-500/10' : ''}>
                                                    <td className="p-2">
                                                        <input
                                                            type="text"
                                                            value={row.name}
                                                            onChange={(e) => handleUpdateRow(realIdx, 'name', e.target.value)}
                                                            className="w-full bg-surface border border-border-subtle rounded-lg px-2 py-1 text-white"
                                                        />
                                                    </td>
                                                    <td className="p-2">
                                                        <input
                                                            type="text"
                                                            value={row.phone}
                                                            onChange={(e) => handleUpdateRow(realIdx, 'phone', e.target.value)}
                                                            className="w-full bg-surface border border-border-subtle rounded-lg px-2 py-1 text-white font-mono"
                                                        />
                                                    </td>
                                                    <td className="p-2">
                                                        <input
                                                            type="number"
                                                            step="0.01"
                                                            value={row.cashback_brl}
                                                            onChange={(e) => handleUpdateRow(realIdx, 'cashback_brl', e.target.value)}
                                                            className="w-24 bg-surface border border-border-subtle rounded-lg px-2 py-1 text-white font-mono"
                                                        />
                                                    </td>
                                                    <td className="p-2">
                                                        <input
                                                            type="number"
                                                            value={row.points}
                                                            onChange={(e) => handleUpdateRow(realIdx, 'points', Number(e.target.value))}
                                                            className="w-20 bg-surface border border-border-subtle rounded-lg px-2 py-1 text-white font-mono"
                                                        />
                                                    </td>
                                                    <td className="p-2">
                                                        <input
                                                            type="number"
                                                            value={row.orders_count}
                                                            onChange={(e) => handleUpdateRow(realIdx, 'orders_count', Number(e.target.value))}
                                                            className="w-20 bg-surface border border-border-subtle rounded-lg px-2 py-1 text-white font-mono"
                                                        />
                                                    </td>
                                                    <td className="p-2">
                                                        {row.valid ? (
                                                            <span className="text-emerald-400 font-bold">OK</span>
                                                        ) : (
                                                            <span className="text-red-300 font-bold">{(row.errors || []).join(', ')}</span>
                                                        )}
                                                    </td>
                                                    <td className="p-2 text-right">
                                                        <button
                                                            type="button"
                                                            onClick={() => handleRemoveRow(realIdx)}
                                                            className="text-red-400 hover:underline cursor-pointer"
                                                        >
                                                            Remover
                                                        </button>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>

                            <div className="flex justify-between pt-2">
                                <button type="button" onClick={() => setStep(1)} className="px-4 py-2 rounded-xl text-xs font-bold text-text-muted hover:text-white cursor-pointer">
                                    ← Voltar
                                </button>
                                <button
                                    type="button"
                                    disabled={loading || validCount === 0}
                                    onClick={handleCommit}
                                    className="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                                >
                                    {loading ? 'Importando...' : `Importar ${validCount} Cliente(s)`}
                                </button>
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}

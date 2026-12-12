import { useState, useEffect } from 'react';
import { useForm, router, usePage } from '@inertiajs/react';
import { norm } from '@/utils/normalize';
import AppLayout from '@/Layouts/AppLayout';
import TableOrderDrawer from './TableOrderDrawer';
import TransferTableModal from './components/TransferTableModal';
import useI18n from '@/hooks/useI18n';
import { useOrderChannel } from '@/hooks/useOrderChannel';
import CustomNumberInput from '@/Components/CustomNumberInput';

function Modal({ isOpen, onClose, title, children }) {
    if (!isOpen) return null;
    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-background-dark/80 backdrop-blur-sm" onClick={onClose}>
            <div
                className="bg-[#18181F] w-full max-w-2xl rounded-2xl border border-border-subtle shadow-2xl flex flex-col max-h-[90vh] overflow-hidden"
                onClick={e => e.stopPropagation()}
            >
                <div className="flex justify-between items-center p-5 border-b border-border-subtle">
                    <h3 className="text-lg font-bold text-white">{title}</h3>
                    <button onClick={onClose} className="text-text-muted hover:text-white transition-colors">
                        <span className="material-symbols-outlined">close</span>
                    </button>
                </div>
                <div className="p-5 overflow-y-auto">
                    {children}
                </div>
            </div>
        </div>
    );
}

export default function Index({
    tables = [],
    stats = {},
    products = [],
    pizzaFlavors = [],
    pizzaSizes = [],
    categories = [],
    borderOptions = [],
}) {
    const { t } = useI18n();
    const { activeTenant, storeSetting } = usePage().props;
    const [searchTerm, setSearchTerm] = useState('');
    const [copiedQrLink, setCopiedQrLink] = useState(false);
    const [isFormOpen, setIsFormOpen] = useState(false);
    const [editingId, setEditingId] = useState(null);
    const [isEditMode, setIsEditMode] = useState(false);

    // ── Real-time WebSocket subscription ── tables update instantly on order events
    useOrderChannel({ only: ['tables', 'stats'] });

    // ── Drawer state ──
    const [selectedTable, setSelectedTable] = useState(null);
    const [isDrawerOpen, setIsDrawerOpen] = useState(false);
    const [qrTable, setQrTable] = useState(null);
    const [transferSourceTable, setTransferSourceTable] = useState(null);
    const [pendingSelectTableId, setPendingSelectTableId] = useState(null);

    const { data, setData, post, put, delete: destroy, processing, errors, reset, clearErrors } = useForm({
        name: '',
        capacity: '',
    });

    // ── Synchronize selected table with Inertia updates ──
    useEffect(() => {
        if (pendingSelectTableId) {
            const target = tables.find(t => String(t.id) === String(pendingSelectTableId));
            if (target) {
                setSelectedTable(target);
                setPendingSelectTableId(null);
                return;
            }
        }
        if (selectedTable) {
            const updated = tables.find(t => t.id === selectedTable.id);
            if (updated) {
                setSelectedTable(updated);
            } else {
                setIsDrawerOpen(false);
            }
        }
    }, [tables, pendingSelectTableId]);

    const filtered = tables.filter(t =>
        norm(t.name).includes(norm(searchTerm))
    );

    const openCreate = () => {
        clearErrors();
        reset();
        setEditingId(null);
        setIsFormOpen(true);
    };

    const openEdit = (table) => {
        clearErrors();
        setData({
            name: table.name,
            capacity: table.seats,
        });
        setEditingId(table.id);
        setIsFormOpen(true);
    };

    const handleDelete = (id) => {
        if (confirm(t('floor.messages.confirmDelete'))) {
            router.delete(`/floor/${id}`);
        }
    };

    const submit = (e) => {
        e.preventDefault();
        if (editingId) {
            put(`/floor/${editingId}`, {
                onSuccess: () => setIsFormOpen(false),
            });
        } else {
            post('/floor', {
                onSuccess: () => setIsFormOpen(false),
            });
        }
    };

    const storeSlug = activeTenant?.slug || 'sresralucchese';
    const storeDisplayName = storeSetting?.store_name || activeTenant?.name || 'Pedido Feito';

    const getTableQrUrl = (table) => {
        if (!table) return '';
        const origin = typeof window !== 'undefined' ? window.location.origin : 'https://www.pedidofeito.tech';
        return `${origin}/${storeSlug}/mesa/${table.id}`;
    };

    const getTableQrImageUrl = (table, size = 300) => {
        const targetUrl = getTableQrUrl(table);
        return `https://api.qrserver.com/v1/create-qr-code/?size=${size}x${size}&margin=8&data=${encodeURIComponent(targetUrl)}`;
    };

    const handleCopyQrUrl = async (table) => {
        const url = getTableQrUrl(table);
        if (!url || typeof navigator === 'undefined' || !navigator.clipboard) return;
        try {
            await navigator.clipboard.writeText(url);
            setCopiedQrLink(true);
            setTimeout(() => setCopiedQrLink(false), 2000);
        } catch {
            // fallback ignored
        }
    };

    const handlePrintTableQrCard = (table) => {
        if (!table || typeof window === 'undefined') return;
        const qrImg = getTableQrImageUrl(table, 360);
        const safeStore = String(storeDisplayName).replace(/[<>&"]/g, '');
        const safeTable = String(table.name).replace(/[<>&"]/g, '');
        const win = window.open('', '_blank', 'width=480,height=680');
        if (!win) {
            window.print();
            return;
        }
        win.document.write(`<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>QR Code - ${safeTable}</title><style>
            *{box-sizing:border-box;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;}
            body{margin:0;padding:24px;display:flex;align-items:center;justify-content:center;min-height:100vh;background:#f4f5f7;}
            .card{width:340px;background:#fff;border:2px solid #111827;border-radius:24px;padding:28px 24px;text-align:center;box-shadow:0 12px 32px rgba(0,0,0,.08);}
            .store{font-size:13px;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:#6b7280;margin:0 0 6px;}
            .table{font-size:32px;font-weight:900;color:#111827;margin:0 0 18px;}
            .qr-wrap{display:inline-block;padding:12px;border:2px dashed #e5e7eb;border-radius:18px;background:#fff;margin-bottom:18px;}
            .qr-wrap img{display:block;width:230px;height:230px;}
            .cta{font-size:15px;font-weight:800;color:#111827;margin:0 0 6px;}
            .sub{font-size:12px;color:#4b5563;margin:0 0 14px;line-height:1.4;}
            .foot{font-size:10px;font-weight:700;color:#9ca3af;letter-spacing:.08em;text-transform:uppercase;border-top:1px solid #f3f4f6;padding-top:12px;}
            @media print{body{background:#fff;padding:0;}.card{box-shadow:none;}}
        </style></head><body>
            <div class="card">
                <p class="store">${safeStore}</p>
                <h1 class="table">${safeTable}</h1>
                <div class="qr-wrap"><img src="${qrImg}" alt="QR Code ${safeTable}" onload="setTimeout(function(){window.print();}, 250)" /></div>
                <p class="cta">Faça seu pedido direto da mesa</p>
                <p class="sub">Aponte a câmera do celular, escolha seus sabores e envie direto para a cozinha.</p>
                <div class="foot">QR Code Exclusivo • ${safeTable}</div>
            </div>
        </body></html>`);
        win.document.close();
    };

    // ── Table Click Handler ──
    const handleTableClick = (table) => {
        if (isEditMode) return; // In edit mode, clicks do nothing (edit/delete are separate buttons)
        setSelectedTable(table);
        setIsDrawerOpen(true);
    };

    return (
        <AppLayout>
            <div className="flex-1 overflow-y-auto">
                {/* Header */}
                <header className="flex flex-wrap items-center justify-between gap-3 px-4 sm:px-6 lg:px-10 py-5 sticky top-0 bg-background-dark/80 backdrop-blur-md z-10 border-b border-border-subtle">
                    <div className="flex items-center gap-4">
                        <div className="size-10 bg-primary/20 rounded-lg flex items-center justify-center text-primary">
                            <span className="material-symbols-outlined">table_restaurant</span>
                        </div>
                        <div>
                            <h2 className="text-white text-xl font-bold tracking-tight">{t('floor.header.title')}</h2>
                            <p className="text-text-muted text-xs">{t('floor.header.subtitle')}</p>
                        </div>
                    </div>
                    <div className="flex items-center gap-3">
                        <button
                            onClick={() => setIsEditMode(!isEditMode)}
                            className={`flex items-center gap-2 px-4 py-2 text-sm font-bold rounded-xl transition-all border ${isEditMode ? 'bg-orange-500/20 text-orange-400 border-orange-500/30' : 'bg-surface hover:bg-surface-hover text-text-muted border-border-subtle'}`}
                        >
                            <span className="material-symbols-outlined text-lg">edit_square</span>
                            {isEditMode ? t('floor.actions.editModeOn') : t('floor.actions.editLayout')}
                        </button>
                        {isEditMode && (
                            <button onClick={openCreate} className="flex items-center gap-2 px-4 py-2 bg-primary text-white text-sm font-bold rounded-xl hover:bg-primary-dark transition-all shadow-lg shadow-primary/20">
                                <span className="material-symbols-outlined text-lg">add</span>
                                {t('floor.actions.newTable')}
                            </button>
                        )}
                    </div>
                </header>

                <div className="p-4 sm:p-6 lg:p-10 space-y-6 sm:space-y-8">
                    {/* Stats */}
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-4 sm:gap-6">
                        <div className="bg-surface border border-border-subtle rounded-2xl p-6 flex flex-col justify-center relative overflow-hidden group">
                            <div className="absolute right-0 top-0 w-32 h-32 bg-primary/5 rounded-full blur-3xl -mr-10 -mt-10 transition-transform group-hover:scale-150"></div>
                            <span className="text-text-muted text-sm font-bold uppercase tracking-wider mb-2">{t('floor.stats.totalTables')}</span>
                            <div className="flex items-baseline gap-2">
                                <span className="text-4xl font-black text-white">{stats.total || 0}</span>
                            </div>
                        </div>
                        <div className="bg-surface border border-emerald-500/20 rounded-2xl p-6 flex flex-col justify-center relative overflow-hidden group">
                            <div className="absolute right-0 top-0 w-32 h-32 bg-emerald-500/5 rounded-full blur-3xl -mr-10 -mt-10 transition-transform group-hover:scale-150"></div>
                            <span className="text-emerald-400 text-sm font-bold uppercase tracking-wider mb-2 flex items-center gap-2">
                                <span className="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                                {t('floor.stats.free')}
                            </span>
                            <div className="flex items-baseline gap-2">
                                <span className="text-4xl font-black text-white">{stats.free || 0}</span>
                            </div>
                        </div>
                        <div className="bg-surface border border-orange-500/20 rounded-2xl p-6 flex flex-col justify-center relative overflow-hidden group">
                            <div className="absolute right-0 top-0 w-32 h-32 bg-orange-500/5 rounded-full blur-3xl -mr-10 -mt-10 transition-transform group-hover:scale-150"></div>
                            <span className="text-orange-400 text-sm font-bold uppercase tracking-wider mb-2 flex items-center gap-2">
                                <span className="w-2 h-2 rounded-full bg-orange-400"></span>
                                {t('floor.stats.occupied')}
                            </span>
                            <div className="flex items-baseline gap-2">
                                <span className="text-4xl font-black text-white">{stats.occupied || 0}</span>
                            </div>
                        </div>
                    </div>

                    <div className="flex items-center justify-between">
                        <div className="relative w-full sm:w-96">
                            <span className="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-text-muted">search</span>
                            <input
                                type="text"
                                placeholder={t('floor.search.placeholder')}
                                value={searchTerm}
                                onChange={(e) => setSearchTerm(e.target.value)}
                                className="w-full bg-surface border border-border-subtle rounded-xl pl-12 pr-4 py-3 text-sm text-white focus:outline-none focus:border-primary/50 transition-all"
                            />
                        </div>
                    </div>

                    {/* Floor Grid */}
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5">
                        {filtered.length === 0 ? (
                            <div className="col-span-full p-12 text-center text-text-muted bg-surface rounded-2xl border border-border-subtle">
                                {t('floor.empty')}
                            </div>
                        ) : (
                            filtered.map(table => (
                                <div
                                    key={table.id}
                                    onClick={() => handleTableClick(table)}
                                    className={`bg-surface border rounded-2xl p-5 relative overflow-hidden flex flex-col justify-between group transition-all duration-300 hover:-translate-y-1 hover:shadow-xl ${!isEditMode ? 'cursor-pointer' : ''} ${table.status === 'occupied' ? 'border-orange-500/35 shadow-orange-500/5' : 'border-emerald-500/35 shadow-emerald-500/5'}`}
                                >
                                    {/* Edit / Delete overlay actions */}
                                    {isEditMode && (
                                        <div className="absolute top-3.5 right-3.5 flex gap-1.5 opacity-0 group-hover:opacity-100 transition-opacity z-20">
                                            <button onClick={(e) => { e.stopPropagation(); openEdit(table); }} className="bg-black/60 p-1.5 rounded-lg text-white/80 hover:text-white hover:bg-black/80 transition-all backdrop-blur-md">
                                                <span className="material-symbols-outlined text-sm">edit</span>
                                            </button>
                                            <button onClick={(e) => { e.stopPropagation(); handleDelete(table.id); }} className="bg-black/60 p-1.5 rounded-lg text-white/80 hover:text-red-400 hover:bg-black/80 transition-all backdrop-blur-md">
                                                <span className="material-symbols-outlined text-sm">delete</span>
                                            </button>
                                        </div>
                                    )}

                                    <div>
                                        {/* Row 1: Table Name + Status Badge */}
                                        <div className="flex items-start justify-between gap-2 mb-3">
                                            <div className="min-w-0">
                                                <h3 className="text-base font-bold text-white leading-tight truncate group-hover:text-coral transition-colors">
                                                    {table.name}
                                                </h3>
                                                {(table.capacity || table.seats) && (
                                                    <p className="text-xs text-text-muted mt-0.5 whitespace-nowrap">
                                                        {(table.capacity || table.seats)} Lugares
                                                    </p>
                                                )}
                                            </div>
                                            <div className={`shrink-0 whitespace-nowrap px-2.5 py-1 rounded-full text-[11px] font-bold border inline-flex items-center gap-1.5 ${table.status === 'occupied' ? 'bg-orange-500/10 text-orange-600 dark:text-orange-400 border-orange-500/25' : 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border-emerald-500/25'}`}>
                                                <span className={`w-1.5 h-1.5 rounded-full shrink-0 ${table.status === 'occupied' ? 'bg-orange-500 animate-pulse' : 'bg-emerald-500'}`}></span>
                                                {table.status === 'occupied' ? t('floor.table.statusOccupied') : t('floor.table.statusFree')}
                                            </div>
                                        </div>

                                        {/* Row 2: Quick Action Buttons (never collide with header or overflow card) */}
                                        <div className="flex flex-wrap items-center gap-2 mb-3.5">
                                            {table.status === 'occupied' && !isEditMode && tables.length > 1 && (
                                                <button
                                                    type="button"
                                                    onClick={(e) => { e.stopPropagation(); setTransferSourceTable(table); }}
                                                    title="Transferir Mesa"
                                                    className="h-7 px-2.5 rounded-lg border border-primary/30 bg-primary/10 hover:bg-primary/20 text-primary text-[11px] font-bold inline-flex items-center gap-1 whitespace-nowrap cursor-pointer transition-colors"
                                                >
                                                    <span className="material-symbols-outlined text-[15px]">swap_horiz</span>
                                                    Transferir
                                                </button>
                                            )}
                                            <button
                                                type="button"
                                                onClick={(e) => { e.stopPropagation(); setQrTable(table); }}
                                                title="QR Code da Mesa"
                                                className="h-7 px-2.5 rounded-lg border border-border-subtle bg-background-dark hover:border-coral text-text-muted hover:text-coral text-[11px] font-semibold inline-flex items-center gap-1 whitespace-nowrap cursor-pointer transition-colors"
                                            >
                                                <span className="material-symbols-outlined text-[15px]">qr_code_2</span>
                                                QR Code
                                            </button>
                                        </div>
                                    </div>

                                    {table.status === 'occupied' && table.active_order ? (
                                        <div className="bg-background-dark rounded-xl p-3.5 border border-border-subtle relative overflow-hidden group/order">
                                            <div className="absolute inset-0 bg-gradient-to-r from-orange-500/5 to-transparent opacity-0 group-hover/order:opacity-100 transition-opacity"></div>
                                            <div className="flex justify-between items-end gap-2 relative z-10">
                                                <div className="min-w-0">
                                                    <span className="text-text-muted text-[11px] font-medium block mb-0.5">{t('floor.table.currentOrder')}</span>
                                                    <span className="text-sm font-bold text-white truncate block">#{table.active_order.short_code || String(table.active_order.id).substring(0, 5).toUpperCase()}</span>
                                                </div>
                                                <div className="text-right shrink-0">
                                                    <span className="text-orange-600 dark:text-orange-400 text-xs font-bold block mb-0.5 whitespace-nowrap">
                                                        {t('floor.table.elapsedMinutes', { count: Math.floor(table.active_order.elapsed_minutes) })}
                                                    </span>
                                                    <span className="text-lg font-black text-emerald-600 dark:text-emerald-400 tracking-tight inline-flex items-baseline justify-end gap-1 whitespace-nowrap">
                                                        <span className="text-xs text-text-muted font-semibold">R$</span>
                                                        {(table.active_orders?.length > 0
                                                            ? table.active_orders.reduce((sum, o) => sum + (Number(o.total) || 0), 0)
                                                            : Number(table.active_order?.total || 0)
                                                        ).toFixed(2).replace('.', ',')}
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    ) : table.status === 'occupied' ? (
                                        <div className="h-[74px] flex flex-col items-center justify-center rounded-xl border border-orange-500/25 bg-orange-500/5 text-center px-3">
                                            <span className="text-orange-600 dark:text-orange-400 text-xs font-bold">
                                                Ocupada • Sem consumos ainda
                                            </span>
                                            <span className="text-[11px] text-text-muted mt-0.5">
                                                Clique para lançar itens ou liberar
                                            </span>
                                        </div>
                                    ) : (
                                        <div className="h-[74px] flex items-center justify-center rounded-xl border border-dashed border-border-subtle bg-background-dark/60 text-text-muted text-sm">
                                            {isEditMode ? (
                                                <span>{t('floor.table.available')}</span>
                                            ) : (
                                                <div className="flex items-center gap-2 text-emerald-600 dark:text-emerald-400 font-bold">
                                                    <span className="material-symbols-outlined text-lg">add_circle</span>
                                                    {t('floor.table.clickToOpen')}
                                                </div>
                                            )}
                                        </div>
                                    )}
                                </div>
                            ))
                        )}
                    </div>
                </div>
            </div>

            {/* Table Order Drawer */}
            <TableOrderDrawer
                table={selectedTable}
                tables={tables}
                isOpen={isDrawerOpen}
                onClose={() => setIsDrawerOpen(false)}
                onSelectTable={(targetId) => setPendingSelectTableId(targetId)}
                products={products}
                pizzaFlavors={pizzaFlavors}
                pizzaSizes={pizzaSizes}
                categories={categories}
                borderOptions={borderOptions}
            />

            {/* Quick Transfer Modal (from occupied table card shortcut) */}
            <TransferTableModal
                isOpen={Boolean(transferSourceTable)}
                onClose={() => setTransferSourceTable(null)}
                table={transferSourceTable}
                tables={tables}
                isMobile={false}
                onTransferred={() => setTransferSourceTable(null)}
            />

            {/* Form Modal (Edit Mode) */}
            <Modal isOpen={isFormOpen} onClose={() => setIsFormOpen(false)} title={editingId ? t('floor.modal.editTitle') : t('floor.modal.newTitle')}>
                <form onSubmit={submit} className="flex flex-col gap-4">
                    <div>
                        <label className="block text-sm font-bold text-gray-300 mb-1">{t('floor.form.name')}</label>
                        <input
                            type="text"
                            value={data.name}
                            onChange={e => setData('name', e.target.value)}
                            placeholder={t('floor.form.namePlaceholder')}
                            className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2.5 text-sm text-white focus:border-primary/50 outline-none"
                            required
                        />
                        <p className="text-xs text-text-muted mt-1.5 opacity-70">{t('floor.form.nameHelper')}</p>
                        {errors.name && <div className="text-red-400 text-xs mt-1">{errors.name}</div>}
                    </div>
                    <div>
                        <label className="block text-sm font-bold text-gray-300 mb-1">{t('floor.form.capacity')}</label>
                        <CustomNumberInput 
                            value={data.capacity} 
                            onChange={val => setData('capacity', val)}
                            min={1}
                        />
                        <p className="text-xs text-text-muted mt-1.5 opacity-70">{t('floor.form.capacityHelper')}</p>
                        {errors.capacity && <div className="text-red-400 text-xs mt-1">{errors.capacity}</div>}
                    </div>

                    <div className="mt-4 flex justify-end gap-3 pt-4 border-t border-border-subtle">
                        <button
                            type="button"
                            onClick={() => setIsFormOpen(false)}
                            className="h-8 px-3 rounded-lg text-xs font-semibold text-text-muted hover:text-white transition-colors"
                        >
                            {t('floor.form.cancel')}
                        </button>
                        <button
                            type="submit"
                            disabled={processing}
                            className="h-8 px-4 rounded-lg text-xs font-semibold bg-coral-btn pf-keep-white text-white hover:bg-coral-hover transition-colors disabled:opacity-50"
                        >
                            {processing ? t('floor.form.saving') : t('floor.form.save')}
                        </button>
                    </div>
                </form>
            </Modal>

            {/* Table QR Code Modal */}
            <Modal isOpen={!!qrTable} onClose={() => { setQrTable(null); setCopiedQrLink(false); }} title={`QR Code Exclusivo — ${qrTable?.name || ''}`}>
                {qrTable && (
                    <div className="flex flex-col items-center gap-4 text-center">
                        <div className="w-full max-w-xs rounded-2xl bg-white text-slate-900 p-5 border border-border-subtle shadow-lg">
                            <p className="text-[11px] font-extrabold uppercase tracking-widest text-slate-500">
                                {storeDisplayName}
                            </p>
                            <h4 className="text-2xl font-black text-slate-900 mt-0.5 mb-3">
                                {qrTable.name}
                            </h4>
                            <img
                                src={getTableQrImageUrl(qrTable, 280)}
                                alt={`QR Code exclusivo ${qrTable.name}`}
                                className="w-48 h-48 mx-auto rounded-xl bg-white p-1.5 border border-slate-200"
                            />
                            <p className="text-xs font-bold text-slate-800 mt-3">
                                Aponte a câmera para pedir direto da mesa
                            </p>
                            <p className="text-[11px] text-slate-500 mt-1">
                                Já vincula automaticamente à <strong>{qrTable.name}</strong> (sem balcão, retirada ou entrega).
                            </p>
                        </div>

                        <div className="w-full max-w-md rounded-xl border border-border-subtle bg-background-dark px-3 py-2 flex items-center justify-between gap-2 text-left">
                            <span className="text-[11px] font-mono text-text-muted truncate select-all">
                                {getTableQrUrl(qrTable)}
                            </span>
                            <button
                                type="button"
                                onClick={() => handleCopyQrUrl(qrTable)}
                                className="shrink-0 h-7 px-2.5 rounded-lg border border-primary/30 bg-primary/10 hover:bg-primary/20 text-primary text-[11px] font-bold inline-flex items-center gap-1 cursor-pointer transition-colors"
                            >
                                <span className="material-symbols-outlined text-[14px]">{copiedQrLink ? 'check' : 'content_copy'}</span>
                                {copiedQrLink ? 'Copiado' : 'Copiar'}
                            </button>
                        </div>

                        <div className="flex flex-wrap items-center justify-center gap-2">
                            <button
                                type="button"
                                onClick={() => handlePrintTableQrCard(qrTable)}
                                className="h-9 px-4 rounded-xl bg-coral-btn hover:bg-coral-hover pf-keep-white text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer transition-colors"
                            >
                                <span className="material-symbols-outlined text-[16px]">print</span>
                                Imprimir Placa da Mesa
                            </button>
                            <a
                                href={getTableQrUrl(qrTable)}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="h-9 px-4 rounded-xl border border-border-subtle bg-surface hover:bg-surface-hover text-white text-xs font-bold inline-flex items-center gap-1.5 transition-colors"
                            >
                                <span className="material-symbols-outlined text-[16px]">open_in_new</span>
                                Testar Link
                            </a>
                        </div>
                    </div>
                )}
            </Modal>
        </AppLayout>
    );
}

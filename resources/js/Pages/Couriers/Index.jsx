import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CallCourierModal from '@/Components/CallCourierModal';

export default function Index({ couriers = [], activeDeliveries = [] }) {
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingId, setEditingId] = useState(null);
    const [callModalOpen, setCallModalOpen] = useState(false);
    const [courierToCall, setCourierToCall] = useState(null);

    const { data, setData, post, put, processing, reset, errors } = useForm({
        name: '',
        phone: '',
        vehicle_type: 'moto',
        vehicle_plate: '',
        daily_rate: '0',
        fee_share_percentage: '100',
        is_active: true,
    });

    const formatBRL = (v) => `R$ ${Number(v || 0).toFixed(2).replace('.', ',')}`;

    const openCreate = () => {
        reset();
        setEditingId(null);
        setIsModalOpen(true);
    };

    const openEdit = (c) => {
        setData({
            name: c.name,
            phone: c.phone,
            vehicle_type: c.vehicle_type || 'moto',
            vehicle_plate: c.vehicle_plate || '',
            daily_rate: String(c.daily_rate ?? 0),
            fee_share_percentage: String(c.fee_share_percentage ?? 100),
            is_active: Boolean(c.is_active),
        });
        setEditingId(c.id);
        setIsModalOpen(true);
    };

    const submit = (e) => {
        e.preventDefault();
        if (editingId) {
            put(`/couriers/${editingId}`, { onSuccess: () => setIsModalOpen(false) });
        } else {
            post('/couriers', { onSuccess: () => setIsModalOpen(false) });
        }
    };

    const buildPayoutWhatsApp = (c) => {
        const digits = String(c.phone || '').replace(/\D/g, '');
        const phone = digits.startsWith('55') ? digits : `55${digits}`;
        const msg = `Olá ${c.name}! Resumo do seu turno hoje:\n• Entregas: ${c.deliveries_today}\n• Diária: ${formatBRL(c.daily_rate)}\n• Taxas (${c.fee_share_percentage}%): ${formatBRL(c.fees_today)}\n• Total a receber: *${formatBRL(c.total_payout_today)}*`;
        return `https://wa.me/${phone}?text=${encodeURIComponent(msg)}`;
    };

    return (
        <AppLayout>
            <div className="flex-1 overflow-y-auto">
                <header className="px-6 py-3.5 border-b border-border-subtle bg-surface flex items-center justify-between sticky top-0 z-10">
                    <div className="flex items-center gap-3">
                        <div className="w-8 h-8 rounded-lg bg-emerald-500/15 text-emerald-500 flex items-center justify-center">
                            <span className="material-symbols-outlined text-[18px]">two_wheeler</span>
                        </div>
                        <div>
                            <h2 className="text-base font-bold text-white leading-tight">Motoboys & Logística de Entregas</h2>
                            <p className="text-[11px] text-text-muted">Despacho com rota GPS no WhatsApp e acerto automático de taxas</p>
                        </div>
                    </div>
                    <div className="flex items-center gap-2">
                        {couriers.length > 0 && (
                            <button
                                type="button"
                                onClick={() => {
                                    setCourierToCall(null);
                                    setCallModalOpen(true);
                                }}
                                className="h-8 px-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-xs font-semibold inline-flex items-center gap-1 cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[16px]">chat</span>
                                Chamar Motoboy
                            </button>
                        )}
                        <button
                            type="button"
                            onClick={openCreate}
                            className="h-8 px-3 rounded-lg bg-coral-btn hover:bg-coral-hover pf-keep-white text-white text-xs font-semibold inline-flex items-center gap-1 cursor-pointer"
                        >
                            <span className="material-symbols-outlined text-[16px]">add</span>
                            Novo Motoboy
                        </button>
                    </div>
                </header>

                <div className="p-6 max-w-7xl mx-auto space-y-5">
                    {/* Couriers Table */}
                    <div className="bg-surface border border-border-subtle rounded-xl overflow-hidden">
                        <table className="w-full text-left border-collapse">
                            <thead>
                                <tr className="border-b border-border-subtle bg-black/20 text-[11px] font-bold text-text-muted uppercase">
                                    <th className="px-4 py-2.5">Entregador</th>
                                    <th className="px-4 py-2.5">WhatsApp</th>
                                    <th className="px-4 py-2.5">Veículo / Placa</th>
                                    <th className="px-4 py-2.5">Diária</th>
                                    <th className="px-4 py-2.5">Entregas Hoje</th>
                                    <th className="px-4 py-2.5">Acerto Hoje</th>
                                    <th className="px-4 py-2.5 text-right">Ações</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border-subtle text-xs">
                                {couriers.length === 0 ? (
                                    <tr>
                                        <td colSpan={7} className="px-4 py-8 text-center text-text-muted">
                                            Nenhum entregador cadastrado ainda. Clique em "+ Novo Motoboy" para começar.
                                        </td>
                                    </tr>
                                ) : (
                                    couriers.map((c) => (
                                        <tr key={c.id} className="hover:bg-surface-hover transition-colors">
                                            <td className="px-4 py-2.5 font-semibold text-white">{c.name}</td>
                                            <td className="px-4 py-2.5 text-text-muted font-mono">{c.phone}</td>
                                            <td className="px-4 py-2.5 text-text-muted capitalize">{c.vehicle_type} {c.vehicle_plate ? `• ${c.vehicle_plate}` : ''}</td>
                                            <td className="px-4 py-2.5 font-mono text-white">{formatBRL(c.daily_rate)}</td>
                                            <td className="px-4 py-2.5 font-mono text-white">{c.deliveries_today} ({formatBRL(c.fees_today)})</td>
                                            <td className="px-4 py-2.5 font-mono font-bold text-emerald-500">{formatBRL(c.total_payout_today)}</td>
                                            <td className="px-4 py-2.5 text-right">
                                                <div className="inline-flex items-center gap-1.5">
                                                    <button
                                                        type="button"
                                                        onClick={() => {
                                                            setCourierToCall(c);
                                                            setCallModalOpen(true);
                                                        }}
                                                        className="h-7 px-2.5 rounded-md bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-[11px] font-semibold inline-flex items-center gap-1 cursor-pointer"
                                                    >
                                                        <span className="material-symbols-outlined text-[14px]">chat</span>
                                                        Chamar no WhatsApp
                                                    </button>
                                                    <a
                                                        href={buildPayoutWhatsApp(c)}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="h-7 px-2.5 rounded-md bg-emerald-500/10 text-emerald-500 border border-emerald-500/25 text-[11px] font-semibold inline-flex items-center gap-1"
                                                    >
                                                        WhatsApp Acerto
                                                    </a>
                                                    <button type="button" onClick={() => openEdit(c)} className="p-1 text-text-muted hover:text-white cursor-pointer">
                                                        <span className="material-symbols-outlined text-[16px]">edit</span>
                                                    </button>
                                                    <button type="button" onClick={() => confirm('Excluir entregador?') && router.delete(`/couriers/${c.id}`)} className="p-1 text-text-muted hover:text-red-500 cursor-pointer">
                                                        <span className="material-symbols-outlined text-[16px]">delete</span>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {/* Active Delivery Queue */}
                    {activeDeliveries.length > 0 && (
                        <div className="bg-surface border border-border-subtle rounded-xl p-4 space-y-3">
                            <h3 className="text-sm font-bold text-white">Entregas em Andamento / Prontas para Despacho</h3>
                            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                                {activeDeliveries.map((ord) => (
                                    <div key={ord.id} className="p-3 rounded-xl border border-border-subtle bg-background-dark space-y-2">
                                        <div className="flex items-center justify-between">
                                            <span className="text-xs font-bold text-primary font-mono">#{ord.short_code}</span>
                                            <span className="text-xs font-bold text-emerald-500 font-mono">{formatBRL(ord.total_amount)}</span>
                                        </div>
                                        <p className="text-xs font-semibold text-white truncate">{ord.customer_name}</p>
                                        <p className="text-[11px] text-text-muted truncate">{ord.delivery_address}</p>
                                        {ord.whatsapp_route_url && (
                                            <a
                                                href={ord.whatsapp_route_url}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="h-7 w-full rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-[11px] font-semibold flex items-center justify-center gap-1"
                                            >
                                                <span className="material-symbols-outlined text-[14px]">share_location</span>
                                                Enviar Rota para {ord.courier_name}
                                            </a>
                                        )}
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}
                </div>
            </div>

            {isModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs" onClick={() => setIsModalOpen(false)}>
                    <div className="bg-[#18181F] w-full max-w-md rounded-2xl border border-border-subtle p-5 space-y-4" onClick={(e) => e.stopPropagation()}>
                        <h3 className="text-sm font-bold text-white">{editingId ? 'Editar Entregador' : 'Novo Motoboy'}</h3>
                        <form onSubmit={submit} className="space-y-3">
                            <div>
                                <label className="block text-xs font-semibold text-text-muted mb-1">Nome completo</label>
                                <input type="text" value={data.name} onChange={(e) => setData('name', e.target.value)} required className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-surface text-xs text-white" />
                                {errors.name && <p className="text-red-500 text-xs mt-1">{errors.name}</p>}
                            </div>
                            <div className="grid grid-cols-2 gap-3">
                                <div>
                                    <label className="block text-xs font-semibold text-text-muted mb-1">WhatsApp</label>
                                    <input type="text" value={data.phone} onChange={(e) => setData('phone', e.target.value)} placeholder="(51) 99999-9999" required className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-surface text-xs text-white" />
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold text-text-muted mb-1">Placa</label>
                                    <input type="text" value={data.vehicle_plate} onChange={(e) => setData('vehicle_plate', e.target.value)} placeholder="ABC1D23" className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-surface text-xs text-white" />
                                </div>
                            </div>
                            <div className="grid grid-cols-2 gap-3">
                                <div>
                                    <label className="block text-xs font-semibold text-text-muted mb-1">Diária Fixa (R$)</label>
                                    <input type="number" step="0.01" value={data.daily_rate} onChange={(e) => setData('daily_rate', e.target.value)} className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-surface text-xs text-white font-mono" />
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold text-text-muted mb-1">% da Taxa de Entrega</label>
                                    <input type="number" min="0" max="100" value={data.fee_share_percentage} onChange={(e) => setData('fee_share_percentage', e.target.value)} className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-surface text-xs text-white font-mono" />
                                </div>
                            </div>
                            <div className="flex justify-end gap-2 pt-2">
                                <button type="button" onClick={() => setIsModalOpen(false)} className="h-8 px-3 rounded-lg text-xs text-text-muted cursor-pointer">Cancelar</button>
                                <button type="submit" disabled={processing} className="h-8 px-4 rounded-lg bg-coral-btn pf-keep-white text-white text-xs font-semibold cursor-pointer">Salvar</button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
            <CallCourierModal
                isOpen={callModalOpen}
                onClose={() => {
                    setCallModalOpen(false);
                    setCourierToCall(null);
                }}
                couriers={couriers}
                preselectedCourier={courierToCall}
                activeDeliveryOrders={activeDeliveries}
            />
        </AppLayout>
    );
}

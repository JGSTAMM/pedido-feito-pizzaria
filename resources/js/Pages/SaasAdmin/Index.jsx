import { useMemo, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout';
import { formatPhoneMask } from '@/utils/phoneMask';

const STATUS_META = {
    active: { label: 'Ativo', badge: 'bg-emerald-500/15 text-emerald-500' },
    trial: { label: 'Teste 15d', badge: 'bg-blue-500/15 text-blue-500' },
    past_due: { label: 'Atrasado', badge: 'bg-amber-500/15 text-amber-500' },
    suspended: { label: 'Suspenso', badge: 'bg-red-500/15 text-red-500' },
    cancelled: { label: 'Cancelado', badge: 'bg-slate-500/15 text-text-muted' },
};

const INVOICE_META = {
    pending: { label: 'Pendente', badge: 'bg-amber-500/15 text-amber-500' },
    overdue: { label: 'Vencida', badge: 'bg-red-500/15 text-red-500' },
    paid: { label: 'Paga', badge: 'bg-emerald-500/15 text-emerald-500' },
    cancelled: { label: 'Cancelada', badge: 'bg-slate-500/15 text-text-muted' },
};

function formatBRL(v) {
    return `R$ ${Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

export default function Index({
    tenants = [],
    plans = [],
    invoices = [],
    trialLeads = [],
    kpis = {},
    currentMonth = '',
}) {
    const { flash, errors: pageErrors } = usePage().props;

    const [activeTab, setActiveTab] = useState('tenants');
    const [searchTerm, setSearchTerm] = useState('');
    const [statusFilter, setStatusFilter] = useState('all');
    const [toast, setToast] = useState(flash?.success || null);

    const [isTenantModalOpen, setIsTenantModalOpen] = useState(false);
    const [editingTenant, setEditingTenant] = useState(null);

    const [isInvoiceModalOpen, setIsInvoiceModalOpen] = useState(false);
    const [convertingLead, setConvertingLead] = useState(null);
    const [pixModalInvoice, setPixModalInvoice] = useState(null);
    const [pixModalLoading, setPixModalLoading] = useState(false);
    const [pixModalError, setPixModalError] = useState('');

    const [isPlanModalOpen, setIsPlanModalOpen] = useState(false);
    const [editingPlan, setEditingPlan] = useState(null);

    const notify = (msg) => {
        setToast(msg);
        setTimeout(() => setToast(null), 3500);
    };

    const defaultPlan = plans.find((p) => p.is_active) || plans[0] || null;

    // ── Tenant Form ──
    const tenantForm = useForm({
        restaurant_name: '',
        cnpj_cpf: '',
        segment: 'Restaurante / Pizzaria',
        city: '',
        state: 'RS',
        menu_url: '/menu',
        owner_name: '',
        owner_email: '',
        owner_phone: '',
        owner_password: '',
        saas_plan_id: defaultPlan?.id || '',
        monthly_fee: defaultPlan?.monthly_price ?? 149.9,
        billing_day: 10,
        grace_period_days: 5,
        ai_monthly_message_limit: 1000,
        subscription_status: 'active',
        next_due_date: '',
        show_in_carousel: true,
        create_first_invoice: true,
        notes: '',
    });

    const openTenantModal = (tenant = null) => {
        tenantForm.clearErrors();
        if (tenant) {
            setEditingTenant(tenant);
            tenantForm.setData({
                restaurant_name: tenant.restaurant_name || '',
                cnpj_cpf: tenant.cnpj_cpf || '',
                segment: tenant.segment || '',
                city: tenant.city || '',
                state: tenant.state || '',
                menu_url: tenant.menu_url || '/menu',
                owner_name: tenant.owner_name || '',
                owner_email: tenant.owner_email || '',
                owner_phone: tenant.owner_phone_formatted || formatPhoneMask(tenant.owner_phone || ''),
                owner_password: '',
                saas_plan_id: tenant.saas_plan_id || defaultPlan?.id || '',
                monthly_fee: tenant.monthly_fee ?? 0,
                billing_day: tenant.billing_day ?? 10,
                grace_period_days: tenant.grace_period_days ?? 5,
                ai_monthly_message_limit: tenant.ai_monthly_message_limit ?? 1000,
                subscription_status: tenant.subscription_status || 'active',
                next_due_date: tenant.next_due_date || '',
                show_in_carousel: Boolean(tenant.show_in_carousel),
                create_first_invoice: false,
                notes: tenant.notes || '',
            });
        } else {
            setEditingTenant(null);
            tenantForm.setData({
                restaurant_name: '',
                cnpj_cpf: '',
                segment: 'Restaurante / Pizzaria',
                city: '',
                state: 'RS',
                menu_url: '/menu',
                owner_name: '',
                owner_email: '',
                owner_phone: '',
                owner_password: '',
                saas_plan_id: defaultPlan?.id || '',
                monthly_fee: defaultPlan?.monthly_price ?? 149.9,
                billing_day: 10,
                grace_period_days: 5,
                ai_monthly_message_limit: 1000,
                subscription_status: 'active',
                next_due_date: '',
                show_in_carousel: true,
                create_first_invoice: true,
                notes: '',
            });
        }
        setIsTenantModalOpen(true);
    };

    const submitTenant = (e) => {
        e.preventDefault();
        if (editingTenant) {
            tenantForm.put(`/saas-admin/tenants/${editingTenant.id}`, {
                preserveScroll: true,
                onSuccess: () => {
                    setIsTenantModalOpen(false);
                    notify('Cliente SaaS atualizado com sucesso!');
                },
            });
        } else {
            tenantForm.post('/saas-admin/tenants', {
                preserveScroll: true,
                onSuccess: () => {
                    setIsTenantModalOpen(false);
                    notify('Cliente cadastrado e acesso criado!');
                },
            });
        }
    };

    const handlePlanSelectChange = (planId) => {
        const found = plans.find((p) => p.id === planId);
        tenantForm.setData((prev) => ({
            ...prev,
            saas_plan_id: planId,
            monthly_fee: found ? found.monthly_price : prev.monthly_fee,
        }));
    };

    const handleToggleSuspension = (tenant) => {
        const msg = tenant.subscription_status === 'suspended'
            ? `Reativar acesso de ${tenant.restaurant_name}?`
            : `Suspender acesso de ${tenant.restaurant_name}? O painel do cliente será redirecionado para a tela de regularização.`;
        if (!confirm(msg)) return;
        router.patch(`/saas-admin/tenants/${tenant.id}/toggle-suspension`, {}, {
            preserveScroll: true,
            onSuccess: () => notify('Status da assinatura atualizado!'),
        });
    };

    const handleDeleteTenant = (tenant) => {
        if (!confirm(`Remover ${tenant.restaurant_name} da lista de clientes SaaS?`)) return;
        router.delete(`/saas-admin/tenants/${tenant.id}`, {
            preserveScroll: true,
            onSuccess: () => notify('Cliente removido!'),
        });
    };

    // ── Invoices ──
    const invoiceForm = useForm({
        saas_tenant_id: tenants[0]?.id || '',
        reference_month: currentMonth || new Date().toISOString().slice(0, 7),
        amount: tenants[0]?.monthly_fee ?? 149.9,
        due_date: new Date().toISOString().slice(0, 10),
        payment_method: 'pix',
        notes: '',
    });

    const openInvoiceModal = () => {
        const first = tenants[0] || null;
        const suggested = first?.billing_snapshot?.suggested_fee ?? first?.monthly_fee ?? 120;
        invoiceForm.setData({
            saas_tenant_id: first?.id || '',
            reference_month: currentMonth || new Date().toISOString().slice(0, 7),
            amount: suggested,
            due_date: new Date().toISOString().slice(0, 10),
            payment_method: 'pix',
            notes: first?.billing_snapshot?.notes || '',
        });
        setIsInvoiceModalOpen(true);
    };

    const handleOpenInvoicePix = async (inv) => {
        setPixModalError('');
        if (inv.pix_qr_code) {
            setPixModalInvoice({
                ...inv,
                qr_code: inv.pix_qr_code,
                qr_code_base64: inv.pix_qr_code_base64,
            });
            return;
        }
        setPixModalInvoice({ ...inv, qr_code: null, qr_code_base64: null });
        setPixModalLoading(true);
        try {
            const { data } = await axios.post(`/saas-admin/invoices/${inv.id}/generate-pix`);
            if (data?.success && data?.data) {
                setPixModalInvoice({
                    ...inv,
                    qr_code: data.data.qr_code,
                    qr_code_base64: data.data.qr_code_base64,
                });
            } else {
                setPixModalError(data?.error || 'Não foi possível gerar o PIX para esta fatura.');
            }
        } catch (err) {
            setPixModalError(err?.response?.data?.error || 'Gateway PIX SaaS (MERCADOPAGO_ACCESS_TOKEN no .env) indisponível.');
        } finally {
            setPixModalLoading(false);
        }
    };

    const submitInvoice = (e) => {
        e.preventDefault();
        invoiceForm.post('/saas-admin/invoices', {
            preserveScroll: true,
            onSuccess: () => {
                setIsInvoiceModalOpen(false);
                notify('Mensalidade lançada!');
            },
        });
    };

    const handleMarkInvoicePaid = (invoiceId) => {
        router.post(`/saas-admin/invoices/${invoiceId}/mark-paid`, { payment_method: 'pix' }, {
            preserveScroll: true,
            onSuccess: () => notify('Pagamento confirmado e assinatura renovada!'),
        });
    };

    const handleGenerateBatch = () => {
        router.post('/saas-admin/invoices/batch', { reference_month: currentMonth, pricing_mode: 'revenue_auto' }, {
            preserveScroll: true,
            onSuccess: () => notify('Lote mensal calculado pelo faturamento (Plano Único)!'),
        });
    };

    // ── Lead Conversion ──
    const convertForm = useForm({
        saas_plan_id: defaultPlan?.id || '',
        monthly_fee: defaultPlan?.monthly_price ?? 149.9,
        billing_day: 10,
        owner_password: '',
    });

    const openConvertLead = (lead) => {
        setConvertingLead(lead);
        convertForm.setData({
            saas_plan_id: defaultPlan?.id || '',
            monthly_fee: defaultPlan?.monthly_price ?? 149.9,
            billing_day: 10,
            owner_password: '',
        });
    };

    const submitConvertLead = (e) => {
        e.preventDefault();
        if (!convertingLead) return;
        convertForm.post(`/saas-admin/leads/${convertingLead.id}/convert`, {
            preserveScroll: true,
            onSuccess: () => {
                setConvertingLead(null);
                notify('Lead convertido em cliente (15 dias grátis)!');
            },
        });
    };

    // ── Plans ──
    const planForm = useForm({
        name: '',
        description: '',
        monthly_price: 199.9,
        trial_days: 15,
        max_users: '',
        features_text: '',
        sort_order: plans.length + 1,
    });

    const openPlanModal = (plan = null) => {
        planForm.clearErrors();
        if (plan) {
            setEditingPlan(plan);
            planForm.setData({
                name: plan.name || '',
                description: plan.description || '',
                monthly_price: plan.monthly_price ?? 0,
                trial_days: plan.trial_days ?? 15,
                max_users: plan.max_users ?? '',
                features_text: Array.isArray(plan.features) ? plan.features.join('\n') : '',
                sort_order: plan.sort_order ?? 1,
            });
        } else {
            setEditingPlan(null);
            planForm.setData({
                name: '',
                description: '',
                monthly_price: 199.9,
                trial_days: 15,
                max_users: '',
                features_text: '',
                sort_order: plans.length + 1,
            });
        }
        setIsPlanModalOpen(true);
    };

    const submitPlan = (e) => {
        e.preventDefault();
        if (editingPlan) {
            planForm.put(`/saas-admin/plans/${editingPlan.id}`, {
                preserveScroll: true,
                onSuccess: () => {
                    setIsPlanModalOpen(false);
                    notify('Plano mensal atualizado!');
                },
            });
        } else {
            planForm.post('/saas-admin/plans', {
                preserveScroll: true,
                onSuccess: () => {
                    setIsPlanModalOpen(false);
                    notify('Plano mensal criado!');
                },
            });
        }
    };

    const filteredTenants = useMemo(() => {
        const q = searchTerm.trim().toLowerCase();
        return tenants.filter((t) => {
            if (q) {
                const hay = `${t.restaurant_name} ${t.owner_name} ${t.owner_email} ${t.owner_phone || ''} ${t.cnpj_cpf || ''}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            if (statusFilter === 'overdue') return t.is_overdue || t.is_blocked;
            if (statusFilter !== 'all') return t.subscription_status === statusFilter;
            return true;
        });
    }, [tenants, searchTerm, statusFilter]);

    const buildChargeWhatsappUrl = (phone, restaurantName, amount, dueHuman) => {
        const clean = String(phone || '').replace(/\D/g, '');
        if (!clean) return null;
        const full = clean.startsWith('55') ? clean : `55${clean}`;
        const text = encodeURIComponent(
            `Olá! Passando para lembrar da mensalidade Pedido Feito de ${restaurantName} no valor de ${formatBRL(amount)}${dueHuman ? ` (vencimento ${dueHuman})` : ''}. Precisa da chave PIX ou QR Code?`
        );
        return `https://wa.me/${full}?text=${text}`;
    };

    return (
        <AppLayout>
            <Head title="Painel Master SaaS — Clientes Mensais Pedido Feito" />

            {toast && (
                <div className="fixed top-6 right-6 z-50 flex items-center gap-2.5 bg-surface-card border border-emerald-500/40 text-emerald-500 px-5 py-3.5 rounded-xl shadow-2xl">
                    <span className="material-symbols-outlined text-[18px]">check_circle</span>
                    <span className="font-semibold text-xs">{toast}</span>
                </div>
            )}

            {pageErrors?.error && (
                <div className="fixed top-6 right-6 z-50 flex items-center gap-2.5 bg-surface-card border border-red-500/40 text-red-500 px-5 py-3.5 rounded-xl shadow-2xl">
                    <span className="material-symbols-outlined text-[18px]">error</span>
                    <span className="font-semibold text-xs">{pageErrors.error}</span>
                </div>
            )}

            <div className="flex-1 overflow-y-auto">
                {/* Header */}
                <div className="border-b border-border-subtle px-6 py-4 sticky top-0 z-10 bg-surface">
                    <div className="max-w-7xl mx-auto flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div className="flex items-center gap-3">
                            <div className="w-10 h-10 rounded-xl bg-purple-600/15 flex items-center justify-center text-purple-500 shrink-0">
                                <span className="material-symbols-outlined text-[22px]">domain</span>
                            </div>
                            <div>
                                <h1 className="text-white text-lg font-bold tracking-tight">
                                    Painel Master SaaS — Clientes Mensais
                                </h1>
                                <p className="text-text-muted text-xs">
                                    Gerencie assinantes, mensalidades, vencimentos, bloqueios automáticos, leads do site e planos recorrentes.
                                </p>
                            </div>
                        </div>

                        <div className="flex items-center gap-2">
                            <button
                                type="button"
                                onClick={() => openTenantModal()}
                                className="h-9 px-4 bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold rounded-xl inline-flex items-center gap-1.5 shadow-sm cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[17px]">add_business</span>
                                Novo Cliente Mensal
                            </button>
                        </div>
                    </div>
                </div>

                <div className="max-w-7xl mx-auto p-6 space-y-6">
                    {/* 6 Real SaaS KPIs */}
                    <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3.5">
                        <div className="bg-surface-card border border-border-subtle rounded-2xl p-4">
                            <p className="text-[10.5px] font-bold text-text-muted uppercase tracking-wider">MRR Ativo</p>
                            <p className="text-xl font-black text-purple-500 mt-1 font-mono">{formatBRL(kpis.mrr)}</p>
                        </div>
                        <div className="bg-surface-card border border-border-subtle rounded-2xl p-4">
                            <p className="text-[10.5px] font-bold text-text-muted uppercase tracking-wider">Clientes Ativos</p>
                            <p className="text-xl font-black text-emerald-500 mt-1">{kpis.active_tenants ?? 0}</p>
                        </div>
                        <div className="bg-surface-card border border-border-subtle rounded-2xl p-4">
                            <p className="text-[10.5px] font-bold text-text-muted uppercase tracking-wider">Em Teste (15d)</p>
                            <p className="text-xl font-black text-blue-500 mt-1">{kpis.trial_tenants ?? 0}</p>
                        </div>
                        <div className="bg-surface-card border border-border-subtle rounded-2xl p-4">
                            <p className="text-[10.5px] font-bold text-text-muted uppercase tracking-wider">Atrasados / Bloq.</p>
                            <p className="text-xl font-black text-red-500 mt-1">{kpis.overdue_or_blocked ?? 0}</p>
                        </div>
                        <div className="bg-surface-card border border-border-subtle rounded-2xl p-4">
                            <p className="text-[10.5px] font-bold text-text-muted uppercase tracking-wider">Recebido no Mês</p>
                            <p className="text-xl font-black text-white mt-1 font-mono">{formatBRL(kpis.month_received)}</p>
                        </div>
                        <div className="bg-surface-card border border-border-subtle rounded-2xl p-4">
                            <p className="text-[10.5px] font-bold text-text-muted uppercase tracking-wider">Novos Leads</p>
                            <p className="text-xl font-black text-amber-500 mt-1">{kpis.new_leads ?? 0}</p>
                        </div>
                    </div>

                    {/* Tabs */}
                    <div className="flex flex-wrap items-center gap-2 border-b border-border-subtle pb-3">
                        <button
                            type="button"
                            onClick={() => setActiveTab('tenants')}
                            className={`h-9 px-4 rounded-xl text-xs font-bold inline-flex items-center gap-2 cursor-pointer ${
                                activeTab === 'tenants'
                                    ? 'bg-purple-600 pf-keep-white text-white shadow-sm'
                                    : 'bg-surface-card border border-border-subtle text-text-muted hover:text-white'
                            }`}
                        >
                            <span className="material-symbols-outlined text-[16px]">store</span>
                            Clientes & Assinaturas ({tenants.length})
                        </button>
                        <button
                            type="button"
                            onClick={() => setActiveTab('invoices')}
                            className={`h-9 px-4 rounded-xl text-xs font-bold inline-flex items-center gap-2 cursor-pointer ${
                                activeTab === 'invoices'
                                    ? 'bg-purple-600 pf-keep-white text-white shadow-sm'
                                    : 'bg-surface-card border border-border-subtle text-text-muted hover:text-white'
                            }`}
                        >
                            <span className="material-symbols-outlined text-[16px]">receipt_long</span>
                            Mensalidades & Cobranças ({invoices.length})
                        </button>
                        <button
                            type="button"
                            onClick={() => setActiveTab('leads')}
                            className={`h-9 px-4 rounded-xl text-xs font-bold inline-flex items-center gap-2 cursor-pointer ${
                                activeTab === 'leads'
                                    ? 'bg-purple-600 pf-keep-white text-white shadow-sm'
                                    : 'bg-surface-card border border-border-subtle text-text-muted hover:text-white'
                            }`}
                        >
                            <span className="material-symbols-outlined text-[16px]">rocket_launch</span>
                            Leads Teste Grátis ({trialLeads.length})
                        </button>
                        <button
                            type="button"
                            onClick={() => setActiveTab('plans')}
                            className={`h-9 px-4 rounded-xl text-xs font-bold inline-flex items-center gap-2 cursor-pointer ${
                                activeTab === 'plans'
                                    ? 'bg-purple-600 pf-keep-white text-white shadow-sm'
                                    : 'bg-surface-card border border-border-subtle text-text-muted hover:text-white'
                            }`}
                        >
                            <span className="material-symbols-outlined text-[16px]">sell</span>
                            Planos Mensais ({plans.length})
                        </button>
                    </div>

                    {/* Tab 1: Clients & Subscriptions */}
                    {activeTab === 'tenants' && (
                        <div className="space-y-4">
                            <div className="flex flex-col md:flex-row gap-3">
                                <div className="relative flex-1">
                                    <span className="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-text-muted text-[18px]">search</span>
                                    <input
                                        type="text"
                                        value={searchTerm}
                                        onChange={(e) => setSearchTerm(e.target.value)}
                                        placeholder="Buscar por restaurante, dono, e-mail, celular ou CNPJ..."
                                        className="w-full h-10 bg-surface-card border border-border-subtle rounded-xl pl-10 pr-4 text-xs text-white focus:outline-none focus:border-purple-500"
                                    />
                                </div>
                                <select
                                    value={statusFilter}
                                    onChange={(e) => setStatusFilter(e.target.value)}
                                    className="h-10 px-3 bg-surface-card border border-border-subtle rounded-xl text-xs text-white focus:outline-none focus:border-purple-500 cursor-pointer"
                                >
                                    <option value="all">Todos os Status</option>
                                    <option value="active">Somente Ativos</option>
                                    <option value="trial">Em Teste (15 dias)</option>
                                    <option value="overdue">Vencidos / Atrasados</option>
                                    <option value="suspended">Suspensos</option>
                                </select>
                            </div>

                            <div className="bg-surface-card border border-border-subtle rounded-2xl overflow-hidden shadow-sm">
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left border-collapse min-w-[920px]">
                                        <thead>
                                            <tr className="border-b border-border-subtle bg-surface">
                                                <th className="px-5 py-3.5 text-[11px] font-bold text-text-muted uppercase tracking-wider">Restaurante</th>
                                                <th className="px-5 py-3.5 text-[11px] font-bold text-text-muted uppercase tracking-wider">Dono & Acesso</th>
                                                <th className="px-5 py-3.5 text-[11px] font-bold text-text-muted uppercase tracking-wider">Plano & Mensalidade</th>
                                                <th className="px-5 py-3.5 text-[11px] font-bold text-text-muted uppercase tracking-wider">Vencimento</th>
                                                <th className="px-5 py-3.5 text-[11px] font-bold text-text-muted uppercase tracking-wider">Status</th>
                                                <th className="px-5 py-3.5 text-[11px] font-bold text-text-muted uppercase tracking-wider text-right">Ações</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border-subtle">
                                            {filteredTenants.map((tenant) => {
                                                const st = STATUS_META[tenant.subscription_status] || STATUS_META.active;
                                                const waUrl = buildChargeWhatsappUrl(
                                                    tenant.owner_phone,
                                                    tenant.restaurant_name,
                                                    tenant.monthly_fee,
                                                    tenant.next_due_human
                                                );

                                                return (
                                                    <tr key={tenant.id} className="hover:bg-surface-hover transition-colors">
                                                        <td className="px-5 py-4">
                                                            <p className="text-sm font-bold text-white">{tenant.restaurant_name}</p>
                                                            <a
                                                                href={`/${tenant.slug}`}
                                                                target="_blank"
                                                                rel="noopener noreferrer"
                                                                className="text-[11px] font-mono text-purple-400 hover:underline inline-flex items-center gap-1"
                                                            >
                                                                /{tenant.slug}
                                                                <span className="material-symbols-outlined text-[12px]">open_in_new</span>
                                                            </a>
                                                            <p className="text-[11px] text-text-muted">
                                                                {[tenant.city, tenant.state].filter(Boolean).join(' - ') || 'Brasil'}
                                                                {tenant.cnpj_cpf ? ` · ${tenant.cnpj_cpf}` : ''}
                                                            </p>
                                                            {tenant.show_in_carousel && (
                                                                <span className="inline-block mt-1 px-2 py-0.5 rounded-full bg-purple-500/15 text-purple-400 text-[10px] font-semibold">
                                                                    Na vitrine pública
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td className="px-5 py-4 space-y-0.5">
                                                            <p className="text-xs font-semibold text-white">{tenant.owner_name}</p>
                                                            <p className="text-[11px] text-text-muted">{tenant.owner_email}</p>
                                                            <p className="text-[11px] text-text-muted">{tenant.owner_phone_formatted || 'Sem celular'}</p>
                                                        </td>
                                                        <td className="px-5 py-4">
                                                            <p className="text-xs font-bold text-white">{tenant.plan_name}</p>
                                                            <p className="text-xs font-mono font-bold text-emerald-500">{formatBRL(tenant.monthly_fee)}/mês</p>
                                                            <p className="text-[10.5px] text-text-muted">
                                                                Dia {tenant.billing_day} · +{tenant.grace_period_days}d · IA {tenant.ai_messages_used_month ?? 0}/{tenant.ai_monthly_message_limit ?? 1000}
                                                            </p>
                                                            {tenant.billing_snapshot && (
                                                                <p className="text-[10px] text-purple-400 font-mono mt-0.5" title={tenant.billing_snapshot.notes}>
                                                                    Sugerido: {formatBRL(tenant.billing_snapshot.suggested_fee)} (Fat. {formatBRL(tenant.billing_snapshot.measured_revenue || tenant.billing_snapshot.current_month_revenue)})
                                                                </p>
                                                            )}
                                                        </td>
                                                        <td className="px-5 py-4">
                                                            <p className="text-xs font-semibold text-white">{tenant.next_due_human || tenant.trial_ends_human || '—'}</p>
                                                            {tenant.days_overdue > 0 && (
                                                                <span className="inline-block mt-1 px-2 py-0.5 rounded-full bg-red-500/15 text-red-500 text-[10px] font-bold">
                                                                    {tenant.days_overdue} dia(s) atrasado
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td className="px-5 py-4">
                                                            <span className={`inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-bold ${st.badge}`}>
                                                                {st.label}
                                                            </span>
                                                        </td>
                                                        <td className="px-5 py-4 text-right">
                                                            <div className="flex items-center justify-end gap-1.5">
                                                                <button
                                                                    type="button"
                                                                    onClick={() => router.post(`/saas-admin/tenants/${tenant.id}/impersonate`)}
                                                                    className="h-8 px-2.5 rounded-lg bg-purple-600/20 hover:bg-purple-600 text-purple-300 hover:text-white border border-purple-500/30 text-[11px] font-bold inline-flex items-center gap-1 cursor-pointer transition-colors"
                                                                    title={`Acessar painel administrativo de ${tenant.restaurant_name} (Modo Suporte)`}
                                                                >
                                                                    <span className="material-symbols-outlined text-[15px]">login</span>
                                                                    Painel
                                                                </button>
                                                                {tenant.open_invoice && (
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => handleMarkInvoicePaid(tenant.open_invoice.id)}
                                                                        className="h-8 px-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-[11px] font-bold inline-flex items-center gap-1 cursor-pointer"
                                                                        title="Dar baixa na mensalidade aberta"
                                                                    >
                                                                        <span className="material-symbols-outlined text-[15px]">paid</span>
                                                                        Baixar
                                                                    </button>
                                                                )}
                                                                {waUrl && (
                                                                    <a
                                                                        href={waUrl}
                                                                        target="_blank"
                                                                        rel="noopener noreferrer"
                                                                        className="w-8 h-8 rounded-lg bg-surface hover:bg-emerald-500/15 text-emerald-500 border border-border-subtle flex items-center justify-center"
                                                                        title="Cobrar / falar no WhatsApp"
                                                                    >
                                                                        <span className="material-symbols-outlined text-[16px]">chat</span>
                                                                    </a>
                                                                )}
                                                                <button
                                                                    type="button"
                                                                    onClick={() => openTenantModal(tenant)}
                                                                    className="w-8 h-8 rounded-lg bg-surface hover:bg-surface-hover text-text-muted hover:text-white border border-border-subtle flex items-center justify-center cursor-pointer"
                                                                    title="Editar assinatura e acesso"
                                                                >
                                                                    <span className="material-symbols-outlined text-[16px]">edit</span>
                                                                </button>
                                                                <button
                                                                    type="button"
                                                                    onClick={() => handleToggleSuspension(tenant)}
                                                                    className={`w-8 h-8 rounded-lg bg-surface border border-border-subtle flex items-center justify-center cursor-pointer ${
                                                                        tenant.subscription_status === 'suspended'
                                                                            ? 'text-emerald-500 hover:bg-emerald-500/15'
                                                                            : 'text-amber-500 hover:bg-amber-500/15'
                                                                    }`}
                                                                    title={tenant.subscription_status === 'suspended' ? 'Liberar acesso' : 'Suspender acesso'}
                                                                >
                                                                    <span className="material-symbols-outlined text-[16px]">
                                                                        {tenant.subscription_status === 'suspended' ? 'lock_open' : 'block'}
                                                                    </span>
                                                                </button>
                                                                <button
                                                                    type="button"
                                                                    onClick={() => handleDeleteTenant(tenant)}
                                                                    className="w-8 h-8 rounded-lg bg-surface hover:bg-red-500/15 text-text-muted hover:text-red-500 border border-border-subtle flex items-center justify-center cursor-pointer"
                                                                    title="Remover cliente"
                                                                >
                                                                    <span className="material-symbols-outlined text-[16px]">delete</span>
                                                                </button>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                            {filteredTenants.length === 0 && (
                                                <tr>
                                                    <td colSpan="6" className="px-6 py-12 text-center text-sm text-text-muted">
                                                        Nenhum cliente encontrado. Clique em "Novo Cliente Mensal" para cadastrar o próximo restaurante.
                                                    </td>
                                                </tr>
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    )}

                    {/* Tab 2: Invoices */}
                    {activeTab === 'invoices' && (
                        <div className="space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <p className="text-xs text-text-muted">
                                    Controle todas as mensalidades geradas e confirme baixas para renovar o próximo vencimento automaticamente.
                                </p>
                                <div className="flex items-center gap-2">
                                    <button
                                        type="button"
                                        onClick={handleGenerateBatch}
                                        className="h-9 px-3.5 rounded-xl bg-surface-card border border-border-subtle hover:border-purple-500 text-xs font-bold text-white inline-flex items-center gap-1.5 cursor-pointer"
                                    >
                                        <span className="material-symbols-outlined text-[16px] text-purple-500">autorenew</span>
                                        Gerar Lote ({currentMonth})
                                    </button>
                                    <button
                                        type="button"
                                        onClick={openInvoiceModal}
                                        className="h-9 px-3.5 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer"
                                    >
                                        <span className="material-symbols-outlined text-[16px]">add</span>
                                        Lançar Mensalidade
                                    </button>
                                </div>
                            </div>

                            <div className="bg-surface-card border border-border-subtle rounded-2xl overflow-hidden">
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left border-collapse min-w-[780px]">
                                        <thead>
                                            <tr className="border-b border-border-subtle bg-surface">
                                                <th className="px-5 py-3 text-[11px] font-bold text-text-muted uppercase">Ref.</th>
                                                <th className="px-5 py-3 text-[11px] font-bold text-text-muted uppercase">Cliente</th>
                                                <th className="px-5 py-3 text-[11px] font-bold text-text-muted uppercase">Valor</th>
                                                <th className="px-5 py-3 text-[11px] font-bold text-text-muted uppercase">Vencimento</th>
                                                <th className="px-5 py-3 text-[11px] font-bold text-text-muted uppercase">Status</th>
                                                <th className="px-5 py-3 text-[11px] font-bold text-text-muted uppercase text-right">Ações</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border-subtle">
                                            {invoices.map((inv) => {
                                                const meta = INVOICE_META[inv.status] || INVOICE_META.pending;
                                                return (
                                                    <tr key={inv.id} className="hover:bg-surface-hover">
                                                        <td className="px-5 py-3.5 text-xs font-mono font-bold text-white">{inv.reference_month}</td>
                                                        <td className="px-5 py-3.5 text-xs font-semibold text-white">
                                                            {inv.restaurant_name}
                                                            {inv.notes && <span className="block text-[10px] text-text-muted font-normal mt-0.5">{inv.notes}</span>}
                                                        </td>
                                                        <td className="px-5 py-3.5 text-xs font-mono font-bold text-emerald-500">{formatBRL(inv.amount)}</td>
                                                        <td className="px-5 py-3.5 text-xs text-text-muted">
                                                            {inv.due_human}
                                                            {inv.paid_human && <span className="block text-[10.5px] text-emerald-500">Pago em {inv.paid_human}</span>}
                                                        </td>
                                                        <td className="px-5 py-3.5">
                                                            <span className={`px-2.5 py-0.5 rounded-full text-[11px] font-bold ${meta.badge}`}>{meta.label}</span>
                                                        </td>
                                                        <td className="px-5 py-3.5 text-right">
                                                            {['pending', 'overdue'].includes(inv.status) && (
                                                                <div className="inline-flex items-center gap-1.5">
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => handleOpenInvoicePix(inv)}
                                                                        className="h-8 px-2.5 rounded-lg bg-purple-600/20 hover:bg-purple-600 text-purple-300 hover:text-white border border-purple-500/30 text-[11px] font-bold inline-flex items-center gap-1 cursor-pointer transition-colors"
                                                                        title="Gerar ou copiar QR Code PIX da mensalidade"
                                                                    >
                                                                        <span className="material-symbols-outlined text-[14px]">qr_code_2</span>
                                                                        PIX
                                                                    </button>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => handleMarkInvoicePaid(inv.id)}
                                                                        className="h-8 px-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-[11px] font-bold cursor-pointer"
                                                                    >
                                                                        Confirmar Pago
                                                                    </button>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => router.patch(`/saas-admin/invoices/${inv.id}/cancel`)}
                                                                        className="h-8 px-2.5 rounded-lg border border-border-subtle text-[11px] text-text-muted hover:text-red-500 cursor-pointer"
                                                                    >
                                                                        Cancelar
                                                                    </button>
                                                                </div>
                                                            )}
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                            {invoices.length === 0 && (
                                                <tr>
                                                    <td colSpan="6" className="px-6 py-10 text-center text-sm text-text-muted">
                                                        Nenhuma mensalidade registrada ainda.
                                                    </td>
                                                </tr>
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    )}

                    {/* Tab 3: Leads from Landing Page */}
                    {activeTab === 'leads' && (
                        <div className="bg-surface-card border border-border-subtle rounded-2xl overflow-hidden">
                            <div className="overflow-x-auto">
                                <table className="w-full text-left border-collapse min-w-[780px]">
                                    <thead>
                                        <tr className="border-b border-border-subtle bg-surface">
                                            <th className="px-5 py-3 text-[11px] font-bold text-text-muted uppercase">Restaurante / Lead</th>
                                            <th className="px-5 py-3 text-[11px] font-bold text-text-muted uppercase">Contato</th>
                                            <th className="px-5 py-3 text-[11px] font-bold text-text-muted uppercase">Faturamento Est.</th>
                                            <th className="px-5 py-3 text-[11px] font-bold text-text-muted uppercase">Data</th>
                                            <th className="px-5 py-3 text-[11px] font-bold text-text-muted uppercase text-right">Ação</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border-subtle">
                                        {trialLeads.map((lead) => (
                                            <tr key={lead.id} className="hover:bg-surface-hover">
                                                <td className="px-5 py-3.5">
                                                    <div className="flex items-center gap-1.5 flex-wrap">
                                                        <p className="text-xs font-bold text-white">{lead.restaurant_name}</p>
                                                        {lead.source && (
                                                            <span className="px-1.5 py-0.2 rounded bg-purple-500/15 text-purple-300 text-[9px] font-bold uppercase">
                                                                {lead.source}
                                                            </span>
                                                        )}
                                                    </div>
                                                    <p className="text-[11px] text-text-muted">{lead.name}{lead.city ? ` · ${lead.city}` : ''}</p>
                                                </td>
                                                <td className="px-5 py-3.5 text-xs text-text-muted">
                                                    <p className="text-white">{lead.email || '—'}</p>
                                                    <p>{lead.phone_formatted || lead.phone}</p>
                                                </td>
                                                <td className="px-5 py-3.5 text-xs text-text-muted">{lead.monthly_revenue || '—'}</td>
                                                <td className="px-5 py-3.5 text-xs text-text-muted">{lead.created_human}</td>
                                                <td className="px-5 py-3.5 text-right">
                                                    {lead.converted_tenant_id ? (
                                                        <span className="px-2.5 py-1 rounded-full bg-emerald-500/15 text-emerald-500 text-[11px] font-bold">
                                                            Convertido
                                                        </span>
                                                    ) : (
                                                        <button
                                                            type="button"
                                                            onClick={() => openConvertLead(lead)}
                                                            className="h-8 px-3 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-[11px] font-bold cursor-pointer"
                                                        >
                                                            Aprovar & Criar Acesso (15d)
                                                        </button>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                        {trialLeads.length === 0 && (
                                            <tr>
                                                <td colSpan="5" className="px-6 py-10 text-center text-sm text-text-muted">
                                                    Nenhum lead aguardando atendimento no momento.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    {/* Tab 4: Monthly Plans */}
                    {activeTab === 'plans' && (
                        <div className="space-y-4">
                            <div className="flex justify-end">
                                <button
                                    type="button"
                                    onClick={() => openPlanModal()}
                                    className="h-9 px-4 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer"
                                >
                                    <span className="material-symbols-outlined text-[16px]">add</span>
                                    Novo Plano Mensal
                                </button>
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                                {plans.map((plan) => (
                                    <div key={plan.id} className="bg-surface-card border border-border-subtle rounded-2xl p-5 flex flex-col justify-between gap-4">
                                        <div className="space-y-2">
                                            <div className="flex items-center justify-between gap-2">
                                                <h3 className="text-base font-bold text-white">{plan.name}</h3>
                                                <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${plan.is_active ? 'bg-emerald-500/15 text-emerald-500' : 'bg-slate-500/15 text-text-muted'}`}>
                                                    {plan.is_active ? 'Ativo' : 'Pausado'}
                                                </span>
                                            </div>
                                            <p className="text-2xl font-black text-purple-500 font-mono">
                                                {formatBRL(plan.monthly_price)}
                                                <span className="text-xs font-normal text-text-muted"> /mês</span>
                                            </p>
                                            <p className="text-xs text-text-muted">{plan.description}</p>
                                            {Array.isArray(plan.features) && plan.features.length > 0 && (
                                                <ul className="space-y-1 pt-2 text-xs text-white/90">
                                                    {plan.features.map((feat, i) => (
                                                        <li key={i} className="flex items-center gap-1.5">
                                                            <span className="material-symbols-outlined text-[14px] text-emerald-500">check</span>
                                                            <span>{feat}</span>
                                                        </li>
                                                    ))}
                                                </ul>
                                            )}
                                        </div>

                                        <div className="flex items-center justify-between pt-3 border-t border-border-subtle">
                                            <span className="text-[11px] text-text-muted">{plan.tenants_count ?? 0} cliente(s)</span>
                                            <div className="flex items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    onClick={() => router.patch(`/saas-admin/plans/${plan.id}/toggle`)}
                                                    className="h-8 px-2.5 rounded-lg border border-border-subtle text-xs text-text-muted hover:text-white cursor-pointer"
                                                >
                                                    {plan.is_active ? 'Pausar' : 'Ativar'}
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => openPlanModal(plan)}
                                                    className="h-8 px-3 rounded-lg bg-surface hover:bg-surface-hover border border-border-subtle text-xs font-semibold text-white cursor-pointer"
                                                >
                                                    Editar
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}
                </div>
            </div>

            {/* Tenant Modal */}
            {isTenantModalOpen && (
                <div className="fixed inset-0 z-[100] flex items-center justify-center p-4">
                    <div className="absolute inset-0 bg-black/75 backdrop-blur-xs" onClick={() => setIsTenantModalOpen(false)} />
                    <div className="relative w-full max-w-2xl bg-surface-card border border-border-subtle rounded-2xl shadow-2xl overflow-hidden max-h-[92vh] flex flex-col">
                        <div className="px-6 py-4 border-b border-border-subtle flex items-center justify-between bg-surface">
                            <h3 className="text-base font-bold text-white">
                                {editingTenant ? `Editar Cliente: ${editingTenant.restaurant_name}` : 'Novo Cliente Mensal Pedido Feito'}
                            </h3>
                            <button type="button" onClick={() => setIsTenantModalOpen(false)} className="text-text-muted hover:text-white cursor-pointer">
                                <span className="material-symbols-outlined">close</span>
                            </button>
                        </div>

                        <form onSubmit={submitTenant} className="p-6 space-y-4 overflow-y-auto">
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Restaurante / Pizzaria</label>
                                    <input
                                        type="text"
                                        value={tenantForm.data.restaurant_name}
                                        onChange={(e) => tenantForm.setData('restaurant_name', e.target.value)}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white"
                                        required
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase mb-1 block">CNPJ / CPF</label>
                                    <input
                                        type="text"
                                        value={tenantForm.data.cnpj_cpf}
                                        onChange={(e) => tenantForm.setData('cnpj_cpf', e.target.value)}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white"
                                        placeholder="00.000.000/0001-00"
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Responsável</label>
                                    <input
                                        type="text"
                                        value={tenantForm.data.owner_name}
                                        onChange={(e) => tenantForm.setData('owner_name', e.target.value)}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white"
                                        required
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase mb-1 block">E-mail de Login</label>
                                    <input
                                        type="email"
                                        value={tenantForm.data.owner_email}
                                        onChange={(e) => tenantForm.setData('owner_email', e.target.value)}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white"
                                        required
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Celular (Login / WhatsApp)</label>
                                    <input
                                        type="tel"
                                        value={tenantForm.data.owner_phone}
                                        onChange={(e) => tenantForm.setData('owner_phone', formatPhoneMask(e.target.value))}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white"
                                        placeholder="(51) 99999-9999"
                                    />
                                    {tenantForm.errors.owner_phone && <p className="text-red-500 text-xs mt-1">{tenantForm.errors.owner_phone}</p>}
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Plano Mensal</label>
                                    <select
                                        value={tenantForm.data.saas_plan_id}
                                        onChange={(e) => handlePlanSelectChange(e.target.value)}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3 text-sm text-white"
                                        required
                                    >
                                        {plans.map((p) => (
                                            <option key={p.id} value={p.id}>{p.name} ({formatBRL(p.monthly_price)})</option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Valor Negociado (R$)</label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        value={tenantForm.data.monthly_fee}
                                        onChange={(e) => tenantForm.setData('monthly_fee', e.target.value)}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white font-mono"
                                        required
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Status Assinatura</label>
                                    <select
                                        value={tenantForm.data.subscription_status}
                                        onChange={(e) => tenantForm.setData('subscription_status', e.target.value)}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3 text-sm text-white"
                                    >
                                        <option value="active">Ativo</option>
                                        <option value="trial">Teste Grátis (15 dias)</option>
                                        <option value="past_due">Atrasado</option>
                                        <option value="suspended">Suspenso</option>
                                    </select>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-4 gap-3.5">
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Dia Vencimento (1-28)</label>
                                    <input
                                        type="number"
                                        min="1"
                                        max="28"
                                        value={tenantForm.data.billing_day}
                                        onChange={(e) => tenantForm.setData('billing_day', Number(e.target.value))}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white"
                                        required
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Tolerância (dias)</label>
                                    <input
                                        type="number"
                                        min="0"
                                        max="30"
                                        value={tenantForm.data.grace_period_days}
                                        onChange={(e) => tenantForm.setData('grace_period_days', Number(e.target.value))}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white"
                                        required
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Cota IA (msgs/mês)</label>
                                    <input
                                        type="number"
                                        min="50"
                                        max="1000000"
                                        step="50"
                                        value={tenantForm.data.ai_monthly_message_limit}
                                        onChange={(e) => tenantForm.setData('ai_monthly_message_limit', Number(e.target.value))}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white font-mono"
                                        required
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Próximo Vencimento</label>
                                    <input
                                        type="date"
                                        value={tenantForm.data.next_due_date}
                                        onChange={(e) => tenantForm.setData('next_due_date', e.target.value)}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3 text-sm text-white"
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase mb-1 block">
                                        Senha de Acesso {editingTenant ? '(opcional p/ alterar)' : '(padrão: pedido123)'}
                                    </label>
                                    <input
                                        type="password"
                                        autoComplete="new-password"
                                        value={tenantForm.data.owner_password}
                                        onChange={(e) => tenantForm.setData('owner_password', e.target.value)}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase mb-1 block">URL do Cardápio (Carrossel)</label>
                                    <input
                                        type="text"
                                        value={tenantForm.data.menu_url}
                                        onChange={(e) => tenantForm.setData('menu_url', e.target.value)}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white"
                                        placeholder="/menu"
                                    />
                                </div>
                            </div>

                            <div className="flex flex-wrap gap-4 pt-1">
                                <label className="flex items-center gap-2 text-xs font-semibold text-white cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={tenantForm.data.show_in_carousel}
                                        onChange={(e) => tenantForm.setData('show_in_carousel', e.target.checked)}
                                        className="rounded text-purple-600"
                                    />
                                    Exibir no carrossel da Landing Page
                                </label>
                                {!editingTenant && (
                                    <label className="flex items-center gap-2 text-xs font-semibold text-white cursor-pointer">
                                        <input
                                            type="checkbox"
                                            checked={tenantForm.data.create_first_invoice}
                                            onChange={(e) => tenantForm.setData('create_first_invoice', e.target.checked)}
                                            className="rounded text-purple-600"
                                        />
                                        Gerar primeira mensalidade automaticamente
                                    </label>
                                )}
                            </div>

                            <button
                                type="submit"
                                disabled={tenantForm.processing}
                                className="w-full h-11 bg-purple-600 hover:bg-purple-700 pf-keep-white text-white font-bold text-sm rounded-xl cursor-pointer"
                            >
                                {tenantForm.processing ? 'Salvando...' : 'Salvar Cliente Mensal'}
                            </button>
                        </form>
                    </div>
                </div>
            )}

            {/* Invoice Modal */}
            {isInvoiceModalOpen && (
                <div className="fixed inset-0 z-[100] flex items-center justify-center p-4">
                    <div className="absolute inset-0 bg-black/75 backdrop-blur-xs" onClick={() => setIsInvoiceModalOpen(false)} />
                    <form onSubmit={submitInvoice} className="relative w-full max-w-md bg-surface-card border border-border-subtle rounded-2xl p-6 space-y-4 shadow-2xl">
                        <h3 className="text-base font-bold text-white">Lançar Nova Mensalidade</h3>
                        <div>
                            <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Cliente</label>
                            <select
                                value={invoiceForm.data.saas_tenant_id}
                                onChange={(e) => {
                                    const t = tenants.find((x) => x.id === e.target.value);
                                    invoiceForm.setData((prev) => ({
                                        ...prev,
                                        saas_tenant_id: e.target.value,
                                        amount: t?.billing_snapshot?.suggested_fee ?? t?.monthly_fee ?? prev.amount,
                                        notes: t?.billing_snapshot?.notes || '',
                                    }));
                                }}
                                className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3 text-sm text-white"
                                required
                            >
                                {tenants.map((t) => (
                                    <option key={t.id} value={t.id}>{t.restaurant_name}</option>
                                ))}
                            </select>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Mês Ref. (YYYY-MM)</label>
                                <input
                                    type="text"
                                    value={invoiceForm.data.reference_month}
                                    onChange={(e) => invoiceForm.setData('reference_month', e.target.value)}
                                    className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3 text-sm text-white font-mono"
                                    required
                                />
                            </div>
                            <div>
                                <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Valor (R$)</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    value={invoiceForm.data.amount}
                                    onChange={(e) => invoiceForm.setData('amount', e.target.value)}
                                    className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3 text-sm text-white font-mono"
                                    required
                                />
                            </div>
                        </div>
                        <div>
                            <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Vencimento</label>
                            <input
                                type="date"
                                value={invoiceForm.data.due_date}
                                onChange={(e) => invoiceForm.setData('due_date', e.target.value)}
                                className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3 text-sm text-white"
                                required
                            />
                        </div>
                        <button type="submit" className="w-full h-11 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white font-bold text-sm cursor-pointer">
                            Criar Cobrança
                        </button>
                    </form>
                </div>
            )}

            {/* Invoice PIX Modal */}
            {pixModalInvoice && (
                <div className="fixed inset-0 z-[100] flex items-center justify-center p-4">
                    <div className="absolute inset-0 bg-black/75 backdrop-blur-xs" onClick={() => setPixModalInvoice(null)} />
                    <div className="relative w-full max-w-md bg-surface-card border border-border-subtle rounded-2xl p-6 space-y-4 shadow-2xl text-center">
                        <div className="flex items-center justify-between text-left">
                            <div>
                                <h3 className="text-base font-bold text-white">PIX Mensalidade — {pixModalInvoice.restaurant_name}</h3>
                                <p className="text-xs text-text-muted">Ref. {pixModalInvoice.reference_month} · {formatBRL(pixModalInvoice.amount)}</p>
                            </div>
                            <button type="button" onClick={() => setPixModalInvoice(null)} className="text-text-muted hover:text-white cursor-pointer">✕</button>
                        </div>
                        {pixModalLoading && <p className="text-xs text-text-muted py-6">Gerando QR Code PIX no Mercado Pago...</p>}
                        {pixModalError && <p className="text-xs text-red-400 bg-red-500/10 border border-red-500/20 rounded-xl p-3">{pixModalError}</p>}
                        {pixModalInvoice.qr_code && (
                            <div className="space-y-3">
                                {pixModalInvoice.qr_code_base64 && (
                                    <img
                                        src={`data:image/png;base64,${pixModalInvoice.qr_code_base64}`}
                                        alt="QR Code PIX Mensalidade Pedido Feito"
                                        className="w-44 h-44 mx-auto rounded-xl border border-border-subtle bg-white p-1"
                                    />
                                )}
                                <p className="text-[11px] font-mono text-slate-300 bg-surface p-2.5 rounded-xl break-all border border-border-subtle">
                                    {pixModalInvoice.qr_code}
                                </p>
                                <button
                                    type="button"
                                    onClick={() => {
                                        navigator.clipboard?.writeText(pixModalInvoice.qr_code);
                                        notify('Código PIX copiado para a área de transferência!');
                                    }}
                                    className="w-full h-10 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold cursor-pointer"
                                >
                                    Copiar PIX Copia e Cola
                                </button>
                            </div>
                        )}
                    </div>
                </div>
            )}

            {/* Convert Lead Modal */}
            {convertingLead && (
                <div className="fixed inset-0 z-[100] flex items-center justify-center p-4">
                    <div className="absolute inset-0 bg-black/75 backdrop-blur-xs" onClick={() => setConvertingLead(null)} />
                    <form onSubmit={submitConvertLead} className="relative w-full max-w-md bg-surface-card border border-border-subtle rounded-2xl p-6 space-y-4 shadow-2xl">
                        <h3 className="text-base font-bold text-white">Aprovar Lead: {convertingLead.restaurant_name}</h3>
                        <div>
                            <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Plano Mensal</label>
                            <select
                                value={convertForm.data.saas_plan_id}
                                onChange={(e) => {
                                    const p = plans.find((x) => x.id === e.target.value);
                                    convertForm.setData((prev) => ({
                                        ...prev,
                                        saas_plan_id: e.target.value,
                                        monthly_fee: p ? p.monthly_price : prev.monthly_fee,
                                    }));
                                }}
                                className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3 text-sm text-white"
                            >
                                {plans.map((p) => (
                                    <option key={p.id} value={p.id}>{p.name} ({formatBRL(p.monthly_price)})</option>
                                ))}
                            </select>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Dia Vencimento</label>
                                <input
                                    type="number"
                                    min="1"
                                    max="28"
                                    value={convertForm.data.billing_day}
                                    onChange={(e) => convertForm.setData('billing_day', Number(e.target.value))}
                                    className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3 text-sm text-white"
                                />
                            </div>
                            <div>
                                <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Senha Inicial</label>
                                <input
                                    type="text"
                                    value={convertForm.data.owner_password}
                                    onChange={(e) => convertForm.setData('owner_password', e.target.value)}
                                    placeholder="pedido123"
                                    className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3 text-sm text-white"
                                />
                            </div>
                        </div>
                        <button type="submit" className="w-full h-11 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white font-bold text-sm cursor-pointer">
                            Criar Conta (15 dias grátis)
                        </button>
                    </form>
                </div>
            )}

            {/* Plan Modal */}
            {isPlanModalOpen && (
                <div className="fixed inset-0 z-[100] flex items-center justify-center p-4">
                    <div className="absolute inset-0 bg-black/75 backdrop-blur-xs" onClick={() => setIsPlanModalOpen(false)} />
                    <form onSubmit={submitPlan} className="relative w-full max-w-md bg-surface-card border border-border-subtle rounded-2xl p-6 space-y-4 shadow-2xl">
                        <h3 className="text-base font-bold text-white">{editingPlan ? `Editar Plano: ${editingPlan.name}` : 'Novo Plano Mensal'}</h3>
                        <div>
                            <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Nome do Plano</label>
                            <input
                                type="text"
                                value={planForm.data.name}
                                onChange={(e) => planForm.setData('name', e.target.value)}
                                className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3 text-sm text-white"
                                required
                            />
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Preço Mensal (R$)</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    value={planForm.data.monthly_price}
                                    onChange={(e) => planForm.setData('monthly_price', e.target.value)}
                                    className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3 text-sm text-white font-mono"
                                    required
                                />
                            </div>
                            <div>
                                <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Dias Teste Grátis</label>
                                <input
                                    type="number"
                                    min="0"
                                    value={planForm.data.trial_days}
                                    onChange={(e) => planForm.setData('trial_days', Number(e.target.value))}
                                    className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3 text-sm text-white"
                                />
                            </div>
                        </div>
                        <div>
                            <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Descrição</label>
                            <input
                                type="text"
                                value={planForm.data.description}
                                onChange={(e) => planForm.setData('description', e.target.value)}
                                className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3 text-sm text-white"
                            />
                        </div>
                        <div>
                            <label className="text-xs font-bold text-text-muted uppercase mb-1 block">Recursos (1 por linha)</label>
                            <textarea
                                rows={4}
                                value={planForm.data.features_text}
                                onChange={(e) => planForm.setData('features_text', e.target.value)}
                                className="w-full bg-surface border border-border-subtle rounded-xl p-3 text-xs text-white"
                            />
                        </div>
                        <button type="submit" className="w-full h-11 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white font-bold text-sm cursor-pointer">
                            Salvar Plano
                        </button>
                    </form>
                </div>
            )}
        </AppLayout>
    );
}

import { useMemo, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout';
import { formatPhoneMask } from '@/utils/phoneMask';

const ROLE_META = {
    admin: {
        label: 'Administrador',
        badge: 'bg-purple-500/15 text-purple-600 dark:text-purple-300 border-purple-500/30',
    },
    supervisor: {
        label: 'Supervisor',
        badge: 'bg-indigo-500/15 text-indigo-600 dark:text-indigo-300 border-indigo-500/30',
    },
    caixa: {
        label: 'Caixa',
        badge: 'bg-blue-500/15 text-blue-600 dark:text-blue-300 border-blue-500/30',
    },
    cashier: {
        label: 'Caixa',
        badge: 'bg-blue-500/15 text-blue-600 dark:text-blue-300 border-blue-500/30',
    },
    garcom: {
        label: 'Garçom',
        badge: 'bg-slate-500/15 text-slate-600 dark:text-slate-300 border-slate-500/30',
    },
    waiter: {
        label: 'Garçom',
        badge: 'bg-slate-500/15 text-slate-600 dark:text-slate-300 border-slate-500/30',
    },
    revoked: {
        label: 'Revogado',
        badge: 'bg-red-500/15 text-red-500 border-red-500/30',
    },
};

export default function Index({ users = [], partners = [], kpis = {}, canManagePartners = false }) {
    const { auth, flash, errors: pageErrors } = usePage().props;
    const currentUserId = auth?.user?.id;
    const showPartnersSection = Boolean(canManagePartners || auth?.user?.is_super_admin);

    const [activeTab, setActiveTab] = useState('users');
    const [searchTerm, setSearchTerm] = useState('');
    const [roleFilter, setRoleFilter] = useState('all');
    const [statusFilter, setStatusFilter] = useState('all');

    const [toast, setToast] = useState(flash?.success || null);
    const [isUserModalOpen, setIsUserModalOpen] = useState(false);
    const [editingUser, setEditingUser] = useState(null);

    const [resetLinkModal, setResetLinkModal] = useState(null);
    const [copiedResetLink, setCopiedResetLink] = useState(false);

    const [isPartnerModalOpen, setIsPartnerModalOpen] = useState(false);
    const [editingPartner, setEditingPartner] = useState(null);

    const notify = (msg) => {
        setToast(msg);
        setTimeout(() => setToast(null), 3500);
    };

    // ── User Form ──
    const userForm = useForm({
        name: '',
        email: '',
        phone: '',
        password: '',
        role: 'caixa',
        pin: '',
        is_active: true,
    });

    const openUserModal = (user = null) => {
        userForm.clearErrors();
        if (user) {
            setEditingUser(user);
            userForm.setData({
                name: user.name || '',
                email: user.email || '',
                phone: user.phone_formatted || formatPhoneMask(user.phone || ''),
                password: '',
                role: ['admin', 'supervisor', 'caixa', 'garcom'].includes(user.role)
                    ? user.role
                    : user.role === 'cashier'
                      ? 'caixa'
                      : user.role === 'waiter'
                        ? 'garcom'
                        : 'caixa',
                pin: '',
                is_active: Boolean(user.is_active ?? true),
            });
        } else {
            setEditingUser(null);
            userForm.setData({
                name: '',
                email: '',
                phone: '',
                password: '',
                role: 'caixa',
                pin: '',
                is_active: true,
            });
        }
        setIsUserModalOpen(true);
    };

    const closeUserModal = () => {
        setIsUserModalOpen(false);
        setEditingUser(null);
        userForm.reset();
    };

    const submitUser = (e) => {
        e.preventDefault();
        if (editingUser) {
            userForm.put(`/users/${editingUser.id}`, {
                preserveScroll: true,
                onSuccess: () => {
                    closeUserModal();
                    notify('Login atualizado com sucesso!');
                },
            });
        } else {
            userForm.post('/users', {
                preserveScroll: true,
                onSuccess: () => {
                    closeUserModal();
                    notify('Novo login cadastrado com sucesso!');
                },
            });
        }
    };

    const handleToggleActive = (user) => {
        router.patch(
            `/users/${user.id}/toggle-active`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => notify(user.is_active ? 'Login bloqueado!' : 'Login reativado!'),
            }
        );
    };

    const handleRevokeSessions = (user) => {
        if (!confirm(`Encerrar todas as sessões ativas de ${user.name}?`)) return;
        router.post(
            `/users/${user.id}/revoke-sessions`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => notify(`Sessões de ${user.name} encerradas.`),
            }
        );
    };

    const handleGenerateResetLink = async (user) => {
        try {
            const { data } = await axios.post(`/users/${user.id}/reset-link`);
            setCopiedResetLink(false);
            setResetLinkModal(data);
        } catch {
            notify('Não foi possível gerar o link de redefinição.');
        }
    };

    const handleDeleteUser = (user) => {
        if (!confirm(`Tem certeza que deseja excluir/revogar o acesso de ${user.name}?`)) return;
        router.delete(`/users/${user.id}`, {
            preserveScroll: true,
            onSuccess: () => notify('Acesso removido/revogado!'),
        });
    };

    // ── Filtered Users ──
    const filteredUsers = useMemo(() => {
        const q = searchTerm.trim().toLowerCase();
        return users.filter((u) => {
            if (q) {
                const hay = `${u.name} ${u.email} ${u.phone || ''} ${u.phone_formatted || ''}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            if (roleFilter !== 'all') {
                const normalized = u.role === 'cashier' ? 'caixa' : u.role === 'waiter' ? 'garcom' : u.role;
                if (normalized !== roleFilter) return false;
            }
            if (statusFilter === 'active' && (!u.is_active || u.role === 'revoked')) return false;
            if (statusFilter === 'blocked' && u.is_active && u.role !== 'revoked') return false;
            if (statusFilter === 'reset_requested' && !u.password_reset_requested_at) return false;
            return true;
        });
    }, [users, searchTerm, roleFilter, statusFilter]);

    // ── Partner Restaurant Form ──
    const partnerForm = useForm({
        name: '',
        initials: '',
        tile_bg_color: '#6D28D9',
        tile_text_color: '#FFFFFF',
        segment: '',
        city: '',
        menu_url: '/menu',
        testimonial_quote: '',
        testimonial_author: '',
        sort_order: 1,
        is_active: true,
        logo: null,
        remove_logo: false,
    });

    const openPartnerModal = (partner = null) => {
        partnerForm.clearErrors();
        if (partner) {
            setEditingPartner(partner);
            partnerForm.setData({
                name: partner.name || '',
                initials: partner.initials || '',
                tile_bg_color: partner.tile_bg_color || '#6D28D9',
                tile_text_color: partner.tile_text_color || '#FFFFFF',
                segment: partner.segment || '',
                city: partner.city || '',
                menu_url: partner.menu_url || '/menu',
                testimonial_quote: partner.testimonial_quote || '',
                testimonial_author: partner.testimonial_author || '',
                sort_order: partner.sort_order ?? 1,
                is_active: Boolean(partner.is_active ?? true),
                logo: null,
                remove_logo: false,
            });
        } else {
            setEditingPartner(null);
            partnerForm.setData({
                name: '',
                initials: '',
                tile_bg_color: '#6D28D9',
                tile_text_color: '#FFFFFF',
                segment: '',
                city: '',
                menu_url: '/menu',
                testimonial_quote: '',
                testimonial_author: '',
                sort_order: partners.length + 1,
                is_active: true,
                logo: null,
                remove_logo: false,
            });
        }
        setIsPartnerModalOpen(true);
    };

    const closePartnerModal = () => {
        setIsPartnerModalOpen(false);
        setEditingPartner(null);
        partnerForm.reset();
    };

    const submitPartner = (e) => {
        e.preventDefault();
        const target = editingPartner
            ? `/partner-restaurants/${editingPartner.id}`
            : '/partner-restaurants';

        partnerForm.post(target, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                closePartnerModal();
                notify(editingPartner ? 'Parceiro atualizado!' : 'Parceiro adicionado ao carrossel!');
            },
        });
    };

    const handleTogglePartner = (partner) => {
        router.patch(
            `/partner-restaurants/${partner.id}/toggle`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => notify('Status do parceiro atualizado!'),
            }
        );
    };

    const handleDeletePartner = (partner) => {
        if (!confirm(`Remover ${partner.name} do carrossel da Landing Page?`)) return;
        router.delete(`/partner-restaurants/${partner.id}`, {
            preserveScroll: true,
            onSuccess: () => notify('Parceiro removido!'),
        });
    };

    const showPinField = ['admin', 'supervisor'].includes(userForm.data.role);

    return (
        <AppLayout>
            <Head title="Administração de Logins, Usuários & Parceiros" />

            {/* Toasts */}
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
                            <div className="w-10 h-10 rounded-xl bg-purple-500/15 flex items-center justify-center text-purple-500 shrink-0">
                                <span className="material-symbols-outlined text-[22px]">manage_accounts</span>
                            </div>
                            <div>
                                <h1 className="text-white text-lg font-bold tracking-tight">
                                    {showPartnersSection ? 'Administração de Logins, Usuários & Parceiros' : 'Logins & Equipe da Loja'}
                                </h1>
                                <p className="text-text-muted text-xs">
                                    {showPartnersSection
                                        ? 'Controle de acessos por e-mail/celular, sessões ativas, redefinição de senhas e vitrine de restaurantes.'
                                        : 'Gerencie os logins por e-mail/celular, cargos, PINs e sessões ativas da sua equipe.'}
                                </p>
                            </div>
                        </div>

                        <div className="flex items-center gap-2.5">
                            {activeTab === 'users' || !showPartnersSection ? (
                                <button
                                    type="button"
                                    onClick={() => openUserModal()}
                                    className="h-9 px-4 bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold rounded-xl transition-all inline-flex items-center gap-1.5 shadow-sm cursor-pointer"
                                >
                                    <span className="material-symbols-outlined text-[17px]">person_add</span>
                                    Novo Login / Usuário
                                </button>
                            ) : (
                                <button
                                    type="button"
                                    onClick={() => openPartnerModal()}
                                    className="h-9 px-4 bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold rounded-xl transition-all inline-flex items-center gap-1.5 shadow-sm cursor-pointer"
                                >
                                    <span className="material-symbols-outlined text-[17px]">add_business</span>
                                    Novo Restaurante Parceiro
                                </button>
                            )}
                        </div>
                    </div>
                </div>

                <div className="max-w-7xl mx-auto p-6 space-y-6">
                    {/* KPI Summary */}
                    <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3.5">
                        <div className="bg-surface-card border border-border-subtle rounded-2xl p-4">
                            <p className="text-[11px] font-semibold text-text-muted uppercase tracking-wider">Total de Logins</p>
                            <p className="text-2xl font-black text-white mt-1">{kpis.total_users ?? users.length}</p>
                        </div>
                        <div className="bg-surface-card border border-border-subtle rounded-2xl p-4">
                            <p className="text-[11px] font-semibold text-text-muted uppercase tracking-wider">Ativos</p>
                            <p className="text-2xl font-black text-emerald-500 mt-1">{kpis.active_users ?? 0}</p>
                        </div>
                        <div className="bg-surface-card border border-border-subtle rounded-2xl p-4">
                            <p className="text-[11px] font-semibold text-text-muted uppercase tracking-wider">Bloqueados</p>
                            <p className="text-2xl font-black text-red-500 mt-1">{kpis.blocked_users ?? 0}</p>
                        </div>
                        <div className="bg-surface-card border border-border-subtle rounded-2xl p-4">
                            <p className="text-[11px] font-semibold text-text-muted uppercase tracking-wider">Sessões Ativas</p>
                            <p className="text-2xl font-black text-purple-500 mt-1">{kpis.active_sessions ?? 0}</p>
                        </div>
                        <div className="bg-surface-card border border-border-subtle rounded-2xl p-4 col-span-2 sm:col-span-1">
                            <p className="text-[11px] font-semibold text-text-muted uppercase tracking-wider">Pedidos de Senha</p>
                            <p className="text-2xl font-black text-amber-500 mt-1">{kpis.reset_requests ?? 0}</p>
                        </div>
                    </div>

                    {/* Section Tabs */}
                    <div className="flex flex-wrap items-center gap-2 border-b border-border-subtle pb-3">
                        <button
                            type="button"
                            onClick={() => setActiveTab('users')}
                            className={`h-9 px-4 rounded-xl text-xs font-bold inline-flex items-center gap-2 transition-colors cursor-pointer ${
                                activeTab === 'users'
                                    ? 'bg-purple-600 pf-keep-white text-white shadow-sm'
                                    : 'bg-surface-card border border-border-subtle text-text-muted hover:text-white'
                            }`}
                        >
                            <span className="material-symbols-outlined text-[16px]">badge</span>
                            Logins & Usuários ({users.length})
                        </button>
                        {showPartnersSection && (
                            <button
                                type="button"
                                onClick={() => setActiveTab('partners')}
                                className={`h-9 px-4 rounded-xl text-xs font-bold inline-flex items-center gap-2 transition-colors cursor-pointer ${
                                    activeTab === 'partners'
                                        ? 'bg-purple-600 pf-keep-white text-white shadow-sm'
                                        : 'bg-surface-card border border-border-subtle text-text-muted hover:text-white'
                                }`}
                            >
                                <span className="material-symbols-outlined text-[16px]">storefront</span>
                                Restaurantes Parceiros — Carrossel ({partners.length})
                            </button>
                        )}
                    </div>

                    {activeTab === 'users' || !showPartnersSection ? (
                        <div className="space-y-4">
                            {/* Filters */}
                            <div className="flex flex-col md:flex-row gap-3">
                                <div className="relative flex-1">
                                    <span className="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-text-muted text-[18px]">
                                        search
                                    </span>
                                    <input
                                        type="text"
                                        value={searchTerm}
                                        onChange={(e) => setSearchTerm(e.target.value)}
                                        placeholder="Buscar por nome, e-mail ou celular..."
                                        className="w-full h-10 bg-surface-card border border-border-subtle rounded-xl pl-10 pr-4 text-xs text-white focus:outline-none focus:border-purple-500"
                                    />
                                </div>
                                <select
                                    value={roleFilter}
                                    onChange={(e) => setRoleFilter(e.target.value)}
                                    className="h-10 px-3 bg-surface-card border border-border-subtle rounded-xl text-xs text-white focus:outline-none focus:border-purple-500 cursor-pointer"
                                >
                                    <option value="all">Todos os Cargos</option>
                                    <option value="admin">Administrador</option>
                                    <option value="supervisor">Supervisor</option>
                                    <option value="caixa">Caixa</option>
                                    <option value="garcom">Garçom</option>
                                </select>
                                <select
                                    value={statusFilter}
                                    onChange={(e) => setStatusFilter(e.target.value)}
                                    className="h-10 px-3 bg-surface-card border border-border-subtle rounded-xl text-xs text-white focus:outline-none focus:border-purple-500 cursor-pointer"
                                >
                                    <option value="all">Todos os Status</option>
                                    <option value="active">Somente Ativos</option>
                                    <option value="blocked">Bloqueados / Revogados</option>
                                    <option value="reset_requested">Pediram Redefinição</option>
                                </select>
                            </div>

                            {/* Users Table */}
                            <div className="bg-surface-card border border-border-subtle rounded-2xl overflow-hidden shadow-sm">
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left border-collapse min-w-[880px]">
                                        <thead>
                                            <tr className="border-b border-border-subtle bg-surface">
                                                <th className="px-5 py-3.5 text-[11px] font-bold text-text-muted uppercase tracking-wider">Usuário</th>
                                                <th className="px-5 py-3.5 text-[11px] font-bold text-text-muted uppercase tracking-wider">E-mail & Celular (Login)</th>
                                                <th className="px-5 py-3.5 text-[11px] font-bold text-text-muted uppercase tracking-wider">Cargo & PIN</th>
                                                <th className="px-5 py-3.5 text-[11px] font-bold text-text-muted uppercase tracking-wider">Status & Sessões</th>
                                                <th className="px-5 py-3.5 text-[11px] font-bold text-text-muted uppercase tracking-wider">Último Acesso</th>
                                                <th className="px-5 py-3.5 text-[11px] font-bold text-text-muted uppercase tracking-wider text-right">Ações</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border-subtle">
                                            {filteredUsers.map((user) => {
                                                const roleInfo = ROLE_META[user.role] || ROLE_META.caixa;
                                                const isBlocked = !user.is_active || user.role === 'revoked';
                                                const isSelf = user.id === currentUserId;

                                                return (
                                                    <tr key={user.id} className="hover:bg-surface-hover transition-colors">
                                                        <td className="px-5 py-4">
                                                            <div className="flex items-center gap-3">
                                                                <div className="w-10 h-10 rounded-full bg-gradient-to-tr from-purple-600 to-indigo-600 flex items-center justify-center pf-keep-white text-white font-bold text-xs shrink-0">
                                                                    {user.name?.substring(0, 2)?.toUpperCase()}
                                                                </div>
                                                                <div>
                                                                    <div className="flex items-center gap-2 flex-wrap">
                                                                        <span className="text-white font-bold text-sm">{user.name}</span>
                                                                        {isSelf && (
                                                                            <span className="px-2 py-0.5 rounded-full bg-purple-500/15 text-purple-500 text-[10px] font-bold">
                                                                                Você
                                                                            </span>
                                                                        )}
                                                                    </div>
                                                                    {user.password_reset_requested_at && (
                                                                        <span className="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-500 text-[10px] font-bold">
                                                                            <span className="material-symbols-outlined text-[12px]">lock_reset</span>
                                                                            Solicitou senha ({user.password_reset_requested_human})
                                                                        </span>
                                                                    )}
                                                                </div>
                                                            </div>
                                                        </td>
                                                        <td className="px-5 py-4 space-y-1">
                                                            <p className="text-xs font-semibold text-white flex items-center gap-1.5">
                                                                <span className="material-symbols-outlined text-[14px] text-text-muted">mail</span>
                                                                {user.email}
                                                            </p>
                                                            <p className="text-xs text-text-muted flex items-center gap-1.5">
                                                                <span className="material-symbols-outlined text-[14px]">smartphone</span>
                                                                {user.phone_formatted || 'Sem celular cadastrado'}
                                                            </p>
                                                        </td>
                                                        <td className="px-5 py-4 space-y-1.5">
                                                            <span className={`inline-block px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider rounded-full border ${roleInfo.badge}`}>
                                                                {roleInfo.label}
                                                            </span>
                                                            {['admin', 'supervisor'].includes(user.role) && (
                                                                <p className="text-[11px] text-text-muted flex items-center gap-1">
                                                                    <span className="material-symbols-outlined text-[13px]">pin</span>
                                                                    {user.has_pin ? 'PIN 4 dígitos ativo' : 'Sem PIN configurado'}
                                                                </p>
                                                            )}
                                                        </td>
                                                        <td className="px-5 py-4 space-y-1">
                                                            <span
                                                                className={`inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold ${
                                                                    isBlocked
                                                                        ? 'bg-red-500/15 text-red-500'
                                                                        : 'bg-emerald-500/15 text-emerald-500'
                                                                }`}
                                                            >
                                                                <span className={`w-1.5 h-1.5 rounded-full ${isBlocked ? 'bg-red-500' : 'bg-emerald-500'}`} />
                                                                {isBlocked ? 'Bloqueado' : 'Ativo'}
                                                            </span>
                                                            <p className="text-[11px] text-text-muted">
                                                                {user.active_sessions} {user.active_sessions === 1 ? 'sessão ativa' : 'sessões ativas'}
                                                            </p>
                                                        </td>
                                                        <td className="px-5 py-4">
                                                            {user.last_login_human ? (
                                                                <div>
                                                                    <p className="text-xs font-medium text-white">{user.last_login_human}</p>
                                                                    {user.last_login_ip && (
                                                                        <p className="text-[11px] font-mono text-text-muted">IP {user.last_login_ip}</p>
                                                                    )}
                                                                </div>
                                                            ) : (
                                                                <span className="text-xs text-text-muted">Nunca acessou</span>
                                                            )}
                                                        </td>
                                                        <td className="px-5 py-4 text-right">
                                                            <div className="flex items-center justify-end gap-1.5">
                                                                <button
                                                                    type="button"
                                                                    onClick={() => openUserModal(user)}
                                                                    className="w-8 h-8 rounded-lg bg-surface hover:bg-surface-hover text-text-muted hover:text-white flex items-center justify-center border border-border-subtle cursor-pointer"
                                                                    title="Editar login e permissões"
                                                                >
                                                                    <span className="material-symbols-outlined text-[17px]">edit</span>
                                                                </button>
                                                                <button
                                                                    type="button"
                                                                    onClick={() => handleGenerateResetLink(user)}
                                                                    className="w-8 h-8 rounded-lg bg-surface hover:bg-purple-500/15 text-text-muted hover:text-purple-500 flex items-center justify-center border border-border-subtle cursor-pointer"
                                                                    title="Gerar link de redefinição de senha / enviar por WhatsApp"
                                                                >
                                                                    <span className="material-symbols-outlined text-[17px]">key</span>
                                                                </button>
                                                                {user.active_sessions > 0 && (
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => handleRevokeSessions(user)}
                                                                        className="w-8 h-8 rounded-lg bg-surface hover:bg-amber-500/15 text-text-muted hover:text-amber-500 flex items-center justify-center border border-border-subtle cursor-pointer"
                                                                        title="Encerrar sessões remotas"
                                                                    >
                                                                        <span className="material-symbols-outlined text-[17px]">devices_off</span>
                                                                    </button>
                                                                )}
                                                                {!isSelf && (
                                                                    <>
                                                                        <button
                                                                            type="button"
                                                                            onClick={() => handleToggleActive(user)}
                                                                            className={`w-8 h-8 rounded-lg bg-surface flex items-center justify-center border border-border-subtle cursor-pointer ${
                                                                                isBlocked
                                                                                    ? 'text-emerald-500 hover:bg-emerald-500/15'
                                                                                    : 'text-text-muted hover:text-amber-500 hover:bg-amber-500/15'
                                                                            }`}
                                                                            title={isBlocked ? 'Desbloquear login' : 'Bloquear login'}
                                                                        >
                                                                            <span className="material-symbols-outlined text-[17px]">
                                                                                {isBlocked ? 'lock_open' : 'block'}
                                                                            </span>
                                                                        </button>
                                                                        <button
                                                                            type="button"
                                                                            onClick={() => handleDeleteUser(user)}
                                                                            className="w-8 h-8 rounded-lg bg-surface hover:bg-red-500/15 text-text-muted hover:text-red-500 flex items-center justify-center border border-border-subtle cursor-pointer"
                                                                            title="Excluir ou revogar acesso"
                                                                        >
                                                                            <span className="material-symbols-outlined text-[17px]">delete</span>
                                                                        </button>
                                                                    </>
                                                                )}
                                                            </div>
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                            {filteredUsers.length === 0 && (
                                                <tr>
                                                    <td colSpan="6" className="px-6 py-12 text-center text-text-muted text-sm">
                                                        Nenhum usuário encontrado com os filtros aplicados.
                                                    </td>
                                                </tr>
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    ) : (
                        /* Partner Restaurants Tab */
                        <div className="space-y-4">
                            <div className="bg-surface-card border border-border-subtle rounded-2xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div>
                                    <h2 className="text-sm font-bold text-white">Carrossel Clicável da Landing Page</h2>
                                    <p className="text-xs text-text-muted">
                                        Cadastre os restaurantes parceiros que aparecem na vitrine pública. Ao clicar no card, o visitante abre o cardápio do restaurante.
                                    </p>
                                </div>
                                <a
                                    href="/#parceiros"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="h-8 px-3 rounded-lg border border-border-subtle text-xs font-semibold inline-flex items-center gap-1.5 text-purple-500 hover:bg-purple-500/10 shrink-0"
                                >
                                    <span>Visualizar na Landing</span>
                                    <span className="material-symbols-outlined text-[15px]">open_in_new</span>
                                </a>
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                                {partners.map((partner) => (
                                    <div
                                        key={partner.id}
                                        className="bg-surface-card border border-border-subtle rounded-2xl p-4 flex flex-col gap-3.5"
                                    >
                                        <div className="flex items-start gap-3.5">
                                            <div
                                                className="w-16 h-16 rounded-2xl shrink-0 flex items-center justify-center font-black text-xl overflow-hidden border border-border-subtle shadow-sm"
                                                style={{
                                                    backgroundColor: partner.logo_url ? '#FFFFFF' : (partner.tile_bg_color || '#6D28D9'),
                                                    color: partner.tile_text_color || '#FFFFFF',
                                                }}
                                            >
                                                {partner.logo_url ? (
                                                    <img
                                                        src={partner.logo_url}
                                                        alt={`Logo ${partner.name}`}
                                                        className="w-full h-full object-contain p-1.5"
                                                    />
                                                ) : (
                                                    partner.initials || 'PF'
                                                )}
                                            </div>
                                            <div className="flex-1 min-w-0">
                                                <div className="flex items-center justify-between gap-2">
                                                    <h3 className="text-sm font-bold text-white truncate">{partner.name}</h3>
                                                    <span
                                                        className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${
                                                            partner.is_active
                                                                ? 'bg-emerald-500/15 text-emerald-500'
                                                                : 'bg-slate-500/15 text-text-muted'
                                                        }`}
                                                    >
                                                        {partner.is_active ? 'Visível' : 'Pausado'}
                                                    </span>
                                                </div>
                                                <p className="text-xs text-text-muted truncate">
                                                    {[partner.segment, partner.city].filter(Boolean).join(' • ') || 'Restaurante Parceiro'}
                                                </p>
                                                <a
                                                    href={partner.menu_url}
                                                    target={/^https?:\/\//i.test(partner.menu_url || '') ? '_blank' : undefined}
                                                    rel={/^https?:\/\//i.test(partner.menu_url || '') ? 'noopener noreferrer' : undefined}
                                                    className="mt-1 inline-flex items-center gap-1 text-[11px] font-semibold text-purple-500 hover:underline truncate max-w-full"
                                                >
                                                    <span className="truncate">{partner.menu_url}</span>
                                                    <span className="material-symbols-outlined text-[13px] shrink-0">open_in_new</span>
                                                </a>
                                            </div>
                                        </div>

                                        <div className="flex items-center justify-between pt-2 border-t border-border-subtle">
                                            <span className="text-[11px] font-mono text-text-muted">Ordem #{partner.sort_order}</span>
                                            <div className="flex items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    onClick={() => handleTogglePartner(partner)}
                                                    className="h-8 px-2.5 rounded-lg border border-border-subtle text-xs font-semibold text-text-muted hover:text-white cursor-pointer"
                                                >
                                                    {partner.is_active ? 'Ocultar' : 'Ativar'}
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => openPartnerModal(partner)}
                                                    className="w-8 h-8 rounded-lg border border-border-subtle text-text-muted hover:text-white flex items-center justify-center cursor-pointer"
                                                    title="Editar parceiro"
                                                >
                                                    <span className="material-symbols-outlined text-[16px]">edit</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => handleDeletePartner(partner)}
                                                    className="w-8 h-8 rounded-lg border border-border-subtle text-text-muted hover:text-red-500 flex items-center justify-center cursor-pointer"
                                                    title="Excluir parceiro"
                                                >
                                                    <span className="material-symbols-outlined text-[16px]">delete</span>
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

            {/* User Create/Edit Modal */}
            {isUserModalOpen && (
                <div className="fixed inset-0 z-[100] flex items-center justify-center p-4">
                    <div className="absolute inset-0 bg-black/75 backdrop-blur-xs" onClick={closeUserModal} />
                    <div className="relative w-full max-w-xl bg-surface-card border border-border-subtle rounded-2xl shadow-2xl overflow-hidden max-h-[92vh] flex flex-col">
                        <div className="px-6 py-4 border-b border-border-subtle flex items-center justify-between bg-surface">
                            <h3 className="text-base font-bold text-white flex items-center gap-2">
                                <span className="material-symbols-outlined text-purple-500 text-[20px]">
                                    {editingUser ? 'edit' : 'person_add'}
                                </span>
                                {editingUser ? `Editar Login: ${editingUser.name}` : 'Novo Login / Usuário'}
                            </h3>
                            <button
                                type="button"
                                onClick={closeUserModal}
                                className="w-8 h-8 rounded-lg hover:bg-surface-hover text-text-muted hover:text-white flex items-center justify-center cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[18px]">close</span>
                            </button>
                        </div>

                        <form onSubmit={submitUser} className="p-6 space-y-4 overflow-y-auto">
                            <div>
                                <label className="text-xs font-bold text-text-muted uppercase tracking-wider mb-1.5 block">Nome Completo</label>
                                <input
                                    type="text"
                                    value={userForm.data.name}
                                    onChange={(e) => userForm.setData('name', e.target.value)}
                                    className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white focus:outline-none focus:border-purple-500"
                                    placeholder="Ex: João Silva"
                                    required
                                />
                                {userForm.errors.name && <p className="text-red-500 text-xs mt-1">{userForm.errors.name}</p>}
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase tracking-wider mb-1.5 block">E-mail (Login)</label>
                                    <input
                                        type="email"
                                        value={userForm.data.email}
                                        onChange={(e) => userForm.setData('email', e.target.value)}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white focus:outline-none focus:border-purple-500"
                                        placeholder="usuario@pedidofeito.com"
                                        required
                                    />
                                    {userForm.errors.email && <p className="text-red-500 text-xs mt-1">{userForm.errors.email}</p>}
                                </div>

                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase tracking-wider mb-1.5 block">Celular (Login / WhatsApp)</label>
                                    <input
                                        type="tel"
                                        value={userForm.data.phone}
                                        onChange={(e) => userForm.setData('phone', formatPhoneMask(e.target.value))}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white focus:outline-none focus:border-purple-500"
                                        placeholder="(51) 99700-4459"
                                    />
                                    {userForm.errors.phone && <p className="text-red-500 text-xs mt-1">{userForm.errors.phone}</p>}
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase tracking-wider mb-1.5 block">Cargo / Perfil</label>
                                    <select
                                        value={userForm.data.role}
                                        onChange={(e) => userForm.setData('role', e.target.value)}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white focus:outline-none focus:border-purple-500 cursor-pointer"
                                        required
                                    >
                                        <option value="admin">Administrador</option>
                                        <option value="supervisor">Supervisor</option>
                                        <option value="caixa">Caixa / PDV</option>
                                        <option value="garcom">Garçom (Salão)</option>
                                    </select>
                                    {userForm.errors.role && <p className="text-red-500 text-xs mt-1">{userForm.errors.role}</p>}
                                </div>

                                {showPinField && (
                                    <div>
                                        <label className="text-xs font-bold text-text-muted uppercase tracking-wider mb-1.5 block">
                                            PIN 4 dígitos {editingUser && <span className="lowercase font-normal">(opcional)</span>}
                                        </label>
                                        <input
                                            type="password"
                                            inputMode="numeric"
                                            maxLength={4}
                                            autoComplete="one-time-code"
                                            value={userForm.data.pin}
                                            onChange={(e) => userForm.setData('pin', e.target.value.replace(/\D/g, '').slice(0, 4))}
                                            className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white focus:outline-none focus:border-purple-500 font-mono"
                                            placeholder={editingUser?.has_pin ? '•••• (manter)' : 'Ex: 1234'}
                                        />
                                        {userForm.errors.pin && <p className="text-red-500 text-xs mt-1">{userForm.errors.pin}</p>}
                                    </div>
                                )}
                            </div>

                            <div>
                                <label className="text-xs font-bold text-text-muted uppercase tracking-wider mb-1.5 block">
                                    Senha {editingUser && <span className="lowercase font-normal">(deixe em branco para manter)</span>}
                                </label>
                                <input
                                    type="password"
                                    autoComplete="new-password"
                                    value={userForm.data.password}
                                    onChange={(e) => userForm.setData('password', e.target.value)}
                                    className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white focus:outline-none focus:border-purple-500"
                                    placeholder={editingUser ? 'Nova senha (opcional)' : 'Mínimo 4 caracteres'}
                                    required={!editingUser}
                                />
                                {userForm.errors.password && <p className="text-red-500 text-xs mt-1">{userForm.errors.password}</p>}
                            </div>

                            {(!editingUser || editingUser.id !== currentUserId) && (
                                <label className="flex items-center gap-2.5 text-xs font-semibold text-white cursor-pointer pt-1">
                                    <input
                                        type="checkbox"
                                        checked={userForm.data.is_active}
                                        onChange={(e) => userForm.setData('is_active', e.target.checked)}
                                        className="rounded border-border-subtle text-purple-600 focus:ring-purple-500"
                                    />
                                    <span>Login ativo (desmarque para bloquear imediatamente)</span>
                                </label>
                            )}

                            <div className="pt-2">
                                <button
                                    type="submit"
                                    disabled={userForm.processing}
                                    className="w-full h-11 bg-purple-600 hover:bg-purple-700 pf-keep-white text-white font-bold text-sm rounded-xl transition-all flex items-center justify-center gap-2 disabled:opacity-50 cursor-pointer"
                                >
                                    <span className="material-symbols-outlined text-[18px]">save</span>
                                    {userForm.processing ? 'Salvando...' : 'Salvar Login e Usuário'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Password Reset Link Modal */}
            {resetLinkModal && (
                <div className="fixed inset-0 z-[100] flex items-center justify-center p-4">
                    <div className="absolute inset-0 bg-black/75 backdrop-blur-xs" onClick={() => setResetLinkModal(null)} />
                    <div className="relative w-full max-w-lg bg-surface-card border border-border-subtle rounded-2xl shadow-2xl p-6 space-y-4">
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <h3 className="text-base font-bold text-white">Link de Redefinição de Senha</h3>
                                <p className="text-xs text-text-muted">
                                    Envie este link seguro para <strong>{resetLinkModal.user_name}</strong> definir uma nova senha.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setResetLinkModal(null)}
                                className="w-8 h-8 rounded-lg hover:bg-surface-hover text-text-muted hover:text-white flex items-center justify-center cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[18px]">close</span>
                            </button>
                        </div>

                        <div className="bg-surface border border-border-subtle rounded-xl p-3 text-xs font-mono text-white break-all">
                            {resetLinkModal.reset_url}
                        </div>

                        <div className="flex flex-wrap gap-2.5">
                            <button
                                type="button"
                                onClick={() => {
                                    navigator.clipboard?.writeText(resetLinkModal.reset_url);
                                    setCopiedResetLink(true);
                                }}
                                className="flex-1 h-10 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold inline-flex items-center justify-center gap-1.5 cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[16px]">content_copy</span>
                                {copiedResetLink ? 'Link copiado!' : 'Copiar link'}
                            </button>

                            {resetLinkModal.whatsapp_url && (
                                <a
                                    href={resetLinkModal.whatsapp_url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="flex-1 h-10 rounded-xl bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-xs font-bold inline-flex items-center justify-center gap-1.5"
                                >
                                    <span className="material-symbols-outlined text-[16px]">chat</span>
                                    Enviar no WhatsApp
                                </a>
                            )}
                        </div>
                    </div>
                </div>
            )}

            {/* Partner Restaurant Modal (Super Admin Only) */}
            {showPartnersSection && isPartnerModalOpen && (
                <div className="fixed inset-0 z-[100] flex items-center justify-center p-4">
                    <div className="absolute inset-0 bg-black/75 backdrop-blur-xs" onClick={closePartnerModal} />
                    <div className="relative w-full max-w-xl bg-surface-card border border-border-subtle rounded-2xl shadow-2xl overflow-hidden max-h-[92vh] flex flex-col">
                        <div className="px-6 py-4 border-b border-border-subtle flex items-center justify-between bg-surface">
                            <h3 className="text-base font-bold text-white">
                                {editingPartner ? `Editar Parceiro: ${editingPartner.name}` : 'Novo Restaurante Parceiro'}
                            </h3>
                            <button
                                type="button"
                                onClick={closePartnerModal}
                                className="w-8 h-8 rounded-lg hover:bg-surface-hover text-text-muted hover:text-white flex items-center justify-center cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[18px]">close</span>
                            </button>
                        </div>

                        <form onSubmit={submitPartner} className="p-6 space-y-4 overflow-y-auto">
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div className="sm:col-span-2">
                                    <label className="text-xs font-bold text-text-muted uppercase tracking-wider mb-1.5 block">Nome do Restaurante</label>
                                    <input
                                        type="text"
                                        value={partnerForm.data.name}
                                        onChange={(e) => partnerForm.setData('name', e.target.value)}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white focus:outline-none focus:border-purple-500"
                                        placeholder="Ex: Sr. & Sra. Lucchese Pizzaria"
                                        required
                                    />
                                    {partnerForm.errors.name && <p className="text-red-500 text-xs mt-1">{partnerForm.errors.name}</p>}
                                </div>
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase tracking-wider mb-1.5 block">Sigla (Tile)</label>
                                    <input
                                        type="text"
                                        maxLength={6}
                                        value={partnerForm.data.initials}
                                        onChange={(e) => partnerForm.setData('initials', e.target.value.toUpperCase())}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white focus:outline-none focus:border-purple-500 font-bold"
                                        placeholder="SL"
                                    />
                                </div>
                            </div>

                            <div>
                                <label className="text-xs font-bold text-text-muted uppercase tracking-wider mb-1.5 block">
                                    Link Clicável do Cardápio (URL)
                                </label>
                                <input
                                    type="text"
                                    value={partnerForm.data.menu_url}
                                    onChange={(e) => partnerForm.setData('menu_url', e.target.value)}
                                    className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white focus:outline-none focus:border-purple-500"
                                    placeholder="/menu ou https://cardapio.restaurante.com.br"
                                    required
                                />
                                {partnerForm.errors.menu_url && <p className="text-red-500 text-xs mt-1">{partnerForm.errors.menu_url}</p>}
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase tracking-wider mb-1.5 block">Segmento</label>
                                    <input
                                        type="text"
                                        value={partnerForm.data.segment}
                                        onChange={(e) => partnerForm.setData('segment', e.target.value)}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white focus:outline-none focus:border-purple-500"
                                        placeholder="Pizzaria Artesanal"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase tracking-wider mb-1.5 block">Cidade / UF</label>
                                    <input
                                        type="text"
                                        value={partnerForm.data.city}
                                        onChange={(e) => partnerForm.setData('city', e.target.value)}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3.5 text-sm text-white focus:outline-none focus:border-purple-500"
                                        placeholder="Torres - RS"
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-3 gap-3">
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase tracking-wider mb-1.5 block">Cor Fundo Tile</label>
                                    <input
                                        type="color"
                                        value={partnerForm.data.tile_bg_color}
                                        onChange={(e) => partnerForm.setData('tile_bg_color', e.target.value)}
                                        className="w-full h-10 rounded-xl bg-surface border border-border-subtle p-1 cursor-pointer"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase tracking-wider mb-1.5 block">Cor Texto Tile</label>
                                    <input
                                        type="color"
                                        value={partnerForm.data.tile_text_color}
                                        onChange={(e) => partnerForm.setData('tile_text_color', e.target.value)}
                                        className="w-full h-10 rounded-xl bg-surface border border-border-subtle p-1 cursor-pointer"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-bold text-text-muted uppercase tracking-wider mb-1.5 block">Ordem</label>
                                    <input
                                        type="number"
                                        min="0"
                                        value={partnerForm.data.sort_order}
                                        onChange={(e) => partnerForm.setData('sort_order', Number(e.target.value))}
                                        className="w-full h-10 bg-surface border border-border-subtle rounded-xl px-3 text-sm text-white"
                                    />
                                </div>
                            </div>

                            <div>
                                <label className="text-xs font-bold text-text-muted uppercase tracking-wider mb-1.5 block">Logo (PNG/JPG/WEBP opcional)</label>
                                <input
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp"
                                    onChange={(e) => partnerForm.setData('logo', e.target.files?.[0] || null)}
                                    className="w-full text-xs text-text-muted file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-purple-600 file:text-white file:font-semibold"
                                />
                            </div>

                            <div>
                                <label className="text-xs font-bold text-text-muted uppercase tracking-wider mb-1.5 block">Depoimento (Opcional)</label>
                                <textarea
                                    rows={2}
                                    value={partnerForm.data.testimonial_quote}
                                    onChange={(e) => partnerForm.setData('testimonial_quote', e.target.value)}
                                    className="w-full bg-surface border border-border-subtle rounded-xl p-3 text-xs text-white focus:outline-none focus:border-purple-500"
                                    placeholder="Experiência real do restaurante usando o Pedido Feito..."
                                />
                            </div>

                            <label className="flex items-center gap-2 text-xs font-semibold text-white cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={partnerForm.data.is_active}
                                    onChange={(e) => partnerForm.setData('is_active', e.target.checked)}
                                    className="rounded border-border-subtle text-purple-600"
                                />
                                <span>Exibir no carrossel da Landing Page</span>
                            </label>

                            <button
                                type="submit"
                                disabled={partnerForm.processing}
                                className="w-full h-11 bg-purple-600 hover:bg-purple-700 pf-keep-white text-white font-bold text-sm rounded-xl transition-all flex items-center justify-center gap-2 disabled:opacity-50 cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[18px]">save</span>
                                {partnerForm.processing ? 'Salvando...' : 'Salvar Restaurante Parceiro'}
                            </button>
                        </form>
                    </div>
                </div>
            )}
        </AppLayout>
    );
}

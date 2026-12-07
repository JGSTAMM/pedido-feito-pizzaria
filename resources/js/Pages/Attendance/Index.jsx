import { useState, useEffect } from 'react';
import { Head, router, Link, usePage } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import WhatsAppQrConnectCard from '@/Components/WhatsAppQrConnectCard';

const VALID_ATTENDANCE_TABS = new Set([
    'configuracoes',
    'conexoes',
    'informacoes',
    'recuperador',
    'bloqueio',
    'notificacoes',
]);

function resolveAttendanceTab(propTab, urlStr = '') {
    const queryStr = urlStr.includes('?')
        ? urlStr.split('?')[1]
        : (typeof window !== 'undefined' ? window.location.search.slice(1) : '');
    const fromUrl = (new URLSearchParams(queryStr).get('tab') || '').toLowerCase().trim();
    const candidate = fromUrl || (propTab || '').toLowerCase().trim();
    return VALID_ATTENDANCE_TABS.has(candidate) ? candidate : 'recuperador';
}

export default function AttendanceIndex({
    tab = 'recuperador',
    storeSetting = {},
    activeCoupon = null,
    recoveredCount = 0,
    recoveredValue = 0,
    blockedContacts = [],
    conversations = [],
    whatsappConfig = {},
    whatsappBridge = null,
}) {
    const { url = '' } = usePage();
    const [currentTab, setCurrentTab] = useState(() => resolveAttendanceTab(tab, url));

    useEffect(() => {
        setCurrentTab(resolveAttendanceTab(tab, url));
    }, [tab, url]);
    const [couponCode, setCouponCode] = useState(activeCoupon?.code || '');
    const [couponDiscount, setCouponDiscount] = useState(activeCoupon?.discount_value ?? 10);
    const [isSavingCoupon, setIsSavingCoupon] = useState(false);

    // Blocklist state
    const [isBlockModalOpen, setIsBlockModalOpen] = useState(false);
    const [blockPhone, setBlockPhone] = useState('');
    const [blockName, setBlockName] = useState('');
    const [blockReason, setBlockReason] = useState('Spam recorrente');

    const storeName = storeSetting?.store_name || 'Pedido Feito';

    // WhatsApp settings state
    const [configForm, setConfigForm] = useState({
        enabled: Boolean(whatsappConfig?.enabled ?? true),
        agent_name: whatsappConfig?.agent_name || 'Maya',
        greeting: whatsappConfig?.greeting || `Olá! Sou a atendente virtual de ${storeName}. Como posso te ajudar hoje?`,
        phone: whatsappConfig?.phone || '',
        fallback_phone: whatsappConfig?.fallback_phone || '',
        auto_recovery_enabled: Boolean(whatsappConfig?.auto_recovery_enabled ?? true),
        recovery_delay_minutes: whatsappConfig?.recovery_delay_minutes || 8,
        order_updates_enabled: Boolean(whatsappConfig?.order_updates_enabled ?? true),
    });
    const [savingConfig, setSavingConfig] = useState(false);
    const [configFeedback, setConfigFeedback] = useState(null);

    const handleSaveConfig = async (e) => {
        e.preventDefault();
        setSavingConfig(true);
        setConfigFeedback(null);
        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const res = await fetch('/ai-agents/whatsapp-config', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify(configForm),
            });
            const json = await res.json();
            setConfigFeedback(json.message || 'Configurações salvas com sucesso!');
        } catch {
            setConfigFeedback('Erro ao salvar configurações.');
        } finally {
            setSavingConfig(false);
        }
    };

    const handleSaveCoupon = async (e) => {
        e.preventDefault();
        if (!couponCode.trim()) return;
        setIsSavingCoupon(true);
        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            await fetch('/attendance/recovery-coupon', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({
                    code: couponCode.trim().toUpperCase(),
                    discount_percentage: Number(couponDiscount) || 10,
                }),
            });
            router.reload({ preserveScroll: true });
        } catch {
            alert('Erro ao salvar cupom.');
        } finally {
            setIsSavingCoupon(false);
        }
    };

    const handleBlockContact = async (e) => {
        e.preventDefault();
        if (!blockPhone) return;

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        await fetch('/attendance/block-contact', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({
                phone: blockPhone,
                name: blockName,
                reason: blockReason,
            }),
        });

        setIsBlockModalOpen(false);
        setBlockPhone('');
        setBlockName('');
        router.reload({ preserveScroll: true });
    };

    const handleUnblockContact = async (id) => {
        if (!confirm('Deseja desbloquear este contato?')) return;
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        await fetch(`/attendance/blocked-contacts/${id}`, {
            method: 'DELETE',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
        });
        router.reload({ preserveScroll: true });
    };

    const notificationsCount = conversations.length;

    return (
        <AppLayout>
            <Head>
                <title>Atendimento & Recuperador | Pedido Feito</title>
                <meta
                    name="description"
                    content="Recuperador de conversas do WhatsApp, configurações do atendente virtual e gestão da lista de bloqueio no Pedido Feito."
                />
            </Head>

            <div className="p-4 md:p-6 max-w-7xl mx-auto space-y-6">
                {/* Horizontal Navigation Tabs */}
                <div className="flex items-center gap-2 border-b border-border-subtle pb-1 overflow-x-auto no-scrollbar">
                    {[
                        { key: 'configuracoes', label: 'Configurações' },
                        { key: 'conexoes', label: 'Conexões' },
                        { key: 'informacoes', label: 'Informações' },
                        { key: 'recuperador', label: 'Recuperador de conversas' },
                        { key: 'bloqueio', label: 'Lista de bloqueio' },
                        { key: 'notificacoes', label: `Notificações (${notificationsCount})` },
                    ].map((item) => {
                        const isActive = currentTab === item.key;
                        return (
                            <button
                                key={item.key}
                                type="button"
                                onClick={() => setCurrentTab(item.key)}
                                className={`px-4 py-2 text-xs md:text-sm font-semibold transition-all relative cursor-pointer whitespace-nowrap ${
                                    isActive
                                        ? 'text-purple-500 dark:text-purple-400 font-bold'
                                        : 'text-text-muted hover:text-white'
                                }`}
                            >
                                {item.label}
                                {isActive && (
                                    <span className="absolute bottom-[-5px] left-0 right-0 h-0.5 bg-purple-500 rounded-full" />
                                )}
                            </button>
                        );
                    })}
                </div>

                {/* 1. RECUPERADOR DE CONVERSAS (100% Real DB Metrics) */}
                {currentTab === 'recuperador' && (
                    <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                        <div className="lg:col-span-6 space-y-5">
                            <div>
                                <h1 className="text-xl md:text-2xl font-black text-white tracking-tight">
                                    Recuperador de conversas
                                </h1>
                                <p className="text-xs text-text-muted mt-1 leading-relaxed">
                                    Quando um cliente abandonar o carrinho ou parar de responder, o atendente virtual envia uma mensagem automática para recuperar a venda.
                                </p>
                            </div>

                            {/* Card 1: Pedidos recuperados reais */}
                            <div className="bg-surface border border-border-subtle rounded-2xl p-5 shadow-lg space-y-2">
                                <p className="text-xs font-bold text-text-muted uppercase tracking-wider flex items-center gap-1.5">
                                    <span className="material-symbols-outlined text-[16px] text-purple-400">speed</span>
                                    Pedidos recuperados
                                </p>
                                <div className="flex items-baseline justify-between pt-1">
                                    <span className="text-4xl font-black text-white font-mono">
                                        {recoveredCount}
                                    </span>
                                    <span className="text-xs text-text-muted">carrinhos recuperados no banco</span>
                                </div>
                            </div>

                            {/* Card 2: Valor recuperado real */}
                            <div className="bg-surface border border-border-subtle rounded-2xl p-5 shadow-lg space-y-2">
                                <p className="text-xs font-bold text-text-muted uppercase tracking-wider">
                                    Valor recuperado
                                </p>
                                <div className="flex items-baseline gap-3">
                                    <span className="text-3xl sm:text-4xl font-black text-emerald-500 font-mono">
                                        R$ {Number(recoveredValue || 0).toFixed(2).replace('.', ',')}
                                    </span>
                                </div>
                            </div>

                            {/* Card 3: Cupom de incentivo */}
                            <form onSubmit={handleSaveCoupon} className="bg-surface border border-border-subtle rounded-2xl p-5 shadow-lg space-y-4">
                                <p className="text-xs font-bold text-text-muted uppercase tracking-wider">
                                    Cupom de incentivo para recuperação
                                </p>
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                                    <div>
                                        <label className="block text-text-muted font-semibold mb-1">Código do Cupom</label>
                                        <input
                                            type="text"
                                            value={couponCode}
                                            onChange={(e) => setCouponCode(e.target.value.toUpperCase())}
                                            placeholder="Ex: VOLTEI10"
                                            className="w-full bg-surface-card border border-border-subtle rounded-xl px-3 py-2 text-white font-mono uppercase"
                                        />
                                    </div>
                                    <div>
                                        <label className="block text-text-muted font-semibold mb-1">Desconto (%)</label>
                                        <input
                                            type="number"
                                            min="1"
                                            max="99"
                                            value={couponDiscount}
                                            onChange={(e) => setCouponDiscount(e.target.value)}
                                            className="w-full bg-surface-card border border-border-subtle rounded-xl px-3 py-2 text-white font-mono"
                                        />
                                    </div>
                                </div>

                                <div className="flex justify-end">
                                    <button
                                        type="submit"
                                        disabled={isSavingCoupon || !couponCode.trim()}
                                        className="py-2 px-4 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold transition-all shadow-sm cursor-pointer disabled:opacity-50"
                                    >
                                        {isSavingCoupon ? 'Salvando...' : 'Salvar cupom de incentivo'}
                                    </button>
                                </div>
                            </form>
                        </div>

                        {/* Right Column: Real Conversations Stream */}
                        <div className="lg:col-span-6 space-y-3">
                            <div className="bg-surface border border-border-subtle rounded-2xl p-5 shadow-lg space-y-4">
                                <div className="flex items-center justify-between">
                                    <h2 className="text-sm font-bold text-white">Conversas recentes de atendimento</h2>
                                    <Link
                                        href="/ai-agents?tab=whatsapp"
                                        className="text-xs text-purple-400 font-semibold hover:underline"
                                    >
                                        Abrir Inbox Omnichannel →
                                    </Link>
                                </div>

                                {conversations.length === 0 ? (
                                    <div className="py-12 text-center space-y-2.5">
                                        <span className="material-symbols-outlined text-4xl text-text-muted">forum</span>
                                        <p className="text-xs font-bold text-white">Nenhuma conversa registrada ainda</p>
                                        <p className="text-xs text-text-muted max-w-sm mx-auto">
                                            Assim que clientes iniciarem conversas pelo WhatsApp, Instagram ou simulador Omnichannel, o histórico real aparecerá aqui.
                                        </p>
                                    </div>
                                ) : (
                                    <div className="divide-y divide-border-subtle">
                                        {conversations.map((conv) => (
                                            <div key={conv.id} className="py-3 flex items-center justify-between gap-3 text-xs">
                                                <div className="min-w-0">
                                                    <p className="font-bold text-white truncate">{conv.customer_name}</p>
                                                    <p className="text-text-muted truncate">
                                                        {conv.messages?.[conv.messages.length - 1]?.content || 'Sem mensagens'}
                                                    </p>
                                                </div>
                                                <span className="px-2 py-0.5 rounded-full bg-purple-500/15 text-purple-400 text-[10px] font-bold uppercase shrink-0">
                                                    {conv.channel}
                                                </span>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </div>
                    </div>
                )}

                {/* 2. LISTA DE BLOQUEIO */}
                {currentTab === 'bloqueio' && (
                    <div className="space-y-4">
                        <div className="flex items-center justify-between">
                            <div>
                                <h2 className="text-base font-bold text-white">Lista de Contatos Bloqueados</h2>
                                <p className="text-xs text-text-muted">
                                    Números nesta lista não são respondidos pelo bot de WhatsApp e não geram notificações.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setIsBlockModalOpen(true)}
                                className="px-3.5 py-2 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold flex items-center gap-1.5 cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[16px]">block</span>
                                <span>Bloquear novo número</span>
                            </button>
                        </div>

                        <div className="bg-surface border border-border-subtle rounded-2xl overflow-hidden shadow-lg">
                            <table className="w-full text-left text-xs border-collapse">
                                <thead>
                                    <tr className="border-b border-border-subtle bg-surface-card text-text-muted font-bold uppercase text-[10px]">
                                        <th className="p-3">Telefone</th>
                                        <th className="p-3">Nome / Identificação</th>
                                        <th className="p-3">Motivo</th>
                                        <th className="p-3">Bloqueado por</th>
                                        <th className="p-3 text-right">Ação</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border-subtle text-zinc-300">
                                    {blockedContacts.length === 0 ? (
                                        <tr>
                                            <td colSpan={5} className="p-6 text-center text-text-muted">
                                                Nenhum contato bloqueado.
                                            </td>
                                        </tr>
                                    ) : (
                                        blockedContacts.map((contact) => (
                                            <tr key={contact.id} className="hover:bg-surface-hover">
                                                <td className="p-3 font-mono font-bold text-white">{contact.phone}</td>
                                                <td className="p-3">{contact.name || 'Sem nome'}</td>
                                                <td className="p-3">{contact.reason}</td>
                                                <td className="p-3 text-text-muted">{contact.blocked_by}</td>
                                                <td className="p-3 text-right">
                                                    <button
                                                        type="button"
                                                        onClick={() => handleUnblockContact(contact.id)}
                                                        className="text-xs text-emerald-400 hover:underline cursor-pointer"
                                                    >
                                                        Desbloquear
                                                    </button>
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}

                {/* 3. CONFIGURAÇÕES */}
                {currentTab === 'configuracoes' && (
                    <form onSubmit={handleSaveConfig} className="max-w-2xl bg-surface border border-border-subtle rounded-2xl p-6 shadow-xl space-y-4 text-xs">
                        <div className="flex items-center justify-between gap-3">
                            <h2 className="text-sm font-bold text-white">Configurações Gerais do Atendente</h2>
                            {configFeedback && (
                                <span className="px-2.5 py-1 rounded-lg bg-emerald-500/15 text-emerald-400 font-bold text-[11px]">
                                    ✓ {configFeedback}
                                </span>
                            )}
                        </div>
                        <div className="space-y-3">
                            <div>
                                <label className="block text-text-muted font-semibold mb-1">Nome do Atendente IA</label>
                                <input
                                    type="text"
                                    value={configForm.agent_name}
                                    onChange={(e) => setConfigForm({ ...configForm, agent_name: e.target.value })}
                                    required
                                    className="w-full bg-surface-card border border-border-subtle rounded-xl p-2.5 text-white"
                                />
                            </div>
                            <div>
                                <label className="block text-text-muted font-semibold mb-1">Mensagem de Saudação</label>
                                <textarea
                                    rows={3}
                                    value={configForm.greeting}
                                    onChange={(e) => setConfigForm({ ...configForm, greeting: e.target.value })}
                                    required
                                    className="w-full bg-surface-card border border-border-subtle rounded-xl p-2.5 text-white resize-none"
                                />
                            </div>
                            <div>
                                <label className="block text-text-muted font-semibold mb-1">
                                    Tempo de espera antes da recuperação de conversa (minutos)
                                </label>
                                <input
                                    type="number"
                                    min="1"
                                    max="1440"
                                    value={configForm.recovery_delay_minutes}
                                    onChange={(e) => setConfigForm({ ...configForm, recovery_delay_minutes: Number(e.target.value) })}
                                    className="w-full bg-surface-card border border-border-subtle rounded-xl p-2.5 text-white"
                                />
                            </div>
                            <label className="flex items-center gap-2.5 cursor-pointer text-white font-semibold pt-1">
                                <input
                                    type="checkbox"
                                    checked={configForm.auto_recovery_enabled}
                                    onChange={(e) => setConfigForm({ ...configForm, auto_recovery_enabled: e.target.checked })}
                                    className="rounded text-purple-600"
                                />
                                <span>Recuperar carrinhos abandonados automaticamente no WhatsApp</span>
                            </label>
                            <label className="flex items-center gap-2.5 cursor-pointer text-white font-semibold">
                                <input
                                    type="checkbox"
                                    checked={configForm.order_updates_enabled}
                                    onChange={(e) => setConfigForm({ ...configForm, order_updates_enabled: e.target.checked })}
                                    className="rounded text-purple-600"
                                />
                                <span>Enviar avisos automáticos de Preparo, Entrega e Rota do Motoboy no WhatsApp</span>
                            </label>
                        </div>
                        <div className="pt-2 flex justify-end">
                            <button
                                type="submit"
                                disabled={savingConfig}
                                className="h-9 px-5 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white font-bold cursor-pointer disabled:opacity-50"
                            >
                                {savingConfig ? 'Salvando...' : 'Salvar Configurações'}
                            </button>
                        </div>
                    </form>
                )}

                {/* 4. CONEXÕES */}
                {currentTab === 'conexoes' && (
                    <div className="max-w-2xl bg-surface border border-border-subtle rounded-2xl p-6 shadow-xl space-y-4 text-xs">
                        <h2 className="text-sm font-bold text-white">Conexões dos Canais de Atendimento & Webhooks</h2>
                        <WhatsAppQrConnectCard initialBridge={whatsappBridge} />
                        <div className="space-y-3">
                            <div className="p-4 rounded-xl bg-surface-card border border-border-subtle flex items-center justify-between gap-3">
                                <div className="flex items-center gap-3">
                                    <span className="w-10 h-10 rounded-full bg-emerald-500/20 text-emerald-400 flex items-center justify-center font-bold text-base">
                                        💬
                                    </span>
                                    <div>
                                        <p className="font-bold text-white">Coexy WhatsApp Cloud API</p>
                                        <p className="text-[11px] text-text-muted">
                                            {whatsappConfig?.coexy_configured
                                                ? `Conectado ao vivo (Phone ID ${whatsappConfig.coexy_phone_id})`
                                                : (storeSetting?.whatsapp_gateway_url ? 'Gateway configurado' : 'Configure em Configurações → Integrações')}
                                        </p>
                                    </div>
                                </div>
                                <Link href="/settings?tab=integracoes" className="px-3 py-1.5 rounded-lg bg-purple-600 pf-keep-white text-white font-bold text-[11px] shrink-0">
                                    Configurar
                                </Link>
                            </div>
                            <div className="p-4 rounded-xl bg-surface-card border border-border-subtle flex items-center justify-between gap-3">
                                <div className="flex items-center gap-3">
                                    <span className="w-10 h-10 rounded-full bg-purple-500/20 text-purple-400 flex items-center justify-center font-bold text-base">
                                        📱
                                    </span>
                                    <div>
                                        <p className="font-bold text-white">Meta Marketing & Graph API (Ads / Instagram / Facebook)</p>
                                        <p className="text-[11px] text-text-muted">
                                            {whatsappConfig?.meta_configured
                                                ? 'Conta de Anúncios & Página conectadas'
                                                : 'Não conectada — usando Rastreamento UTM Local'}
                                        </p>
                                    </div>
                                </div>
                                <Link href="/settings?tab=integracoes" className="px-3 py-1.5 rounded-lg bg-purple-600 pf-keep-white text-white font-bold text-[11px] shrink-0">
                                    Conectar
                                </Link>
                            </div>
                            <div className="p-4 rounded-xl bg-surface-card border border-border-subtle space-y-2">
                                <p className="font-bold text-white">URLs de Webhook para Produção</p>
                                <p className="text-[11px] font-mono text-purple-400">
                                    WhatsApp Coexy: {typeof window !== 'undefined' ? `${window.location.origin}/api/webhooks/coexy` : '/api/webhooks/coexy'}
                                </p>
                                <p className="text-[11px] font-mono text-emerald-400">
                                    Marketplaces via Webhook (iFood / 99Food / Rappi): {typeof window !== 'undefined' ? `${window.location.origin}/api/webhooks/marketplace` : '/api/webhooks/marketplace'}
                                </p>
                            </div>
                        </div>
                    </div>
                )}

                {/* 5. INFORMAÇÕES */}
                {currentTab === 'informacoes' && (
                    <div className="max-w-2xl bg-surface border border-border-subtle rounded-2xl p-6 shadow-xl space-y-3 text-xs">
                        <h2 className="text-sm font-bold text-white">Base de Conhecimento do Robô</h2>
                        <p className="text-text-muted">
                            A IA lê automaticamente os produtos cadastrados, tamanhos, sabores, bairros e taxas do banco de dados real da sua loja.
                        </p>
                    </div>
                )}

                {/* 6. NOTIFICAÇÕES (100% Real) */}
                {currentTab === 'notificacoes' && (
                    <div className="max-w-2xl bg-surface border border-border-subtle rounded-2xl p-6 shadow-xl space-y-3 text-xs">
                        <h2 className="text-sm font-bold text-white">Notificações Recentes ({notificationsCount})</h2>
                        {conversations.length === 0 ? (
                            <p className="text-text-muted py-4 text-center">Nenhuma notificação registrada ainda.</p>
                        ) : (
                            <div className="divide-y divide-border-subtle text-zinc-300">
                                {conversations.map((conv) => (
                                    <div key={conv.id} className="py-2.5 flex items-center justify-between">
                                        <span>Conversa ativa com {conv.customer_name} ({conv.channel})</span>
                                        <span className="text-[10px] text-text-muted">{conv.status}</span>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                )}
            </div>

            {/* Modal: Bloquear Novo Número */}
            {isBlockModalOpen && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm"
                    onClick={() => setIsBlockModalOpen(false)}
                >
                    <div
                        className="bg-white dark:bg-[#181824] w-full max-w-md rounded-2xl border border-slate-200 dark:border-white/10 p-5 shadow-2xl space-y-4 text-slate-900 dark:text-white"
                        onClick={(e) => e.stopPropagation()}
                    >
                        <div className="flex items-center justify-between">
                            <h3 className="text-sm font-bold text-white">Bloquear Número</h3>
                            <button
                                type="button"
                                onClick={() => setIsBlockModalOpen(false)}
                                className="text-text-muted hover:text-white cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-sm">close</span>
                            </button>
                        </div>

                        <form onSubmit={handleBlockContact} className="space-y-3 text-xs">
                            <div>
                                <label className="block text-text-muted font-semibold mb-1">Telefone com DDD</label>
                                <input
                                    type="text"
                                    value={blockPhone}
                                    onChange={(e) => setBlockPhone(e.target.value)}
                                    placeholder="Ex: 51999998888"
                                    required
                                    className="w-full p-2.5 rounded-xl bg-surface-card border border-border-subtle text-white"
                                />
                            </div>
                            <div>
                                <label className="block text-text-muted font-semibold mb-1">Nome (opcional)</label>
                                <input
                                    type="text"
                                    value={blockName}
                                    onChange={(e) => setBlockName(e.target.value)}
                                    placeholder="Ex: Cliente Trote"
                                    className="w-full p-2.5 rounded-xl bg-surface-card border border-border-subtle text-white"
                                />
                            </div>
                            <div>
                                <label className="block text-text-muted font-semibold mb-1">Motivo</label>
                                <input
                                    type="text"
                                    value={blockReason}
                                    onChange={(e) => setBlockReason(e.target.value)}
                                    className="w-full p-2.5 rounded-xl bg-surface-card border border-border-subtle text-white"
                                />
                            </div>

                            <div className="pt-2 flex justify-end gap-2">
                                <button
                                    type="button"
                                    onClick={() => setIsBlockModalOpen(false)}
                                    className="px-4 py-2 rounded-xl bg-surface-card text-text-muted hover:text-white cursor-pointer"
                                >
                                    Cancelar
                                </button>
                                <button
                                    type="submit"
                                    className="px-4 py-2 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white font-bold cursor-pointer"
                                >
                                    Bloquear
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </AppLayout>
    );
}

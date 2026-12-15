import { useState, useEffect, useRef } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout';
import AgentAvatar from '@/Components/Brand/AgentAvatar';

const CHANNEL_META = {
    whatsapp: { label: 'WhatsApp', badge: 'bg-emerald-500/15 text-emerald-500 border-emerald-500/30', headerBg: 'bg-[#075E54]', icon: 'chat' },
    instagram: { label: 'Instagram Direct', badge: 'bg-pink-500/15 text-pink-500 border-pink-500/30', headerBg: 'bg-gradient-to-r from-purple-700 via-pink-600 to-amber-500', icon: 'photo_camera' },
    facebook: { label: 'Facebook Messenger', badge: 'bg-blue-500/15 text-blue-500 border-blue-500/30', headerBg: 'bg-blue-700', icon: 'forum' },
    tiktok: { label: 'TikTok', badge: 'bg-cyan-500/15 text-cyan-400 border-cyan-500/30', headerBg: 'bg-slate-900', icon: 'music_note' },
    google_business: { label: 'Google Meu Negócio', badge: 'bg-amber-500/15 text-amber-500 border-amber-500/30', headerBg: 'bg-slate-800', icon: 'storefront' },
};

export default function Index({
    agents = [],
    agentRuns = [],
    conversations: initialConversations = [],
    socialPosts = [],
    whatsappConfig = {},
}) {
    const { flash, isSaasHqMode = false } = usePage().props;
    const urlTab = typeof window !== 'undefined'
        ? (new URLSearchParams(window.location.search).get('tab') || 'all')
        : 'all';

    const [activeSection, setActiveSection] = useState(
        urlTab === 'whatsapp' ? 'omnichannel' : urlTab === 'social' ? 'social' : 'all'
    );
    const [conversations, setConversations] = useState(initialConversations);
    const [selectedConvId, setSelectedConvId] = useState(initialConversations[0]?.id || null);
    const [channelFilter, setChannelFilter] = useState('all');
    const [chatInput, setChatInput] = useState('');
    const [sendMode, setSendMode] = useState('operator'); // operator | client_sim
    const [sending, setSending] = useState(false);
    const [globalBotEnabled, setGlobalBotEnabled] = useState(Boolean(whatsappConfig.enabled ?? true));
    const [togglingGlobalBot, setTogglingGlobalBot] = useState(false);
    const [deliveryFeedback, setDeliveryFeedback] = useState(null);
    const [creatingOrder, setCreatingOrder] = useState(false);
    const chatEndRef = useRef(null);
    const [lastCreatedOrder, setLastCreatedOrder] = useState(null);
    const [savingLead, setSavingLead] = useState(false);
    const [convertingTrial, setConvertingTrial] = useState(false);
    const [lastCreatedTrial, setLastCreatedTrial] = useState(null);
    const [leadDraft, setLeadDraft] = useState({
        restaurant_name: '',
        segment: '',
        city: '',
        email: '',
        monthly_revenue: '',
    });
    const [runningAgentId, setRunningAgentId] = useState(null);
    const [runningCycle, setRunningCycle] = useState(false);

    // Modals
    const [isNewConvOpen, setIsNewConvOpen] = useState(false);
    const [isNewPostOpen, setIsNewPostOpen] = useState(false);
    const [newConvData, setNewConvData] = useState({
        channel: 'whatsapp',
        customer_name: '',
        customer_phone: '',
        customer_handle: '',
    });

    useEffect(() => {
        setConversations(initialConversations);
        if (!selectedConvId && initialConversations.length > 0) {
            setSelectedConvId(initialConversations[0].id);
        }
    }, [initialConversations]);

    useEffect(() => {
        setGlobalBotEnabled(Boolean(whatsappConfig.enabled ?? true));
    }, [whatsappConfig.enabled]);

    // Light auto-refresh for new WhatsApp messages every 8s while viewing Inbox
    useEffect(() => {
        if (activeSection !== 'all' && activeSection !== 'omnichannel') return undefined;
        const interval = setInterval(() => {
            if (typeof document !== 'undefined' && document.hidden) return;
            if (sending) return;
            router.reload({ only: ['conversations'], preserveState: true, preserveScroll: true });
        }, 8000);
        return () => clearInterval(interval);
    }, [activeSection, sending]);

    const activeConversation = conversations.find((c) => c.id === selectedConvId) || conversations[0] || null;

    useEffect(() => {
        if (typeof chatEndRef.current?.scrollIntoView === 'function') {
            chatEndRef.current.scrollIntoView({ behavior: 'smooth', block: 'end' });
        }
    }, [activeConversation?.id, activeConversation?.messages?.length]);

    useEffect(() => {
        if (!isSaasHqMode || !activeConversation) return;
        const prof = activeConversation.draft_cart?.lead_profile || {};
        setLeadDraft({
            restaurant_name: prof.restaurant_name || '',
            segment: prof.segment || '',
            city: prof.city || '',
            email: prof.email || '',
            monthly_revenue: prof.monthly_revenue || '',
        });
    }, [isSaasHqMode, activeConversation?.id, activeConversation?.draft_cart]);
    const filteredConversations = channelFilter === 'all'
        ? conversations
        : conversations.filter((c) => c.channel === channelFilter);

    const configForm = useForm({
        enabled: Boolean(whatsappConfig.enabled ?? true),
        agent_name: whatsappConfig.agent_name || 'Bia',
        greeting: whatsappConfig.greeting || '',
        instagram_handle: whatsappConfig.instagram_handle || '',
        facebook_page_url: whatsappConfig.facebook_page_url || '',
    });

    const postForm = useForm({
        platform: 'instagram',
        post_type: 'reels',
        title: '',
        caption: '',
        hashtags: isSaasHqMode
            ? '#pedidofeito #deliveryproprio #sistemapararestaurante #semcomissao'
            : '#delivery #cardapiodigital #pedidofeito',
        cta_url: '',
    });

    const formatBRL = (v) => `R$ ${Number(v || 0).toFixed(2).replace('.', ',')}`;

    const updateConversationInList = (updatedConv) => {
        if (!updatedConv) return;
        setConversations((prev) => {
            const exists = prev.some((c) => c.id === updatedConv.id);
            if (!exists) return [updatedConv, ...prev];
            return prev.map((c) => (c.id === updatedConv.id ? updatedConv : c));
        });
    };

    const buildWaFallbackUrl = (phone, messageText) => {
        const digits = String(phone || '').replace(/\D+/g, '');
        if (!digits) return null;
        const full = digits.startsWith('55') ? digits : `55${digits}`;
        return `https://wa.me/${full}?text=${encodeURIComponent(messageText)}`;
    };

    const handleToggleGlobalBot = async () => {
        if (togglingGlobalBot) return;
        setTogglingGlobalBot(true);
        try {
            const nextState = !globalBotEnabled;
            const res = await axios.post('/ai-agents/toggle-global-ai', { enabled: nextState });
            const resolved = Boolean(res.data?.enabled ?? nextState);
            setGlobalBotEnabled(resolved);
            configForm.setData('enabled', resolved);
            setDeliveryFeedback({
                type: resolved ? 'success' : 'warning',
                text: res.data?.message || (resolved ? 'Bot da loja reativado.' : 'Bot da loja pausado globalmente.'),
            });
        } catch (err) {
            setDeliveryFeedback({
                type: 'error',
                text: 'Não foi possível alterar o status global do bot: ' + (err.response?.data?.message || err.message),
            });
        } finally {
            setTogglingGlobalBot(false);
        }
    };

    const handleSendMessage = async (e) => {
        e.preventDefault();
        if (!chatInput.trim() || sending) return;
        const text = chatInput.trim();
        setChatInput('');
        setSending(true);
        setDeliveryFeedback(null);

        try {
            if (sendMode === 'operator' && activeConversation) {
                const res = await axios.post(`/ai-agents/conversations/${activeConversation.id}/operator-message`, {
                    message: text,
                });
                if (res.data.conversation) {
                    updateConversationInList(res.data.conversation);
                }
                const delivery = res.data.whatsapp_delivery || res.data.omnichannel_delivery || {};
                const wasDelivered = Boolean(res.data.sent) || delivery.status === 'delivered' || Boolean(delivery.sent);
                if (wasDelivered) {
                    setDeliveryFeedback({
                        type: 'success',
                        text: 'Mensagem enviada no WhatsApp do cliente! O bot foi pausado automaticamente nesta conversa.',
                    });
                } else {
                    setDeliveryFeedback({
                        type: 'warning',
                        text: 'Mensagem registrada e bot pausado, mas o envio automático via WhatsApp não está conectado agora.',
                        fallbackUrl: buildWaFallbackUrl(activeConversation.customer_phone, text),
                    });
                }
            } else {
                const res = await axios.post('/ai-agents/simulate', {
                    message: text,
                    conversation_id: activeConversation?.id || null,
                    channel: activeConversation?.channel || 'whatsapp',
                });
                if (res.data.conversation) {
                    updateConversationInList(res.data.conversation);
                }
                if (res.data.order_created) {
                    setLastCreatedOrder(res.data.order_created);
                }
            }
        } catch (err) {
            setDeliveryFeedback({
                type: 'error',
                text: 'Erro ao processar mensagem: ' + (err.response?.data?.message || err.message),
            });
        } finally {
            setSending(false);
        }
    };

    const handleToggleConversationAi = async () => {
        if (!activeConversation) return;
        try {
            const res = await axios.post(`/ai-agents/conversations/${activeConversation.id}/toggle-ai`);
            if (res.data.conversation) {
                updateConversationInList(res.data.conversation);
                setDeliveryFeedback({
                    type: res.data.conversation.ai_enabled ? 'success' : 'warning',
                    text: res.data.conversation.ai_enabled
                        ? `Bot reativado para ${res.data.conversation.customer_name}.`
                        : `Bot pausado para ${res.data.conversation.customer_name}. Você está no atendimento manual.`,
                });
            }
        } catch (err) {
            alert('Não foi possível alternar o modo de atendimento.');
        }
    };

    const handleCreateConversation = async (e) => {
        e.preventDefault();
        if (!newConvData.customer_name.trim()) return;
        try {
            const res = await axios.post('/ai-agents/conversations', newConvData);
            if (res.data.conversation) {
                setConversations((prev) => [res.data.conversation, ...prev]);
                setSelectedConvId(res.data.conversation.id);
                setIsNewConvOpen(false);
                setNewConvData({ channel: 'whatsapp', customer_name: '', customer_phone: '', customer_handle: '' });
            }
        } catch (err) {
            alert('Erro ao iniciar conversa: ' + (err.response?.data?.message || err.message));
        }
    };

    const handleSaveSaasLead = async () => {
        if (!activeConversation || savingLead) return;
        setSavingLead(true);
        try {
            const res = await axios.post(`/ai-agents/conversations/${activeConversation.id}/save-lead`, leadDraft);
            if (res.data.conversation) {
                updateConversationInList(res.data.conversation);
            }
            alert(res.data.message || 'Lead salvo no funil SaaS!');
        } catch (err) {
            alert('Erro ao salvar lead: ' + (err.response?.data?.message || err.message));
        } finally {
            setSavingLead(false);
        }
    };

    const handleConvertConversationToTrial = async () => {
        if (!activeConversation || convertingTrial) return;
        const restaurantName = (leadDraft.restaurant_name || activeConversation.customer_name || '').trim();
        const email = (leadDraft.email || '').trim();
        if (!restaurantName || !email) {
            alert('Preencha o Nome do Restaurante e o E-mail do gestor para gerar a conta Trial 15 dias.');
            return;
        }
        setConvertingTrial(true);
        try {
            const res = await axios.post(`/ai-agents/conversations/${activeConversation.id}/convert-trial`, {
                name: activeConversation.customer_name,
                restaurant_name: restaurantName,
                email,
                whatsapp: activeConversation.customer_phone,
                revenue_tier: leadDraft.monthly_revenue || 'Até R$ 3.000/mês',
            });
            if (res.data.success) {
                setLastCreatedTrial(res.data);
                if (res.data.conversation) {
                    updateConversationInList(res.data.conversation);
                }
            }
        } catch (err) {
            const errs = err.response?.data?.errors;
            const firstErr = errs ? Object.values(errs).flat()[0] : null;
            alert('Erro ao gerar conta Trial: ' + (firstErr || err.response?.data?.message || err.message));
        } finally {
            setConvertingTrial(false);
        }
    };

    const handleCreateRealOrder = async () => {
        setCreatingOrder(true);
        try {
            const res = await axios.post('/ai-agents/create-order', {
                conversation_id: activeConversation?.id || null,
                customer_name: activeConversation?.customer_name || 'Cliente Omnichannel',
                customer_phone: activeConversation?.customer_phone || '51999887766',
                delivery_address: activeConversation?.delivery_address || 'Rua XV de Novembro, 450 - Centro',
            });
            if (res.data.success) {
                setLastCreatedOrder(res.data);
                if (res.data.conversation) {
                    updateConversationInList(res.data.conversation);
                }
            }
        } catch (err) {
            alert('Erro ao criar pedido: ' + (err.response?.data?.message || err.message));
        } finally {
            setCreatingOrder(false);
        }
    };

    const handleExecuteAgent = (agentId) => {
        setRunningAgentId(agentId);
        router.post(`/ai-agents/${agentId}/action`, {}, {
            preserveScroll: true,
            onFinish: () => setRunningAgentId(null),
        });
    };

    const handleToggleAutonomy = (agentId) => {
        router.post(`/ai-agents/${agentId}/toggle-autonomy`, {}, { preserveScroll: true });
    };

    const handleRunAllAutonomous = () => {
        setRunningCycle(true);
        router.post('/ai-agents/run-all-autonomous', {}, {
            preserveScroll: true,
            onFinish: () => setRunningCycle(false),
        });
    };

    const handleSaveConfig = (e) => {
        e.preventDefault();
        configForm.post('/ai-agents/whatsapp-config', { preserveScroll: true });
    };

    const handleCreatePost = (e) => {
        e.preventDefault();
        postForm.post('/ai-agents/social-posts', {
            preserveScroll: true,
            onSuccess: () => {
                setIsNewPostOpen(false);
                postForm.reset('title', 'caption');
            },
        });
    };

    const draftCart = activeConversation?.draft_cart || { items: [], subtotal: 0, delivery_fee: 0, discount: 0, total: 0 };
    const activeChannelMeta = CHANNEL_META[activeConversation?.channel || 'whatsapp'] || CHANNEL_META.whatsapp;

    return (
        <AppLayout>
            <div className="flex-1 overflow-y-auto">
                {/* Header & Sub-navigation */}
                <header className="px-6 py-3 border-b border-border-subtle bg-surface flex flex-wrap items-center justify-between gap-3 sticky top-0 z-10">
                    <div className="flex items-center gap-3">
                        <div className="w-8 h-8 rounded-lg bg-purple-500/15 text-purple-600 dark:text-purple-400 flex items-center justify-center">
                            <span className="material-symbols-outlined text-[18px]">auto_awesome</span>
                        </div>
                        <div>
                            <h2 className="text-base font-bold text-text-main leading-tight">Central de IAs Autônomas, WhatsApp & Redes Sociais</h2>
                            <p className="text-[11px] text-text-muted">Atendimento Omnichannel com extração real de pedidos, automação de redes sociais e 11 agentes operacionais</p>
                        </div>
                    </div>

                    <div className="flex items-center gap-2 flex-wrap">
                        {[
                            { key: 'all', label: 'Visão Completa', icon: 'apps' },
                            { key: 'omnichannel', label: 'Inbox WhatsApp & Redes', icon: 'forum' },
                            { key: 'social', label: 'Posts & Google (Lucas)', icon: 'campaign' },
                            { key: 'agents', label: '11 Agentes Autônomos', icon: 'smart_toy' },
                            { key: 'logs', label: `Auditorias (${agentRuns.length})`, icon: 'history' },
                        ].map((tab) => (
                            <button
                                key={tab.key}
                                type="button"
                                onClick={() => setActiveSection(tab.key)}
                                className={`h-7 px-2.5 rounded-lg text-xs font-semibold inline-flex items-center gap-1.5 transition-colors cursor-pointer ${
                                    activeSection === tab.key
                                        ? 'bg-purple-600 text-white pf-keep-white shadow-xs'
                                        : 'bg-background-dark border border-border-subtle text-text-muted hover:text-text-main'
                                }`}
                            >
                                <span className="material-symbols-outlined text-[14px]">{tab.icon}</span>
                                {tab.label}
                            </button>
                        ))}
                    </div>
                </header>

                <div className="p-6 max-w-7xl mx-auto space-y-6">
                    {/* Flash / Order Banner */}
                    {flash?.success && (
                        <div className="p-3.5 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-emerald-500 text-xs font-semibold flex items-center gap-2">
                            <span className="material-symbols-outlined text-[18px]">check_circle</span>
                            <span>{flash.success}</span>
                        </div>
                    )}

                    {lastCreatedTrial && (
                        <div className="p-4 rounded-xl bg-emerald-500/10 border border-emerald-500/30 flex flex-wrap items-center justify-between gap-3">
                            <div className="flex items-center gap-2.5">
                                <span className="material-symbols-outlined text-emerald-500 text-xl">rocket_launch</span>
                                <span className="text-xs font-semibold text-text-main">
                                    Conta Trial 15 dias criada para <strong>{lastCreatedTrial.tenant?.restaurant_name}</strong> (/{lastCreatedTrial.tenant?.slug})
                                    {lastCreatedTrial.temporary_password ? ` • Senha inicial: ${lastCreatedTrial.temporary_password}` : ''}
                                </span>
                            </div>
                            <button
                                type="button"
                                onClick={() => router.visit('/saas-admin')}
                                className="h-7 px-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-[11px] font-semibold cursor-pointer shadow-xs"
                            >
                                Ver no SaaS Admin →
                            </button>
                        </div>
                    )}

                    {lastCreatedOrder && (
                        <div className="p-4 rounded-xl bg-purple-500/10 border border-purple-500/30 flex items-center justify-between gap-3">
                            <div className="flex items-center gap-2.5">
                                <span className="material-symbols-outlined text-purple-600 text-xl">check_circle</span>
                                <span className="text-xs font-semibold text-text-main">
                                    Pedido real <strong>#{lastCreatedOrder.short_code}</strong> (R$ {lastCreatedOrder.total}) gerado no banco e enviado ao Kanban e KDS!
                                </span>
                            </div>
                            <button
                                type="button"
                                onClick={() => router.visit('/orders')}
                                className="h-7 px-3 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-[11px] font-semibold cursor-pointer shadow-xs"
                            >
                                Abrir Gestor de Pedidos →
                            </button>
                        </div>
                    )}

                    {/* 1. OMNICHANNEL INBOX (WHATSAPP, INSTAGRAM, FACEBOOK, GOOGLE) */}
                    {(activeSection === 'all' || activeSection === 'omnichannel') && (
                        <div className="space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="flex items-center gap-1.5 flex-wrap">
                                    {[
                                        { key: 'all', label: `Todos (${conversations.length})` },
                                        { key: 'whatsapp', label: 'WhatsApp' },
                                        { key: 'instagram', label: 'Instagram DM' },
                                        { key: 'facebook', label: 'Facebook' },
                                        { key: 'tiktok', label: 'TikTok' },
                                        { key: 'google_business', label: 'Google Meu Negócio' },
                                    ].map((ch) => (
                                        <button
                                            key={ch.key}
                                            type="button"
                                            onClick={() => setChannelFilter(ch.key)}
                                            className={`h-7 px-3 rounded-full text-xs font-semibold border transition-colors cursor-pointer ${
                                                channelFilter === ch.key
                                                    ? 'bg-purple-500/15 border-purple-500/40 text-purple-500'
                                                    : 'bg-surface border-border-subtle text-text-muted hover:text-text-main'
                                            }`}
                                        >
                                            {ch.label}
                                        </button>
                                    ))}
                                </div>

                                <div className="flex items-center gap-2 flex-wrap">
                                    <button
                                        type="button"
                                        onClick={handleToggleGlobalBot}
                                        disabled={togglingGlobalBot}
                                        className={`h-8 px-3 rounded-lg text-xs font-bold inline-flex items-center gap-1.5 border transition-colors cursor-pointer shadow-xs ${
                                            globalBotEnabled
                                                ? 'bg-emerald-600 hover:bg-emerald-700 border-emerald-600 text-white pf-keep-white'
                                                : 'bg-red-600 hover:bg-red-700 border-red-600 text-white pf-keep-white'
                                        }`}
                                        title="Pausar ou reativar respostas automáticas do bot para todos os clientes"
                                    >
                                        <span className="material-symbols-outlined text-[15px]">
                                            {globalBotEnabled ? 'smart_toy' : 'pause_circle'}
                                        </span>
                                        {togglingGlobalBot
                                            ? 'Atualizando...'
                                            : globalBotEnabled
                                                ? 'Bot da Loja: Ligado'
                                                : 'Bot da Loja: Pausado'}
                                    </button>

                                    <button
                                        type="button"
                                        onClick={() => router.reload({ only: ['conversations'], preserveState: true, preserveScroll: true })}
                                        className="h-8 px-2.5 rounded-lg bg-surface hover:bg-surface-hover border border-border-subtle text-text-main text-xs font-semibold inline-flex items-center gap-1 cursor-pointer"
                                        title="Atualizar conversas agora"
                                    >
                                        <span className="material-symbols-outlined text-[15px]">refresh</span>
                                        Atualizar
                                    </button>

                                    <button
                                        type="button"
                                        onClick={() => setIsNewConvOpen(true)}
                                        className="h-8 px-3 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-semibold inline-flex items-center gap-1 cursor-pointer shadow-xs"
                                    >
                                        <span className="material-symbols-outlined text-[14px]">add_comment</span>
                                        Nova Conversa
                                    </button>
                                </div>
                            </div>

                            {!globalBotEnabled && (
                                <div className="p-3.5 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-300 dark:border-red-700/60 flex flex-wrap items-center justify-between gap-3">
                                    <div className="flex items-center gap-2 text-xs font-semibold text-red-900 dark:text-red-200">
                                        <span className="material-symbols-outlined text-[18px] text-red-700 dark:text-red-300">pause_circle</span>
                                        <span>
                                            <strong>Bot Pausado Globalmente:</strong> a IA não está respondendo automaticamente nenhum cliente. As mensagens continuam chegando aqui para resposta manual.
                                        </span>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={handleToggleGlobalBot}
                                        disabled={togglingGlobalBot}
                                        className="h-7 px-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-xs font-bold cursor-pointer shadow-xs"
                                    >
                                        Religar Bot da Loja
                                    </button>
                                </div>
                            )}

                            {deliveryFeedback && (
                                <div className={`p-3 rounded-xl border text-xs font-semibold flex flex-wrap items-center justify-between gap-2 ${
                                    deliveryFeedback.type === 'success'
                                        ? 'bg-emerald-50 dark:bg-emerald-950/35 border-emerald-300 dark:border-emerald-700/60 text-emerald-900 dark:text-emerald-200'
                                        : deliveryFeedback.type === 'error'
                                            ? 'bg-red-50 dark:bg-red-950/35 border-red-300 dark:border-red-700/60 text-red-900 dark:text-red-200'
                                            : 'bg-amber-50 dark:bg-amber-950/35 border-amber-300 dark:border-amber-700/60 text-amber-900 dark:text-amber-200'
                                }`}>
                                    <div className="flex items-center gap-2">
                                        <span className="material-symbols-outlined text-[16px]">
                                            {deliveryFeedback.type === 'success' ? 'check_circle' : deliveryFeedback.type === 'error' ? 'error' : 'info'}
                                        </span>
                                        <span>{deliveryFeedback.text}</span>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        {deliveryFeedback.fallbackUrl && (
                                            <a
                                                href={deliveryFeedback.fallbackUrl}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="h-7 px-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-[11px] font-bold inline-flex items-center gap-1"
                                            >
                                                <span className="material-symbols-outlined text-[14px]">open_in_new</span>
                                                Abrir no WhatsApp
                                            </a>
                                        )}
                                        <button
                                            type="button"
                                            onClick={() => setDeliveryFeedback(null)}
                                            className="text-current opacity-70 hover:opacity-100 cursor-pointer"
                                            aria-label="Fechar aviso"
                                        >
                                            <span className="material-symbols-outlined text-[15px]">close</span>
                                        </button>
                                    </div>
                                </div>
                            )}

                            <div className="grid grid-cols-1 lg:grid-cols-12 gap-4">
                                {/* Col 1: Thread List */}
                                <div className="lg:col-span-3 bg-surface border border-border-subtle rounded-2xl overflow-hidden flex flex-col h-[460px]">
                                    <div className="px-3.5 py-2.5 border-b border-border-subtle flex items-center justify-between">
                                        <span className="text-xs font-bold text-text-main">Conversas Ativas</span>
                                        <span className="text-[10px] text-emerald-500 font-semibold">• Banco em tempo real</span>
                                    </div>
                                    <div className="flex-1 overflow-y-auto divide-y divide-border-subtle">
                                        {filteredConversations.map((conv) => {
                                            const meta = CHANNEL_META[conv.channel] || CHANNEL_META.whatsapp;
                                            const isSelected = activeConversation?.id === conv.id;
                                            const itemsCount = conv.draft_cart?.items?.length || 0;
                                            return (
                                                <button
                                                    key={conv.id}
                                                    type="button"
                                                    onClick={() => setSelectedConvId(conv.id)}
                                                    className={`w-full text-left p-3 transition-colors cursor-pointer block ${
                                                        isSelected ? 'bg-purple-500/10 border-l-2 border-purple-600' : 'hover:bg-surface-hover'
                                                    }`}
                                                >
                                                    <div className="flex items-center justify-between gap-1 mb-1">
                                                        <span className={`px-1.5 py-0.5 rounded text-[9px] font-bold border ${meta.badge}`}>
                                                            {meta.label}
                                                        </span>
                                                        <span className={`text-[9px] font-bold ${
                                                            conv.status === 'order_closed'
                                                                ? 'text-emerald-500'
                                                                : conv.ai_enabled
                                                                    ? 'text-purple-500'
                                                                    : 'text-amber-500'
                                                        }`}>
                                                            {conv.status === 'order_closed' ? '✓ Pedido Criado' : conv.ai_enabled ? '🤖 IA Ativa' : '👤 Humano'}
                                                        </span>
                                                    </div>
                                                    <p className="text-xs font-bold text-text-main truncate">{conv.customer_name}</p>
                                                    <p className="text-[10px] text-text-muted truncate font-mono">
                                                        {conv.customer_handle || conv.customer_phone || 'Sem telefone'}
                                                    </p>
                                                    {itemsCount > 0 && (
                                                        <div className="mt-1.5 inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-500/10 text-emerald-500 text-[10px] font-bold">
                                                            🛒 {itemsCount} item(ns) • {formatBRL(conv.draft_cart?.total || 0)}
                                                        </div>
                                                    )}
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>

                                {/* Col 2: Active Chat Window */}
                                <div className="lg:col-span-5 bg-surface border border-border-subtle rounded-2xl overflow-hidden flex flex-col h-[460px]">
                                    <div className={`px-4 py-2.5 ${activeChannelMeta.headerBg} text-white pf-keep-white flex items-center justify-between gap-2`}>
                                        <div className="flex items-center gap-2 min-w-0">
                                            <span className="material-symbols-outlined text-[18px]">{activeChannelMeta.icon}</span>
                                            <div className="min-w-0">
                                                <p className="text-xs font-bold leading-tight truncate">
                                                    {activeConversation?.customer_name || 'Atendimento IA'} • {activeChannelMeta.label}
                                                </p>
                                                <p className="text-[10px] opacity-85 truncate">
                                                    {activeConversation?.ai_enabled ? `Atendido por ${configForm.data.agent_name} IA 24h` : 'Atendimento Humano Assumido'}
                                                </p>
                                            </div>
                                        </div>

                                        <div className="flex items-center gap-1.5 shrink-0">
                                            <button
                                                type="button"
                                                onClick={handleToggleConversationAi}
                                                className={`h-7 px-2.5 rounded-lg text-[10px] font-bold cursor-pointer inline-flex items-center gap-1 transition-colors ${
                                                    activeConversation?.ai_enabled
                                                        ? 'bg-amber-500 hover:bg-amber-600 text-slate-950'
                                                        : 'bg-emerald-500 hover:bg-emerald-600 text-slate-950'
                                                }`}
                                                title="Alternar entre Bot IA e Operador Humano nesta conversa"
                                            >
                                                <span className="material-symbols-outlined text-[13px]">
                                                    {activeConversation?.ai_enabled ? 'pause' : 'play_arrow'}
                                                </span>
                                                {activeConversation?.ai_enabled ? 'Pausar Bot' : 'Reativar Bot'}
                                            </button>
                                            <button
                                                type="button"
                                                onClick={isSaasHqMode ? handleConvertConversationToTrial : handleCreateRealOrder}
                                                disabled={isSaasHqMode ? convertingTrial : creatingOrder}
                                                className="h-7 px-2.5 rounded-lg bg-white/20 hover:bg-white/30 text-white text-[11px] font-semibold cursor-pointer inline-flex items-center gap-1 shadow-xs"
                                            >
                                                <span className="material-symbols-outlined text-[14px]">
                                                    {isSaasHqMode ? 'rocket_launch' : 'receipt_long'}
                                                </span>
                                                {isSaasHqMode
                                                    ? (convertingTrial ? 'Criando...' : 'Gerar Trial 15d')
                                                    : (creatingOrder ? 'Criando...' : 'Gerar Pedido Real')}
                                            </button>
                                        </div>
                                    </div>

                                    {activeConversation && !activeConversation.ai_enabled && (
                                        <div className="px-3.5 py-2 bg-amber-100 dark:bg-amber-950/60 border-b border-amber-300 dark:border-amber-700/60 flex items-center justify-between gap-2 text-[11px] font-semibold text-amber-950 dark:text-amber-200">
                                            <span className="flex items-center gap-1.5">
                                                <span className="material-symbols-outlined text-[15px] text-amber-800 dark:text-amber-300">front_hand</span>
                                                Atendimento manual ativo (Bot pausado para este cliente)
                                            </span>
                                            <button
                                                type="button"
                                                onClick={handleToggleConversationAi}
                                                className="px-2 py-0.5 rounded bg-emerald-700 hover:bg-emerald-800 text-white pf-keep-white text-[10px] font-bold cursor-pointer shrink-0"
                                            >
                                                Reativar Bot
                                            </button>
                                        </div>
                                    )}

                                    <div className="flex-1 overflow-y-auto p-3 space-y-2.5 bg-[#ECE5DD] dark:bg-[#0B141A]">
                                        {(activeConversation?.messages || []).map((m, idx) => (
                                            <div key={m.id || idx} className={`flex ${m.sender === 'client' ? 'justify-end' : 'justify-start'}`}>
                                                <div className={`max-w-[88%] px-3 py-2 rounded-xl text-xs whitespace-pre-line shadow-xs ${
                                                    m.sender === 'client'
                                                        ? 'bg-[#DCF8C6] text-slate-900'
                                                        : m.sender === 'agent'
                                                            ? 'bg-purple-100 text-slate-900 border border-purple-300'
                                                            : 'bg-white text-slate-900'
                                                }`}>
                                                    <div className="text-[9px] font-bold opacity-60 mb-0.5 uppercase">
                                                        {m.sender === 'client' ? activeConversation?.customer_name : m.sender === 'agent' ? 'Operador da Loja' : `${configForm.data.agent_name} IA`}
                                                    </div>
                                                    {m.content || m.text}
                                                </div>
                                            </div>
                                        ))}
                                        <div ref={chatEndRef} />
                                    </div>

                                    <form onSubmit={handleSendMessage} className="p-2.5 border-t border-border-subtle bg-surface space-y-1.5">
                                        <div className="flex items-center justify-between gap-2 flex-wrap text-[10px]">
                                            <div className="flex items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    onClick={() => setSendMode('operator')}
                                                    className={`px-2 py-0.5 rounded font-bold cursor-pointer ${
                                                        sendMode === 'operator' ? 'bg-emerald-600 text-white pf-keep-white' : 'text-text-muted hover:text-text-main'
                                                    }`}
                                                >
                                                    Responder como Loja
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => setSendMode('client_sim')}
                                                    className={`px-2 py-0.5 rounded font-semibold cursor-pointer ${
                                                        sendMode === 'client_sim' ? 'bg-purple-600 text-white pf-keep-white' : 'text-text-muted hover:text-text-main'
                                                    }`}
                                                >
                                                    Simular Cliente (Testar IA)
                                                </button>
                                            </div>
                                            {sendMode === 'operator' ? (
                                                <span className="text-[10px] font-medium text-emerald-700 dark:text-emerald-400">
                                                    Envia no WhatsApp e pausa o bot
                                                </span>
                                            ) : (
                                                <button
                                                    type="button"
                                                    onClick={() => setChatInput(
                                                        isSaasHqMode
                                                            ? 'Tenho uma pizzaria em Torres com 40 pedidos/dia e pago muito iFood. Quanto custa?'
                                                            : 'Quero 1 Pizza Calabresa na Rua Sete de Setembro, 500 no PIX'
                                                    )}
                                                    className="text-purple-600 dark:text-purple-400 hover:underline cursor-pointer"
                                                >
                                                    + Preencher exemplo
                                                </button>
                                            )}
                                        </div>
                                        <div className="flex gap-2">
                                            <input
                                                type="text"
                                                value={chatInput}
                                                onChange={(e) => setChatInput(e.target.value)}
                                                placeholder={
                                                    sendMode === 'operator'
                                                        ? 'Digite sua mensagem manual para enviar ao WhatsApp do cliente...'
                                                        : (isSaasHqMode
                                                            ? 'Simule um dono de restaurante (ex: Tenho uma pizzaria e quero testar 15 dias)...'
                                                            : 'Digite um pedido teste (ex: Quero 2 pizzas, bairro Centro, cupom VOLTA10)...')
                                                }
                                                className="flex-1 h-8 px-3 rounded-full border border-border-subtle bg-background-dark text-xs text-text-main"
                                            />
                                            <button
                                                type="submit"
                                                disabled={sending}
                                                className="h-8 px-3.5 rounded-full bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-xs font-semibold cursor-pointer shadow-xs"
                                            >
                                                {sending ? '...' : 'Enviar'}
                                            </button>
                                        </div>
                                    </form>
                                </div>

                                {/* Col 3: Live Parsed Cart (Restaurant) OR B2B Lead Qualification (SaaS HQ) */}
                                <div className="lg:col-span-4 space-y-4">
                                    {isSaasHqMode ? (
                                        <div className="bg-surface border border-border-subtle rounded-2xl p-4 space-y-3">
                                            <div className="flex items-center justify-between">
                                                <h3 className="text-xs font-bold text-text-main uppercase tracking-wider flex items-center gap-1.5">
                                                    <span className="material-symbols-outlined text-[16px] text-purple-500">person_search</span>
                                                    Qualificação Lead B2B
                                                </h3>
                                                <span className="px-2 py-0.5 rounded-full bg-purple-500/10 text-purple-500 text-[10px] font-bold">
                                                    Funil SaaS HQ
                                                </span>
                                            </div>

                                            <div className="space-y-2 text-xs">
                                                <input
                                                    type="text"
                                                    value={leadDraft.restaurant_name}
                                                    onChange={(e) => setLeadDraft({ ...leadDraft, restaurant_name: e.target.value })}
                                                    placeholder="Nome do restaurante (ex: Pizzaria Forno Sul)"
                                                    className="w-full h-8 px-2.5 rounded-lg border border-border-subtle bg-background-dark text-text-main"
                                                />
                                                <div className="grid grid-cols-2 gap-2">
                                                    <input
                                                        type="text"
                                                        value={leadDraft.segment}
                                                        onChange={(e) => setLeadDraft({ ...leadDraft, segment: e.target.value })}
                                                        placeholder="Segmento (Pizzaria...)"
                                                        className="w-full h-8 px-2.5 rounded-lg border border-border-subtle bg-background-dark text-text-main"
                                                    />
                                                    <input
                                                        type="text"
                                                        value={leadDraft.city}
                                                        onChange={(e) => setLeadDraft({ ...leadDraft, city: e.target.value })}
                                                        placeholder="Cidade - UF"
                                                        className="w-full h-8 px-2.5 rounded-lg border border-border-subtle bg-background-dark text-text-main"
                                                    />
                                                </div>
                                                <input
                                                    type="email"
                                                    value={leadDraft.email}
                                                    onChange={(e) => setLeadDraft({ ...leadDraft, email: e.target.value })}
                                                    placeholder="E-mail do gestor (p/ ativar Trial 15d)"
                                                    className="w-full h-8 px-2.5 rounded-lg border border-border-subtle bg-background-dark text-text-main"
                                                />
                                            </div>

                                            <div className="grid grid-cols-2 gap-2">
                                                <button
                                                    type="button"
                                                    onClick={handleSaveSaasLead}
                                                    disabled={savingLead || !activeConversation}
                                                    className="h-8 rounded-xl border border-purple-500/40 bg-purple-500/10 hover:bg-purple-500/20 text-purple-300 text-[11px] font-bold cursor-pointer"
                                                >
                                                    {savingLead ? 'Salvando...' : 'Salvar no Funil'}
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={handleConvertConversationToTrial}
                                                    disabled={convertingTrial || !activeConversation}
                                                    className="h-8 rounded-xl bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-[11px] font-bold cursor-pointer"
                                                >
                                                    {convertingTrial ? 'Criando...' : 'Criar Trial 15d'}
                                                </button>
                                            </div>
                                        </div>
                                    ) : (
                                        <div className="bg-surface border border-border-subtle rounded-2xl p-4 space-y-3">
                                            <div className="flex items-center justify-between">
                                                <h3 className="text-xs font-bold text-text-main uppercase tracking-wider flex items-center gap-1.5">
                                                    <span className="material-symbols-outlined text-[16px] text-purple-500">shopping_bag</span>
                                                    Carrinho Extraído pela IA
                                                </h3>
                                                <span className="px-2 py-0.5 rounded-full bg-purple-500/10 text-purple-500 text-[10px] font-bold">
                                                    NLP Catálogo Real
                                                </span>
                                            </div>

                                            {(draftCart.items || []).length === 0 ? (
                                                <p className="text-xs text-text-muted py-3 text-center border border-dashed border-border-subtle rounded-xl">
                                                    Cite qualquer produto do cardápio no chat para a IA montar o pedido automaticamente.
                                                </p>
                                            ) : (
                                                <div className="space-y-1.5 text-xs">
                                                    {draftCart.items.map((it, idx) => (
                                                        <div key={idx} className="flex items-center justify-between py-1 border-b border-border-subtle">
                                                            <span className="font-semibold text-text-main">{it.quantity}x {it.name}</span>
                                                            <span className="font-mono text-text-main">{formatBRL(it.subtotal)}</span>
                                                        </div>
                                                    ))}
                                                    <div className="flex justify-between text-[11px] text-text-muted pt-1">
                                                        <span>Entrega ({activeConversation?.neighborhood_name || 'Padrão'}):</span>
                                                        <span className="font-mono">{formatBRL(draftCart.delivery_fee)}</span>
                                                    </div>
                                                    {draftCart.discount > 0 && (
                                                        <div className="flex justify-between text-[11px] text-emerald-500">
                                                            <span>Cupom ({draftCart.coupon_code}):</span>
                                                            <span className="font-mono">-{formatBRL(draftCart.discount)}</span>
                                                        </div>
                                                    )}
                                                    <div className="flex justify-between text-xs font-bold text-text-main pt-1 border-t border-border-subtle">
                                                        <span>Total Extraído:</span>
                                                        <span className="font-mono text-purple-500">{formatBRL(draftCart.total)}</span>
                                                    </div>
                                                    <p className="text-[10px] text-text-muted truncate">
                                                        📍 {activeConversation?.delivery_address || 'Endereço aguardando confirmação'} • 💳 {String(activeConversation?.payment_method || 'pix').toUpperCase()}
                                                    </p>
                                                </div>
                                            )}

                                            <button
                                                type="button"
                                                onClick={handleCreateRealOrder}
                                                disabled={creatingOrder}
                                                className="w-full h-8 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-semibold cursor-pointer inline-flex items-center justify-center gap-1.5 shadow-xs"
                                            >
                                                <span className="material-symbols-outlined text-[15px]">send_to_mobile</span>
                                                Converter Conversa em Pedido no Kanban
                                            </button>
                                        </div>
                                    )}

                                    {/* Quick Bot Settings */}
                                    <form onSubmit={handleSaveConfig} className="bg-surface border border-border-subtle rounded-2xl p-4 space-y-2.5">
                                        <div className="flex items-center justify-between">
                                            <span className="text-xs font-bold text-text-main">Configuração do Bot 24h</span>
                                            <label className="inline-flex items-center gap-1.5 text-xs font-semibold text-text-main cursor-pointer">
                                                <input
                                                    type="checkbox"
                                                    checked={configForm.data.enabled}
                                                    onChange={(e) => configForm.setData('enabled', e.target.checked)}
                                                    className="w-3.5 h-3.5 rounded text-purple-600"
                                                />
                                                Ativo
                                            </label>
                                        </div>
                                        <div className="grid grid-cols-2 gap-2">
                                            <div>
                                                <label className="block text-[10px] font-semibold text-text-muted mb-0.5">Nome da IA</label>
                                                <input
                                                    type="text"
                                                    value={configForm.data.agent_name}
                                                    onChange={(e) => configForm.setData('agent_name', e.target.value)}
                                                    className="w-full h-8 px-2.5 rounded-lg border border-border-subtle bg-background-dark text-xs text-text-main"
                                                />
                                            </div>
                                            <div>
                                                <label className="block text-[10px] font-semibold text-text-muted mb-0.5">Instagram (@)</label>
                                                <input
                                                    type="text"
                                                    value={configForm.data.instagram_handle}
                                                    onChange={(e) => configForm.setData('instagram_handle', e.target.value)}
                                                    className="w-full h-8 px-2.5 rounded-lg border border-border-subtle bg-background-dark text-xs text-text-main"
                                                />
                                            </div>
                                        </div>
                                        <div>
                                            <label className="block text-[10px] font-semibold text-text-muted mb-0.5">Saudação Padrão</label>
                                            <textarea
                                                rows="2"
                                                value={configForm.data.greeting}
                                                onChange={(e) => configForm.setData('greeting', e.target.value)}
                                                className="w-full p-2 rounded-lg border border-border-subtle bg-background-dark text-xs text-text-main resize-none"
                                            />
                                        </div>
                                        <button
                                            type="submit"
                                            disabled={configForm.processing}
                                            className="w-full h-8 rounded-lg bg-surface-hover hover:bg-purple-600 hover:text-white border border-border-subtle text-xs font-semibold text-text-main transition-colors cursor-pointer"
                                        >
                                            Salvar Configuração do Bot
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    )}

                    {/* 2. SOCIAL MEDIA & GOOGLE MEU NEGÓCIO HUB (KLEBER IA) */}
                    {(activeSection === 'all' || activeSection === 'social') && (
                        <div className="bg-surface border border-border-subtle rounded-2xl p-5 space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <span className="px-2 py-0.5 rounded-full bg-purple-500/10 text-purple-500 text-[10px] font-bold uppercase">
                                        Lucas IA • Redes Sociais & Google
                                    </span>
                                    <h3 className="text-sm font-bold text-text-main mt-1">
                                        Automação de Conteúdo para Instagram, Facebook e Google Meu Negócio
                                    </h3>
                                </div>
                                <div className="flex items-center gap-2">
                                    <button
                                        type="button"
                                        onClick={() => handleExecuteAgent('kleber')}
                                        className="h-8 px-3 rounded-lg bg-purple-500/15 hover:bg-purple-600 text-purple-500 hover:text-white text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer transition-colors"
                                    >
                                        <span className="material-symbols-outlined text-[15px]">auto_awesome</span>
                                        Gerar Pacote de Posts com IA
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setIsNewPostOpen(true)}
                                        className="h-8 px-3 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-semibold inline-flex items-center gap-1 cursor-pointer"
                                    >
                                        <span className="material-symbols-outlined text-[15px]">add</span>
                                        Novo Post / Reels
                                    </button>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3.5">
                                {socialPosts.map((post) => (
                                    <div key={post.id} className="p-4 rounded-xl border border-border-subtle bg-background-dark flex flex-col justify-between gap-3">
                                        <div className="space-y-2">
                                            <div className="flex items-center justify-between gap-1">
                                                <span className="px-2 py-0.5 rounded-full bg-purple-500/15 text-purple-400 text-[10px] font-bold uppercase">
                                                    {post.platform} • {post.post_type}
                                                </span>
                                                <span className={`text-[10px] font-bold ${
                                                    post.status === 'published' ? 'text-emerald-500' : 'text-amber-500'
                                                }`}>
                                                    {post.status === 'published' ? '✓ Publicado' : 'Agendado'}
                                                </span>
                                            </div>
                                            <h4 className="text-xs font-bold text-text-main">{post.title}</h4>
                                            <p className="text-[11px] text-text-muted line-clamp-3 whitespace-pre-line">{post.caption}</p>
                                            {post.hashtags && (
                                                <p className="text-[10px] text-purple-500 font-mono truncate">{post.hashtags}</p>
                                            )}
                                        </div>

                                        <div className="space-y-2 pt-2 border-t border-border-subtle">
                                            <div className="flex items-center justify-between text-[10px] text-text-muted">
                                                <span>❤️ {post.likes_count} curtidas</span>
                                                <span>🔗 {post.clicks_count} cliques UTM</span>
                                            </div>
                                            <div className="flex items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        navigator.clipboard.writeText(`${post.caption}\n\n${post.hashtags || ''}\n${post.cta_url || ''}`);
                                                        alert('Legenda + Link UTM copiados com sucesso!');
                                                    }}
                                                    className="flex-1 h-7 rounded-lg border border-border-subtle hover:bg-surface-hover text-[10px] font-semibold text-text-main cursor-pointer"
                                                >
                                                    Copiar
                                                </button>
                                                {post.status !== 'published' && (
                                                    <button
                                                        type="button"
                                                        onClick={() => router.post(`/ai-agents/social-posts/${post.id}/publish`, {}, { preserveScroll: true })}
                                                        className="flex-1 h-7 rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-[10px] font-semibold cursor-pointer"
                                                    >
                                                        Publicar
                                                    </button>
                                                )}
                                                <button
                                                    type="button"
                                                    onClick={() => router.delete(`/ai-agents/social-posts/${post.id}`, { preserveScroll: true })}
                                                    className="h-7 px-2 rounded-lg text-text-muted hover:text-red-500 cursor-pointer"
                                                >
                                                    <span className="material-symbols-outlined text-[14px]">delete</span>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    {/* 3. 11 AUTONOMOUS AI AGENTS GRID */}
                    {(activeSection === 'all' || activeSection === 'agents') && (
                        <div className="space-y-3">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h3 className="text-sm font-bold text-text-main">Equipe de 11 Agentes Autônomos Especializados</h3>
                                    <p className="text-xs text-text-muted">Ative o Piloto Automático ou dispare ações reais no banco de dados com 1 clique</p>
                                </div>
                                <button
                                    type="button"
                                    onClick={handleRunAllAutonomous}
                                    disabled={runningCycle}
                                    className="h-8 px-3.5 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer shadow-xs"
                                >
                                    <span className="material-symbols-outlined text-[16px]">play_circle</span>
                                    {runningCycle ? 'Executando Ciclo...' : 'Rodar Ciclo Autônomo (Todos os Agentes)'}
                                </button>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3.5">
                                {agents.map((ag) => (
                                    <div key={ag.id} className="bg-surface border border-border-subtle rounded-xl p-4 space-y-3 hover:border-purple-500/40 transition-all flex flex-col justify-between">
                                        <div className="space-y-2">
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="text-[10px] font-mono uppercase px-2 py-0.5 rounded-full bg-purple-500/10 text-purple-600 dark:text-purple-400 font-bold">
                                                    {ag.category}
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={() => handleToggleAutonomy(ag.id)}
                                                    className={`px-2 py-0.5 rounded-full text-[10px] font-bold border cursor-pointer ${
                                                        ag.is_autonomous
                                                            ? 'bg-emerald-500/10 text-emerald-500 border-emerald-500/25'
                                                            : 'bg-slate-500/10 text-text-muted border-border-subtle'
                                                    }`}
                                                    title="Alternar Piloto Automático deste Agente"
                                                >
                                                    {ag.is_autonomous ? '⚡ Autônomo ON' : 'Manual'}
                                                </button>
                                            </div>

                                            <div className="flex items-center justify-between gap-2.5">
                                                <div className="flex items-center gap-2.5 min-w-0">
                                                    <AgentAvatar
                                                        agentId={ag.id}
                                                        name={ag.name}
                                                        avatarUrl={ag.avatar_url}
                                                        size="md"
                                                    />
                                                    <div className="min-w-0">
                                                        <h4 className="text-sm font-bold text-text-main truncate">{ag.name}</h4>
                                                        <p className="text-[11px] font-medium text-text-muted truncate">{ag.role}</p>
                                                    </div>
                                                </div>
                                                <span className="text-[10px] font-mono text-purple-500 font-bold shrink-0">{ag.status}</span>
                                            </div>

                                            <p className="text-xs text-text-muted leading-relaxed pt-1 border-t border-border-subtle">
                                                {ag.insight}
                                            </p>

                                            {ag.last_result_summary && (
                                                <div className="p-2 rounded-lg bg-purple-500/5 border border-purple-500/20 text-[10px] text-text-main leading-snug">
                                                    <strong className="text-purple-500">Última ação ({ag.runs_count}x):</strong> {ag.last_result_summary}
                                                </div>
                                            )}
                                        </div>

                                        <button
                                            type="button"
                                            onClick={() => handleExecuteAgent(ag.id)}
                                            disabled={runningAgentId === ag.id}
                                            className="w-full h-8 rounded-lg bg-purple-600/15 hover:bg-purple-600 text-purple-600 hover:text-white dark:bg-purple-500/15 dark:hover:bg-purple-600 dark:text-purple-300 dark:hover:text-white text-[11px] font-semibold transition-all cursor-pointer inline-flex items-center justify-center gap-1"
                                        >
                                            <span className="material-symbols-outlined text-[14px]">bolt</span>
                                            {runningAgentId === ag.id ? 'Executando...' : (ag.action_label || 'Executar Ação')}
                                        </button>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    {/* 4. EXECUTION AUDIT LOGS */}
                    {(activeSection === 'all' || activeSection === 'logs') && (
                        <div className="bg-surface border border-border-subtle rounded-2xl overflow-hidden">
                            <div className="px-4 py-3 border-b border-border-subtle flex items-center justify-between">
                                <h3 className="text-xs font-bold text-text-main uppercase tracking-wider">
                                    Histórico Auditável de Execuções dos Agentes
                                </h3>
                                <span className="text-[11px] text-text-muted">{agentRuns.length} execução(ões) registrada(s)</span>
                            </div>
                            <div className="overflow-x-auto">
                                <table className="w-full text-left border-collapse text-xs">
                                    <thead>
                                        <tr className="border-b border-border-subtle bg-black/5 dark:bg-black/20 text-[11px] font-bold text-text-muted uppercase">
                                            <th className="px-4 py-2.5">Agente</th>
                                            <th className="px-4 py-2.5">Ação Executada</th>
                                            <th className="px-4 py-2.5">Gatilho</th>
                                            <th className="px-4 py-2.5">Resultado Real no Sistema</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border-subtle">
                                        {agentRuns.length === 0 ? (
                                            <tr>
                                                <td colSpan={4} className="px-4 py-8 text-center text-text-muted">
                                                    Nenhuma execução registrada ainda. Clique em "Executar Ação" em qualquer agente acima.
                                                </td>
                                            </tr>
                                        ) : (
                                            agentRuns.map((run) => (
                                                <tr key={run.id} className="hover:bg-surface-hover">
                                                    <td className="px-4 py-2.5 font-bold text-purple-500">{run.agent_name}</td>
                                                    <td className="px-4 py-2.5 font-semibold text-text-main">{run.action_title}</td>
                                                    <td className="px-4 py-2.5">
                                                        <span className="px-2 py-0.5 rounded-full bg-purple-500/10 text-purple-500 text-[10px] font-bold uppercase">
                                                            {run.trigger_type}
                                                        </span>
                                                    </td>
                                                    <td className="px-4 py-2.5 text-text-muted">{run.result_summary}</td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}
                </div>
            </div>

            {/* Modal Nova Conversa Omnichannel */}
            {isNewConvOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs" onClick={() => setIsNewConvOpen(false)}>
                    <div className="bg-surface w-full max-w-md rounded-2xl border border-border-subtle p-5 space-y-4" onClick={(e) => e.stopPropagation()}>
                        <h3 className="text-sm font-bold text-text-main">Iniciar Nova Conversa Omnichannel</h3>
                        <form onSubmit={handleCreateConversation} className="space-y-3 text-xs">
                            <div>
                                <label className="block font-semibold text-text-muted mb-1">Canal de Origem</label>
                                <select
                                    value={newConvData.channel}
                                    onChange={(e) => setNewConvData({ ...newConvData, channel: e.target.value })}
                                    className="w-full h-9 px-2.5 rounded-lg border border-border-subtle bg-background-dark text-text-main"
                                >
                                    <option value="whatsapp">WhatsApp</option>
                                    <option value="instagram">Instagram Direct</option>
                                    <option value="facebook">Facebook Messenger</option>
                                    <option value="tiktok">TikTok</option>
                                    <option value="google_business">Google Meu Negócio</option>
                                </select>
                            </div>
                            <div>
                                <label className="block font-semibold text-text-muted mb-1">Nome do Cliente</label>
                                <input
                                    type="text"
                                    required
                                    value={newConvData.customer_name}
                                    onChange={(e) => setNewConvData({ ...newConvData, customer_name: e.target.value })}
                                    placeholder="Ex: Lucas Ferreira"
                                    className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-background-dark text-text-main"
                                />
                            </div>
                            <div className="grid grid-cols-2 gap-2">
                                <div>
                                    <label className="block font-semibold text-text-muted mb-1">WhatsApp / Telefone</label>
                                    <input
                                        type="text"
                                        value={newConvData.customer_phone}
                                        onChange={(e) => setNewConvData({ ...newConvData, customer_phone: e.target.value })}
                                        placeholder="51999998888"
                                        className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-background-dark text-text-main"
                                    />
                                </div>
                                <div>
                                    <label className="block font-semibold text-text-muted mb-1">@Usuário / Perfil</label>
                                    <input
                                        type="text"
                                        value={newConvData.customer_handle}
                                        onChange={(e) => setNewConvData({ ...newConvData, customer_handle: e.target.value })}
                                        placeholder="@lucas.rs"
                                        className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-background-dark text-text-main"
                                    />
                                </div>
                            </div>
                            <div className="flex justify-end gap-2 pt-2">
                                <button type="button" onClick={() => setIsNewConvOpen(false)} className="h-8 px-3 rounded-lg text-text-muted cursor-pointer">Cancelar</button>
                                <button type="submit" className="h-8 px-4 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white font-semibold cursor-pointer">
                                    Criar Conversa
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Modal Novo Post Social Media */}
            {isNewPostOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs" onClick={() => setIsNewPostOpen(false)}>
                    <div className="bg-surface w-full max-w-md rounded-2xl border border-border-subtle p-5 space-y-4" onClick={(e) => e.stopPropagation()}>
                        <h3 className="text-sm font-bold text-text-main">Agendar Post Social Media & Google</h3>
                        <form onSubmit={handleCreatePost} className="space-y-3 text-xs">
                            <div className="grid grid-cols-2 gap-2">
                                <div>
                                    <label className="block font-semibold text-text-muted mb-1">Rede Social</label>
                                    <select
                                        value={postForm.data.platform}
                                        onChange={(e) => postForm.setData('platform', e.target.value)}
                                        className="w-full h-9 px-2.5 rounded-lg border border-border-subtle bg-background-dark text-text-main"
                                    >
                                        <option value="instagram">Instagram</option>
                                        <option value="facebook">Facebook</option>
                                        <option value="google_business">Google Meu Negócio</option>
                                        <option value="tiktok">TikTok</option>
                                    </select>
                                </div>
                                <div>
                                    <label className="block font-semibold text-text-muted mb-1">Formato</label>
                                    <select
                                        value={postForm.data.post_type}
                                        onChange={(e) => postForm.setData('post_type', e.target.value)}
                                        className="w-full h-9 px-2.5 rounded-lg border border-border-subtle bg-background-dark text-text-main"
                                    >
                                        <option value="reels">Reels / Vídeo Curto</option>
                                        <option value="story">Sequência de Stories</option>
                                        <option value="feed">Post de Feed</option>
                                        <option value="google_update">Novidade Google Maps</option>
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label className="block font-semibold text-text-muted mb-1">Título do Conteúdo</label>
                                <input
                                    type="text"
                                    required
                                    value={postForm.data.title}
                                    onChange={(e) => postForm.setData('title', e.target.value)}
                                    placeholder="Ex: Reels Terça em Dobro com Cashback"
                                    className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-background-dark text-text-main"
                                />
                            </div>
                            <div>
                                <label className="block font-semibold text-text-muted mb-1">Legenda / Roteiro</label>
                                <textarea
                                    rows="3"
                                    required
                                    value={postForm.data.caption}
                                    onChange={(e) => postForm.setData('caption', e.target.value)}
                                    placeholder="Texto persuasivo com chamada para o cardápio próprio..."
                                    className="w-full p-2.5 rounded-lg border border-border-subtle bg-background-dark text-text-main"
                                />
                            </div>
                            <div>
                                <label className="block font-semibold text-text-muted mb-1">Hashtags</label>
                                <input
                                    type="text"
                                    value={postForm.data.hashtags}
                                    onChange={(e) => postForm.setData('hashtags', e.target.value)}
                                    className="w-full h-9 px-3 rounded-lg border border-border-subtle bg-background-dark text-text-main font-mono"
                                />
                            </div>
                            <div className="flex justify-end gap-2 pt-2">
                                <button type="button" onClick={() => setIsNewPostOpen(false)} className="h-8 px-3 rounded-lg text-text-muted cursor-pointer">Cancelar</button>
                                <button type="submit" disabled={postForm.processing} className="h-8 px-4 rounded-lg bg-purple-600 hover:bg-purple-700 pf-keep-white text-white font-semibold cursor-pointer">
                                    Salvar Publicação
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </AppLayout>
    );
}

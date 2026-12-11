import { useState, useRef, useEffect } from 'react';
import { Head, router } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import AgentAvatar from '@/Components/Brand/AgentAvatar';
import ChatMarkdownText from '@/Components/AiAgents/ChatMarkdownText';

export default function Team({ roster = [], selectedAgent = null, initialMessages = [], prefill = '', aiUsage = null, integrationsStatus = null }) {
    const [currentAgent, setCurrentAgent] = useState(selectedAgent || roster[0] || {});
    const [messages, setMessages] = useState(initialMessages || []);
    const [inputText, setInputText] = useState(prefill || '');
    const [isSending, setIsSending] = useState(false);
    const [expandedActions, setExpandedActions] = useState({});
    const [actionProcessing, setActionProcessing] = useState({});
    const [usageState, setUsageState] = useState(aiUsage);
    const [isListening, setIsListening] = useState(false);
    const messagesEndRef = useRef(null);

    const scrollToBottom = () => {
        messagesEndRef.current?.scrollIntoView?.({ behavior: 'smooth' });
    };

    useEffect(() => {
        scrollToBottom();
    }, [messages]);

    const handleSelectAgent = (agent, prefillMessage = '') => {
        if (agent.id === currentAgent.id && !prefillMessage) return;
        setCurrentAgent(agent);
        const params = { agent: agent.id };
        if (prefillMessage) {
            params.prefill = prefillMessage;
        }
        router.get(
            '/ai-agents/team',
            params,
            {
                preserveState: false,
                preserveScroll: true,
            }
        );
    };

    const handleHandoffClick = (handoff) => {
        if (!handoff?.agent_id) return;
        const target = roster.find((a) => a.id === handoff.agent_id) || {
            id: handoff.agent_id,
            name: handoff.name,
            role: handoff.role,
        };
        handleSelectAgent(target, handoff.suggested_message || '');
    };

    const handleSendMessage = async (textToSend = null) => {
        const text = (textToSend || inputText).trim();
        if (!text || isSending) return;

        setInputText('');
        setIsSending(true);

        // Optimistic UI user message
        const optimisticUserMsg = {
            id: 'temp-' + Date.now(),
            sender: 'user',
            content: text,
            created_at: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }),
            date_group: 'Hoje',
        };
        setMessages((prev) => [...prev, optimisticUserMsg]);

        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const res = await fetch('/ai-agents/team/message', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({
                    agent_id: currentAgent.id,
                    message: text,
                    async: true,
                }),
            });

            const data = await res.json();
            if (data.ai_usage) {
                setUsageState(data.ai_usage);
            }

            if (data.success && data.queued && data.status_url) {
                let completed = false;
                for (let attempt = 0; attempt < 45; attempt++) {
                    await new Promise((resolve) => setTimeout(resolve, 900));
                    const pollRes = await fetch(data.status_url, {
                        headers: { 'Accept': 'application/json' },
                    });
                    if (!pollRes.ok) continue;
                    const pollData = await pollRes.json();
                    if (pollData.ai_usage) {
                        setUsageState(pollData.ai_usage);
                    }
                    if (pollData.status === 'completed' && pollData.agent_message) {
                        setMessages((prev) => [...prev, pollData.agent_message]);
                        completed = true;
                        break;
                    }
                    if (pollData.status === 'failed') {
                        throw new Error(pollData.error || 'Falha no processamento');
                    }
                }
                if (!completed) {
                    throw new Error('Tempo limite excedido ao consultar os dados.');
                }
            } else if (data.success && data.agent_message) {
                setMessages((prev) => [...prev, data.agent_message]);
            }
        } catch {
            setMessages((prev) => [
                ...prev,
                {
                    id: 'err-' + Date.now(),
                    sender: 'agent',
                    content: 'Tive uma instabilidade momentânea ao falar com a IA. Clique em **Tentar novamente** abaixo.',
                    metadata: { retryable: true, original_prompt: text },
                    created_at: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }),
                    date_group: 'Hoje',
                },
            ]);
        } finally {
            setIsSending(false);
        }
    };

    const handlePendingActionDecision = async (actionId, decision, msgId) => {
        if (!actionId || actionProcessing[actionId]) return;
        setActionProcessing((prev) => ({ ...prev, [actionId]: decision }));
        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const res = await fetch(`/ai-agents/team/actions/${actionId}/${decision}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
            });
            const data = await res.json();
            if (data.success) {
                setMessages((prev) => {
                    const updated = prev.map((m) => {
                        if (m.id === msgId && m.metadata?.pending_action?.id === actionId) {
                            return {
                                ...m,
                                metadata: {
                                    ...m.metadata,
                                    pending_action: {
                                        ...m.metadata.pending_action,
                                        status: data.action?.status || (decision === 'approve' ? 'executed' : 'rejected'),
                                        result_summary: data.action?.result_summary,
                                    },
                                },
                            };
                        }
                        return m;
                    });
                    return data.message ? [...updated, data.message] : updated;
                });
            }
        } finally {
            setActionProcessing((prev) => ({ ...prev, [actionId]: null }));
        }
    };

    const handleKeyDown = (e) => {
        if (e.key === 'Enter' && !e.shiftKey) {
            if (e.nativeEvent?.isComposing || e.isComposing || e.keyCode === 229) {
                return;
            }
            e.preventDefault();
            handleSendMessage();
        }
    };

    const toggleActionExpand = (msgId) => {
        setExpandedActions((prev) => ({ ...prev, [msgId]: !prev[msgId] }));
    };

    // Voice dictation using Web Speech API if supported
    const handleToggleVoice = () => {
        const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!SpeechRecognition) {
            alert('Reconhecimento de voz não suportado neste navegador.');
            return;
        }

        if (isListening) {
            setIsListening(false);
            return;
        }

        try {
            const recognition = new SpeechRecognition();
            recognition.lang = 'pt-BR';
            recognition.interimResults = false;
            recognition.onstart = () => setIsListening(true);
            recognition.onend = () => setIsListening(false);
            recognition.onerror = () => setIsListening(false);
            recognition.onresult = (event) => {
                const transcript = event.results[0][0].transcript;
                setInputText((prev) => (prev ? prev + ' ' + transcript : transcript));
            };
            recognition.start();
        } catch {
            setIsListening(false);
        }
    };

    return (
        <AppLayout>
            <Head>
                <title>Time de 11 IAs Autônomas | Pedido Feito</title>
                <meta
                    name="description"
                    content="Converse com os 11 agentes de IA especializados do Pedido Feito: gestão, tráfego, WhatsApp, KDS, cardápio e finanças."
                />
            </Head>

            <div className="p-4 md:p-6 max-w-7xl mx-auto h-[calc(100vh-3rem)] flex flex-col">
                {/* Header breadcrumb & info banner */}
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4 shrink-0">
                    <div>
                        <div className="flex items-center gap-2">
                            <span className="w-2 h-2 rounded-full bg-emerald-500 animate-pulse" />
                            <span className="text-[11px] font-bold uppercase tracking-wider text-purple-400">
                                Seu Time de Agentes
                            </span>
                        </div>
                        <h1 className="text-xl md:text-2xl font-black text-white tracking-tight flex items-center gap-2">
                            Onze agentes trabalhando. <span className="text-purple-400 italic">O chefe é você.</span>
                        </h1>
                        <p className="text-xs text-text-muted mt-0.5">
                            Atendimento, tráfego, postagens, cardápio, logística, cozinha e suporte rodando 24 horas.
                        </p>
                    </div>

                    <div className="flex items-center gap-2">
                        {usageState && (
                            <span
                                title="Consumo mensal da inteligência artificial"
                                className="px-3 py-1.5 rounded-xl bg-emerald-500/10 border border-emerald-500/25 text-xs font-semibold text-emerald-700 dark:text-emerald-300 flex items-center gap-1.5"
                            >
                                <span className="material-symbols-outlined text-[15px]">bolt</span>
                                {usageState.used} / {usageState.limit} msgs
                            </span>
                        )}
                        <span className="px-3 py-1.5 rounded-xl bg-purple-500/12 border border-purple-500/25 text-xs font-semibold text-purple-700 dark:text-purple-300 flex items-center gap-1.5">
                            <span className="material-symbols-outlined text-[16px]">smart_toy</span>
                            11 IAs Ativas
                        </span>
                    </div>
                </div>

                {/* Main 2-column Card View matching Brendi */}
                <div className="flex-1 min-h-0 bg-surface border border-border-subtle rounded-2xl shadow-xl flex flex-col md:flex-row overflow-hidden">
                    {/* Left Column: Agent Roster List */}
                    <div className="w-full md:w-80 lg:w-96 border-r border-border-subtle flex flex-col bg-surface shrink-0">
                        <div className="p-3.5 border-b border-border-subtle flex items-center justify-between">
                            <h2 className="text-sm font-bold text-white flex items-center gap-2">
                                <span className="material-symbols-outlined text-[18px] text-purple-400">group</span>
                                Agentes
                            </h2>
                            <span className="text-[11px] font-semibold text-text-muted">
                                11 disponíveis
                            </span>
                        </div>

                        {/* Roster items */}
                        <div className="flex-1 overflow-y-auto divide-y divide-border-subtle/50 no-scrollbar">
                            {roster.map((agent) => {
                                const isSelected = agent.id === currentAgent.id;
                                return (
                                    <button
                                        key={agent.id}
                                        type="button"
                                        onClick={() => handleSelectAgent(agent)}
                                        className={`w-full text-left p-3 transition-all flex items-start gap-3 cursor-pointer ${
                                            isSelected
                                                ? 'bg-purple-100 dark:bg-purple-500/15 border-l-4 border-purple-600'
                                                : 'hover:bg-surface-hover'
                                        }`}
                                    >
                                        <AgentAvatar
                                            agentId={agent.id}
                                            name={agent.name}
                                            avatarUrl={agent.avatar_url}
                                            size="sm"
                                        />

                                        <div className="flex-1 min-w-0">
                                            <div className="flex items-center justify-between gap-1">
                                                <p className="text-xs font-bold text-white truncate">
                                                    {agent.name}{' '}
                                                    <span className="font-normal text-text-muted">
                                                        · {agent.role}
                                                    </span>
                                                </p>
                                            </div>
                                            <p className="text-[11px] text-text-muted truncate mt-0.5">
                                                {agent.last_message || agent.subtitle}
                                            </p>
                                        </div>
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    {/* Right Column: Live Chat Pane */}
                    <div className="flex-1 flex flex-col bg-slate-50 dark:bg-[#0D0D12]/60 min-w-0">
                        {/* Chat Top Header */}
                        <div className="p-3.5 px-5 border-b border-border-subtle bg-surface flex items-center justify-between gap-3 shrink-0">
                            <div className="flex items-center gap-3 min-w-0">
                                <AgentAvatar
                                    agentId={currentAgent.id}
                                    name={currentAgent.name}
                                    avatarUrl={currentAgent.avatar_url}
                                    size="sm"
                                />
                                <div className="min-w-0">
                                    <h3 className="text-sm font-bold text-white truncate flex items-center gap-1.5">
                                        <span>{currentAgent.name}</span>
                                        <span className="text-text-muted font-normal">· {currentAgent.role}</span>
                                    </h3>
                                    <p className="text-xs text-text-muted truncate">
                                        {currentAgent.subtitle || 'Tire dúvidas sobre as estratégias e ações planejadas.'}
                                    </p>
                                </div>
                            </div>

                            <div className="flex items-center gap-2 shrink-0">
                                <span className="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 border border-emerald-500/25 flex items-center gap-1">
                                    <span className="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse" />
                                    Online
                                </span>
                            </div>
                        </div>

                        {/* Chat Messages Stream */}
                        <div className="flex-1 overflow-y-auto p-4 md:p-6 space-y-4 no-scrollbar">
                            {messages.length === 0 && !isSending && (
                                <div className="h-full flex flex-col items-center justify-center text-center py-10 px-4 space-y-2.5">
                                    <AgentAvatar
                                        agentId={currentAgent.id}
                                        name={currentAgent.name}
                                        avatarUrl={currentAgent.avatar_url}
                                        size="xl"
                                    />
                                    <p className="text-sm font-bold text-white">
                                        Conversa limpa com {currentAgent.name}
                                    </p>
                                    <p className="text-xs text-text-muted max-w-md">
                                        Pergunte qualquer coisa sobre sua operação real ou clique em uma das sugestões abaixo. Todas as respostas consultam os dados reais da sua loja.
                                    </p>
                                </div>
                            )}

                            {messages.map((msg, index) => {
                                const isUser = msg.sender === 'user';
                                const showDateDivider =
                                    index === 0 || messages[index - 1]?.date_group !== msg.date_group;

                                return (
                                    <div key={msg.id || index} className="space-y-3">
                                        {showDateDivider && msg.date_group && (
                                            <div className="flex items-center justify-center my-3">
                                                <span className="text-[10px] font-bold text-text-muted px-2.5 py-0.5 rounded-full bg-surface border border-border-subtle">
                                                    {msg.date_group}
                                                </span>
                                            </div>
                                        )}

                                        <div className={`flex flex-col ${isUser ? 'items-end' : 'items-start'}`}>
                                            {/* Action accordion if agent performed an autonomous action */}
                                            {!isUser && msg.action_taken && (
                                                <div className="mb-1.5 max-w-[85%] md:max-w-[70%]">
                                                    <button
                                                        type="button"
                                                        onClick={() => toggleActionExpand(msg.id)}
                                                        className="text-[11px] font-semibold text-emerald-700 dark:text-emerald-400 hover:text-emerald-600 dark:hover:text-emerald-300 flex items-center gap-1 cursor-pointer transition-colors"
                                                    >
                                                        <span>✓ consultou dados reais</span>
                                                        <span className="material-symbols-outlined text-[14px]">
                                                            {expandedActions[msg.id] ? 'expand_less' : 'chevron_right'}
                                                        </span>
                                                    </button>
                                                    {expandedActions[msg.id] && (
                                                        <div className="mt-1 p-2 rounded-lg bg-slate-50 dark:bg-surface border border-emerald-500/30 text-[11px] text-slate-700 dark:text-slate-200 shadow-sm animate-fadeIn">
                                                            {msg.action_taken}
                                                        </div>
                                                    )}
                                                </div>
                                            )}

                                            {/* Chat Bubble */}
                                            <div
                                                className={`max-w-[85%] md:max-w-[75%] rounded-2xl px-4 py-3 text-[13px] leading-relaxed shadow-sm ${
                                                    isUser
                                                        ? 'bg-rose-100 dark:bg-rose-950/45 text-rose-950 dark:text-rose-100 border border-rose-300 dark:border-rose-500/35 rounded-tr-xs'
                                                        : 'bg-white dark:bg-[#1E1E2A] border border-slate-200 dark:border-white/10 text-slate-900 dark:text-slate-100 rounded-tl-xs'
                                                }`}
                                            >
                                                {isUser ? (
                                                    <p className="whitespace-pre-line font-normal">{msg.content}</p>
                                                ) : (
                                                    <ChatMarkdownText content={msg.content} />
                                                )}
                                                <span
                                                    className={`block text-[10px] mt-1 text-right ${
                                                        isUser
                                                            ? 'text-rose-700/80 dark:text-rose-300/70'
                                                            : 'text-slate-500 dark:text-slate-400'
                                                    }`}
                                                >
                                                    {msg.created_at}
                                                </span>
                                            </div>

                                            {/* Honest Retry Button on temporary AI upstream error */}
                                            {!isUser && msg.metadata?.retryable && msg.metadata?.original_prompt && (
                                                <div className="mt-2">
                                                    <button
                                                        type="button"
                                                        disabled={isSending}
                                                        onClick={() => handleSendMessage(msg.metadata.original_prompt)}
                                                        className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl text-xs font-bold bg-purple-600 hover:bg-purple-700 pf-keep-white text-white transition-colors cursor-pointer disabled:opacity-50"
                                                    >
                                                        <span className="material-symbols-outlined text-[15px]">refresh</span>
                                                        Tentar novamente
                                                    </button>
                                                </div>
                                            )}

                                            {/* 1-Click Specialist Handoff Card */}
                                            {!isUser && msg.metadata?.handoff && (
                                                <div className="mt-2 max-w-[85%] md:max-w-[75%] rounded-2xl border border-indigo-500/35 bg-indigo-50 dark:bg-indigo-950/30 p-3 flex flex-wrap items-center justify-between gap-3">
                                                    <div className="flex items-center gap-2.5 min-w-0">
                                                        <AgentAvatar
                                                            agentId={msg.metadata.handoff.agent_id}
                                                            name={msg.metadata.handoff.name}
                                                            avatarUrl={msg.metadata.handoff.avatar_url}
                                                            size="sm"
                                                        />
                                                        <div className="min-w-0">
                                                            <p className="text-xs font-bold text-indigo-950 dark:text-indigo-100 truncate">
                                                                {msg.metadata.handoff.name} · {msg.metadata.handoff.role}
                                                            </p>
                                                            {msg.metadata.handoff.reason && (
                                                                <p className="text-[11px] text-indigo-800 dark:text-indigo-300 truncate">
                                                                    {msg.metadata.handoff.reason}
                                                                </p>
                                                            )}
                                                        </div>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleHandoffClick(msg.metadata.handoff)}
                                                        className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-700 pf-keep-white text-white transition-colors shrink-0 cursor-pointer"
                                                    >
                                                        <span>Conversar com {msg.metadata.handoff.name}</span>
                                                        <span className="material-symbols-outlined text-[15px]">arrow_forward</span>
                                                    </button>
                                                </div>
                                            )}

                                            {/* 1-Click Pending Action Approval Card */}
                                            {!isUser && msg.metadata?.pending_action && (
                                                <div className="mt-2 max-w-[85%] md:max-w-[75%] rounded-2xl border border-purple-500/30 bg-purple-50 dark:bg-purple-950/30 p-3.5 shadow-sm">
                                                    <div className="flex items-start justify-between gap-3">
                                                        <div>
                                                            <p className="text-[11px] font-bold uppercase tracking-wider text-purple-700 dark:text-purple-300">
                                                                Proposta Pronta para Aprovação
                                                            </p>
                                                            <p className="text-xs font-bold text-slate-900 dark:text-white mt-0.5">
                                                                {msg.metadata.pending_action.title}
                                                            </p>
                                                            <p className="text-[11px] text-slate-700 dark:text-slate-300 mt-1">
                                                                {msg.metadata.pending_action.summary}
                                                            </p>
                                                        </div>
                                                    </div>

                                                    {msg.metadata.pending_action.status === 'pending' ? (
                                                        <div className="flex flex-wrap items-center gap-2 mt-3">
                                                            <button
                                                                type="button"
                                                                disabled={Boolean(actionProcessing[msg.metadata.pending_action.id])}
                                                                onClick={() => handlePendingActionDecision(msg.metadata.pending_action.id, 'approve', msg.id)}
                                                                className="px-3.5 py-1.5 rounded-xl text-xs font-bold bg-emerald-600 text-white hover:bg-emerald-500 transition-colors cursor-pointer disabled:opacity-50"
                                                            >
                                                                {actionProcessing[msg.metadata.pending_action.id] === 'approve'
                                                                    ? 'Executando...'
                                                                    : 'Aprovar e Executar'}
                                                            </button>
                                                            <button
                                                                type="button"
                                                                disabled={Boolean(actionProcessing[msg.metadata.pending_action.id])}
                                                                onClick={() => handlePendingActionDecision(msg.metadata.pending_action.id, 'reject', msg.id)}
                                                                className="px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-200 dark:bg-surface text-slate-800 dark:text-slate-300 hover:bg-slate-300 dark:hover:bg-surface-hover transition-colors cursor-pointer disabled:opacity-50"
                                                            >
                                                                Cancelar
                                                            </button>
                                                        </div>
                                                    ) : (
                                                        <div className="mt-2.5">
                                                            <span className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold ${
                                                                msg.metadata.pending_action.status === 'executed'
                                                                    ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                                                    : 'bg-slate-200 dark:bg-surface text-slate-700 dark:text-slate-300'
                                                            }`}>
                                                                {msg.metadata.pending_action.status === 'executed'
                                                                    ? '✓ Ação aprovada e executada'
                                                                    : 'Proposta cancelada'}
                                                            </span>
                                                        </div>
                                                    )}
                                                </div>
                                            )}

                                            {/* Missing Integration Inline 1-Click Connect Card */}
                                            {!isUser && msg.metadata?.missing_integration && (
                                                <div className="mt-2 max-w-[85%] md:max-w-[75%] rounded-2xl border border-amber-500/35 bg-amber-50 dark:bg-amber-950/25 p-3 flex flex-wrap items-center justify-between gap-3">
                                                    <div className="text-xs text-amber-900 dark:text-amber-200">
                                                        <span className="font-bold block">Conexão pendente</span>
                                                        <span className="text-[11px] opacity-90">
                                                            Conecte sua conta para ativar publicação ou disparo automático.
                                                        </span>
                                                    </div>
                                                    <a
                                                        href={msg.metadata.missing_integration.connect_url || '/settings?tab=conexoes'}
                                                        className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl text-xs font-bold bg-amber-600 text-white hover:bg-amber-500 transition-colors shrink-0"
                                                    >
                                                        <span className="material-symbols-outlined text-[15px]">bolt</span>
                                                        {msg.metadata.missing_integration.label || 'Conectar em 1 clique'}
                                                    </a>
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                );
                            })}

                            {isSending && (
                                <div className="flex items-center gap-2 p-3 bg-surface border border-border-subtle rounded-2xl w-fit">
                                    <span className="w-2 h-2 rounded-full bg-purple-400 animate-bounce" />
                                    <span className="w-2 h-2 rounded-full bg-purple-400 animate-bounce [animation-delay:0.2s]" />
                                    <span className="w-2 h-2 rounded-full bg-purple-400 animate-bounce [animation-delay:0.4s]" />
                                    <span className="text-xs text-text-muted ml-1">
                                        {currentAgent.name} está analisando os dados...
                                    </span>
                                </div>
                            )}

                            <div ref={messagesEndRef} />
                        </div>

                        {/* Suggestion Chips */}
                        {currentAgent.suggestion_chips && currentAgent.suggestion_chips.length > 0 && (
                            <div className="px-4 py-2 flex items-center gap-2 overflow-x-auto no-scrollbar">
                                {currentAgent.suggestion_chips.map((chip, idx) => (
                                    <button
                                        key={idx}
                                        type="button"
                                        onClick={() => handleSendMessage(chip)}
                                        className="shrink-0 px-3 py-1.5 rounded-full bg-white dark:bg-surface border border-slate-300 dark:border-border-subtle hover:border-purple-500/60 hover:bg-purple-50 dark:hover:bg-surface-hover text-xs font-medium text-slate-700 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white transition-all cursor-pointer whitespace-nowrap shadow-2xs"
                                    >
                                        {chip}
                                    </button>
                                ))}
                            </div>
                        )}

                        {/* Bottom Input Bar */}
                        <div className="p-3 md:p-4 border-t border-border-subtle bg-surface">
                            <div className="flex items-center gap-2 bg-slate-100 dark:bg-[#0D0D12]/70 border border-border-subtle rounded-2xl p-1.5 px-3 focus-within:border-purple-500 transition-colors">
                                <input
                                    type="text"
                                    value={inputText}
                                    onChange={(e) => setInputText(e.target.value)}
                                    onKeyDown={handleKeyDown}
                                    placeholder={`Pergunte ao ${currentAgent.name} sobre o seu negócio`}
                                    className="flex-1 bg-transparent border-0 text-xs md:text-sm text-slate-900 dark:text-white placeholder-slate-500 dark:placeholder-text-muted focus:ring-0 focus:outline-none"
                                />

                                {/* Microphone Voice button */}
                                <button
                                    type="button"
                                    onClick={handleToggleVoice}
                                    title="Gravar áudio / Reconhecimento de voz"
                                    className={`p-2 rounded-xl transition-colors cursor-pointer shrink-0 ${
                                        isListening
                                            ? 'bg-red-500 text-white animate-pulse'
                                            : 'text-text-muted hover:text-white hover:bg-surface'
                                    }`}
                                >
                                    <span className="material-symbols-outlined text-[18px]">
                                        {isListening ? 'mic' : 'mic_none'}
                                    </span>
                                </button>

                                {/* Send Button */}
                                <button
                                    type="button"
                                    onClick={() => handleSendMessage()}
                                    disabled={!inputText.trim() || isSending}
                                    className={`h-9 px-3.5 rounded-xl font-bold flex items-center justify-center shrink-0 transition-all cursor-pointer ${
                                        inputText.trim() && !isSending
                                            ? 'bg-rose-500 hover:bg-rose-600 text-white shadow-sm'
                                            : 'bg-surface-hover text-text-muted opacity-50 cursor-not-allowed'
                                    }`}
                                >
                                    <span className="material-symbols-outlined text-[18px]">send</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}

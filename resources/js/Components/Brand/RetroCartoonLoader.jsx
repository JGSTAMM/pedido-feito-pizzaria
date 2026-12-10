import { useEffect, useState } from 'react';
import AgentAvatar from './AgentAvatar';
import MascotAnimator from './MascotAnimator';
import { AGENT_CHOREOGRAPHY } from './characterChoreography';

const LOADER_AGENTS = [
    { id: 'bia', name: 'Bia', badge: '📋 Meta +32%' },
    { id: 'theo', name: 'Theo', badge: '📣 ROAS 6.2x' },
    { id: 'lucas', name: 'Lucas', badge: '📸 Flash Reels' },
    { id: 'enzo', name: 'Enzo', badge: '✎ Anotando' },
    { id: 'clara', name: 'Clara', badge: '⏰ Alerta KDS' },
    { id: 'maya', name: 'Maya', badge: '💬 PIX Zap' },
    { id: 'otavio', name: 'Otávio', badge: '🛵 Entregando' },
    { id: 'lorena', name: 'Lorena', badge: '🎁 Cashback' },
    { id: 'rafael', name: 'Rafael', badge: '🛡️ 0% Taxa' },
    { id: 'davi', name: 'Davi', badge: '💰 Ka-Ching!' },
    { id: 'samuel', name: 'Samuel', badge: '🖨️ Cupom OK' },
];

export default function RetroCartoonLoader({
    forceOpen = false,
    autoOpen = false,
    onFinish = null,
    durationMs = 2400,
}) {
    const [isVisible, setIsVisible] = useState(() => {
        if (forceOpen) return true;
        if (!autoOpen || typeof window === 'undefined') return false;
        try {
            return sessionStorage.getItem('pf_retro_loader_seen') !== '1';
        } catch {
            return false;
        }
    });
    const [progress, setProgress] = useState(0);

    useEffect(() => {
        if (forceOpen) {
            setProgress(0);
            setIsVisible(true);
        }
    }, [forceOpen]);

    useEffect(() => {
        if (!isVisible) return undefined;

        const stepMs = 40;
        const increment = Math.max(2, Math.round((100 / durationMs) * stepMs));

        const interval = setInterval(() => {
            setProgress((prev) => {
                const next = prev + increment;
                if (next >= 100) {
                    clearInterval(interval);
                    return 100;
                }
                return next;
            });
        }, stepMs);

        return () => clearInterval(interval);
    }, [isVisible, durationMs]);

    useEffect(() => {
        if (!isVisible || progress < 100) return undefined;

        const timer = setTimeout(() => {
            try {
                sessionStorage.setItem('pf_retro_loader_seen', '1');
            } catch {
                // ignore storage restrictions
            }
            setIsVisible(false);
            if (onFinish) onFinish();
        }, 320);

        return () => clearTimeout(timer);
    }, [isVisible, progress, onFinish]);

    const handleSkip = () => {
        try {
            sessionStorage.setItem('pf_retro_loader_seen', '1');
        } catch {
            // ignore
        }
        setIsVisible(false);
        if (onFinish) onFinish();
    };

    const statusText =
        progress < 36
            ? 'AQUECENDO O FORNO & ESCALANDO AS 11 IAs...'
            : progress < 74
              ? 'SINCRONIZANDO WHATSAPP, KDS, SALÃO & MOTOBOYS...'
              : 'BLINDANDO O CAIXA • 0% DE COMISSÃO PRONTO!';

    if (!isVisible) return null;

    return (
                <div
                    key="retro-cartoon-loader"
                    role="dialog"
                    aria-label="Abertura animada anos 30 Pedido Feito com mascote correndo e 11 IAs trabalhando"
                    className="fixed inset-0 z-[100] bg-[#07060B] text-white flex flex-col items-center justify-between p-4 sm:p-6 overflow-hidden select-none animate-scale-in"
                >
                    {/* 1930s Vintage Projector Sunburst & Vignette */}
                    <div
                        className="pointer-events-none absolute inset-0"
                        style={{
                            background:
                                'radial-gradient(circle at 50% 48%, rgba(124,58,237,0.34) 0%, rgba(28,14,56,0.55) 38%, rgba(7,6,11,0.97) 75%)',
                        }}
                    />

                    {/* Rotating 1930s Title-Card Rays */}
                    <div
                        className="pointer-events-none absolute w-[920px] h-[920px] opacity-15 pf-anim-spin-slow"
                        style={{
                            background:
                                'repeating-conic-gradient(from 0deg, rgba(167,139,250,0.45) 0deg 10deg, transparent 10deg 24deg)',
                            borderRadius: '50%',
                        }}
                    />

                    {/* Top Bar: Vintage Studio Header + Skip Button */}
                    <div className="relative z-20 w-full max-w-5xl flex items-center justify-between gap-3">
                        <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/8 border border-purple-400/30 text-[10px] sm:text-[11px] font-mono uppercase tracking-widest text-purple-200">
                            <span className="w-2 h-2 rounded-full bg-emerald-400 animate-ping" />
                            <span>ESTÚDIO PEDIDO-FEITO • ANIMAÇÃO 1930s</span>
                        </div>
                        <button
                            type="button"
                            onClick={handleSkip}
                            className="h-8 px-3.5 rounded-full bg-white/10 hover:bg-white/20 border border-white/20 text-[11px] font-mono font-bold uppercase tracking-wider text-white transition-colors cursor-pointer"
                        >
                            Pular abertura ›
                        </button>
                    </div>

                    {/* Center Stage: Running Mascot + 11 Rubber Hose IAs Executing Their Individual Role Choreographies */}
                    <div className="relative z-20 w-full max-w-[680px] h-[400px] sm:h-[470px] flex items-center justify-center my-auto">
                        {/* Outer Glowing Orbit Track */}
                        <div className="pointer-events-none absolute w-[310px] h-[310px] sm:w-[430px] sm:h-[410px] rounded-full border border-dashed border-purple-400/30" />
                        <div className="pointer-events-none absolute w-[225px] h-[225px] sm:w-[300px] sm:h-[290px] rounded-full border border-purple-500/20 bg-purple-950/15" />

                        {/* 11 Rubber Hose AI Characters Executing Their Own Function Animation */}
                        {LOADER_AGENTS.map((agent, idx) => {
                            const angle = (idx / LOADER_AGENTS.length) * Math.PI * 2 - Math.PI / 2;
                            const radiusX = 41;
                            const radiusY = 39;
                            const leftPct = 50 + Math.cos(angle) * radiusX;
                            const topPct = 50 + Math.sin(angle) * radiusY;
                            const fxName = AGENT_CHOREOGRAPHY[agent.id]?.actionLabel || agent.badge;

                            return (
                                <div
                                    key={agent.id}
                                    style={{
                                        left: `${leftPct}%`,
                                        top: `${topPct}%`,
                                        '--pf-pop-delay': `${idx * 0.05}s`,
                                    }}
                                    title={fxName}
                                    className="absolute flex flex-col items-center group pf-anim-pop-in"
                                >
                                    {/* Live Work Action Bubble */}
                                    <span className="mb-0.5 px-2 py-0.5 rounded-full bg-[#13111C]/95 border border-purple-400/40 text-[9px] sm:text-[10px] font-mono font-bold text-purple-200 whitespace-nowrap shadow-md">
                                        {agent.badge}
                                    </span>

                                    {/* Character with bespoke function animation & prop FX */}
                                    <AgentAvatar
                                        agentId={agent.id}
                                        name={agent.name}
                                        stage="free"
                                        size="md"
                                        delay={idx * 0.07}
                                        className="w-13 h-13 sm:w-16 sm:h-16"
                                    />

                                    <span className="text-[9.5px] sm:text-[10.5px] font-black tracking-tight text-white bg-black/60 px-1.5 rounded">
                                        {agent.name}
                                    </span>
                                </div>
                            );
                        })}

                        {/* Center Hub: Official Delivery Mascot Running at High Speed */}
                        <div className="relative z-30 flex flex-col items-center justify-center">
                            <MascotAnimator
                                variant="delivery"
                                interactive={false}
                                className="w-36 h-28 sm:w-44 sm:h-36"
                            />
                            {/* Scrolling 1930s rubber-hose road dashes beneath the runner */}
                            <div className="w-32 h-1.5 rounded-full overflow-hidden bg-white/10 mt-0.5 flex items-center">
                                <div className="flex gap-2 w-max pf-anim-dash-run">
                                    {[0, 1, 2, 3, 4, 5, 6, 7].map((i) => (
                                        <span key={i} className="w-4 h-0.5 rounded-full bg-purple-300/70 shrink-0" />
                                    ))}
                                </div>
                            </div>
                            <span className="mt-1.5 px-3 py-0.5 rounded-full bg-[#7C3AED] text-white text-[10px] sm:text-[11px] font-mono font-bold uppercase tracking-widest shadow-lg">
                                PEDIDO-FEITO • EM CORRIDA
                            </span>
                        </div>
                    </div>

                    {/* Bottom Vintage Progress Counter Bar */}
                    <div className="relative z-20 w-full max-w-md space-y-2 text-center pb-1">
                        <div className="flex items-center justify-between text-[10px] sm:text-[11px] font-mono font-bold text-purple-200 px-1">
                            <span className="truncate">{statusText}</span>
                            <span className="text-emerald-400 ml-2 shrink-0">{progress}%</span>
                        </div>
                        <div className="h-2.5 w-full rounded-full bg-white/10 border border-white/15 overflow-hidden p-0.5">
                            <div
                                style={{ width: `${progress}%` }}
                                className="h-full rounded-full bg-gradient-to-r from-[#7C3AED] via-[#A78BFA] to-emerald-400 transition-[width] duration-100"
                            />
                        </div>
                    </div>
                </div>
    );
}

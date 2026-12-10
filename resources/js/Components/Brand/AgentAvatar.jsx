import { useState } from 'react';
import { AGENT_CHOREOGRAPHY } from './characterChoreography';

const AGENT_ID_MAP = {
    bia: 'bia',
    fred: 'bia',
    theo: 'theo',
    anderson: 'theo',
    lucas: 'lucas',
    kleber: 'lucas',
    enzo: 'enzo',
    gabriel: 'enzo',
    clara: 'clara',
    rosi: 'clara',
    maya: 'maya',
    brenda: 'maya',
    otavio: 'otavio',
    hugo: 'otavio',
    lorena: 'lorena',
    marta: 'lorena',
    rafael: 'rafael',
    melissa: 'rafael',
    davi: 'davi',
    finn: 'davi',
    samuel: 'samuel',
    wilson: 'samuel',
};

export function resolveAgentKey(agentId = 'bia') {
    return AGENT_ID_MAP[String(agentId || '').toLowerCase()] || 'bia';
}

export function resolveAgentAvatarUrl(agentId = 'bia', explicitUrl = null, cutout = false) {
    const key = resolveAgentKey(agentId);
    if (cutout) {
        return `/images/agents/cutout/${key}.webp`;
    }
    if (explicitUrl) return explicitUrl;
    return `/images/agents/${key}.webp`;
}

export function getAgentChoreography(agentId = 'bia') {
    const key = resolveAgentKey(agentId);
    return AGENT_CHOREOGRAPHY[key] || AGENT_CHOREOGRAPHY.bia;
}

function AgentPropFx({ fx }) {
    switch (fx) {
        case 'chart_rise':
            return (
                <span className="pointer-events-none absolute -top-1 left-0 z-20 px-1 rounded bg-purple-600/95 text-white text-[8px] font-mono font-black shadow pf-anim-fx-rise">
                    ↗
                </span>
            );
        case 'megaphone_waves':
            return (
                <span className="pointer-events-none absolute top-1 -right-1.5 z-20 text-[10px] text-purple-300 font-black pf-anim-fx-rise">
                    ))
                </span>
            );
        case 'camera_flash':
            return (
                <span className="pointer-events-none absolute -top-1 right-1 z-20 w-4 h-4 rounded-full bg-amber-300 flex items-center justify-center text-[9px] text-black font-black pf-anim-fx-rise">
                    ✦
                </span>
            );
        case 'writing_pencil':
            return (
                <span className="pointer-events-none absolute -top-1 left-0 z-20 text-[10px] text-purple-300 font-black pf-anim-fx-rise">
                    ✎
                </span>
            );
        case 'alarm_ring':
            return (
                <span className="pointer-events-none absolute -top-1.5 right-1 z-20 text-[10px] text-amber-300 font-black pf-anim-fx-rise">
                    (( ))
                </span>
            );
        case 'whatsapp_typing':
            return (
                <span className="pointer-events-none absolute -top-1 right-0 z-20 px-1 rounded-full bg-emerald-500 text-white text-[8px] font-mono font-black shadow pf-anim-fx-rise">
                    ✓✓
                </span>
            );
        case 'delivery_gps':
            return (
                <span className="pointer-events-none absolute top-1/3 right-0 z-20 w-3.5 h-3.5 rounded-full border-2 border-emerald-400 pf-anim-fx-rise" />
            );
        case 'heart_sparkles':
            return (
                <span className="pointer-events-none absolute -top-1 right-0 z-20 text-[11px] text-purple-300 pf-anim-fx-rise">
                    💜
                </span>
            );
        case 'shield_glint':
            return (
                <span className="pointer-events-none absolute top-1/3 -left-1 z-20 text-[10px] text-emerald-300 font-black pf-anim-fx-rise">
                    ✦
                </span>
            );
        case 'cash_kaching':
            return (
                <span className="pointer-events-none absolute -top-1 left-0 z-20 px-1 rounded bg-emerald-500 text-white text-[8px] font-mono font-black shadow pf-anim-fx-rise">
                    R$
                </span>
            );
        case 'printer_feed':
            return (
                <span className="pointer-events-none absolute -top-1.5 left-1/2 -translate-x-1/2 z-20 px-1 rounded bg-purple-500 text-white text-[8px] font-mono font-black shadow pf-anim-fx-rise">
                    ✓
                </span>
            );
        default:
            return null;
    }
}

export default function AgentAvatar({
    agentId = 'bia',
    name = 'Agente IA',
    avatarUrl = null,
    size = 'md',
    stage = 'badge', // 'badge' | 'free'
    animated = true,
    showFx = true,
    enableVideo = false,
    delay = 0,
    className = '',
}) {
    const key = resolveAgentKey(agentId);
    const choreography = getAgentChoreography(key);
    const bodySrc = choreography.src || resolveAgentAvatarUrl(key, avatarUrl, true);
    const parts = Array.isArray(choreography.parts) ? choreography.parts : [];
    const isFree = stage === 'free';
    const [videoLoaded, setVideoLoaded] = useState(false);

    const sizeClasses = {
        xs: 'w-7 h-7 rounded-lg',
        sm: 'w-9 h-9 rounded-xl',
        md: 'w-11 h-11 rounded-2xl',
        lg: 'w-16 h-16 rounded-2xl',
        xl: 'w-20 h-20 rounded-2xl',
    };

    const bodyAnimClass = !animated
        ? ''
        : key === 'otavio'
          ? 'pf-anim-run'
          : key === 'lorena' || key === 'davi'
            ? 'pf-anim-jump'
            : key === 'clara'
              ? 'pf-anim-shake'
              : key === 'theo'
                ? 'pf-anim-shout'
                : 'pf-anim-bob';

    const renderArticulatedRig = (imgRoundedClass = '') => (
        <div
            style={{
                transformOrigin: choreography.origin || 'bottom center',
                '--pf-dur': `${choreography.duration || 1.4}s`,
                '--pf-delay': `${delay || 0}s`,
            }}
            className={`relative z-10 w-full h-full ${bodyAnimClass} ${videoLoaded ? 'opacity-0' : 'opacity-100'}`}
        >
            <img
                src={bodySrc}
                width="192"
                height="192"
                decoding="async"
                alt={`Personagem Rubber Hose do agente de IA ${name} no Pedido Feito`}
                className={`w-full h-full object-contain ${imgRoundedClass}`}
                loading="lazy"
            />
            {parts.map((part) => (
                <img
                    key={part.key}
                    src={part.src}
                    width="192"
                    height="192"
                    decoding="async"
                    alt={part.alt}
                    style={{
                        transformOrigin: part.origin || 'center center',
                        '--pf-dur': `${part.duration || choreography.duration || 1.2}s`,
                        '--pf-delay': `${delay || 0}s`,
                    }}
                    className={`pointer-events-none absolute inset-0 w-full h-full object-contain ${
                        animated ? (part.key === 'receipt' ? 'pf-anim-part-feed' : 'pf-anim-part') : ''
                    } ${imgRoundedClass}`}
                    loading="lazy"
                />
            ))}
        </div>
    );

    if (isFree) {
        return (
            <div
                data-choreography={choreography.fx}
                className={`relative inline-flex flex-col items-center justify-center shrink-0 select-none overflow-visible ${
                    sizeClasses[size] || sizeClasses.lg
                } ${className}`}
            >
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute -inset-2"
                    style={{
                        background:
                            'radial-gradient(closest-side, rgba(124, 58, 237, 0.26) 0%, rgba(124, 58, 237, 0.08) 55%, rgba(124, 58, 237, 0) 100%)',
                    }}
                />
                {animated && showFx && !videoLoaded && <AgentPropFx fx={choreography.fx} />}
                {enableVideo && choreography.videoSrc && (
                    <video
                        src={choreography.videoSrc}
                        autoPlay
                        loop
                        muted
                        playsInline
                        onLoadedData={() => setVideoLoaded(true)}
                        onError={() => setVideoLoaded(false)}
                        className={`pointer-events-none absolute inset-0 z-20 w-full h-full object-contain rounded-xl transition-opacity duration-300 ${
                            videoLoaded ? 'opacity-100' : 'opacity-0'
                        }`}
                    >
                        <track kind="captions" srcLang="pt-BR" label="Português" />
                    </video>
                )}
                {renderArticulatedRig()}
            </div>
        );
    }

    return (
        <div
            data-choreography={choreography.fx}
            className={`relative ${sizeClasses[size] || sizeClasses.md} overflow-visible shrink-0 flex items-center justify-center transition-transform duration-200 hover:scale-105 hover:-translate-y-0.5 ${className}`}
        >
            <div
                aria-hidden="true"
                className="pointer-events-none absolute -inset-1.5"
                style={{
                    background:
                        'radial-gradient(closest-side, rgba(124, 58, 237, 0.22) 0%, rgba(124, 58, 237, 0.06) 55%, rgba(124, 58, 237, 0) 100%)',
                }}
            />
            {animated && showFx && !videoLoaded && (size === 'lg' || size === 'xl' || size === 'md') && (
                <AgentPropFx fx={choreography.fx} />
            )}
            {renderArticulatedRig()}
        </div>
    );
}

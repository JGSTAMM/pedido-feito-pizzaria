import { useState } from 'react';
import { motion } from 'framer-motion';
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
                <motion.span
                    animate={{ y: [2, -7, 2], scale: [0.85, 1.25, 0.85] }}
                    transition={{ repeat: Infinity, duration: 1.35 }}
                    className="pointer-events-none absolute -top-1 left-0 z-20 px-1 rounded bg-purple-600/95 text-white text-[8px] font-mono font-black shadow"
                >
                    ↗
                </motion.span>
            );
        case 'megaphone_waves':
            return (
                <div className="pointer-events-none absolute top-1 -right-1.5 z-20 flex items-center">
                    {[0, 1, 2].map((w) => (
                        <motion.span
                            key={w}
                            animate={{ scale: [0.5, 1.9], opacity: [0.95, 0], x: [0, 10] }}
                            transition={{ repeat: Infinity, duration: 0.85, delay: w * 0.24 }}
                            className="w-2.5 h-3.5 rounded-r-full border-r-2 border-purple-300"
                        />
                    ))}
                </div>
            );
        case 'camera_flash':
            return (
                <motion.span
                    animate={{
                        scale: [0.3, 0.3, 2.2, 0.3],
                        opacity: [0, 0, 1, 0],
                        rotate: [0, 0, 45, 0],
                    }}
                    transition={{ repeat: Infinity, duration: 1.55, times: [0, 0.45, 0.58, 0.85] }}
                    className="pointer-events-none absolute -top-1 right-1 z-20 w-4 h-4 rounded-full bg-amber-300 shadow-[0_0_16px_#FDE047] flex items-center justify-center text-[9px] text-black font-black"
                >
                    ✦
                </motion.span>
            );
        case 'writing_pencil':
            return (
                <svg
                    viewBox="0 0 100 100"
                    className="pointer-events-none absolute inset-0 z-20 w-full h-full overflow-visible"
                >
                    <motion.path
                        d="M 10 82 Q 16 76 22 82 T 34 80"
                        fill="none"
                        stroke="#C084FC"
                        strokeWidth="3.5"
                        strokeLinecap="round"
                        initial={{ pathLength: 0, opacity: 0.3 }}
                        animate={{ pathLength: [0, 1, 1, 0], opacity: [0.2, 1, 1, 0.2] }}
                        transition={{ repeat: Infinity, duration: 1.1 }}
                    />
                </svg>
            );
        case 'alarm_ring':
            return (
                <>
                    <motion.span
                        animate={{ scale: [0.7, 1.4, 0.7], opacity: [0.2, 1, 0.2], rotate: [-14, 14, -14] }}
                        transition={{ repeat: Infinity, duration: 0.5 }}
                        className="pointer-events-none absolute -top-1.5 left-1 z-20 text-[10px] text-amber-300 font-black"
                    >
                        ((
                    </motion.span>
                    <motion.span
                        animate={{ scale: [0.7, 1.4, 0.7], opacity: [0.2, 1, 0.2], rotate: [14, -14, 14] }}
                        transition={{ repeat: Infinity, duration: 0.5 }}
                        className="pointer-events-none absolute -top-1.5 right-1 z-20 text-[10px] text-amber-300 font-black"
                    >
                        ))
                    </motion.span>
                </>
            );
        case 'whatsapp_typing':
            return (
                <motion.span
                    animate={{ y: [0, -6, 0], scale: [0.9, 1.15, 0.9] }}
                    transition={{ repeat: Infinity, duration: 1.25 }}
                    className="pointer-events-none absolute -top-1 right-0 z-20 px-1 rounded-full bg-emerald-500 text-white text-[8px] font-mono font-black shadow"
                >
                    ✓✓
                </motion.span>
            );
        case 'delivery_gps':
            return (
                <>
                    <motion.span
                        animate={{ x: [5, -14], opacity: [0.95, 0] }}
                        transition={{ repeat: Infinity, duration: 0.42 }}
                        className="pointer-events-none absolute top-1/2 -left-1.5 z-20 w-4 h-0.5 rounded-full bg-purple-300"
                    />
                    <motion.span
                        animate={{ scale: [0.5, 1.9], opacity: [0.95, 0] }}
                        transition={{ repeat: Infinity, duration: 1.05 }}
                        className="pointer-events-none absolute top-1/3 right-0 z-20 w-3.5 h-3.5 rounded-full border-2 border-emerald-400"
                    />
                </>
            );
        case 'heart_sparkles':
            return (
                <motion.span
                    animate={{ y: [3, -12], opacity: [0, 1, 0], scale: [0.7, 1.25, 0.8] }}
                    transition={{ repeat: Infinity, duration: 1.35 }}
                    className="pointer-events-none absolute -top-1 right-0 z-20 text-[11px] text-purple-300"
                >
                    💜
                </motion.span>
            );
        case 'shield_glint':
            return (
                <motion.span
                    animate={{ scale: [0.75, 1.3, 0.75], opacity: [0.4, 1, 0.4] }}
                    transition={{ repeat: Infinity, duration: 1.35 }}
                    className="pointer-events-none absolute top-1/3 -left-1 z-20 text-[10px] text-emerald-300 font-black"
                >
                    ✦
                </motion.span>
            );
        case 'cash_kaching':
            return (
                <motion.span
                    animate={{ y: [4, -10, 4], scale: [0.7, 1.3, 0.8], opacity: [0.3, 1, 0.3] }}
                    transition={{ repeat: Infinity, duration: 1.45 }}
                    className="pointer-events-none absolute -top-1 left-0 z-20 px-1 rounded bg-emerald-500 text-white text-[8px] font-mono font-black shadow"
                >
                    R$
                </motion.span>
            );
        case 'printer_feed':
            return (
                <motion.span
                    animate={{ y: [4, -7, 4], opacity: [0.5, 1, 0.5] }}
                    transition={{ repeat: Infinity, duration: 1.15 }}
                    className="pointer-events-none absolute -top-1.5 left-1/2 -translate-x-1/2 z-20 px-1 rounded bg-purple-500 text-white text-[8px] font-mono font-black shadow"
                >
                    ✓
                </motion.span>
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

    const renderArticulatedRig = (imgRoundedClass = '') => (
        <motion.div
            style={{
                transformOrigin: choreography.origin || 'bottom center',
                willChange: animated ? 'transform' : undefined,
            }}
            animate={animated ? choreography.animate : false}
            transition={
                animated
                    ? {
                          repeat: Infinity,
                          duration: choreography.duration,
                          delay,
                          ease: 'easeInOut',
                      }
                    : undefined
            }
            whileHover={
                animated
                    ? {
                          y: -8,
                          scaleX: [1, 1.12, 0.92, 1],
                          scaleY: [1, 0.88, 1.12, 1],
                          transition: { duration: 0.45 },
                      }
                    : undefined
            }
            className={`relative z-10 w-full h-full ${videoLoaded ? 'opacity-0' : 'opacity-100'}`}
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
            {parts.map((part) =>
                animated ? (
                    <motion.img
                        key={part.key}
                        src={part.src}
                        width="192"
                        height="192"
                        decoding="async"
                        alt={part.alt}
                        style={{
                            transformOrigin: part.origin || 'center center',
                            willChange: 'transform',
                        }}
                        animate={part.animate}
                        transition={{
                            repeat: Infinity,
                            duration: part.duration || choreography.duration,
                            delay,
                            ease: 'easeInOut',
                        }}
                        className={`pointer-events-none absolute inset-0 w-full h-full object-contain ${imgRoundedClass}`}
                        loading="lazy"
                    />
                ) : (
                    <img
                        key={part.key}
                        src={part.src}
                        width="192"
                        height="192"
                        decoding="async"
                        alt={part.alt}
                        className={`pointer-events-none absolute inset-0 w-full h-full object-contain ${imgRoundedClass}`}
                        loading="lazy"
                    />
                )
            )}
        </motion.div>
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
                    />
                )}
                {renderArticulatedRig()}
            </div>
        );
    }

    return (
        <motion.div
            data-choreography={choreography.fx}
            whileHover={animated ? { scale: 1.08, y: -3 } : undefined}
            transition={{ duration: 0.25 }}
            className={`relative ${sizeClasses[size] || sizeClasses.md} overflow-visible shrink-0 flex items-center justify-center ${className}`}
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
        </motion.div>
    );
}

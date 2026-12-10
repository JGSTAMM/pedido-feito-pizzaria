import { useState } from 'react';
import { MASCOT_CHOREOGRAPHY } from './characterChoreography';

export const MASCOT_VARIANTS = MASCOT_CHOREOGRAPHY;

function MascotPropFx({ fx }) {
    switch (fx) {
        case 'check_comanda':
            return (
                <span className="pointer-events-none absolute top-2 right-1 z-20 text-emerald-500 text-xs font-black pf-anim-fx-rise">
                    ✓
                </span>
            );
        case 'delivery_rush':
            return (
                <>
                    {[0, 1, 2].map((i) => (
                        <span
                            key={i}
                            style={{ top: `${28 + i * 18}%`, '--pf-delay': `${i * 0.12}s` }}
                            className="pointer-events-none absolute -left-2 z-20 w-6 h-0.5 rounded-full bg-purple-300 pf-anim-speed-line"
                        />
                    ))}
                    <span className="pointer-events-none absolute bottom-1 left-2 z-20 w-2.5 h-2.5 rounded-full bg-purple-200/85 border border-purple-400 pf-anim-speed-line" />
                </>
            );
        case 'dish_steam':
            return (
                <div className="pointer-events-none absolute -top-1 right-2 z-20 flex gap-1.5">
                    <span className="text-[11px] text-purple-200 font-bold pf-anim-fx-rise">∿</span>
                    <span className="text-[11px] text-purple-200 font-bold pf-anim-fx-rise">∿</span>
                </div>
            );
        case 'pix_sonar':
            return (
                <span className="pointer-events-none absolute top-1/3 right-2 z-20 w-4 h-4 rounded-full border-2 border-emerald-400 pf-anim-fx-rise" />
            );
        case 'flag_wave':
            return (
                <span className="pointer-events-none absolute -top-1 right-2 z-20 text-amber-300 text-xs pf-anim-fx-rise">
                    ✨
                </span>
            );
        case 'chef_heat':
            return (
                <span className="pointer-events-none absolute -top-1 left-4 z-20 text-[11px] font-mono font-bold text-purple-200 pf-anim-fx-rise">
                    ✦
                </span>
            );
        case 'yummy_steam':
            return (
                <span className="pointer-events-none absolute -top-1 right-3 z-20 text-xs text-purple-200 font-bold pf-anim-fx-rise">
                    ∿
                </span>
            );
        default:
            return null;
    }
}

export default function MascotAnimator({
    variant = 'hero',
    className = 'w-44 h-auto',
    interactive = true,
    showFx = true,
    enableVideo = false,
    priority = false,
}) {
    const config = MASCOT_CHOREOGRAPHY[variant] || MASCOT_CHOREOGRAPHY.hero;
    const [boingCount, setBoingCount] = useState(0);
    const [videoLoaded, setVideoLoaded] = useState(false);

    return (
        <div
            data-choreography={config.fx}
            onClick={() => interactive && setBoingCount((c) => c + 1)}
            className={`relative inline-flex flex-col items-center justify-center select-none overflow-visible ${
                interactive ? 'cursor-pointer transition-transform duration-300 hover:-translate-y-2 hover:scale-105 active:scale-95' : ''
            } ${className}`}
        >
            {/* Soft Radial Glow (fades cleanly to 0% inside its box) */}
            <div
                aria-hidden="true"
                className="pointer-events-none absolute inset-0"
                style={{
                    background:
                        'radial-gradient(closest-side, rgba(124, 58, 237, 0.28) 0%, rgba(124, 58, 237, 0.08) 55%, rgba(124, 58, 237, 0) 100%)',
                }}
            />

            {showFx && !videoLoaded && <MascotPropFx fx={config.fx} />}

            {enableVideo && config.videoSrc && (
                <video
                    src={config.videoSrc}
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

            {/* Multi-Layer Articulated Rubber Hose Character Rig (Pure GPU CSS) */}
            <div
                className={`relative z-10 w-full h-full flex items-center justify-center ${
                    videoLoaded ? 'opacity-0' : 'opacity-100'
                }`}
            >
                <div
                    key={`${variant}-${boingCount}`}
                    style={{
                        transformOrigin: config.origin || 'bottom center',
                        '--pf-dur': `${config.duration || 1.45}s`,
                    }}
                    className={`relative w-full h-full ${variant === 'delivery' ? 'pf-anim-run' : 'pf-anim-bob'}`}
                >
                    <img
                        src={config.src}
                        width="320"
                        height="248"
                        loading={priority ? 'eager' : 'lazy'}
                        fetchPriority={priority ? 'high' : undefined}
                        decoding="async"
                        alt={config.alt}
                        className="w-full h-full object-contain"
                    />

                    {Array.isArray(config.parts) &&
                        config.parts.map((part) => (
                            <img
                                key={part.key}
                                src={part.src}
                                width="320"
                                height="248"
                                loading={priority ? 'eager' : 'lazy'}
                                decoding="async"
                                alt={part.alt}
                                style={{
                                    transformOrigin: part.origin || 'center center',
                                    '--pf-dur': `${part.duration || 1.15}s`,
                                }}
                                className={`pointer-events-none absolute inset-0 w-full h-full object-contain ${
                                    part.key === 'dough' ? 'pf-anim-part-dough' : 'pf-anim-part'
                                }`}
                            />
                        ))}
                </div>
            </div>
        </div>
    );
}

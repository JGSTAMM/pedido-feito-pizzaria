import { useState } from 'react';
import { motion } from 'framer-motion';
import { MASCOT_CHOREOGRAPHY } from './characterChoreography';

export const MASCOT_VARIANTS = MASCOT_CHOREOGRAPHY;

function MascotPropFx({ fx }) {
    switch (fx) {
        case 'check_comanda':
            return (
                <svg
                    viewBox="0 0 100 100"
                    className="pointer-events-none absolute inset-0 z-20 w-full h-full overflow-visible"
                >
                    <motion.path
                        d="M 80 34 L 85 40 L 95 27"
                        fill="none"
                        stroke="#10B981"
                        strokeWidth="4.5"
                        strokeLinecap="round"
                        strokeLinejoin="round"
                        initial={{ pathLength: 0, opacity: 0.4 }}
                        animate={{ pathLength: [0, 1, 1, 0], opacity: [0.3, 1, 1, 0.3] }}
                        transition={{ repeat: Infinity, duration: 1.8, ease: 'easeInOut' }}
                    />
                </svg>
            );
        case 'delivery_rush':
            return (
                <>
                    {[0, 1, 2].map((i) => (
                        <motion.span
                            key={i}
                            animate={{ x: [8, -26], opacity: [0.95, 0], scaleX: [0.6, 1.4] }}
                            transition={{ repeat: Infinity, duration: 0.42, delay: i * 0.12 }}
                            style={{ top: `${28 + i * 18}%` }}
                            className="pointer-events-none absolute -left-2 z-20 w-6 h-0.5 rounded-full bg-purple-300"
                        />
                    ))}
                    <motion.span
                        animate={{ x: [0, -18], y: [0, -9], scale: [0.4, 1.25, 0.2], opacity: [0.9, 0] }}
                        transition={{ repeat: Infinity, duration: 0.48 }}
                        className="pointer-events-none absolute bottom-1 left-2 z-20 w-2.5 h-2.5 rounded-full bg-purple-200/85 border border-purple-400"
                    />
                </>
            );
        case 'dish_steam':
            return (
                <div className="pointer-events-none absolute -top-1 right-2 z-20 flex gap-1.5">
                    {[0, 1, 2].map((i) => (
                        <motion.span
                            key={i}
                            animate={{ y: [4, -14], opacity: [0, 0.95, 0], x: [0, i % 2 === 0 ? -4 : 4] }}
                            transition={{ repeat: Infinity, duration: 1.35, delay: i * 0.35 }}
                            className="text-[11px] text-purple-200 font-bold"
                        >
                            ∿
                        </motion.span>
                    ))}
                </div>
            );
        case 'pix_sonar':
            return (
                <>
                    {[0, 1].map((ring) => (
                        <motion.span
                            key={ring}
                            animate={{ scale: [0.4, 2.2], opacity: [0.95, 0] }}
                            transition={{ repeat: Infinity, duration: 1.35, delay: ring * 0.5 }}
                            className="pointer-events-none absolute top-1/3 right-2 z-20 w-5 h-5 rounded-full border-2 border-emerald-400"
                        />
                    ))}
                </>
            );
        case 'flag_wave':
            return (
                <motion.span
                    animate={{ y: [0, -7, 0], rotate: [-15, 22, -15], scale: [0.9, 1.3, 0.9] }}
                    transition={{ repeat: Infinity, duration: 1.0 }}
                    className="pointer-events-none absolute -top-1 right-2 z-20 text-amber-300 text-xs"
                >
                    ✨
                </motion.span>
            );
        case 'chef_heat':
            return (
                <motion.span
                    animate={{ y: [2, -10], opacity: [0.95, 0], scale: [0.75, 1.35] }}
                    transition={{ repeat: Infinity, duration: 1.05 }}
                    className="pointer-events-none absolute -top-1 left-4 z-20 text-[11px] font-mono font-bold text-purple-200"
                >
                    ✦
                </motion.span>
            );
        case 'yummy_steam':
            return (
                <>
                    <motion.span
                        animate={{ y: [2, -11], opacity: [0, 0.95, 0] }}
                        transition={{ repeat: Infinity, duration: 1.35 }}
                        className="pointer-events-none absolute -top-1 right-3 z-20 text-xs text-purple-200 font-bold"
                    >
                        ∿
                    </motion.span>
                    <motion.span
                        animate={{ scale: [0.7, 1.3, 0.7], opacity: [0.4, 1, 0.4] }}
                        transition={{ repeat: Infinity, duration: 1.45 }}
                        className="pointer-events-none absolute top-2 left-0 z-20 text-amber-300 text-[10px]"
                    >
                        ✦
                    </motion.span>
                </>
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
                interactive ? 'cursor-pointer' : ''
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
                />
            )}

            {/* Multi-Layer Articulated Rubber Hose Character Rig */}
            <div
                className={`relative z-10 w-full h-full flex items-center justify-center ${
                    videoLoaded ? 'opacity-0' : 'opacity-100'
                }`}
            >
                <motion.div
                    key={`${variant}-${boingCount}`}
                    style={{ transformOrigin: config.origin || 'bottom center' }}
                    animate={config.animate}
                    transition={{
                        repeat: Infinity,
                        duration: config.duration,
                        ease: 'easeInOut',
                    }}
                    whileHover={
                        interactive
                            ? {
                                  y: -12,
                                  scaleX: [1, 1.14, 0.9, 1.04, 1],
                                  scaleY: [1, 0.86, 1.14, 0.96, 1],
                                  rotate: [0, -6, 6, -3, 0],
                                  transition: { duration: 0.5 },
                              }
                            : undefined
                    }
                    whileTap={interactive ? { scaleX: 1.16, scaleY: 0.84, y: 4 } : undefined}
                    className="relative w-full h-full"
                >
                    {/* Base Body Layer */}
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

                    {/* Independent Articulated Limb & Prop Layers */}
                    {Array.isArray(config.parts) &&
                        config.parts.map((part) => (
                            <motion.img
                                key={part.key}
                                src={part.src}
                                width="320"
                                height="248"
                                loading={priority ? 'eager' : 'lazy'}
                                decoding="async"
                                alt={part.alt}
                                style={{ transformOrigin: part.origin || 'center center', willChange: 'transform' }}
                                animate={part.animate}
                                transition={{
                                    repeat: Infinity,
                                    duration: part.duration || 1.2,
                                    ease: 'easeInOut',
                                }}
                                className="pointer-events-none absolute inset-0 w-full h-full object-contain"
                            />
                        ))}
                </motion.div>
            </div>
        </div>
    );
}

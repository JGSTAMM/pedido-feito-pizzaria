import { useState } from 'react';
import MascotAnimator from '@/Components/Brand/MascotAnimator';
import AgentAvatar from '@/Components/Brand/AgentAvatar';

/**
 * Unboxed stage prepared for drop-in animated MP4/WebM videos (landing-hero or per-feature),
 * automatically falling back to the articulated Rubber Hose character animation until a video file is added.
 */
export default function HeroMediaStage({
    videoSrc = '/videos/landing-hero.mp4',
    enableVideo = false,
    mascotVariant = 'hero',
    agentId = null,
    agentName = null,
    className = 'w-48 h-48 sm:w-56 sm:h-56',
}) {
    const [videoReady, setVideoReady] = useState(false);

    return (
        <div
            data-video-slot={videoSrc}
            className={`relative flex items-center justify-center overflow-visible ${className}`}
        >
            {/* Soft radial glow fading to 0% inside container (never clipped with hard edges) */}
            <div
                aria-hidden="true"
                className="pointer-events-none absolute -inset-4"
                style={{
                    background:
                        'radial-gradient(closest-side, rgba(124,58,237,0.22) 0%, rgba(16,185,129,0.09) 52%, rgba(124,58,237,0) 100%)',
                }}
            />

            {enableVideo && videoSrc && (
                <video
                    src={videoSrc}
                    autoPlay
                    loop
                    muted
                    playsInline
                    onLoadedData={() => setVideoReady(true)}
                    onError={() => setVideoReady(false)}
                    className={`pointer-events-none absolute inset-0 z-20 w-full h-full object-contain transition-opacity duration-300 ${
                        videoReady ? 'opacity-100' : 'opacity-0'
                    }`}
                >
                    <track kind="captions" srcLang="pt-BR" label="Português" />
                </video>
            )}

            <div className={`relative z-10 flex items-center justify-center overflow-visible ${videoReady ? 'opacity-0' : 'opacity-100'}`}>
                {agentId ? (
                    <AgentAvatar
                        agentId={agentId}
                        name={agentName || 'Agente Pedido Feito'}
                        stage="free"
                        size="xl"
                        className="w-36 h-36 sm:w-44 sm:h-44"
                    />
                ) : (
                    <MascotAnimator
                        variant={mascotVariant}
                        priority
                        className="w-44 h-44 sm:w-52 sm:h-52"
                    />
                )}
            </div>
        </div>
    );
}

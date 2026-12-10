import { useEffect, useRef } from 'react';

const TRACK_STAGES = [
    { step: '01', label: 'Pedido no WhatsApp (Maya IA)', tag: 'PIX Automático' },
    { step: '02', label: 'Cozinha & KDS (Clara IA)', tag: 'Impressão ESC/POS' },
    { step: '03', label: 'Salão & Garçom (QR Mesa)', tag: 'Divisão 10%' },
    { step: '04', label: 'Despacho GPS (Otávio IA)', tag: '0% de Comissão' },
];

export default function ScrollMascotRunner({ onReplayIntro = null }) {
    const barRef = useRef(null);
    const runnerRef = useRef(null);

    useEffect(() => {
        if (typeof window === 'undefined') return undefined;
        let rafId = 0;

        const updateOnScroll = () => {
            rafId = 0;
            const maxScroll = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
            const pct = Math.max(0, Math.min(1, window.scrollY / maxScroll));
            if (barRef.current) {
                barRef.current.style.transform = `scaleX(${Math.max(0.04, pct)})`;
            }
            if (runnerRef.current) {
                runnerRef.current.style.transform = `translate3d(${pct * 320}%, 0, 0)`;
            }
        };

        const onScroll = () => {
            if (!rafId) {
                rafId = requestAnimationFrame(updateOnScroll);
            }
        };

        window.addEventListener('scroll', onScroll, { passive: true });
        return () => {
            window.removeEventListener('scroll', onScroll);
            if (rafId) cancelAnimationFrame(rafId);
        };
    }, []);

    return (
        <>
            {/* Fixed Top Scroll Progress Bar with GPU-composited scaleX (zero reflow on mount) */}
            <div className="fixed top-0 left-0 right-0 z-50 h-1.5 bg-black/10 dark:bg-white/10 pointer-events-none">
                <div
                    ref={barRef}
                    style={{ transform: 'scaleX(0.04)' }}
                    className="h-full w-full origin-left bg-gradient-to-r from-[#6D28D9] via-[#7C3AED] to-emerald-400 will-change-transform"
                />
            </div>

            {/* Interactive 1930s Delivery Track Strip Between Hero & Features */}
            <div className="max-w-6xl mx-auto px-5 pt-2 pb-6">
                <div className="relative rounded-3xl bg-[#0A0A0C] border border-purple-500/35 px-5 py-4 overflow-hidden shadow-xl text-white">
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute -top-12 left-1/4 w-80 h-44"
                        style={{
                            background:
                                'radial-gradient(closest-side, rgba(124, 58, 237, 0.24) 0%, rgba(124, 58, 237, 0) 100%)',
                        }}
                    />

                    <div className="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-white/10 text-[10px] sm:text-[11px] font-mono">
                        <span className="inline-flex items-center gap-1.5 text-purple-200 font-bold uppercase tracking-wider">
                            <span className="w-2 h-2 rounded-full bg-emerald-400 animate-pulse" />
                            ESTEIRA EXPRESS ANOS 30 • ROLE A PÁGINA PARA VER O MASCOTE ACELERAR
                        </span>
                        {onReplayIntro && (
                            <button
                                type="button"
                                onClick={onReplayIntro}
                                className="px-3 py-1 rounded-full bg-[#7C3AED]/25 hover:bg-[#7C3AED] border border-purple-400/40 text-purple-100 hover:text-white text-[10px] font-mono font-bold uppercase tracking-wider transition-colors cursor-pointer"
                            >
                                🎬 Rever abertura anos 30
                            </button>
                        )}
                    </div>

                    <div className="relative h-24 sm:h-28 flex items-center mt-2">
                        <div className="absolute inset-x-2 bottom-4 h-0.5 border-b-2 border-dashed border-purple-400/35" />

                        <div
                            ref={runnerRef}
                            className="absolute bottom-2 left-2 z-20 flex flex-col items-center will-change-transform"
                        >
                            <div className="relative flex items-center">
                                <span className="pointer-events-none absolute -left-4 bottom-2 w-3 h-3 rounded-full bg-purple-300/75 pf-anim-fx-rise" />
                                <img
                                    src="/images/brand/mascot-01-delivery.webp"
                                    width="160"
                                    height="95"
                                    loading="lazy"
                                    decoding="async"
                                    alt="Mascote PEDIDO-FEITO correndo na esteira de pedidos em tempo real"
                                    style={{ transformOrigin: 'bottom center', '--pf-dur': '0.68s' }}
                                    className="w-20 h-16 sm:w-24 sm:h-20 object-contain pf-anim-bob"
                                />
                            </div>
                        </div>

                        <div className="w-full grid grid-cols-2 sm:grid-cols-4 gap-2 relative z-10 pt-2">
                            {TRACK_STAGES.map((st) => (
                                <div
                                    key={st.step}
                                    className="rounded-xl bg-white/5 border border-white/10 px-2.5 py-1.5 backdrop-blur-xs"
                                >
                                    <div className="flex items-center justify-between text-[9.5px] font-mono text-purple-300 font-bold">
                                        <span>ETAPA {st.step}</span>
                                        <span className="text-emerald-400">{st.tag}</span>
                                    </div>
                                    <p className="text-[11px] font-bold text-white truncate mt-0.5">
                                        {st.label}
                                    </p>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}

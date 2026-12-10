import { motion, useScroll, useTransform } from 'framer-motion';

const TRACK_STAGES = [
    { step: '01', label: 'Pedido no WhatsApp (Maya IA)', tag: 'PIX Automático' },
    { step: '02', label: 'Cozinha & KDS (Clara IA)', tag: 'Impressão ESC/POS' },
    { step: '03', label: 'Salão & Garçom (QR Mesa)', tag: 'Divisão 10%' },
    { step: '04', label: 'Despacho GPS (Otávio IA)', tag: '0% de Comissão' },
];

export default function ScrollMascotRunner({ onReplayIntro = null }) {
    const { scrollYProgress } = useScroll();
    const runnerX = useTransform(scrollYProgress, [0, 1], ['0%', '320%']);
    const progressScale = useTransform(scrollYProgress, [0, 1], [0.04, 1]);

    return (
        <>
            {/* Fixed Top Scroll Progress Bar with GPU-composited scaleX */}
            <div className="fixed top-0 left-0 right-0 z-50 h-1.5 bg-black/10 dark:bg-white/10 pointer-events-none">
                <motion.div
                    style={{ scaleX: progressScale }}
                    className="h-full w-full origin-left bg-gradient-to-r from-[#6D28D9] via-[#7C3AED] to-emerald-400"
                />
            </div>

            {/* Interactive 1930s Delivery Track Strip Between Hero & Features */}
            <div className="max-w-6xl mx-auto px-5 pt-2 pb-6">
                <div className="relative rounded-3xl bg-[#0A0A0C] border border-purple-500/35 px-5 py-4 overflow-hidden shadow-xl text-white">
                    {/* Unclipped Ambient Background Glow */}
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

                    {/* Highway Track where Delivery Mascot Runs Based on Scroll + Continuous Gallop */}
                    <div className="relative h-24 sm:h-28 flex items-center mt-2">
                        {/* Moving Dashed Road Line */}
                        <div className="absolute inset-x-2 bottom-4 h-0.5 border-b-2 border-dashed border-purple-400/35" />

                        {/* Scroll-Linked Running Mascot (GPU-composited transform only) */}
                        <motion.div
                            style={{ x: runnerX, willChange: 'transform' }}
                            className="absolute bottom-2 left-2 z-20 flex flex-col items-center"
                        >
                            <div className="relative flex items-center">
                                {/* Animated Speed Lines & Dust Puffs */}
                                <motion.span
                                    animate={{
                                        x: [-2, -26],
                                        opacity: [0.85, 0],
                                        scale: [0.5, 1.2],
                                    }}
                                    transition={{ repeat: Infinity, duration: 0.45 }}
                                    className="pointer-events-none absolute -left-4 bottom-2 w-3 h-3 rounded-full bg-purple-300/75"
                                />
                                <motion.img
                                    src="/images/brand/mascot-01-delivery.webp"
                                    width="240"
                                    height="143"
                                    loading="lazy"
                                    decoding="async"
                                    alt="Mascote PEDIDO-FEITO correndo na esteira de pedidos em tempo real"
                                    style={{ transformOrigin: 'bottom center', willChange: 'transform' }}
                                    animate={{
                                        y: [0, -9, 0, -5, 0],
                                        rotate: [-3, 2.5, -3],
                                        scaleX: [1.05, 0.94, 1.05],
                                        scaleY: [0.93, 1.07, 0.93],
                                    }}
                                    transition={{
                                        repeat: Infinity,
                                        duration: 0.65,
                                        ease: 'easeInOut',
                                    }}
                                    className="w-20 h-16 sm:w-24 sm:h-20 object-contain"
                                />
                            </div>
                        </motion.div>

                        {/* 4 Operational Milestones Along the Track */}
                        <div className="w-full grid grid-cols-2 sm:grid-cols-4 gap-2 relative z-10 pt-2">
                            {TRACK_STAGES.map((st, idx) => (
                                <motion.div
                                    key={st.step}
                                    animate={{ y: [0, -2, 0] }}
                                    transition={{
                                        repeat: Infinity,
                                        duration: 2,
                                        delay: idx * 0.25,
                                    }}
                                    className="rounded-xl bg-white/5 border border-white/10 px-2.5 py-1.5 backdrop-blur-xs"
                                >
                                    <div className="flex items-center justify-between text-[9.5px] font-mono text-purple-300 font-bold">
                                        <span>ETAPA {st.step}</span>
                                        <span className="text-emerald-400">{st.tag}</span>
                                    </div>
                                    <p className="text-[11px] font-bold text-white truncate mt-0.5">
                                        {st.label}
                                    </p>
                                </motion.div>
                            ))}
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}

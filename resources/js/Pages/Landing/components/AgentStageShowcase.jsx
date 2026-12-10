import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { motion } from 'framer-motion';
import AgentAvatar from '@/Components/Brand/AgentAvatar';
import { SmoothReveal } from '@/Components/Brand/FluidMotion';
import { AI_AGENTS } from '../landingData';

/**
 * Interactive 3D Coverflow Card Deck + 11-Agent Lineup Showcase ("Onze agentes no turno. Você no comando."),
 * matching the Brendi homepage structure where every agent opens its own dedicated feature page.
 */
export default function AgentStageShowcase() {
    const [activeIdx, setActiveIdx] = useState(0);
    const activeAgent = AI_AGENTS[activeIdx] || AI_AGENTS[0];

    const prevIdx = (activeIdx - 1 + AI_AGENTS.length) % AI_AGENTS.length;
    const prev2Idx = (activeIdx - 2 + AI_AGENTS.length) % AI_AGENTS.length;
    const nextIdx = (activeIdx + 1) % AI_AGENTS.length;
    const next2Idx = (activeIdx + 2) % AI_AGENTS.length;

    const coverflowSlots = [
        { idx: prev2Idx, offset: -2, scale: 0.78, rotateY: 22, x: '-72%', z: 10, opacity: 0.92 },
        { idx: prevIdx, offset: -1, scale: 0.89, rotateY: 12, x: '-38%', z: 20, opacity: 0.96 },
        { idx: activeIdx, offset: 0, scale: 1, rotateY: 0, x: '0%', z: 30, opacity: 1 },
        { idx: nextIdx, offset: 1, scale: 0.89, rotateY: -12, x: '38%', z: 20, opacity: 0.96 },
        { idx: next2Idx, offset: 2, scale: 0.78, rotateY: -22, x: '72%', z: 10, opacity: 0.92 },
    ];

    return (
        <section
            id="agentes"
            className="max-w-6xl mx-auto px-5 py-16 border-t border-black/8 dark:border-white/10 space-y-10"
        >
            <SmoothReveal className="flex flex-col md:flex-row md:items-end justify-between gap-4">
                <div className="max-w-2xl space-y-3">
                    <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#F4F5F7] dark:bg-white/5 border border-black/8 dark:border-white/10 text-[10px] font-mono uppercase tracking-widest text-black/70 dark:text-slate-300">
                        <span className="w-1.5 h-1.5 rounded-full bg-[#7C3AED]" />
                        QUEM TRABALHA POR VOCÊ
                    </span>
                    <h2 className="text-3xl sm:text-5xl font-bold tracking-tight leading-[1.06]">
                        Onze agentes no turno.{' '}
                        <span className="font-editorial italic text-[#7C3AED] block sm:inline">
                            Você no comando.
                        </span>
                    </h2>
                    <p className="text-sm sm:text-base text-black/70 dark:text-slate-300 leading-relaxed">
                        Cada agente cuida de uma parte da operação, do WhatsApp ao caixa. Clique em um personagem para inspecionar e abrir a página daquela função.
                    </p>
                </div>

                <Link
                    href="/funcionalidades/time-de-agentes"
                    className="h-10 px-5 rounded-full border border-black/15 dark:border-white/15 hover:border-[#7C3AED] hover:text-[#7C3AED] text-xs font-semibold inline-flex items-center gap-1.5 self-start md:self-end shrink-0 transition-colors"
                >
                    Perguntar pro time ao vivo →
                </Link>
            </SmoothReveal>

            {/* Interactive Stage: Ambient Purple Glow + 3D Card Fan + 11 Characters Row */}
            <div className="relative pt-4 pb-2 space-y-8">
                {/* Centered Radial Aura behind the 3D Fan (zero hard line) */}
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute left-1/2 top-4 -translate-x-1/2 w-[520px] max-w-full h-[320px]"
                    style={{
                        background:
                            'radial-gradient(closest-side, rgba(124,58,237,0.22) 0%, rgba(124,58,237,0.06) 55%, rgba(124,58,237,0) 100%)',
                    }}
                />

                {/* 3D Perspective Coverflow Fan + Floating Detail Card */}
                <div className="relative h-[300px] sm:h-[320px] flex items-center justify-center">
                    {coverflowSlots.map((slot) => {
                        const ag = AI_AGENTS[slot.idx];
                        const isCenter = slot.offset === 0;
                        return (
                            <motion.div
                                key={`${ag.id}-${slot.offset}`}
                                style={{ zIndex: slot.z, willChange: 'transform, opacity' }}
                                animate={{
                                    x: slot.x,
                                    scale: slot.scale,
                                    opacity: slot.opacity,
                                }}
                                transition={{ type: 'spring', stiffness: 260, damping: 26 }}
                                onClick={() => setActiveIdx(slot.idx)}
                                className={`absolute w-[235px] sm:w-[270px] rounded-3xl p-4 cursor-pointer border transition-shadow ${
                                    isCenter
                                        ? 'bg-gradient-to-b from-[#6D28D9] to-[#4C1D95] text-white border-[#A78BFA]/70 shadow-[0_24px_60px_rgba(124,58,237,0.38)]'
                                        : 'bg-white/95 dark:bg-[#14141B]/95 text-black dark:text-white border-black/10 dark:border-white/10 shadow-xl hidden sm:block'
                                }`}
                            >
                                <div className="flex items-center justify-between text-[10px] font-mono uppercase tracking-wider pb-2">
                                    <span
                                        className={`px-2 py-0.5 rounded-full font-bold ${
                                            isCenter
                                                ? 'bg-white/15 text-white'
                                                : 'bg-[#F3E8FF] dark:bg-white/10 text-[#5B21B6] dark:text-purple-200'
                                        }`}
                                    >
                                        {ag.tag}
                                    </span>
                                    <span className={isCenter ? 'text-emerald-200' : 'text-emerald-700 dark:text-emerald-400'}>
                                        ● 24H
                                    </span>
                                </div>

                                <div className="h-24 flex items-center justify-center my-1 overflow-visible">
                                    <AgentAvatar
                                        agentId={ag.id}
                                        name={ag.name}
                                        stage="free"
                                        size="xl"
                                        animated={isCenter}
                                        showFx={isCenter}
                                    />
                                </div>

                                <div className="space-y-2 pt-1">
                                    <div>
                                        <p className="text-lg font-bold leading-tight">{ag.name}</p>
                                        <p
                                            className={`text-[11px] ${
                                                isCenter ? 'text-purple-100' : 'text-black/60 dark:text-slate-400'
                                            }`}
                                        >
                                            {ag.role}
                                        </p>
                                    </div>

                                    {isCenter && (
                                        <div className="space-y-1.5 pt-1 border-t border-white/15 text-[11px]">
                                            {ag.bullets.slice(0, 3).map((b, i) => (
                                                <p key={b} className="text-white/90 leading-snug">
                                                    <span className="font-mono text-purple-200 mr-1.5">
                                                        0{i + 1}
                                                    </span>
                                                    {b}
                                                </p>
                                            ))}
                                            <Link
                                                href={`/funcionalidades/${ag.featureSlug}`}
                                                className="mt-2 inline-flex items-center gap-1 font-bold text-white hover:text-purple-200 underline underline-offset-4 pt-1"
                                            >
                                                Conhecer de perto →
                                            </Link>
                                        </div>
                                    )}
                                </div>
                            </motion.div>
                        );
                    })}
                </div>

                {/* 11 Boxless Articulated Agents Semicircular Lineup Selector */}
                <div className="flex flex-wrap items-end justify-center gap-2 sm:gap-3 pt-2">
                    {AI_AGENTS.map((ag, idx) => {
                        const isSelected = idx === activeIdx;
                        return (
                            <motion.button
                                key={ag.id}
                                type="button"
                                onClick={() => setActiveIdx(idx)}
                                onMouseEnter={() => setActiveIdx(idx)}
                                whileHover={{ y: -6, scale: 1.06 }}
                                whileTap={{ scale: 0.96 }}
                                aria-label={`Selecionar agente ${ag.name}`}
                                className={`group relative flex flex-col items-center gap-1 px-1.5 py-2 rounded-2xl transition-colors cursor-pointer ${
                                    isSelected
                                        ? 'bg-[#7C3AED]/12 ring-1 ring-[#7C3AED]/45'
                                        : 'hover:bg-black/5 dark:hover:bg-white/5'
                                }`}
                            >
                                <div className="w-16 h-16 flex items-center justify-center overflow-visible">
                                    <AgentAvatar
                                        agentId={ag.id}
                                        name={ag.name}
                                        stage="free"
                                        size="lg"
                                        animated={isSelected}
                                        showFx={isSelected}
                                        delay={0}
                                    />
                                </div>
                                <span
                                    className={`text-[11px] font-bold px-2 py-0.5 rounded-full transition-colors ${
                                        isSelected
                                            ? 'bg-[#7C3AED] text-white'
                                            : 'text-black/75 dark:text-slate-300'
                                    }`}
                                >
                                    {ag.name}
                                </span>
                            </motion.button>
                        );
                    })}
                </div>
            </div>
        </section>
    );
}

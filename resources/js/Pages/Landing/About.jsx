import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { motion } from 'framer-motion';
import MascotAnimator, { MASCOT_VARIANTS } from '@/Components/Brand/MascotAnimator';
import { SmoothReveal } from '@/Components/Brand/FluidMotion';
import PublicLandingLayout from './components/PublicLandingLayout';
import { BRAND_PILLARS, EVOLUTION_TIMELINE, MASCOT_GALLERY } from './landingData';

export default function About({ seo = null }) {
    const [activeMascotIdx, setActiveMascotIdx] = useState(0);
    const [trialOpen, setTrialOpen] = useState(false);

    return (
        <PublicLandingLayout
            activeNav="about"
            seo={seo}
            trialOpen={trialOpen}
            setTrialOpen={setTrialOpen}
        >
            {/* Hero */}
            <section className="max-w-6xl mx-auto px-5 pt-10 pb-14 space-y-10">
                <div className="grid grid-cols-1 lg:grid-cols-[1.3fr_0.7fr] gap-8 items-center">
                    <div className="space-y-4">
                        <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#F4F5F7] dark:bg-white/5 text-[10px] font-mono uppercase text-[#7C3AED] font-bold">
                            • SOBRE O PEDIDO FEITO 2.0 • PIXIRICA TECNOLOGIAS
                        </span>
                        <h1 className="text-4xl sm:text-5xl font-bold tracking-tight leading-[1.06]">
                            Tecnologia feita para quem{' '}
                            <span className="font-editorial italic text-[#7C3AED]">vive de delivery</span> e salão.
                        </h1>
                        <p className="text-base text-black/75 dark:text-slate-300 leading-relaxed max-w-2xl">
                            Nascemos em Torres - RS com a missão de devolver a autonomia financeira e o tempo livre aos donos de restaurantes e pizzarias — substituindo taxas abusivas de marketplaces por um sistema completo com 11 agentes de IA.
                        </p>
                        <ul className="space-y-1.5 text-sm text-black/80 dark:text-slate-200">
                            <li>✓ Desenvolvido com engenharia própria pela Pixirica Tecnologias</li>
                            <li>✓ Canal próprio 0% de comissão integrado ao salão, PDV e KDS</li>
                            <li>✓ Visual autoral inspirado na energia dos cartoons clássicos anos 30</li>
                        </ul>
                    </div>

                    <div className="grid grid-cols-3 gap-3 text-center">
                        <div className="rounded-2xl bg-[#F4F5F7] dark:bg-[#14141B] p-5 border border-black/8 dark:border-white/10">
                            <p className="text-2xl sm:text-3xl font-black text-[#7C3AED]">11 IAs</p>
                            <p className="text-[11px] text-black/65 dark:text-slate-400 mt-1">em turno integral</p>
                        </div>
                        <div className="rounded-2xl bg-[#F4F5F7] dark:bg-[#14141B] p-5 border border-black/8 dark:border-white/10">
                            <p className="text-2xl sm:text-3xl font-black text-emerald-600">0%</p>
                            <p className="text-[11px] text-black/65 dark:text-slate-400 mt-1">comissão própria</p>
                        </div>
                        <div className="rounded-2xl bg-[#F4F5F7] dark:bg-[#14141B] p-5 border border-black/8 dark:border-white/10">
                            <p className="text-2xl sm:text-3xl font-black">15m</p>
                            <p className="text-[11px] text-black/65 dark:text-slate-400 mt-1">para entrar no ar</p>
                        </div>
                    </div>
                </div>
            </section>

            {/* Evolution Timeline (Brendi About Page Structure) */}
            <section className="bg-[#F4F5F7] dark:bg-[#111118] py-14 px-5 border-t border-black/8 dark:border-white/10">
                <SmoothReveal className="max-w-6xl mx-auto space-y-8">
                    <h2 className="text-3xl font-bold">
                        A Evolução do <span className="font-editorial italic text-[#7C3AED]">Pedido Feito</span>
                    </h2>
                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-5">
                        {EVOLUTION_TIMELINE.map((item) => (
                            <article
                                key={item.year}
                                className="rounded-2xl bg-white dark:bg-[#161620] border border-black/8 dark:border-white/10 p-6 space-y-2.5"
                            >
                                <span className="text-2xl font-black font-mono text-[#7C3AED] block">
                                    {item.year}
                                </span>
                                <h3 className="text-base font-bold">{item.title}</h3>
                                <p className="text-xs text-black/70 dark:text-slate-300 leading-relaxed">
                                    {item.desc}
                                </p>
                            </article>
                        ))}
                    </div>
                </SmoothReveal>
            </section>

            {/* Official Brand Posters + Interactive 6-Pose Mascot Strip */}
            <section className="max-w-6xl mx-auto px-5 py-16 space-y-12">
                <div className="space-y-3 max-w-2xl">
                    <span className="text-[10px] font-mono uppercase tracking-widest text-[#7C3AED] font-bold">
                        • IDENTIDADE VISUAL OFICIAL
                    </span>
                    <h2 className="text-3xl sm:text-4xl font-bold tracking-tight">
                        Nossos 3 pilares e as <span className="font-editorial italic text-[#7C3AED]">6 poses animadas</span> do mascote.
                    </h2>
                </div>

                <div className="grid grid-cols-1 md:grid-cols-3 gap-5">
                    {BRAND_PILLARS.map((pillar, idx) => (
                        <motion.article
                            key={pillar.id}
                            whileHover={{ y: -6, rotate: idx % 2 === 0 ? -1 : 1 }}
                            className="rounded-3xl bg-[#0A0A0C] border border-purple-500/25 overflow-hidden shadow-lg flex flex-col"
                        >
                            <div className="aspect-[3/4] max-h-[340px] w-full bg-[#0A0A0C] overflow-hidden flex items-center justify-center p-2">
                                <img
                                    src={pillar.image}
                                    alt={pillar.alt}
                                    loading="lazy"
                                    className="w-full h-full object-contain rounded-2xl"
                                />
                            </div>
                            <div className="p-5 border-t border-white/10 space-y-1.5">
                                <h3 className="text-base font-bold text-white">{pillar.title}</h3>
                                <p className="text-xs text-slate-300 leading-relaxed">{pillar.subtitle}</p>
                            </div>
                        </motion.article>
                    ))}
                </div>

                {/* Interactive 6-Pose Mascot Strip */}
                <div className="rounded-3xl bg-[#0A0A0C] border border-purple-500/30 p-5 sm:p-7 space-y-6 text-white shadow-xl">
                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <span className="text-[10px] font-mono uppercase tracking-widest text-purple-300">
                                • VARIAÇÕES ANIMADAS DO MASCOTE (RUBBER HOSE)
                            </span>
                            <h3 className="text-xl sm:text-2xl font-bold mt-1">
                                Clique em uma pose para ver o mascote em cena
                            </h3>
                        </div>
                        <span className="px-3 py-1 rounded-full bg-purple-500/20 border border-purple-400/30 text-[11px] font-mono font-bold text-purple-200 self-start sm:self-auto">
                            {MASCOT_GALLERY[activeMascotIdx].number}. {MASCOT_GALLERY[activeMascotIdx].title}
                        </span>
                    </div>

                    <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                        {MASCOT_GALLERY.map((item, idx) => {
                            const isSelected = idx === activeMascotIdx;
                            return (
                                <motion.button
                                    key={item.id}
                                    type="button"
                                    whileHover={{ y: -5, scale: 1.02 }}
                                    whileTap={{ scale: 0.98 }}
                                    onClick={() => setActiveMascotIdx(idx)}
                                    className={`group min-w-0 overflow-visible rounded-2xl px-3 pt-5 pb-3.5 text-center transition-colors border flex flex-col items-center justify-between gap-2.5 cursor-pointer ${
                                        isSelected
                                            ? 'bg-[#7C3AED]/25 border-[#A78BFA] ring-2 ring-[#7C3AED]/50'
                                            : 'bg-white/5 border-white/10 hover:bg-white/10'
                                    }`}
                                >
                                    <div className="h-26 w-full flex items-center justify-center shrink-0 overflow-visible">
                                        <MascotAnimator variant={item.variant} className="w-22 h-22 sm:w-24 sm:h-24" />
                                    </div>
                                    <div className="w-full min-w-0 space-y-1">
                                        <p className="text-[10px] font-mono text-purple-300 font-bold leading-none">
                                            {item.number}
                                        </p>
                                        <p className="text-xs font-bold text-white leading-tight">{item.title}</p>
                                        {MASCOT_VARIANTS[item.variant]?.actionLabel && (
                                            <span className="inline-block max-w-full px-2 py-0.5 rounded-md bg-emerald-500/12 border border-emerald-500/25 text-[9.5px] font-mono text-emerald-300 leading-tight whitespace-normal break-words">
                                                {MASCOT_VARIANTS[item.variant].actionLabel}
                                            </span>
                                        )}
                                    </div>
                                </motion.button>
                            );
                        })}
                    </div>

                    <div className="rounded-2xl bg-white/5 border border-white/10 p-4 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                        <div className="space-y-1">
                            <span className="text-[10px] font-mono uppercase text-emerald-400 font-bold">
                                • {MASCOT_GALLERY[activeMascotIdx].tag}
                            </span>
                            <p className="text-sm text-slate-200 leading-relaxed">
                                {MASCOT_GALLERY[activeMascotIdx].desc}
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={() => setTrialOpen(true)}
                            className="h-9 px-4 rounded-full bg-[#7C3AED] hover:bg-[#6D28D9] text-white text-xs font-semibold shrink-0 cursor-pointer"
                        >
                            Ativar no meu restaurante →
                        </button>
                    </div>
                </div>

                {/* Institutional Semantic Table */}
                <div className="bg-white dark:bg-[#14141B] rounded-2xl border border-black/8 dark:border-white/10 overflow-x-auto">
                    <table className="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr className="border-b border-black/8 dark:border-white/10 bg-[#F4F5F7] dark:bg-white/5 font-bold uppercase text-[11px]">
                                <th className="px-5 py-3">Informação Institucional</th>
                                <th className="px-5 py-3 text-[#7C3AED]">Detalhe</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-black/8 dark:divide-white/10">
                            <tr>
                                <td className="px-5 py-3 font-semibold">Engenharia e Desenvolvimento</td>
                                <td className="px-5 py-3">Pixirica Tecnologias</td>
                            </tr>
                            <tr>
                                <td className="px-5 py-3 font-semibold">Base Operacional</td>
                                <td className="px-5 py-3">Torres, Rio Grande do Sul - Brasil</td>
                            </tr>
                            <tr>
                                <td className="px-5 py-3 font-semibold">Implantação</td>
                                <td className="px-5 py-3">15 minutos + 15 dias grátis sem cartão</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </PublicLandingLayout>
    );
}

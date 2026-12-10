import { useState } from 'react';
import { Link } from '@inertiajs/react';
import LandingIcon from '@/Components/Brand/LandingIcon';
import { motion } from 'framer-motion';
import AgentAvatar from '@/Components/Brand/AgentAvatar';
import { SmoothReveal, SpotlightCard } from '@/Components/Brand/FluidMotion';
import PublicLandingLayout from './components/PublicLandingLayout';
import HeroMediaStage from './components/HeroMediaStage';
import { AI_AGENTS, FEATURE_PAGES, HERO_SLIDES } from './landingData';

/**
 * Interactive simulator ("Pergunta pro time. A resposta vem com o número da sua loja.")
 * shown specifically on /funcionalidades/time-de-agentes (like frame_023 of brendi.com.br/agentes).
 */
function TeamAskSimulator() {
    const [selectedIdx, setSelectedIdx] = useState(5); // Starts on Maya or selectable among all 11
    const selected = AI_AGENTS[selectedIdx] || AI_AGENTS[0];

    return (
        <section className="max-w-6xl mx-auto px-5 py-12 space-y-6">
            <div className="space-y-2 max-w-2xl">
                <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#F4F5F7] dark:bg-white/5 text-[10px] font-mono uppercase text-[#7C3AED] font-bold">
                    • O PAINEL DA LOJA
                </span>
                <h2 className="text-3xl sm:text-4xl font-bold tracking-tight">
                    Pergunta pro time.{' '}
                    <span className="font-editorial italic text-[#7C3AED]">
                        A resposta vem com o número da sua loja.
                    </span>
                </h2>
                <p className="text-sm text-black/70 dark:text-slate-300">
                    Escolha um dos 11 agentes à esquerda para simular uma consulta real de operação, sem precisar criar conta ainda.
                </p>
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-[240px_1fr_290px] gap-5 rounded-3xl bg-white dark:bg-[#14141B] border border-black/10 dark:border-white/10 p-5 shadow-xl">
                {/* Left Column: All 11 Selectable Agents */}
                <div className="space-y-1.5 max-h-[420px] overflow-y-auto pr-1">
                    {AI_AGENTS.map((ag, idx) => {
                        const isSelected = idx === selectedIdx;
                        return (
                            <button
                                key={ag.id}
                                type="button"
                                onClick={() => setSelectedIdx(idx)}
                                className={`w-full text-left p-2.5 rounded-xl flex items-center gap-2.5 transition-colors cursor-pointer ${
                                    isSelected
                                        ? 'bg-[#F3E8FF] dark:bg-[#7C3AED]/20 border border-[#7C3AED]/40'
                                        : 'hover:bg-[#F4F5F7] dark:hover:bg-white/5 border border-transparent'
                                }`}
                            >
                                <AgentAvatar agentId={ag.id} name={ag.name} stage="free" size="sm" showFx={false} />
                                <div className="min-w-0">
                                    <p className="text-xs font-bold truncate">{ag.name}</p>
                                    <p className="text-[10.5px] text-black/60 dark:text-slate-400 truncate">
                                        {ag.role}
                                    </p>
                                </div>
                            </button>
                        );
                    })}
                </div>

                {/* Center Column: Interactive Live Chat Mockup */}
                <div className="rounded-2xl bg-[#F4F5F7] dark:bg-[#0D0D12] border border-black/8 dark:border-white/10 p-4 sm:p-5 flex flex-col justify-between space-y-4">
                    <div className="flex items-center gap-3 pb-3 border-b border-black/8 dark:border-white/10">
                        <AgentAvatar agentId={selected.id} name={selected.name} stage="free" size="md" />
                        <div>
                            <p className="text-sm font-bold">
                                {selected.name} · <span className="font-normal text-black/60 dark:text-slate-400">{selected.role}</span>
                            </p>
                            <p className="text-[11px] font-mono text-emerald-600 font-bold">● Online consultando a loja</p>
                        </div>
                    </div>

                    <motion.div
                        key={selected.id}
                        initial={{ opacity: 0, y: 8 }}
                        animate={{ opacity: 1, y: 0 }}
                        transition={{ duration: 0.22 }}
                        className="space-y-3 my-auto py-4"
                    >
                        <div className="flex justify-end">
                            <div className="max-w-sm rounded-2xl rounded-br-sm bg-[#7C3AED] text-white px-4 py-2.5 text-xs shadow-sm">
                                {selected.chatQuestion}
                            </div>
                        </div>

                        <div className="flex justify-start">
                            <div className="max-w-md rounded-2xl rounded-bl-sm bg-white dark:bg-[#161622] border border-black/8 dark:border-white/10 px-4 py-3 text-xs leading-relaxed shadow-sm space-y-1.5">
                                <span className="inline-block text-[10px] font-mono font-bold text-[#7C3AED] uppercase">
                                    ✓ {selected.name} respondeu com dados da loja:
                                </span>
                                <p className="text-black/80 dark:text-slate-200">{selected.chatReply}</p>
                            </div>
                        </div>
                    </motion.div>

                    <div className="flex flex-wrap gap-2 pt-2 border-t border-black/8 dark:border-white/10">
                        {selected.bullets.slice(0, 2).map((b) => (
                            <span
                                key={b}
                                className="px-3 py-1 rounded-full bg-white dark:bg-white/5 border border-black/8 dark:border-white/10 text-[10.5px] font-medium text-black/75 dark:text-slate-300"
                            >
                                {b}
                            </span>
                        ))}
                    </div>
                </div>

                {/* Right Column: Selected Agent Summary */}
                <div className="flex flex-col justify-between space-y-4 p-2">
                    <div className="space-y-3">
                        <span className="text-[10px] font-mono font-bold uppercase text-[#7C3AED]">
                            {selected.tag}
                        </span>
                        <h3 className="text-2xl font-bold">{selected.name}</h3>
                        <p className="text-xs text-black/70 dark:text-slate-300 leading-relaxed">
                            {selected.desc}
                        </p>
                        <ul className="space-y-2 pt-2 text-xs">
                            {selected.bullets.map((b) => (
                                <li key={b} className="flex items-start gap-2">
                                    <span className="text-[#7C3AED] font-bold">•</span>
                                    <span>{b}</span>
                                </li>
                            ))}
                        </ul>
                    </div>

                    <Link
                        href={`/funcionalidades/${selected.featureSlug}`}
                        className="inline-flex items-center gap-1 text-xs font-bold text-[#7C3AED] hover:underline"
                    >
                        Conhecer {selected.name} de perto →
                    </Link>
                </div>
            </div>

            {/* Full 11 Agents Cards Overview */}
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4 pt-4">
                {AI_AGENTS.map((ag, idx) => (
                    <SpotlightCard
                        key={ag.id}
                        className="bg-white dark:bg-[#14141B] border border-black/8 dark:border-white/10 rounded-2xl p-4 hover:border-[#7C3AED]/60 transition-all shadow-xs"
                    >
                        <div className="space-y-3 min-w-0">
                            <div className="flex items-start gap-3 min-w-0">
                                <div className="w-18 h-18 flex items-center justify-center shrink-0 overflow-visible">
                                    <AgentAvatar agentId={ag.id} name={ag.name} stage="free" size="lg" delay={idx * 0.08} />
                                </div>
                                <div className="min-w-0 flex-1 space-y-0.5">
                                    <span className="text-[10px] font-mono font-bold text-[#7C3AED] uppercase block truncate">
                                        {ag.tag}
                                    </span>
                                    <h3 className="text-base font-bold truncate">{ag.name}</h3>
                                    <p className="text-[11px] text-black/60 dark:text-slate-400 leading-snug">{ag.role}</p>
                                </div>
                            </div>
                            <p className="text-xs text-black/75 dark:text-slate-300 leading-relaxed">{ag.desc}</p>
                        </div>
                        <Link
                            href={`/funcionalidades/${ag.featureSlug}`}
                            className="mt-3 pt-2 border-t border-black/6 dark:border-white/10 text-[11px] font-bold text-[#7C3AED] hover:underline inline-flex items-center gap-1"
                        >
                            Ver página da função →
                        </Link>
                    </SpotlightCard>
                ))}
            </div>
        </section>
    );
}

export default function FeatureDetail({ slug = 'atendimento-whatsapp', seo = null }) {
    const feature = FEATURE_PAGES[slug] || FEATURE_PAGES['atendimento-whatsapp'];
    const agent = AI_AGENTS.find((a) => a.id === feature.agentId) || AI_AGENTS[0];
    const matchingScreen = HERO_SLIDES.find((s) => s.featureSlug === slug);
    const [trialOpen, setTrialOpen] = useState(false);

    return (
        <PublicLandingLayout
            activeNav="features"
            seo={seo}
            trialOpen={trialOpen}
            setTrialOpen={setTrialOpen}
        >
            {/* Breadcrumb + Feature Hero */}
            <section className="max-w-6xl mx-auto px-5 pt-10 pb-12 space-y-8">
                <div className="flex flex-wrap items-center gap-2 text-[11px] font-mono text-black/55 dark:text-slate-400">
                    <Link href="/" className="hover:text-[#7C3AED]">
                        Início
                    </Link>
                    <span>›</span>
                    <Link href="/funcionalidades/time-de-agentes" className="hover:text-[#7C3AED]">
                        Funcionalidades
                    </Link>
                    <span>›</span>
                    <span className="text-[#7C3AED] font-bold">{feature.eyebrow}</span>
                </div>

                <div className="grid grid-cols-1 lg:grid-cols-[1.2fr_0.8fr] gap-8 items-center">
                    <div className="space-y-5">
                        <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#F4F5F7] dark:bg-white/5 border border-black/8 dark:border-white/10 text-[10px] font-mono uppercase tracking-widest text-[#7C3AED] font-bold">
                            • {feature.eyebrow}
                        </span>
                        <h1 className="text-4xl sm:text-5xl font-bold tracking-tight leading-[1.06]">
                            {feature.headline}{' '}
                            <span className="font-editorial italic text-[#7C3AED] block sm:inline">
                                {feature.headlineAccent}
                            </span>
                        </h1>
                        <p className="text-base text-black/75 dark:text-slate-300 leading-relaxed max-w-2xl">
                            {feature.subtitle}
                        </p>

                        <ul className="space-y-2 text-sm text-black/80 dark:text-slate-200">
                            {feature.highlights.map((item) => (
                                <li key={item} className="flex items-start gap-2">
                                    <span className="text-[#7C3AED] font-bold">✓</span>
                                    <span>{item}</span>
                                </li>
                            ))}
                        </ul>

                        <div className="flex flex-wrap items-center gap-3 pt-2">
                            <button
                                type="button"
                                onClick={() => setTrialOpen(true)}
                                className="h-11 px-6 rounded-full bg-[#6D28D9] hover:bg-[#5B21B6] text-white text-xs sm:text-sm font-semibold inline-flex items-center gap-1.5 transition-colors cursor-pointer shadow-lg shadow-purple-600/20"
                            >
                                Testar grátis por 15 dias →
                            </button>
                            <Link
                                href="/planos"
                                className="h-11 px-5 rounded-full border border-black/15 dark:border-white/15 hover:border-[#7C3AED] text-xs sm:text-sm font-semibold inline-flex items-center transition-colors"
                            >
                                Incluído no Plano Único
                            </Link>
                            {feature.livePreviewUrl && (
                                <Link
                                    href={feature.livePreviewUrl}
                                    className="h-11 px-5 rounded-full bg-[#F3E8FF] text-[#6D28D9] text-xs sm:text-sm font-semibold inline-flex items-center gap-1.5"
                                >
                                    <span>{feature.livePreviewLabel}</span>
                                    <LandingIcon name="open_in_new" className="w-4 h-4" />
                                </Link>
                            )}
                        </div>
                    </div>

                    {/* Visual Animation Stage + Drop-in Video Slot for this Feature */}
                    <div className="rounded-3xl bg-[#0B0B10] text-white border border-purple-500/25 p-7 flex flex-col items-center justify-center gap-4 shadow-2xl relative overflow-visible">
                        <HeroMediaStage
                            videoSrc={feature.videoSrc}
                            mascotVariant={feature.mascotVariant}
                            agentId={agent.id}
                            agentName={agent.name}
                            className="w-52 h-52"
                        />
                        <div className="text-center space-y-1">
                            <span className="inline-block px-3 py-0.5 rounded-full bg-[#7C3AED]/25 border border-purple-400/35 text-[10px] font-mono font-bold uppercase text-purple-200">
                                Agente responsável: {agent.name} · {agent.role}
                            </span>
                            <p className="text-xs text-slate-300 max-w-xs mx-auto pt-1">{agent.desc}</p>
                        </div>
                    </div>
                </div>
            </section>

            {/* Real System Screen Showcase when available for this feature */}
            {matchingScreen && (
                <section className="max-w-6xl mx-auto px-5 pb-12 space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="space-y-1">
                            <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-100 dark:bg-emerald-500/20 text-emerald-800 dark:text-emerald-300 text-[10px] font-mono uppercase tracking-wider font-bold">
                                <span className="w-1.5 h-1.5 rounded-full bg-emerald-600 dark:bg-emerald-400" />
                                Tela real do sistema em operação
                            </span>
                            <h2 className="text-2xl sm:text-3xl font-bold tracking-tight">
                                Veja o módulo <span className="font-editorial italic text-[#7C3AED]">{matchingScreen.label}</span> por dentro.
                            </h2>
                        </div>
                    </div>
                    <div className="rounded-2xl border border-black/10 dark:border-white/10 bg-[#F4F5F7] dark:bg-[#14141B] shadow-2xl overflow-hidden">
                        <div className="px-4 py-2.5 border-b border-black/8 dark:border-white/10 bg-white dark:bg-[#18181F] flex items-center justify-between gap-3">
                            <div className="flex items-center gap-1.5">
                                <span className="w-2.5 h-2.5 rounded-full bg-[#FF5F56]" />
                                <span className="w-2.5 h-2.5 rounded-full bg-[#FFBD2E]" />
                                <span className="w-2.5 h-2.5 rounded-full bg-[#27C93F]" />
                            </div>
                            <span className="text-[11px] font-mono text-slate-600 dark:text-slate-300 truncate">
                                {matchingScreen.screenRoute}
                            </span>
                            <span className="text-[10px] font-mono font-bold text-[#6D28D9] dark:text-purple-300 uppercase">
                                {matchingScreen.badge}
                            </span>
                        </div>
                        <div className="p-3 sm:p-5">
                            <img
                                src={matchingScreen.screenImage}
                                srcSet={`${matchingScreen.screenImageSm} 760w, ${matchingScreen.screenImage} 1200w`}
                                sizes="(max-width: 1024px) 94vw, 1080px"
                                width="1200"
                                height="703"
                                loading="lazy"
                                decoding="async"
                                alt={matchingScreen.screenAlt}
                                className="w-full h-auto rounded-xl border border-black/8 dark:border-white/10 shadow-sm block"
                            />
                        </div>
                    </div>
                </section>
            )}

            {/* Special Interactive Team Simulator on /funcionalidades/time-de-agentes */}
            {slug === 'time-de-agentes' && <TeamAskSimulator />}

            {/* How It Works (3 Operational Steps) */}
            <section className="bg-[#F4F5F7] dark:bg-[#111118] py-14 px-5 border-t border-black/8 dark:border-white/10">
                <SmoothReveal className="max-w-6xl mx-auto space-y-8">
                    <div className="space-y-2">
                        <span className="text-[10px] font-mono uppercase tracking-widest text-[#7C3AED] font-bold">
                            • COMO FUNCIONA NA PRÁTICA
                        </span>
                        <h2 className="text-3xl font-bold tracking-tight">
                            Em 3 passos, rodando <span className="font-editorial italic text-[#7C3AED]">sem esforço.</span>
                        </h2>
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-3 gap-5">
                        {feature.steps.map((st) => (
                            <div
                                key={st.num}
                                className="rounded-2xl bg-white dark:bg-[#161620] border border-black/8 dark:border-white/10 p-6 space-y-3"
                            >
                                <span className="w-8 h-8 rounded-full bg-[#F3E8FF] dark:bg-[#7C3AED]/20 text-[#7C3AED] text-xs font-mono font-bold flex items-center justify-center">
                                    {st.num}
                                </span>
                                <h3 className="text-base font-bold">{st.title}</h3>
                                <p className="text-xs text-black/70 dark:text-slate-300 leading-relaxed">{st.desc}</p>
                            </div>
                        ))}
                    </div>
                </SmoothReveal>
            </section>

            {/* Semantic Comparison Table (e.g. Maya vs Chatbot de Botão, Cardápio Próprio vs iFood, etc.) */}
            <section className="max-w-6xl mx-auto px-5 py-14 space-y-8">
                <SmoothReveal className="space-y-6">
                    <h2 className="text-3xl font-bold tracking-tight">
                        {feature.comparisonLeftTitle} vs.{' '}
                        <span className="font-editorial italic text-[#7C3AED]">
                            {feature.comparisonRightTitle}
                        </span>
                    </h2>

                    <div className="bg-white dark:bg-[#14141B] rounded-2xl border border-black/8 dark:border-white/10 overflow-x-auto">
                        <table className="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr className="border-b border-black/8 dark:border-white/10 bg-[#F4F5F7] dark:bg-white/5 font-bold uppercase text-[11px]">
                                    <th className="px-5 py-3">Critério</th>
                                    <th className="px-5 py-3 text-[#7C3AED]">{feature.comparisonLeftTitle}</th>
                                    <th className="px-5 py-3">{feature.comparisonRightTitle}</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-black/8 dark:divide-white/10">
                                {feature.comparisonRows.map((row) => (
                                    <tr key={row.topic}>
                                        <td className="px-5 py-3.5 font-semibold">{row.topic}</td>
                                        <td className="px-5 py-3.5 font-semibold text-emerald-600">{row.us}</td>
                                        <td className="px-5 py-3.5 text-black/65 dark:text-slate-400">{row.them}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </SmoothReveal>

                {/* Related Feature Pages */}
                <div className="pt-4 space-y-4">
                    <p className="text-xs font-mono uppercase tracking-widest text-black/60 dark:text-slate-400 font-bold">
                        • EXPLORE OUTRAS FUNCIONALIDADES
                    </p>
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                        {feature.relatedSlugs.map((relSlug) => {
                            const rel = FEATURE_PAGES[relSlug];
                            if (!rel) return null;
                            return (
                                <Link
                                    key={rel.slug}
                                    href={`/funcionalidades/${rel.slug}`}
                                    className="rounded-2xl bg-[#F4F5F7] dark:bg-[#14141B] border border-black/8 dark:border-white/10 hover:border-[#7C3AED]/60 p-5 space-y-2 transition-colors group"
                                >
                                    <span className="text-[10px] font-mono text-[#7C3AED] font-bold uppercase">
                                        {rel.eyebrow}
                                    </span>
                                    <p className="text-sm font-bold group-hover:text-[#7C3AED] transition-colors">
                                        {rel.headline} {rel.headlineAccent}
                                    </p>
                                    <span className="text-xs font-semibold text-black/65 dark:text-slate-400 inline-block pt-1">
                                        Conhecer página →
                                    </span>
                                </Link>
                            );
                        })}
                    </div>
                </div>
            </section>
        </PublicLandingLayout>
    );
}

import { useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import { AnimatePresence, motion } from 'framer-motion';
import LandingIcon from '@/Components/Brand/LandingIcon';
import MascotAnimator from '@/Components/Brand/MascotAnimator';
import RetroCartoonLoader from '@/Components/Brand/RetroCartoonLoader';
import ScrollMascotRunner from '@/Components/Brand/ScrollMascotRunner';
import {
    AnimatedCounter,
    InfiniteTicker,
    SmoothReveal,
    StaggerGrid,
    StaggerItem,
} from '@/Components/Brand/FluidMotion';
import PublicLandingLayout from './components/PublicLandingLayout';
import HeroMediaStage from './components/HeroMediaStage';
import AgentStageShowcase from './components/AgentStageShowcase';
import {
    CORAL_TABS,
    FAQ_ITEMS,
    HERO_SLIDES,
    INTEGRATIONS,
    PARTNER_RESTAURANTS,
} from './landingData';

export default function LandingIndex({ metrics = {}, partnerRestaurants = null, storeName = 'Pedido Feito', seo = null }) {
    const [heroSlide, setHeroSlide] = useState(0);
    const [heroPaused, setHeroPaused] = useState(false);
    const [coralTab, setCoralTab] = useState(0);
    const [coralPaused, setCoralPaused] = useState(false);
    const [openFaq, setOpenFaq] = useState(0);
    const [activePartnerIdx, setActivePartnerIdx] = useState(0);
    const [replayLoader, setReplayLoader] = useState(false);
    const [trialOpen, setTrialOpen] = useState(false);

    useEffect(() => {
        if (heroPaused || typeof window === 'undefined' || !('IntersectionObserver' in window)) {
            return undefined;
        }
        const timer = setInterval(() => {
            setHeroSlide((prev) => (prev + 1) % HERO_SLIDES.length);
        }, 5200);
        return () => clearInterval(timer);
    }, [heroPaused]);

    useEffect(() => {
        if (coralPaused || typeof window === 'undefined' || !('IntersectionObserver' in window)) {
            return undefined;
        }
        const timer = setInterval(() => {
            setCoralTab((prev) => (prev + 1) % CORAL_TABS.length);
        }, 5800);
        return () => clearInterval(timer);
    }, [coralPaused]);

    const activeTab = CORAL_TABS[coralTab];
    const activeHero = HERO_SLIDES[heroSlide];
    const partnersList =
        Array.isArray(partnerRestaurants) && partnerRestaurants.length > 0
            ? partnerRestaurants
            : PARTNER_RESTAURANTS;
    const safePartnerIdx = activePartnerIdx % partnersList.length;
    const activePartner = partnersList[safePartnerIdx];

    return (
        <PublicLandingLayout
            activeNav="home"
            seo={seo}
            trialOpen={trialOpen}
            setTrialOpen={setTrialOpen}
        >
            {/* 0. 1930s Rubber Hose Cartoon Opening Loader (on-demand only for instant LCP) */}
            {replayLoader && (
                <RetroCartoonLoader
                    forceOpen={replayLoader}
                    onFinish={() => setReplayLoader(false)}
                />
            )}

            {/* 1. Hero Editorial Section */}
            <section id="top" className="max-w-6xl mx-auto px-5 pt-10 sm:pt-14 pb-10 text-center space-y-6">
                <div className="flex flex-wrap items-center justify-center gap-2">
                    <span className="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-[#F4F5F7] dark:bg-white/5 border border-black/8 dark:border-white/10 text-[11px] font-mono uppercase tracking-wider text-black/70 dark:text-slate-300">
                        <span className="w-1.5 h-1.5 rounded-full bg-[#7C3AED] animate-ping" />
                        PEDIDO FEITO • SISTEMA DE DELIVERY, SALÃO &amp; IA SEM COMISSÃO
                    </span>
                    <button
                        type="button"
                        onClick={() => setReplayLoader(true)}
                        className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-[#7C3AED]/10 hover:bg-[#7C3AED] text-[#7C3AED] hover:text-white border border-[#7C3AED]/30 text-[11px] font-mono font-bold uppercase tracking-wider transition-colors cursor-pointer"
                    >
                        <span>🎬 Abertura Anos 30</span>
                    </button>
                </div>

                <div className="flex flex-col lg:flex-row items-center justify-center gap-6 lg:gap-10">
                    <div className="space-y-5 max-w-3xl lg:text-left text-center">
                        <h1 className="text-4xl sm:text-5xl lg:text-[60px] font-bold tracking-[-0.035em] leading-[1.04]">
                            Pedido Feito: o delivery e salão{' '}
                            <span className="font-editorial italic text-[#7C3AED] font-medium">
                                evoluiu.
                            </span>{' '}
                            Agora é a sua vez.
                        </h1>

                        <p className="text-base sm:text-lg text-black/70 dark:text-slate-300 max-w-2xl lg:mx-0 mx-auto leading-relaxed">
                            Atendimento com IA no WhatsApp, cardápio digital próprio, PDV, mapa de salão, motoboys e blindagem financeira rodando juntos no {storeName}.
                        </p>

                        <div className="flex flex-wrap items-center lg:justify-start justify-center gap-3 pt-1">
                            <motion.button
                                type="button"
                                whileHover={{ scale: 1.04 }}
                                whileTap={{ scale: 0.97 }}
                                onClick={() => setTrialOpen(true)}
                                className="h-12 px-6 rounded-full bg-[#6D28D9] hover:bg-[#5B21B6] text-white text-sm font-semibold inline-flex items-center gap-2 transition-colors cursor-pointer shadow-lg shadow-purple-600/25"
                            >
                                Testar grátis por 15 dias →
                            </motion.button>
                            <Link
                                href="/funcionalidades/cardapio-digital"
                                className="h-12 px-6 rounded-full border border-black/15 dark:border-white/15 hover:border-[#7C3AED] hover:text-[#7C3AED] text-sm font-semibold inline-flex items-center justify-center transition-colors"
                            >
                                Conhecer o cardápio próprio
                            </Link>
                            <Link
                                href="/planos"
                                className="h-12 px-6 rounded-full border border-black/15 dark:border-white/15 hover:border-[#7C3AED] hover:text-[#7C3AED] text-sm font-semibold inline-flex items-center justify-center transition-colors"
                            >
                                Ver Plano Único
                            </Link>
                        </div>

                        <div className="flex flex-wrap items-center lg:justify-start justify-center gap-4 text-[11px] font-mono text-black/60 dark:text-slate-400">
                            <span>✓ 0% de comissão</span>
                            <span>✓ Blindagem de Caixa</span>
                            <span>✓ No ar em 15 minutos</span>
                        </div>
                    </div>

                    {/* Hero Animated Stage (ready for drop-in MP4 video + unboxed Mascot) */}
                    <div className="relative shrink-0 mx-auto lg:mx-0 p-2 sm:p-4">
                        <motion.div
                            animate={{ y: [0, -7, 0], rotate: [-2, 1.5, -2] }}
                            transition={{ repeat: Infinity, duration: 2.3, ease: 'easeInOut' }}
                            className="hidden sm:flex absolute -top-2 -left-6 z-20 px-3 py-1.5 rounded-2xl bg-[#111018] text-white border border-emerald-400/40 shadow-xl items-center gap-1.5 text-[10px] font-mono font-bold"
                        >
                            <span className="w-2 h-2 rounded-full bg-emerald-400 animate-ping" />
                            <span>⚡ PIX R$ 89,90 aprovado</span>
                        </motion.div>

                        <motion.div
                            animate={{ y: [0, 6, 0], rotate: [2, -1.5, 2] }}
                            transition={{ repeat: Infinity, duration: 2.6, ease: 'easeInOut', delay: 0.4 }}
                            className="absolute -bottom-2 -right-2 sm:-right-7 z-20 px-3 py-1.5 rounded-2xl bg-[#111018] text-white border border-purple-400/40 shadow-xl flex items-center gap-1.5 text-[10px] font-mono font-bold"
                        >
                            <span className="text-purple-300">💬 Maya IA:</span>
                            <span className="text-emerald-300">Pedido no KDS!</span>
                        </motion.div>

                        <div className="w-60 h-60 sm:w-68 sm:h-68 flex flex-col items-center justify-center relative overflow-visible">
                            <HeroMediaStage
                                videoSrc="/videos/landing-hero.mp4"
                                mascotVariant="hero"
                                className="w-44 h-44 sm:w-52 sm:h-52 relative z-10"
                            />
                            <span className="relative z-10 mt-1 px-3 py-0.5 rounded-full bg-[#111018]/90 border border-purple-400/30 text-[10px] font-mono font-bold uppercase tracking-widest text-purple-200 shadow-sm">
                                PEDIDO FEITO • 0% TAXA
                            </span>
                        </div>
                    </div>
                </div>

                {/* Interactive 7-Slide MacOS Browser Mockup Carousel (each slide links to its dedicated page) */}
                <div
                    onMouseEnter={() => setHeroPaused(true)}
                    onMouseLeave={() => setHeroPaused(false)}
                    className="mt-8 rounded-2xl border border-black/10 dark:border-white/10 bg-[#F4F5F7] dark:bg-[#14141B] shadow-2xl overflow-hidden text-left"
                >
                    <div className="px-4 py-2.5 border-b border-black/8 dark:border-white/10 bg-white dark:bg-[#18181F] flex items-center justify-between">
                        <div className="flex items-center gap-1.5">
                            <span className="w-2.5 h-2.5 rounded-full bg-[#FF5F56]" />
                            <span className="w-2.5 h-2.5 rounded-full bg-[#FFBD2E]" />
                            <span className="w-2.5 h-2.5 rounded-full bg-[#27C93F]" />
                        </div>
                        <span className="text-[11px] font-mono text-slate-600 dark:text-slate-300">
                            pedidofeito.tech/funcionalidades/{activeHero.featureSlug}
                        </span>
                        <div className="flex items-center gap-1">
                            <button
                                type="button"
                                aria-label="Slide anterior"
                                onClick={() => setHeroSlide((heroSlide - 1 + HERO_SLIDES.length) % HERO_SLIDES.length)}
                                className="w-7 h-7 rounded-full border border-black/10 dark:border-white/10 flex items-center justify-center text-xs cursor-pointer"
                            >
                                ‹
                            </button>
                            <button
                                type="button"
                                aria-label="Próximo slide"
                                onClick={() => setHeroSlide((heroSlide + 1) % HERO_SLIDES.length)}
                                className="w-7 h-7 rounded-full border border-black/10 dark:border-white/10 flex items-center justify-center text-xs cursor-pointer"
                            >
                                ›
                            </button>
                        </div>
                    </div>

                    <div className="p-6 sm:p-8 grid grid-cols-1 lg:grid-cols-[200px_1fr] gap-6 items-center">
                        <div className="space-y-1.5">
                            {HERO_SLIDES.map((s, idx) => {
                                const isActive = heroSlide === idx;
                                return (
                                    <button
                                        key={s.id}
                                        type="button"
                                        onClick={() => setHeroSlide(idx)}
                                        className={`relative w-full text-left px-3 py-2 rounded-lg text-xs font-semibold transition-colors cursor-pointer ${
                                            isActive
                                                ? 'text-[#7C3AED] dark:text-purple-200'
                                                : 'text-black/65 dark:text-slate-400 hover:bg-black/5 dark:hover:bg-white/5'
                                        }`}
                                    >
                                        {isActive && (
                                            <motion.span
                                                layoutId="hero-active-pill"
                                                transition={{ type: 'spring', stiffness: 420, damping: 32 }}
                                                className="absolute inset-0 rounded-lg bg-[#F3E8FF] dark:bg-[#7C3AED]/25 border border-[#7C3AED]/20 z-0"
                                            />
                                        )}
                                        <span className="relative z-10">{s.label}</span>
                                    </button>
                                );
                            })}
                        </div>
                        <div className="bg-white dark:bg-[#0D0D12] rounded-2xl border border-black/8 dark:border-white/10 p-6 min-h-[248px] overflow-hidden">
                            <AnimatePresence mode="wait">
                                <motion.div
                                    key={activeHero.id}
                                    initial={{ opacity: 0, x: 18 }}
                                    animate={{ opacity: 1, x: 0 }}
                                    exit={{ opacity: 0, x: -18 }}
                                    transition={{ duration: 0.26, ease: [0.22, 1, 0.36, 1] }}
                                    className="flex flex-col md:flex-row gap-6 items-center justify-between"
                                >
                                    <div className="flex-1 space-y-4 w-full min-w-0">
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="px-2.5 py-0.5 rounded-full bg-[#F3E8FF] text-[#7C3AED] text-[10px] font-mono font-bold uppercase">
                                                {activeHero.badge}
                                            </span>
                                            <Link
                                                href={`/funcionalidades/${activeHero.featureSlug}`}
                                                className="text-xs font-mono text-[#7C3AED] hover:underline font-bold"
                                            >
                                                Explicação completa →
                                            </Link>
                                        </div>
                                        <h2 className="text-xl font-bold">{activeHero.label}</h2>
                                        <p className="text-sm text-black/70 dark:text-slate-300">{activeHero.summary}</p>
                                        <div className="grid grid-cols-3 gap-3 pt-2">
                                            <div className="p-3 rounded-xl bg-[#F4F5F7] dark:bg-white/5">
                                                <p className="text-[10px] font-mono text-slate-600 dark:text-slate-300">ITENS ATIVOS</p>
                                                <p className="text-lg font-bold font-mono">{metrics.products_count ?? 0}</p>
                                            </div>
                                            <div className="p-3 rounded-xl bg-[#F4F5F7] dark:bg-white/5">
                                                <p className="text-[10px] font-mono text-slate-600 dark:text-slate-300">BAIRROS</p>
                                                <p className="text-lg font-bold font-mono">{metrics.neighborhoods_count ?? 0}</p>
                                            </div>
                                            <div className="p-3 rounded-xl bg-[#F4F5F7] dark:bg-white/5">
                                                <p className="text-[10px] font-mono text-slate-600 dark:text-slate-300">COMISSÃO</p>
                                                <p className="text-lg font-bold font-mono text-emerald-700 dark:text-emerald-400">0%</p>
                                            </div>
                                        </div>
                                    </div>
                                    <div className="w-40 h-40 sm:w-44 sm:h-44 flex items-center justify-center shrink-0 overflow-visible">
                                        <MascotAnimator variant={activeHero.mascotVariant || 'hero'} className="w-36 h-36 sm:w-40 sm:h-40" />
                                    </div>
                                </motion.div>
                            </AnimatePresence>
                        </div>
                    </div>
                </div>
            </section>

            {/* 2. Scroll-Linked 1930s Delivery Mascot Runner Track */}
            <ScrollMascotRunner onReplayIntro={() => setReplayLoader(true)} />

            {/* 3. Partner Restaurants Showcase */}
            <section id="parceiros" className="max-w-6xl mx-auto px-5 py-14 border-t border-black/8 dark:border-white/10 space-y-8">
                <div className="flex flex-col md:flex-row md:items-end justify-between gap-6">
                    <div className="max-w-2xl space-y-3">
                        <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#F4F5F7] dark:bg-white/5 border border-black/8 dark:border-white/10 text-[10px] font-mono uppercase tracking-widest text-black/70 dark:text-slate-300">
                            <span className="w-1.5 h-1.5 rounded-full bg-[#7C3AED]" />
                            QUEM JÁ VIVE ISSO
                        </span>
                        <h2 className="text-3xl sm:text-5xl font-bold tracking-tight leading-[1.08]">
                            Restaurantes que <span className="font-editorial italic text-[#7C3AED]">já automatizaram</span> a operação.
                        </h2>
                        <p className="text-sm sm:text-base text-black/70 dark:text-slate-300 leading-relaxed max-w-xl">
                            Da cantina de bairro às operações multi-canais: negócios reais que decidiram ser donos do próprio delivery.
                        </p>
                    </div>

                    <div className="flex items-center gap-2 self-start md:self-end shrink-0">
                        <Link
                            href="/parceiros"
                            className="h-10 px-4 rounded-full border border-black/15 dark:border-white/15 hover:border-[#7C3AED] hover:text-[#7C3AED] text-xs font-semibold inline-flex items-center transition-colors"
                        >
                            Ver parceiros →
                        </Link>
                        <button
                            type="button"
                            onClick={() => setActivePartnerIdx((safePartnerIdx - 1 + partnersList.length) % partnersList.length)}
                            disabled={partnersList.length <= 1}
                            aria-label="Parceiro anterior"
                            className="w-10 h-10 rounded-full border border-black/15 dark:border-white/15 bg-white dark:bg-[#14141B] hover:border-[#7C3AED] hover:text-[#7C3AED] disabled:opacity-40 flex items-center justify-center transition-colors cursor-pointer"
                        >
                            <LandingIcon name="arrow_back" className="w-[18px] h-[18px]" />
                        </button>
                        <button
                            type="button"
                            onClick={() => setActivePartnerIdx((safePartnerIdx + 1) % partnersList.length)}
                            disabled={partnersList.length <= 1}
                            aria-label="Próximo parceiro"
                            className="w-10 h-10 rounded-full border border-black/15 dark:border-white/15 bg-white dark:bg-[#14141B] hover:border-[#7C3AED] hover:text-[#7C3AED] disabled:opacity-40 flex items-center justify-center transition-colors cursor-pointer"
                        >
                            <LandingIcon name="arrow_forward" className="w-[18px] h-[18px]" />
                        </button>
                    </div>
                </div>

                {/* Partner Logo Carousel */}
                <div className="flex items-center justify-start sm:justify-center gap-6 overflow-x-auto no-scrollbar py-12 px-8 -my-6">
                    {partnersList.map((partner, idx) => {
                        const isActive = idx === safePartnerIdx;
                        const href = partner.menu_url || '/menu';
                        const hasLogo = Boolean(partner.logo_url);
                        return (
                            <div key={partner.slug || partner.id} className="relative shrink-0">
                                {isActive && (
                                    <div
                                        aria-hidden="true"
                                        className="pointer-events-none absolute -inset-7 rounded-full"
                                        style={{
                                            background:
                                                'radial-gradient(closest-side, rgba(124,58,237,0.36) 0%, rgba(124,58,237,0.12) 55%, rgba(124,58,237,0) 100%)',
                                        }}
                                    />
                                )}
                                <Link
                                    href={href}
                                    onMouseEnter={() => setActivePartnerIdx(idx)}
                                    onFocus={() => setActivePartnerIdx(idx)}
                                    aria-label={`Ver cardápio digital de ${partner.name}`}
                                    className={`group relative z-10 shrink-0 w-36 h-36 sm:w-44 sm:h-44 rounded-3xl overflow-hidden transition-all duration-300 flex flex-col items-center justify-center ${
                                        isActive
                                            ? 'scale-105 ring-2 ring-[#7C3AED]/85'
                                            : 'opacity-85 hover:opacity-100 hover:scale-105 border border-black/10 dark:border-white/15'
                                    }`}
                                    style={{
                                        backgroundColor: partner.tile_bg_color || '#111018',
                                        color: partner.tile_text_color || '#FFFFFF',
                                    }}
                                >
                                    {hasLogo ? (
                                        <img
                                            src={partner.logo_url}
                                            width="176"
                                            height="176"
                                            loading="lazy"
                                            decoding="async"
                                            alt={`Logomarca oficial ${partner.name}`}
                                            className="w-full h-full object-cover"
                                        />
                                    ) : (
                                        <div className="text-center px-3">
                                            <span className="text-3xl sm:text-4xl font-black tracking-tighter block">
                                                {partner.initials || partner.name?.slice(0, 2)}
                                            </span>
                                            <span className="text-[10px] font-mono uppercase tracking-widest opacity-80 block mt-1">
                                                {partner.segment}
                                            </span>
                                        </div>
                                    )}
                                    <div className="absolute bottom-2.5 inset-x-2.5 py-1 px-2.5 rounded-full bg-black/75 backdrop-blur-xs text-white text-[10px] font-semibold flex items-center justify-center gap-1 opacity-90 group-hover:opacity-100 transition-opacity">
                                        <span>Ver cardápio</span>
                                        <LandingIcon name="open_in_new" className="w-3 h-3" />
                                    </div>
                                </Link>
                            </div>
                        );
                    })}

                    <button
                        type="button"
                        onClick={() => setTrialOpen(true)}
                        className="shrink-0 w-36 h-36 sm:w-44 sm:h-44 rounded-3xl border-2 border-dashed border-black/15 dark:border-white/15 hover:border-[#7C3AED] flex flex-col items-center justify-center gap-2 text-center p-4 transition-colors cursor-pointer group"
                    >
                        <span className="w-9 h-9 rounded-full bg-[#F3E8FF] dark:bg-white/10 text-[#6D28D9] dark:text-purple-300 flex items-center justify-center group-hover:bg-[#7C3AED] group-hover:text-white transition-colors">
                            <LandingIcon name="add_business" className="w-[18px] h-[18px]" />
                        </span>
                        <span className="text-xs font-bold">Sua marca aqui</span>
                        <span className="text-[10px] text-slate-600 dark:text-slate-300">Testar grátis 15 dias</span>
                    </button>
                </div>

                {activePartner && (
                    <div className="rounded-3xl bg-[#F4F5F7] dark:bg-[#14141B] border border-black/8 dark:border-white/10 p-6 sm:p-8 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                        <div className="space-y-2.5 max-w-2xl">
                            <div className="flex flex-wrap items-center gap-2 text-[11px] font-mono">
                                <span className="px-2.5 py-0.5 rounded-full bg-[#F3E8FF] text-[#7C3AED] font-bold">
                                    • PARCEIRO OFICIAL
                                </span>
                                <span className="text-black/60 dark:text-slate-400">
                                    {activePartner.segment} · {activePartner.city}
                                </span>
                            </div>
                            <h3 className="text-xl sm:text-2xl font-bold">{activePartner.name}</h3>
                            <p className="text-sm text-black/75 dark:text-slate-300 leading-relaxed">
                                “{activePartner.testimonial_quote}”
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2.5 shrink-0">
                            <Link
                                href={activePartner.menu_url || '/menu'}
                                className="h-11 px-5 rounded-full bg-[#6D28D9] hover:bg-[#5B21B6] text-white text-xs font-semibold inline-flex items-center gap-1.5 transition-colors"
                            >
                                Ver cardápio ao vivo <LandingIcon name="open_in_new" className="w-4 h-4" />
                            </Link>
                            <Link
                                href="/parceiros"
                                className="h-11 px-5 rounded-full border border-black/15 dark:border-white/15 hover:border-[#7C3AED] text-xs font-semibold inline-flex items-center transition-colors"
                            >
                                Ver história do case →
                            </Link>
                        </div>
                    </div>
                )}
            </section>

            {/* 4. KPIs Section */}
            <section className="max-w-6xl mx-auto px-5 py-10 border-t border-black/8 dark:border-white/10">
                <StaggerGrid className="grid grid-cols-2 lg:grid-cols-4 gap-5 text-center">
                    {[
                        { to: 0, suffix: '%', label: 'de comissão por pedido no canal próprio', color: 'text-[#7C3AED]' },
                        { to: 11, suffix: ' agentes', label: 'de IA operando do WhatsApp ao caixa', color: '' },
                        { to: 100, suffix: '%', label: 'blindagem de caixa (Box Lock)', color: 'text-emerald-700 dark:text-emerald-400' },
                        { to: 15, suffix: ' min', label: 'para colocar seu cardápio no ar', color: '' },
                    ].map((kpi, idx) => (
                        <StaggerItem key={kpi.label}>
                            <motion.div
                                whileHover={{ y: -4, scale: 1.02 }}
                                animate={{ y: [0, -2.5, 0] }}
                                transition={{ y: { repeat: Infinity, duration: 2.3, delay: idx * 0.2, ease: 'easeInOut' } }}
                                className="p-4 rounded-2xl bg-[#F4F5F7]/70 dark:bg-white/[0.03] border border-black/5 dark:border-white/10 hover:border-[#7C3AED]/40 transition-all"
                            >
                                <p className={`text-3xl font-black ${kpi.color}`}>
                                    <AnimatedCounter to={kpi.to} suffix={kpi.suffix} duration={1.1} />
                                </p>
                                <p className="text-xs text-black/65 dark:text-slate-400 mt-1">{kpi.label}</p>
                            </motion.div>
                        </StaggerItem>
                    ))}
                </StaggerGrid>
            </section>

            {/* 5. Brendi-Style Interactive 3D Coverflow + 11 AI Agents Lineup Stage */}
            <AgentStageShowcase />

            {/* 6. Coral #7C3AED 8-Tab Showcase (Every tab points to its dedicated explanation page!) */}
            <section className="max-w-6xl mx-auto px-5 py-16 space-y-8">
                <SmoothReveal className="text-center space-y-2">
                    <h2 className="text-3xl sm:text-5xl font-bold tracking-tight">
                        Do primeiro oi <span className="font-editorial text-[#7C3AED]">no WhatsApp</span> ao cliente que{' '}
                        <span className="font-editorial text-[#7C3AED]">volta.</span>
                    </h2>
                </SmoothReveal>

                <div
                    onMouseEnter={() => setCoralPaused(true)}
                    onMouseLeave={() => setCoralPaused(false)}
                    className="rounded-[32px] bg-[#5B21B6] text-white p-6 sm:p-10 space-y-8 shadow-xl"
                >
                    <div className="flex items-center justify-between gap-4">
                        <button
                            type="button"
                            onClick={() => setCoralTab((coralTab - 1 + CORAL_TABS.length) % CORAL_TABS.length)}
                            className="w-9 h-9 rounded-full bg-black/25 hover:bg-black/40 flex items-center justify-center cursor-pointer"
                            aria-label="Anterior"
                        >
                            ‹
                        </button>
                        <div className="text-center space-y-2">
                            <span className="inline-block px-3 py-1 rounded-full bg-black/25 text-white text-[10px] font-mono uppercase tracking-wider">
                                • {activeTab.step}
                            </span>
                            <h3 className="text-2xl sm:text-4xl font-bold tracking-tight">
                                {activeTab.titleBefore}
                                <span className="font-editorial">{activeTab.titleItalic}</span>
                            </h3>
                            <p className="text-sm text-white/95 max-w-xl mx-auto">{activeTab.subtitle}</p>
                        </div>
                        <button
                            type="button"
                            onClick={() => setCoralTab((coralTab + 1) % CORAL_TABS.length)}
                            className="w-9 h-9 rounded-full bg-black/25 hover:bg-black/40 flex items-center justify-center cursor-pointer"
                            aria-label="Próxima"
                        >
                            ›
                        </button>
                    </div>

                    <AnimatePresence mode="wait">
                        <motion.div
                            key={activeTab.id}
                            initial={{ opacity: 0, y: 14 }}
                            animate={{ opacity: 1, y: 0 }}
                            exit={{ opacity: 0, y: -14 }}
                            transition={{ duration: 0.26, ease: [0.22, 1, 0.36, 1] }}
                            className="grid grid-cols-1 lg:grid-cols-2 gap-6 items-center"
                        >
                            <div className="bg-white text-black rounded-2xl p-6 shadow-lg flex flex-col sm:flex-row gap-5 items-center">
                                <div className="w-36 h-36 flex items-center justify-center shrink-0 overflow-visible">
                                    <MascotAnimator variant={activeTab.mascotVariant || 'hero'} className="w-32 h-32" />
                                </div>
                                <div className="space-y-3 flex-1 min-w-0">
                                    <p className="text-[11px] font-mono uppercase text-[#7C3AED] font-bold">{activeTab.step}</p>
                                    <p className="text-lg font-bold">
                                        {activeTab.titleBefore}
                                        {activeTab.titleItalic}
                                    </p>
                                    <p className="text-xs text-black/70 leading-relaxed">{activeTab.subtitle}</p>
                                    <div className="pt-1 flex flex-wrap gap-2">
                                        <Link
                                            href={`/funcionalidades/${activeTab.featureSlug}`}
                                            className="h-8 px-4 rounded-full bg-[#6D28D9] text-white text-xs font-semibold inline-flex items-center"
                                        >
                                            Ver como funciona →
                                        </Link>
                                        <Link
                                            href="/planos"
                                            className="h-8 px-3 rounded-full border border-black/15 text-xs font-semibold inline-flex items-center"
                                        >
                                            Ver Plano Único
                                        </Link>
                                    </div>
                                </div>
                            </div>

                            <div className="space-y-2.5">
                                {activeTab.cards.map((card, i) => (
                                    <motion.div
                                        key={card.title}
                                        initial={{ opacity: 0, x: 16 }}
                                        animate={{ opacity: 1, x: 0 }}
                                        transition={{ duration: 0.25, delay: i * 0.05 }}
                                        whileHover={{ x: 4, backgroundColor: 'rgba(0,0,0,0.32)' }}
                                        className="rounded-xl bg-black/20 border border-white/20 p-3.5 transition-colors"
                                    >
                                        <p className="text-sm font-bold text-white">{card.title}</p>
                                        <p className="text-xs text-white/95 mt-0.5">{card.desc}</p>
                                    </motion.div>
                                ))}
                            </div>
                        </motion.div>
                    </AnimatePresence>

                    <div className="flex flex-wrap items-center justify-center gap-2 pt-2">
                        {CORAL_TABS.map((tb, idx) => {
                            const isActive = coralTab === idx;
                            return (
                                <button
                                    key={tb.id}
                                    type="button"
                                    onClick={() => setCoralTab(idx)}
                                    className={`relative w-10 h-10 rounded-xl flex items-center justify-center border transition-colors cursor-pointer ${
                                        isActive
                                            ? 'text-[#5B21B6] border-white shadow-md'
                                            : 'bg-black/20 text-white border-white/25 hover:bg-black/35'
                                    }`}
                                    title={tb.step}
                                    aria-label={tb.step}
                                >
                                    {isActive && (
                                        <motion.span
                                            layoutId="coral-active-tab"
                                            transition={{ type: 'spring', stiffness: 420, damping: 32 }}
                                            className="absolute inset-0 rounded-[11px] bg-white z-0"
                                        />
                                    )}
                                    <LandingIcon name={tb.icon} className="w-[18px] h-[18px] relative z-10" />
                                </button>
                            );
                        })}
                    </div>
                </div>
            </section>

            {/* 7. Compact Integrations & Dedicated Pages Hub */}
            <section className="max-w-6xl mx-auto px-5 py-14 border-t border-black/8 dark:border-white/10 space-y-10">
                <SmoothReveal className="space-y-6">
                    <div className="flex flex-col md:flex-row md:items-end justify-between gap-4">
                        <div className="space-y-2 max-w-2xl">
                            <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#F4F5F7] dark:bg-white/5 text-[10px] font-mono uppercase">
                                • INTEGRAÇÕES
                            </span>
                            <h2 className="text-3xl sm:text-4xl font-bold">
                                Conecta com <span className="font-editorial text-[#7C3AED]">tudo</span> que você{' '}
                                <span className="font-editorial text-[#7C3AED]">já usa.</span>
                            </h2>
                            <p className="text-sm text-black/70 dark:text-slate-300">
                                Seu PDV, impressoras térmicas, PIX Mercado Pago, WhatsApp e anúncios conectados sem gambiarra.
                            </p>
                        </div>
                        <Link
                            href="/integracoes"
                            className="h-10 px-5 rounded-full border border-black/15 dark:border-white/15 hover:border-[#7C3AED] hover:text-[#7C3AED] text-xs font-semibold inline-flex items-center self-start md:self-end shrink-0 transition-colors"
                        >
                            Ver todas as integrações →
                        </Link>
                    </div>

                    <InfiniteTicker items={INTEGRATIONS} speedSeconds={24} />
                </SmoothReveal>

                {/* Concise Security & Dedicated Calculators Hub + Semantic List & Table for SEO/GEO */}
                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 items-stretch">
                    <div className="rounded-3xl bg-[#0B0B10] text-white p-7 space-y-5 flex flex-col justify-between border border-purple-500/25">
                        <div className="space-y-3">
                            <span className="inline-block px-3 py-1 rounded-full bg-white/10 text-[10px] font-mono uppercase text-purple-200">
                                • SEGURANÇA &amp; GESTÃO
                            </span>
                            <h2 className="text-2xl sm:text-3xl font-bold">
                                Seu cliente <span className="font-editorial italic text-[#A78BFA]">protegido.</span> Seu caixa blindado.
                            </h2>
                            <ul className="space-y-2 text-xs text-white/85">
                                <li>✓ Plano Único a partir de R$ 120/mês com teto de R$ 300/mês</li>
                                <li>✓ Cardápio digital, Salão QR Mesa, PDV, KDS e Despacho WhatsApp (Rota Google Maps)</li>
                                <li>✓ Identidade exclusiva Pedido Feito criada pela Pixirica Tecnologias</li>
                            </ul>
                        </div>
                        <div className="flex flex-wrap gap-2.5">
                            <Link
                                href="/planos"
                                className="h-10 px-5 rounded-full bg-[#7C3AED] hover:bg-[#6D28D9] text-white text-xs font-semibold inline-flex items-center transition-colors"
                            >
                                Simular meu Plano Único →
                            </Link>
                            <Link
                                href="/calcule-seu-cmv"
                                className="h-10 px-5 rounded-full bg-white/10 hover:bg-white/20 text-white text-xs font-semibold inline-flex items-center transition-colors"
                            >
                                Calcular meu CMV grátis
                            </Link>
                            <Link
                                href="/sobre-nos"
                                className="h-10 px-5 rounded-full bg-white/10 hover:bg-white/20 text-white text-xs font-semibold inline-flex items-center transition-colors"
                            >
                                Sobre nós &amp; Mascotes
                            </Link>
                        </div>
                    </div>

                    <div className="rounded-3xl bg-[#F4F5F7] dark:bg-[#14141B] border border-black/8 dark:border-white/10 p-6 overflow-x-auto flex flex-col justify-between">
                        <div className="space-y-1 pb-3">
                            <p className="text-[10px] font-mono uppercase text-[#7C3AED] font-bold">
                                • COMPARATIVO RÁPIDO
                            </p>
                            <h3 className="text-lg font-bold">Canal próprio vs. marketplaces</h3>
                        </div>
                        <table className="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr className="border-b border-black/10 dark:border-white/10 font-bold uppercase text-[10.5px]">
                                    <th className="py-2 pr-3">Recurso</th>
                                    <th className="py-2 pr-3 text-[#7C3AED]">Pedido Feito 2.0</th>
                                    <th className="py-2">Marketplaces</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-black/8 dark:divide-white/10">
                                <tr>
                                    <td className="py-2.5 pr-3 font-semibold">Comissão por venda</td>
                                    <td className="py-2.5 pr-3 font-bold text-emerald-700 dark:text-emerald-400">0% de comissão</td>
                                    <td className="py-2.5">12% a 27%</td>
                                </tr>
                                <tr>
                                    <td className="py-2.5 pr-3 font-semibold">IA no WhatsApp &amp; CRM</td>
                                    <td className="py-2.5 pr-3 font-bold text-emerald-700 dark:text-emerald-400">Incluso (11 IAs)</td>
                                    <td className="py-2.5">Não possui</td>
                                </tr>
                                <tr>
                                    <td className="py-2.5 pr-3 font-semibold">Caixa Box Lock &amp; Salão</td>
                                    <td className="py-2.5 pr-3 font-bold text-emerald-700 dark:text-emerald-400">Nativo</td>
                                    <td className="py-2.5">Não possui</td>
                                </tr>
                            </tbody>
                        </table>
                        <div className="pt-3 text-right">
                            <Link href="/planos#comparativo" className="text-xs font-semibold text-[#7C3AED] hover:underline">
                                Ver comparativo completo na página de Planos →
                            </Link>
                        </div>
                    </div>
                </div>
            </section>

            {/* 8. Two-Column FAQ Accordion */}
            <section className="bg-[#F4F5F7] dark:bg-[#14141B] py-16 px-5">
                <SmoothReveal className="max-w-5xl mx-auto space-y-6">
                    <div>
                        <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white dark:bg-white/5 text-[10px] font-mono uppercase">
                            • PERGUNTAS FREQUENTES
                        </span>
                        <h2 className="text-3xl sm:text-4xl font-bold mt-2">
                            Pergunta <span className="font-editorial text-[#7C3AED]">aberta.</span> Resposta{' '}
                            <span className="font-editorial text-[#7C3AED]">direta.</span>
                        </h2>
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-2 gap-x-8 divide-y divide-black/10 dark:divide-white/10 border-t border-b border-black/10 dark:border-white/10">
                        {FAQ_ITEMS.map((item, idx) => {
                            const isOpen = openFaq === idx;
                            return (
                                <div key={idx} className="py-4">
                                    <button
                                        type="button"
                                        onClick={() => setOpenFaq(isOpen ? -1 : idx)}
                                        className="w-full flex items-center justify-between gap-4 text-left font-bold text-sm cursor-pointer"
                                    >
                                        <span>{item.q}</span>
                                        <motion.span
                                            animate={{ rotate: isOpen ? 180 : 0 }}
                                            transition={{ duration: 0.2 }}
                                            className="w-6 h-6 rounded-full bg-[#7C3AED] text-white flex items-center justify-center text-xs shrink-0"
                                        >
                                            {isOpen ? '−' : '+'}
                                        </motion.span>
                                    </button>
                                    <AnimatePresence initial={false}>
                                        {isOpen && (
                                            <motion.div
                                                key="faq-answer"
                                                initial={{ opacity: 0, height: 0 }}
                                                animate={{ opacity: 1, height: 'auto' }}
                                                exit={{ opacity: 0, height: 0 }}
                                                transition={{ duration: 0.24, ease: [0.22, 1, 0.36, 1] }}
                                                className="overflow-hidden"
                                            >
                                                <p className="mt-2 text-xs text-black/70 dark:text-slate-300 leading-relaxed">
                                                    {item.a}
                                                </p>
                                            </motion.div>
                                        )}
                                    </AnimatePresence>
                                </div>
                            );
                        })}
                    </div>
                </SmoothReveal>
            </section>
        </PublicLandingLayout>
    );
}

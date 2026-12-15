import { useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import axios from 'axios';
import ThemeToggle from '@/Components/ThemeToggle';
import LandingIcon from '@/Components/Brand/LandingIcon';
import PedidoFeitoMark from '@/Components/Brand/PedidoFeitoBrand';
import { AmbientParallaxOrbs } from '@/Components/Brand/FluidMotion';
import { trackEvent, trackGoogleAdsQuote, trackGoogleAdsSubscription } from '@/utils/analytics';
import { MEGA_MENU_COLUMNS } from '../landingData';

const NAV_LINKS = [
    { href: '/', label: 'Início', key: 'home' },
    { href: '/integracoes', label: 'Integrações', key: 'integrations' },
    { href: '/parceiros', label: 'Parceiros', key: 'partners' },
    { href: '/planos', label: 'Planos', key: 'plans' },
    { href: '/sobre-nos', label: 'Sobre nós', key: 'about' },
    { href: '/calcule-seu-cmv', label: 'Calcule seu CMV', key: 'cmv' },
];

export default function PublicLandingLayout({
    children,
    activeNav = 'home',
    seo = null,
    trialOpen = false,
    setTrialOpen = null,
    trialTier = null,
}) {
    const [megaMenuOpen, setMegaMenuOpen] = useState(false);
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
    const [internalTrialOpen, setInternalTrialOpen] = useState(false);
    const [trialSent, setTrialSent] = useState(false);
    const [trialResult, setTrialResult] = useState(null);
    const [trialError, setTrialError] = useState('');
    const [trialSubmitting, setTrialSubmitting] = useState(false);
    const [trialForm, setTrialForm] = useState({
        name: '',
        whatsapp: '',
        company_name: '',
        email: '',
        password: '',
        has_computer: 'yes',
        referral_source: 'Google',
        revenue_tier: 'R$ 5 - 15 mil',
        referral_code: '',
    });

    useEffect(() => {
        if (typeof window === 'undefined') return;
        const params = new URLSearchParams(window.location.search);
        const refCode = params.get('ref');
        const shouldOpenTrial = params.get('trial') === '1';
        if (refCode) {
            setTrialForm((prev) => ({
                ...prev,
                referral_code: refCode.toUpperCase(),
                referral_source: `Indicação ${refCode.toUpperCase()}`,
            }));
        }
        if (shouldOpenTrial) {
            if (setTrialOpen) setTrialOpen(true);
            else setInternalTrialOpen(true);
        }
    }, []);

    const isTrialVisible = setTrialOpen ? trialOpen : internalTrialOpen;
    const toggleTrial = (open, tierOverride = null) => {
        setTrialSent(false);
        setTrialResult(null);
        setTrialError('');
        if (tierOverride) {
            setTrialForm((prev) => ({ ...prev, revenue_tier: tierOverride }));
        }
        if (setTrialOpen) {
            setTrialOpen(open);
        } else {
            setInternalTrialOpen(open);
        }
    };

    useEffect(() => {
        if (isTrialVisible) {
            trackGoogleAdsQuote();
        }
    }, [isTrialVisible]);

    useEffect(() => {
        if (trialTier) {
            setTrialForm((prev) => ({ ...prev, revenue_tier: trialTier }));
        }
    }, [trialTier]);

    useEffect(() => {
        if (!seo || typeof document === 'undefined') return;
        if (seo.title) document.title = seo.title;
        if (seo.description) {
            const metaDesc = document.querySelector('meta[name="description"]');
            if (metaDesc) metaDesc.setAttribute('content', seo.description);
        }
        if (seo.keywords) {
            const metaKeywords = document.querySelector('meta[name="keywords"]');
            if (metaKeywords) metaKeywords.setAttribute('content', seo.keywords);
        }
    }, [seo]);

    const handleTrialSubmit = async (e) => {
        e.preventDefault();
        setTrialError('');
        setTrialSubmitting(true);
        try {
            const { data } = await axios.post('/landing/trial', trialForm);
            trackEvent('generate_lead', {
                currency: 'BRL',
                value: 120,
                revenue_tier: trialForm.revenue_tier,
                referral_source: trialForm.referral_source,
            });
            trackGoogleAdsSubscription({
                email: trialForm.email,
                phone: trialForm.whatsapp,
                value: 120,
                currency: 'BRL',
            });
            setTrialResult(data);
            setTrialSent(true);
        } catch (err) {
            const errorsObj = err?.response?.data?.errors;
            const firstErr = errorsObj
                ? Object.values(errorsObj).flat()[0]
                : (err?.response?.data?.message || 'Não foi possível criar seu ambiente agora. Tente novamente.');
            setTrialError(String(firstErr));
        } finally {
            setTrialSubmitting(false);
        }
    };

    return (
        <div className="relative min-h-screen bg-white text-black dark:bg-[#0D0D12] dark:text-slate-100 transition-colors overflow-x-hidden flex flex-col">
            <AmbientParallaxOrbs />

            {/* 1. Floating Pill Navbar (Brendi Multi-Page Architecture) */}
            <header className="sticky top-4 z-40 px-4">
                <div className="max-w-7xl mx-auto rounded-full bg-white/95 dark:bg-[#14141B]/95 backdrop-blur-md border border-black/10 dark:border-white/10 shadow-[0_8px_30px_rgba(0,0,0,0.06)] px-4 xl:px-5 h-14 flex items-center justify-between gap-3 relative">
                    <Link
                        href="/"
                        className="flex items-center gap-2 shrink-0 whitespace-nowrap"
                        aria-label="Página inicial PEDIDO-FEITO"
                    >
                        <PedidoFeitoMark size="sm" />
                    </Link>

                    <nav className="hidden lg:flex items-center gap-3.5 xl:gap-5 text-[12.5px] xl:text-[13px] font-medium text-black/75 dark:text-slate-300">
                        <Link
                            href="/"
                            className={`whitespace-nowrap shrink-0 transition-colors ${
                                activeNav === 'home'
                                    ? 'text-[#7C3AED] font-semibold'
                                    : 'hover:text-[#7C3AED]'
                            }`}
                        >
                            Início
                        </Link>

                        <button
                            type="button"
                            onClick={() => setMegaMenuOpen((prev) => !prev)}
                            aria-expanded={megaMenuOpen}
                            className={`whitespace-nowrap shrink-0 inline-flex items-center gap-1 transition-colors cursor-pointer ${
                                activeNav === 'features' || megaMenuOpen
                                    ? 'text-[#7C3AED] font-semibold'
                                    : 'hover:text-[#7C3AED]'
                            }`}
                        >
                            <span>Funcionalidades</span>
                            <LandingIcon
                                name={megaMenuOpen ? 'expand_less' : 'expand_more'}
                                className="w-4 h-4"
                            />
                        </button>

                        {NAV_LINKS.slice(1).map((item) => (
                            <Link
                                key={item.href}
                                href={item.href}
                                className={`whitespace-nowrap shrink-0 transition-colors ${
                                    activeNav === item.key
                                        ? 'text-[#7C3AED] font-semibold'
                                        : 'hover:text-[#7C3AED]'
                                }`}
                            >
                                {item.label}
                            </Link>
                        ))}
                    </nav>

                    <div className="flex items-center gap-2 shrink-0">
                        <ThemeToggle />
                        <Link
                            href="/login"
                            className="hidden sm:inline-flex h-9 px-3.5 rounded-full border border-black/15 dark:border-white/15 text-xs font-semibold items-center justify-center whitespace-nowrap hover:bg-black/5 dark:hover:bg-white/5 transition-colors"
                        >
                            Entrar
                        </Link>
                        <button
                            type="button"
                            onClick={() => toggleTrial(true)}
                            className="h-9 px-3.5 xl:px-4 rounded-full bg-[#6D28D9] hover:bg-[#5B21B6] text-white text-xs font-semibold inline-flex items-center gap-1 whitespace-nowrap transition-colors cursor-pointer"
                        >
                            Testar grátis →
                        </button>
                        <button
                            type="button"
                            onClick={() => setMobileMenuOpen((prev) => !prev)}
                            aria-label="Abrir menu de páginas"
                            className="lg:hidden w-9 h-9 rounded-full border border-black/10 dark:border-white/10 flex items-center justify-center cursor-pointer"
                        >
                            <LandingIcon
                                name={mobileMenuOpen ? 'close' : 'menu'}
                                className="w-[18px] h-[18px]"
                            />
                        </button>
                    </div>

                    {/* Mega-menu 3 colunas — todas as rotas públicas em /funcionalidades/{slug} */}
                    {megaMenuOpen && (
                        <div className="absolute left-0 right-0 top-16 rounded-3xl bg-white dark:bg-[#14141B] border border-black/10 dark:border-white/10 shadow-2xl p-6 z-50 animate-scale-in">
                                <div className="text-center mb-5 space-y-1.5">
                                    <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#F4F5F7] dark:bg-white/5 text-[10px] font-mono uppercase tracking-widest text-[#7C3AED]">
                                        • FUNCIONALIDADES
                                    </span>
                                    <p className="text-xl sm:text-2xl font-bold">
                                        Tudo pro seu delivery{' '}
                                        <span className="font-editorial italic text-[#7C3AED]">
                                            andar sozinho.
                                        </span>
                                    </p>
                                    <p className="text-xs text-black/60 dark:text-slate-400">
                                        Do primeiro pedido ao cliente que volta toda semana.
                                    </p>
                                </div>

                                <div className="grid grid-cols-1 md:grid-cols-3 gap-5 text-xs">
                                    {MEGA_MENU_COLUMNS.map((col) => (
                                        <div key={col.title} className="space-y-2">
                                            <div className="flex items-center gap-2 px-2 pb-1">
                                                <span className="w-7 h-7 rounded-xl bg-[#F3E8FF] dark:bg-[#7C3AED]/20 text-[#6D28D9] dark:text-purple-300 flex items-center justify-center shrink-0">
                                                    <LandingIcon name={col.icon} className="w-4 h-4" />
                                                </span>
                                                <p className="font-bold text-sm">{col.title}</p>
                                            </div>
                                            {col.items.map((item) => (
                                                <Link
                                                    key={item.slug}
                                                    href={`/funcionalidades/${item.slug}`}
                                                    onClick={() => setMegaMenuOpen(false)}
                                                    className="flex items-start gap-2.5 p-2 rounded-xl hover:bg-[#F4F5F7] dark:hover:bg-white/5 transition-colors group"
                                                >
                                                    <span className="w-7 h-7 rounded-lg bg-[#F4F5F7] dark:bg-white/5 group-hover:bg-[#7C3AED] group-hover:text-white text-slate-600 dark:text-slate-300 flex items-center justify-center shrink-0 transition-colors mt-0.5">
                                                        <LandingIcon name={item.icon} className="w-[15px] h-[15px]" />
                                                    </span>
                                                    <span className="min-w-0">
                                                        <span className="font-semibold block group-hover:text-[#7C3AED] transition-colors">
                                                            {item.title}
                                                        </span>
                                                        <span className="text-black/60 dark:text-slate-400 block leading-snug">
                                                            {item.subtitle}
                                                        </span>
                                                    </span>
                                                </Link>
                                            ))}
                                        </div>
                                    ))}
                                </div>

                                <div className="mt-5 pt-4 border-t border-black/8 dark:border-white/10 flex flex-wrap items-center justify-between gap-3">
                                    <Link
                                        href="/funcionalidades/time-de-agentes"
                                        onClick={() => setMegaMenuOpen(false)}
                                        className="text-xs font-semibold text-[#7C3AED] hover:underline"
                                    >
                                        Explorar todos os 11 agentes de IA →
                                    </Link>
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setMegaMenuOpen(false);
                                            toggleTrial(true);
                                        }}
                                        className="h-9 px-4 rounded-full bg-[#F4F5F7] dark:bg-white/10 font-mono text-[11px] font-bold uppercase tracking-wider hover:bg-[#7C3AED] hover:text-white transition-colors cursor-pointer"
                                    >
                                        Testar grátis por 15 dias →
                                    </button>
                                </div>
                        </div>
                    )}

                    {/* Mobile Navigation Drawer */}
                    {mobileMenuOpen && (
                        <div className="lg:hidden absolute left-0 right-0 top-16 rounded-3xl bg-white dark:bg-[#14141B] border border-black/10 dark:border-white/10 shadow-2xl p-5 z-50 space-y-4 text-xs">
                            <div className="grid grid-cols-2 gap-2">
                                {NAV_LINKS.map((item) => (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        onClick={() => setMobileMenuOpen(false)}
                                        className="px-3 py-2 rounded-xl bg-[#F4F5F7] dark:bg-white/5 font-semibold"
                                    >
                                        {item.label}
                                    </Link>
                                ))}
                            </div>
                            <div className="space-y-1.5 pt-2 border-t border-black/8 dark:border-white/10">
                                <p className="text-[10px] font-mono uppercase text-[#7C3AED] font-bold">
                                    Funcionalidades
                                </p>
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                                    {MEGA_MENU_COLUMNS.flatMap((c) => c.items).map((item) => (
                                        <Link
                                            key={item.slug}
                                            href={`/funcionalidades/${item.slug}`}
                                            onClick={() => setMobileMenuOpen(false)}
                                            className="px-3 py-1.5 rounded-lg hover:bg-[#F4F5F7] dark:hover:bg-white/5 font-medium"
                                        >
                                            {item.title}
                                        </Link>
                                    ))}
                                </div>
                            </div>
                        </div>
                    )}
                </div>
            </header>

            <main className="flex-1 relative">{children}</main>

            {/* Purple Final CTA Banner */}
            <section className="max-w-6xl w-full mx-auto px-5 py-10 relative z-10">
                <div className="rounded-[32px] bg-gradient-to-br from-[#5B21B6] via-[#6D28D9] to-[#4C1D95] text-white p-8 sm:p-12 shadow-2xl grid grid-cols-1 lg:grid-cols-[1.2fr_0.8fr] gap-8 items-center">
                    <div className="space-y-4">
                        <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-black/25 text-white text-[10px] font-mono uppercase tracking-wider">
                            • COMECE HOJE
                        </span>
                        <h2 className="text-3xl sm:text-4xl font-bold tracking-tight leading-tight">
                            A próxima fase do seu delivery{' '}
                            <span className="font-editorial italic text-purple-100">
                                começa agora.
                            </span>
                        </h2>
                        <p className="text-sm text-white/95 max-w-xl leading-relaxed">
                            15 dias grátis com todos os recursos, 11 agentes de IA e 0% de comissão por pedido no seu canal próprio.
                        </p>
                        <div className="flex flex-wrap gap-3 pt-1">
                            <button
                                type="button"
                                onClick={() => toggleTrial(true)}
                                className="h-11 px-6 rounded-full bg-white text-[#6D28D9] hover:bg-purple-50 text-xs sm:text-sm font-bold inline-flex items-center gap-1.5 transition-colors cursor-pointer shadow-lg"
                            >
                                Testar grátis por 15 dias →
                            </button>
                            <Link
                                href="/planos"
                                className="h-11 px-6 rounded-full bg-white/15 hover:bg-white/25 border border-white/25 text-white text-xs sm:text-sm font-semibold inline-flex items-center justify-center transition-colors"
                            >
                                Ver Plano Único
                            </Link>
                        </div>
                    </div>

                    <ul className="rounded-2xl bg-black/20 border border-white/15 p-5 space-y-2.5 text-xs">
                        <li>✓ 0% de comissão sobre pedidos no canal próprio</li>
                        <li>✓ Atendimento 24h no WhatsApp com Maya IA</li>
                        <li>✓ Cardápio digital, Salão, QR Mesa, PDV e KDS</li>
                        <li>✓ Blindagem de Caixa (Box Lock) + Calculadora CMV</li>
                        <li>✓ Sem cartão e sem multa de cancelamento</li>
                    </ul>
                </div>
            </section>

            {/* Pure Black Footer */}
            <footer className="bg-black text-white py-14 px-5 relative z-10">
                <div className="max-w-6xl mx-auto space-y-10">
                    <div className="grid grid-cols-1 md:grid-cols-5 gap-8 text-xs">
                        <div className="md:col-span-2 space-y-3">
                            <PedidoFeitoMark size="md" lightWordmark />
                            <p className="text-lg font-bold">
                                Delivery{' '}
                                <span className="font-editorial italic text-[#A78BFA]">
                                    que é seu.
                                </span>{' '}
                                Sonho também.
                            </p>
                            <p className="text-white/75 pt-1">
                                Desenvolvido com excelência por{' '}
                                <strong className="text-white">Pixirica Tecnologias</strong>
                            </p>
                        </div>

                        <div className="space-y-2">
                            <p className="font-mono text-[10px] text-[#A78BFA] uppercase">
                                • PÁGINAS
                            </p>
                            <Link href="/" className="block text-white/75 hover:text-white">
                                Início
                            </Link>
                            <Link href="/planos" className="block text-white/75 hover:text-white">
                                Plano Único
                            </Link>
                            <Link href="/integracoes" className="block text-white/75 hover:text-white">
                                Integrações
                            </Link>
                            <Link href="/sobre-nos" className="block text-white/75 hover:text-white">
                                Sobre nós
                            </Link>
                            <Link href="/parceiros" className="block text-white/75 hover:text-white">
                                Parceiros Oficiais
                            </Link>
                        </div>

                        <div className="space-y-2">
                            <p className="font-mono text-[10px] text-[#A78BFA] uppercase">
                                • FUNCIONALIDADES
                            </p>
                            <Link
                                href="/funcionalidades/time-de-agentes"
                                className="block text-white/75 hover:text-white"
                            >
                                Time de 11 Agentes IA
                            </Link>
                            <Link
                                href="/funcionalidades/atendimento-whatsapp"
                                className="block text-white/75 hover:text-white"
                            >
                                Atendimento WhatsApp 24h
                            </Link>
                            <Link
                                href="/funcionalidades/cardapio-digital"
                                className="block text-white/75 hover:text-white"
                            >
                                Cardápio Digital Próprio
                            </Link>
                            <Link
                                href="/funcionalidades/gestor-pedidos"
                                className="block text-white/75 hover:text-white"
                            >
                                Gestor Kanban &amp; KDS
                            </Link>
                            <Link
                                href="/calcule-seu-cmv"
                                className="block text-white/75 hover:text-white"
                            >
                                Calculadora de CMV Grátis
                            </Link>
                        </div>

                        <div className="space-y-2">
                            <p className="font-mono text-[10px] text-[#A78BFA] uppercase">
                                • CONTATO &amp; ACESSO
                            </p>
                            <p className="text-white/75">Torres, Rio Grande do Sul - BR</p>
                            <a
                                href="tel:+5551997004458"
                                onClick={() => trackGoogleAdsQuote()}
                                className="block text-white/75 hover:text-white"
                            >
                                +55 (51) 99700-4458
                            </a>
                            <a href="https://share.google/lkUcH95lusGhLCYgf" target="_blank" rel="noopener noreferrer" className="block text-white/75 hover:text-white">Perfil no Google</a>
                            <Link href="/menu" className="block text-purple-300 hover:text-white pt-1">
                                Cardápio Demonstração
                            </Link>
                            <Link href="/login" className="block text-white/75 hover:text-white">
                                Entrar no painel
                            </Link>
                        </div>
                    </div>

                    <div className="pt-6 border-t border-white/10 flex flex-wrap items-center justify-between gap-3 text-[11px] font-mono text-white/75">
                        <div className="space-y-1">
                            <span className="block">
                                © 2026 PEDIDO FEITO 2.0 • PIXIRICA TECNOLOGIAS. TODOS OS DIREITOS RESERVADOS.
                            </span>
                            <span className="block text-[10px] text-white/65">
                                Razão Social: 52.421.758 JOAO GABRIEL STAMM DA SILVA • CNPJ: 52.421.758/0001-05 • Rua Edmundo Ferreira Porto, 2001, Itapeva, Torres - RS, CEP 95560-000
                            </span>
                        </div>
                        <div className="flex flex-wrap items-center gap-4">
                            <Link href="/politica-de-privacidade" className="text-white/75 hover:text-white underline-offset-2 hover:underline">
                                Privacidade
                            </Link>
                            <Link href="/termos-de-uso" className="text-white/75 hover:text-white underline-offset-2 hover:underline">
                                Termos de Uso
                            </Link>
                            <Link href="/exclusao-de-dados" className="text-white/75 hover:text-white underline-offset-2 hover:underline">
                                Exclusão de Dados
                            </Link>
                            <span>DESENVOLVIDO POR PIXIRICA TECNOLOGIAS</span>
                        </div>
                    </div>
                </div>
            </footer>

            {/* 15-Day Free Trial Modal */}
            {isTrialVisible && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs"
                    onClick={() => toggleTrial(false)}
                >
                    <div
                        className="bg-white dark:bg-[#14141B] text-black dark:text-white w-full max-w-lg rounded-3xl border border-black/10 dark:border-white/10 shadow-2xl p-6 max-h-[90vh] overflow-y-auto space-y-4"
                        onClick={(e) => e.stopPropagation()}
                    >
                        <div className="flex items-center justify-between">
                            <span className="px-3 py-1 rounded-full bg-[#F4F5F7] dark:bg-white/5 text-[10px] font-mono uppercase">
                                • TESTE GRÁTIS
                            </span>
                            <button
                                type="button"
                                onClick={() => toggleTrial(false)}
                                className="w-8 h-8 rounded-full bg-black/5 dark:bg-white/10 flex items-center justify-center cursor-pointer"
                            >
                                ✕
                            </button>
                        </div>

                        {trialSent ? (
                            <div className="py-6 text-center space-y-3.5">
                                <LandingIcon name="check_circle" className="w-10 h-10 text-emerald-500 mx-auto" />
                                <h3 className="text-xl font-bold">Cadastro recebido!</h3>
                                <p className="text-xs text-black/70 dark:text-slate-300">
                                    Seu ambiente <strong>{trialResult?.tenant?.restaurant_name || trialForm.company_name}</strong> foi provisionado com 15 dias grátis
                                    {trialResult?.tenant?.trial_ends_human ? ` (até ${trialResult.tenant.trial_ends_human})` : ''} e seu acesso já está autenticado!
                                </p>
                                {trialResult?.tenant?.menu_url && (
                                    <div className="rounded-xl bg-[#F4F5F7] dark:bg-white/5 border border-black/10 dark:border-white/10 p-3 text-[11px] space-y-1">
                                        <p className="text-black/60 dark:text-slate-400">Seu cardápio digital próprio já está no ar:</p>
                                        <a
                                            href={trialResult.tenant.menu_url}
                                            className="font-mono font-bold text-[#7C3AED] hover:underline break-all"
                                        >
                                            {typeof window !== 'undefined' ? `${window.location.origin}${trialResult.tenant.menu_url}` : trialResult.tenant.menu_url}
                                        </a>
                                    </div>
                                )}
                                <div className="flex flex-wrap items-center justify-center gap-2 pt-1">
                                    <a
                                        href={trialResult?.redirect_url || '/dashboard'}
                                        className="inline-flex h-10 px-5 rounded-full bg-[#6D28D9] hover:bg-[#5B21B6] text-white text-xs font-semibold items-center transition-colors"
                                    >
                                        Ir para o Painel →
                                    </a>
                                    {trialResult?.tenant?.menu_url && (
                                        <a
                                            href={trialResult.tenant.menu_url}
                                            className="inline-flex h-10 px-4 rounded-full border border-black/15 dark:border-white/15 text-xs font-semibold items-center hover:border-[#7C3AED]"
                                        >
                                            Ver Cardápio
                                        </a>
                                    )}
                                </div>
                            </div>
                        ) : (
                            <form onSubmit={handleTrialSubmit} className="space-y-3 text-xs">
                                <div className="text-center">
                                    <h3 className="text-2xl font-bold">
                                        Cadastre-se e teste{' '}
                                        <span className="font-editorial text-[#7C3AED]">grátis</span>{' '}
                                        por 15 dias
                                    </h3>
                                    <p className="text-black/60 dark:text-slate-400 mt-1">
                                        Sem cartão. Sem contrato. Sem multa.
                                    </p>
                                    {trialForm.referral_code && (
                                        <span className="inline-flex items-center gap-1 mt-2 px-3 py-1 rounded-full bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 text-[11px] font-bold">
                                            🎁 Indicação {trialForm.referral_code}: 15 dias grátis + 20% OFF
                                        </span>
                                    )}
                                </div>
                                {trialError && (
                                    <div role="alert" className="rounded-xl bg-red-500/10 border border-red-500/30 text-red-600 dark:text-red-400 px-3 py-2 text-[11px] font-medium">
                                        {trialError}
                                    </div>
                                )}
                                <div>
                                    <label className="block font-semibold mb-1">Seu nome</label>
                                    <input
                                        type="text"
                                        required
                                        value={trialForm.name}
                                        onChange={(e) =>
                                            setTrialForm({ ...trialForm, name: e.target.value })
                                        }
                                        placeholder="Nome completo"
                                        className="w-full h-9 px-3 rounded-lg border border-black/15 dark:border-white/15 bg-[#F4F5F7] dark:bg-white/5"
                                    />
                                </div>
                                <div>
                                    <label className="block font-semibold mb-1">WhatsApp</label>
                                    <input
                                        type="text"
                                        required
                                        value={trialForm.whatsapp}
                                        onChange={(e) =>
                                            setTrialForm({ ...trialForm, whatsapp: e.target.value })
                                        }
                                        placeholder="(51) 99999-9999"
                                        className="w-full h-9 px-3 rounded-lg border border-black/15 dark:border-white/15 bg-[#F4F5F7] dark:bg-white/5"
                                    />
                                </div>
                                <div>
                                    <label className="block font-semibold mb-1">
                                        Nome da empresa
                                    </label>
                                    <input
                                        type="text"
                                        required
                                        value={trialForm.company_name}
                                        onChange={(e) =>
                                            setTrialForm({
                                                ...trialForm,
                                                company_name: e.target.value,
                                            })
                                        }
                                        placeholder="Ex.: Meu Restaurante ou Pizzaria"
                                        className="w-full h-9 px-3 rounded-lg border border-black/15 dark:border-white/15 bg-[#F4F5F7] dark:bg-white/5"
                                    />
                                </div>
                                <div>
                                    <label className="block font-semibold mb-1">Email</label>
                                    <input
                                        type="email"
                                        required
                                        autoComplete="email"
                                        value={trialForm.email}
                                        onChange={(e) =>
                                            setTrialForm({ ...trialForm, email: e.target.value })
                                        }
                                        placeholder="seu@email.com"
                                        className="w-full h-9 px-3 rounded-lg border border-black/15 dark:border-white/15 bg-[#F4F5F7] dark:bg-white/5"
                                    />
                                </div>
                                <div>
                                    <label className="block font-semibold mb-1">Senha de acesso ao painel</label>
                                    <input
                                        type="password"
                                        required
                                        minLength={8}
                                        autoComplete="new-password"
                                        value={trialForm.password}
                                        onChange={(e) =>
                                            setTrialForm({ ...trialForm, password: e.target.value })
                                        }
                                        placeholder="Crie uma senha (mín. 8 caracteres)"
                                        className="w-full h-9 px-3 rounded-lg border border-black/15 dark:border-white/15 bg-[#F4F5F7] dark:bg-white/5"
                                    />
                                </div>
                                <button
                                    type="submit"
                                    disabled={trialSubmitting}
                                    className="w-full h-10 rounded-full bg-[#6D28D9] hover:bg-[#5B21B6] disabled:opacity-60 text-white font-semibold cursor-pointer"
                                >
                                    {trialSubmitting ? 'Criando seu restaurante...' : 'Começar teste gratuito →'}
                                </button>
                            </form>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}

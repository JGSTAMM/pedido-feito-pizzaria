import { useState } from 'react';
import { Head, Link } from '@inertiajs/react';
import ThemeToggle from '@/Components/ThemeToggle';
import PedidoFeitoMark from '@/Components/Brand/PedidoFeitoBrand';
import MascotAnimator from '@/Components/Brand/MascotAnimator';
import AgentAvatar from '@/Components/Brand/AgentAvatar';

export default function AuthSplitShell({
    headTitle,
    headDescription,
    storeName = 'Pedido Feito',
    supportWhatsapp = '5551997004458',
    partnerTestimonial = null,
    children,
}) {
    const [showSupportModal, setShowSupportModal] = useState(false);

    const testimonial = partnerTestimonial || {
        author: 'Sr. & Sra. Lucchese Pizzaria',
        location: 'Torres - RS · Pizzaria Artesanal',
        quote: 'Operação completa rodando no Pedido Feito: cardápio digital próprio sem comissão, montador de pizzas, mapa de salão, PDV, KDS na cozinha e gestão financeira blindada.',
    };

    const supportMessage = encodeURIComponent(
        `Olá! Preciso de ajuda para acessar minha conta no painel ${storeName} (Pedido Feito).`
    );
    const supportWhatsappUrl = `https://wa.me/${String(supportWhatsapp).replace(/\D/g, '') || '5551997004458'}?text=${supportMessage}`;

    return (
        <div className="min-h-screen bg-white text-slate-900 dark:bg-[#0D0D12] dark:text-slate-100 grid grid-cols-1 lg:grid-cols-2 transition-colors">
            <Head>
                <title>{headTitle}</title>
                <meta name="description" content={headDescription} />
                <meta name="author" content="Pixirica Tecnologias" />
                <meta name="creator" content="Pixirica Tecnologias" />
                <meta name="publisher" content="Pixirica Tecnologias" />
            </Head>

            {/* Left Column: Split Hero Panel (Brendi Reference Style adapted to Pedido Feito Purple) */}
            <aside className="hidden lg:flex relative min-h-screen p-4 bg-white dark:bg-[#0D0D12]">
                <div className="relative w-full h-full rounded-[28px] overflow-hidden bg-gradient-to-br from-[#2E1065] via-[#1B1235] to-[#0D0D12] text-white flex flex-col justify-between p-10 shadow-2xl border border-black/10 dark:border-white/10">
                    {/* Decorative atmospheric glows */}
                    <div className="pointer-events-none absolute -top-24 -left-24 w-96 h-96 rounded-full bg-[#7C3AED]/35 blur-[110px]" />
                    <div className="pointer-events-none absolute top-1/3 -right-24 w-80 h-80 rounded-full bg-[#6D28D9]/30 blur-[100px]" />

                    {/* Top Brand Header */}
                    <div className="relative z-10 flex items-center justify-between">
                        <Link
                            href="/"
                            className="inline-flex items-center gap-2.5 text-white hover:opacity-90 transition-opacity"
                        >
                            <PedidoFeitoMark size="sm" lightWordmark />
                        </Link>

                        <span className="px-3 py-1 rounded-full bg-white/10 border border-white/15 text-[10px] font-mono uppercase tracking-widest text-purple-200">
                            0% Comissão
                        </span>
                    </div>

                    {/* Center Operational Visual Preview */}
                    <div className="relative z-10 my-auto py-8">
                        <div className="rounded-3xl bg-[#0A0A0C]/85 border border-white/12 p-5 backdrop-blur-md shadow-xl space-y-4">
                            <div className="flex items-center justify-between border-b border-white/10 pb-3">
                                <div className="flex items-center gap-2.5">
                                    <span className="w-2.5 h-2.5 rounded-full bg-emerald-400 animate-pulse" />
                                    <span className="text-xs font-semibold text-white/90">
                                        Operação ao vivo · Salão, PDV, KDS & Delivery
                                    </span>
                                </div>
                                <span className="text-[11px] font-mono text-purple-300">2.0</span>
                            </div>
                            <div className="rounded-2xl bg-[#0A0A0C] border border-purple-500/25 py-5 px-4 flex flex-col items-center justify-center gap-2">
                                <MascotAnimator variant="hero" className="w-32 h-32" />
                                <div className="flex items-center gap-3 pt-1">
                                    <MascotAnimator variant="delivery" className="w-11 h-11 opacity-90" />
                                    <MascotAnimator variant="garcom" className="w-11 h-11 opacity-90" />
                                    <MascotAnimator variant="celular" className="w-11 h-11 opacity-90" />
                                    <MascotAnimator variant="chef" className="w-11 h-11 opacity-90" />
                                </div>
                            </div>
                            <div className="grid grid-cols-3 gap-2.5 text-center">
                                <div className="rounded-xl bg-white/5 border border-white/10 p-2.5">
                                    <p className="text-xs font-bold text-white">WhatsApp IA</p>
                                    <p className="text-[10.5px] text-purple-200/80">11 Agentes 24h</p>
                                </div>
                                <div className="rounded-xl bg-white/5 border border-white/10 p-2.5">
                                    <p className="text-xs font-bold text-white">Box Lock</p>
                                    <p className="text-[10.5px] text-purple-200/80">Caixa Blindado</p>
                                </div>
                                <div className="rounded-xl bg-white/5 border border-white/10 p-2.5">
                                    <p className="text-xs font-bold text-white">Cardápio 0%</p>
                                    <p className="text-[10.5px] text-purple-200/80">PIX Instantâneo</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* Bottom Partner Testimonial */}
                    <div className="relative z-10 space-y-3 pt-4">
                        <div className="flex items-center gap-1 text-amber-400" aria-label="Avaliação 5 estrelas">
                            {Array.from({ length: 5 }).map((_, idx) => (
                                <span key={idx} className="material-symbols-outlined text-[18px]" style={{ fontVariationSettings: "'FILL' 1" }}>
                                    star
                                </span>
                            ))}
                        </div>
                        <blockquote className="text-xl xl:text-2xl font-bold leading-snug tracking-tight text-white">
                            "{testimonial.quote}"
                        </blockquote>
                        <div className="flex items-center gap-3 pt-1">
                            <img
                                src="/images/partners/sr-sra-lucchese.jpg"
                                alt={`Logo oficial ${testimonial.author}`}
                                className="w-11 h-11 rounded-xl object-cover border border-white/20 shadow-md shrink-0"
                            />
                            <div>
                                <p className="text-sm font-bold text-white">{testimonial.author}</p>
                                <p className="text-xs text-purple-200/80">{testimonial.location}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </aside>

            {/* Right Column: Clean Form Container */}
            <main className="relative flex flex-col justify-between min-h-screen px-6 py-6 sm:px-12 sm:py-8">
                {/* Top Navigation & Theme Toggle */}
                <div className="flex items-center justify-between gap-3">
                    <Link
                        href="/"
                        className="inline-flex items-center gap-2 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:text-[#7C3AED] transition-colors"
                    >
                        <PedidoFeitoMark size="xs" showWordmark={false} className="lg:hidden" />
                        <span className="material-symbols-outlined text-[16px] hidden lg:inline">arrow_back</span>
                        <span>Voltar ao site</span>
                    </Link>

                    <ThemeToggle />
                </div>

                {/* Centered Auth Card */}
                <div className="w-full max-w-[400px] mx-auto my-auto py-8">
                    {children({ openSupport: () => setShowSupportModal(true), supportWhatsappUrl })}
                </div>

                {/* Footer with Support Trigger & Pixirica Tecnologias Attribution */}
                <footer className="text-center space-y-2 pt-4">
                    <div className="flex items-center justify-center gap-1.5 text-xs text-slate-500 dark:text-slate-400">
                        <span className="material-symbols-outlined text-[15px]">help</span>
                        <span>Problemas para entrar?</span>
                        <button
                            type="button"
                            onClick={() => setShowSupportModal(true)}
                            className="font-semibold text-[#7C3AED] hover:text-[#6D28D9] hover:underline cursor-pointer"
                        >
                            Falar com o suporte
                        </button>
                    </div>
                    <p className="text-[11px] text-slate-400 dark:text-slate-500">
                        &copy; {new Date().getFullYear()} {storeName} · Desenvolvido por{' '}
                        <span className="font-semibold text-slate-600 dark:text-slate-300">Pixirica Tecnologias</span>
                    </p>
                </footer>
            </main>

            {/* Opaque Support Modal */}
            {showSupportModal && (
                <div className="fixed inset-0 z-50 bg-black/70 backdrop-blur-xs flex items-center justify-center p-4">
                    <div className="w-full max-w-md rounded-2xl bg-white dark:bg-[#181822] border border-black/10 dark:border-white/10 p-6 shadow-2xl space-y-4">
                        <div className="flex items-start justify-between gap-3">
                            <div className="flex items-center gap-2.5">
                                <AgentAvatar agentId="samuel" name="Samuel" size="sm" />
                                <div>
                                    <h2 className="text-base font-bold text-slate-900 dark:text-white">
                                        Suporte Pedido Feito
                                    </h2>
                                    <p className="text-xs text-slate-500 dark:text-slate-400">
                                        Atendimento rápido para desbloqueio e recuperação de acesso.
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setShowSupportModal(false)}
                                aria-label="Fechar suporte"
                                className="w-8 h-8 rounded-lg hover:bg-black/5 dark:hover:bg-white/10 flex items-center justify-center text-slate-500 cursor-pointer"
                            >
                                <span className="material-symbols-outlined text-[18px]">close</span>
                            </button>
                        </div>

                        <ul className="space-y-2 text-xs text-slate-600 dark:text-slate-300 bg-[#F4F5F7] dark:bg-[#111118] rounded-xl p-3.5 border border-black/5 dark:border-white/10">
                            <li className="flex items-start gap-2">
                                <span className="material-symbols-outlined text-[16px] text-[#7C3AED] shrink-0 mt-0.5">smartphone</span>
                                <span>Você pode entrar usando seu <strong>E-mail</strong> ou seu número de <strong>Celular</strong> cadastrado.</span>
                            </li>
                            <li className="flex items-start gap-2">
                                <span className="material-symbols-outlined text-[16px] text-[#7C3AED] shrink-0 mt-0.5">lock_reset</span>
                                <span>Solicitou redefinição em <strong>Esqueceu a senha?</strong> O administrador também pode enviar o link direto pelo painel de Logins & Usuários.</span>
                            </li>
                        </ul>

                        <div className="flex flex-col sm:flex-row gap-2.5 pt-1">
                            <a
                                href={supportWhatsappUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="flex-1 h-11 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold inline-flex items-center justify-center gap-2 transition-colors"
                            >
                                <span className="material-symbols-outlined text-[18px]">chat</span>
                                Falar no WhatsApp
                            </a>
                            <Link
                                href="/forgot-password"
                                onClick={() => setShowSupportModal(false)}
                                className="h-11 px-4 rounded-xl border border-black/15 dark:border-white/15 hover:bg-black/5 dark:hover:bg-white/5 text-xs font-semibold inline-flex items-center justify-center transition-colors"
                            >
                                Redefinir senha
                            </Link>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}

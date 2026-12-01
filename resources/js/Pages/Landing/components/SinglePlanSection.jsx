import { useState } from 'react';
import { AnimatePresence, motion } from 'framer-motion';
import { SmoothReveal } from '@/Components/Brand/FluidMotion';

export const INCLUDED_MONTHLY_FEATURES = [
    { icon: 'storefront', label: 'Cardápio digital' },
    { icon: 'support_agent', label: 'Atendimento no WhatsApp' },
    { icon: 'receipt_long', label: 'Gestor de pedidos' },
    { icon: 'send', label: 'Disparos' },
    { icon: 'favorite', label: 'Fidelidade e cashback' },
    { icon: 'autorenew', label: 'Recuperador' },
    { icon: 'confirmation_number', label: 'Cupons' },
    { icon: 'bar_chart', label: 'Relatórios' },
    { icon: 'hub', label: 'Integrações' },
];

const SLIDER_STOPS = [
    { value: 0, label: 'R$ 0' },
    { value: 5000, label: 'R$ 5k' },
    { value: 10000, label: 'R$ 10k' },
    { value: 15000, label: 'R$ 15k' },
    { value: 20000, label: 'R$ 20k+' },
];

export function calculateSinglePlan(revenue = 0) {
    const safeRevenue = Math.max(0, Math.min(20000, Number(revenue) || 0));

    let monthlyPrice = 120;
    let tierSlug = 'starter';
    let tierTitle = 'Até R$3.000';
    let tierDescription =
        'Pra quem está começando o sonho: valor mínimo de R$120 e você já tem todos os recursos do Pedido Feito, do primeiro pedido em diante.';

    if (safeRevenue > 3000 && safeRevenue <= 7500) {
        monthlyPrice = Math.min(300, Math.round(safeRevenue * 0.04));
        tierSlug = 'growth';
        tierTitle = 'Entre R$3.000 e R$7.500';
        tierDescription =
            'Você paga só 4% do que fatura no mês. O plano cresce junto com o seu delivery.';
    } else if (safeRevenue > 7500) {
        monthlyPrice = 300;
        tierSlug = 'capped';
        tierTitle = 'Acima de R$7.500';
        tierDescription =
            'Acima de R$7.500 o valor fica fixo em R$300. Seu delivery cresce, a mensalidade não.';
    }

    const dailyFormatted = (monthlyPrice / 30).toFixed(2).replace('.', ',');
    const revenueLabel =
        safeRevenue >= 20000
            ? 'R$ 20.000+'
            : `R$ ${safeRevenue.toLocaleString('pt-BR')}`;

    return {
        revenue: safeRevenue,
        revenueLabel,
        monthlyPrice,
        dailyFormatted,
        tierSlug,
        tierTitle,
        tierDescription,
    };
}

export default function SinglePlanSection({ onStartTrial }) {
    const [revenue, setRevenue] = useState(0);
    const [showFees, setShowFees] = useState(false);

    const plan = calculateSinglePlan(revenue);
    const progressPct = (plan.revenue / 20000) * 100;

    return (
        <section
            id="planos"
            className="bg-[#F4F5F7] dark:bg-[#111118] py-16 px-5 border-t border-black/8 dark:border-white/10"
        >
            <div className="max-w-5xl mx-auto space-y-10">
                {/* Top Pill Actions Header */}
                <SmoothReveal className="text-center space-y-5">
                    <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white dark:bg-white/5 border border-black/8 dark:border-white/10 text-[10px] font-mono uppercase tracking-widest text-[#7C3AED] font-bold">
                        <span className="w-1.5 h-1.5 rounded-full bg-[#7C3AED]" />
                        PLANO ÚNICO • SEM PEGADINHA
                    </span>
                    <h2 className="text-3xl sm:text-5xl font-bold tracking-tight">
                        Um único plano que{' '}
                        <span className="font-editorial italic text-[#7C3AED]">
                            acompanha
                        </span>{' '}
                        o seu faturamento.
                    </h2>
                    <div className="flex flex-wrap items-center justify-center gap-3 pt-1">
                        <motion.button
                            type="button"
                            whileHover={{ scale: 1.03 }}
                            whileTap={{ scale: 0.97 }}
                            onClick={() => onStartTrial?.(`${plan.tierTitle} (R$ ${plan.monthlyPrice}/mês)`)}
                            className="h-10 px-5 rounded-full bg-[#7C3AED] hover:bg-[#6D28D9] text-white text-xs font-semibold inline-flex items-center gap-1.5 transition-colors cursor-pointer shadow-md shadow-purple-600/20"
                        >
                            Testar grátis por 15 dias →
                        </motion.button>
                        <a
                            href="#checklist"
                            className="h-10 px-5 rounded-full bg-white dark:bg-white/5 border border-black/12 dark:border-white/15 hover:border-[#7C3AED]/50 text-xs font-semibold inline-flex items-center justify-center transition-colors"
                        >
                            Ver tudo que vem junto
                        </a>
                        <button
                            type="button"
                            onClick={() => onStartTrial?.(`${plan.tierTitle} (R$ ${plan.monthlyPrice}/mês)`)}
                            className="h-10 px-5 rounded-full bg-white dark:bg-white/5 border border-black/12 dark:border-white/15 hover:border-[#7C3AED]/50 text-xs font-semibold inline-flex items-center justify-center transition-colors cursor-pointer"
                        >
                            Falar com especialista
                        </button>
                    </div>
                </SmoothReveal>

                {/* Two-Column Single Plan Bento Grid */}
                <SmoothReveal className="grid grid-cols-1 lg:grid-cols-2 gap-6 items-stretch">
                    {/* Left Column: Interactive Revenue Simulator */}
                    <div className="bg-white dark:bg-[#161620] rounded-[28px] border border-black/8 dark:border-white/10 p-6 sm:p-8 shadow-xl flex flex-col justify-between space-y-6">
                        <div className="space-y-6">
                            <div className="flex items-center gap-2 text-[11px] font-mono font-bold uppercase tracking-widest text-black/60 dark:text-slate-400">
                                <span className="w-1.5 h-1.5 rounded-full bg-[#7C3AED]" />
                                <span>PLANO ÚNICO</span>
                            </div>

                            {/* Revenue Slider Box */}
                            <div className="rounded-2xl bg-[#F4F5F7] dark:bg-white/[0.04] border border-black/6 dark:border-white/10 p-5 space-y-4">
                                <p className="text-xs font-semibold text-center text-black/75 dark:text-slate-300">
                                    Quanto o seu delivery fatura hoje, por mês?
                                </p>

                                <div
                                    data-testid="plan-revenue-pill"
                                    className="w-full h-11 rounded-full bg-gradient-to-r from-[#6D28D9] to-[#7C3AED] text-white font-bold text-lg sm:text-xl flex items-center justify-center shadow-md shadow-purple-600/20 tabular-nums"
                                >
                                    {plan.revenueLabel}
                                </div>

                                <div className="space-y-2 pt-1">
                                    <input
                                        type="range"
                                        min="0"
                                        max="20000"
                                        step="500"
                                        value={plan.revenue}
                                        aria-label="Quanto o seu delivery fatura hoje por mês"
                                        onChange={(e) => setRevenue(Number(e.target.value))}
                                        className="w-full h-2 rounded-full appearance-none cursor-pointer accent-[#7C3AED]"
                                        style={{
                                            background: `linear-gradient(to right, #7C3AED 0%, #7C3AED ${progressPct}%, rgba(148,163,184,0.3) ${progressPct}%, rgba(148,163,184,0.3) 100%)`,
                                        }}
                                    />
                                    <div className="flex items-center justify-between text-[11px] font-mono text-black/50 dark:text-slate-400">
                                        {SLIDER_STOPS.map((stop) => (
                                            <button
                                                key={stop.value}
                                                type="button"
                                                onClick={() => setRevenue(stop.value)}
                                                className={`transition-colors cursor-pointer ${
                                                    plan.revenue === stop.value
                                                        ? 'text-[#7C3AED] font-bold'
                                                        : 'hover:text-black dark:hover:text-white'
                                                }`}
                                            >
                                                {stop.label}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            </div>

                            {/* Dynamic Monthly Price */}
                            <div className="text-center py-1">
                                <motion.div
                                    key={plan.monthlyPrice}
                                    initial={{ opacity: 0.5, scale: 0.94 }}
                                    animate={{ opacity: 1, scale: 1 }}
                                    transition={{ duration: 0.18 }}
                                    data-testid="plan-monthly-price"
                                    className="inline-flex items-baseline justify-center gap-1"
                                >
                                    <span className="text-sm font-bold text-black/55 dark:text-slate-400 self-start mt-2">
                                        R$
                                    </span>
                                    <span className="text-5xl sm:text-6xl font-black tracking-tight tabular-nums text-black dark:text-white">
                                        {plan.monthlyPrice}
                                    </span>
                                    <span className="text-xs font-semibold text-black/55 dark:text-slate-400">
                                        /mês
                                    </span>
                                </motion.div>
                            </div>

                            {/* Dynamic Tier Explanation Box */}
                            <motion.div
                                key={plan.tierSlug}
                                initial={{ opacity: 0.45, y: 4 }}
                                animate={{ opacity: 1, y: 0 }}
                                transition={{ duration: 0.2 }}
                                data-testid="plan-tier-box"
                                className="rounded-2xl bg-[#F4F5F7] dark:bg-white/[0.04] border border-black/6 dark:border-white/10 p-4 space-y-1.5"
                            >
                                <p className="text-xs sm:text-sm font-bold text-black dark:text-white">
                                    {plan.tierTitle}
                                </p>
                                <p className="text-xs text-black/70 dark:text-slate-300 leading-relaxed">
                                    {plan.tierDescription}
                                </p>
                            </motion.div>
                        </div>

                        {/* Footer Note & Primary CTA */}
                        <div className="space-y-4 pt-2">
                            <div className="text-center text-[11px] font-mono text-black/55 dark:text-slate-400 leading-relaxed">
                                * + taxas de pagamento online, só nos pedidos pagos online.{' '}
                                <button
                                    type="button"
                                    onClick={() => setShowFees((prev) => !prev)}
                                    className="underline text-[#7C3AED] hover:text-[#6D28D9] font-semibold cursor-pointer"
                                >
                                    {showFees ? 'Ocultar taxas' : 'Ver taxas'}
                                </button>
                            </div>

                            <AnimatePresence initial={false}>
                                {showFees && (
                                    <motion.div
                                        initial={{ opacity: 0, height: 0 }}
                                        animate={{ opacity: 1, height: 'auto' }}
                                        exit={{ opacity: 0, height: 0 }}
                                        transition={{ duration: 0.2 }}
                                        className="overflow-hidden"
                                    >
                                        <div className="rounded-xl bg-[#F3E8FF]/70 dark:bg-[#7C3AED]/15 border border-[#7C3AED]/25 p-3 text-[11px] text-black/80 dark:text-purple-100 leading-relaxed text-center">
                                            <strong>0% de comissão do Pedido Feito sempre.</strong>{' '}
                                            Pedidos pagos na entrega (dinheiro/maquininha) não têm taxa online.
                                            Para PIX e cartão no checkout online, aplica-se apenas a tarifa padrão do seu gateway (Mercado Pago).
                                        </div>
                                    </motion.div>
                                )}
                            </AnimatePresence>

                            <motion.button
                                type="button"
                                whileHover={{ scale: 1.02 }}
                                whileTap={{ scale: 0.98 }}
                                onClick={() => onStartTrial?.(`${plan.tierTitle} (R$ ${plan.monthlyPrice}/mês)`)}
                                className="w-full h-11 rounded-full bg-[#7C3AED] hover:bg-[#6D28D9] text-white text-xs sm:text-sm font-semibold flex items-center justify-center gap-1.5 transition-colors cursor-pointer shadow-lg shadow-purple-600/25"
                            >
                                Testar grátis por 15 dias →
                            </motion.button>
                        </div>
                    </div>

                    {/* Right Column: Dark Signature Card (Included Features) */}
                    <div className="relative rounded-[28px] bg-[#0B0B10] text-white border border-purple-500/25 p-6 sm:p-8 shadow-2xl overflow-hidden flex flex-col justify-between space-y-6">
                        {/* Smooth Radial Purple Glow Top-Right (zero hard lines) */}
                        <div
                            aria-hidden="true"
                            className="pointer-events-none absolute -top-24 -right-24 w-80 h-80"
                            style={{
                                background:
                                    'radial-gradient(closest-side, rgba(124, 58, 237, 0.36) 0%, rgba(124, 58, 237, 0.10) 55%, rgba(124, 58, 237, 0) 100%)',
                            }}
                        />

                        <div className="relative z-10 space-y-5">
                            <p className="text-[10.5px] font-mono uppercase tracking-widest text-white/55 font-bold">
                                INCLUÍDO NA MENSALIDADE
                            </p>

                            <h3 className="text-2xl sm:text-3xl font-bold leading-tight tracking-tight">
                                Seu delivery no automático por{' '}
                                <span
                                    data-testid="plan-daily-price"
                                    className="font-editorial italic text-[#A78BFA]"
                                >
                                    R${plan.dailyFormatted}
                                </span>{' '}
                                por dia.
                            </h3>

                            {/* 3x3 Grid of 9 Included Features */}
                            <div className="grid grid-cols-2 sm:grid-cols-3 gap-2.5 pt-1">
                                {INCLUDED_MONTHLY_FEATURES.map((feat) => (
                                    <motion.div
                                        key={feat.label}
                                        whileHover={{ y: -2 }}
                                        transition={{ duration: 0.18 }}
                                        className="relative rounded-xl bg-white/[0.04] border border-white/10 hover:border-purple-400/45 p-3 flex flex-col justify-between gap-3 transition-colors min-w-0"
                                    >
                                        <span className="absolute top-2.5 right-2.5 w-4 h-4 rounded-full bg-[#7C3AED] text-white text-[9px] font-bold flex items-center justify-center">
                                            ✓
                                        </span>
                                        <span className="material-symbols-outlined text-[18px] text-white/55">
                                            {feat.icon}
                                        </span>
                                        <p className="text-[11px] font-semibold text-white leading-snug break-words">
                                            {feat.label}
                                        </p>
                                    </motion.div>
                                ))}
                            </div>
                        </div>

                        <div className="relative z-10 space-y-3">
                            {/* Optional Paid Traffic Box (Theo Meta Ads) */}
                            <div className="rounded-2xl bg-[#7C3AED]/12 border border-[#7C3AED]/30 p-3.5 flex items-start gap-3">
                                <span className="w-7 h-7 rounded-lg bg-[#7C3AED]/20 border border-[#7C3AED]/40 flex items-center justify-center shrink-0 text-[#A78BFA]">
                                    <span className="material-symbols-outlined text-[16px]">trending_up</span>
                                </span>
                                <div className="space-y-0.5 min-w-0">
                                    <p className="text-xs font-bold text-white">
                                        Tráfego pago é à parte
                                    </p>
                                    <p className="text-[11px] text-white/70 leading-relaxed">
                                        Opcional: o Theo (IA de Meta Ads) cuida dos seus anúncios por R$ 60 por semana de operação, fora o investimento na mídia (a partir de R$ 10 por dia).
                                    </p>
                                </div>
                            </div>

                            {/* Bottom 2 Guarantees */}
                            <div className="grid grid-cols-2 gap-3">
                                <div className="rounded-xl bg-white/[0.04] border border-white/10 p-3.5 space-y-1">
                                    <p className="text-sm sm:text-base font-black text-white">0%</p>
                                    <p className="text-[10.5px] text-white/65 leading-snug">
                                        de comissão por pedido no seu canal
                                    </p>
                                </div>
                                <div className="rounded-xl bg-white/[0.04] border border-white/10 p-3.5 space-y-1">
                                    <p className="text-sm sm:text-base font-black text-white">
                                        Pedido Feito inteiro
                                    </p>
                                    <p className="text-[10.5px] text-white/65 leading-snug">
                                        em qualquer tamanho de delivery
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </SmoothReveal>
            </div>
        </section>
    );
}

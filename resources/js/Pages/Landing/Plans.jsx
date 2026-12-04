import { useState } from 'react';
import { AnimatePresence, motion } from 'framer-motion';
import { SmoothReveal } from '@/Components/Brand/FluidMotion';
import PublicLandingLayout from './components/PublicLandingLayout';
import SinglePlanSection from './components/SinglePlanSection';
import { FAQ_ITEMS } from './landingData';

export default function Plans({ seo = null }) {
    const [monthlySales, setMonthlySales] = useState(25000);
    const [openFaq, setOpenFaq] = useState(0);
    const [trialOpen, setTrialOpen] = useState(false);
    const [selectedTier, setSelectedTier] = useState(null);

    const marketplaceFee = monthlySales * 0.23;
    const annualSavings = marketplaceFee * 12;
    const formatBRL = (v) =>
        `R$ ${Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

    return (
        <PublicLandingLayout
            activeNav="plans"
            seo={seo}
            trialOpen={trialOpen}
            setTrialOpen={setTrialOpen}
            trialTier={selectedTier}
        >
            <section className="max-w-5xl mx-auto px-5 pt-10 pb-4 text-center space-y-3">
                <h1 className="text-4xl sm:text-5xl font-bold tracking-tight">
                    Plano Único justo com o <span className="font-editorial italic text-[#7C3AED]">tamanho do seu delivery.</span>
                </h1>
                <p className="text-sm sm:text-base text-black/70 dark:text-slate-300 max-w-2xl mx-auto">
                    Comece pagando R$ 120/mês com todos os recursos desbloqueados e nunca pague mais do que R$ 300/mês — não importa o quanto você fature.
                </p>
            </section>

            {/* Interactive Single Plan Revenue Simulator */}
            <SinglePlanSection
                onStartTrial={(tierLabel) => {
                    if (tierLabel) setSelectedTier(tierLabel);
                    setTrialOpen(true);
                }}
            />

            {/* Commission Savings Simulator + Full Semantic Comparison Table */}
            <section id="comparativo" className="max-w-6xl mx-auto px-5 py-16 space-y-12">
                <SmoothReveal className="bg-[#F4F5F7] dark:bg-[#14141B] rounded-3xl border border-black/8 dark:border-white/10 p-6 sm:p-8 space-y-5">
                    <div className="flex flex-col md:flex-row md:items-end justify-between gap-4">
                        <div className="space-y-2">
                            <span className="px-2.5 py-1 rounded-full bg-white dark:bg-white/5 text-[10px] font-mono uppercase text-[#7C3AED] font-bold">
                                • SIMULADOR DE ECONOMIA
                            </span>
                            <h2 className="text-2xl sm:text-3xl font-bold">
                                Quanto você deixa de pagar em <span className="font-editorial text-[#7C3AED]">comissão</span>
                            </h2>
                        </div>
                        <span className="text-sm font-mono font-bold text-[#7C3AED]">
                            Faturamento simulado: {formatBRL(monthlySales)}
                        </span>
                    </div>

                    <input
                        type="range"
                        min="5000"
                        max="150000"
                        step="1000"
                        value={monthlySales}
                        aria-label="Faturamento mensal no delivery para simular economia"
                        onChange={(e) => setMonthlySales(Number(e.target.value))}
                        className="w-full accent-[#7C3AED]"
                    />

                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div className="p-5 rounded-2xl bg-[#F3E8FF] text-[#6D28D9]">
                            <p className="text-[10px] font-mono uppercase font-bold">Economia mensal (vs 23%)</p>
                            <p className="text-2xl sm:text-3xl font-black font-mono mt-1">{formatBRL(marketplaceFee)}</p>
                        </div>
                        <div className="p-5 rounded-2xl bg-emerald-500/12 text-emerald-700 dark:text-emerald-400">
                            <p className="text-[10px] font-mono uppercase font-bold">Economia acumulada em 12 meses</p>
                            <p className="text-2xl sm:text-3xl font-black font-mono mt-1">{formatBRL(annualSavings)}</p>
                        </div>
                    </div>
                </SmoothReveal>

                <div className="bg-white dark:bg-[#14141B] rounded-2xl border border-black/8 dark:border-white/10 overflow-x-auto">
                    <div className="px-5 py-4 border-b border-black/8 dark:border-white/10">
                        <h3 className="text-lg font-bold">Comparativo: Pedido Feito 2.0 vs. Marketplaces &amp; PDVs</h3>
                    </div>
                    <table className="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr className="border-b border-black/8 dark:border-white/10 bg-[#F4F5F7] dark:bg-white/5 font-bold uppercase text-[11px]">
                                <th className="px-5 py-3">Recurso</th>
                                <th className="px-5 py-3 text-[#7C3AED]">Pedido Feito 2.0</th>
                                <th className="px-5 py-3">Marketplaces (iFood/99)</th>
                                <th className="px-5 py-3">PDVs Tradicionais</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-black/8 dark:divide-white/10">
                            <tr>
                                <td className="px-5 py-3 font-semibold">Comissão por pedido próprio</td>
                                <td className="px-5 py-3 font-bold text-emerald-600">0% de comissão</td>
                                <td className="px-5 py-3">12% a 27% por pedido</td>
                                <td className="px-5 py-3">Sem canal próprio completo</td>
                            </tr>
                            <tr>
                                <td className="px-5 py-3 font-semibold">IA no WhatsApp + Cardápio Digital</td>
                                <td className="px-5 py-3 font-bold text-emerald-600">Incluso (11 Agentes IA)</td>
                                <td className="px-5 py-3">Não possui WhatsApp próprio</td>
                                <td className="px-5 py-3">Cobrado à parte</td>
                            </tr>
                            <tr>
                                <td className="px-5 py-3 font-semibold">Blindagem de Caixa (Box Lock) &amp; CMV</td>
                                <td className="px-5 py-3 font-bold text-emerald-600">Nativo com Sangria/Suprimento</td>
                                <td className="px-5 py-3">Não possui PDV de salão</td>
                                <td className="px-5 py-3">Manual / suscetível a erros</td>
                            </tr>
                            <tr>
                                <td className="px-5 py-3 font-semibold">Cupons, Cashback &amp; Despacho Motoboys (Maps)</td>
                                <td className="px-5 py-3 font-bold text-emerald-600">Tudo integrado no painel</td>
                                <td className="px-5 py-3">Base de clientes bloqueada</td>
                                <td className="px-5 py-3">Sem CRM ou rota WhatsApp</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                {/* FAQ Section */}
                <div className="space-y-4">
                    <h2 className="text-2xl font-bold">Dúvidas sobre planos e taxas</h2>
                    <div className="divide-y divide-black/10 dark:divide-white/10 border-t border-b border-black/10 dark:border-white/10">
                        {FAQ_ITEMS.slice(0, 5).map((item, idx) => {
                            const isOpen = openFaq === idx;
                            return (
                                <div key={item.q} className="py-4">
                                    <button
                                        type="button"
                                        onClick={() => setOpenFaq(isOpen ? -1 : idx)}
                                        className="w-full flex items-center justify-between gap-4 text-left font-bold text-sm cursor-pointer"
                                    >
                                        <span>{item.q}</span>
                                        <span className="w-6 h-6 rounded-full bg-[#7C3AED] text-white flex items-center justify-center text-xs shrink-0">
                                            {isOpen ? '−' : '+'}
                                        </span>
                                    </button>
                                    <AnimatePresence initial={false}>
                                        {isOpen && (
                                            <motion.div
                                                initial={{ opacity: 0, height: 0 }}
                                                animate={{ opacity: 1, height: 'auto' }}
                                                exit={{ opacity: 0, height: 0 }}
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
                </div>
            </section>
        </PublicLandingLayout>
    );
}

import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { SmoothReveal } from '@/Components/Brand/FluidMotion';
import PublicLandingLayout from './components/PublicLandingLayout';

export default function CmvCalculator({ seo = null }) {
    const [cmvInit, setCmvInit] = useState('3500');
    const [cmvPurch, setCmvPurch] = useState('8200');
    const [cmvFinal, setCmvFinal] = useState('2900');
    const [cmvRev, setCmvRev] = useState('31000');

    const cmvTotal = Math.max(
        0,
        (parseFloat(cmvInit) || 0) + (parseFloat(cmvPurch) || 0) - (parseFloat(cmvFinal) || 0)
    );
    const revNum = parseFloat(cmvRev) || 0;
    const cmvPct = revNum > 0 ? (cmvTotal / revNum) * 100 : 0;
    const grossMargin = Math.max(0, revNum - cmvTotal);

    const formatBRL = (v) =>
        `R$ ${Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

    const cmvStatus =
        cmvPct === 0
            ? 'Preencha os campos para calcular'
            : cmvPct <= 32
              ? 'Margem saudável para food service!'
              : cmvPct <= 38
                ? 'Atenção: revise fichas técnicas ou combos'
                : 'Alerta: CMV elevado — hora de ajustar preços e bordas';

    return (
        <PublicLandingLayout activeNav="cmv" seo={seo}>
            {/* Hero + 2-Column CMV Calculator */}
            <section className="max-w-6xl mx-auto px-5 pt-10 pb-14 space-y-10">
                <div className="max-w-3xl space-y-3">
                    <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#F4F5F7] dark:bg-white/5 text-[10px] font-mono uppercase text-[#7C3AED] font-bold">
                        • FERRAMENTA GRATUITA PARA RESTAURANTES
                    </span>
                    <h1 className="text-4xl sm:text-5xl font-bold tracking-tight">
                        Calculadora de{' '}
                        <span className="font-editorial italic text-[#7C3AED]">CMV grátis</span> e inteligente
                    </h1>
                    <p className="text-base text-black/70 dark:text-slate-300 leading-relaxed">
                        Descubra em segundos quanto os ingredientes estão consumindo do seu faturamento mensal usando a fórmula oficial de estoque inicial + compras − estoque final.
                    </p>
                </div>

                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 items-stretch">
                    {/* Left: Inputs Card */}
                    <div className="rounded-3xl bg-white dark:bg-[#14141B] border border-black/8 dark:border-white/10 p-6 sm:p-8 shadow-xl space-y-5">
                        <p className="text-xs font-mono uppercase text-[#7C3AED] font-bold">
                            • INFORME OS DADOS DO MÊS (EM REAIS)
                        </p>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label htmlFor="cmv-init" className="block text-xs font-semibold mb-1.5">
                                    Estoque inicial (R$)
                                </label>
                                <input
                                    id="cmv-init"
                                    type="number"
                                    value={cmvInit}
                                    onChange={(e) => setCmvInit(e.target.value)}
                                    className="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/10 bg-[#F4F5F7] dark:bg-white/5 text-sm font-mono"
                                />
                            </div>
                            <div>
                                <label htmlFor="cmv-purch" className="block text-xs font-semibold mb-1.5">
                                    Compras do mês (R$)
                                </label>
                                <input
                                    id="cmv-purch"
                                    type="number"
                                    value={cmvPurch}
                                    onChange={(e) => setCmvPurch(e.target.value)}
                                    className="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/10 bg-[#F4F5F7] dark:bg-white/5 text-sm font-mono"
                                />
                            </div>
                            <div>
                                <label htmlFor="cmv-final" className="block text-xs font-semibold mb-1.5">
                                    Estoque final (R$)
                                </label>
                                <input
                                    id="cmv-final"
                                    type="number"
                                    value={cmvFinal}
                                    onChange={(e) => setCmvFinal(e.target.value)}
                                    className="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/10 bg-[#F4F5F7] dark:bg-white/5 text-sm font-mono"
                                />
                            </div>
                            <div>
                                <label htmlFor="cmv-rev" className="block text-xs font-semibold mb-1.5">
                                    Faturamento total do mês (R$)
                                </label>
                                <input
                                    id="cmv-rev"
                                    type="number"
                                    value={cmvRev}
                                    onChange={(e) => setCmvRev(e.target.value)}
                                    className="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/10 bg-[#F4F5F7] dark:bg-white/5 text-sm font-mono"
                                />
                            </div>
                        </div>

                        <div className="rounded-2xl bg-[#F4F5F7] dark:bg-white/5 p-4 text-xs text-black/75 dark:text-slate-300 leading-relaxed">
                            <strong>Fórmula aplicada:</strong> CMV = Estoque Inicial + Compras − Estoque Final, dividido pelo Faturamento Bruto × 100.
                        </div>
                    </div>

                    {/* Right: Live Result & Margin Thermometer */}
                    <div className="rounded-3xl bg-[#0B0B10] text-white border border-purple-500/25 p-6 sm:p-8 shadow-2xl flex flex-col justify-between space-y-6">
                        <div className="space-y-4">
                            <span className="text-[10.5px] font-mono uppercase tracking-widest text-purple-300 font-bold">
                                • RESULTADO AO VIVO
                            </span>
                            <div className="grid grid-cols-2 gap-4">
                                <div className="rounded-2xl bg-white/[0.05] border border-white/10 p-4">
                                    <p className="text-[11px] font-mono text-white/60">CMV PERCENTUAL</p>
                                    <p className="text-3xl sm:text-4xl font-black text-[#A78BFA] font-mono mt-1">
                                        {cmvPct.toFixed(1)}%
                                    </p>
                                </div>
                                <div className="rounded-2xl bg-white/[0.05] border border-white/10 p-4">
                                    <p className="text-[11px] font-mono text-white/60">CMV EM REAIS</p>
                                    <p className="text-xl sm:text-2xl font-black font-mono mt-2">
                                        {formatBRL(cmvTotal)}
                                    </p>
                                </div>
                            </div>

                            <div className="space-y-2">
                                <div className="flex justify-between text-xs font-mono">
                                    <span>Termômetro de margem</span>
                                    <span className="text-emerald-400 font-bold">{cmvStatus}</span>
                                </div>
                                <div className="h-3 rounded-full overflow-hidden flex bg-white/10">
                                    <div className="w-[50%] bg-emerald-500" title="Ideal até 32%" />
                                    <div className="w-[20%] bg-amber-400" title="Atenção 32-38%" />
                                    <div className="w-[30%] bg-[#7C3AED]" title="Crítico acima de 38%" />
                                </div>
                                <p className="text-xs text-white/75 pt-1">
                                    Margem bruta restante após insumos: <strong className="text-emerald-400">{formatBRL(grossMargin)}</strong>
                                </p>
                            </div>
                        </div>

                        <div className="flex flex-wrap gap-3 pt-2 border-t border-white/10">
                            <Link
                                href="/funcionalidades/relatorios-lucro"
                                className="h-10 px-5 rounded-full bg-[#7C3AED] hover:bg-[#6D28D9] text-white text-xs font-semibold inline-flex items-center transition-colors"
                            >
                                Ver como o Davi audita CMV no sistema →
                            </Link>
                        </div>
                    </div>
                </div>
            </section>

            {/* How to Reduce CMV + Reference Table */}
            <section className="bg-[#F4F5F7] dark:bg-[#111118] py-14 px-5 border-t border-black/8 dark:border-white/10">
                <SmoothReveal className="max-w-6xl mx-auto space-y-8">
                    <div className="space-y-2">
                        <h2 className="text-3xl font-bold">
                            Como fazer o <span className="font-editorial italic text-[#7C3AED]">cálculo do CMV</span> sem dor de cabeça
                        </h2>
                        <ul className="space-y-1.5 text-xs sm:text-sm text-black/75 dark:text-slate-300">
                            <li>✓ Some todo o estoque físico no início do mês pelo custo de compra.</li>
                            <li>✓ Adicione as notas de mercadoria recebidas ao longo dos 30 dias.</li>
                            <li>✓ Subtraia o estoque que sobrou na contagem final e compare com a faixa ideal abaixo.</li>
                        </ul>
                    </div>

                    <div className="bg-white dark:bg-[#14141B] rounded-2xl border border-black/8 dark:border-white/10 overflow-x-auto">
                        <table className="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr className="border-b border-black/8 dark:border-white/10 bg-[#F4F5F7] dark:bg-white/5 font-bold uppercase text-[11px]">
                                    <th className="px-5 py-3">Segmento</th>
                                    <th className="px-5 py-3 text-emerald-600">Faixa Saudável</th>
                                    <th className="px-5 py-3">Recomendação no Pedido Feito</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-black/8 dark:divide-white/10">
                                <tr>
                                    <td className="px-5 py-3 font-semibold">Pizzaria &amp; Esfiharia</td>
                                    <td className="px-5 py-3 font-bold text-emerald-600">25% a 31%</td>
                                    <td className="px-5 py-3">Explore bordas recheadas e combos de bebida no checkout do Enzo</td>
                                </tr>
                                <tr>
                                    <td className="px-5 py-3 font-semibold">Hamburgueria Artesanal</td>
                                    <td className="px-5 py-3 font-bold text-emerald-600">28% a 34%</td>
                                    <td className="px-5 py-3">Use batata + refri como adicional sugerido automático</td>
                                </tr>
                                <tr>
                                    <td className="px-5 py-3 font-semibold">Restaurante / Marmitaria</td>
                                    <td className="px-5 py-3 font-bold text-emerald-600">30% a 36%</td>
                                    <td className="px-5 py-3">Evite comissão de 27% migrando recorrentes com cashback da Lorena</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </SmoothReveal>
            </section>
        </PublicLandingLayout>
    );
}

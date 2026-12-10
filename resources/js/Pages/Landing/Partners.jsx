import { useState } from 'react';
import { Link } from '@inertiajs/react';
import LandingIcon from '@/Components/Brand/LandingIcon';
import PublicLandingLayout from './components/PublicLandingLayout';
import { PARTNER_RESTAURANTS } from './landingData';

export default function Partners({ partnerRestaurants = null, seo = null }) {
    const [trialOpen, setTrialOpen] = useState(false);
    const partnersList =
        Array.isArray(partnerRestaurants) && partnerRestaurants.length > 0
            ? partnerRestaurants
            : PARTNER_RESTAURANTS;

    return (
        <PublicLandingLayout
            activeNav="partners"
            seo={seo}
            trialOpen={trialOpen}
            setTrialOpen={setTrialOpen}
        >
            <section className="max-w-6xl mx-auto px-5 pt-10 pb-14 space-y-10">
                <div className="max-w-3xl space-y-4">
                    <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#F4F5F7] dark:bg-white/5 text-[10px] font-mono uppercase text-[#7C3AED] font-bold">
                        • RESTAURANTES PARCEIROS OFICIAIS
                    </span>
                    <h1 className="text-4xl sm:text-5xl font-bold tracking-tight">
                        Restaurantes reais que <span className="font-editorial italic text-[#7C3AED]">automatizaram</span> a operação.
                    </h1>
                    <p className="text-base text-black/75 dark:text-slate-300 leading-relaxed">
                        Conheça operações que já utilizam o Pedido Feito 2.0 no cardápio digital próprio sem comissão, no salão, no KDS da cozinha e no controle financeiro.
                    </p>
                </div>

                <div className="space-y-6">
                    {partnersList.map((partner) => (
                        <article
                            key={partner.slug || partner.id}
                            className="rounded-3xl bg-[#F4F5F7] dark:bg-[#14141B] border border-black/8 dark:border-white/10 p-6 sm:p-8 flex flex-col md:flex-row gap-8 items-center"
                        >
                            <div
                                className="w-44 h-44 rounded-3xl overflow-hidden shrink-0 border-2 border-[#7C3AED]/60 shadow-xl flex items-center justify-center"
                                style={{ backgroundColor: partner.tile_bg_color || '#111018' }}
                            >
                                {partner.logo_url ? (
                                    <img
                                        src={partner.logo_url}
                                        alt={`Logomarca oficial ${partner.name}`}
                                        className="w-full h-full object-cover"
                                    />
                                ) : (
                                    <span className="text-4xl font-black text-white">
                                        {partner.initials || partner.name?.slice(0, 2)}
                                    </span>
                                )}
                            </div>

                            <div className="flex-1 space-y-4 min-w-0">
                                <div className="flex flex-wrap items-center gap-2 text-[11px] font-mono">
                                    <span className="px-2.5 py-0.5 rounded-full bg-[#F3E8FF] text-[#7C3AED] font-bold">
                                        • PARCEIRO OFICIAL
                                    </span>
                                    <span className="text-black/60 dark:text-slate-400">
                                        {partner.segment} · {partner.city}
                                    </span>
                                </div>

                                <h2 className="text-2xl sm:text-3xl font-bold">{partner.name}</h2>
                                <p className="text-sm text-black/75 dark:text-slate-300 leading-relaxed">
                                    “{partner.testimonial_quote}”
                                </p>

                                <ul className="flex flex-wrap gap-2">
                                    {(partner.modules || ['Cardápio 0%', 'Salão & KDS', 'Box Lock']).map((m) => (
                                        <li
                                            key={m}
                                            className="px-3 py-1 rounded-full bg-white dark:bg-white/5 border border-black/8 dark:border-white/10 text-xs font-semibold"
                                        >
                                            ✓ {m}
                                        </li>
                                    ))}
                                </ul>

                                <div className="flex flex-wrap gap-3 pt-1">
                                    <Link
                                        href={partner.menu_url || '/menu'}
                                        className="h-10 px-5 rounded-full bg-[#6D28D9] hover:bg-[#5B21B6] text-white text-xs font-semibold inline-flex items-center gap-1.5 transition-colors"
                                    >
                                        Ver cardápio ao vivo <LandingIcon name="open_in_new" className="w-[15px] h-[15px]" />
                                    </Link>
                                    <button
                                        type="button"
                                        onClick={() => setTrialOpen(true)}
                                        className="h-10 px-5 rounded-full border border-black/15 dark:border-white/15 hover:border-[#7C3AED] text-xs font-semibold cursor-pointer"
                                    >
                                        Quero minha loja aqui →
                                    </button>
                                </div>
                            </div>
                        </article>
                    ))}
                </div>

                {/* Partner Onboarding Comparison Table */}
                <div className="bg-white dark:bg-[#14141B] rounded-2xl border border-black/8 dark:border-white/10 overflow-x-auto">
                    <table className="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr className="border-b border-black/8 dark:border-white/10 bg-[#F4F5F7] dark:bg-white/5 font-bold uppercase text-[11px]">
                                <th className="px-5 py-3">Módulo em Produção</th>
                                <th className="px-5 py-3 text-[#7C3AED]">Impacto no Parceiro</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-black/8 dark:divide-white/10">
                            <tr>
                                <td className="px-5 py-3 font-semibold">Cardápio Digital com Montador de Pizzas</td>
                                <td className="px-5 py-3">Pedidos diretos até 3 sabores sem comissão de marketplace</td>
                            </tr>
                            <tr>
                                <td className="px-5 py-3 font-semibold">Mapa de Salão + KDS + Impressora Térmica</td>
                                <td className="px-5 py-3">Produção sincronizada entre salão, balcão e delivery</td>
                            </tr>
                            <tr>
                                <td className="px-5 py-3 font-semibold">Box Lock &amp; Auditoria Financeira</td>
                                <td className="px-5 py-3">Fechamento de turno blindado sem comandas esquecidas</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </PublicLandingLayout>
    );
}

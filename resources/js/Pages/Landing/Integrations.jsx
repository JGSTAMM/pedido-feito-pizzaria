import { Link } from '@inertiajs/react';
import { motion } from 'framer-motion';
import PedidoFeitoMark from '@/Components/Brand/PedidoFeitoBrand';
import { InfiniteTicker, SmoothReveal } from '@/Components/Brand/FluidMotion';
import PublicLandingLayout from './components/PublicLandingLayout';
import { INTEGRATIONS } from './landingData';

const INTEGRATION_CARDS = [
    {
        name: 'WhatsApp Oficial & IA 24h',
        category: 'Atendimento & CRM',
        icon: '💬',
        desc: 'A Maya atende pedidos por áudio/texto em segundos e a Lorena dispara campanhas de retorno.',
        slug: 'atendimento-whatsapp',
    },
    {
        name: 'Mercado Pago PIX & Cartão',
        category: 'Pagamentos Online',
        icon: '💳',
        desc: 'Geração de QR Code PIX dinâmico no checkout e no PDV com confirmação instantânea no Kanban.',
        slug: 'cardapio-digital',
    },
    {
        name: 'iFood (API Oficial) & 99Food/Rappi (Webhook)',
        category: 'Marketplaces',
        icon: '🍔',
        desc: 'Polling OAuth2 nativo para iFood e endpoint webhook integrável para 99Food/Rappi mantendo seu canal próprio com 0% de comissão em destaque.',
        slug: 'cupons-inteligentes',
    },
    {
        name: 'Google Maps & Despacho WhatsApp',
        category: 'Logística de Motoboys',
        icon: '📍',
        desc: 'Cálculo de taxa por bairro ou km (Google Maps) e despacho em 1 clique enviando resumo + link da rota Google Maps no WhatsApp do entregador.',
        slug: 'gestor-pedidos',
    },
    {
        name: 'Meta Pixel & Google Tag Manager',
        category: 'Tráfego & Rastreamento',
        icon: '📣',
        desc: 'Dispare eventos de visualização, início de checkout e compra concluída para o Theo otimizar anúncios.',
        slug: 'trafego-pago',
    },
    {
        name: 'Impressoras Térmicas ESC/POS',
        category: 'Balcão, Cozinha & Bar',
        icon: '🖨️',
        desc: 'Suporte a bobinas 58mm e 80mm com roteamento automático por praça e conferência pelo Samuel.',
        slug: 'gestao-restaurante',
    },
];

export default function Integrations({ seo = null }) {
    return (
        <PublicLandingLayout activeNav="integrations" seo={seo}>
            {/* Hero + Orbital Hub */}
            <section className="max-w-6xl mx-auto px-5 pt-10 pb-14 space-y-12">
                <div className="grid grid-cols-1 lg:grid-cols-2 gap-10 items-center">
                    <div className="space-y-5">
                        <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#F4F5F7] dark:bg-white/5 text-[10px] font-mono uppercase text-[#7C3AED] font-bold">
                            • ECOSSISTEMA CONECTADO
                        </span>
                        <h1 className="text-4xl sm:text-5xl font-bold tracking-tight leading-[1.06]">
                            Conecta com <span className="font-editorial italic text-[#7C3AED]">tudo</span> que o seu restaurante{' '}
                            <span className="font-editorial italic text-[#7C3AED]">já usa.</span>
                        </h1>
                        <p className="text-base text-black/70 dark:text-slate-300 leading-relaxed">
                            WhatsApp, pagamentos PIX/Cartão, iFood API + webhooks, despacho de motoboys com rota Google Maps, pixel de anúncios e impressoras térmicas não fiscais ESC/POS no Pedido Feito 2.0.
                        </p>
                        <ul className="space-y-2 text-sm text-black/80 dark:text-slate-200">
                            <li>✓ Zero retrabalho digitando pedido de outro app no caixa</li>
                            <li>✓ Confirmação automática de PIX sem conferência manual de comprovante</li>
                            <li>✓ Suporte especializado para configurar impressoras térmicas 58mm e 80mm</li>
                        </ul>
                    </div>

                    {/* Visual Orbital Ecosystem Diagram */}
                    <div className="relative h-80 sm:h-96 flex items-center justify-center rounded-3xl bg-[#0B0B10] border border-purple-500/25 overflow-hidden p-6 shadow-2xl">
                        <div className="pointer-events-none absolute w-64 h-64 rounded-full border border-dashed border-purple-400/35" />
                        <div className="pointer-events-none absolute w-40 h-40 rounded-full border border-purple-500/25" />

                        <div className="relative z-20 px-4 py-3 rounded-2xl bg-[#161522] border border-purple-400/40 shadow-xl">
                            <PedidoFeitoMark size="sm" lightWordmark />
                        </div>

                        {INTEGRATIONS.slice(0, 8).map((item, idx) => {
                            const angle = (idx / 8) * Math.PI * 2 - Math.PI / 2;
                            const left = 50 + Math.cos(angle) * 35;
                            const top = 50 + Math.sin(angle) * 36;
                            return (
                                <motion.div
                                    key={item.name}
                                    animate={{ y: [0, -4, 0] }}
                                    transition={{ repeat: Infinity, duration: 2.4, delay: idx * 0.18 }}
                                    style={{ left: `${left}%`, top: `${top}%` }}
                                    className="absolute -translate-x-1/2 -translate-y-1/2 px-2.5 py-1.5 rounded-xl bg-white/10 backdrop-blur-xs border border-white/15 text-white text-[10px] font-mono font-bold flex items-center gap-1.5 shadow-lg whitespace-nowrap"
                                >
                                    <span>{item.icon}</span>
                                    <span>{item.name}</span>
                                </motion.div>
                            );
                        })}
                    </div>
                </div>

                <InfiniteTicker items={INTEGRATIONS} speedSeconds={22} />
            </section>

            {/* Cards + Compatibility Table */}
            <section className="bg-[#F4F5F7] dark:bg-[#111118] py-14 px-5 border-t border-black/8 dark:border-white/10">
                <SmoothReveal className="max-w-6xl mx-auto space-y-10">
                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                        {INTEGRATION_CARDS.map((card) => (
                            <Link
                                key={card.name}
                                href={`/funcionalidades/${card.slug}`}
                                className="rounded-2xl bg-white dark:bg-[#161620] border border-black/8 dark:border-white/10 hover:border-[#7C3AED]/60 p-6 space-y-3 transition-colors group"
                            >
                                <div className="flex items-center justify-between">
                                    <span className="text-2xl">{card.icon}</span>
                                    <span className="text-[10px] font-mono uppercase text-[#7C3AED] font-bold">
                                        {card.category}
                                    </span>
                                </div>
                                <h2 className="text-base font-bold group-hover:text-[#7C3AED] transition-colors">
                                    {card.name}
                                </h2>
                                <p className="text-xs text-black/70 dark:text-slate-300 leading-relaxed">
                                    {card.desc}
                                </p>
                            </Link>
                        ))}
                    </div>

                    <div className="bg-white dark:bg-[#161620] rounded-2xl border border-black/8 dark:border-white/10 overflow-x-auto">
                        <table className="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr className="border-b border-black/8 dark:border-white/10 bg-[#F4F5F7] dark:bg-white/5 font-bold uppercase text-[11px]">
                                    <th className="px-5 py-3">Conector</th>
                                    <th className="px-5 py-3">Categoria</th>
                                    <th className="px-5 py-3 text-emerald-600">Status no Plano Único</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-black/8 dark:divide-white/10">
                                {INTEGRATION_CARDS.map((card) => (
                                    <tr key={card.name}>
                                        <td className="px-5 py-3 font-semibold">{card.name}</td>
                                        <td className="px-5 py-3">{card.category}</td>
                                        <td className="px-5 py-3 font-bold text-emerald-600">Incluído sem custo extra</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </SmoothReveal>
            </section>
        </PublicLandingLayout>
    );
}

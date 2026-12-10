import { Link } from '@inertiajs/react';
import PublicLandingLayout from './components/PublicLandingLayout';

const OAUTH_SCOPES_TABLE = [
    {
        provider: 'Google Meu Negócio (Google Business Profile API)',
        scopes: 'https://www.googleapis.com/auth/business.manage',
        purpose: 'Listar a ficha da loja, publicar atualizações/ofertas autorizadas pelo administrador e direcionar avaliações positivas.',
        revocation: 'Configurações → Conexões & Integrações → Desconectar (ou Conta Google → Acesso de terceiros).',
    },
    {
        provider: 'Meta (Facebook, Instagram & Meta Ads)',
        scopes: 'pages_show_list, pages_manage_posts, instagram_basic, instagram_content_publish, ads_management, ads_read, business_management',
        purpose: 'Permitir que o lojista selecione sua Página, Instagram Business, Conta de Anúncios e Pixel para publicar posts e gerenciar campanhas sob aprovação explícita.',
        revocation: 'Configurações → Conexões & Integrações → Desconectar (ou Configurações do Facebook → Integrações comerciais).',
    },
    {
        provider: 'Mercado Pago (OAuth 2.0)',
        scopes: 'offline_access, read, write',
        purpose: 'Gerar cobranças PIX dinâmicas e pagamentos com cartão caindo 100% direto na conta do próprio estabelecimento.',
        revocation: 'Configurações → Conexões & Integrações → Desconectar (ou painel Mercado Pago).',
    },
];

const SECTIONS_BY_PAGE = {
    privacy: {
        badge: 'PRIVACIDADE, LGPD & GOOGLE LIMITED USE',
        title: 'Política de Privacidade — Pedido Feito 2.0',
        subtitle:
            'Transparência total sobre como a Pixirica Tecnologias coleta, protege, utiliza e elimina dados de estabelecimentos, clientes finais e integrações oficiais (Google, Meta e Mercado Pago).',
        updatedAt: 'Atualizado em 10 de dezembro de 2026',
        blocks: [
            {
                heading: '1. Controlador e Escopo da Plataforma',
                paragraphs: [
                    'A plataforma Pedido Feito 2.0 (https://www.pedidofeito.tech) é desenvolvida e operada por Pixirica Tecnologias, com sede em Torres - RS, Brasil. Esta política aplica-se ao site institucional, ao painel administrativo SaaS multi-tenant, ao cardápio digital próprio e às integrações oficiais conectadas voluntariamente por cada estabelecimento.',
                    'Cada restaurante assinante opera em ambiente isolado por identificador de tenant (saas_tenant_id), sem compartilhamento de base de clientes, pedidos ou tokens de acesso entre estabelecimentos distintos.',
                ],
            },
            {
                heading: '2. Dados Coletados e Finalidades (LGPD — Lei nº 13.709/2018)',
                list: [
                    'Dados de conta do estabelecimento: nome do responsável, e-mail, WhatsApp, CNPJ opcional, endereço comercial e horários de funcionamento.',
                    'Dados operacionais de pedidos: itens comprados, endereço de entrega, telefone para notificações de status e histórico de cashback/cupons do estabelecimento.',
                    'Tokens OAuth de integrações autorizadas: armazenados criptografados no servidor exclusivamente para executar as ações solicitadas pelo administrador da loja.',
                    'Logs técnicos de segurança: registros mínimos para prevenção de fraudes, controle de taxa (rate limiting) e auditoria de caixa (Box Lock).',
                ],
            },
            {
                heading: '3. Uso de Dados das APIs do Google (Google API Services User Data Policy — Limited Use)',
                paragraphs: [
                    'O uso e a transferência de informações recebidas das APIs do Google pelo Pedido Feito 2.0 obedecem integralmente à Google API Services User Data Policy, incluindo os requisitos de Uso Limitado (Limited Use).',
                    'Os tokens do escopo https://www.googleapis.com/auth/business.manage são utilizados exclusivamente para que o próprio administrador do restaurante conecte sua ficha do Google Meu Negócio, consulte suas localizações vinculadas e publique ofertas ou links de avaliação autorizados. Nunca vendemos dados do Google, nunca os utilizamos para publicidade de terceiros e nunca treinamos modelos externos de IA com dados obtidos das APIs do Google.',
                ],
            },
            {
                heading: '4. Segurança, Retenção e Direitos do Titular',
                list: [
                    'Comunicação integralmente protegida por HTTPS/TLS e tokens OAuth armazenados com criptografia em repouso no banco de dados.',
                    'O titular ou administrador pode solicitar acesso, correção, portabilidade ou exclusão completa dos dados a qualquer momento.',
                    'Ao desconectar uma integração em Configurações → Conexões & Integrações, os tokens de acesso e atualização (refresh tokens) daquela integração são removidos imediatamente.',
                ],
            },
        ],
    },
    terms: {
        badge: 'TERMOS DE USO DA PLATAFORMA',
        title: 'Termos de Uso — Pedido Feito 2.0',
        subtitle:
            'Regras claras de contratação, período de teste gratuito de 15 dias, uso das integrações oficiais, responsabilidades operacionais e suporte técnico prestado pela Pixirica Tecnologias.',
        updatedAt: 'Atualizado em 10 de dezembro de 2026',
        blocks: [
            {
                heading: '1. Objeto e Licenciamento SaaS',
                paragraphs: [
                    'O Pedido Feito 2.0 é um software como serviço (SaaS) desenvolvido por Pixirica Tecnologias para gestão de cardápio digital sem comissão, atendimento automatizado via WhatsApp, PDV, salão, KDS e gestão financeira de estabelecimentos gastronômicos.',
                    'Ao criar uma conta ou iniciar o teste gratuito de 15 dias, o contratante declara possuir autorização legal para representar o estabelecimento cadastrado.',
                ],
            },
            {
                heading: '2. Planos, Teste Grátis e 0% de Comissão',
                list: [
                    'Período de teste gratuito de 15 dias sem exigência de cartão de crédito e sem multa de cancelamento.',
                    'Plano Único transparente por faixa de faturamento (piso R$ 120/mês até o teto fixo de R$ 300/mês), com 0% de comissão sobre pedidos próprios.',
                    'Pagamentos online via Mercado Pago são liquidados diretamente na conta Mercado Pago conectada pelo próprio estabelecimento.',
                ],
            },
            {
                heading: '3. Integrações de Terceiros e Aprovação de Ações',
                paragraphs: [
                    'As conexões com Google Meu Negócio, Meta (Facebook, Instagram e Meta Ads), Mercado Pago e WhatsApp são opcionais e ativadas exclusivamente mediante autorização OAuth ou pareamento do administrador da loja.',
                    'Ações sensíveis sugeridas pelos agentes de IA (criação de promoções, campanhas de anúncios, disparos de mensagens e publicações sociais) respeitam limites de cota e controles de aprovação do lojista.',
                ],
            },
            {
                heading: '4. Cancelamento, Suporte e Foro',
                list: [
                    'O cancelamento pode ser solicitado a qualquer momento sem fidelidade ou taxas ocultas.',
                    'Suporte oficial via WhatsApp +55 (51) 99700-4458 em horário comercial estendido (segunda a sábado, das 08h às 22h).',
                    'Estes termos são regidos pelas leis da República Federativa do Brasil, eleito o foro da Comarca de Torres - RS.',
                ],
            },
        ],
    },
    data_deletion: {
        badge: 'EXCLUSÃO DE DADOS & REVOGAÇÃO OAUTH',
        title: 'Exclusão de Dados e Revogação de Acesso',
        subtitle:
            'Instruções diretas para desconectar Google, Meta ou Mercado Pago em 1 clique e solicitar a exclusão definitiva dos seus dados no Pedido Feito 2.0.',
        updatedAt: 'Atualizado em 10 de dezembro de 2026',
        blocks: [
            {
                heading: '1. Revogação Instantânea Dentro do Painel (1 Clique)',
                list: [
                    'Acesse https://www.pedidofeito.tech/login e entre com sua conta administrativa.',
                    'Abra Configurações → Conexões & Integrações.',
                    'Clique em Desconectar no cartão da integração desejada (Google Meu Negócio, Meta ou Mercado Pago).',
                    'Todos os tokens OAuth (access_token, refresh_token e identificadores vinculados) são apagados imediatamente do banco de dados.',
                ],
            },
            {
                heading: '2. Revogação Direta no Google ou na Meta',
                list: [
                    'Google: acesse myaccount.google.com/permissions, selecione Pedido Feito e clique em Remover acesso.',
                    'Meta (Facebook/Instagram): acesse Configurações → Segurança e login → Integrações comerciais, localize Pedido Feito e clique em Remover. Nosso endpoint oficial (/api/webhooks/meta/data-deletion) processa automaticamente a solicitação e gera um código de confirmação.',
                ],
            },
            {
                heading: '3. Exclusão Definitiva de Conta e Dados Pessoais',
                paragraphs: [
                    'Para solicitar a exclusão definitiva da conta do restaurante ou de seus dados pessoais cadastrados em qualquer cardápio da plataforma, envie uma mensagem pelo WhatsApp oficial +55 (51) 99700-4458 informando o e-mail ou telefone cadastrado.',
                    'A solicitação é processada pela equipe da Pixirica Tecnologias em até 5 dias úteis, com envio de comprovante de conclusão conforme a LGPD.',
                ],
            },
        ],
    },
};

export default function LegalPage({ pageKey = 'privacy', seo = null, confirmationCode = null }) {
    const content = SECTIONS_BY_PAGE[pageKey] || SECTIONS_BY_PAGE.privacy;

    return (
        <PublicLandingLayout activeNav={pageKey} seo={seo}>
            <section className="max-w-4xl mx-auto px-5 sm:px-8 pt-10 pb-20 space-y-10">
                <header className="space-y-4 border-b border-black/10 dark:border-white/10 pb-8">
                    <span className="inline-flex items-center px-3 py-1 rounded-full bg-purple-600/10 border border-purple-600/25 text-purple-700 dark:text-purple-300 text-[11px] font-mono font-bold uppercase tracking-wider">
                        • {content.badge}
                    </span>
                    <h1 className="text-3xl sm:text-4xl font-extrabold tracking-tight text-slate-900 dark:text-white leading-tight">
                        {content.title}
                    </h1>
                    <p className="text-base text-slate-600 dark:text-slate-300 leading-relaxed">
                        {content.subtitle}
                    </p>
                    <p className="text-xs font-mono text-slate-500 dark:text-slate-400">
                        {content.updatedAt} · Responsável: Pixirica Tecnologias (Torres - RS, Brasil)
                    </p>
                </header>

                {pageKey === 'data_deletion' && confirmationCode && (
                    <div className="rounded-2xl border border-emerald-500/35 bg-emerald-500/10 p-5 space-y-1.5">
                        <h2 className="text-sm font-bold text-emerald-800 dark:text-emerald-300">
                            Solicitação de exclusão confirmada
                        </h2>
                        <p className="text-xs text-slate-700 dark:text-slate-200">
                            Código de confirmação registrado: <strong className="font-mono">{confirmationCode}</strong>. Os tokens de integração associados foram removidos com segurança.
                        </p>
                    </div>
                )}

                <div className="space-y-8">
                    {content.blocks.map((block) => (
                        <article key={block.heading} className="space-y-3">
                            <h2 className="text-xl font-bold text-slate-900 dark:text-white">
                                {block.heading}
                            </h2>
                            {block.paragraphs?.map((text, idx) => (
                                <p key={idx} className="text-sm sm:text-[15px] text-slate-700 dark:text-slate-300 leading-relaxed">
                                    {text}
                                </p>
                            ))}
                            {block.list && (
                                <ul className="list-disc pl-5 space-y-2 text-sm sm:text-[15px] text-slate-700 dark:text-slate-300 leading-relaxed">
                                    {block.list.map((item, idx) => (
                                        <li key={idx}>{item}</li>
                                    ))}
                                </ul>
                            )}
                        </article>
                    ))}
                </div>

                {/* Semantic OAuth Scopes Table (Google OAuth + Meta App Review + GEO 100/100) */}
                <div className="space-y-3 pt-4">
                    <h2 className="text-xl font-bold text-slate-900 dark:text-white">
                        Mapa Transparente de Permissões OAuth
                    </h2>
                    <div className="overflow-x-auto rounded-2xl border border-black/10 dark:border-white/10">
                        <table className="w-full text-left text-xs sm:text-sm border-collapse">
                            <thead className="bg-slate-100 dark:bg-white/5 text-slate-900 dark:text-white">
                                <tr>
                                    <th className="p-3.5 font-bold border-b border-black/10 dark:border-white/10">Plataforma</th>
                                    <th className="p-3.5 font-bold border-b border-black/10 dark:border-white/10">Escopos Utilizados</th>
                                    <th className="p-3.5 font-bold border-b border-black/10 dark:border-white/10">Finalidade Exclusiva</th>
                                    <th className="p-3.5 font-bold border-b border-black/10 dark:border-white/10">Como Revogar</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-black/10 dark:divide-white/10 text-slate-700 dark:text-slate-300">
                                {OAUTH_SCOPES_TABLE.map((row) => (
                                    <tr key={row.provider} className="align-top">
                                        <td className="p-3.5 font-semibold text-slate-900 dark:text-white">{row.provider}</td>
                                        <td className="p-3.5 font-mono text-[11px] break-all">{row.scopes}</td>
                                        <td className="p-3.5">{row.purpose}</td>
                                        <td className="p-3.5">{row.revocation}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>

                {/* Cross-links between legal documents */}
                <nav aria-label="Documentos legais" className="pt-6 border-t border-black/10 dark:border-white/10 flex flex-wrap items-center justify-between gap-4 text-xs font-semibold">
                    <div className="flex flex-wrap items-center gap-4">
                        <Link href="/politica-de-privacidade" className="text-purple-700 dark:text-purple-300 hover:underline">
                            Política de Privacidade
                        </Link>
                        <Link href="/termos-de-uso" className="text-purple-700 dark:text-purple-300 hover:underline">
                            Termos de Uso
                        </Link>
                        <Link href="/exclusao-de-dados" className="text-purple-700 dark:text-purple-300 hover:underline">
                            Exclusão de Dados
                        </Link>
                    </div>
                    <a
                        href="https://wa.me/5551997004458?text=Ol%C3%A1%2C%20preciso%20de%20suporte%20sobre%20privacidade%20e%20dados%20no%20Pedido%20Feito."
                        target="_blank"
                        rel="noopener noreferrer"
                        className="text-emerald-700 dark:text-emerald-400 hover:underline"
                    >
                        Canal DPO / Suporte WhatsApp →
                    </a>
                </nav>
            </section>
        </PublicLandingLayout>
    );
}

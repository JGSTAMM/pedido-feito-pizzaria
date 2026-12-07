import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import Team from '../Team';
import AiAgentsHub from '../Index';

vi.mock('axios', () => ({
    default: { post: vi.fn(), get: vi.fn() },
    post: vi.fn(),
    get: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ children }) => <>{children}</>,
    Link: ({ href, children, ...props }) => (
        <a href={href} {...props}>{children}</a>
    ),
    router: { get: vi.fn(), post: vi.fn(), reload: vi.fn() },
    useForm: (initial) => ({
        data: initial,
        setData: vi.fn(),
        post: vi.fn(),
        processing: false,
        errors: {},
    }),
    usePage: () => ({
        url: '/ai-agents/team',
        props: {
            auth: { user: { id: 1, name: 'Admin', role: 'admin', is_super_admin: true } },
            storeSetting: { store_name: 'Pedido Feito', is_open: true },
            subscriptionWarning: null,
            flash: {},
        },
    }),
}));

const MOCK_ROSTER = [
    {
        id: 'bia',
        name: 'Bia',
        role: 'Gerente Estratégica',
        subtitle: 'Metas e faturamento',
        suggestion_chips: ['Como foram minhas vendas essa semana?'],
        last_message: 'Clique para conversar',
    },
    {
        id: 'maya',
        name: 'Maya',
        role: 'Atendente de WhatsApp',
        subtitle: 'Configurações do atendimento e bot inteligente 24h.',
        suggestion_chips: ['Quantos clientes foram atendidos pelo WhatsApp hoje?'],
        last_message: 'Atendimento ativo',
    },
];

describe('AI Agents Live Team Chat (/ai-agents/team) & Omnichannel Hub (/ai-agents)', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        globalThis.fetch = vi.fn();
    });

    it('renders agent messages with explicit Light Mode high-contrast classes (never bare text-zinc-100) and expands autonomous actions', async () => {
        globalThis.fetch.mockResolvedValueOnce({
            ok: true,
            json: async () => ({
                success: true,
                user_message: {
                    id: 'u-1',
                    sender: 'user',
                    content: 'Quantos clientes foram atendidos pelo WhatsApp hoje?',
                    created_at: '23:07',
                    date_group: 'Hoje',
                },
                agent_message: {
                    id: 'a-1',
                    sender: 'agent',
                    content: 'Atendimento WhatsApp & Coexy Cloud API: 12 conversas registradas hoje!',
                    action_taken: 'Consultou conversas omnichannel e Coexy Meta Proxy.',
                    created_at: '23:07',
                    date_group: 'Hoje',
                },
            }),
        });

        render(
            <Team
                roster={MOCK_ROSTER}
                selectedAgent={MOCK_ROSTER[1]}
                initialMessages={[]}
            />
        );

        // Click suggestion chip to send message to Maya
        fireEvent.click(screen.getByRole('button', { name: /Quantos clientes foram atendidos pelo WhatsApp hoje\?/i }));

        await waitFor(() => {
            expect(screen.getByText(/Atendimento WhatsApp & Coexy Cloud API: 12 conversas registradas hoje!/i)).toBeInTheDocument();
        });

        // Regression guard: ensure AI bubble uses explicit text-slate-900 for Light Mode readability
        const aiTextEl = screen.getByText(/Atendimento WhatsApp & Coexy Cloud API: 12 conversas registradas hoje!/i);
        const aiBubble = aiTextEl.closest('div');
        expect(aiBubble.className).toContain('text-slate-900');
        expect(aiBubble.className).not.toMatch(/(^|\s)text-zinc-100(\s|$)/);

        // Regression guard: ensure user bubble uses explicit text-rose-950 for Light Mode readability
        const userMessages = screen.getAllByText('Quantos clientes foram atendidos pelo WhatsApp hoje?');
        const userBubble = userMessages.find((el) => el.tagName.toLowerCase() === 'p')?.closest('div');
        expect(userBubble.className).toContain('text-rose-950');

        // Expand autonomous action details
        fireEvent.click(screen.getByRole('button', { name: /executou 1 ação/i }));
        expect(screen.getByText(/Consultou conversas omnichannel e Coexy Meta Proxy/i)).toBeInTheDocument();
    });

    it('renders the Omnichannel Hub (/ai-agents) with WhatsApp Coexy conversation and autonomous agents', () => {
        render(
            <AiAgentsHub
                agents={[
                    { id: 1, name: 'Maya Omnichannel', slug: 'maya', role: 'Atendimento WhatsApp 24h', is_active: true, runs_count: 8 },
                ]}
                agentRuns={[]}
                conversations={[
                    {
                        id: 101,
                        channel: 'whatsapp',
                        customer_name: 'João Gabriel Stamm',
                        customer_phone: '5551997004459',
                        status: 'ai_handling',
                        cart_items: [{ name: 'calabresa', qty: 1, price: 75 }],
                        cart_total: 75,
                        messages: [
                            { id: 1, sender_type: 'customer', content: 'Quero 1 pizza calabresa', created_at: '00:35' },
                            { id: 2, sender_type: 'ai', content: 'Adicionei 1x calabresa (R$ 75,00) ao seu carrinho!', created_at: '00:35' },
                        ],
                    },
                ]}
                socialPosts={[]}
                whatsappConfig={{
                    auto_reply_enabled: true,
                    welcome_message: 'Olá! Sou a Maya do Pedido Feito.',
                }}
            />
        );

        expect(screen.getAllByText(/João Gabriel Stamm/i).length).toBeGreaterThan(0);
        expect(screen.getAllByText(/Maya Omnichannel/i).length).toBeGreaterThan(0);
    });

    it('renders 1-click approval card and missing-integration connect button in Team chat', async () => {
        globalThis.fetch.mockResolvedValueOnce({
            ok: true,
            json: async () => ({
                success: true,
                action: { id: 'act-1', status: 'executed', result_summary: 'Campanha criada.' },
                message: {
                    id: 'a-confirm',
                    sender: 'agent',
                    content: '✅ Ação aprovada e executada: Campanha criada.',
                    created_at: '23:10',
                    date_group: 'Hoje',
                },
            }),
        });

        render(
            <Team
                roster={MOCK_ROSTER}
                selectedAgent={MOCK_ROSTER[0]}
                aiUsage={{ used: 12, limit: 1000 }}
                initialMessages={[
                    {
                        id: 'a-prop',
                        sender: 'agent',
                        content: 'Posso publicar esta campanha de tráfego local para você.',
                        created_at: '23:09',
                        date_group: 'Hoje',
                        metadata: {
                            pending_action: {
                                id: 'act-1',
                                title: 'Criar rascunho Meta Ads: Delivery 5km',
                                summary: 'Orçamento R$ 20,00/dia · Raio 5km',
                                status: 'pending',
                            },
                            missing_integration: {
                                provider: 'meta',
                                label: 'Conectar Meta Ads em 1 clique',
                                connect_url: '/oauth/meta/redirect',
                            },
                        },
                    },
                ]}
            />
        );

        expect(screen.getByText('12 / 1000 msgs')).toBeInTheDocument();
        expect(screen.getByText('Criar rascunho Meta Ads: Delivery 5km')).toBeInTheDocument();

        const connectBtn = screen.getByRole('link', { name: /Conectar Meta Ads em 1 clique/i });
        expect(connectBtn).toHaveAttribute('href', '/oauth/meta/redirect');

        fireEvent.click(screen.getByRole('button', { name: /Aprovar e Executar/i }));

        await waitFor(() => {
            expect(screen.getByText(/✓ Ação aprovada e executada/i)).toBeInTheDocument();
            expect(screen.getByText(/Campanha criada\./i)).toBeInTheDocument();
        });
    });
});

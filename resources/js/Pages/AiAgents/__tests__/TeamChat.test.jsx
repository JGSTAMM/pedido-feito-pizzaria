import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import { router } from '@inertiajs/react';
import Team from '@/Pages/AiAgents/Team';

vi.mock('axios', () => ({
    default: { get: vi.fn().mockResolvedValue({ data: {} }), post: vi.fn().mockResolvedValue({ data: {} }) },
    get: vi.fn().mockResolvedValue({ data: {} }),
    post: vi.fn().mockResolvedValue({ data: {} }),
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ children }) => <>{children}</>,
    Link: ({ href, children, ...props }) => <a href={href} {...props}>{children}</a>,
    router: { get: vi.fn(), post: vi.fn(), visit: vi.fn() },
    usePage: () => ({
        url: '/ai-agents/team',
        props: {
            auth: { user: { id: 1, name: 'Admin', role: 'admin', is_super_admin: false } },
            storeSetting: { store_name: 'Pizzaria Lucchese', is_open: true },
            activeTenant: { id: 't-1', slug: 'sresralucchese', name: 'Pizzaria Lucchese' },
            isSaasHqMode: false,
            demoTenants: [],
            flash: {},
            locale: 'pt-BR',
        },
    }),
}));

const sampleRoster = [
    { id: 'maya', name: 'Maya', role: 'Atendente de WhatsApp', subtitle: 'WhatsApp 24h', avatar_url: '/images/agents/maya.png', suggestion_chips: [] },
    { id: 'davi', name: 'Davi', role: 'Gestor Financeiro', subtitle: 'Caixa e CMV', avatar_url: '/images/agents/davi.png', suggestion_chips: [] },
];

describe('Team Chat (11 AI Agents) Markdown, Handoff & Retry UI', () => {
    beforeEach(() => {
        vi.clearAllMocks();
    });

    it('renders formatted bold text and lists without raw ** asterisks, plus 1-click handoff and retry buttons', () => {
        render(
            <Team
                roster={sampleRoster}
                selectedAgent={sampleRoster[0]}
                prefill="Mensagem pré-preenchida"
                initialMessages={[
                    {
                        id: 'msg-1',
                        sender: 'agent',
                        content: "Resumo rápido:\n- **WhatsApp:** Conectado\n- **Contatos:** 42 clientes",
                        action_taken: 'Consultou dados/ferramentas reais: get_whatsapp_attendance_overview',
                        created_at: '19:10',
                        date_group: 'Hoje',
                    },
                    {
                        id: 'msg-2',
                        sender: 'agent',
                        content: 'CMV é com o **Davi**.',
                        metadata: {
                            handoff: {
                                agent_id: 'davi',
                                name: 'Davi',
                                role: 'Gestor Financeiro',
                                avatar_url: '/images/agents/davi.png',
                                reason: 'CMV e caixa são com ele.',
                                suggested_message: 'Qual é o CMV deste mês?',
                            },
                        },
                        created_at: '19:11',
                        date_group: 'Hoje',
                    },
                    {
                        id: 'msg-3',
                        sender: 'agent',
                        content: 'Instabilidade momentânea. Clique em **Tentar novamente**.',
                        metadata: {
                            retryable: true,
                            original_prompt: 'fazer disparo de promoção',
                        },
                        created_at: '19:12',
                        date_group: 'Hoje',
                    },
                ]}
            />
        );

        // Prefill is populated in input
        expect(screen.getByDisplayValue('Mensagem pré-preenchida')).toBeInTheDocument();

        // Markdown rendered cleanly (bold as <strong>, no raw **)
        expect(screen.getByText('WhatsApp:').tagName).toBe('STRONG');
        expect(document.body.textContent).not.toContain('**WhatsApp:**');

        // Honest tool label shown
        expect(screen.getByText(/✓ consultou dados reais/i)).toBeInTheDocument();

        // 1-Click Handoff button navigates to Davi with prefill
        fireEvent.click(screen.getByRole('button', { name: /Conversar com Davi/i }));
        expect(router.get).toHaveBeenCalledWith(
            '/ai-agents/team',
            { agent: 'davi', prefill: 'Qual é o CMV deste mês?' },
            expect.any(Object)
        );

        // Retry button is visible
        expect(screen.getByRole('button', { name: /Tentar novamente/i })).toBeInTheDocument();
    });
});

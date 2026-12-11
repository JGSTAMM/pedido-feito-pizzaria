import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout';

vi.mock('axios', () => ({
    default: { get: vi.fn(), post: vi.fn() },
    get: vi.fn(),
    post: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ children }) => <>{children}</>,
    Link: ({ href, children, onClick, ...props }) => (
        <a href={href} onClick={onClick} {...props}>{children}</a>
    ),
    router: { get: vi.fn(), post: vi.fn(), visit: vi.fn() },
    usePage: () => ({
        url: '/orders',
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

describe('Sidebar Master Panel (NavMasterPanel)', () => {
    beforeEach(() => {
        vi.clearAllMocks();
    });

    it('opens the docked side panel with sub-options and live preview data when clicking Atendimento', async () => {
        axios.get.mockResolvedValueOnce({
            data: {
                section: 'attendance',
                status_pill: { label: 'IA Maya Online', tone: 'emerald' },
                kpis: [
                    { label: 'Conversas Hoje', value: '14', tone: 'purple' },
                    { label: 'Carrinhos Pendentes', value: '3', tone: 'amber' },
                    { label: 'Contatos Opt-in', value: '82', tone: 'emerald' },
                ],
                items: {
                    '/attendance?tab=configuracoes': { badge: 'Maya ativa', tone: 'emerald' },
                    '/attendance?tab=recuperador': { badge: '3 pendentes', tone: 'amber' },
                },
                highlight: {
                    title: 'Últimas conversas no atendimento',
                    rows: [
                        { primary: 'Carlos Silva', secondary: 'WHATSAPP • há 2 min', tag: 'Pedido fechado', tone: 'emerald' },
                    ],
                },
            },
        });

        render(
            <AppLayout>
                <div>Conteúdo principal</div>
            </AppLayout>
        );

        fireEvent.click(screen.getByRole('button', { name: /Atendimento/i }));

        const dialog = screen.getByRole('dialog', { name: /Painel Atendimento/i });
        expect(dialog).toBeInTheDocument();
        expect(screen.getByText(/Maya IA, saudação e regras de pedido/i)).toBeInTheDocument();

        await waitFor(() => {
            expect(axios.get).toHaveBeenCalledWith('/nav-previews/attendance');
            expect(screen.getByText(/IA Maya Online/i)).toBeInTheDocument();
            expect(screen.getByText('14')).toBeInTheDocument();
            expect(screen.getByText(/Carlos Silva/i)).toBeInTheDocument();
        });

        // Clicking Escape closes the side panel
        fireEvent.keyDown(window, { key: 'Escape' });
        expect(screen.queryByRole('dialog', { name: /Painel Atendimento/i })).not.toBeInTheDocument();
    });

    it('switches smoothly between master panels (Relatórios -> Administrar loja)', async () => {
        axios.get
            .mockResolvedValueOnce({
                data: {
                    section: 'reports',
                    status_pill: { label: '12 pedidos hoje', tone: 'emerald' },
                    kpis: [{ label: 'Vendas Hoje', value: 'R$ 950,00', tone: 'emerald' }],
                    items: {},
                    highlight: { title: 'Últimas avaliações de clientes', rows: [] },
                },
            })
            .mockResolvedValueOnce({
                data: {
                    section: 'admin',
                    status_pill: { label: 'Loja Aberta', tone: 'emerald' },
                    kpis: [{ label: 'Conexões', value: '3/4', tone: 'emerald' }],
                    items: {},
                    highlight: { title: 'Resumo das conexões da loja', rows: [] },
                },
            });

        render(
            <AppLayout>
                <div>Conteúdo</div>
            </AppLayout>
        );

        fireEvent.click(screen.getByRole('button', { name: /Relatórios/i }));
        expect(screen.getByRole('dialog', { name: /Painel Relatórios/i })).toBeInTheDocument();
        await waitFor(() => expect(screen.getByText('R$ 950,00')).toBeInTheDocument());

        fireEvent.click(screen.getByRole('button', { name: /Administrar loja/i }));
        expect(screen.getByRole('dialog', { name: /Painel Administrar loja/i })).toBeInTheDocument();
        await waitFor(() => expect(screen.getByText('3/4')).toBeInTheDocument());
    });
});

import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import axios from 'axios';
import TabQualidade from '../TabQualidade';
import TabClientesCsvModal from '../TabClientesCsvModal';
import AttendanceIndex from '@/Pages/Attendance/Index';
import MarketingIndex from '@/Pages/Marketing/Index';

vi.mock('axios', () => ({
    default: { post: vi.fn(), get: vi.fn() },
    post: vi.fn(),
    get: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ children }) => <>{children}</>,
    Link: ({ href, children, ...props }) => <a href={href} {...props}>{children}</a>,
    router: { get: vi.fn(), post: vi.fn(), reload: vi.fn() },
    useForm: (initial) => ({
        data: initial,
        setData: vi.fn(),
        post: vi.fn(),
        processing: false,
        errors: {},
        reset: vi.fn(),
    }),
    usePage: () => ({
        url: '/marketing',
        props: {
            auth: { user: { id: 1, name: 'Admin', role: 'admin', is_super_admin: false } },
            storeSetting: { store_name: 'Pedido Feito', is_open: true },
            subscriptionWarning: null,
            flash: {},
        },
    }),
}));

describe('Onda 1 — Qualidade, Import CSV, Disparos Inteligentes & Contatos Opt-in', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        globalThis.fetch = vi.fn().mockResolvedValue({
            ok: true,
            json: async () => ({ success: true, message: 'OK' }),
        });
    });

    it('renders TabQualidade with star breakdown, low-rating alert and generates Stories PNG', async () => {
        axios.post.mockResolvedValueOnce({
            data: {
                success: true,
                url: '/storage/reviews/stories_test.png',
                reviews_count: 1,
                avg_rating: 4.0,
            },
        });

        render(
            <TabQualidade
                qualityStats={{
                    avg_rating: 4.0,
                    total_answered: 2,
                    pending_count: 1,
                    breakdown: { 5: 1, 4: 0, 3: 1, 2: 0, 1: 0 },
                    reviews: [
                        { id: 'r1', customer_name: 'Maria', customer_phone: '555199999', rating: 5, comment: 'Excelente!', needs_human_attention: false },
                        { id: 'r2', customer_name: 'Pedro', customer_phone: '555188888', rating: 3, comment: 'Demorou', needs_human_attention: true },
                    ],
                }}
            />
        );

        expect(screen.getByText('4.0 ⭐')).toBeInTheDocument();
        expect(screen.getByText(/Atenção Humana Necessária/i)).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: /Gerar Compilado de Feedbacks \(Stories\)/i }));

        await waitFor(() => {
            expect(screen.getByText(/Arte 1080×1920 pronta para postar nos Stories!/i)).toBeInTheDocument();
        });
    });

    it('runs 2-step CSV import preview and filters error rows', async () => {
        axios.post.mockResolvedValueOnce({
            data: {
                success: true,
                rows: [
                    { row_number: 1, name: 'Ana', phone: '5551999998888', cashback_brl: 15, points: 50, orders_count: 3, valid: true, errors: [] },
                    { row_number: 2, name: 'Ruim', phone: '123', cashback_brl: 0, points: 0, orders_count: 0, valid: false, errors: ['Telefone inválido'] },
                ],
            },
        });

        render(<TabClientesCsvModal isOpen={true} onClose={vi.fn()} />);

        const textarea = screen.getByPlaceholderText(/Maria Silva/i);
        fireEvent.change(textarea, { target: { value: 'nome;telefone\nAna;51999998888\nRuim;123' } });

        fireEvent.click(screen.getByRole('button', { name: /Validar Planilha/i }));

        await waitFor(() => {
            expect(screen.getByText('1 válida(s)')).toBeInTheDocument();
            expect(screen.getByText('1 com erro')).toBeInTheDocument();
        });

        fireEvent.click(screen.getByRole('checkbox'));
        expect(screen.getByDisplayValue('Ruim')).toBeInTheDocument();
    });

    it('renders Marketing 3 Smart Broadcast cards and Attendance Contatos/Automações tabs', () => {
        render(
            <MarketingIndex
                smartBroadcasts={{
                    smart_rules: [
                        { key: 'new_customers', title: 'Novos Clientes', subtitle: 'Desc', enabled: true, strategy: 3, coupon_code: 'BEMVINDO10', weekly_limit: 30 },
                    ],
                    strategies: [{ level: 3, name: 'Equilibrada', label: '10% OFF' }],
                    promo_products_count: 5,
                }}
                chatRecoveryStats={{ resumed_30d: 8, recovered_30d: 3, recovered_value_30d: 240, conversion_rate_30d: 37.5 }}
            />
        );

        expect(screen.getAllByText('Novos Clientes').length).toBeGreaterThan(0);
        expect(screen.getByRole('button', { name: /Salvar & Executar Agora/i })).toBeInTheDocument();

        render(
            <AttendanceIndex
                tab="contatos"
                contacts={[
                    { id: 'c1', name: 'Carlos Cliente', phone: '5551999887766', orders_count: 4, allow_ai_reply: true, allow_marketing_dispatch: false },
                ]}
            />
        );

        expect(screen.getByText('Carlos Cliente')).toBeInTheDocument();
        expect(screen.getByLabelText('Atender IA Carlos Cliente')).toBeChecked();
        expect(screen.getByLabelText('Enviar disparos Carlos Cliente')).not.toBeChecked();
    });
});

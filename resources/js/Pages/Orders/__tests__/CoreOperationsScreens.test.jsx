import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import DashboardIndex from '@/Pages/Dashboard/Index';
import OrdersIndex from '@/Pages/Orders/Index';
import CashRegisterIndex from '@/Pages/CashRegister/Index';
import WaiterIndex from '@/Pages/Waiter/Index';

vi.mock('@/hooks/useOrderChannel', () => ({
    useOrderChannel: vi.fn(),
}));

vi.mock('axios', () => ({
    default: { get: vi.fn().mockResolvedValue({ data: {} }), post: vi.fn().mockResolvedValue({ data: {} }) },
    get: vi.fn().mockResolvedValue({ data: {} }),
    post: vi.fn().mockResolvedValue({ data: {} }),
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ children }) => <>{children}</>,
    Link: ({ href, children, ...props }) => (
        <a href={href} {...props}>{children}</a>
    ),
    router: { get: vi.fn(), post: vi.fn(), patch: vi.fn(), delete: vi.fn(), reload: vi.fn() },
    useForm: (initial) => ({
        data: initial,
        setData: vi.fn(),
        post: vi.fn(),
        processing: false,
        errors: {},
        reset: vi.fn(),
        clearErrors: vi.fn(),
    }),
    usePage: () => ({
        url: '/orders',
        props: {
            auth: { user: { id: 1, name: 'Admin Operacional', role: 'admin', is_super_admin: true } },
            storeSetting: { store_name: 'Pedido Feito', is_open: true },
            subscriptionWarning: null,
            flash: {},
            errors: {},
            locale: 'pt-BR',
        },
    }),
}));

describe('Core Operational Screens Smoke Suite (Dashboard, Orders, KDS, CashRegister, Waiter)', () => {
    beforeEach(() => {
        vi.clearAllMocks();
    });

    it('renders Dashboard (/dashboard) with live KPIs and recent orders', () => {
        render(
            <DashboardIndex
                stats={{
                    revenue_today: 1850.5,
                    revenue_yesterday: 1400,
                    orders_today: 24,
                    average_ticket: 77.1,
                    active_orders: 3,
                }}
                recentOrders={[
                    {
                        id: 'ord-1',
                        short_code: 'PF101',
                        customer_name: 'Cliente KDS',
                        status: 'preparing',
                        total_amount: 89.9,
                        created_at: '19:45',
                    },
                ]}
            />
        );

        expect(screen.getAllByText(/Cliente KDS/i).length).toBeGreaterThan(0);
    });

    it('renders Orders Kanban (/orders) with pending and preparing orders', () => {
        render(
            <OrdersIndex
                orders={{
                    data: [
                        {
                            id: 'ord-202',
                            short_code: 'PF202',
                            customer_name: 'Mariana Delivery',
                            customer_phone: '51999887766',
                            type: 'delivery',
                            status: 'pending',
                            total_amount: 75.0,
                            delivery_fee: 8.0,
                            items: [{ id: 1, name: 'Pizza Calabresa', quantity: 1, price: 67.0 }],
                            created_at: '20:10',
                        },
                    ],
                    links: [],
                    total: 1,
                }}
                stats={{ pending: 1, preparing: 0, ready: 0 }}
                couriers={[{ id: 1, name: 'Motoboy João' }]}
            />
        );

        expect(screen.getAllByText(/Mariana Delivery/i).length).toBeGreaterThan(0);
        expect(screen.getAllByText(/Em Análise/i).length).toBeGreaterThan(0);
    });

    it('renders unified Orders & Kitchen (KDS) Kanban with Print Agent controls and opens Complete Order Details Modal', () => {
        render(
            <OrdersIndex
                orders={{
                    data: [
                        {
                            id: 'ord-303',
                            short_code: 'PF303',
                            customer_name: 'Mesa 04',
                            customer_phone: '51997004459',
                            type: 'salon',
                            table_name: '04',
                            status: 'preparing',
                            is_paid: false,
                            total_amount: 110.0,
                            items_subtotal: 110.0,
                            delivery_fee: 0,
                            discount_amount: 0,
                            created_at: '26/11/2026 20:15',
                            items: [
                                { id: 10, name: 'Pizza Portuguesa', quantity: 1, is_beverage: false, flavor_names: ['Portuguesa'], total_price: 95.0 },
                                { id: 11, name: 'Coca Cola 2L', quantity: 1, is_beverage: true, total_price: 15.0 },
                            ],
                        },
                    ],
                    links: [],
                    total: 1,
                }}
                stats={{ pending_count: 0, preparing_count: 1, ready_count: 0 }}
                printAgent={{ is_online: true }}
                initialViewMode="kds"
            />
        );

        expect(screen.getByText(/Agente: ONLINE/i)).toBeInTheDocument();
        expect(screen.getAllByText(/PF303/i).length).toBeGreaterThan(0);

        // Clicking order card opens Complete Order Details Modal separating Kitchen items and Beverages
        fireEvent.click(screen.getByText(/#PF303/i));
        expect(screen.getByText(/Itens da Cozinha \(1\)/i)).toBeInTheDocument();
        expect(screen.getByText(/Bebidas \(1\)/i)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: /Imprimir Cupom/i })).toBeInTheDocument();
    });

    it('renders Cash Register (/cash-register) both when closed and when open with Box Lock', () => {
        const { unmount } = render(
            <CashRegisterIndex
                register={null}
                summary={null}
                blockingOrders={[]}
                history={{ data: [], links: [] }}
            />
        );
        unmount();

        render(
            <CashRegisterIndex
                register={{
                    id: 1,
                    status: 'open',
                    opening_balance: 150.0,
                    opened_at: '18:00',
                    movements: [],
                }}
                summary={{
                    opening_balance: 150.0,
                    total_sales: 520.0,
                    expected_cash: 370.0,
                    by_method: { cash: 220.0, pix: 300.0 },
                    sangrias: 0,
                    suprimentos: 0,
                }}
                blockingOrders={[
                    { id: 'blk-1', short_code: 'M05', type: 'salon', table_name: '05', total_amount: 95.0, status: 'preparing' },
                ]}
                history={{ data: [], links: [] }}
            />
        );

        expect(document.body.textContent).toMatch(/impedem o fechamento do caixa/i);
        expect(document.body.textContent).toMatch(/M05/);
    });

    it('renders Mobile Waiter App (/waiter) with unboxed mascot stage and tables', () => {
        render(
            <WaiterIndex
                tables={[
                    { id: 1, number: 1, name: 'Mesa 01', status: 'available', capacity: 4, orders_total: 0 },
                    { id: 2, number: 2, name: 'Mesa 02', status: 'occupied', capacity: 4, orders_total: 120.5 },
                ]}
                stats={{ total: 2, occupied: 1, available: 1 }}
                userName="Garçom Pedro"
            />
        );

        expect(screen.getAllByText(/Mesa 01/i).length).toBeGreaterThan(0);
        expect(screen.getAllByText(/Mesa 02/i).length).toBeGreaterThan(0);
    });

    it('hides prior-shift finished orders from Kanban Finalizados while keeping them accessible in List view', () => {
        render(
            <OrdersIndex
                orders={{
                    data: [
                        {
                            id: 'ord-old',
                            short_code: 'OLD6D',
                            customer_name: 'Cliente Antigo',
                            customer_phone: '51999990000',
                            type: 'salon',
                            table_name: '1',
                            status: 'completed',
                            is_paid: true,
                            is_current_shift: false,
                            total_amount: 95.0,
                            paid_at: '23:06',
                            created_at: '29/11/2026 01:05',
                            created_at_iso: '2026-11-29T01:05:30Z',
                            items: [{ id: 1, name: 'Pizza Grande', quantity: 1, price: 95.0 }],
                        },
                        {
                            id: 'ord-cur',
                            short_code: 'CUR1T',
                            customer_name: 'Cliente Turno Hoje',
                            customer_phone: '51999991111',
                            type: 'pickup',
                            status: 'delivered',
                            is_paid: true,
                            is_current_shift: true,
                            total_amount: 55.0,
                            paid_at: '19:30',
                            created_at: '04/12/2026 19:10',
                            created_at_iso: '2026-12-04T22:10:00Z',
                            items: [{ id: 2, name: 'Pizza Calabresa', quantity: 1, price: 55.0 }],
                        },
                    ],
                    links: [],
                    total: 2,
                }}
                stats={{ pending_count: 0, preparing_count: 0, ready_count: 0 }}
                couriers={[]}
            />
        );

        // Current shift finished order is shown with static completion time (no live ticking timer)
        expect(screen.getByText(/Cliente Turno Hoje/i)).toBeInTheDocument();
        expect(screen.getByText(/Finalizado 19:30/i)).toBeInTheDocument();

        // Prior shift finished order is hidden from Kanban board
        expect(screen.queryByText(/Cliente Antigo/i)).not.toBeInTheDocument();
        expect(screen.queryByText(/#OLD6D/i)).not.toBeInTheDocument();

        // Switching to Lista via the archived notice displays historical orders
        fireEvent.click(screen.getByRole('button', { name: /\+1 pedido\(s\) de turnos anteriores na Lista/i }));
        expect(screen.getByText(/Cliente Antigo/i)).toBeInTheDocument();
    });

    it('renders Receber Pagamento button inside order details modal for unpaid table orders', () => {
        render(
            <OrdersIndex
                orders={{
                    data: [
                        {
                            id: 'ord-table-unpaid',
                            short_code: '6JUQH',
                            customer_name: 'Mesa 2',
                            type: 'dine_in',
                            table_name: 'Mesa 2',
                            status: 'delivered',
                            is_paid: false,
                            is_current_shift: true,
                            total_amount: 96.0,
                            created_at: '05/12/2026 22:39',
                            created_at_iso: '2026-12-06T01:39:00Z',
                            items: [{ id: 1, name: 'Pizza Grande', quantity: 1, price: 75.0, total_price: 75.0 }],
                        },
                    ],
                    links: [],
                    total: 1,
                }}
                stats={{ pending_count: 0, preparing_count: 0, ready_count: 0 }}
                couriers={[]}
            />
        );

        fireEvent.click(screen.getByText(/#6JUQH/i));
        expect(screen.getByRole('button', { name: /Receber Pagamento/i })).toBeInTheDocument();
    });

    it('hides awaiting_payment orders from KDS and blocks kitchen prep/printing until paid online', () => {
        const unpaidOnlineOrder = {
            id: 'ord-wa-unpaid',
            short_code: 'WA001',
            customer_name: 'Cliente PIX Pendente',
            type: 'delivery',
            source_channel: 'whatsapp_ai',
            status: 'awaiting_payment',
            is_paid: false,
            is_current_shift: true,
            total_amount: 55.0,
            created_at: '11/12/2026 20:00',
            created_at_iso: '2026-12-11T23:00:00Z',
            items: [{ id: 1, name: 'Pizza Mussarela', quantity: 1, price: 55.0, total_price: 55.0 }],
        };

        const { unmount } = render(
            <OrdersIndex
                orders={{ data: [unpaidOnlineOrder], links: [], total: 1 }}
                stats={{ pending_count: 0, preparing_count: 0, ready_count: 0 }}
                couriers={[]}
                initialViewMode="kds"
            />
        );

        // Completely hidden in KDS (Cozinha)
        expect(screen.queryByText(/#WA001/i)).not.toBeInTheDocument();
        expect(screen.queryByText(/Cliente PIX Pendente/i)).not.toBeInTheDocument();
        unmount();

        // Visible in Gestor de Pedidos (Kanban) with Aguard. Pgto badge, no Aceitar or print button
        render(
            <OrdersIndex
                orders={{ data: [unpaidOnlineOrder], links: [], total: 1 }}
                stats={{ pending_count: 0, preparing_count: 0, ready_count: 0 }}
                couriers={[]}
                initialViewMode="kanban"
            />
        );

        expect(screen.getByText(/#WA001/i)).toBeInTheDocument();
        expect(screen.getByText(/Aguard\. Pgto/i)).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /^Aceitar$/i })).not.toBeInTheDocument();
        expect(screen.queryByLabelText(/Imprimir pedido WA001/i)).not.toBeInTheDocument();

        // Opening modal shows waiting notice and hides prep/print buttons
        fireEvent.click(screen.getByText(/#WA001/i));
        expect(screen.getByText(/Aguardando pagamento online/i)).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /Iniciar Preparo/i })).not.toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /Imprimir Cupom/i })).not.toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /Imprimir Cozinha/i })).not.toBeInTheDocument();
    });

    it('opens Cancel and Refund (Mercado Pago) modal for paid online orders with quick reasons and PIN', () => {
        render(
            <OrdersIndex
                orders={{
                    data: [
                        {
                            id: 'ord-mp-paid',
                            short_code: 'MP777',
                            customer_name: 'Maria PIX',
                            type: 'delivery',
                            status: 'pending',
                            is_paid: true,
                            can_refund_online: true,
                            is_refunded: false,
                            is_current_shift: true,
                            total_amount: 75.0,
                            created_at: '11/12/2026 19:30',
                            created_at_iso: '2026-12-11T22:30:00Z',
                            items: [{ id: 1, name: 'Pizza Calabresa', quantity: 1, price: 75.0, total_price: 75.0 }],
                        },
                    ],
                    links: [],
                    total: 1,
                }}
                stats={{ pending_count: 1, preparing_count: 0, ready_count: 0 }}
                couriers={[]}
                initialViewMode="kanban"
            />
        );

        fireEvent.click(screen.getByText(/#MP777/i));
        const cancelBtn = screen.getByRole('button', { name: /Cancelar e Estornar \(MP\)/i });
        expect(cancelBtn).toBeInTheDocument();

        fireEvent.click(cancelBtn);
        expect(screen.getByRole('dialog', { name: /Cancelar e Estornar Pedido/i })).toBeInTheDocument();
        expect(screen.getByText(/Estorno automático no Mercado Pago/i)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: /Acabou a massa/i })).toBeInTheDocument();
    });
});

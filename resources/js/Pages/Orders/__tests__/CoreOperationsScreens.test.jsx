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
});

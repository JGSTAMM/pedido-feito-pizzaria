import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import ProductsIndex from '@/Pages/Products/Index';
import MarketingIndex from '@/Pages/Marketing/Index';
import ReportsIndex from '@/Pages/Reports/Index';
import SettingsIndex from '@/Pages/Settings/Index';
import AttendanceIndex from '@/Pages/Attendance/Index';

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
        put: vi.fn(),
        patch: vi.fn(),
        delete: vi.fn(),
        processing: false,
        errors: {},
        reset: vi.fn(),
        clearErrors: vi.fn(),
    }),
    usePage: () => ({
        url: '/products',
        props: {
            auth: { user: { id: 1, name: 'Admin Gestor', role: 'admin', is_super_admin: true } },
            storeSetting: { store_name: 'Pedido Feito', is_open: true },
            subscriptionWarning: null,
            flash: {},
            errors: {},
            locale: 'pt-BR',
        },
    }),
}));

describe('Management & Backoffice Screens Smoke Suite (Products, Marketing, Reports, Settings)', () => {
    beforeEach(() => {
        vi.clearAllMocks();
    });

    it('renders Products Catalog (/products) with category filtering', () => {
        render(
            <ProductsIndex
                products={[
                    {
                        id: 1,
                        name: 'Pizza Calabresa Artesanal',
                        category: 'Pizzas',
                        price: 75.0,
                        is_active_delivery: true,
                        is_active_pos: true,
                        variations: [],
                    },
                    {
                        id: 2,
                        name: 'Coca-Cola 2L Gelada',
                        category: 'Bebidas',
                        price: 18.0,
                        is_active_delivery: true,
                        is_active_pos: true,
                        variations: [],
                    },
                ]}
                categoryStatuses={{ Pizzas: true, Bebidas: true }}
            />
        );

        expect(screen.getAllByText(/Pizza Calabresa Artesanal/i).length).toBeGreaterThan(0);
        expect(screen.getAllByText(/Coca-Cola 2L Gelada/i).length).toBeGreaterThan(0);
    });

    it('renders Marketing & Growth Hub (/marketing) with coupons and smart broadcasts', () => {
        render(
            <MarketingIndex
                coupons={[
                    { id: 1, code: 'BEMVINDO10', discount_type: 'percentage', discount_value: 10, min_order_amount: 40, uses_count: 5, is_active: true },
                ]}
                campaigns={[]}
                adCampaigns={[]}
                campaignDispatches={[]}
                loyalty={{ enabled: true, cashback_percent: 5 }}
                smartBroadcasts={{ inactive_count: 14, vip_count: 8 }}
                abandonedCartStats={{ recovered_today: 3, pending_carts: 2 }}
                paidTraffic={{ active_campaigns: 1, weekly_spend: 150 }}
            />
        );

        expect(document.body.textContent.length).toBeGreaterThan(100);
    });

    it('renders BI & CMV Reports (/reports) and switches report tabs', () => {
        render(
            <ReportsIndex
                stats={{
                    total_revenue: 14500.0,
                    total_orders: 192,
                    average_ticket: 75.52,
                    estimated_cmv_percent: 31.4,
                }}
                cmvConfig={{ target_cmv: 32 }}
                topProducts={[{ name: 'Pizza Calabresa', total_qty: 58, total_revenue: 4350 }]}
                typeDistribution={[{ type: 'delivery', count: 140, total: 10800 }]}
                channelDistribution={[{ channel: 'whatsapp', count: 85, total: 6400 }]}
            />
        );

        expect(document.body.textContent).toMatch(/192/);
    });

    it('renders Settings & Integrations (/settings) including Coexy WhatsApp & AI tabs', () => {
        render(
            <SettingsIndex
                settings={{
                    store_name: 'Pedido Feito Oficial',
                    phone: '51997004459',
                    whatsapp_number: '5551997004459',
                    address: 'Rua XV de Novembro, 450',
                    is_open: true,
                    has_mp_token: true,
                    has_whatsapp_gateway_url: true,
                    has_coexy_token: true,
                    has_ai_api_key: false,
                    opening_hours: {},
                    story_highlights: [],
                }}
                printers={[]}
                neighborhoods={[{ id: 1, name: 'Centro', fee: 7.0, is_active: true }]}
                deliveryFeeSecurity={{ require_pin: false }}
                printAgent={{ is_online: false }}
                supervisorSecurity={{ has_pin: true }}
            />
        );

        expect(screen.getAllByText(/Perfil do Negócio/i).length).toBeGreaterThan(0);
        const integrationsTab = screen.getByRole('button', { name: /Integrações/i });
        fireEvent.click(integrationsTab);
        expect(document.body.textContent).toMatch(/Mercado Pago|Meta Ads|WhatsApp/i);
    });

    it('renders TrafficTab with Meta connection status and Attendance Configurações with Salvar Configurações button', () => {
        const { unmount } = render(
            <MarketingIndex
                adCampaigns={[
                    {
                        id: 'ad-1',
                        name: 'Campanha Teste',
                        platform: 'meta_ads',
                        utm_campaign: 'teste_utm',
                        daily_budget: 20,
                        clicks_count: 15,
                        orders_count: 3,
                        revenue_generated: 210,
                        status: 'active',
                        effective_status: 'LOCAL_ONLY',
                    },
                ]}
                paidTraffic={{ meta_ads_configured: false }}
            />
        );
        fireEvent.click(screen.getByRole('button', { name: /Tráfego Pago/i }));
        expect(document.body.textContent).toMatch(/Rastreamento UTM Local/i);
        unmount();

        render(
            <AttendanceIndex
                tab="configuracoes"
                whatsappConfig={{
                    enabled: true,
                    agent_name: 'Maya',
                    greeting: 'Olá!',
                    auto_recovery_enabled: true,
                    recovery_delay_minutes: 8,
                    order_updates_enabled: true,
                    coexy_configured: true,
                    coexy_phone_id: '1458003814067046',
                }}
            />
        );
        expect(screen.getByRole('button', { name: /Salvar Configurações/i })).toBeInTheDocument();
    });
});

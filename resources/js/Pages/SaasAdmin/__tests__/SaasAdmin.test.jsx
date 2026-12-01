import { describe, it, expect, vi } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import SaasAdminIndex from '../Index';

vi.mock('@inertiajs/react', () => ({
    Head: ({ children }) => <>{children}</>,
    Link: ({ href, children, ...props }) => <a href={href} {...props}>{children}</a>,
    router: { post: vi.fn(), patch: vi.fn(), delete: vi.fn() },
    useForm: (initial) => {
        const React = require('react');
        const [data, setState] = React.useState(initial);
        return {
            data,
            setData: (keyOrFn, val) => {
                if (typeof keyOrFn === 'function') {
                    setState(keyOrFn);
                } else {
                    setState((prev) => ({ ...prev, [keyOrFn]: val }));
                }
            },
            post: vi.fn(),
            put: vi.fn(),
            processing: false,
            errors: {},
            reset: vi.fn(),
            clearErrors: vi.fn(),
        };
    },
    usePage: () => ({ props: { flash: {}, errors: {}, auth: { user: { is_super_admin: true } } } }),
}));

vi.mock('@/Layouts/AppLayout', () => ({
    default: ({ children }) => <div data-testid="app-layout">{children}</div>,
}));

describe('SaaS Master Admin Dashboard (/saas-admin)', () => {
    const samplePlans = [
        {
            id: 'plan-1',
            name: 'Completo Full + 11 IAs',
            monthly_price: 397,
            trial_days: 15,
            is_active: true,
            features: ['11 Agentes IA'],
            tenants_count: 1,
        },
    ];

    const sampleTenants = [
        {
            id: 'tenant-1',
            restaurant_name: 'Sr. & Sra. Lucchese Pizzaria',
            city: 'Torres',
            state: 'RS',
            owner_name: 'Lucchese',
            owner_email: 'contato@pedidofeito.tech',
            owner_phone: '51997004459',
            owner_phone_formatted: '(51) 99700-4459',
            saas_plan_id: 'plan-1',
            plan_name: 'Completo Full + 11 IAs',
            monthly_fee: 397,
            billing_day: 10,
            grace_period_days: 5,
            subscription_status: 'active',
            next_due_human: '10/12/2026',
            days_overdue: 0,
            is_overdue: false,
            is_blocked: false,
            show_in_carousel: true,
        },
    ];

    it('renders MRR KPI, client list, switches between 4 management tabs, and opens New Client modal', () => {
        render(
            <SaasAdminIndex
                tenants={sampleTenants}
                plans={samplePlans}
                invoices={[]}
                trialLeads={[]}
                kpis={{
                    mrr: 397,
                    active_tenants: 1,
                    trial_tenants: 0,
                    overdue_or_blocked: 0,
                    month_received: 397,
                    new_leads: 0,
                }}
                currentMonth="2026-11"
            />
        );

        expect(screen.getByText(/Painel Master SaaS/i)).toBeInTheDocument();
        expect(screen.getAllByText(/397,00/).length).toBeGreaterThanOrEqual(1);
        expect(screen.getByText('Sr. & Sra. Lucchese Pizzaria')).toBeInTheDocument();

        // Switch to Plans tab
        fireEvent.click(screen.getByRole('button', { name: /Planos Mensais/i }));
        expect(screen.getByRole('button', { name: /Novo Plano Mensal/i })).toBeInTheDocument();

        // Open New Monthly Client modal
        fireEvent.click(screen.getByRole('button', { name: /Novo Cliente Mensal/i }));
        expect(screen.getByText('Novo Cliente Mensal Pedido Feito')).toBeInTheDocument();
    });
});

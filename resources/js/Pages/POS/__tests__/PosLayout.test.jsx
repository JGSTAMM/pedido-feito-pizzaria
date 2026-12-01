import { describe, it, expect, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import PosIndex from '../Index';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...props }) => (
        <a href={href} {...props}>{children}</a>
    ),
    router: { post: vi.fn() },
    usePage: () => ({
        url: '/pos',
        props: {
            flash: {},
            auth: { user: { name: 'Admin', role: 'admin' } },
            storeSetting: { is_open: true, high_demand_active: false },
        },
    }),
}));

vi.mock('@/Layouts/AppLayout', () => ({
    default: ({ topBar, children }) => (
        <div data-testid="layout-shell" className="flex flex-col h-screen">
            {topBar}
            <div data-testid="page-slot" className="flex-1 flex flex-col min-h-0 overflow-y-auto">
                {children}
            </div>
        </div>
    ),
}));

describe('POS / PDV Layout Height & Contextual Cash Register Actions', () => {
    it('renders full-height flex container without clipping and shows Abrir Caixa button when closed', () => {
        const { container } = render(<PosIndex cashRegister={null} />);

        const pageSlot = screen.getByTestId('page-slot');
        expect(pageSlot.firstChild.className).toContain('flex-1');
        expect(pageSlot.firstChild.className).toContain('min-h-0');

        expect(screen.getAllByText('Caixa Fechado').length).toBeGreaterThanOrEqual(2);
        expect(screen.getByText('Abrir Caixa').closest('a')).toHaveAttribute('href', '/cash-register');
        expect(screen.getByText('Abrir Caixa Agora').closest('a')).toHaveAttribute('href', '/cash-register');
        expect(screen.queryByText('Fechar Caixa')).not.toBeInTheDocument();
        expect(container).toBeTruthy();
    });

    it('shows Fechar Caixa button when cash register is open', () => {
        render(
            <PosIndex
                cashRegister={{
                    id: 'cr-1',
                    opening_balance: 100,
                    order_count: 2,
                    total_in_drawer: 220,
                }}
            />
        );

        expect(screen.getByText('Caixa Aberto')).toBeInTheDocument();
        expect(screen.getByText('Fechar Caixa').closest('a')).toHaveAttribute('href', '/cash-register');
    });
});

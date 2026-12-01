import { describe, it, expect, vi } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import AppLayout from '../AppLayout';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...props }) => <a href={href} {...props}>{children}</a>,
    router: { post: vi.fn(), visit: vi.fn() },
    usePage: () => ({
        url: '/orders',
        props: {
            auth: {
                user: {
                    id: 'u-1',
                    name: 'Admin',
                    role: 'admin',
                    is_super_admin: true,
                },
            },
            storeSetting: {
                store_name: 'Pedido Feito',
                is_open: true,
                high_demand_active: false,
                whatsapp_phone_number: '51997004459',
            },
        },
    }),
}));

vi.mock('@/hooks/useI18n', () => ({
    default: () => ({
        t: (key) => key,
    }),
}));

describe('Compact Day-to-Day Sidebar (AppLayout)', () => {
    it('renders Bia Gestora first followed by daily operational pages in exact order', () => {
        const { container } = render(
            <AppLayout>
                <div>Page Content</div>
            </AppLayout>
        );

        const navText = container.querySelector('nav')?.textContent || '';
        const orderedLabels = [
            'Bia Gestora',
            'Gestor de pedidos',
            'PDV / Balcão',
            'Mapa de Salão',
            'Caixa & Financeiro',
            'Editor de cardápio',
            'Atendimento',
            'Relatórios',
            'Marketing & Cupons',
            'Administrar loja',
            'Clientes SaaS',
        ];

        let lastPos = -1;
        for (const label of orderedLabels) {
            const pos = navText.indexOf(label);
            expect(pos).toBeGreaterThan(lastPos);
            lastPos = pos;
        }

        expect(screen.getByText(/Pixirica Tecnologias/i)).toBeInTheDocument();
    });

    it('enforces single-accordion behavior so only one submenu stays open at a time', () => {
        render(
            <AppLayout>
                <div>Page Content</div>
            </AppLayout>
        );

        // Open Caixa & Financeiro
        fireEvent.click(screen.getByRole('button', { name: /Caixa & Financeiro/i }));
        expect(screen.getByText('Caixa do Dia')).toBeInTheDocument();

        // Open Relatórios -> Caixa & Financeiro closes automatically
        fireEvent.click(screen.getByRole('button', { name: /Relatórios/i }));
        expect(screen.getByText('Vendas & Lucro')).toBeInTheDocument();
        expect(screen.queryByText('Caixa do Dia')).not.toBeInTheDocument();
    });
});

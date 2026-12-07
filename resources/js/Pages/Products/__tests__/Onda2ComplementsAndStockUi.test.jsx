import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import ProductComplementModal from '@/Components/ProductComplementModal';
import ProductsIndex from '../Index';
import BannersPage from '../Banners';

vi.mock('@inertiajs/react', () => ({
    Head: ({ children }) => <>{children}</>,
    Link: ({ href, children, ...props }) => <a href={href} {...props}>{children}</a>,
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
        url: '/products',
        props: {
            auth: { user: { id: 1, name: 'Admin', role: 'admin', is_super_admin: false } },
            storeSetting: { store_name: 'Pedido Feito', is_open: true, cashback_enabled: false },
            subscriptionWarning: null,
            flash: {},
        },
    }),
}));

describe('Onda 2 — Complementos, Estoque, Horários e Banners', () => {
    beforeEach(() => {
        vi.clearAllMocks();
    });

    it('validates single, multiple and summable complement groups and computes exact total in ProductComplementModal', () => {
        const onConfirm = vi.fn();
        const product = {
            id: 'prod-acai',
            name: 'Açaí 500ml',
            category: 'Açaí',
            price: 20,
            complement_groups: [
                {
                    id: 'grp-base',
                    title: 'Tipo de Creme',
                    selection_type: 'single',
                    min_qty: 1,
                    max_qty: 1,
                    options: [
                        { id: 'opt-trad', name: 'Açaí Tradicional', price: 0 },
                        { id: 'opt-cupu', name: 'Creme de Cupuaçu', price: 3 },
                    ],
                },
                {
                    id: 'grp-top',
                    title: 'Adicionais Somáveis',
                    selection_type: 'summable',
                    min_qty: 0,
                    max_qty: 3,
                    options: [
                        { id: 'opt-nut', name: 'Nutella', price: 5, max_qty_per_option: 2 },
                    ],
                },
            ],
        };

        render(
            <ProductComplementModal
                isOpen={true}
                onClose={vi.fn()}
                product={product}
                onConfirm={onConfirm}
            />
        );

        const submitBtn = screen.getByRole('button', { name: /Complete os itens obrigatórios/i });
        expect(submitBtn).toBeDisabled();

        // Select required single option (+R$ 3,00)
        fireEvent.click(screen.getByText('Creme de Cupuaçu'));
        // Add 2x Nutella (+R$ 10,00)
        const addNutBtn = screen.getByRole('button', { name: /Adicionar Nutella/i });
        fireEvent.click(addNutBtn);
        fireEvent.click(addNutBtn);

        const readyBtn = screen.getByRole('button', { name: /Adicionar ao pedido/i });
        expect(readyBtn).not.toBeDisabled();
        expect(readyBtn.textContent).toContain('33,00');

        fireEvent.click(readyBtn);
        expect(onConfirm).toHaveBeenCalledTimes(1);
        expect(onConfirm.mock.calls[0][0].unitPrice).toBe(33);
        expect(onConfirm.mock.calls[0][0].selectedComplements).toHaveLength(2);
    });

    it('switches Products tabs (Complementos & Estoque), filters low/out stock, and renders Banners top/library', () => {
        const products = [
            { id: 'p1', name: 'Burger Casa', category: 'Burgers', price: 30, track_stock: true, stock_quantity: 2, stock_alert_threshold: 5, is_out_of_stock: false, complement_group_ids: ['g1'] },
            { id: 'p2', name: 'Pudim Caseiro', category: 'Sobremesas', price: 12, track_stock: true, stock_quantity: 0, stock_alert_threshold: 2, is_out_of_stock: true, complement_group_ids: [] },
        ];
        const complementGroups = [
            {
                id: 'g1',
                title: 'Molhos Extras',
                selection_type: 'multiple',
                min_qty: 0,
                max_qty: 2,
                status: 'active',
                options: [{ id: 'o1', name: 'Barbecue', price: 2 }],
                products: [{ id: 'p1', name: 'Burger Casa' }],
            },
        ];

        render(<ProductsIndex products={products} complementGroups={complementGroups} />);

        fireEvent.click(screen.getByRole('button', { name: /Complementos \(1\)/i }));
        expect(screen.getByText('Molhos Extras')).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: /^Estoque$/i }));
        fireEvent.click(screen.getByRole('button', { name: /Zerado \/ Em falta/i }));
        expect(screen.getByText('Pudim Caseiro')).toBeInTheDocument();
        expect(screen.queryByText('Burger Casa')).not.toBeInTheDocument();

        render(
            <BannersPage
                banners={[
                    { id: 'b1', product_id: 'p1', title: 'Promo Burger', image_url: '/b1.jpg', is_active: true, price: 30 },
                    { id: 'b2', product_id: 'p2', title: 'Promo Pudim', image_url: '/b2.jpg', is_active: false, price: 12 },
                ]}
                products={products}
            />
        );
        expect(screen.getByText('1/3 ativos no topo')).toBeInTheDocument();
        expect(screen.getByText(/Biblioteca de Banners \(1\)/i)).toBeInTheDocument();
    });
});

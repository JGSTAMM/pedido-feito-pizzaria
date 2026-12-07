import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import axios from 'axios';
import ProductsIndex from '../Index';
import RecipeEditorSection from '../Components/RecipeEditorSection';

vi.mock('axios', () => ({
    default: { post: vi.fn(), get: vi.fn() },
    post: vi.fn(),
    get: vi.fn(),
}));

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

describe('Onda 3 — Insumos, Consumo Teórico, NF-e XML e Ficha Técnica com IA', () => {
    beforeEach(() => {
        vi.clearAllMocks();
    });

    it('renders Insumos & Consumo tabs and opens NF-e XML import modal', () => {
        const ingredients = [
            {
                id: 'ing-1',
                name: 'Queijo Mussarela',
                kind: 'purchased',
                unit: 'kg',
                unit_cost: 40,
                unit_cost_cents: 4000,
                prep_loss_percent: 20,
            },
        ];
        const consumption = {
            days: 30,
            total_estimated_cost_brl: 120.5,
            items: [
                {
                    ingredient_id: 'ing-1',
                    name: 'Queijo Mussarela',
                    unit: 'kg',
                    total_quantity: 2.5,
                    unit_cost_brl: 40,
                    estimated_cost_brl: 120.5,
                    orders_hits: 8,
                },
            ],
            warnings: [],
        };

        render(
            <ProductsIndex
                products={[]}
                ingredients={ingredients}
                cmvSummary={{ configured_items_count: 1, average_cmv_percent: 28.5, incompatible_items_count: 0, products: {} }}
                theoreticalConsumption={consumption}
            />
        );

        fireEvent.click(screen.getByRole('button', { name: /Insumos \(1\)/i }));
        expect(screen.getByText('Queijo Mussarela')).toBeInTheDocument();
        expect(screen.getByText(/28.5%/i)).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: /Importar NF-e \(XML\)/i }));
        expect(screen.getByText(/Importar Nota Fiscal Eletrônica/i)).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: /^Consumo$/i }));
        expect(screen.getByText(/Consumo Teórico de Insumos/i)).toBeInTheDocument();
        expect(screen.getByText(/2\.500 kg/i)).toBeInTheDocument();
    });

    it('calculates CMV, detects unit incompatibility, and loads AI recipe suggestion', async () => {
        axios.post.mockResolvedValueOnce({
            data: {
                ok: true,
                source: 'heuristic',
                items: [{ ingredient_id: 'ing-1', quantity: 0.25, unit: 'kg' }],
            },
        });

        const ingredients = [
            { id: 'ing-1', name: 'Mussarela', unit: 'kg', unit_cost: 40, prep_loss_percent: 0 },
        ];

        const { container } = render(
            <RecipeEditorSection
                recipeableType="product"
                recipeableId="prod-1"
                itemName="Calzone Mussarela"
                salePrice={50}
                ingredients={ingredients}
                initialEvaluation={{
                    items: [{ ingredient_id: 'ing-1', quantity: 200, unit: 'ml' }],
                }}
            />
        );

        // Incompatible unit warning shown immediately when ml is paired with kg ingredient
        expect(screen.getByText(/Incompatibilidade de unidade detectada/i)).toBeInTheDocument();

        // Trigger AI suggestion to replace with valid kg unit (0.25 kg * R$40 = R$10 -> CMV 20%)
        fireEvent.click(screen.getByRole('button', { name: /Sugerir Ficha com IA/i }));

        await waitFor(() => {
            expect(axios.post).toHaveBeenCalledWith('/products/recipes/suggest-ai', expect.objectContaining({
                recipeable_type: 'product',
                recipeable_id: 'prod-1',
            }));
            expect(container.textContent).toContain('CMV: 20%');
            expect(screen.getByRole('button', { name: /Está tudo certo \(Salvar Ficha\)/i })).toBeInTheDocument();
        });
    });
});

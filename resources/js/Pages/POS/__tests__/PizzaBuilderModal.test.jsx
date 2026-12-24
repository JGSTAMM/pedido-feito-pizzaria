import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, within } from '@testing-library/react';
import PizzaBuilderModal from '../PizzaBuilderModal';

vi.mock('@/hooks/useI18n', () => {
    const mock = () => ({
        t: (key) => key,
    });
    return {
        default: mock,
        useI18n: mock,
    };
});

const SAMPLE_SIZES = [
    { id: 'size-g', name: 'Grande', slices: 12, max_flavors: 3, is_broto: false },
];

const SAMPLE_FLAVORS = [
    {
        id: 'fl-calabresa',
        name: 'Calabresa Especial',
        price: 75,
        flavor_category: 'salgada',
        ingredients: 'Molho sugo, Mussarela, Calabresa fatiada e cebola',
    },
    {
        id: 'fl-choc-confete',
        name: 'Chocolate Preto com Confetes Coloridos',
        price: 80,
        flavor_category: 'doce',
        ingredients: 'Chocolate ao leite derretido, confetes M&M e leite condensado',
    },
    {
        id: 'fl-choc-morango',
        name: 'Chocolate Branco com Morangos Frescos',
        price: 85,
        flavor_category: 'doce',
        ingredients: 'Chocolate branco cremoso e morangos selecionados',
    },
];

describe('PizzaBuilderModal — Full Flavor Names & Info Tracking', () => {
    it('renders full long flavor names without truncate in 1-column mobile grid and shows ingredient previews', () => {
        render(
            <PizzaBuilderModal
                isOpen={true}
                onClose={vi.fn()}
                onConfirm={vi.fn()}
                pizzaSizes={SAMPLE_SIZES}
                pizzaFlavors={SAMPLE_FLAVORS}
                borderOptions={[]}
            />
        );

        fireEvent.click(screen.getByText('Grande'));

        const chocTitle = screen.getByText('Chocolate Preto com Confetes Coloridos');
        expect(chocTitle).toBeInTheDocument();
        expect(chocTitle.className).not.toContain('truncate');
        expect(chocTitle.className).toContain('break-words');

        const gridContainer = chocTitle.closest('.grid');
        expect(gridContainer?.className).toContain('grid-cols-1');

        expect(screen.getByText(/Chocolate ao leite derretido, confetes M&M/i)).toBeInTheDocument();
    });

    it('filters flavors by ingredient search, clears search, and supports Salgadas/Doces quick tabs', () => {
        render(
            <PizzaBuilderModal
                isOpen={true}
                onClose={vi.fn()}
                onConfirm={vi.fn()}
                pizzaSizes={SAMPLE_SIZES}
                pizzaFlavors={SAMPLE_FLAVORS}
                borderOptions={[]}
            />
        );

        fireEvent.click(screen.getByText('Grande'));

        const searchInput = screen.getByPlaceholderText('Buscar sabor ou ingrediente...');
        fireEvent.change(searchInput, { target: { value: 'morangos' } });

        expect(screen.getByText('Chocolate Branco com Morangos Frescos')).toBeInTheDocument();
        expect(screen.queryByText('Calabresa Especial')).not.toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: 'Limpar busca de sabor' }));
        expect(screen.getByText('Calabresa Especial')).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: 'Doces' }));
        expect(screen.queryByText('Calabresa Especial')).not.toBeInTheDocument();
        expect(screen.getByText('Chocolate Preto com Confetes Coloridos')).toBeInTheDocument();
    });

    it('highlights inspected flavor card and (i) button without Visto badge and lets waiter select directly from (i)', () => {
        render(
            <PizzaBuilderModal
                isOpen={true}
                onClose={vi.fn()}
                onConfirm={vi.fn()}
                pizzaSizes={SAMPLE_SIZES}
                pizzaFlavors={SAMPLE_FLAVORS}
                borderOptions={[]}
            />
        );

        fireEvent.click(screen.getByText('Grande'));

        // Open (i) on first chocolate flavor and close without selecting
        fireEvent.click(screen.getByRole('button', { name: 'Ver ingredientes de Chocolate Preto com Confetes Coloridos' }));
        const infoModal = screen.getByRole('button', { name: 'Fechar detalhes' }).closest('.bg-surface');
        expect(within(infoModal).getByText('R$ 80,00')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: /Selecionar este sabor/i })).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: 'Fechar' }));

        const firstCard = screen.getByText('Chocolate Preto com Confetes Coloridos').closest('[data-flavor-card="fl-choc-confete"]');
        expect(firstCard?.textContent).not.toContain('Visto');
        expect(firstCard?.className).toContain('ring-2');
        expect(firstCard?.className).toContain('bg-primary/10');
        expect(screen.getByRole('button', { name: 'Ver ingredientes de Chocolate Preto com Confetes Coloridos' }).className).toContain('text-primary');

        // Open (i) on second flavor and select directly from inside the info modal
        fireEvent.click(screen.getByRole('button', { name: 'Ver ingredientes de Chocolate Branco com Morangos Frescos' }));
        fireEvent.click(screen.getByRole('button', { name: /Selecionar este sabor/i }));

        // Customization step opens immediately for that flavor
        expect(screen.getByRole('button', { name: /Confirmar Sabor/i })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Confirmar Sabor/i }));

        // Flavor is added to selected chips (count = 1/3)
        expect(screen.getByText('1/3')).toBeInTheDocument();
    });

    it('allows selecting the same flavor multiple times (2/3 + 1/3) and emits consolidated fractions and all flavor_ids', () => {
        const onConfirm = vi.fn();

        render(
            <PizzaBuilderModal
                isOpen={true}
                onClose={vi.fn()}
                onConfirm={onConfirm}
                pizzaSizes={SAMPLE_SIZES}
                pizzaFlavors={SAMPLE_FLAVORS}
                borderOptions={[]}
            />
        );

        // Step 1: Select Grande (max 3 flavors)
        fireEvent.click(screen.getByText('Grande'));

        // Select 1st part: Calabresa Especial (opens customization -> Confirmar Sabor)
        fireEvent.click(screen.getByText('Calabresa Especial'));
        fireEvent.click(screen.getByRole('button', { name: /Confirmar Sabor/i }));
        expect(screen.getByText('1/3')).toBeInTheDocument();

        // Add 2nd part of Calabresa Especial via 1-tap (+) stepper button on the card
        fireEvent.click(screen.getByRole('button', { name: 'Adicionar mais uma parte de Calabresa Especial' }));
        expect(screen.getByText('2/3')).toBeInTheDocument();
        expect(screen.getByText('2x')).toBeInTheDocument();

        // Add 3rd part: Chocolate Preto com Confetes Coloridos
        fireEvent.click(screen.getByText('Chocolate Preto com Confetes Coloridos'));
        fireEvent.click(screen.getByRole('button', { name: /Confirmar Sabor/i }));
        expect(screen.getByText('3/3')).toBeInTheDocument();

        // Live preview shows consolidated fractions
        expect(screen.getByText(/Divisão da pizza: 2\/3 Calabresa Especial \+ 1\/3 Chocolate Preto com Confetes Coloridos/i)).toBeInTheDocument();

        // Removing 1 part via (-) leaves 1x Calabresa (does NOT erase all parts)
        fireEvent.click(screen.getByRole('button', { name: 'Remover uma parte de Calabresa Especial' }));
        expect(screen.getByText('2/3')).toBeInTheDocument();
        const calabresaCard = document.querySelector('[data-flavor-card="fl-calabresa"]');
        expect(within(calabresaCard).getByText('1x')).toBeInTheDocument();

        // Add back the 2nd part of Calabresa via (+)
        fireEvent.click(screen.getByRole('button', { name: 'Adicionar mais uma parte de Calabresa Especial' }));
        expect(screen.getByText('3/3')).toBeInTheDocument();

        // Step 3: Summary shows 2/3 and 1/3 cleanly
        fireEvent.click(screen.getByRole('button', { name: /Avançar/i }));
        expect(screen.getByText('2/3')).toBeInTheDocument();
        expect(screen.getByText('1/3')).toBeInTheDocument();

        // Confirm pizza
        fireEvent.click(screen.getByRole('button', { name: /Adicionar/i }));

        expect(onConfirm).toHaveBeenCalledTimes(1);
        const emitted = onConfirm.mock.calls[0][0];
        expect(emitted.flavor_ids).toEqual(['fl-calabresa', 'fl-choc-confete', 'fl-calabresa']);
        expect(emitted.description).toBe('2/3 Calabresa Especial, 1/3 Chocolate Preto com Confetes Coloridos');
        expect(emitted.price).toBe(80);
    });

    it('renders out-of-stock flavors with Em falta notice, blocks selection on card and inside (i) modal', () => {
        const onConfirm = vi.fn();
        const flavorsWithOutOfStock = [
            ...SAMPLE_FLAVORS,
            {
                id: 'fl-camarao-4q',
                name: 'Camarão ao 4 Queijos',
                price: 135,
                flavor_category: 'salgada',
                ingredients: 'Camarão, Provolone, Gorgonzola, Catupiry',
                is_available: false,
                is_out_of_stock: true,
            },
        ];

        render(
            <PizzaBuilderModal
                isOpen={true}
                onClose={vi.fn()}
                onConfirm={onConfirm}
                pizzaSizes={SAMPLE_SIZES}
                pizzaFlavors={flavorsWithOutOfStock}
                borderOptions={[]}
            />
        );

        fireEvent.click(screen.getByText('Grande'));

        const card = screen.getByText('Camarão ao 4 Queijos').closest('[data-flavor-card="fl-camarao-4q"]');
        expect(card).toHaveAttribute('data-out-of-stock', 'true');
        expect(within(card).getByText(/^Em falta$/i)).toBeInTheDocument();
        expect(within(card).getByText(/Sabor em falta/i)).toBeInTheDocument();

        const selectBtn = screen.getByText('Camarão ao 4 Queijos').closest('button');
        expect(selectBtn).toBeDisabled();
        fireEvent.click(selectBtn);
        expect(screen.queryByRole('button', { name: /Confirmar Sabor/i })).not.toBeInTheDocument();

        // Waiter can still inspect ingredients via (i), but cannot select from inside the modal
        fireEvent.click(screen.getByRole('button', { name: 'Ver ingredientes de Camarão ao 4 Queijos' }));
        const infoModal = screen.getByRole('button', { name: 'Fechar detalhes' }).closest('.bg-surface');
        expect(within(infoModal).getByRole('button', { name: /Sabor em falta — Indisponível/i })).toBeDisabled();
        expect(within(infoModal).queryByRole('button', { name: /Selecionar este sabor/i })).not.toBeInTheDocument();
    });
});

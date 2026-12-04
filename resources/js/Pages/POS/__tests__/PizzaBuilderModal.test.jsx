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
});

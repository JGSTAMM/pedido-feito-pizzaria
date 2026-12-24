import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import CatalogList from '../CatalogList';

describe('CatalogList — Out-of-stock pizza flavors', () => {
    it('shows disabled flavor with Em falta warning and prevents clicking/selecting it', () => {
        const onOpenFlavorDetail = vi.fn();
        const categories = [
            {
                id: 'pizza-tradicional',
                name: 'Tradicionais',
                isPizzaFlavorGroup: true,
                products: [
                    {
                        id: 'fl-calabresa',
                        name: 'Calabresa',
                        price: 85,
                        type: 'pizza_flavor',
                        ingredients: 'Calabresa e orégano',
                        is_available: true,
                        is_out_of_stock: false,
                    },
                    {
                        id: 'fl-camarao',
                        name: 'Camarão ao 4 Queijos',
                        price: 135,
                        type: 'pizza_flavor',
                        ingredients: 'Camarão e quatro queijos',
                        is_available: false,
                        is_out_of_stock: true,
                    },
                ],
            },
        ];

        render(
            <CatalogList
                filteredCategories={categories}
                t={(key) => key}
                formatCurrency={(val) => `R$ ${Number(val).toFixed(2).replace('.', ',')}`}
                onAddItem={vi.fn()}
                onOpenFlavorDetail={onOpenFlavorDetail}
                onOpenPizzaBuilder={vi.fn()}
            />
        );

        const outOfStockBtn = screen.getByRole('button', { name: /Camarão ao 4 Queijos/i });
        expect(outOfStockBtn).toBeDisabled();
        expect(outOfStockBtn.textContent).toContain('Em falta');
        expect(outOfStockBtn.textContent).toContain('Sabor em falta no momento');

        fireEvent.click(outOfStockBtn);
        expect(onOpenFlavorDetail).not.toHaveBeenCalled();

        const availableBtn = screen.getByRole('button', { name: /Calabresa/i });
        expect(availableBtn).not.toBeDisabled();
        fireEvent.click(availableBtn);
        expect(onOpenFlavorDetail).toHaveBeenCalledTimes(1);
    });
});

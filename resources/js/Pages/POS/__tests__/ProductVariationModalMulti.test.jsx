import React from 'react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, renderHook, act } from '@testing-library/react';
import ProductVariationModal from '@/Pages/POS/ProductVariationModal';
import { useCart } from '@/Pages/CustomerMenu/hooks/useCart';

vi.mock('@/hooks/useI18n', () => ({
    default: () => ({
        t: (key) => {
            const map = {
                'digital_menu.catalog.select_variation_subtitle': 'Selecione uma ou mais opções',
                'digital_menu.catalog.add_variation_to_order': 'Adicionar ao Pedido',
                'digital_menu.catalog.observation_title': 'Observações',
                'digital_menu.catalog.observation_placeholder': 'Ex: Gelo e limão...',
            };
            return map[key] || '';
        },
        formatCurrency: (val) => `R$ ${Number(val || 0).toFixed(2).replace('.', ',')}`,
    }),
}));

const sampleBeverageProduct = {
    id: 'prod-refri-lata',
    type: 'product',
    name: 'Refrigerante Lata',
    category: 'Bebidas',
    price: 6,
    variations: [
        { name: 'Coca cola', price: 6 },
        { name: 'Fanta Guarana', price: 6 },
        { name: 'Sprite', price: 7.5 },
    ],
};

describe('ProductVariationModal (multi-beverage selection)', () => {
    it('allows selecting multiple beverage variations with distinct quantities in a single confirmation', () => {
        const onConfirm = vi.fn();
        render(
            <ProductVariationModal
                isOpen={true}
                onClose={vi.fn()}
                onConfirm={onConfirm}
                product={sampleBeverageProduct}
            />
        );

        // Tap + twice on Coca cola, once on Fanta Guarana, once on Sprite
        fireEvent.click(screen.getByLabelText('Adicionar Coca cola'));
        fireEvent.click(screen.getByLabelText('Adicionar Coca cola'));
        fireEvent.click(screen.getByLabelText('Adicionar Fanta Guarana'));
        fireEvent.click(screen.getByLabelText('Adicionar Sprite'));

        expect(screen.getByTestId('variation-qty-Coca cola').textContent).toBe('2');
        expect(screen.getByTestId('variation-qty-Fanta Guarana').textContent).toBe('1');
        expect(screen.getByTestId('variation-qty-Sprite').textContent).toBe('1');

        // Summary pills & dynamic CTA total (2*6 + 1*6 + 1*7.5 = 25.50)
        expect(screen.getByText('2x Coca cola')).toBeTruthy();
        expect(screen.getByText('1x Sprite')).toBeTruthy();
        const confirmBtn = screen.getByRole('button', { name: /Adicionar 4 itens • R\$ 25,50/i });
        expect(confirmBtn.disabled).toBe(false);

        // Add observation and remove Fanta Guarana via pill clear button
        fireEvent.change(screen.getByPlaceholderText('Ex: Gelo e limão...'), {
            target: { value: 'Com gelo e limão' },
        });
        fireEvent.click(screen.getByLabelText('Remover Fanta Guarana'));

        // Confirm remaining 3 items (2x Coca cola + 1x Sprite = R$ 19,50)
        fireEvent.click(screen.getByRole('button', { name: /Adicionar 3 itens • R\$ 19,50/i }));

        expect(onConfirm).toHaveBeenCalledTimes(1);
        expect(onConfirm).toHaveBeenCalledWith(
            sampleBeverageProduct,
            [
                { variation: { name: 'Coca cola', price: 6 }, quantity: 2 },
                { variation: { name: 'Sprite', price: 7.5 }, quantity: 1 },
            ],
            'Com gelo e limão'
        );
    });
});

describe('useCart (independent cart lines per beverage variation)', () => {
    beforeEach(() => {
        window.localStorage.clear();
    });

    it('keeps multiple variations of the same product_id independent for quantity update and removal', () => {
        const { result } = renderHook(() => useCart());

        act(() => {
            result.current.addItem({
                id: 'prod-refri-lata',
                product_id: 'prod-refri-lata',
                name: 'Refrigerante Lata (Coca cola)',
                price: 6,
                observation: 'Coca cola',
            }, 2);
            result.current.addItem({
                id: 'prod-refri-lata',
                product_id: 'prod-refri-lata',
                name: 'Refrigerante Lata (Sprite)',
                price: 7.5,
                observation: 'Sprite',
            }, 1);
        });

        expect(result.current.items).toHaveLength(2);
        expect(result.current.cartItemCount).toBe(3);
        expect(result.current.cartTotal).toBe(19.5);

        const cocaKey = result.current.items[0].cartKey;
        const spriteKey = result.current.items[1].cartKey;
        expect(cocaKey).not.toBe(spriteKey);

        // Updating Coca cola must NOT change Sprite
        act(() => {
            result.current.updateQuantity(cocaKey, 4);
        });
        expect(result.current.items.find((i) => i.cartKey === cocaKey).quantity).toBe(4);
        expect(result.current.items.find((i) => i.cartKey === spriteKey).quantity).toBe(1);

        // Removing Coca cola must NOT remove Sprite
        act(() => {
            result.current.removeItem(cocaKey);
        });
        expect(result.current.items).toHaveLength(1);
        expect(result.current.items[0].observation).toBe('Sprite');
        expect(result.current.items[0].quantity).toBe(1);
    });
});

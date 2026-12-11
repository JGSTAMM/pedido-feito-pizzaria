import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import TransferTableModal from '../components/TransferTableModal';

const mockPost = vi.fn();

vi.mock('@inertiajs/react', () => ({
    router: {
        post: (...args) => mockPost(...args),
    },
}));

const sourceTable = {
    id: 'table-2',
    name: 'Mesa 02',
    status: 'occupied',
    seats: 4,
    active_orders: [
        {
            id: 'ord-1',
            short_code: 'PF102',
            status: 'preparing',
            total: 94.0,
            items: [
                {
                    id: 'item-1',
                    quantity: 1,
                    name: 'Pizza Grande',
                    is_pizza: true,
                    flavor_names: ['Calabresa', 'Quatro Queijos'],
                    subtotal: 80.0,
                },
                {
                    id: 'item-2',
                    quantity: 1,
                    name: 'Coca-Cola 2L',
                    is_pizza: false,
                    flavor_names: [],
                    subtotal: 14.0,
                },
            ],
        },
    ],
};

const allTables = [
    sourceTable,
    { id: 'table-5', name: 'Mesa 05', status: 'occupied', seats: 4, active_orders: [] },
    { id: 'table-7', name: 'Mesa 07', status: 'free', seats: 6, active_orders: [] },
    { id: 'table-9', name: 'Mesa 09', status: 'free', seats: 2, active_orders: [] },
];

describe('TransferTableModal', () => {
    beforeEach(() => {
        mockPost.mockReset();
    });

    it('lists only free tables and hides occupied tables', () => {
        render(
            <TransferTableModal
                isOpen={true}
                onClose={vi.fn()}
                table={sourceTable}
                tables={allTables}
            />
        );

        expect(screen.getByText('Mesa 07')).toBeInTheDocument();
        expect(screen.getByText('Mesa 09')).toBeInTheDocument();
        expect(screen.queryByText('Mesa 05')).not.toBeInTheDocument();
        expect(screen.getByText(/Pedido em preparo/i)).toBeInTheDocument();
    });

    it('defaults to carrying all items and supports partial item-by-item selection + kitchen notice', () => {
        render(
            <TransferTableModal
                isOpen={true}
                onClose={vi.fn()}
                table={sourceTable}
                tables={allTables}
            />
        );

        // Select free destination table
        fireEvent.click(screen.getByText('Mesa 07'));

        // Uncheck only Coca-Cola 2L (leave Pizza Grande checked)
        const checkboxes = screen.getAllByRole('checkbox');
        // [0] master "Levar consumos", [1] Pizza Grande, [2] Coca-Cola 2L, [3] Imprimir aviso cozinha
        expect(checkboxes[0]).toBeChecked();
        expect(checkboxes[1]).toBeChecked();
        expect(checkboxes[2]).toBeChecked();
        expect(checkboxes[3]).not.toBeChecked();

        fireEvent.click(checkboxes[2]); // uncheck Coca-Cola 2L
        fireEvent.click(checkboxes[3]); // check kitchen notice

        expect(screen.getByText(/Levando 1 de 2 itens/i)).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: /Confirmar para Mesa 07/i }));

        expect(mockPost).toHaveBeenCalledTimes(1);
        expect(mockPost).toHaveBeenCalledWith(
            '/floor/table-2/transfer',
            {
                target_table_id: 'table-7',
                transfer_items: true,
                item_ids: ['item-1'],
                notify_kitchen: true,
            },
            expect.any(Object)
        );
    });

    it('unchecking master checkbox sends transfer_items=false with empty item_ids', () => {
        render(
            <TransferTableModal
                isOpen={true}
                onClose={vi.fn()}
                table={sourceTable}
                tables={allTables}
            />
        );

        fireEvent.click(screen.getByText('Mesa 09'));

        const masterCheckbox = screen.getAllByRole('checkbox')[0];
        fireEvent.click(masterCheckbox); // uncheck all items

        expect(screen.getByText(/Desmarcado: os consumos ficam na Mesa 02/i)).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: /Confirmar para Mesa 09/i }));

        expect(mockPost).toHaveBeenCalledWith(
            '/floor/table-2/transfer',
            {
                target_table_id: 'table-9',
                transfer_items: false,
                item_ids: [],
                notify_kitchen: false,
            },
            expect.any(Object)
        );
    });
});

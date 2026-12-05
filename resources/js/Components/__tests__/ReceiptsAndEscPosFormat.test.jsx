import React from 'react';
import { describe, it, expect, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import KitchenReceiptPrint from '@/Components/KitchenReceiptPrint';
import ReceiptPrint from '@/Components/ReceiptPrint';
import { formatKitchenTicket, formatBillTicket } from '../../../../print-agent/escpos-formatter.mjs';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        props: {
            storeSetting: {
                store_name: 'Sr & Sra Lucchese Pizzaria',
                receipt_header_1: 'Sr & Sra Lucchese',
                receipt_footer: 'Obrigado pela preferencia!',
            },
        },
    }),
}));

vi.mock('@/hooks/useI18n', () => ({
    default: () => ({
        locale: 'pt-BR',
        formatCurrency: (val) => `R$ ${Number(val || 0).toFixed(2).replace('.', ',')}`,
    }),
}));

const sampleOnlineTeleOrder = {
    id: 'order-tele-1',
    short_code: 'C0T0D',
    type: 'delivery',
    fulfillment_type: 'delivery',
    fulfillment_label: 'TELE',
    source_channel: 'digital_menu',
    is_online: true,
    is_paid: true,
    payment_status_label: 'PAGO (PIX ONLINE)',
    customer_name: 'Raquel',
    customer_phone: '51982415462',
    delivery_address: 'Av Itapeva, 316',
    delivery_complement: 'Apto 401',
    neighborhood: 'Centro',
    subtotal_amount: 210,
    delivery_fee: 12,
    total_amount: 222,
    items: [
        {
            quantity: 2,
            name: 'PIZZA GRANDE',
            is_pizza: true,
            is_beverage: false,
            size_name: 'Grande',
            flavor_names: ['Calabresa'],
            unit_price: 95,
            total_price: 190,
        },
        {
            quantity: 1,
            name: 'Coca-Cola 2L',
            is_pizza: false,
            is_beverage: true,
            unit_price: 20,
            total_price: 20,
        },
    ],
};

describe('ESC/POS Thermal Formatter (58mm & 80mm)', () => {
    it('formats online TELE kitchen comanda with values, online beverages sub-block, payment status and detachable motoboy stub LAST', () => {
        const payload = {
            short_code: 'C0T0D',
            order_type: 'delivery',
            fulfillment_label: 'TELE',
            table_name: 'TELE',
            is_online: true,
            customer_name: 'Raquel',
            customer_phone: '51982415462',
            is_paid: true,
            payment_status_label: 'PAGO (PIX ONLINE)',
            date: '05/12/2026',
            created_at: '18:30:00',
            items: [
                { quantity: 2, name: 'PIZZA GRANDE', flavor_names: ['Calabresa'], unit_price: 95, subtotal: 190 },
            ],
            beverages: [
                { quantity: 1, name: 'Coca-Cola 2L', unit_price: 20, subtotal: 20 },
            ],
            subtotal: 210,
            delivery_fee: 12,
            total: 222,
            delivery: {
                address: 'Av Itapeva, 316',
                complement: 'Apto 401',
                neighborhood: 'Centro',
            },
        };

        for (const width of ['58mm', '80mm']) {
            const text = formatKitchenTicket(payload, width).toString('latin1');
            expect(text).toContain('TELE');
            expect(text).not.toContain('BALCAO');
            expect(text).toContain('CLIENTE: RAQUEL');
            expect(text).toContain('FONE: 51982415462');
            expect(text).toContain('PAGO (PIX ONLINE)');
            expect(text).toContain('R$ 190,00');
            expect(text).toContain('BEBIDAS (CONFERENCIA):');
            expect(text).toContain('COCA-COLA 2L');
            expect(text).toContain('R$ 20,00');
            expect(text).toContain('TAXA ENTREGA');
            expect(text).toContain('R$ 222,00');

            // Motoboy address stub MUST be the last section after FIM DO PEDIDO
            const endIdx = text.indexOf('FIM DO PEDIDO');
            const stubIdx = text.indexOf('DESTACAR MOTOBOY');
            const addrIdx = text.indexOf('AV ITAPEVA, 316');
            expect(endIdx).toBeGreaterThan(-1);
            expect(stubIdx).toBeGreaterThan(endIdx);
            expect(addrIdx).toBeGreaterThan(stubIdx);
        }
    });

    it('formats online TELE bill ticket with address ONLY in the bottom detachable motoboy stub', () => {
        const text = formatBillTicket({
            store_name: 'Sr & Sra Lucchese',
            short_code: 'CASH1',
            order_type: 'delivery',
            fulfillment_label: 'TELE',
            table_name: 'TELE',
            customer_name: 'Carlos',
            customer_phone: '51999112233',
            is_paid: false,
            payment_status_label: 'NAO PAGO - COBRAR NA ENTREGA',
            change_amount: 250,
            items: [{ quantity: 1, name: 'PIZZA GRANDE', unit_price: 90, subtotal: 90 }],
            subtotal: 90,
            delivery_fee: 10,
            total: 100,
            is_order_bill: true,
            delivery: { address: 'Rua das Flores, 50', complement: '', neighborhood: 'Centro' },
        }, '58mm').toString('latin1');

        const footerIdx = text.indexOf('NAO E DOCUMENTO FISCAL');
        const stubIdx = text.indexOf('DESTACAR MOTOBOY');
        const addrIdx = text.indexOf('RUA DAS FLORES, 50');
        expect(footerIdx).toBeGreaterThan(-1);
        expect(stubIdx).toBeGreaterThan(footerIdx);
        expect(addrIdx).toBeGreaterThan(stubIdx);
        expect(text).toContain('COBRAR NA ENTREGA:');
        expect(text).toContain('R$ 100,00');
        expect(text).toContain('TROCO P/:');
    });
});

describe('Browser Thermal Receipts (KitchenReceiptPrint & ReceiptPrint)', () => {
    it('renders KitchenReceiptPrint for online TELE with values, beverages sub-block, payment status, and motoboy stub at the end', () => {
        render(<KitchenReceiptPrint order={sampleOnlineTeleOrder} paperWidth="58mm" />);

        expect(screen.getByText('TIPO: TELE')).toBeTruthy();
        expect(screen.getAllByText('CLIENTE: Raquel')).toHaveLength(2);
        expect(screen.getAllByText('FONE: 51982415462')).toHaveLength(2);
        expect(screen.getByText('PAGO (PIX ONLINE)')).toBeTruthy();
        expect(screen.getByText('BEBIDAS (CONFERÊNCIA):')).toBeTruthy();
        expect(screen.getByText('R$ 190,00')).toBeTruthy();
        expect(screen.getByText('R$ 222,00')).toBeTruthy();

        const stub = screen.getByTestId('motoboy-delivery-stub');
        expect(stub.textContent).toContain('DESTACAR MOTOBOY');
        expect(stub.textContent).toContain('Av Itapeva, 316');
        expect(stub.textContent).toContain('Centro');
    });

    it('renders KitchenReceiptPrint for online RETIRADA without BALCÃO and without motoboy stub', () => {
        const pickupOrder = {
            ...sampleOnlineTeleOrder,
            type: 'pickup',
            fulfillment_type: 'pickup',
            fulfillment_label: 'RETIRADA',
            delivery_address: null,
            delivery_complement: null,
            neighborhood: null,
            delivery_fee: 0,
            total_amount: 210,
            is_paid: false,
            payment_status_label: 'NÃO PAGO - COBRAR NO LOCAL',
        };

        render(<KitchenReceiptPrint order={pickupOrder} paperWidth="58mm" />);
        expect(screen.getByText('TIPO: RETIRADA')).toBeTruthy();
        expect(screen.getByText('NÃO PAGO - COBRAR NO LOCAL')).toBeTruthy();
        expect(screen.queryByTestId('motoboy-delivery-stub')).toBeNull();
    });

    it('renders ReceiptPrint for online TELE with PEDIDO TELE and detachable motoboy stub at the bottom', () => {
        render(<ReceiptPrint order={sampleOnlineTeleOrder} paperWidth="58mm" />);

        expect(screen.getByText('PEDIDO TELE')).toBeTruthy();
        expect(screen.getByText('PAGO (PIX ONLINE)')).toBeTruthy();
        const stub = screen.getByTestId('motoboy-delivery-stub');
        expect(stub.textContent).toContain('DESTACAR MOTOBOY');
        expect(stub.textContent).toContain('Av Itapeva, 316');
    });
});

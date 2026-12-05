<?php

namespace App\Application\Printing;

use App\Models\Order;

class OrderPrintPresenter
{
    /** @var array<int, string> */
    private const ONLINE_CHANNELS = [
        'digital_menu',
        'whatsapp',
        'whatsapp_ai',
        'ifood',
        '99food',
        'rappi',
        'instagram',
        'facebook',
    ];

    public static function isTableOrder(Order $order): bool
    {
        return $order->table_id !== null
            || in_array((string) $order->type, ['salon', 'dine_in'], true);
    }

    public static function isOnlineOrder(Order $order): bool
    {
        if (self::isTableOrder($order)) {
            return false;
        }

        if ((string) $order->type === 'delivery') {
            return true;
        }

        $channel = strtolower(trim((string) ($order->source_channel ?? '')));

        if ($channel === 'pos') {
            return false;
        }

        if (! empty($order->payment_method_online) || ! empty($order->external_order_id)) {
            return true;
        }

        // Legacy POS/counter orders created by a staff user before source_channel='pos' was set
        if ($order->user_id !== null && ($channel === '' || $channel === 'digital_menu')) {
            return false;
        }

        return $channel === '' || in_array($channel, self::ONLINE_CHANNELS, true);
    }

    /**
     * Normalized fulfillment key: 'salon' | 'delivery' | 'pickup' | 'counter'
     */
    public static function resolveFulfillmentType(Order $order): string
    {
        if (self::isTableOrder($order)) {
            return 'salon';
        }

        if ((string) $order->type === 'delivery') {
            return 'delivery';
        }

        return self::isOnlineOrder($order) ? 'pickup' : 'counter';
    }

    /**
     * Uppercase print/display label: 'MESA X' | 'SALÃO' | 'TELE' | 'RETIRADA' | 'BALCÃO'
     */
    public static function resolveFulfillmentLabel(Order $order): string
    {
        $tableName = $order->table?->name ? trim((string) $order->table->name) : '';
        if ($tableName !== '') {
            $upper = mb_strtoupper($tableName, 'UTF-8');

            return preg_match('/^MESA\b/u', $upper) ? $upper : 'MESA '.$upper;
        }

        return match (self::resolveFulfillmentType($order)) {
            'delivery' => 'TELE',
            'pickup' => 'RETIRADA',
            'salon' => 'SALÃO',
            default => 'BALCÃO',
        };
    }

    /**
     * Title-case UI label: 'Mesa X' | 'Salão' | 'Tele' | 'Retirada' | 'Balcão'
     */
    public static function resolveUiLabel(Order $order): string
    {
        $tableName = $order->table?->name ? trim((string) $order->table->name) : '';
        if ($tableName !== '') {
            return preg_match('/^mesa\b/i', $tableName) ? $tableName : 'Mesa '.$tableName;
        }

        return match (self::resolveFulfillmentType($order)) {
            'delivery' => 'Tele',
            'pickup' => 'Retirada',
            'salon' => 'Salão',
            default => 'Balcão',
        };
    }

    /**
     * @return array{
     *     is_paid: bool,
     *     status_label: string,
     *     method_label: string|null,
     *     payments: array<int, array{method: string, label: string, amount: float}>,
     *     change_amount: float
     * }
     */
    public static function resolvePaymentInfo(Order $order): array
    {
        $order->loadMissing('payments');

        $isPaid = $order->paid_at !== null
            || $order->online_payment_status === Order::ONLINE_PAYMENT_APPROVED
            || $order->status === Order::STATUS_PAID;

        $payments = $order->payments->map(fn ($p) => [
            'method' => (string) $p->method,
            'label' => self::translatePaymentMethod((string) $p->method),
            'amount' => round((float) $p->amount, 2),
        ])->values()->all();

        $methodLabel = null;
        if (! empty($order->payment_method_online)) {
            $methodLabel = self::translatePaymentMethod((string) $order->payment_method_online);
        } elseif (! empty($payments)) {
            $methodLabel = implode(' + ', array_unique(array_column($payments, 'label')));
        }

        $isDelivery = (string) $order->type === 'delivery';

        if ($isPaid) {
            $statusLabel = $methodLabel
                ? 'PAGO ('.mb_strtoupper($methodLabel, 'UTF-8').')'
                : 'PAGO';
        } else {
            $collectHint = $isDelivery ? 'COBRAR NA ENTREGA' : 'COBRAR NO LOCAL';
            $statusLabel = $methodLabel
                ? 'NÃO PAGO - '.$collectHint.' ('.mb_strtoupper($methodLabel, 'UTF-8').')'
                : 'NÃO PAGO - '.$collectHint;
        }

        return [
            'is_paid' => $isPaid,
            'status_label' => $statusLabel,
            'method_label' => $methodLabel,
            'payments' => $payments,
            'change_amount' => round((float) ($order->change_amount ?? 0), 2),
        ];
    }

    /**
     * Resolves exact financial totals without double-counting delivery_fee or discount on online orders.
     *
     * @return array{
     *     subtotal: float,
     *     delivery_fee: float,
     *     service_fee: float,
     *     discount: float,
     *     cashback_used: float,
     *     total: float
     * }
     */
    public static function resolveFinancialTotals(Order $order, ?float $overrideDiscount = null): array
    {
        $order->loadMissing('items');

        $grossStored = round((float) $order->total_amount, 2);
        $deliveryFee = round((float) ($order->delivery_fee ?? 0), 2);
        $serviceFee = round(($order->service_fee_amount ?? 0) / 100, 2);
        $storedDiscount = round(($order->discount_amount ?? 0) / 100, 2);
        $cashbackUsed = round(($order->cashback_used ?? 0) / 100, 2);
        $itemsSubtotal = round((float) $order->items->sum('subtotal'), 2);

        $isOnline = self::isOnlineOrder($order);

        if ($isOnline && $overrideDiscount === null) {
            // Online orders persist total_amount already including delivery_fee and subtracting discount & cashback
            $subtotal = $itemsSubtotal > 0
                ? $itemsSubtotal
                : round(max(0.0, $grossStored - $deliveryFee + $storedDiscount + $cashbackUsed), 2);

            $total = $grossStored > 0
                ? $grossStored
                : max(0.0, round($subtotal + $deliveryFee + $serviceFee - $storedDiscount - $cashbackUsed, 2));

            return [
                'subtotal' => $subtotal,
                'delivery_fee' => $deliveryFee,
                'service_fee' => $serviceFee,
                'discount' => $storedDiscount,
                'cashback_used' => $cashbackUsed,
                'total' => $total,
            ];
        }

        $effectiveDiscount = $overrideDiscount !== null
            ? max(0.0, round($overrideDiscount, 2))
            : $storedDiscount;

        $total = max(0.0, round($grossStored + $deliveryFee + $serviceFee - $effectiveDiscount - $cashbackUsed, 2));

        return [
            'subtotal' => $grossStored,
            'delivery_fee' => $deliveryFee,
            'service_fee' => $serviceFee,
            'discount' => $effectiveDiscount,
            'cashback_used' => $cashbackUsed,
            'total' => $total,
        ];
    }

    /**
     * @return array{address: string|null, complement: string|null, neighborhood: string|null}|null
     */
    public static function resolveDeliveryBlock(Order $order): ?array
    {
        if ((string) $order->type !== 'delivery') {
            return null;
        }

        $order->loadMissing('neighborhood');

        $address = $order->delivery_address ? trim((string) $order->delivery_address) : null;
        $complement = $order->delivery_complement ? trim((string) $order->delivery_complement) : null;
        $neighborhood = $order->neighborhood?->name ?? ($order->custom_neighborhood ? trim((string) $order->custom_neighborhood) : null);

        if ($address === null && $complement === null && $neighborhood === null) {
            return null;
        }

        return [
            'address' => $address,
            'complement' => $complement,
            'neighborhood' => $neighborhood,
        ];
    }

    public static function translatePaymentMethod(string $method): string
    {
        return match (strtolower(trim($method))) {
            'dinheiro', 'cash' => 'Dinheiro',
            'pix', 'pix_online' => 'PIX Online',
            'pix_balcao' => 'PIX (Balcão)',
            'credito', 'credit' => 'Crédito',
            'credito_online', 'credit_card' => 'Crédito Online',
            'debito', 'debit', 'debit_card' => 'Débito',
            default => ucfirst(str_replace('_', ' ', $method)),
        };
    }
}

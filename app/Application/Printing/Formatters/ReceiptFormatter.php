<?php

namespace App\Application\Printing\Formatters;

use App\Application\Printing\OrderItemClassifier;
use App\Application\Printing\OrderPrintPresenter;
use App\Models\Order;
use Mike42\Escpos\Printer;

class ReceiptFormatter
{
    protected int $paperWidth;

    public function __construct(int $paperWidth = 48)
    {
        $this->paperWidth = $paperWidth;
    }

    public function setPaperWidth(int $width): void
    {
        $this->paperWidth = $width;
    }

    protected function sanitizeSingleLine(?string $text, int $maxLength = 200): string
    {
        if ($text === null) {
            return '';
        }

        $cleaned = preg_replace('/[\r\n\t\x00-\x1F\x7F]+/u', ' ', $text) ?? '';
        $cleaned = trim(preg_replace('/\s+/u', ' ', $cleaned) ?? '');

        return mb_substr($cleaned, 0, $maxLength);
    }

    public function formatKitchenTicket(Printer $printer, Order $order): void
    {
        $order->loadMissing(['items.product', 'items.pizzaSize', 'items.flavors', 'table', 'neighborhood', 'payments']);

        $fulfillmentLabel = OrderPrintPresenter::resolveFulfillmentLabel($order);
        $paymentInfo = OrderPrintPresenter::resolvePaymentInfo($order);
        $totals = OrderPrintPresenter::resolveFinancialTotals($order);
        $deliveryBlock = OrderPrintPresenter::resolveDeliveryBlock($order);
        $isOnline = OrderPrintPresenter::isOnlineOrder($order);
        $shortCode = $order->short_code ?: strtoupper(substr((string) $order->id, 0, 5));

        // Header
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->setTextSize(2, 2);
        $printer->text("COMANDA #{$shortCode}\n");
        $printer->setTextSize(1, 1);
        $printer->setEmphasis(false);
        $printer->text(str_repeat('=', $this->paperWidth)."\n");

        if ($order->scheduled_for !== null) {
            $printer->setJustification(Printer::JUSTIFY_CENTER);
            $printer->setEmphasis(true);
            $printer->text('*** PRE-RESERVA: '.$order->scheduled_for->format('d/m H:i')." ***\n");
            $printer->setEmphasis(false);
        }

        // Fulfillment / Time info
        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $time = $order->created_at->format('H:i');
        $leftHeader = "Tipo: {$fulfillmentLabel}";
        $printer->setEmphasis(true);
        $printer->text($leftHeader.str_pad($time, max(1, $this->paperWidth - mb_strlen($leftHeader)), ' ', STR_PAD_LEFT)."\n");
        $printer->setEmphasis(false);

        if ($order->customer_name) {
            $printer->text('Cliente: '.$this->sanitizeSingleLine($order->customer_name, 80)."\n");
        }
        if ($order->customer_phone) {
            $printer->text('Fone: '.$this->sanitizeSingleLine($order->customer_phone, 40)."\n");
        }

        $printer->setEmphasis(true);
        $printer->text('Status: '.$this->sanitizeSingleLine($paymentInfo['status_label'], 80)."\n");
        $printer->setEmphasis(false);

        if ($paymentInfo['change_amount'] > 0) {
            $change = number_format($paymentInfo['change_amount'], 2, ',', '.');
            $printer->text("Troco p/: R$ {$change}\n");
        }

        $printer->text(str_repeat('-', $this->paperWidth)."\n");

        // Order items (kitchen + online beverages sub-block)
        $beverageItems = [];
        foreach ($order->items as $item) {
            $isPizza = in_array($item->type, ['pizza', 'pizza_custom'], true) || $item->pizzaSize !== null;
            $isBeverage = OrderItemClassifier::isBeverage(
                $isPizza,
                $item->product?->category,
                $item->product?->name,
                $item->description
            );

            if ($isBeverage) {
                if ($isOnline) {
                    $beverageItems[] = $item;
                }

                continue;
            }

            $this->printItemLineWithPrice($printer, $item);
        }

        if ($isOnline && ! empty($beverageItems)) {
            $printer->text(str_repeat('-', $this->paperWidth)."\n");
            $printer->setEmphasis(true);
            $printer->text("BEBIDAS (CONFERENCIA):\n");
            $printer->setEmphasis(false);
            foreach ($beverageItems as $bev) {
                $this->printItemLineWithPrice($printer, $bev);
            }
        }

        if (! empty($order->notes)) {
            $printer->text(str_repeat('-', $this->paperWidth)."\n");
            $printer->setEmphasis(true);
            $printer->text('OBS PEDIDO: '.$this->sanitizeSingleLine($order->notes, 200)."\n");
            $printer->setEmphasis(false);
        }

        // Totals on ALL tickets
        $this->printTotalsBlock($printer, $totals);

        // Footer
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->text(now()->format('d/m/Y H:i:s')."\n");
        $printer->text(str_repeat('=', $this->paperWidth)."\n");

        // Detachable delivery stub LAST for motoboy
        if ($deliveryBlock !== null) {
            $this->printMotoboyStub($printer, $shortCode, $order, $paymentInfo, $totals, $deliveryBlock);
        }
    }

    public function formatCustomerReceipt(Printer $printer, Order $order): void
    {
        $order->loadMissing(['items.product', 'items.pizzaSize', 'items.flavors', 'table', 'neighborhood', 'payments']);

        $fulfillmentLabel = OrderPrintPresenter::resolveFulfillmentLabel($order);
        $paymentInfo = OrderPrintPresenter::resolvePaymentInfo($order);
        $totals = OrderPrintPresenter::resolveFinancialTotals($order);
        $deliveryBlock = OrderPrintPresenter::resolveDeliveryBlock($order);
        $shortCode = $order->short_code ?: strtoupper(substr((string) $order->id, 0, 5));

        // Header
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->setTextSize(2, 1);
        $printer->text("PEDIDO FEITO\n");
        $printer->setTextSize(1, 1);
        $printer->setEmphasis(false);
        $printer->text("Pizzaria\n");
        $printer->text(str_repeat('=', $this->paperWidth)."\n");

        if ($order->scheduled_for !== null) {
            $printer->setJustification(Printer::JUSTIFY_CENTER);
            $printer->setEmphasis(true);
            $printer->text('*** PRE-RESERVA: '.$order->scheduled_for->format('d/m H:i')." ***\n");
            $printer->setEmphasis(false);
        }

        // Order info
        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $printer->text("Pedido: #{$shortCode}\n");
        $printer->text('Data: '.$order->created_at->format('d/m/Y H:i')."\n");
        $printer->setEmphasis(true);
        $printer->text("Tipo: {$fulfillmentLabel}\n");
        $printer->setEmphasis(false);

        if ($order->customer_name) {
            $printer->text('Cliente: '.$this->sanitizeSingleLine($order->customer_name, 80)."\n");
        }
        if ($order->customer_phone) {
            $printer->text('Fone: '.$this->sanitizeSingleLine($order->customer_phone, 40)."\n");
        }

        $printer->setEmphasis(true);
        $printer->text('Status: '.$this->sanitizeSingleLine($paymentInfo['status_label'], 80)."\n");
        $printer->setEmphasis(false);

        $printer->text(str_repeat('-', $this->paperWidth)."\n");

        // Items
        foreach ($order->items as $item) {
            $this->printItemLineWithPrice($printer, $item);
        }

        // Totals
        $this->printTotalsBlock($printer, $totals);

        // Payment breakdown
        if (! empty($paymentInfo['payments'])) {
            $printer->text("Pagamento:\n");
            foreach ($paymentInfo['payments'] as $payment) {
                $amount = number_format($payment['amount'], 2, ',', '.');
                $printer->text("  {$payment['label']}: R$ {$amount}\n");
            }
        }
        if ($paymentInfo['change_amount'] > 0) {
            $change = number_format($paymentInfo['change_amount'], 2, ',', '.');
            $printer->text("  Troco p/: R$ {$change}\n");
        }

        // Footer
        $printer->text(str_repeat('=', $this->paperWidth)."\n");
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->text("Obrigado pela preferencia!\n");
        $printer->text("Volte sempre!\n");

        // Detachable delivery stub LAST for motoboy
        if ($deliveryBlock !== null) {
            $this->printMotoboyStub($printer, $shortCode, $order, $paymentInfo, $totals, $deliveryBlock);
        }

        $printer->feed(3);
    }

    private function printItemLineWithPrice(Printer $printer, $item): void
    {
        if ($item->pizzaSize) {
            $title = "Pizza {$item->pizzaSize->name}";
        } else {
            $title = $item->product?->name ?? ($item->description ?: 'Item');
        }

        $price = number_format((float) ($item->subtotal ?: ((float) $item->unit_price * (int) $item->quantity)), 2, ',', '.');
        $line = "{$item->quantity}x ".$this->sanitizeSingleLine($title, 80);
        $priceStr = "R$ {$price}";

        if (mb_strlen($line) + mb_strlen($priceStr) + 1 > $this->paperWidth) {
            $line = mb_substr($line, 0, max(8, $this->paperWidth - mb_strlen($priceStr) - 3)).'..';
        }

        $printer->setEmphasis(true);
        $printer->text($line.str_pad($priceStr, max(1, $this->paperWidth - mb_strlen($line)), ' ', STR_PAD_LEFT)."\n");
        $printer->setEmphasis(false);

        if ($item->pizzaSize) {
            $flavors = $item->flavors->pluck('name')->join(' / ');
            if ($flavors) {
                $printer->text('   '.$this->sanitizeSingleLine($flavors, 140)."\n");
            }
        }

        if (! empty($item->notes)) {
            $printer->setEmphasis(true);
            $printer->text('   OBS: '.$this->sanitizeSingleLine($item->notes, 200)."\n");
            $printer->setEmphasis(false);
        }
    }

    /**
     * @param  array{subtotal: float, delivery_fee: float, service_fee: float, discount: float, cashback_used: float, total: float}  $totals
     */
    private function printTotalsBlock(Printer $printer, array $totals): void
    {
        $printer->text(str_repeat('-', $this->paperWidth)."\n");

        if ($totals['delivery_fee'] > 0 || $totals['service_fee'] > 0 || $totals['discount'] > 0 || $totals['cashback_used'] > 0) {
            $this->printKeyValueLine($printer, 'SUBTOTAL:', 'R$ '.number_format($totals['subtotal'], 2, ',', '.'));
            if ($totals['delivery_fee'] > 0) {
                $this->printKeyValueLine($printer, 'TAXA ENTREGA:', 'R$ '.number_format($totals['delivery_fee'], 2, ',', '.'));
            }
            if ($totals['service_fee'] > 0) {
                $this->printKeyValueLine($printer, 'TAXA SERVICO:', 'R$ '.number_format($totals['service_fee'], 2, ',', '.'));
            }
            if ($totals['discount'] > 0) {
                $this->printKeyValueLine($printer, 'DESCONTO:', '-R$ '.number_format($totals['discount'], 2, ',', '.'));
            }
            if ($totals['cashback_used'] > 0) {
                $this->printKeyValueLine($printer, 'CASHBACK:', '-R$ '.number_format($totals['cashback_used'], 2, ',', '.'));
            }
        }

        $printer->setEmphasis(true);
        $this->printKeyValueLine($printer, 'TOTAL:', 'R$ '.number_format($totals['total'], 2, ',', '.'));
        $printer->setEmphasis(false);
        $printer->text(str_repeat('-', $this->paperWidth)."\n");
    }

    private function printKeyValueLine(Printer $printer, string $label, string $value): void
    {
        $pad = max(1, $this->paperWidth - mb_strlen($label) - mb_strlen($value));
        $printer->text($label.str_repeat(' ', $pad).$value."\n");
    }

    /**
     * @param  array{is_paid: bool, status_label: string, change_amount: float}  $paymentInfo
     * @param  array{total: float}  $totals
     * @param  array{address: string|null, complement: string|null, neighborhood: string|null}  $deliveryBlock
     */
    private function printMotoboyStub(Printer $printer, string $shortCode, Order $order, array $paymentInfo, array $totals, array $deliveryBlock): void
    {
        $printer->feed(1);
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->text("- - - DESTACAR MOTOBOY - - -\n");
        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $printer->setEmphasis(true);
        $printer->text("PEDIDO #{$shortCode} | TELE\n");
        $printer->setEmphasis(false);

        if ($order->customer_name) {
            $printer->text('CLIENTE: '.$this->sanitizeSingleLine($order->customer_name, 80)."\n");
        }
        if ($order->customer_phone) {
            $printer->text('FONE: '.$this->sanitizeSingleLine($order->customer_phone, 40)."\n");
        }

        $printer->setEmphasis(true);
        if ($paymentInfo['is_paid']) {
            $printer->text('PGTO: '.$this->sanitizeSingleLine($paymentInfo['status_label'], 80)."\n");
        } else {
            $totalFormatted = number_format($totals['total'], 2, ',', '.');
            $printer->text("COBRAR: R$ {$totalFormatted}\n");
            $printer->text('STATUS: '.$this->sanitizeSingleLine($paymentInfo['status_label'], 80)."\n");
        }
        $printer->setEmphasis(false);

        if ($paymentInfo['change_amount'] > 0) {
            $change = number_format($paymentInfo['change_amount'], 2, ',', '.');
            $printer->text("TROCO P/: R$ {$change}\n");
        }
        if (! empty($deliveryBlock['address'])) {
            $printer->text('END: '.$this->sanitizeSingleLine($deliveryBlock['address'], 140)."\n");
        }
        if (! empty($deliveryBlock['complement'])) {
            $printer->text('COMPL: '.$this->sanitizeSingleLine($deliveryBlock['complement'], 100)."\n");
        }
        if (! empty($deliveryBlock['neighborhood'])) {
            $printer->text('BAIRRO: '.$this->sanitizeSingleLine($deliveryBlock['neighborhood'], 80)."\n");
        }

        $printer->text(str_repeat('=', $this->paperWidth)."\n");
    }

    public function formatTestReceipt(Printer $printer, string $printerType): void
    {
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->text("=== TESTE DE IMPRESSAO ===\n");
        $printer->text("Impressora: {$printerType}\n");
        $printer->text('Data: '.now()->format('d/m/Y H:i:s')."\n");
        $printer->text("Status: OK\n");
        $printer->text("==========================\n");
        $printer->feed(2);
    }

    protected function translatePaymentMethod(string $method): string
    {
        return match (strtolower($method)) {
            'dinheiro', 'cash' => 'Dinheiro',
            'pix', 'pix_online' => 'PIX Online',
            'pix_balcao' => 'PIX (Balcão)',
            'credito', 'credit' => 'Crédito',
            'credito_online' => 'Crédito Online',
            'debito', 'debit' => 'Débito',
            default => ucfirst($method),
        };
    }
}

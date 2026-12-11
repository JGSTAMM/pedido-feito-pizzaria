<?php

namespace App\Application\Printing;

use App\Models\Order;
use App\Models\PrinterSetting;
use App\Models\PrintJob;
use App\Models\StoreSetting;
use App\Models\Table;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class PrintQueueService
{
    /**
     * @param  array<int, string>|null  $onlyItemIds
     */
    public function enqueueKitchenTicket(Order $order, bool $force = false, ?array $onlyItemIds = null): ?PrintJob
    {
        if ($order->status === Order::STATUS_AWAITING_PAYMENT) {
            return null;
        }

        // Avoid accidental immediate duplicates
        if (! $force) {
            $recent = PrintJob::where('order_id', $order->id)
                ->where('type', 'kitchen')
                ->where('created_at', '>=', now()->subSeconds(20))
                ->exists();

            if ($recent) {
                return null;
            }
        }

        $order->loadMissing(['items.product', 'items.pizzaSize', 'items.flavors', 'table', 'neighborhood', 'payments']);

        $isOnline = OrderPrintPresenter::isOnlineOrder($order);
        $kitchenItems = [];
        $beverageItems = [];

        foreach ($order->items as $item) {
            if ($onlyItemIds !== null && ! in_array((string) $item->id, $onlyItemIds, true)) {
                continue;
            }

            $isPizza = in_array($item->type, ['pizza', 'pizza_custom'], true);
            $sizeName = $isPizza ? ($item->pizzaSize?->name ?? null) : null;
            $flavorNames = $isPizza ? $item->flavors->pluck('name')->filter()->values()->toArray() : [];
            $flavorsCount = count($flavorNames);

            $productName = $item->product?->name;
            $category = $item->product?->category;

            $isBeverage = OrderItemClassifier::isBeverage($isPizza, $category, $productName, $item->description);

            $displayTitle = $isPizza
                ? OrderItemClassifier::formatPizzaTitle($sizeName, $flavorsCount, $item->description)
                : ($productName ?: ($item->description ?: 'Item'));

            $notes = OrderItemClassifier::cleanNotes(
                rawCustom: $item->description,
                rawNotes: $item->notes,
                itemName: $displayTitle,
                productName: $productName,
                isPizza: $isPizza,
                sizeName: $sizeName
            );

            $unitPrice = round((float) $item->unit_price, 2);
            $quantity = (int) $item->quantity;
            $subtotal = round((float) ($item->subtotal ?: ($unitPrice * $quantity)), 2);

            $formattedItem = [
                'id' => $item->id,
                'quantity' => $quantity,
                'name' => $displayTitle,
                'is_pizza' => $isPizza,
                'is_beverage' => $isBeverage,
                'size_name' => $sizeName,
                'flavor_names' => $flavorNames,
                'unit_price' => $unitPrice,
                'subtotal' => $subtotal,
                'notes' => $notes,
            ];

            if ($isBeverage) {
                if ($isOnline) {
                    $beverageItems[] = $formattedItem;
                }

                continue; // Beverages never go to kitchen on table/salon orders
            }

            $kitchenItems[] = $formattedItem;
        }

        // Skip printing if no items to print (table/salon beverage-only orders stay silent on kitchen)
        if (empty($kitchenItems) && (! $isOnline || empty($beverageItems))) {
            return null;
        }

        $fulfillmentType = OrderPrintPresenter::resolveFulfillmentType($order);
        $fulfillmentLabel = OrderPrintPresenter::resolveFulfillmentLabel($order);
        $paymentInfo = OrderPrintPresenter::resolvePaymentInfo($order);
        $totals = OrderPrintPresenter::resolveFinancialTotals($order);
        $deliveryBlock = OrderPrintPresenter::resolveDeliveryBlock($order);

        $payload = [
            'type' => 'kitchen',
            'order_id' => $order->id,
            'short_code' => $order->short_code ?: strtoupper(substr((string) $order->id, 0, 5)),
            'order_type' => $fulfillmentType,
            'fulfillment_label' => $fulfillmentLabel,
            'table_name' => $fulfillmentLabel,
            'is_online' => $isOnline,
            'customer_name' => $order->customer_name ?: null,
            'customer_phone' => $order->customer_phone ?: null,
            'is_paid' => $paymentInfo['is_paid'],
            'payment_status_label' => $paymentInfo['status_label'],
            'payment_method_label' => $paymentInfo['method_label'],
            'payments' => $paymentInfo['payments'],
            'change_amount' => $paymentInfo['change_amount'],
            'created_at' => $order->created_at ? $order->created_at->format('H:i:s') : now()->format('H:i:s'),
            'date' => $order->created_at ? $order->created_at->format('d/m/Y') : now()->format('d/m/Y'),
            'items' => $kitchenItems,
            'beverages' => $beverageItems,
            'subtotal' => $totals['subtotal'],
            'delivery_fee' => $totals['delivery_fee'],
            'service_fee' => $totals['service_fee'],
            'discount' => $totals['discount'],
            'cashback_used' => $totals['cashback_used'],
            'total' => $totals['total'],
            'order_notes' => $order->notes ? trim((string) $order->notes) : null,
            'delivery' => $deliveryBlock,
            'delivery_address' => $deliveryBlock['address'] ?? null,
            'delivery_complement' => $deliveryBlock['complement'] ?? null,
            'neighborhood' => $deliveryBlock['neighborhood'] ?? null,
        ];

        return PrintJob::create([
            'order_id' => $order->id,
            'table_id' => $order->table_id,
            'type' => 'kitchen',
            'target' => 'kitchen',
            'status' => 'pending',
            'payload' => $payload,
        ]);
    }

    public function enqueueTableBill(Table $table): ?PrintJob
    {
        $activeOrders = $table->activeOrders()
            ->with(['items.product', 'items.pizzaSize', 'items.flavors'])
            ->get();

        if ($activeOrders->isEmpty()) {
            return null;
        }

        $store = StoreSetting::first();
        $first = $activeOrders->first();
        $subtotal = (float) $activeOrders->sum('total_amount');
        $serviceFee = round($activeOrders->sum('service_fee_amount') / 100, 2);
        $discount = round($activeOrders->sum('discount_amount') / 100, 2);
        $totalAmount = max(0.0, round($subtotal + $serviceFee - $discount, 2));

        $tableName = trim((string) $table->name);
        $tableLabel = preg_match('/^mesa\b/i', $tableName) ? strtoupper($tableName) : 'MESA '.strtoupper($tableName);

        $payload = array_merge($this->buildStoreBillHeader($store), [
            'type' => 'bill',
            'table_id' => $table->id,
            'table_name' => $tableLabel,
            'customer_name' => $first->customer_name ?: null,
            'short_code' => $first->short_code ?: strtoupper(substr((string) $first->id, 0, 5)),
            'date' => now()->format('d/m/Y'),
            'time' => now()->format('H:i:s'),
            'items' => $this->formatBillItems($activeOrders),
            'subtotal' => $subtotal,
            'service_fee' => $serviceFee,
            'discount' => $discount,
            'total' => $totalAmount,
        ]);

        return PrintJob::create([
            'order_id' => $first->id,
            'table_id' => $table->id,
            'type' => 'bill',
            'target' => 'cash_register',
            'status' => 'pending',
            'payload' => $payload,
        ]);
    }

    public function enqueueOrderBill(Order $order, ?float $overrideDiscount = null): PrintJob
    {
        $order->loadMissing(['items.product', 'items.pizzaSize', 'items.flavors', 'table', 'neighborhood', 'payments']);

        $store = StoreSetting::first();
        $fulfillmentType = OrderPrintPresenter::resolveFulfillmentType($order);
        $fulfillmentLabel = OrderPrintPresenter::resolveFulfillmentLabel($order);
        $paymentInfo = OrderPrintPresenter::resolvePaymentInfo($order);
        $totals = OrderPrintPresenter::resolveFinancialTotals($order, $overrideDiscount);
        $deliveryBlock = OrderPrintPresenter::resolveDeliveryBlock($order);

        $payload = array_merge($this->buildStoreBillHeader($store), [
            'type' => 'bill',
            'order_id' => $order->id,
            'table_id' => $order->table_id,
            'order_type' => $fulfillmentType,
            'fulfillment_label' => $fulfillmentLabel,
            'table_name' => $fulfillmentLabel,
            'is_online' => OrderPrintPresenter::isOnlineOrder($order),
            'customer_name' => $order->customer_name ?: null,
            'customer_phone' => $order->customer_phone ?: null,
            'is_paid' => $paymentInfo['is_paid'],
            'payment_status_label' => $paymentInfo['status_label'],
            'payment_method_label' => $paymentInfo['method_label'],
            'payments' => $paymentInfo['payments'],
            'change_amount' => $paymentInfo['change_amount'],
            'delivery' => $deliveryBlock,
            'delivery_address' => $deliveryBlock['address'] ?? null,
            'delivery_complement' => $deliveryBlock['complement'] ?? null,
            'neighborhood' => $deliveryBlock['neighborhood'] ?? null,
            'short_code' => $order->short_code ?: strtoupper(substr((string) $order->id, 0, 5)),
            'date' => now()->format('d/m/Y'),
            'time' => now()->format('H:i:s'),
            'items' => $this->formatBillItems([$order]),
            'subtotal' => $totals['subtotal'],
            'delivery_fee' => $totals['delivery_fee'],
            'service_fee' => $totals['service_fee'],
            'discount' => $totals['discount'],
            'cashback_used' => $totals['cashback_used'],
            'total' => $totals['total'],
            'is_order_bill' => true,
            'notes' => $order->notes ? trim((string) $order->notes) : null,
        ]);

        return PrintJob::create([
            'order_id' => $order->id,
            'table_id' => $order->table_id,
            'type' => 'bill',
            'target' => 'cash_register',
            'status' => 'pending',
            'payload' => $payload,
        ]);
    }

    /**
     * Enqueue a kitchen thermal notice announcing a table transfer.
     * Uses the standard 'kitchen' job payload so existing Print Agent installs print it immediately.
     *
     * @param  array<int, array{quantity: int, name: string}>  $movedItems
     */
    public function enqueueTableTransferNotice(
        Table $sourceTable,
        Table $targetTable,
        array $movedItems = [],
        ?Order $referenceOrder = null,
        ?User $actor = null
    ): PrintJob {
        $srcRaw = trim((string) $sourceTable->name);
        $dstRaw = trim((string) $targetTable->name);
        $srcLabel = preg_match('/^mesa\b/i', $srcRaw) ? mb_strtoupper($srcRaw, 'UTF-8') : 'MESA '.mb_strtoupper($srcRaw, 'UTF-8');
        $dstLabel = preg_match('/^mesa\b/i', $dstRaw) ? mb_strtoupper($dstRaw, 'UTF-8') : 'MESA '.mb_strtoupper($dstRaw, 'UTF-8');

        $items = [
            [
                'id' => (string) Str::uuid(),
                'quantity' => 1,
                'name' => "DE: {$srcLabel} -> PARA: {$dstLabel}",
                'is_pizza' => false,
                'is_beverage' => false,
                'size_name' => null,
                'flavor_names' => [],
                'unit_price' => 0,
                'subtotal' => 0,
                'notes' => 'APENAS AVISO DE TROCA DE MESA - NAO PREPARAR NOVAMENTE',
            ],
        ];

        foreach ($movedItems as $moved) {
            $items[] = [
                'id' => (string) Str::uuid(),
                'quantity' => (int) ($moved['quantity'] ?? 1),
                'name' => (string) ($moved['name'] ?? 'Item'),
                'is_pizza' => false,
                'is_beverage' => false,
                'size_name' => null,
                'flavor_names' => [],
                'unit_price' => 0,
                'subtotal' => 0,
                'notes' => 'ITEM TRANSFERIDO - NAO REFAZER',
            ];
        }

        $actorName = trim((string) ($actor?->name ?? 'Equipe'));
        $shortCode = $referenceOrder?->short_code
            ? (string) $referenceOrder->short_code
            : 'TROCA';

        $payload = [
            'type' => 'kitchen',
            'is_table_transfer_notice' => true,
            'order_id' => $referenceOrder?->id,
            'short_code' => $shortCode,
            'order_type' => 'salon',
            'fulfillment_label' => 'TROCA DE MESA',
            'table_name' => "{$srcLabel} -> {$dstLabel}",
            'source_table_name' => $srcLabel,
            'target_table_name' => $dstLabel,
            'is_online' => false,
            'customer_name' => null,
            'customer_phone' => null,
            'is_paid' => false,
            'payment_status_label' => null,
            'payment_method_label' => null,
            'payments' => [],
            'change_amount' => 0,
            'created_at' => now()->format('H:i:s'),
            'date' => now()->format('d/m/Y'),
            'items' => $items,
            'beverages' => [],
            'subtotal' => 0,
            'delivery_fee' => 0,
            'service_fee' => 0,
            'discount' => 0,
            'cashback_used' => 0,
            'total' => 0,
            'order_notes' => "ATENCAO COZINHA: CLIENTE MUDOU DA {$srcLabel} PARA {$dstLabel} (POR {$actorName}) - NAO PREPARAR NOVAMENTE",
            'delivery' => null,
            'delivery_address' => null,
            'delivery_complement' => null,
            'neighborhood' => null,
        ];

        return PrintJob::create([
            'order_id' => $referenceOrder?->id,
            'table_id' => $targetTable->id,
            'type' => 'kitchen',
            'target' => 'kitchen',
            'status' => 'pending',
            'payload' => $payload,
        ]);
    }

    /**
     * @param  iterable<int, Order>  $orders
     * @return array<int, array<string, mixed>>
     */
    private function formatBillItems(iterable $orders): array
    {
        $billItems = [];
        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                $isPizza = in_array($item->type, ['pizza', 'pizza_custom'], true);
                $sizeName = $isPizza ? ($item->pizzaSize?->name ?? null) : null;
                $flavorNames = $isPizza ? $item->flavors->pluck('name')->filter()->values()->toArray() : [];
                $flavorsCount = count($flavorNames);
                $productName = $item->product?->name;

                $displayTitle = $isPizza
                    ? OrderItemClassifier::formatPizzaTitle($sizeName, $flavorsCount, $item->description)
                    : ($productName ?: ($item->description ?: 'Item'));

                $notes = OrderItemClassifier::cleanNotes(
                    rawCustom: $item->description,
                    rawNotes: $item->notes,
                    itemName: $displayTitle,
                    productName: $productName,
                    isPizza: $isPizza,
                    sizeName: $sizeName
                );

                $unitPrice = (float) $item->unit_price;
                $quantity = (int) $item->quantity;
                $subtotal = (float) ($item->subtotal ?: ($unitPrice * $quantity));

                $billItems[] = [
                    'id' => $item->id,
                    'quantity' => $quantity,
                    'name' => $displayTitle,
                    'is_pizza' => $isPizza,
                    'size_name' => $sizeName,
                    'flavor_names' => $flavorNames,
                    'unit_price' => $unitPrice,
                    'subtotal' => $subtotal,
                    'notes' => $notes,
                ];
            }
        }

        return $billItems;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildStoreBillHeader(?StoreSetting $store): array
    {
        return [
            'store_name' => $store?->store_name ?: 'PEDIDO FEITO',
            'store_header_1' => $store?->receipt_header_1 ?: $store?->store_name ?: 'PEDIDO FEITO',
            'store_header_2' => $store?->receipt_header_2 ?: null,
            'cnpj' => ($store?->receipt_show_cnpj && $store?->cnpj) ? $store->cnpj : null,
            'footer_msg' => $store?->receipt_footer ?: null,
        ];
    }

    public function enqueueOrderReceipt(Order $order, bool $force = false): ?PrintJob
    {
        if (! $force) {
            $recent = PrintJob::where('order_id', $order->id)
                ->where('type', 'bill')
                ->where('created_at', '>=', now()->subSeconds(20))
                ->exists();

            if ($recent) {
                return null;
            }
        }

        $order->loadMissing(['items.product', 'items.pizzaSize', 'items.flavors', 'table', 'neighborhood', 'payments']);
        $store = StoreSetting::first();

        $receiptItems = [];
        foreach ($order->items as $item) {
            $isPizza = in_array($item->type, ['pizza', 'pizza_custom'], true);
            $sizeName = $isPizza ? ($item->pizzaSize?->name ?? null) : null;
            $flavorNames = $isPizza ? $item->flavors->pluck('name')->filter()->values()->toArray() : [];
            $flavorsCount = count($flavorNames);
            $productName = $item->product?->name;

            $displayTitle = $isPizza
                ? OrderItemClassifier::formatPizzaTitle($sizeName, $flavorsCount, $item->description)
                : ($productName ?: ($item->description ?: 'Item'));

            $notes = OrderItemClassifier::cleanNotes(
                rawCustom: $item->description,
                rawNotes: $item->notes,
                itemName: $displayTitle,
                productName: $productName,
                isPizza: $isPizza,
                sizeName: $sizeName
            );

            $unitPrice = (float) $item->unit_price;
            $quantity = (int) $item->quantity;
            $subtotal = (float) ($item->subtotal ?: ($unitPrice * $quantity));

            $receiptItems[] = [
                'id' => $item->id,
                'quantity' => $quantity,
                'name' => $displayTitle,
                'is_pizza' => $isPizza,
                'size_name' => $sizeName,
                'flavor_names' => $flavorNames,
                'unit_price' => $unitPrice,
                'subtotal' => $subtotal,
                'notes' => $notes,
            ];
        }

        if (empty($receiptItems)) {
            return null;
        }

        $fulfillmentType = OrderPrintPresenter::resolveFulfillmentType($order);
        $fulfillmentLabel = OrderPrintPresenter::resolveFulfillmentLabel($order);
        $paymentInfo = OrderPrintPresenter::resolvePaymentInfo($order);
        $totals = OrderPrintPresenter::resolveFinancialTotals($order);
        $deliveryBlock = OrderPrintPresenter::resolveDeliveryBlock($order);

        $payload = [
            'type' => 'bill',
            'order_id' => $order->id,
            'store_name' => $store?->store_name ?: 'PEDIDO FEITO',
            'store_header_1' => $store?->receipt_header_1 ?: $store?->store_name ?: 'PEDIDO FEITO',
            'store_header_2' => $store?->receipt_header_2 ?: null,
            'cnpj' => ($store?->receipt_show_cnpj && $store?->cnpj) ? $store->cnpj : null,
            'footer_msg' => $store?->receipt_footer ?: null,
            'table_id' => $order->table_id,
            'order_type' => $fulfillmentType,
            'fulfillment_label' => $fulfillmentLabel,
            'table_name' => $fulfillmentLabel,
            'is_online' => OrderPrintPresenter::isOnlineOrder($order),
            'customer_name' => $order->customer_name ?: null,
            'customer_phone' => $order->customer_phone ?: null,
            'is_paid' => $paymentInfo['is_paid'],
            'payment_status_label' => $paymentInfo['status_label'],
            'payment_method_label' => $paymentInfo['method_label'],
            'payments' => $paymentInfo['payments'],
            'change_amount' => $paymentInfo['change_amount'],
            'delivery' => $deliveryBlock,
            'delivery_address' => $deliveryBlock['address'] ?? null,
            'delivery_complement' => $deliveryBlock['complement'] ?? null,
            'neighborhood' => $deliveryBlock['neighborhood'] ?? null,
            'subtotal' => $totals['subtotal'],
            'delivery_fee' => $totals['delivery_fee'],
            'service_fee' => $totals['service_fee'],
            'discount' => $totals['discount'],
            'discount_amount' => $totals['discount'],
            'cashback_used' => $totals['cashback_used'],
            'short_code' => $order->short_code ?: strtoupper(substr((string) $order->id, 0, 5)),
            'date' => $order->created_at ? $order->created_at->format('d/m/Y') : now()->format('d/m/Y'),
            'time' => $order->created_at ? $order->created_at->format('H:i:s') : now()->format('H:i:s'),
            'items' => $receiptItems,
            'total' => $totals['total'],
            'is_order_bill' => true,
            'notes' => $order->notes ? trim((string) $order->notes) : null,
        ];

        return PrintJob::create([
            'order_id' => $order->id,
            'table_id' => $order->table_id,
            'type' => 'bill',
            'target' => 'cash_register',
            'status' => 'pending',
            'payload' => $payload,
        ]);
    }

    public function enqueueTestTicket(string $target = 'kitchen'): PrintJob
    {
        $payload = [
            'type' => 'test',
            'target' => $target,
            'title' => 'TESTE DE IMPRESSÃO AUTOMÁTICA',
            'time' => now()->format('d/m/Y H:i:s'),
            'target_label' => $target === 'kitchen' ? 'COZINHA (80mm/58mm)' : 'CAIXA / CONFERÊNCIA (58mm/80mm)',
            'message' => 'Comunicação direta com o Agente de Impressão Local funcionando perfeitamente!',
        ];

        return PrintJob::create([
            'type' => 'test',
            'target' => $target,
            'status' => 'pending',
            'payload' => $payload,
        ]);
    }

    public function getOrCreateAgentToken(): string
    {
        $setting = PrinterSetting::where('key', 'print_agent_token')->first();
        if ($setting && ! empty($setting->value)) {
            return (string) $setting->value;
        }

        $cacheKey = app(TenantContext::class)->cacheKey('printer_settings');
        $envToken = env('PRINT_AGENT_TOKEN');
        $envTokenAlreadyClaimed = ! empty($envToken)
            && PrinterSetting::withoutGlobalScopes()
                ->where('key', 'print_agent_token')
                ->where('value', (string) $envToken)
                ->exists();

        if (! empty($envToken) && ! $envTokenAlreadyClaimed) {
            $seeded = (string) $envToken;
            PrinterSetting::updateOrCreate(
                ['key' => 'print_agent_token'],
                ['value' => $seeded]
            );
            Cache::forget($cacheKey);

            return $seeded;
        }

        $generated = 'pf_print_'.Str::random(40);
        PrinterSetting::updateOrCreate(
            ['key' => 'print_agent_token'],
            ['value' => $generated]
        );
        Cache::forget($cacheKey);

        return $generated;
    }

    public function regenerateAgentToken(): string
    {
        $generated = 'pf_print_'.Str::random(40);
        PrinterSetting::updateOrCreate(
            ['key' => 'print_agent_token'],
            ['value' => $generated]
        );
        Cache::forget(app(TenantContext::class)->cacheKey('printer_settings'));

        return $generated;
    }

    public function recordHeartbeat(array $meta): void
    {
        $meta['last_seen'] = now()->toIso8601String();
        $meta['last_seen_timestamp'] = now()->timestamp;
        $heartbeatKey = app(TenantContext::class)->cacheKey('print_agent_heartbeat');
        Cache::put($heartbeatKey, $meta, now()->addSeconds(20));
    }

    public function getAgentStatus(): array
    {
        $heartbeatKey = app(TenantContext::class)->cacheKey('print_agent_heartbeat');
        $isOnline = Cache::has($heartbeatKey);
        $meta = Cache::get($heartbeatKey, []);

        return [
            'is_online' => $isOnline,
            'last_seen' => $meta['last_seen'] ?? null,
            'version' => $meta['version'] ?? null,
            'platform' => $meta['platform'] ?? null,
            'printers' => $meta['printers'] ?? [],
            'active_printer' => $meta['active_printer'] ?? null,
        ];
    }

    /**
     * Summarize print job queue counts for admin observability.
     *
     * @return array<string, int>
     */
    public function getQueueStats(): array
    {
        return [
            'pending' => PrintJob::where('status', 'pending')->count(),
            'processing' => PrintJob::where('status', 'processing')->count(),
            'failed' => PrintJob::where('status', 'failed')->count(),
            'printed_today' => PrintJob::where('status', 'printed')
                ->whereDate('printed_at', today())
                ->count(),
        ];
    }

    public function clearPendingJobs(): int
    {
        return PrintJob::whereIn('status', ['pending', 'processing'])->delete();
    }

    public function retryFailedJobs(): int
    {
        return PrintJob::where('status', 'failed')->update([
            'status' => 'pending',
            'attempts' => 0,
            'claimed_at' => null,
            'error_message' => null,
        ]);
    }
}

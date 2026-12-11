<?php

namespace App\Application\Orders;

use App\Application\Printing\OrderItemClassifier;
use App\Application\Printing\PrintQueueService;
use App\Events\OrderStatusUpdated;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PrintJob;
use App\Models\Table;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TransferTableAction
{
    public function __construct(
        private readonly PrintQueueService $printQueueService,
    ) {}

    /**
     * Transfer a table's occupation and optionally all or selected consumption items to a FREE target table.
     *
     * @param  array<int, string>|null  $selectedItemIds  When null and $transferItems=true, moves all active items.
     * @return array{
     *     mode: 'full'|'partial'|'empty_open',
     *     source_table_id: string,
     *     target_table_id: string,
     *     source_table_name: string,
     *     target_table_name: string,
     *     moved_items_count: int,
     *     remaining_items_count: int,
     *     kitchen_notice_queued: bool,
     *     message: string
     * }
     *
     * @throws OrderActionException
     */
    public function execute(
        Table $sourceTable,
        Table $targetTable,
        bool $transferItems = true,
        ?array $selectedItemIds = null,
        bool $notifyKitchen = false,
        ?User $actor = null
    ): array {
        if ((string) $sourceTable->id === (string) $targetTable->id) {
            throw new OrderActionException('Escolha uma mesa de destino diferente da mesa atual.', 422);
        }

        $statusEvents = [];
        $movedItemsSummary = [];
        $referenceOrder = null;

        $txResult = DB::transaction(function () use (
            $sourceTable,
            $targetTable,
            $transferItems,
            $selectedItemIds,
            $actor,
            &$statusEvents,
            &$movedItemsSummary,
            &$referenceOrder
        ) {
            // Lock both tables in deterministic ascending ID order to avoid deadlocks
            $orderedIds = [(string) $sourceTable->id, (string) $targetTable->id];
            sort($orderedIds);

            $lockedTables = Table::whereIn('id', $orderedIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /** @var Table|null $lockedSource */
            $lockedSource = $lockedTables->get($sourceTable->id);
            /** @var Table|null $lockedTarget */
            $lockedTarget = $lockedTables->get($targetTable->id);

            if (! $lockedSource || ! $lockedTarget) {
                throw new OrderActionException('Mesa não encontrada para transferência.', 404);
            }

            /** @var Collection<int, Order> $sourceOrders */
            $sourceOrders = $lockedSource->activeOrders()
                ->with(['items.product', 'items.pizzaSize', 'items.flavors'])
                ->orderBy('created_at')
                ->lockForUpdate()
                ->get();

            if ($sourceOrders->isEmpty() && $lockedSource->status !== 'occupied') {
                throw new OrderActionException('A mesa de origem não está ocupada.', 422);
            }

            $targetHasActiveOrders = $lockedTarget->activeOrders()->lockForUpdate()->exists();
            if ($targetHasActiveOrders || $lockedTarget->status === 'occupied') {
                throw new OrderActionException('A mesa de destino já está ocupada. Escolha uma mesa livre.', 422);
            }

            // Build lookup of all active items on the source table
            /** @var array<string, array{item: OrderItem, order: Order}> $allItemsMap */
            $allItemsMap = [];
            foreach ($sourceOrders as $ord) {
                foreach ($ord->items as $item) {
                    $allItemsMap[(string) $item->id] = [
                        'item' => $item,
                        'order' => $ord,
                    ];
                }
            }

            $allItemIds = array_keys($allItemsMap);

            if (! $transferItems) {
                $effectiveItemIds = [];
            } elseif ($selectedItemIds === null) {
                $effectiveItemIds = $allItemIds;
            } else {
                $requested = array_values(array_unique(array_map('strval', $selectedItemIds)));
                foreach ($requested as $reqId) {
                    if (! isset($allItemsMap[$reqId])) {
                        throw new OrderActionException('Um ou mais consumos selecionados não pertencem a esta mesa.', 422);
                    }
                }
                $effectiveItemIds = $requested;
            }

            $sourceLabel = $this->formatTableLabel($lockedSource->name);
            $targetLabel = $this->formatTableLabel($lockedTarget->name);
            $actorName = trim((string) ($actor?->name ?? 'Equipe'));
            $timeLabel = now()->format('H:i');

            $movedCount = count($effectiveItemIds);
            $totalCount = count($allItemIds);
            $remainingCount = max(0, $totalCount - $movedCount);

            foreach ($effectiveItemIds as $itemId) {
                $item = $allItemsMap[$itemId]['item'];
                $movedItemsSummary[] = $this->describeItem($item);
            }

            // ── MODE 1: Transfer without carrying consumptions ──
            if ($movedCount === 0) {
                $lockedTarget->update(['status' => 'occupied']);
                if ($sourceOrders->isEmpty()) {
                    $lockedSource->update(['status' => 'available']);
                } else {
                    $lockedSource->update(['status' => 'occupied']);
                }

                $referenceOrder = $sourceOrders->first();

                $statusEvents[] = [
                    'orderId' => (string) ($referenceOrder?->id ?? $lockedTarget->id),
                    'status' => (string) ($referenceOrder?->status ?? 'pending'),
                    'previousStatus' => (string) ($referenceOrder?->status ?? 'pending'),
                    'type' => 'dine_in',
                    'tableId' => (string) $lockedTarget->id,
                ];
                $statusEvents[] = [
                    'orderId' => (string) ($referenceOrder?->id ?? $lockedSource->id),
                    'status' => (string) ($referenceOrder?->status ?? 'pending'),
                    'previousStatus' => (string) ($referenceOrder?->status ?? 'pending'),
                    'type' => 'dine_in',
                    'tableId' => (string) $lockedSource->id,
                ];

                $msg = $sourceOrders->isEmpty()
                    ? "{$sourceLabel} transferida para {$targetLabel}."
                    : "{$targetLabel} aberta sem levar consumos. Os itens anteriores permanecem na {$sourceLabel}.";

                return [
                    'mode' => 'empty_open',
                    'source_table' => $lockedSource,
                    'target_table' => $lockedTarget,
                    'moved_items_count' => 0,
                    'remaining_items_count' => $remainingCount,
                    'message' => $msg,
                ];
            }

            // ── MODE 2: Full transfer (all active items move to target table) ──
            if ($movedCount === $totalCount) {
                $transferNote = "Transferido de {$sourceLabel} para {$targetLabel} ({$actorName} {$timeLabel})";

                foreach ($sourceOrders as $order) {
                    $nextCustomerName = $this->shouldRewriteCustomerName($order->customer_name, $lockedSource->name)
                        ? $targetLabel
                        : $order->customer_name;

                    $existingNotes = trim((string) ($order->notes ?? ''));
                    $nextNotes = $existingNotes !== '' ? "{$existingNotes} | {$transferNote}" : $transferNote;

                    $order->update([
                        'table_id' => $lockedTarget->id,
                        'customer_name' => $nextCustomerName,
                        'notes' => $nextNotes,
                    ]);

                    PrintJob::where('order_id', $order->id)
                        ->where('status', 'pending')
                        ->update(['table_id' => $lockedTarget->id]);

                    $statusEvents[] = [
                        'orderId' => (string) $order->id,
                        'status' => (string) $order->status,
                        'previousStatus' => (string) $order->status,
                        'type' => (string) $order->type,
                        'tableId' => (string) $lockedTarget->id,
                    ];
                }

                $statusEvents[] = [
                    'orderId' => (string) $sourceOrders->first()->id,
                    'status' => (string) $sourceOrders->first()->status,
                    'previousStatus' => (string) $sourceOrders->first()->status,
                    'type' => 'dine_in',
                    'tableId' => (string) $lockedSource->id,
                ];

                $lockedSource->update(['status' => 'available']);
                $lockedTarget->update(['status' => 'occupied']);
                $referenceOrder = $sourceOrders->first();

                return [
                    'mode' => 'full',
                    'source_table' => $lockedSource,
                    'target_table' => $lockedTarget,
                    'moved_items_count' => $movedCount,
                    'remaining_items_count' => 0,
                    'message' => "{$sourceLabel} transferida para {$targetLabel} com todos os consumos ({$movedCount} ".($movedCount === 1 ? 'item' : 'itens').').',
                ];
            }

            // ── MODE 3: Partial transfer (selected items move to a new order on target table) ──
            $affectedOrders = [];
            $movedTotalCents = 0;
            $bestStatus = 'delivered';
            $statusPriority = [
                'pending' => 4,
                'accepted' => 3,
                'preparing' => 3,
                'ready' => 2,
                'delivered' => 1,
            ];

            foreach ($effectiveItemIds as $itemId) {
                $entry = $allItemsMap[$itemId];
                /** @var OrderItem $item */
                $item = $entry['item'];
                /** @var Order $parentOrder */
                $parentOrder = $entry['order'];

                $affectedOrders[(string) $parentOrder->id] = $parentOrder;
                $movedTotalCents += (int) $item->getRawOriginal('subtotal');

                $curPriority = $statusPriority[(string) $parentOrder->status] ?? 1;
                $bestPriority = $statusPriority[$bestStatus] ?? 1;
                if ($curPriority > $bestPriority) {
                    $bestStatus = (string) $parentOrder->status;
                }
            }

            /** @var Order $firstParent */
            $firstParent = reset($affectedOrders);

            $newOrder = Order::create([
                'status' => $bestStatus,
                'type' => 'dine_in',
                'source_channel' => 'salon',
                'total_amount' => round($movedTotalCents / 100, 2),
                'customer_name' => $targetLabel,
                'table_id' => $lockedTarget->id,
                'cash_register_id' => $firstParent->cash_register_id,
                'user_id' => $actor?->id ?? $firstParent->user_id,
                'notes' => "Transferido de {$sourceLabel} (parcial — {$actorName} {$timeLabel})",
            ]);

            OrderItem::whereIn('id', $effectiveItemIds)->update([
                'order_id' => $newOrder->id,
            ]);

            // Recalculate each affected source order in integer cents; soft-delete if emptied
            $remainingActiveSourceOrders = 0;
            foreach ($sourceOrders as $srcOrder) {
                $remainingItems = OrderItem::where('order_id', $srcOrder->id)->get();
                if ($remainingItems->isEmpty()) {
                    $srcOrder->delete();
                } else {
                    $remainingActiveSourceOrders++;
                    $remCents = (int) $remainingItems->sum(fn (OrderItem $i) => (int) $i->getRawOriginal('subtotal'));
                    $srcOrder->update([
                        'total_amount' => round($remCents / 100, 2),
                    ]);
                }
            }

            $lockedSource->update([
                'status' => $remainingActiveSourceOrders > 0 ? 'occupied' : 'available',
            ]);
            $lockedTarget->update(['status' => 'occupied']);
            $referenceOrder = $newOrder;

            $statusEvents[] = [
                'orderId' => (string) $newOrder->id,
                'status' => (string) $newOrder->status,
                'previousStatus' => (string) $newOrder->status,
                'type' => 'dine_in',
                'tableId' => (string) $lockedTarget->id,
            ];
            $statusEvents[] = [
                'orderId' => (string) $firstParent->id,
                'status' => (string) $firstParent->status,
                'previousStatus' => (string) $firstParent->status,
                'type' => 'dine_in',
                'tableId' => (string) $lockedSource->id,
            ];

            return [
                'mode' => 'partial',
                'source_table' => $lockedSource,
                'target_table' => $lockedTarget,
                'moved_items_count' => $movedCount,
                'remaining_items_count' => $remainingCount,
                'message' => "{$movedCount} ".($movedCount === 1 ? 'item transferido' : 'itens transferidos')." da {$sourceLabel} para {$targetLabel}.",
            ];
        });

        // Broadcast real-time events after commit so KDS, Floor, and Waiter App sync instantly
        foreach ($statusEvents as $evt) {
            try {
                event(new OrderStatusUpdated(
                    orderId: $evt['orderId'],
                    status: $evt['status'],
                    previousStatus: $evt['previousStatus'],
                    type: $evt['type'],
                    tableId: $evt['tableId'],
                ));
            } catch (\Throwable $broadcastEx) {
                Log::warning('Broadcast failed after table transfer: '.$broadcastEx->getMessage());
            }
        }

        $kitchenNoticeQueued = false;
        if ($notifyKitchen) {
            try {
                $this->printQueueService->enqueueTableTransferNotice(
                    sourceTable: $txResult['source_table'],
                    targetTable: $txResult['target_table'],
                    movedItems: $movedItemsSummary,
                    referenceOrder: $referenceOrder,
                    actor: $actor,
                );
                $kitchenNoticeQueued = true;
            } catch (\Throwable $printEx) {
                Log::warning('Failed to enqueue kitchen table transfer notice: '.$printEx->getMessage());
            }
        }

        return [
            'mode' => $txResult['mode'],
            'source_table_id' => (string) $txResult['source_table']->id,
            'target_table_id' => (string) $txResult['target_table']->id,
            'source_table_name' => (string) $txResult['source_table']->name,
            'target_table_name' => (string) $txResult['target_table']->name,
            'moved_items_count' => $txResult['moved_items_count'],
            'remaining_items_count' => $txResult['remaining_items_count'],
            'kitchen_notice_queued' => $kitchenNoticeQueued,
            'message' => $txResult['message'],
        ];
    }

    /**
     * Release an occupied table that currently has zero active orders (no PIN needed).
     *
     * @throws OrderActionException
     */
    public function releaseEmpty(Table $table): void
    {
        DB::transaction(function () use ($table) {
            /** @var Table $locked */
            $locked = Table::where('id', $table->id)->lockForUpdate()->firstOrFail();

            if ($locked->activeOrders()->lockForUpdate()->exists()) {
                throw new OrderActionException(
                    'Esta mesa possui consumos ativos. Feche a conta, transfira ou apague a comanda com PIN.',
                    422
                );
            }

            $locked->update(['status' => 'available']);
        });

        try {
            event(new OrderStatusUpdated(
                orderId: (string) $table->id,
                status: 'completed',
                previousStatus: 'pending',
                type: 'dine_in',
                tableId: (string) $table->id,
            ));
        } catch (\Throwable $broadcastEx) {
            Log::warning('Broadcast failed after releasing empty table: '.$broadcastEx->getMessage());
        }
    }

    private function formatTableLabel(string $rawName): string
    {
        $clean = trim($rawName);

        return preg_match('/^mesa\b/i', $clean) ? $clean : 'Mesa '.$clean;
    }

    private function shouldRewriteCustomerName(?string $currentName, string $sourceTableName): bool
    {
        $trimmed = trim((string) ($currentName ?? ''));
        if ($trimmed === '' || mb_strtolower($trimmed) === 'cliente') {
            return true;
        }

        $sourceLabel = mb_strtolower($this->formatTableLabel($sourceTableName));
        $rawSource = mb_strtolower(trim($sourceTableName));

        return mb_strtolower($trimmed) === $sourceLabel || mb_strtolower($trimmed) === $rawSource;
    }

    /**
     * @return array{quantity: int, name: string}
     */
    private function describeItem(OrderItem $item): array
    {
        $isPizza = in_array($item->type, ['pizza', 'pizza_custom'], true);
        if ($isPizza) {
            $sizeName = $item->pizzaSize?->name;
            $flavorNames = $item->flavors->pluck('name')->filter()->values()->all();
            $title = OrderItemClassifier::formatPizzaTitle($sizeName, count($flavorNames), $item->description);
            if ($flavorNames !== []) {
                $title .= ' ('.implode(', ', $flavorNames).')';
            }

            return [
                'quantity' => (int) $item->quantity,
                'name' => $title,
            ];
        }

        return [
            'quantity' => (int) $item->quantity,
            'name' => (string) ($item->product?->name ?? $item->description ?? 'Item'),
        ];
    }
}

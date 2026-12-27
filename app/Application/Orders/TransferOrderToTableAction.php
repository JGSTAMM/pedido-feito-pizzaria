<?php

namespace App\Application\Orders;

use App\Events\OrderStatusUpdated;
use App\Models\Order;
use App\Models\Table;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class TransferOrderToTableAction
{
    /**
     * Transfers a counter/pickup (or walk-in delivery) order onto a salon table.
     * Preserves all items, pizza flavors, notes, and any existing Payment records
     * so already-paid items are NEVER charged twice when the table is closed.
     *
     * @throws OrderActionException
     */
    public function execute(Order $order, Table $targetTable, ?User $actor = null): Order
    {
        if (in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_REJECTED], true)) {
            throw new OrderActionException('Não é possível transferir um pedido cancelado ou recusado.', 422);
        }

        if ($order->status === Order::STATUS_AWAITING_PAYMENT) {
            throw new OrderActionException('Este pedido ainda aguarda confirmação do pagamento online.', 422);
        }

        if (! empty($order->table_id)) {
            throw new OrderActionException('Este pedido já está vinculado a uma mesa. Use "Transferir Mesa" no Salão.', 422);
        }

        $previousStatus = (string) $order->status;

        $updatedOrder = DB::transaction(function () use ($order, $targetTable, $actor, $previousStatus): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::with(['items', 'payments'])->lockForUpdate()->findOrFail($order->id);
            /** @var Table $lockedTable */
            $lockedTable = Table::lockForUpdate()->findOrFail($targetTable->id);

            if (! empty($lockedOrder->table_id)) {
                throw new OrderActionException('Este pedido já está vinculado a uma mesa.', 422);
            }

            // Reopen closed/delivered counter orders to "ready" so they appear in $table->activeOrders()
            // while keeping paid_at and existing Payment records completely intact!
            $nextStatus = in_array($previousStatus, [
                Order::STATUS_COMPLETED,
                Order::STATUS_PAID,
                Order::STATUS_DELIVERED,
                'paid_online',
            ], true) ? Order::STATUS_READY : $previousStatus;

            $originLabel = match ($lockedOrder->type) {
                'pickup', 'counter' => 'Balcão/Retirada',
                'delivery' => 'Delivery',
                default => strtoupper((string) $lockedOrder->type),
            };
            $actorSuffix = $actor?->name ? " por {$actor->name}" : '';
            $auditNote = "Transferido de {$originLabel} para {$lockedTable->name}{$actorSuffix}";

            $existingNotes = trim((string) ($lockedOrder->notes ?? ''));
            $newNotes = $existingNotes !== ''
                ? "{$existingNotes} | {$auditNote}"
                : $auditNote;

            $isAlreadyPaid = $lockedOrder->paid_at !== null
                || $lockedOrder->online_payment_status === Order::ONLINE_PAYMENT_APPROVED
                || $lockedOrder->payments->isNotEmpty();

            $updatePayload = [
                'table_id' => $lockedTable->id,
                'type' => 'dine_in',
                'status' => $nextStatus,
                'notes' => $newNotes,
            ];

            // If an unpaid delivery order had a delivery fee, waive it when moving to a table
            if (! $isAlreadyPaid && (float) ($lockedOrder->delivery_fee ?? 0) > 0) {
                $fee = (float) $lockedOrder->delivery_fee;
                $updatePayload['delivery_fee'] = 0;
                $updatePayload['total_amount'] = max(0.0, round((float) $lockedOrder->total_amount - $fee, 2));
            }

            $lockedOrder->forceFill($updatePayload)->save();

            if ($lockedTable->status !== 'occupied') {
                $lockedTable->update(['status' => 'occupied']);
            }

            return $lockedOrder->fresh(['table', 'items.flavors', 'items.pizzaSize', 'items.product', 'payments']);
        });

        try {
            Cache::forget(app(TenantContext::class)->cacheKey('dashboard_stats'));
        } catch (Throwable) {
            // Optional cache invalidation
        }

        try {
            event(new OrderStatusUpdated(
                orderId: $updatedOrder->id,
                status: (string) $updatedOrder->status,
                previousStatus: $previousStatus,
                type: (string) $updatedOrder->type,
                tableId: $updatedOrder->table_id,
            ));
        } catch (Throwable $broadcastEx) {
            Log::warning('Broadcast failed after transferring order to table: '.$broadcastEx->getMessage());
        }

        return $updatedOrder;
    }
}

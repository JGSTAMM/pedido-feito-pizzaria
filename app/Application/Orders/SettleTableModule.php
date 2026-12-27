<?php

namespace App\Application\Orders;

use App\Application\CashRegister\CashRegisterLockService;
use App\Events\OrderStatusUpdated;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PrintJob;
use App\Models\Table;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class SettleTableModule
{
    public function __construct(
        private readonly CashRegisterLockService $cashRegisterLockService,
    ) {}

    /**
     * Settle active orders for a table with split/single payments, optional service fee and discount.
     * All monetary math is handled strictly in integer CENTS.
     *
     * @param  array  $payments  Array of ['method' => string, 'amount' => int|float]
     * @param  array  $options  ['amounts_in_cents' => bool, 'service_fee_cents' => int, 'discount_cents' => int, 'discount_supervisor_id' => ?string]
     *
     * @throws OrderActionException
     */
    public function execute(
        Table $table,
        array $payments,
        ?User $settledBy = null,
        array $options = []
    ): SettlementResult {
        // Enforce open store cash register invariant (prevents orphan payments / "caixa 2")
        $activeRegister = $this->cashRegisterLockService->requireOpenRegister();

        $amountsInCents = (bool) ($options['amounts_in_cents'] ?? false);
        $serviceFeeCents = (int) ($options['service_fee_cents'] ?? 0);
        $discountCents = (int) ($options['discount_cents'] ?? 0);
        $discountSupervisorId = $options['discount_supervisor_id'] ?? null;

        // Normalize payment pool to integer CENTS
        $paymentPool = [];
        foreach ($payments as $payment) {
            $rawAmount = $payment['amount'] ?? 0;
            $cents = $amountsInCents ? (int) $rawAmount : (int) round(((float) $rawAmount) * 100);
            if ($cents > 0) {
                $paymentPool[] = [
                    'method' => (string) $payment['method'],
                    'amount_cents' => $cents,
                ];
            }
        }

        $statusEvents = [];

        try {
            $result = DB::transaction(function () use (
                $table,
                $paymentPool,
                $activeRegister,
                $serviceFeeCents,
                $discountCents,
                $discountSupervisorId,
                &$statusEvents
            ) {
                /** @var Collection<int, Order> $orders */
                $orders = $table->activeOrders()
                    ->with('payments')
                    ->orderBy('created_at')
                    ->lockForUpdate()
                    ->get();

                if ($orders->isEmpty()) {
                    throw new OrderActionException(__('order.payment.no_active_orders'), 404);
                }

                $totalAmountCents = (int) $orders->sum(function (Order $order) {
                    return (int) $order->getRawOriginal('total_amount');
                });

                // Credit any payments already collected (e.g. counter/pickup order paid before transferring to table)
                // Capped per order to that order's own total so counter cash change never subsidizes new table items.
                $alreadyPaidCents = (int) $orders->sum(function (Order $order): int {
                    $orderTotalCents = max(0, (int) $order->getRawOriginal('total_amount') - (int) ($order->discount_amount ?? 0));
                    $recordedCents = (int) $order->payments->sum(fn (Payment $p) => (int) round(((float) $p->amount) * 100));
                    if ($recordedCents > 0) {
                        return min($orderTotalCents, $recordedCents);
                    }
                    if ($order->paid_at !== null || $order->online_payment_status === Order::ONLINE_PAYMENT_APPROVED) {
                        return $orderTotalCents;
                    }

                    return 0;
                });

                $grossTotalCents = $totalAmountCents + $serviceFeeCents;
                if ($discountCents > 0) {
                    $supervisor = $discountSupervisorId ? User::find($discountSupervisorId) : null;
                    if (
                        ! $supervisor
                        || ! in_array(strtolower(trim((string) $supervisor->role)), ['admin', 'supervisor'], true)
                        || empty($supervisor->pin_hash)
                    ) {
                        throw new OrderActionException('Desconto exige aprovação de supervisor com PIN válido.', 403);
                    }

                    if ($discountCents > $grossTotalCents) {
                        throw new OrderActionException('Desconto não pode exceder o valor total da conta.', 422);
                    }
                }

                $totalPaidCents = array_sum(array_column($paymentPool, 'amount_cents'));
                $expectedTotalCents = max(0, $grossTotalCents - $discountCents);
                $remainingDueCents = max(0, $expectedTotalCents - $alreadyPaidCents);

                if ($totalPaidCents < $remainingDueCents) {
                    throw new OrderActionException(__('order.payment.insufficient_amount'), 400);
                }

                /** @var Order $primaryOrder */
                $primaryOrder = $orders->first();
                $secondaryOrders = $orders->slice(1);

                $mergedNotes = $orders->pluck('notes')
                    ->map(fn ($n) => trim((string) $n))
                    ->filter()
                    ->unique()
                    ->implode(' | ');

                foreach ($secondaryOrders as $secondary) {
                    $secPreviousStatus = $secondary->status ?? 'ready';

                    OrderItem::where('order_id', $secondary->id)->update(['order_id' => $primaryOrder->id]);
                    Payment::where('order_id', $secondary->id)->update(['order_id' => $primaryOrder->id]);
                    PrintJob::where('order_id', $secondary->id)->update(['order_id' => $primaryOrder->id]);

                    $statusEvents[] = [
                        'orderId' => $secondary->id,
                        'status' => 'completed',
                        'previousStatus' => $secPreviousStatus,
                        'type' => $secondary->type,
                        'tableId' => $table->id,
                    ];

                    $secondary->delete();
                }

                $createdPayments = [];
                $now = now();
                foreach ($paymentPool as $poolEntry) {
                    if ($poolEntry['amount_cents'] > 0) {
                        $createdPayments[] = Payment::create([
                            'order_id' => $primaryOrder->id,
                            'method' => $poolEntry['method'],
                            'amount' => $poolEntry['amount_cents'] / 100,
                            'paid_at' => $now,
                        ]);
                    }
                }

                $changeCents = max(0, $totalPaidCents - $remainingDueCents);
                $primaryPreviousStatus = $primaryOrder->status ?? 'ready';

                $primaryOrder->update([
                    'total_amount' => round($totalAmountCents / 100, 2),
                    'service_fee_amount' => $serviceFeeCents,
                    'discount_amount' => $discountCents,
                    'discount_approved_by' => $discountSupervisorId,
                    'change_amount' => round($changeCents / 100, 2),
                    'notes' => $mergedNotes !== '' ? $mergedNotes : null,
                    'status' => 'completed',
                    'paid_at' => $now,
                    'cash_register_id' => $activeRegister->id,
                ]);

                $statusEvents[] = [
                    'orderId' => $primaryOrder->id,
                    'status' => 'completed',
                    'previousStatus' => $primaryPreviousStatus,
                    'type' => $primaryOrder->type,
                    'tableId' => $table->id,
                ];

                $table->update(['status' => 'available']);

                return new SettlementResult(
                    success: true,
                    totalSettledCents: $totalPaidCents,
                    ordersCount: 1,
                    tableId: $table->id,
                    paymentRecords: $createdPayments,
                );
            });
        } catch (Throwable $exception) {
            if ($exception instanceof OrderActionException) {
                throw $exception;
            }

            throw new OrderActionException('order.payment.error', 500, [], $exception);
        }

        foreach ($statusEvents as $eventData) {
            try {
                event(new OrderStatusUpdated(
                    orderId: $eventData['orderId'],
                    status: $eventData['status'],
                    previousStatus: $eventData['previousStatus'],
                    type: $eventData['type'],
                    tableId: $eventData['tableId'],
                ));
            } catch (Throwable $broadcastEx) {
                Log::warning('Broadcast failed after table settlement: '.$broadcastEx->getMessage());
            }
        }

        return $result;
    }
}

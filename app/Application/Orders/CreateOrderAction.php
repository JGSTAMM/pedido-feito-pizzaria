<?php

namespace App\Application\Orders;

use App\Application\CashRegister\CashRegisterLockService;
use App\Application\Printing\OrderItemClassifier;
use App\Application\Printing\PrintQueueService;
use App\Events\OrderCreated;
use App\Events\OrderCreatedForPrinting;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PizzaFlavor;
use App\Models\Product;
use App\Models\Table;
use App\Models\User;
use App\Services\PizzaPriceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class CreateOrderAction
{
    public function __construct(
        private readonly PizzaPriceService $priceService,
        private readonly CashRegisterLockService $cashRegisterLockService,
        private readonly PrintQueueService $printQueueService,
    ) {}

    public function execute(array $validated, User $user): Order
    {
        $activeRegister = $this->cashRegisterLockService->requireOpenRegister();

        DB::beginTransaction();

        try {
            $existingOrder = Order::where('table_id', $validated['table_id'])
                ->whereNotIn('status', ['completed', 'paid', 'cancelled', 'rejected', 'awaiting_payment'])
                ->orderBy('created_at')
                ->lockForUpdate()
                ->first();

            $isAppended = (bool) $existingOrder;
            $order = $existingOrder ?? Order::create([
                'table_id' => $validated['table_id'],
                'cash_register_id' => $activeRegister->id,
                'user_id' => $user->id,
                'status' => 'preparing',
                'type' => 'salon',
                'source_channel' => 'salon',
                'total_amount' => 0,
            ]);

            Table::where('id', $validated['table_id'])->update(['status' => 'occupied']);

            $totalAmount = 0;
            $newItemIds = [];
            $hasKitchenItems = false;

            foreach ($validated['items'] as $item) {
                $notes = $item['notes'] ?? null;

                if ($item['type'] === 'pizza') {
                    $sizeId = $item['size_id'];
                    $flavorIds = $item['flavor_ids'];

                    $uniqueFlavorIds = array_values(array_unique((array) $flavorIds));
                    $selectedFlavors = PizzaFlavor::whereIn('id', $uniqueFlavorIds)->get()->keyBy('id');
                    $unavailableFlavorNames = collect($uniqueFlavorIds)
                        ->map(fn ($id) => $selectedFlavors->get($id))
                        ->filter(fn (?PizzaFlavor $flavor) => ! $flavor || ! $flavor->is_active_pos)
                        ->map(fn (?PizzaFlavor $flavor) => $flavor?->name ?? 'Sabor indisponível')
                        ->values();

                    if ($unavailableFlavorNames->isNotEmpty()) {
                        $label = $unavailableFlavorNames->implode(', ');
                        throw new OrderActionException(
                            $unavailableFlavorNames->count() === 1
                                ? "O sabor \"{$label}\" está em falta no momento e não pode ser lançado no pedido."
                                : "Os sabores {$label} estão em falta no momento e não podem ser lançados no pedido.",
                            422
                        );
                    }

                    $price = $this->priceService->calculateItemPrice($sizeId, $flavorIds);

                    if (! empty($item['border_id'])) {
                        $borderProd = Product::where('id', $item['border_id'])
                            ->where('category', 'Extras')
                            ->where('is_active_pos', true)
                            ->first();
                        if ($borderProd) {
                            $price += (float) $borderProd->price;
                        }
                    } elseif (! empty($item['border']) && in_array((string) $item['border'], ['cheddar', 'catupiry', 'chocolate'], true)) {
                        $price += 20.00;
                    }

                    $hasKitchenItems = true;
                    $orderItem = OrderItem::create([
                        'order_id' => $order->id,
                        'pizza_size_id' => $sizeId,
                        'quantity' => 1,
                        'unit_price' => $price,
                        'subtotal' => $price,
                        'type' => 'pizza',
                        'notes' => $notes,
                    ]);
                    $newItemIds[] = (string) $orderItem->id;

                    $fraction = '1/'.count($flavorIds);

                    foreach ($flavorIds as $flavorId) {
                        $orderItem->flavors()->attach($flavorId, [
                            'id' => Str::uuid()->toString(),
                            'fraction' => $fraction,
                        ]);
                    }
                    $totalAmount += $price;

                    continue;
                }

                $product = Product::findOrFail($item['product_id']);
                $quantity = (int) $item['quantity'];
                $price = (float) $product->price * $quantity;

                if (! OrderItemClassifier::isBeverage(false, $product->category, $product->name)) {
                    $hasKitchenItems = true;
                }

                $orderItem = OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'unit_price' => $product->price,
                    'subtotal' => $price,
                    'type' => 'product',
                    'notes' => $notes,
                ]);
                $newItemIds[] = (string) $orderItem->id;

                $totalAmount += $price;
            }

            $newTotalCents = (int) $order->getRawOriginal('total_amount') + (int) round($totalAmount * 100);
            $order->update(['total_amount' => round($newTotalCents / 100, 2)]);

            DB::afterCommit(function () use ($order, $hasKitchenItems, $isAppended, $newItemIds): void {
                if ($hasKitchenItems) {
                    try {
                        $this->printQueueService->enqueueKitchenTicket(
                            $order,
                            force: $isAppended,
                            onlyItemIds: $isAppended ? $newItemIds : null
                        );
                    } catch (Throwable $queueEx) {
                        Log::warning('Failed to enqueue kitchen print job for api order: '.$queueEx->getMessage());
                    }
                }

                try {
                    if (! $isAppended) {
                        event(new OrderCreatedForPrinting($order->id));
                    }
                    event(new OrderCreated(
                        orderId: $order->id,
                        status: (string) $order->status,
                        type: (string) $order->type,
                        shortCode: (string) ($order->short_code ?? ''),
                        tableId: $order->table_id,
                    ));
                } catch (Throwable $e) {
                    Log::warning('Post-commit broadcast/print event failed: '.$e->getMessage());
                }
            });
            DB::commit();

            return $order;
        } catch (Throwable $exception) {
            DB::rollBack();

            if ($exception instanceof OrderActionException) {
                throw $exception;
            }

            if ($exception instanceof \InvalidArgumentException) {
                throw new OrderActionException($exception->getMessage(), 422, [], $exception);
            }

            throw new OrderActionException('order.create.error', 500, [], $exception);
        }
    }
}

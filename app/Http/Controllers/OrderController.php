<?php

namespace App\Http\Controllers;

use App\Application\CashRegister\CashRegisterLockService;
use App\Application\Orders\CancelOrDeleteOrderAction;
use App\Application\Orders\OrderActionException;
use App\Application\Orders\TransferOrderToTableAction;
use App\Application\Printing\OrderItemClassifier;
use App\Application\Printing\OrderPrintPresenter;
use App\Application\Printing\PrintQueueService;
use App\Events\OrderStatusUpdated;
use App\Models\CashRegister;
use App\Models\Courier;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Table;
use App\Services\IfoodIntegrationService;
use App\Services\OrderNotificationService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class OrderController extends Controller
{
    public function __construct(
        private readonly CancelOrDeleteOrderAction $cancelOrDeleteOrderAction,
        private readonly CashRegisterLockService $cashRegisterLockService,
        private readonly PrintQueueService $printQueueService,
        private readonly TransferOrderToTableAction $transferOrderToTableAction,
    ) {}

    /**
     * Display the unified Orders Manager & Kitchen (KDS) Kanban page.
     */
    public function index(Request $request, string $initialViewMode = 'kanban')
    {
        $requestedMode = (string) $request->query('view', $initialViewMode);
        if (! in_array($requestedMode, ['kanban', 'kds', 'list'], true)) {
            $requestedMode = 'kanban';
        }

        $openRegister = CashRegister::where('status', 'open')
            ->latest('opened_at')
            ->first();

        $closedTodayRegisters = CashRegister::where('status', 'closed')
            ->whereNotNull('closed_at')
            ->whereDate('closed_at', today())
            ->latest('closed_at')
            ->get(['id', 'closed_at']);

        $closedTodayRegisterIds = $closedTodayRegisters->pluck('id')->all();
        $shiftStart = $openRegister?->opened_at?->copy()
            ?? ($closedTodayRegisters->first()?->closed_at?->copy() ?? today()->startOfDay());

        $terminalStatuses = [
            Order::STATUS_DELIVERED,
            Order::STATUS_COMPLETED,
            Order::STATUS_PAID,
            Order::STATUS_CANCELLED,
            Order::STATUS_REJECTED,
        ];

        $terminalPrioritySql = "CASE WHEN status IN ('delivered', 'completed', 'paid', 'cancelled', 'rejected') THEN 1 ELSE 0 END ASC";

        $orders = Order::with(['items.product', 'items.pizzaSize', 'items.flavors', 'payments', 'table', 'user', 'neighborhood', 'courier'])
            ->orderByRaw($terminalPrioritySql)
            ->orderByDesc('updated_at')
            ->paginate(60)
            ->through(function (Order $order) use ($openRegister, $closedTodayRegisterIds, $shiftStart, $terminalStatuses) {
                $isTerminal = in_array($order->status, $terminalStatuses, true);
                $finishedAt = $order->updated_at ?? $order->paid_at ?? $order->created_at;

                if (! $isTerminal) {
                    $isCurrentShift = true;
                } elseif ($openRegister) {
                    $isCurrentShift = $order->cash_register_id === $openRegister->id
                        || ($order->cash_register_id === null && $finishedAt !== null && $finishedAt->greaterThanOrEqualTo($shiftStart));
                } elseif ($order->cash_register_id !== null) {
                    $isCurrentShift = ! in_array($order->cash_register_id, $closedTodayRegisterIds, true)
                        && $finishedAt !== null
                        && $finishedAt->greaterThanOrEqualTo($shiftStart);
                } else {
                    $isCurrentShift = $finishedAt !== null && $finishedAt->greaterThanOrEqualTo($shiftStart);
                }
                $totals = OrderPrintPresenter::resolveFinancialTotals($order);
                $paymentInfo = OrderPrintPresenter::resolvePaymentInfo($order);
                $fulfillmentType = OrderPrintPresenter::resolveFulfillmentType($order);
                $fulfillmentLabel = OrderPrintPresenter::resolveFulfillmentLabel($order);
                $uiTypeLabel = OrderPrintPresenter::resolveUiLabel($order);
                $isOnlineOrder = OrderPrintPresenter::isOnlineOrder($order);
                $grossTotal = $totals['subtotal'];
                $deliveryFee = $totals['delivery_fee'];
                $serviceFee = $totals['service_fee'];
                $discountAmount = $totals['discount'];
                $netTotal = $totals['total'];

                $items = $order->items->map(function ($item) {
                    $isPizza = in_array($item->type, ['pizza', 'pizza_custom'], true) || $item->pizzaSize !== null || $item->flavors->isNotEmpty();
                    $sizeName = $item->pizzaSize?->name;
                    $flavors = $item->flavors;
                    $flavorNames = $isPizza ? $flavors->pluck('name')->filter()->values()->toArray() : [];
                    $flavorCount = $flavors->count();
                    $productName = $item->product?->name;

                    $name = $productName
                        ? $productName
                        : ($sizeName
                            ? 'Pizza '.$sizeName.($flavorCount > 0 ? ' ('.$flavors->pluck('name')->join(', ').')' : '')
                            : ($item->description ?: 'Item Customizado'));

                    $cleanDescription = OrderItemClassifier::cleanNotes(
                        rawCustom: $item->description,
                        rawNotes: null,
                        itemName: $name,
                        productName: $productName,
                        isPizza: $isPizza,
                        sizeName: $sizeName
                    );

                    $cleanNotes = OrderItemClassifier::cleanNotes(
                        rawCustom: null,
                        rawNotes: $item->notes,
                        itemName: $name,
                        productName: $productName,
                        isPizza: $isPizza,
                        sizeName: $sizeName
                    );

                    $isBeverage = OrderItemClassifier::isBeverage(
                        isPizza: $isPizza,
                        category: $item->product?->category,
                        productName: $productName,
                        itemName: $name
                    );

                    return [
                        'id' => $item->id,
                        'quantity' => (int) $item->quantity,
                        'name' => $name,
                        'type' => $item->type ?? 'product',
                        'is_pizza' => $isPizza,
                        'is_beverage' => $isBeverage,
                        'size_name' => $sizeName,
                        'flavor_names' => $flavorNames,
                        'unit_price' => (float) $item->unit_price,
                        'price' => (float) $item->unit_price,
                        'total_price' => (float) $item->subtotal,
                        'notes' => $cleanNotes,
                        'description' => $cleanDescription,
                        'flavors_detail' => $flavors->map(fn ($f) => [
                            'name' => $f->name,
                            'ingredients' => $f->ingredients,
                            'fraction' => $flavorCount > 1 ? "1/{$flavorCount}" : '1/1',
                        ])->values()->all(),
                    ];
                })->values()->all();

                $itemsSummary = array_map(
                    fn (array $item) => "{$item['quantity']}x {$item['name']}",
                    $items
                );
                $itemsSubtotal = (float) collect($items)->sum('total_price');

                return [
                    'id' => $order->id,
                    'short_code' => $order->short_code,
                    'status' => $order->status,
                    'type' => $order->type,
                    'fulfillment_type' => $fulfillmentType,
                    'fulfillment_label' => $fulfillmentLabel,
                    'ui_type_label' => $uiTypeLabel,
                    'is_online' => $isOnlineOrder,
                    'is_paid' => $paymentInfo['is_paid'],
                    'payment_status_label' => $paymentInfo['status_label'],
                    'customer_name' => $order->customer_name ?? 'Cliente',
                    'customer_phone' => $order->customer_phone,
                    'payer_email' => $order->payer_email,
                    'delivery_address' => $order->delivery_address,
                    'delivery_complement' => $order->delivery_complement,
                    'neighborhood' => $order->neighborhood_name ?? ($order->neighborhood?->name ?? $order->custom_neighborhood),
                    'subtotal_amount' => $grossTotal,
                    'items_subtotal' => $itemsSubtotal,
                    'delivery_fee' => $deliveryFee,
                    'discount_amount' => $discountAmount,
                    'service_fee_amount' => $serviceFee,
                    'change_amount' => (float) ($order->change_amount ?? 0),
                    'total_amount' => $netTotal,
                    'notes' => $order->notes,
                    'items_count' => $order->items->sum('quantity'),
                    'items_summary' => $itemsSummary,
                    'courier_id' => $order->courier_id,
                    'courier_name' => $order->courier?->name,
                    'courier_phone' => $order->courier?->phone,
                    'whatsapp_route_url' => $order->courier ? $order->courier->buildWhatsAppRouteUrl($order) : null,
                    'source_channel' => $order->source_channel ?? ($order->type === 'salon' ? 'salon' : ($isOnlineOrder ? 'digital_menu' : 'pos')),
                    'utm_campaign' => $order->utm_campaign,
                    'external_order_id' => $order->external_order_id,
                    'scheduled_for' => $order->scheduled_for?->format('d/m H:i'),
                    'coupon_code' => $order->coupon_code,
                    'cashback_used' => ((float) ($order->cashback_used ?? 0)) / 100,
                    'cashback_earned' => ((float) ($order->cashback_earned ?? 0)) / 100,
                    'payment_method_online' => $order->payment_method_online,
                    'online_payment_status' => $order->online_payment_status,
                    'is_refunded' => $order->online_payment_status === Order::ONLINE_PAYMENT_REFUNDED,
                    'can_refund_online' => $order->online_payment_status === Order::ONLINE_PAYMENT_APPROVED
                        && (! empty($order->payment_gateway_id) || $order->payments->whereNotNull('gateway_id')->isNotEmpty()),
                    'payments' => $order->payments->map(fn ($p) => [
                        'method' => $p->method,
                        'amount' => (float) $p->amount,
                    ]),
                    'table_name' => $order->table?->name ?? null,
                    'created_at' => $order->created_at->format('d/m/Y H:i'),
                    'created_at_iso' => $order->created_at->toIso8601String(),
                    'created_at_relative' => $order->created_at->diffForHumans(),
                    'accepted_at' => $order->accepted_at?->format('H:i'),
                    'dispatched_at' => $order->dispatched_at?->format('H:i'),
                    'paid_at' => $order->paid_at?->format('H:i'),
                    'is_current_shift' => $isCurrentShift,
                    'items' => $items,
                ];
            });

        // Stats (meal/pizza order counts exclude drink-only sub-orders, while revenue_today sums 100% of paid sales)
        $stats = [
            'total_today' => Order::whereDate('created_at', today())
                ->whereNotIn('status', ['cancelled', 'rejected'])
                ->excludingDrinkOnly()
                ->count(),
            'revenue_today' => ((float) Order::whereDate('paid_at', today())
                ->whereNotIn('status', ['cancelled', 'rejected'])
                ->selectRaw('COALESCE(SUM(total_amount + COALESCE(service_fee_amount, 0) - COALESCE(discount_amount, 0)), 0) as net_total')
                ->value('net_total')) / 100,
            'pending_count' => Order::whereIn('status', ['pending', 'paid_online', 'preparing', 'ready'])
                ->excludingDrinkOnly()
                ->count(),
            'preparing_count' => Order::whereIn('status', ['accepted', 'preparing'])->count(),
            'ready_count' => Order::where('status', 'ready')->count(),
            'dispatched_count' => Order::where('status', 'dispatched')->count(),
            'completed_today' => Order::whereDate('paid_at', today())
                ->whereNotIn('status', ['cancelled', 'rejected'])
                ->excludingDrinkOnly()
                ->count(),
        ];

        return Inertia::render('Orders/Index', [
            'orders' => $orders,
            'stats' => $stats,
            'couriers' => Courier::where('is_active', true)->orderBy('name')->get(['id', 'name', 'phone']),
            'tables' => Table::orderBy('name')->get(['id', 'name', 'status']),
            'printAgent' => $this->printQueueService->getAgentStatus(),
            'initialViewMode' => $requestedMode,
        ]);
    }

    /**
     * Dispatches receipt and/or kitchen print job to the local Thermal Print Agent
     * and handles both JSON (axios) and Inertia requests safely.
     */
    public function printOrder(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        if ($order->status === Order::STATUS_AWAITING_PAYMENT) {
            $blockedMsg = 'Este pedido aguarda confirmação do pagamento online e só pode ser impresso após ser pago.';
            if ($request->header('X-Inertia')) {
                return redirect()->back()->with('error', $blockedMsg);
            }

            return response()->json([
                'success' => false,
                'message' => $blockedMsg,
            ], 422);
        }

        $target = (string) $request->input('target', 'both');
        if (! in_array($target, ['receipt', 'kitchen', 'both'], true)) {
            $target = 'both';
        }

        $receiptJob = null;
        $kitchenJob = null;

        if (in_array($target, ['receipt', 'both'], true)) {
            $receiptJob = $this->printQueueService->enqueueOrderReceipt($order, force: true);
        }

        if (in_array($target, ['kitchen', 'both'], true)) {
            $kitchenJob = $this->printQueueService->enqueueKitchenTicket($order, force: true);
        }

        $agentStatus = $this->printQueueService->getAgentStatus();
        $agentOnline = (bool) ($agentStatus['is_online'] ?? false);

        $message = $agentOnline
            ? "Impressão do pedido #{$order->short_code} enviada para o Agente Térmico!"
            : "Agente Térmico offline — utilize a janela de impressão do navegador ({$order->short_code}).";

        if ($request->header('X-Inertia')) {
            return redirect()->back()->with('success', $message);
        }

        return response()->json([
            'success' => true,
            'job_id' => $receiptJob?->id ?? $kitchenJob?->id,
            'receipt_job_id' => $receiptJob?->id,
            'kitchen_job_id' => $kitchenJob?->id,
            'agent_online' => $agentOnline,
            'message' => $message,
        ]);
    }

    public function destroyWithPin(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'pin' => ['required', 'string', 'regex:/^\d{4}$/'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [
            'pin.required' => 'Informe o código PIN de 4 dígitos.',
            'pin.regex' => 'O código PIN deve conter exatamente 4 dígitos.',
        ]);

        try {
            $this->cancelOrDeleteOrderAction->deleteOrder(
                order: $order,
                pin: $validated['pin'],
                actor: $request->user(),
                reason: $validated['reason'] ?? null,
            );

            $message = "Pedido #{$order->short_code} apagado com sucesso.";

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                ]);
            }

            return redirect()->back()->with('success', $message);
        } catch (OrderActionException $exception) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'valid' => false,
                    'reason' => $exception->getReason(),
                    'message' => $exception->getMessage(),
                ], $exception->getStatus());
            }

            return redirect()->back()->with('error', $exception->getMessage());
        }
    }

    public function destroyItemWithPin(Request $request, Order $order, OrderItem $item): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'pin' => ['required', 'string', 'regex:/^\d{4}$/'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [
            'pin.required' => 'Informe o código PIN de 4 dígitos.',
            'pin.regex' => 'O código PIN deve conter exatamente 4 dígitos.',
        ]);

        try {
            $result = $this->cancelOrDeleteOrderAction->deleteOrderItem(
                order: $order,
                item: $item,
                pin: $validated['pin'],
                actor: $request->user(),
                reason: $validated['reason'] ?? null,
            );

            $message = $result['order_deleted']
                ? "Último item removido e pedido #{$order->short_code} apagado."
                : 'Item removido do pedido com sucesso.';

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'order_deleted' => $result['order_deleted'],
                    'new_total' => $result['new_total'],
                    'message' => $message,
                ]);
            }

            return redirect()->back()->with('success', $message);
        } catch (OrderActionException $exception) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'valid' => false,
                    'reason' => $exception->getReason(),
                    'message' => $exception->getMessage(),
                ], $exception->getStatus());
            }

            return redirect()->back()->with('error', $exception->getMessage());
        }
    }

    public function receivePayment(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'payments' => ['nullable', 'array'],
            'payments.*.method' => ['required_with:payments', 'string', 'in:dinheiro,pix,pix_balcao,credito,debito'],
            'payments.*.amount' => ['required_with:payments', 'numeric', 'min:0.01'],
            'discount_cents' => ['nullable', 'integer', 'min:0'],
            'discount_supervisor_pin' => ['nullable', 'string', 'size:4', 'regex:/^\d{4}$/'],
        ]);

        $discountCents = (int) ($validated['discount_cents'] ?? 0);
        $approvedSupervisorId = null;

        if ($discountCents > 0) {
            $approvedSupervisorId = $this->cancelOrDeleteOrderAction->resolveDiscountApprovalSupervisorId(
                $request,
                $validated['discount_supervisor_pin'] ?? null,
                false
            );

            if (empty($approvedSupervisorId)) {
                $msg = 'Desconto exige autorização de um supervisor ou administrador com PIN válido.';
                if ($request->expectsJson()) {
                    return response()->json(['success' => false, 'message' => $msg], 403);
                }

                return redirect()->back()->with('error', $msg);
            }
        } elseif ($request->hasSession()) {
            $request->session()->forget('floor_discount_approval');
        }

        try {
            $activeRegister = $this->cashRegisterLockService->requireOpenRegister();

            $actor = $request->user();
            $isWaiter = $actor && in_array(strtolower(trim((string) $actor->role)), ['waiter', 'garcom'], true);

            DB::transaction(function () use ($order, $validated, $activeRegister, $isWaiter, $discountCents, $approvedSupervisorId): void {
                /** @var Order $lockedOrder */
                $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

                if ($isWaiter && (string) $lockedOrder->type === 'delivery') {
                    throw new OrderActionException('Apenas o caixa ou administrador pode dar baixa financeira em pedidos de delivery.', 403);
                }

                if ($lockedOrder->paid_at !== null) {
                    throw new OrderActionException('Este pedido já está pago.', 422);
                }

                if (in_array($lockedOrder->status, ['cancelled', 'rejected', Order::STATUS_AWAITING_PAYMENT], true)) {
                    throw new OrderActionException('Não é possível receber pagamento manual para pedido cancelado, rejeitado ou aguardando confirmação de gateway online.', 422);
                }

                $totals = OrderPrintPresenter::resolveFinancialTotals($lockedOrder);
                $grossTotal = round($totals['total'] + $totals['discount'], 2);
                $discountValue = min($grossTotal, round($discountCents / 100, 2));
                $effectiveDiscountCents = (int) round($discountValue * 100);
                $payableTotal = max(0.0, round($grossTotal - $discountValue, 2));

                $payments = $validated['payments'] ?? [];
                $totalPaid = collect($payments)->sum(fn (array $p) => (float) $p['amount']);

                if ($payableTotal > 0.01 && empty($payments)) {
                    throw new OrderActionException('Informe ao menos uma forma de pagamento.', 422);
                }

                if ($totalPaid < ($payableTotal - 0.01)) {
                    throw new OrderActionException('Valor pago insuficiente para quitar o pedido.', 422);
                }

                foreach ($payments as $paymentData) {
                    Payment::create([
                        'order_id' => $lockedOrder->id,
                        'method' => (string) $paymentData['method'],
                        'amount' => (float) $paymentData['amount'],
                        'paid_at' => now(),
                    ]);
                }

                $changeAmount = max(0.0, round($totalPaid - $payableTotal, 2));
                $previousStatus = (string) $lockedOrder->status;
                $newStatus = ($lockedOrder->status === Order::STATUS_DELIVERED || $lockedOrder->table_id !== null)
                    ? Order::STATUS_COMPLETED
                    : $previousStatus;

                $updatePayload = [
                    'paid_at' => now(),
                    'cash_register_id' => $activeRegister->id,
                    'change_amount' => $changeAmount,
                    'status' => $newStatus,
                ];

                if ($effectiveDiscountCents > 0) {
                    $updatePayload['discount_amount'] = $effectiveDiscountCents;
                    $updatePayload['discount_approved_by'] = $approvedSupervisorId;
                }

                $lockedOrder->update($updatePayload);

                if ($lockedOrder->table_id !== null) {
                    $hasOtherActiveOrders = Order::where('table_id', $lockedOrder->table_id)
                        ->where('id', '!=', $lockedOrder->id)
                        ->whereNotIn('status', [
                            Order::STATUS_COMPLETED,
                            Order::STATUS_PAID,
                            Order::STATUS_CANCELLED,
                            Order::STATUS_REJECTED,
                            Order::STATUS_AWAITING_PAYMENT,
                        ])
                        ->exists();

                    if (! $hasOtherActiveOrders) {
                        Table::where('id', $lockedOrder->table_id)->update(['status' => 'available']);
                    }
                }

                Cache::forget(app(TenantContext::class)->cacheKey('dashboard_stats'));

                $orderId = $lockedOrder->id;
                $orderType = (string) $lockedOrder->type;
                $tableId = $lockedOrder->table_id;

                DB::afterCommit(function () use ($orderId, $newStatus, $previousStatus, $orderType, $tableId): void {
                    try {
                        event(new OrderStatusUpdated(
                            orderId: $orderId,
                            status: $newStatus,
                            previousStatus: $previousStatus,
                            type: $orderType,
                            tableId: $tableId,
                        ));
                    } catch (\Throwable $e) {
                        Log::warning('Broadcast failed after order payment reception: '.$e->getMessage());
                    }
                });
            });

            if ($discountCents > 0 && $request->hasSession()) {
                $request->session()->forget('floor_discount_approval');
            }

            $message = 'Pagamento registrado com sucesso!';

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                ]);
            }

            return redirect()->back()->with('success', $message);
        } catch (OrderActionException $exception) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $exception->getMessage(),
                ], $exception->getStatus());
            }

            return redirect()->back()->with('error', $exception->getMessage());
        }
    }

    public function updateStatus(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:pending,accepted,preparing,ready,dispatched,delivered,completed,rejected,cancelled'],
        ]);

        $previousStatus = (string) $order->status;
        $newStatus = $validated['status'];

        if (
            $previousStatus === Order::STATUS_AWAITING_PAYMENT
            && ! in_array($newStatus, [Order::STATUS_CANCELLED, Order::STATUS_REJECTED], true)
        ) {
            $blockedMsg = 'Este pedido aguarda confirmação do pagamento online e só entra na cozinha após ser pago.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $blockedMsg], 422);
            }

            return redirect()->back()->with('error', $blockedMsg);
        }

        if (
            in_array($newStatus, [Order::STATUS_CANCELLED, Order::STATUS_REJECTED], true)
            && $order->online_payment_status === Order::ONLINE_PAYMENT_APPROVED
            && (! empty($order->payment_gateway_id) || Payment::where('order_id', $order->id)->whereNotNull('gateway_id')->exists())
        ) {
            $refundRequiredMsg = 'Este pedido já foi pago online! Abra os detalhes do pedido e clique em "Cancelar e Estornar" para devolver o valor ao cliente no Mercado Pago.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $refundRequiredMsg], 422);
            }

            return redirect()->back()->with('error', $refundRequiredMsg);
        }

        $updates = ['status' => $newStatus];
        if ($newStatus === 'accepted' && ! $order->accepted_at) {
            $updates['accepted_at'] = now();
        }
        if ($newStatus === 'dispatched' && ! $order->dispatched_at) {
            $updates['dispatched_at'] = now();
        }

        $order->forceFill($updates)->save();
        Cache::forget(app(TenantContext::class)->cacheKey('dashboard_stats'));

        try {
            event(new OrderStatusUpdated(
                orderId: $order->id,
                status: $newStatus,
                previousStatus: $previousStatus,
                type: (string) $order->type,
                tableId: $order->table_id,
            ));
        } catch (\Throwable $e) {
            Log::warning('Broadcast failed after order status update: '.$e->getMessage());
        }

        try {
            app(OrderNotificationService::class)->notifyStatusChange($order->fresh(), $newStatus);
        } catch (\Throwable $e) {
            Log::warning('OrderNotificationService failed on updateStatus: '.$e->getMessage());
        }

        try {
            app(IfoodIntegrationService::class)->syncOrderStatus($order->fresh(), $newStatus);
        } catch (\Throwable $e) {
            Log::warning('IfoodIntegrationService failed on updateStatus: '.$e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'status' => $newStatus]);
        }

        return redirect()->back()->with('success', "Pedido #{$order->short_code} atualizado para {$newStatus}.");
    }

    public function assignCourier(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        if ($order->status === Order::STATUS_AWAITING_PAYMENT) {
            $blockedMsg = 'Este pedido aguarda confirmação do pagamento online e não pode ser despachado antes de ser pago.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $blockedMsg], 422);
            }

            return redirect()->back()->with('error', $blockedMsg);
        }

        $validated = $request->validate([
            'courier_id' => ['required', 'uuid', 'exists:couriers,id'],
        ]);

        $courier = Courier::findOrFail($validated['courier_id']);
        $previousStatus = (string) $order->status;

        $order->forceFill([
            'courier_id' => $courier->id,
            'dispatched_at' => now(),
            'status' => Order::STATUS_DISPATCHED,
        ])->save();

        Cache::forget(app(TenantContext::class)->cacheKey('dashboard_stats'));

        try {
            event(new OrderStatusUpdated(
                orderId: $order->id,
                status: Order::STATUS_DISPATCHED,
                previousStatus: $previousStatus,
                type: (string) $order->type,
                tableId: $order->table_id,
            ));
        } catch (\Throwable $e) {
            Log::warning('Broadcast failed after courier assign: '.$e->getMessage());
        }

        $courierDelivery = null;
        try {
            $courierDelivery = app(OrderNotificationService::class)->notifyStatusChange($order->fresh(), Order::STATUS_DISPATCHED, $courier);
        } catch (\Throwable $e) {
            Log::warning('OrderNotificationService failed on assignCourier: '.$e->getMessage());
        }

        try {
            app(IfoodIntegrationService::class)->syncOrderStatus($order->fresh(), Order::STATUS_DISPATCHED);
        } catch (\Throwable $e) {
            Log::warning('IfoodIntegrationService failed on assignCourier: '.$e->getMessage());
        }

        $deliveredLive = is_array($courierDelivery)
            && in_array((string) ($courierDelivery['delivered_via'] ?? ''), ['whatsapp_bridge', 'coexy_meta_proxy', 'api_gateway'], true);

        $msg = $deliveredLive
            ? "Pedido #{$order->short_code} despachado! Endereço e aviso \"Pode vir buscar!\" enviados no WhatsApp de {$courier->name}."
            : "Entregador {$courier->name} vinculado ao pedido #{$order->short_code}.";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'courier_notified' => $deliveredLive,
                'courier_delivery' => $courierDelivery,
                'whatsapp_route_url' => $courier->buildWhatsAppRouteUrl($order),
            ]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Enqueue a thermal bill/conference ticket for a specific order (58mm cash_register).
     */
    public function printBill(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        if ($order->status === Order::STATUS_AWAITING_PAYMENT) {
            $blockedMsg = 'Este pedido aguarda confirmação do pagamento online e só pode ser impresso após ser pago.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $blockedMsg], 422);
            }

            return redirect()->back()->with('error', $blockedMsg);
        }

        $validated = $request->validate([
            'discount_cents' => ['nullable', 'integer', 'min:0'],
        ]);

        $overrideDiscount = array_key_exists('discount_cents', $validated) && $validated['discount_cents'] !== null
            ? round(((int) $validated['discount_cents']) / 100, 2)
            : null;

        try {
            $job = $this->printQueueService->enqueueOrderBill($order, $overrideDiscount);
            $code = $order->short_code ?: strtoupper(substr((string) $order->id, 0, 5));
            $message = "Conta do pedido #{$code} enviada para impressão!";

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'job_id' => $job->id,
                ]);
            }

            return redirect()->back()->with('success', $message);
        } catch (\Throwable $e) {
            Log::error('Error printing order bill', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);

            $msg = 'Erro ao enviar conta do pedido para impressão.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 500);
            }

            return redirect()->back()->with('error', $msg);
        }
    }

    /**
     * Cancels an order with supervisor PIN, processes automatic Mercado Pago total refund
     * when paid online, restores stock, cancels pending kitchen print jobs, and notifies customer on WhatsApp.
     */
    public function cancelAndRefund(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'pin' => ['required', 'string', 'regex:/^\d{4}$/'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ], [
            'pin.required' => 'Informe o código PIN de 4 dígitos.',
            'pin.regex' => 'O código PIN deve conter exatamente 4 dígitos.',
            'reason.required' => 'Informe o motivo do cancelamento (ex.: Acabou a massa).',
        ]);

        $pinCheck = $this->cancelOrDeleteOrderAction->verifySupervisorPin($validated['pin']);
        if (! $pinCheck['valid']) {
            $errMsg = match ($pinCheck['reason']) {
                'too_many_attempts' => 'Muitas tentativas incorretas de PIN. Aguarde 1 minuto.',
                'not_configured' => 'Nenhum PIN de supervisor/administrador configurado em Usuários.',
                default => 'PIN inválido. Tente novamente.',
            };

            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'valid' => false, 'message' => $errMsg], 422);
            }

            return redirect()->back()->with('error', $errMsg);
        }

        if (in_array((string) $order->status, [Order::STATUS_CANCELLED, Order::STATUS_REJECTED], true)) {
            $errMsg = 'Este pedido já está cancelado.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $errMsg], 422);
            }

            return redirect()->back()->with('error', $errMsg);
        }

        $hasApprovedOnlinePayment = $order->online_payment_status === Order::ONLINE_PAYMENT_APPROVED
            && (! empty($order->payment_gateway_id) || Payment::where('order_id', $order->id)->whereNotNull('gateway_id')->exists());

        $refundedOnline = false;
        $refundId = null;

        if ($hasApprovedOnlinePayment) {
            $refundResult = app(\App\Services\PaymentGatewayService::class)->refundPayment($order);
            if (! ($refundResult['success'] ?? false)) {
                $errMsg = (string) ($refundResult['error'] ?? 'Erro ao estornar pagamento no Mercado Pago.');
                if ($request->expectsJson()) {
                    return response()->json(['success' => false, 'message' => $errMsg], 422);
                }

                return redirect()->back()->with('error', $errMsg);
            }
            $refundedOnline = true;
            $refundId = $refundResult['refund_id'] ?? null;
        }

        $previousStatus = (string) $order->status;
        $reason = trim($validated['reason']);

        DB::transaction(function () use ($order, $reason, $refundedOnline): void {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            $tag = $refundedOnline ? "[Cancelado e Estornado MP: {$reason}]" : "[Cancelado: {$reason}]";
            $updatedNotes = trim(implode(' | ', array_filter([$lockedOrder->notes, $tag])));

            $lockedOrder->forceFill([
                'status' => Order::STATUS_CANCELLED,
                'online_payment_status' => $refundedOnline ? Order::ONLINE_PAYMENT_REFUNDED : $lockedOrder->online_payment_status,
                'notes' => $updatedNotes,
            ])->save();

            \App\Models\PrintJob::where('order_id', $lockedOrder->id)
                ->where('status', 'pending')
                ->update(['status' => 'cancelled']);

            try {
                app(\App\Services\ProductStockService::class)->restoreForOrder($lockedOrder);
            } catch (\Throwable $stockEx) {
                Log::warning("Stock restore skipped on cancelAndRefund #{$lockedOrder->id}: ".$stockEx->getMessage());
            }

            if ($lockedOrder->table_id !== null) {
                $hasOtherActiveOrders = Order::where('table_id', $lockedOrder->table_id)
                    ->where('id', '!=', $lockedOrder->id)
                    ->whereNotIn('status', [
                        Order::STATUS_COMPLETED,
                        Order::STATUS_PAID,
                        Order::STATUS_CANCELLED,
                        Order::STATUS_REJECTED,
                        Order::STATUS_AWAITING_PAYMENT,
                    ])
                    ->exists();

                if (! $hasOtherActiveOrders) {
                    Table::where('id', $lockedOrder->table_id)->update(['status' => 'available']);
                }
            }

            Cache::forget(app(TenantContext::class)->cacheKey('dashboard_stats'));
        });

        $freshOrder = $order->fresh();

        try {
            event(new OrderStatusUpdated(
                orderId: $order->id,
                status: Order::STATUS_CANCELLED,
                previousStatus: $previousStatus,
                type: (string) $order->type,
                tableId: $order->table_id,
            ));
        } catch (\Throwable $e) {
            Log::warning('Broadcast failed after cancelAndRefund: '.$e->getMessage());
        }

        try {
            app(OrderNotificationService::class)->notifyOrderCancelledAndRefunded($freshOrder, $reason, $refundedOnline);
        } catch (\Throwable $e) {
            Log::warning('WhatsApp notify failed after cancelAndRefund: '.$e->getMessage());
        }

        try {
            app(IfoodIntegrationService::class)->syncOrderStatus($freshOrder, Order::STATUS_CANCELLED);
        } catch (\Throwable $e) {
            Log::warning('Ifood sync failed after cancelAndRefund: '.$e->getMessage());
        }

        $shortCode = $order->short_code ?: strtoupper(substr((string) $order->id, 0, 5));
        $message = $refundedOnline
            ? "Pedido #{$shortCode} cancelado e estornado automaticamente no Mercado Pago! Cliente avisado no WhatsApp."
            : "Pedido #{$shortCode} cancelado com sucesso! Cliente avisado no WhatsApp.";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'refunded' => $refundedOnline,
                'refund_id' => $refundId,
                'message' => $message,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Transfers a counter/pickup (or walk-in delivery) order to a salon table,
     * preserving items, flavors, and any already-paid payments.
     */
    public function transferToTable(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'target_table_id' => ['required', 'uuid', 'exists:tables,id'],
        ]);

        $targetTable = Table::findOrFail($validated['target_table_id']);

        try {
            $transferred = $this->transferOrderToTableAction->execute($order, $targetTable, $request->user());
        } catch (OrderActionException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], $e->getStatus());
            }

            return redirect()->back()->with('error', $e->getMessage());
        }

        $shortCode = $transferred->short_code ?: strtoupper(substr((string) $transferred->id, 0, 5));
        $message = "Pedido #{$shortCode} transferido para {$targetTable->name} com sucesso!";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'order_id' => $transferred->id,
                'table_id' => $targetTable->id,
                'table_name' => $targetTable->name,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }
}

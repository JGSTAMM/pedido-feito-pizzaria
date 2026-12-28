<?php

namespace App\Application\Checkout;

use App\Application\Printing\PrintQueueService;
use App\Events\OrderCreated;
use App\Models\AbandonedCart;
use App\Models\AdCampaign;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Neighborhood;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PizzaFlavor;
use App\Models\PizzaSize;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\Table;
use App\Services\AvailabilityScheduleService;
use App\Services\ComplementSelectionService;
use App\Services\LoyaltyService;
use App\Services\MetaConversionsService;
use App\Services\PaymentGatewayService;
use App\Services\PizzaPriceService;
use App\Services\ProductStockService;
use App\Services\StoreAvailabilityService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class ProcessOnlineCheckoutAction
{
    public function __construct(
        private readonly PaymentGatewayService $paymentGatewayService,
        private readonly PizzaPriceService $pizzaPriceService,
        private readonly PrintQueueService $printQueueService,
        private readonly StoreAvailabilityService $storeAvailabilityService,
        private readonly ?AvailabilityScheduleService $availabilityScheduleService = null,
        private readonly ?ComplementSelectionService $complementSelectionService = null,
        private readonly ?ProductStockService $productStockService = null,
    ) {}

    public function execute(array $validated): array
    {
        try {
            $availability = $this->storeAvailabilityService->evaluate();
            $isVerifiedTableQrOrder = ! empty($validated['verified_table_qr'])
                && ($validated['type'] ?? null) === 'dine_in'
                && ($validated['payment_method'] ?? null) === 'pay_at_table';

            // Verified in-house Table QR orders stay open even when the online/delivery store is closed
            // (is_open=false or outside delivery hours), blocking only when the cash register itself is closed.
            $canAcceptOrder = $isVerifiedTableQrOrder
                ? (bool) ($availability['is_cash_register_open'] ?? false)
                : (bool) ($availability['is_accepting_orders'] ?? false);

            if (! $canAcceptOrder) {
                $reason = $isVerifiedTableQrOrder ? 'cash_register_closed' : ($availability['reason'] ?? 'store_closed');
                $errorMsg = $isVerifiedTableQrOrder
                    ? __('digital_menu.availability.cash_register_closed')
                    : ($availability['message'] ?? __('digital_menu.availability.store_closed'));

                return [
                    'status' => 403,
                    'payload' => [
                        'success' => false,
                        'reason' => $reason,
                        'error' => $errorMsg,
                    ],
                ];
            }

            [$tableId, $tableError] = $this->resolveDineInTable($validated);

            if ($tableError !== null) {
                return [
                    'status' => 422,
                    'payload' => [
                        'success' => false,
                        'errors' => [
                            'table_code' => [$tableError],
                        ],
                    ],
                ];
            }

            DB::beginTransaction();

            $deliveryFee = $this->resolveDeliveryFee($validated);
            $orderType = ($validated['type'] ?? null) === 'dine_in' ? 'salon' : $validated['type'];

            $isPayAtTable = ($validated['payment_method'] ?? '') === 'pay_at_table';
            $isCash = ($validated['payment_method'] ?? '') === 'cash';
            $goesStraightToKitchen = $isCash || $isPayAtTable;

            $deliveryAddress = $validated['delivery_address'] ?? null;
            $customNeighborhood = trim((string) ($validated['custom_neighborhood'] ?? ''));
            if (($validated['type'] ?? null) === 'delivery' && empty($validated['neighborhood_id']) && $customNeighborhood !== '' && $deliveryAddress !== null) {
                $deliveryAddress = "{$deliveryAddress} - Bairro: {$customNeighborhood}";
            }

            // Use forceFill for fields intentionally excluded from $fillable (status, total_amount)
            $order = new Order;
            $order->forceFill([
                'status' => $goesStraightToKitchen ? Order::STATUS_PENDING : Order::STATUS_AWAITING_PAYMENT,
                'type' => $orderType,
                'table_id' => $tableId,
                'cash_register_id' => $availability['cash_register_id'],
                'customer_name' => $validated['customer_name'],
                'customer_phone' => $validated['customer_phone'] ?? null,
                'neighborhood_id' => $validated['neighborhood_id'] ?? null,
                'delivery_address' => $deliveryAddress,
                'delivery_complement' => $validated['delivery_complement'] ?? null,
                'delivery_fee' => $deliveryFee,
                'total_amount' => 0,
            ]);
            $order->save();

            $itemsTotal = $this->createOrderItems($order, $validated['items']);

            $discountReais = 0.0;
            $appliedCouponCode = null;
            if (! empty($validated['coupon_code'])) {
                $coupon = Coupon::whereRaw('UPPER(code) = ?', [strtoupper(trim((string) $validated['coupon_code']))])->first();
                if ($coupon && $coupon->isValidFor($itemsTotal)) {
                    $discountReais = $coupon->calculateDiscount($itemsTotal, $deliveryFee);
                    $appliedCouponCode = $coupon->code;
                    $coupon->increment('used_count');
                }
            }

            // Cashback redemption
            $cashbackUsedReais = 0.0;
            $cashbackUsedCents = 0;
            if (! empty($validated['use_cashback'])) {
                $cleanedPhone = preg_replace('/\D+/', '', (string) ($validated['customer_phone'] ?? ''));
                $customer = Customer::where('phone', $cleanedPhone)->first();
                if ($customer && $customer->cashback_balance > 0) {
                    $subtotalRemainingCents = (int) round(max(0, ($itemsTotal + $deliveryFee - $discountReais)) * 100);
                    $redeemCents = min((int) $customer->cashback_balance, $subtotalRemainingCents);
                    if ($redeemCents > 0) {
                        $cashbackUsedCents = $redeemCents;
                        $cashbackUsedReais = round($cashbackUsedCents / 100, 2);
                        $customer->decrement('cashback_balance', $cashbackUsedCents);
                    }
                }
            }

            $total = max(0.01, $itemsTotal + $deliveryFee - $discountReais - $cashbackUsedReais);
            $settings = StoreSetting::first();
            $cashbackPct = ($settings && $settings->cashback_enabled) ? (float) $settings->cashback_percentage : 0.0;
            $cashbackEarnedCents = $cashbackPct > 0 ? (int) round(($total * ($cashbackPct / 100)) * 100) : 0;

            // UTM Campaign Attribution
            $utmCampaign = ! empty($validated['utm_campaign']) ? trim((string) $validated['utm_campaign']) : null;
            if ($utmCampaign) {
                $adCamp = AdCampaign::where('utm_campaign', $utmCampaign)->first();
                if ($adCamp) {
                    $adCamp->increment('orders_count');
                    $adCamp->increment('revenue_generated', $total);
                }
            }

            // Recover Abandoned Cart if matching
            $abandonedCartId = null;
            $cartSessionId = $validated['session_id'] ?? null;
            $abandonedCart = null;
            if ($cartSessionId) {
                $abandonedCart = AbandonedCart::where('session_id', $cartSessionId)->where('status', 'abandoned')->first();
            }
            if (! $abandonedCart && ! empty($validated['customer_phone'])) {
                $cleanPhone = preg_replace('/\D+/', '', (string) $validated['customer_phone']);
                $abandonedCart = AbandonedCart::where('customer_phone', $cleanPhone)->where('status', 'abandoned')->latest()->first();
            }
            if ($abandonedCart) {
                $abandonedCartId = $abandonedCart->id;
                $abandonedCart->update([
                    'status' => 'recovered',
                    'recovered_order_id' => $order->id,
                ]);
            }

            $order->forceFill([
                'total_amount' => $total,
                'discount_amount' => (int) round($discountReais * 100),
                'coupon_code' => $appliedCouponCode,
                'cashback_used' => $cashbackUsedCents,
                'cashback_earned' => $cashbackEarnedCents,
                'utm_campaign' => $utmCampaign,
                'abandoned_cart_id' => $abandonedCartId,
                'scheduled_for' => $validated['scheduled_for'] ?? null,
                'source_channel' => $isPayAtTable ? 'table_qr' : 'digital_menu',
            ])->save();

            if ($tableId !== null && $goesStraightToKitchen) {
                Table::where('id', $tableId)->update(['status' => 'occupied']);
            }

            // Start payment BEFORE committing so we can rollback on gateway failure
            $paymentResult = $this->startPayment($order, $validated);

            if (! $paymentResult['success']) {
                DB::rollBack();

                return [
                    'status' => 400,
                    'payload' => [
                        'success' => false,
                        'error' => $paymentResult['error'] ?? __('digital_menu.checkout.payment_creation_failed'),
                    ],
                ];
            }

            DB::commit();

            // Cash and pay_at_table (QR Code comanda da mesa) orders go straight to the kitchen/KDS.
            // Online payments (PIX / Card / Checkout Pro) enqueue kitchen printing and broadcast OrderCreated inside markOrderAsPaidOnline() upon approval.
            if ($goesStraightToKitchen) {
                try {
                    $this->printQueueService->enqueueKitchenTicket($order);
                } catch (Throwable $queueEx) {
                    Log::warning('Failed to enqueue kitchen print job for online order: '.$queueEx->getMessage());
                }

                try {
                    event(new OrderCreated(
                        orderId: $order->id,
                        status: $order->status,
                        type: $orderType,
                        shortCode: $order->short_code ?? '',
                        tableId: $tableId,
                    ));
                } catch (Throwable $broadcastEx) {
                    Log::warning('Broadcast failed for online order: '.$broadcastEx->getMessage());
                }

                if (! empty($order->customer_phone)) {
                    try {
                        app(LoyaltyService::class)->creditForOrder($order);
                    } catch (Throwable $loyaltyEx) {
                        Log::warning('Loyalty credit failed for cash order: '.$loyaltyEx->getMessage());
                    }

                    try {
                        app(MetaConversionsService::class)->sendOrderPurchaseEvent($order);
                    } catch (Throwable $capiEx) {
                        Log::warning('Meta CAPI dispatch failed for cash order: '.$capiEx->getMessage());
                    }

                    if ($isCash) {
                        try {
                            app(\App\Services\OrderNotificationService::class)->notifyOrderReceived($order->fresh());
                        } catch (Throwable $waEx) {
                            Log::warning('WhatsApp order received notification failed for cash order: '.$waEx->getMessage());
                        }
                    }
                }
            }

            return [
                'status' => 201,
                'payload' => [
                    'success' => true,
                    'message' => __('digital_menu.checkout.order_created'),
                    'order_id' => $order->id,
                    'table_id' => $tableId,
                    'payment' => $paymentResult['data'],
                ],
            ];
        } catch (\InvalidArgumentException $validationException) {
            DB::rollBack();

            return [
                'status' => 422,
                'payload' => [
                    'success' => false,
                    'error' => $validationException->getMessage(),
                ],
            ];
        } catch (Throwable $exception) {
            DB::rollBack();
            Log::error('Error creating online order', [
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);

            return [
                'status' => 500,
                'payload' => [
                    'success' => false,
                    'error' => __('digital_menu.errors.checkout_process_failed'),
                ],
            ];
        }
    }

    private function resolveDeliveryFee(array $validated): float
    {
        if (($validated['type'] ?? null) !== 'delivery') {
            return 0.0;
        }

        if (! empty($validated['neighborhood_id'])) {
            $neighborhood = Neighborhood::find($validated['neighborhood_id']);

            return $neighborhood ? (float) $neighborhood->delivery_fee : 15.00;
        }

        $customNeighborhood = trim((string) ($validated['custom_neighborhood'] ?? ''));

        return $customNeighborhood !== '' ? 15.00 : 0.0;
    }

    private function createOrderItems(Order $order, array $items): float
    {
        $total = 0;

        foreach ($items as $item) {
            if ($item['type'] === 'pizza') {
                $total += $this->createPizzaItem($order, $item);

                continue;
            }

            $total += $this->createProductItem($order, $item);
        }

        return $total;
    }

    private function createPizzaItem(Order $order, array $item): float
    {
        $flavorIds = array_values(array_unique((array) ($item['flavor_ids'] ?? [])));
        $selectedFlavors = PizzaFlavor::whereIn('id', $flavorIds)->get()->keyBy('id');

        if (empty($flavorIds) || $selectedFlavors->count() !== count($flavorIds)) {
            throw new \InvalidArgumentException('Um ou mais sabores de pizza selecionados não estão disponíveis no cardápio digital.');
        }

        $unavailableNames = collect($flavorIds)
            ->map(fn ($id) => $selectedFlavors->get($id))
            ->filter(fn (?PizzaFlavor $flavor) => ! $flavor || ! $flavor->is_active_delivery || ! $flavor->show_on_digital_menu)
            ->map(fn (?PizzaFlavor $flavor) => $flavor?->name)
            ->filter()
            ->values();

        if ($unavailableNames->isNotEmpty()) {
            $label = $unavailableNames->implode(', ');
            throw new \InvalidArgumentException(
                $unavailableNames->count() === 1
                    ? "O sabor \"{$label}\" está em falta no momento e não pode ser incluído no pedido."
                    : "Os sabores {$label} estão em falta no momento e não podem ser incluídos no pedido."
            );
        }

        $price = $this->pizzaPriceService->calculateItemPrice(
            $item['pizza_size_id'],
            $item['flavor_ids']
        );

        $size = PizzaSize::find($item['pizza_size_id']);
        $notes = $item['notes'] ?? null;

        if (! empty($item['border_id']) && ! ($size?->is_special_broto_rule)) {
            $borderProd = Product::where('id', $item['border_id'])
                ->where('category', 'Extras')
                ->where('is_active_delivery', true)
                ->where('show_on_digital_menu', true)
                ->first();

            if (! $borderProd) {
                throw new \InvalidArgumentException('A borda selecionada não está disponível no cardápio digital.');
            }

            $price += (float) $borderProd->price;

            if (! $notes || ! str_contains(mb_strtolower((string) $notes), 'borda:')) {
                $notes = $notes ? "Borda: {$borderProd->name} | {$notes}" : "Borda: {$borderProd->name}";
            }
        }

        $subtotal = $price * $item['quantity'];

        $orderItem = OrderItem::create([
            'order_id' => $order->id,
            'pizza_size_id' => $item['pizza_size_id'],
            'quantity' => $item['quantity'],
            'unit_price' => $price,
            'subtotal' => $subtotal,
            'type' => 'pizza',
            'notes' => $notes,
            'description' => $item['description'] ?? ($size ? "Pizza {$size->name}" : 'Pizza'),
        ]);

        $count = count($item['flavor_ids']);
        $fraction = "1/{$count}";

        foreach ($item['flavor_ids'] as $flavorId) {
            $orderItem->flavors()->attach($flavorId, [
                'id' => Str::uuid()->toString(),
                'fraction' => $fraction,
            ]);
        }

        return $subtotal;
    }

    private function createProductItem(Order $order, array $item): float
    {
        $product = Product::findOrFail($item['product_id']);
        if (! $product->is_active_delivery || ! $product->show_on_digital_menu) {
            throw new \InvalidArgumentException("O item '{$product->name}' não está disponível para pedidos no cardápio digital.");
        }

        $scheduleSvc = $this->availabilityScheduleService ?? app(AvailabilityScheduleService::class);
        if (! $scheduleSvc->isProductAvailableNow($product)) {
            throw new \InvalidArgumentException("O item '{$product->name}' não está disponível neste horário ou está esgotado.");
        }

        $stockSvc = $this->productStockService ?? app(ProductStockService::class);
        $stockSvc->consume($product, (int) $item['quantity']);

        $unitPrice = ($product->promotional_price !== null && (float) $product->promotional_price > 0 && (float) $product->promotional_price < (float) $product->price)
            ? (float) $product->promotional_price
            : (float) $product->price;

        $notes = isset($item['notes']) ? trim((string) $item['notes']) : null;
        $description = isset($item['description']) && trim((string) $item['description']) !== ''
            ? trim((string) $item['description'])
            : null;

        if ($notes && ! empty($product->variations)) {
            $primaryNote = trim(explode('|', $notes)[0]);
            foreach ($product->variations as $variation) {
                $varName = trim((string) ($variation['name'] ?? ''));
                if ($varName !== '' && ($varName === $notes || $varName === $primaryNote)) {
                    $unitPrice = (float) ($variation['price'] ?? $unitPrice);
                    $description = $description ?: "{$product->name} ({$varName})";
                    break;
                }
            }
        }

        $complementSvc = $this->complementSelectionService ?? app(ComplementSelectionService::class);
        $complementData = $complementSvc->resolveAndValidateForProduct(
            $product,
            is_array($item['selected_complements'] ?? null) ? $item['selected_complements'] : []
        );

        $unitPrice = round($unitPrice + $complementData['extra_unit_price'], 2);
        if ($complementData['summary'] !== '') {
            $notes = $notes ? "{$complementData['summary']} | {$notes}" : $complementData['summary'];
        }

        $subtotal = $unitPrice * $item['quantity'];

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => $item['quantity'],
            'unit_price' => $unitPrice,
            'subtotal' => $subtotal,
            'type' => 'product',
            'notes' => $notes,
            'selected_complements' => $complementData['snapshots'] !== [] ? $complementData['snapshots'] : null,
            'description' => $description,
        ]);

        return $subtotal;
    }

    private function startPayment(Order $order, array $validated): array
    {
        if (($validated['payment_method'] ?? '') === 'pay_at_table') {
            return [
                'success' => true,
                'data' => [
                    'id' => null,
                    'status' => 'pay_at_table',
                ],
            ];
        }

        if ($validated['payment_method'] === 'cash') {
            return [
                'success' => true,
                'data' => [
                    'id' => null,
                    'status' => 'pending_cash',
                ],
            ];
        }

        $payerEmail = ! empty(trim($validated['payer_email'] ?? ''))
            ? trim($validated['payer_email'])
            : 'cliente.'.preg_replace('/\D/', '', $validated['customer_phone'] ?? '0000').'@pedidofeito.tech';

        if ($validated['payment_method'] === 'pix') {
            return $this->paymentGatewayService->createPixPayment($order, $payerEmail);
        }

        if ($validated['payment_method'] === 'checkout_pro') {
            $slug = app(TenantContext::class)->tenant()?->slug;
            $baseUrl = rtrim((string) config('app.url', 'https://www.pedidofeito.tech'), '/');
            $returnUrl = $slug
                ? "{$baseUrl}/{$slug}/order/{$order->id}/status"
                : "{$baseUrl}/menu/order/{$order->id}/status";

            $prefRes = $this->paymentGatewayService->createCheckoutPreference($order, $returnUrl);
            if (! ($prefRes['success'] ?? false)) {
                return $prefRes;
            }

            return [
                'success' => true,
                'data' => [
                    'checkout_url' => $prefRes['data']['init_point'] ?? null,
                    'preference_id' => $prefRes['data']['preference_id'] ?? null,
                    'status' => 'pending_checkout_pro',
                ],
            ];
        }

        // Card (Credit or Debit) — card_token is mandatory
        if (empty($validated['card_token'])) {
            return [
                'success' => false,
                'error' => 'Token do cartão é obrigatório para pagamento online.',
            ];
        }

        $onlineMethod = $validated['payment_method'] === 'debit_card' ? 'debito' : 'credito_online';

        return $this->paymentGatewayService->createCardPayment(
            $order,
            $validated['card_token'],
            $payerEmail,
            1, // Always 1 installment for food orders
            $onlineMethod
        );
    }

    private function resolveDineInTable(array $validated): array
    {
        if (($validated['type'] ?? null) !== 'dine_in') {
            return [null, null];
        }

        $table = null;

        if (! empty($validated['table_id'])) {
            $table = Table::find($validated['table_id']);
        }

        if (! $table) {
            $tableCode = trim((string) ($validated['table_code'] ?? ''));

            if ($tableCode === '') {
                return [null, __('digital_menu.checkout.errors.table_code_required')];
            }

            $table = Table::query()
                ->whereRaw('LOWER(name) = ?', [strtolower($tableCode)])
                ->first();
        }

        if (! $table) {
            return [null, __('digital_menu.checkout.errors.table_not_found')];
        }

        $isVerifiedTableQr = ! empty($validated['verified_table_qr']);

        if (! $isVerifiedTableQr && $table->activeOrders()->exists()) {
            $ownedOrderIds = (array) session()->get('owned_order_ids', []);
            $ownsActiveOrderOnTable = ! empty($ownedOrderIds)
                && $table->activeOrders()->whereIn('id', $ownedOrderIds)->exists();

            if (! $ownsActiveOrderOnTable) {
                return [null, 'Esta mesa já está ocupada em atendimento. Solicite ao garçom para adicionar itens à comanda da mesa.'];
            }
        }

        return [$table->id, null];
    }
}

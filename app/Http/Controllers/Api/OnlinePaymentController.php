<?php

namespace App\Http\Controllers\Api;

use App\Application\Checkout\ProcessOnlineCheckoutAction;
use App\Application\Checkout\ProcessPaymentWebhookAction;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\PaymentGatewayService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class OnlinePaymentController extends Controller
{
    public function __construct(
        private readonly PaymentGatewayService $paymentGatewayService,
        private readonly ProcessOnlineCheckoutAction $processOnlineCheckoutAction,
        private readonly ProcessPaymentWebhookAction $processPaymentWebhookAction,
    ) {}

    private function tenantExists(string $table): Exists
    {
        $tenantId = app(TenantContext::class)->id();
        $rule = Rule::exists($table, 'id');

        return $tenantId !== null
            ? $rule->where(fn ($query) => $query->where('saas_tenant_id', $tenantId))
            : $rule;
    }

    /**
     * POST /api/online-orders
     *
     * Creates an order from the digital menu and generates a payment.
     * The order stays in "awaiting_payment" until the gateway confirms.
     */
    public function store(Request $request)
    {
        $isPayAtTable = $request->input('payment_method') === 'pay_at_table';

        $validator = Validator::make($request->all(), [
            'customer_name' => $isPayAtTable ? 'nullable|string|max:255' : 'required|string|max:255',
            'customer_phone' => $isPayAtTable ? 'nullable|string|max:20' : 'required|string|max:20',
            'payer_email' => 'nullable|email',
            'type' => 'required|in:pickup,delivery,dine_in',
            'payment_method' => 'required|in:pix,credit_card,debit_card,checkout_pro,cash,pay_at_table',
            'items' => 'required|array|min:1|max:50',
            'items.*.type' => 'required|in:product,pizza',
            'items.*.product_id' => ['required_if:items.*.type,product', 'nullable', 'uuid', $this->tenantExists('products')],
            'items.*.quantity' => 'required|integer|min:1|max:50',
            'items.*.pizza_size_id' => ['required_if:items.*.type,pizza', 'nullable', 'uuid', $this->tenantExists('pizza_sizes')],
            'items.*.flavor_ids' => 'required_if:items.*.type,pizza|nullable|array|min:1',
            'items.*.flavor_ids.*' => ['uuid', $this->tenantExists('pizza_flavors')],
            'items.*.border_id' => ['nullable', 'uuid', $this->tenantExists('products')],
            'items.*.notes' => 'nullable|string|max:500',
            'items.*.description' => 'nullable|string|max:500',
            'items.*.selected_complements' => 'nullable|array|max:50',
            // Delivery — either a registered neighborhood OR a custom one typed by the customer
            'neighborhood_id' => ['nullable', 'string', $this->tenantExists('neighborhoods')],
            'custom_neighborhood' => 'nullable|string|max:100',
            'delivery_address' => 'required_if:type,delivery|nullable|string|max:500',
            'delivery_complement' => 'nullable|string|max:255',
            // Dine-in fields (accepts either table_id or table_code)
            'table_id' => ['nullable', 'string', $this->tenantExists('tables')],
            'table_code' => 'nullable|string|max:50',
            // Card fields (only meaningful for credit_card method)
            'card_token' => 'nullable|string',
            'installments' => 'nullable|integer|min:1|max:12',
            // Coupon & scheduling
            'coupon_code' => 'nullable|string|max:40',
            'scheduled_for' => 'nullable|date',
            'use_cashback' => 'nullable|boolean',
            'utm_campaign' => 'nullable|string|max:100',
            'session_id' => 'nullable|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        if (
            ($validated['type'] ?? null) === 'dine_in'
            && empty($validated['table_id'])
            && empty(trim((string) ($validated['table_code'] ?? '')))
        ) {
            return response()->json([
                'success' => false,
                'errors' => ['table_code' => [__('digital_menu.checkout.errors.table_code_required')]],
            ], 422);
        }

        // Security guard: pay_at_table is ONLY allowed for an active, verified Table QR session matching that exact table
        if ($isPayAtTable) {
            $qrSession = $request->hasSession() ? $request->session()->get('qr_table_session') : null;
            $sessionTableId = is_array($qrSession) ? (string) ($qrSession['table_id'] ?? '') : '';
            $sessionExpiresAt = is_array($qrSession) ? (int) ($qrSession['expires_at'] ?? 0) : 0;
            $requestedTableId = (string) ($validated['table_id'] ?? '');

            if (
                ($validated['type'] ?? null) !== 'dine_in'
                || $sessionTableId === ''
                || $sessionExpiresAt <= now()->timestamp
                || ($requestedTableId !== '' && $requestedTableId !== $sessionTableId)
            ) {
                return response()->json([
                    'success' => false,
                    'error' => 'Sessão da mesa inválida ou expirada. Escaneie o QR Code da sua mesa novamente.',
                ], 422);
            }

            $validated['table_id'] = $sessionTableId;
            $validated['table_code'] = (string) ($qrSession['table_name'] ?? ($validated['table_code'] ?? ''));
            $validated['customer_name'] = trim((string) ($validated['customer_name'] ?? '')) !== ''
                ? trim((string) $validated['customer_name'])
                : 'Cliente ('.($validated['table_code'] ?: 'Mesa').')';
            $validated['customer_phone'] = trim((string) ($validated['customer_phone'] ?? '')) ?: null;
            $validated['verified_table_qr'] = true;
        }

        // Cross-field validation: delivery requires at least one of neighborhood_id or custom_neighborhood
        if (
            ($validated['type'] ?? null) === 'delivery'
            && empty($validated['neighborhood_id'])
            && empty(trim($validated['custom_neighborhood'] ?? ''))
        ) {
            return response()->json([
                'success' => false,
                'errors' => ['neighborhood_id' => [__('digital_menu.checkout.errors.neighborhood_required')]],
            ], 422);
        }

        $result = $this->processOnlineCheckoutAction->execute($validated);

        // Ownership validation: Store order ID in session for polling security
        if ($result['status'] === 201 && isset($result['payload']['order_id'])) {
            $orderId = $result['payload']['order_id'];
            $ownedIds = array_values(array_unique([
                ...((array) session()->get('owned_order_ids', [])),
                $orderId,
            ]));

            session()->put('current_order_id', $orderId);
            session()->put('owned_order_ids', array_slice($ownedIds, -30));

            $response = response()->json($result['payload'], $result['status']);
            if (! empty($validated['customer_phone'])) {
                session()->put('customer_phone', $validated['customer_phone']);
                $response->cookie('customer_phone', $validated['customer_phone'], 60 * 24 * 365);
            }

            return $response;
        }

        return response()->json($result['payload'], $result['status']);
    }

    /**
     * POST /api/payments/webhook/{tenantSlug?}
     *
     * Receives payment notifications from Mercado Pago.
     */
    public function webhook(Request $request, ?string $tenantSlug = null)
    {
        Log::info('Mercado Pago webhook received', $request->all());

        $tenantContext = app(TenantContext::class);
        $resolvedTenantId = $tenantSlug
            ? $tenantContext->resolveBySlug($tenantSlug)?->id
            : $tenantContext->id();

        if ($resolvedTenantId === null) {
            $notificationId = $this->paymentGatewayService->extractNotificationId($request);
            if ($notificationId !== null) {
                $resolvedTenantId = Order::withoutGlobalScopes()
                    ->where('payment_gateway_id', (string) $notificationId)
                    ->value('saas_tenant_id');
            }
        }

        $result = $resolvedTenantId !== null
            ? $tenantContext->runForTenant($resolvedTenantId, fn () => $this->processPaymentWebhookAction->execute($request))
            : $this->processPaymentWebhookAction->execute($request);

        return response()->json($result['payload'], $result['status']);
    }

    /**
     * GET /api/orders/{id}/payment-status
     *
     * Allows the customer to poll for payment confirmation.
     */
    public function paymentStatus(Request $request, string $orderId)
    {
        $order = Order::find($orderId);

        if (! $order) {
            return response()->json([
                'success' => false,
                'error' => __('digital_menu.errors.order_not_found'),
            ], 404);
        }

        if (! $this->isAuthorizedToViewPaymentStatus($request, $order)) {
            Log::warning('Unauthorized order status access attempt (IDOR)', [
                'requested_order_id' => $orderId,
                'session_order_id' => session()->get('current_order_id'),
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return response()->json([
                'success' => false,
                'error' => __('digital_menu.errors.unauthorized_order_access'),
            ], 403);
        }

        $gatewayError = false;

        // Check directly with gateway if still pending
        if ($order->status === Order::STATUS_AWAITING_PAYMENT && $order->payment_gateway_id) {
            $pollGateway = function () use ($order, &$gatewayError): void {
                try {
                    $gatewayStatus = $this->paymentGatewayService->checkPaymentStatus($order);

                    if (
                        $gatewayStatus &&
                        ! in_array($gatewayStatus, ['pending', 'in_process']) &&
                        $gatewayStatus !== $order->online_payment_status
                    ) {
                        // Webhook may have been delayed — process ANY conclusive status now
                        $this->paymentGatewayService->handleWebhook([
                            'type' => 'payment',
                            'data' => ['id' => $order->payment_gateway_id],
                        ]);
                        $order->refresh();
                    }
                } catch (\Throwable $e) {
                    $gatewayError = true;
                    Log::error('Gateway polling failed: '.$e->getMessage(), [
                        'order_id' => $order->id,
                        'trace' => $e->getTraceAsString(),
                    ]);
                }
            };

            $tenantContext = app(TenantContext::class);
            if ($tenantContext->id() === null && ! empty($order->saas_tenant_id)) {
                $tenantContext->runForTenant((string) $order->saas_tenant_id, $pollGateway);
            } else {
                $pollGateway();
            }
        }

        return response()->json([
            'success' => true,
            'gateway_error' => $gatewayError,
            'message' => __('digital_menu.checkout.payment_status_loaded'),
            'order_id' => $order->id,
            'order_code' => $order->short_code,
            'status' => $order->status,
            'payment_status' => $order->online_payment_status,
            'payment_method_online' => $order->payment_method_online,
            'type' => $order->type,
            'customer_name' => $order->customer_name,
            'is_paid' => $order->isPaidOnline(),
            'is_accepted' => $order->status === Order::STATUS_ACCEPTED,
            'pix_qr_code' => $order->pix_qr_code,
            'pix_qr_code_base64' => $order->pix_qr_code_base64,
        ]);
    }

    private function isAuthorizedToViewPaymentStatus(Request $request, Order $order): bool
    {
        if (session()->get('current_order_id') === $order->id) {
            return true;
        }

        $ownedIds = (array) session()->get('owned_order_ids', []);
        if (in_array($order->id, $ownedIds, true)) {
            return true;
        }

        $user = $request->user();
        if ($user && in_array(strtolower(trim((string) $user->role)), ['admin', 'cashier', 'caixa', 'waiter', 'garcom'], true)) {
            return true;
        }

        return false;
    }

    private function normalizePhone(?string $phone): string
    {
        return preg_replace('/\D+/', '', (string) $phone) ?? '';
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\StoreSetting;
use App\Services\PaymentGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

class PublicOrderPaymentController extends Controller
{
    private const IGNORED_RETURN_PARAMS = [
        'collection_id',
        'collection_status',
        'payment_id',
        'status',
        'external_reference',
        'payment_type',
        'merchant_order_id',
        'preference_id',
        'site_id',
        'processing_mode',
        'merchant_account_id',
    ];

    public function __construct(
        private readonly PaymentGatewayService $paymentGatewayService,
    ) {}

    public function show(Request $request, string $storeSlug, Order $order): Response
    {
        abort_unless(
            $request->hasValidSignatureWhileIgnoring(self::IGNORED_RETURN_PARAMS),
            403,
            'Link de pagamento inválido ou expirado.'
        );

        // If returning from Mercado Pago Checkout Pro with an approved payment_id, reconcile immediately
        $returnedPaymentId = trim((string) ($request->query('payment_id') ?: $request->query('collection_id') ?: ''));
        if (
            $returnedPaymentId !== ''
            && preg_match('/^\d{1,25}$/', $returnedPaymentId)
            && $order->status === Order::STATUS_AWAITING_PAYMENT
            && $order->paid_at === null
        ) {
            $verification = $this->paymentGatewayService->verifyApprovedGatewayPayment(
                $returnedPaymentId,
                (float) $order->total_amount
            );
            if ($verification['approved']) {
                $this->paymentGatewayService->markOrderAsPaidOnline($order, $returnedPaymentId);
                $order->refresh();
            }
        }

        $order->load(['items.product', 'items.flavors', 'items.pizzaSize', 'neighborhood']);
        $settings = StoreSetting::first();
        $expiresAt = now()->addHours(24);

        return Inertia::render('CustomerMenu/OrderPaymentLink', [
            'storeSlug' => $storeSlug,
            'store' => [
                'name' => $settings?->store_name ?: 'Pedido Feito',
                'logo_url' => $settings?->logo_url,
                'phone' => $settings?->whatsapp_phone_number ?: $settings?->phone,
            ],
            'order' => $this->serializeOrder($order),
            'hasOnlineGateway' => $this->paymentGatewayService->hasConfiguredAccessToken(),
            'endpoints' => [
                'status' => URL::temporarySignedRoute('public.order.pay.status', $expiresAt, [
                    'storeSlug' => $storeSlug,
                    'order' => $order->id,
                ]),
                'generatePix' => URL::temporarySignedRoute('public.order.pay.pix', $expiresAt, [
                    'storeSlug' => $storeSlug,
                    'order' => $order->id,
                ]),
                'createCardLink' => URL::temporarySignedRoute('public.order.pay.card', $expiresAt, [
                    'storeSlug' => $storeSlug,
                    'order' => $order->id,
                ]),
            ],
        ]);
    }

    public function status(string $storeSlug, Order $order): JsonResponse
    {
        if (
            $order->status === Order::STATUS_AWAITING_PAYMENT
            && $order->paid_at === null
            && ! empty($order->payment_gateway_id)
        ) {
            try {
                $verification = $this->paymentGatewayService->verifyApprovedGatewayPayment(
                    $order->payment_gateway_id,
                    (float) $order->total_amount
                );
                if ($verification['approved']) {
                    $this->paymentGatewayService->markOrderAsPaidOnline($order, $order->payment_gateway_id);
                    $order->refresh();
                }
            } catch (\Throwable $e) {
                Log::debug("PublicOrderPaymentController status poll sync skipped for #{$order->id}: ".$e->getMessage());
            }
        }

        $order->load(['items.product', 'items.flavors', 'items.pizzaSize', 'neighborhood']);

        return response()->json([
            'success' => true,
            'order' => $this->serializeOrder($order),
        ]);
    }

    public function generatePix(string $storeSlug, Order $order): JsonResponse
    {
        if ($order->paid_at !== null || $order->online_payment_status === Order::ONLINE_PAYMENT_APPROVED) {
            return response()->json([
                'success' => true,
                'already_paid' => true,
                'order' => $this->serializeOrder($order->fresh(['items.product', 'items.flavors', 'items.pizzaSize', 'neighborhood'])),
            ]);
        }

        if (! $this->paymentGatewayService->hasConfiguredAccessToken()) {
            return response()->json([
                'success' => false,
                'error' => 'O pagamento online via Mercado Pago ainda não está ativo para esta loja.',
            ], 422);
        }

        $payerEmail = trim((string) ($order->payer_email ?: 'cliente@pedidofeito.tech'));
        $result = $this->paymentGatewayService->createPixPayment($order, $payerEmail, (float) $order->total_amount);

        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'error' => $result['error'] ?? 'Não foi possível gerar o PIX no momento.',
            ], 422);
        }

        $order->refresh()->load(['items.product', 'items.flavors', 'items.pizzaSize', 'neighborhood']);

        return response()->json([
            'success' => true,
            'order' => $this->serializeOrder($order),
            'pix' => $result['data'] ?? [],
        ]);
    }

    public function createCardLink(string $storeSlug, Order $order): JsonResponse
    {
        if ($order->paid_at !== null || $order->online_payment_status === Order::ONLINE_PAYMENT_APPROVED) {
            return response()->json([
                'success' => true,
                'already_paid' => true,
            ]);
        }

        if (! $this->paymentGatewayService->hasConfiguredAccessToken()) {
            return response()->json([
                'success' => false,
                'error' => 'O pagamento online via Mercado Pago ainda não está ativo para esta loja.',
            ], 422);
        }

        $returnUrl = URL::temporarySignedRoute('public.order.pay', now()->addHours(24), [
            'storeSlug' => $storeSlug,
            'order' => $order->id,
        ]);

        $result = $this->paymentGatewayService->createCheckoutPreference($order, $returnUrl);

        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'error' => $result['error'] ?? 'Não foi possível gerar o link de cartão no momento.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'checkout_url' => $result['data']['init_point'] ?? null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeOrder(Order $order): array
    {
        $items = $order->items->map(function ($item) {
            $isPizza = in_array($item->type, ['pizza', 'pizza_custom'], true) || $item->pizzaSize !== null;
            $flavorNames = $item->flavors->pluck('name')->filter()->values()->all();
            $name = $isPizza
                ? 'Pizza '.($item->pizzaSize?->name ?: '').(! empty($flavorNames) ? ' ('.implode(' / ', $flavorNames).')' : '')
                : ($item->description ?: ($item->product?->name ?: 'Item'));

            return [
                'id' => $item->id,
                'name' => trim($name),
                'quantity' => (int) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'subtotal' => (float) $item->subtotal,
                'notes' => $item->notes,
            ];
        })->values()->all();

        $discountAmount = round(((int) ($order->discount_amount ?? 0)) / 100, 2);

        return [
            'id' => $order->id,
            'short_code' => $order->short_code ?: strtoupper(substr((string) $order->id, 0, 5)),
            'status' => (string) $order->status,
            'online_payment_status' => $order->online_payment_status,
            'payment_method_online' => $order->payment_method_online,
            'is_paid' => $order->paid_at !== null || $order->online_payment_status === Order::ONLINE_PAYMENT_APPROVED,
            'type' => (string) $order->type,
            'customer_name' => $order->customer_name,
            'delivery_address' => $order->delivery_address,
            'delivery_complement' => $order->delivery_complement,
            'neighborhood_name' => $order->neighborhood?->name,
            'delivery_fee' => (float) ($order->delivery_fee ?? 0),
            'discount_amount' => $discountAmount,
            'total_amount' => (float) $order->total_amount,
            'notes' => $order->notes,
            'pix_qr_code' => $order->pix_qr_code,
            'pix_qr_code_base64' => $order->pix_qr_code_base64,
            'created_at' => $order->created_at?->format('d/m/Y H:i'),
            'paid_at' => $order->paid_at?->format('H:i'),
            'items' => $items,
        ];
    }
}

<?php

namespace App\Services;

use App\Application\Printing\PrintQueueService;
use App\Events\OrderCreated;
use App\Events\OrderStatusUpdated;
use App\Models\Order;
use App\Models\Payment;
use App\Models\SaasInvoice;
use App\Models\StoreSetting;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use MercadoPago\Client\Common\RequestOptions;
use MercadoPago\Client\Payment\PaymentClient;
use MercadoPago\Client\Payment\PaymentRefundClient;
use MercadoPago\Client\Preference\PreferenceClient;
use MercadoPago\Exceptions\MPApiException;
use MercadoPago\MercadoPagoConfig;

class PaymentGatewayService
{
    public function __construct()
    {
        $this->syncAccessToken();
    }

    public function hasConfiguredAccessToken(): bool
    {
        $dbToken = trim((string) (StoreSetting::first()?->mercadopago_access_token ?? ''));
        $envToken = trim((string) config('services.mercadopago.access_token', ''));

        return $dbToken !== '' || $envToken !== '';
    }

    /**
     * Create a Mercado Pago Checkout Pro preference link (for online card / PIX hosted checkout).
     *
     * @return array{success: bool, data?: array<string, mixed>, error?: string}
     */
    public function createCheckoutPreference(Order $order, string $returnUrl): array
    {
        $this->syncAccessToken();
        $storeName = StoreSetting::first()?->store_name ?: 'Pedido Feito';
        $shortCode = $order->short_code ?: strtoupper(substr((string) $order->id, 0, 5));

        try {
            $client = new PreferenceClient;
            $requestBody = [
                'items' => [[
                    'id' => (string) $order->id,
                    'title' => "Pedido #{$shortCode} - {$storeName}",
                    'quantity' => 1,
                    'currency_id' => 'BRL',
                    'unit_price' => round((float) $order->total_amount, 2),
                ]],
                'payer' => [
                    'name' => (string) ($order->customer_name ?: 'Cliente'),
                    'email' => (string) ($order->payer_email ?: 'cliente@pedidofeito.tech'),
                ],
                'external_reference' => (string) $order->id,
                'back_urls' => [
                    'success' => $returnUrl,
                    'pending' => $returnUrl,
                    'failure' => $returnUrl,
                ],
                'auto_return' => 'approved',
                'payment_methods' => [
                    'excluded_payment_types' => [
                        ['id' => 'ticket'],
                    ],
                ],
            ];

            $webhookUrl = $this->resolveNotificationUrl();
            if ($webhookUrl !== null) {
                $requestBody['notification_url'] = $webhookUrl;
            }

            $preference = $client->create($requestBody);
            $checkoutUrl = (string) ($preference->init_point ?: $preference->sandbox_init_point ?: '');

            if ($checkoutUrl === '') {
                return [
                    'success' => false,
                    'error' => 'Não foi possível gerar o link de pagamento no Mercado Pago.',
                ];
            }

            // Allow Checkout Pro webhook to bind the resulting payment_id cleanly
            $order->update([
                'payment_method_online' => 'checkout_pro',
                'payment_gateway_id' => null,
                'online_payment_status' => Order::ONLINE_PAYMENT_PENDING,
            ]);

            return [
                'success' => true,
                'data' => [
                    'preference_id' => $preference->id,
                    'init_point' => $checkoutUrl,
                ],
            ];
        } catch (MPApiException $e) {
            Log::error("Mercado Pago Checkout Pro error for order #{$order->id}", [
                'status' => $e->getApiResponse()->getStatusCode(),
                'content' => $e->getApiResponse()->getContent(),
            ]);

            return [
                'success' => false,
                'error' => 'Não foi possível gerar o link de pagamento com cartão no momento.',
            ];
        } catch (\Throwable $e) {
            Log::error("Error creating Checkout Pro preference for order #{$order->id}: ".$e->getMessage());

            return [
                'success' => false,
                'error' => 'Erro interno ao gerar link de pagamento com cartão.',
            ];
        }
    }

    private function syncAccessToken(): void
    {
        // Read access token from active tenant's StoreSetting first, falling back to .env config.
        $dbToken = StoreSetting::first()?->mercadopago_access_token;
        $token = $dbToken ?: (string) config('services.mercadopago.access_token', '');

        MercadoPagoConfig::setAccessToken($token);
    }

    private function resolveNotificationUrl(): ?string
    {
        $webhookUrl = rtrim((string) config('services.mercadopago.webhook_url', ''), '/');
        if ($webhookUrl === '' || ! str_starts_with($webhookUrl, 'https://')) {
            return null;
        }

        $slug = app(TenantContext::class)->tenant()?->slug;
        if (! empty($slug) && ! str_ends_with($webhookUrl, '/'.$slug)) {
            return $webhookUrl.'/'.rawurlencode($slug);
        }

        return $webhookUrl;
    }

    public function extractNotificationId(Request $request): ?string
    {
        $notificationId = $request->input('data.id')
            ?? $request->query('data.id')
            ?? $request->input('id')
            ?? $request->query('id');

        if ($notificationId === null || ! is_scalar($notificationId)) {
            return null;
        }

        $clean = trim((string) $notificationId);

        return $clean !== '' ? $clean : null;
    }

    public function validateWebhookSignature(Request $request): bool
    {
        $this->syncAccessToken();
        $secret = (string) config('services.mercadopago.webhook_secret');
        if ($secret === '') {
            if (app()->isProduction()) {
                Log::error('Mercado Pago webhook rejected: MERCADOPAGO_WEBHOOK_SECRET is not configured in production.');

                return false;
            }

            // Non-production local/dev fallback: require existing bound order before checking gateway
            Log::warning('Mercado Pago webhook secret is not configured. Falling back to direct API verification (non-production only).');

            $notificationId = $this->extractNotificationId($request);
            if ($notificationId === null || ! preg_match('/^\d{1,25}$/', $notificationId)) {
                return false;
            }

            if (! Order::where('payment_gateway_id', $notificationId)->exists()) {
                return false;
            }

            try {
                $payment = $this->fetchPaymentFromGateway($notificationId);

                return isset($payment->id);
            } catch (\Throwable $e) {
                Log::error('Direct gateway payment verification failed: '.$e->getMessage());

                return false;
            }
        }

        $signatureHeader = (string) $request->header('x-signature', '');
        $requestId = (string) $request->header('x-request-id', '');
        $notificationId = $this->extractNotificationId($request);

        if ($signatureHeader === '' || $requestId === '' || $notificationId === null) {
            return false;
        }

        $parts = collect(explode(',', $signatureHeader))
            ->map(fn (string $segment) => trim($segment))
            ->filter();

        $signatureData = [];
        foreach ($parts as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, null);
            if ($key !== null && $value !== null) {
                $signatureData[strtolower(trim($key))] = trim($value);
            }
        }

        $ts = $signatureData['ts'] ?? null;
        $receivedSignature = $signatureData['v1'] ?? null;

        if ($ts === null || $receivedSignature === null) {
            return false;
        }

        // Replay attack prevention: maximum 300 seconds drift allowed
        if (abs(time() - (int) $ts) > 300) {
            Log::warning('Mercado Pago webhook rejected: timestamp drift exceeds 300s', [
                'ts' => $ts,
                'current_time' => time(),
            ]);

            return false;
        }

        $manifest = "id:{$notificationId};request-id:{$requestId};ts:{$ts};";
        $computedSignature = hash_hmac('sha256', $manifest, $secret);

        return hash_equals($computedSignature, $receivedSignature);
    }

    /**
     * Create a PIX payment via Mercado Pago.
     *
     * @param  string  $payerEmail  Email do pagador (obrigatório para PIX)
     * @return array ['success' => bool, 'data' => [...]]
     */
    public function createPixPayment(Order $order, string $payerEmail, ?float $amount = null, int $maxRetries = 3): array
    {
        $this->syncAccessToken();
        $storeName = StoreSetting::first()?->store_name ?: 'Pedido Feito';

        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            try {
                $client = new PaymentClient;

                $requestBody = [
                    'transaction_amount' => $amount !== null ? (float) $amount : (float) $order->total_amount,
                    'description' => "Pedido #{$order->id} - {$storeName}",
                    'payment_method_id' => 'pix',
                    'payer' => [
                        'email' => $payerEmail,
                        'first_name' => 'Cliente',
                        'last_name' => 'PedidoFeito',
                    ],
                    'external_reference' => (string) $order->id.'_'.time(),
                ];

                $webhookUrl = $this->resolveNotificationUrl();
                if ($webhookUrl !== null) {
                    $requestBody['notification_url'] = $webhookUrl;
                }

                $options = new RequestOptions;
                $options->setCustomHeaders([
                    'X-Idempotency-Key: '.(string) $order->id.'_'.time().'_'.$attempt,
                ]);

                Log::info("Creating PIX payment for order #{$order->id} (Attempt {$attempt})", $requestBody);
                $payment = $client->create($requestBody, $options);

                // Extract PIX data
                $pixData = $payment->point_of_interaction?->transaction_data ?? null;

                // Update order with gateway info
                $order->update([
                    'payment_gateway_id' => $payment->id,
                    'payment_method_online' => 'pix',
                    'online_payment_status' => $payment->status,
                    'pix_qr_code' => $pixData?->qr_code ?? null,
                    'pix_qr_code_base64' => $pixData?->qr_code_base64 ?? null,
                ]);

                Log::info("PIX payment created for order #{$order->id}", [
                    'gateway_id' => $payment->id,
                    'status' => $payment->status,
                ]);

                return [
                    'success' => true,
                    'data' => [
                        'gateway_payment_id' => $payment->id,
                        'status' => $payment->status,
                        'qr_code' => $pixData?->qr_code ?? null,
                        'qr_code_base64' => $pixData?->qr_code_base64 ?? null,
                        'ticket_url' => $pixData?->ticket_url ?? null,
                        'expires_at' => $payment->date_of_expiration ?? null,
                    ],
                ];
            } catch (MPApiException $e) {
                $response = $e->getApiResponse();
                $statusCode = $response->getStatusCode();
                $content = $response->getContent();

                Log::error("Mercado Pago API error creating PIX for order #{$order->id}", [
                    'status' => $statusCode,
                    'content' => $content,
                    'attempt' => $attempt,
                ]);

                // Detect circuit breaker / internal errors from sandbox
                $errorMessage = $content['message'] ?? '';
                $isCircuitBreaker = str_contains(json_encode($content), 'circuit breaker');
                $isCommunicationError = str_contains($errorMessage, 'communication_error');
                $isInternalError = ($statusCode === 500) || str_contains($errorMessage, 'internal');

                // Retry on transient sandbox errors
                if (($isCommunicationError || $isCircuitBreaker || $isInternalError) && $attempt < $maxRetries) {
                    $delay = $attempt * 2; // 2s, 4s exponential backoff
                    Log::warning("Retrying PIX payment for order #{$order->id} (attempt {$attempt}/{$maxRetries}) after {$delay}s delay");
                    sleep($delay);

                    continue; // Go to next loop iteration
                }

                if ($isCircuitBreaker || $isInternalError) {
                    return [
                        'success' => false,
                        'error' => 'O serviço PIX do Mercado Pago está temporariamente indisponível (sandbox). Tente novamente em alguns minutos ou use outro método de pagamento.',
                        'details' => $content,
                    ];
                }

                return [
                    'success' => false,
                    'error' => 'Não foi possível gerar o pagamento PIX no momento. Verifique os dados ou tente outro método.',
                ];
            } catch (\Exception $e) {
                Log::error("Error creating PIX payment for order #{$order->id} (Attempt {$attempt}): ".$e->getMessage(), [
                    'exception' => $e,
                ]);

                if ($attempt < $maxRetries) {
                    $delay = $attempt * 2;
                    Log::warning("Retrying PIX payment for order #{$order->id} due to generic exception (attempt {$attempt}/{$maxRetries}) after {$delay}s delay");
                    sleep($delay);

                    continue;
                }

                return [
                    'success' => false,
                    'error' => 'Erro interno ao processar pagamento PIX. Tente novamente.',
                ];
            }
        }

        return [
            'success' => false,
            'error' => 'Erro interno ao processar pagamento.',
        ];
    }

    /**
     * Create a standalone PIX payment via Mercado Pago (used by POS counter checkout before order creation).
     */
    public function createStandalonePixPayment(
        float $amount,
        string $description = 'Venda Balcão - Pedido Feito Pizzaria',
        string $payerEmail = 'pagamento@pedidofeito.com',
        int $maxRetries = 3
    ): array {
        $this->syncAccessToken();
        $reference = 'pos_'.uniqid('', true);

        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            try {
                $client = new PaymentClient;

                $requestBody = [
                    'transaction_amount' => round($amount, 2),
                    'description' => $description,
                    'payment_method_id' => 'pix',
                    'payer' => [
                        'email' => $payerEmail,
                        'first_name' => 'Cliente',
                        'last_name' => 'Balcao',
                    ],
                    'external_reference' => $reference,
                ];

                $webhookUrl = $this->resolveNotificationUrl();
                if ($webhookUrl !== null) {
                    $requestBody['notification_url'] = $webhookUrl;
                }

                $options = new RequestOptions;
                $options->setCustomHeaders([
                    'X-Idempotency-Key: '.$reference.'_'.$attempt,
                ]);

                Log::info("Creating standalone POS PIX payment (Attempt {$attempt})", [
                    'amount' => $amount,
                    'reference' => $reference,
                ]);

                $payment = $client->create($requestBody, $options);
                $pixData = $payment->point_of_interaction?->transaction_data ?? null;

                return [
                    'success' => true,
                    'data' => [
                        'gateway_payment_id' => (string) $payment->id,
                        'status' => $payment->status,
                        'qr_code' => $pixData?->qr_code ?? null,
                        'qr_code_base64' => $pixData?->qr_code_base64 ?? null,
                        'ticket_url' => $pixData?->ticket_url ?? null,
                        'expires_at' => $payment->date_of_expiration ?? null,
                    ],
                ];
            } catch (MPApiException $e) {
                $response = $e->getApiResponse();
                $statusCode = $response->getStatusCode();
                $content = $response->getContent();
                $errorMessage = $content['message'] ?? '';

                Log::error('Mercado Pago API error creating standalone POS PIX', [
                    'status' => $statusCode,
                    'content' => $content,
                    'attempt' => $attempt,
                ]);

                $isCircuitBreaker = str_contains(json_encode($content), 'circuit breaker');
                $isCommunicationError = str_contains($errorMessage, 'communication_error');
                $isInternalError = ($statusCode === 500) || str_contains($errorMessage, 'internal');

                if (($isCommunicationError || $isCircuitBreaker || $isInternalError) && $attempt < $maxRetries) {
                    sleep($attempt * 2);

                    continue;
                }

                return [
                    'success' => false,
                    'error' => 'Não foi possível gerar o QR Code PIX no momento.',
                ];
            } catch (\Exception $e) {
                Log::error('Error creating standalone POS PIX payment: '.$e->getMessage(), [
                    'attempt' => $attempt,
                ]);

                if ($attempt < $maxRetries) {
                    sleep($attempt * 2);

                    continue;
                }

                return [
                    'success' => false,
                    'error' => 'Erro interno ao processar pagamento PIX.',
                ];
            }
        }

        return [
            'success' => false,
            'error' => 'Erro interno ao processar pagamento.',
        ];
    }

    /**
     * Check payment status directly from gateway by gateway payment ID.
     */
    public function checkGatewayPaymentStatus(string|int $gatewayPaymentId): ?string
    {
        try {
            $payment = $this->fetchPaymentFromGateway($gatewayPaymentId);

            return $payment->status ?? null;
        } catch (\Exception $e) {
            Log::error("Error checking gateway payment status #{$gatewayPaymentId}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Create a card payment via Mercado Pago.
     *
     * @param  string  $token  Card token from MercadoPago.js
     * @param  int  $installments  Número de parcelas
     */
    public function createCardPayment(
        Order $order,
        string $token,
        string $payerEmail,
        int $installments = 1,
        string $onlineMethod = 'credito_online'
    ): array {
        $this->syncAccessToken();
        $storeName = StoreSetting::first()?->store_name ?: 'Pedido Feito';

        try {
            $client = new PaymentClient;

            $requestBody = [
                'transaction_amount' => (float) $order->total_amount,
                'description' => "Pedido #{$order->id} - {$storeName}",
                'token' => $token,
                'installments' => $installments,
                'payer' => [
                    'email' => $payerEmail,
                ],
                'external_reference' => (string) $order->id.'_'.time(),
            ];

            $webhookUrl = $this->resolveNotificationUrl();
            if ($webhookUrl !== null) {
                $requestBody['notification_url'] = $webhookUrl;
            }

            $payment = $client->create($requestBody);

            $order->update([
                'payment_gateway_id' => $payment->id,
                'payment_method_online' => $onlineMethod,
                'online_payment_status' => $payment->status,
            ]);

            // If rejected or cancelled immediately on synchronous card submission, report failure so caller rolls back
            if (in_array((string) $payment->status, ['rejected', 'cancelled'], true)) {
                return [
                    'success' => false,
                    'error' => 'Pagamento com cartão recusado pela operadora. Verifique os dados ou utilize outro cartão.',
                    'data' => [
                        'gateway_payment_id' => $payment->id,
                        'status' => $payment->status,
                        'status_detail' => $payment->status_detail ?? null,
                    ],
                ];
            }

            // If approved immediately
            if ($payment->status === 'approved') {
                $this->markOrderAsPaidOnline($order, $payment->id);
            }

            Log::info("Card payment created for order #{$order->id}", [
                'gateway_id' => $payment->id,
                'status' => $payment->status,
            ]);

            return [
                'success' => true,
                'data' => [
                    'gateway_payment_id' => $payment->id,
                    'status' => $payment->status,
                    'status_detail' => $payment->status_detail ?? null,
                ],
            ];
        } catch (MPApiException $e) {
            Log::error("Mercado Pago API error creating card payment for order #{$order->id}", [
                'status' => $e->getApiResponse()->getStatusCode(),
                'content' => $e->getApiResponse()->getContent(),
            ]);

            return [
                'success' => false,
                'error' => 'Erro ao processar pagamento com cartão.',
            ];
        } catch (\Exception $e) {
            Log::error("Error creating card payment for order #{$order->id}: ".$e->getMessage(), [
                'exception' => $e,
            ]);

            return [
                'success' => false,
                'error' => 'Erro interno ao processar pagamento com cartão.',
            ];
        }
    }

    /**
     * Process webhook notification from Mercado Pago.
     */
    public function handleWebhook(array $payload): bool
    {
        if (($payload['type'] ?? '') !== 'payment') {
            return true; // Not a payment notification, ignore
        }

        $paymentId = $payload['data']['id'] ?? null;
        if (! $paymentId) {
            Log::warning('Webhook received without payment ID');

            return false;
        }

        try {
            $payment = $this->fetchPaymentFromGateway($paymentId);
            $rawRef = (string) ($payment->external_reference ?? '');
            $cleanOrderId = explode('_', $rawRef)[0];

            DB::beginTransaction();
            try {
                /** @var Order|null $order */
                $order = ($cleanOrderId !== '' ? Order::where('id', $cleanOrderId)->lockForUpdate()->first() : null)
                    ?? Order::where('payment_gateway_id', (string) $paymentId)->lockForUpdate()->first();

                if (! $order) {
                    DB::rollBack();
                    Log::warning("Webhook: Order not found for external_reference: {$rawRef}");

                    return false;
                }

                // Prevent a stale or unrelated payment notification from overwriting a bound gateway payment ID
                if (! empty($order->payment_gateway_id) && (string) $order->payment_gateway_id !== (string) $paymentId) {
                    DB::commit();
                    Log::warning("Webhook: Ignoring payment #{$paymentId} because order #{$order->id} is bound to #{$order->payment_gateway_id}");

                    return true;
                }

                $isTableFloorPix = in_array((string) $order->type, ['dine_in', 'salon'], true)
                    && $order->status !== Order::STATUS_AWAITING_PAYMENT;

                if ($payment->status === 'approved') {
                    $currency = strtoupper((string) ($payment->currency_id ?? 'BRL'));
                    if ($currency !== 'BRL') {
                        DB::rollBack();
                        Log::error("Webhook: Currency mismatch on payment #{$paymentId} for order #{$order->id}: {$currency}");

                        return false;
                    }

                    if (! $isTableFloorPix && isset($payment->transaction_amount)) {
                        $expectedAmount = (float) $order->total_amount;
                        $paidAmount = (float) $payment->transaction_amount;
                        if ($paidAmount + 0.01 < $expectedAmount) {
                            DB::rollBack();
                            Log::error("Webhook: Amount mismatch on payment #{$paymentId} for order #{$order->id}", [
                                'expected' => $expectedAmount,
                                'received' => $paidAmount,
                            ]);

                            return false;
                        }
                    }
                }

                $alreadyPaidOrCompleted = $order->paid_at !== null
                    || $order->online_payment_status === Order::ONLINE_PAYMENT_APPROVED
                    || in_array((string) $order->status, [Order::STATUS_COMPLETED, Order::STATUS_PAID, 'delivered'], true);

                // Never allow a late rejected/cancelled webhook to clobber an already paid or completed order
                if (in_array((string) $payment->status, ['rejected', 'cancelled'], true) && $alreadyPaidOrCompleted) {
                    DB::commit();
                    Log::info("Webhook: Ignoring late {$payment->status} notification for already paid/completed order #{$order->id}");

                    return true;
                }

                $previousStatus = (string) ($order->online_payment_status ?? $order->status ?? 'awaiting_payment');
                $postCommitEvents = [];

                Log::info("Webhook: Payment #{$paymentId} for order #{$order->id} — status: {$payment->status}");

                switch ($payment->status) {
                    case 'approved':
                        $this->markOrderAsPaidOnline($order, $paymentId);
                        try {
                            app(MetaConversionsService::class)->sendOrderPurchaseEvent($order->fresh());
                        } catch (\Throwable $capiEx) {
                            Log::warning('Meta CAPI dispatch failed after PIX approval: '.$capiEx->getMessage());
                        }
                        $postCommitEvents[] = new OrderStatusUpdated(
                            orderId: $order->id,
                            status: (string) $order->fresh()->status,
                            previousStatus: $previousStatus,
                            type: $order->type,
                            tableId: $order->table_id,
                        );
                        break;

                    case 'rejected':
                    case 'cancelled':
                        $order->update([
                            'online_payment_status' => $payment->status,
                            'status' => Order::STATUS_REJECTED,
                            'rejected_at' => now(),
                            'rejection_reason' => 'Pagamento '.($payment->status === 'rejected' ? 'rejeitado' : 'cancelado'),
                        ]);
                        $postCommitEvents[] = new OrderStatusUpdated(
                            orderId: $order->id,
                            status: Order::STATUS_REJECTED,
                            previousStatus: $previousStatus,
                            type: $order->type,
                            tableId: $order->table_id,
                        );
                        break;

                    case 'pending':
                    case 'in_process':
                        if (! $alreadyPaidOrCompleted) {
                            $order->update(['online_payment_status' => $payment->status]);
                        }
                        break;

                    case 'refunded':
                        $order->update(['online_payment_status' => Order::ONLINE_PAYMENT_REFUNDED]);
                        break;
                }

                DB::commit();
            } catch (\Throwable $txEx) {
                DB::rollBack();
                throw $txEx;
            }

            foreach ($postCommitEvents as $evt) {
                try {
                    event($evt);
                } catch (\Throwable $broadcastEx) {
                    Log::warning('Broadcast failed after webhook processing: '.$broadcastEx->getMessage());
                }
            }

            return true;
        } catch (\Throwable $e) {
            Log::error('Error processing webhook: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Retrieve payment information from Mercado Pago API.
     */
    public function fetchPaymentFromGateway(string|int $paymentId): object
    {
        $this->syncAccessToken();
        $client = new PaymentClient;

        return $client->get($paymentId);
    }

    /**
     * Verify that a gateway payment is approved in BRL for at least the expected amount.
     *
     * @return array{approved: bool, status: ?string, amount: ?float, currency: ?string}
     */
    public function verifyApprovedGatewayPayment(string|int $paymentId, float $expectedAmount): array
    {
        try {
            $payment = $this->fetchPaymentFromGateway($paymentId);
            $status = isset($payment->status) ? (string) $payment->status : null;
            $currency = isset($payment->currency_id) ? strtoupper((string) $payment->currency_id) : null;
            $amount = isset($payment->transaction_amount) ? (float) $payment->transaction_amount : null;

            $approved = $status === 'approved'
                && $currency === 'BRL'
                && $amount !== null
                && ($amount + 0.01) >= $expectedAmount;

            return [
                'approved' => $approved,
                'status' => $status,
                'amount' => $amount,
                'currency' => $currency,
            ];
        } catch (\Throwable $e) {
            Log::error("Error verifying gateway payment #{$paymentId}: ".$e->getMessage());

            return [
                'approved' => false,
                'status' => null,
                'amount' => null,
                'currency' => null,
            ];
        }
    }

    /**
     * Mark order as paid online and create payment record.
     */
    public function markOrderAsPaidOnline(Order $order, string|int|null $gatewayPaymentId): void
    {
        $isDineInOrSalon = in_array((string) $order->type, ['dine_in', 'salon'], true);

        if ($isDineInOrSalon && $order->status !== Order::STATUS_AWAITING_PAYMENT) {
            // Floor table checkout partial/full PIX QR payment (settled later by FloorController::payAndClose)
            $order->update([
                'online_payment_status' => Order::ONLINE_PAYMENT_APPROVED,
            ]);

            return;
        }

        $wasAwaitingPayment = $order->status === Order::STATUS_AWAITING_PAYMENT;
        $alreadyApproved = $order->online_payment_status === Order::ONLINE_PAYMENT_APPROVED && $order->paid_at !== null;

        $nextStatus = in_array((string) $order->status, ['preparing', 'ready', 'completed', 'delivered'], true)
            ? $order->status
            : Order::STATUS_PENDING;

        $order->update([
            'status' => $nextStatus,
            'payment_gateway_id' => $order->payment_gateway_id ?: ($gatewayPaymentId !== null ? (string) $gatewayPaymentId : null),
            'online_payment_status' => Order::ONLINE_PAYMENT_APPROVED,
            'paid_at' => $order->paid_at ?? now(),
        ]);

        if (! empty($order->table_id)) {
            \App\Models\Table::where('id', $order->table_id)->update(['status' => 'occupied']);
        }

        // Create local payment record idempotently
        $paymentAlreadyRecorded = ($gatewayPaymentId !== null && Payment::where('gateway_id', (string) $gatewayPaymentId)->exists())
            || Payment::where('order_id', $order->id)->where('amount', $order->total_amount)->exists();

        if (! $paymentAlreadyRecorded) {
            Payment::create([
                'order_id' => $order->id,
                'method' => $order->payment_method_online ?? 'pix_online',
                'amount' => $order->total_amount,
                'gateway_id' => $gatewayPaymentId !== null ? (string) $gatewayPaymentId : null,
                'gateway_status' => 'approved',
                'paid_at' => now(),
            ]);
        }

        if ($wasAwaitingPayment && ! $alreadyApproved) {
            try {
                app(PrintQueueService::class)->enqueueKitchenTicket($order);
            } catch (\Throwable $queueEx) {
                Log::warning('Failed to enqueue kitchen print job after online payment approval: '.$queueEx->getMessage());
            }

            try {
                event(new OrderCreated(
                    orderId: $order->id,
                    status: Order::STATUS_PENDING,
                    type: $order->type,
                    shortCode: $order->short_code ?? '',
                    tableId: $order->table_id,
                ));
            } catch (\Throwable $broadcastEx) {
                Log::warning('Broadcast failed after online payment approval: '.$broadcastEx->getMessage());
            }

            try {
                app(LoyaltyService::class)->creditForOrder($order);
            } catch (\Throwable $loyaltyEx) {
                Log::warning('Loyalty credit failed after online payment: '.$loyaltyEx->getMessage());
            }

            try {
                app(OrderNotificationService::class)->notifyPaymentApproved($order->fresh());
            } catch (\Throwable $notifyEx) {
                Log::warning('WhatsApp payment confirmation failed: '.$notifyEx->getMessage());
            }
        }
    }

    /**
     * Refund a Mercado Pago online payment in full (idempotent, tenant-scoped).
     *
     * @return array{success: bool, refund_id?: string|int|null, already_refunded?: bool, error?: string}
     */
    public function refundPayment(Order $order): array
    {
        if ($order->online_payment_status === Order::ONLINE_PAYMENT_REFUNDED) {
            return ['success' => true, 'already_refunded' => true];
        }

        $gatewayPaymentId = trim((string) ($order->payment_gateway_id ?? ''));
        if ($gatewayPaymentId === '') {
            $gatewayPaymentId = trim((string) (Payment::where('order_id', $order->id)
                ->whereNotNull('gateway_id')
                ->value('gateway_id') ?? ''));
        }

        if ($gatewayPaymentId === '') {
            return ['success' => false, 'error' => 'Pedido não possui ID de pagamento online no Mercado Pago.'];
        }

        $token = trim((string) (StoreSetting::first()?->mercadopago_access_token ?: config('services.mercadopago.access_token', '')));
        if ($token === '') {
            return ['success' => false, 'error' => 'Mercado Pago não está conectado nesta loja.'];
        }

        try {
            $res = Http::timeout(20)
                ->acceptJson()
                ->withToken($token)
                ->withHeaders([
                    'X-Idempotency-Key' => 'refund_'.$order->id.'_'.$gatewayPaymentId,
                ])
                ->post("https://api.mercadopago.com/v1/payments/{$gatewayPaymentId}/refunds", (object) []);

            $bodyLower = mb_strtolower($res->body());
            $alreadyRefunded = $res->status() === 400 && (str_contains($bodyLower, 'already refunded') || str_contains($bodyLower, 'fully refunded'));

            if ($res->successful() || $alreadyRefunded) {
                $order->update(['online_payment_status' => Order::ONLINE_PAYMENT_REFUNDED]);
                Payment::where('order_id', $order->id)
                    ->where('gateway_id', $gatewayPaymentId)
                    ->update(['gateway_status' => 'refunded']);

                $refundId = $res->json('id');
                Log::info("Refund processed for order #{$order->id}, gateway payment #{$gatewayPaymentId}", [
                    'refund_id' => $refundId,
                    'already_refunded' => $alreadyRefunded,
                ]);

                return [
                    'success' => true,
                    'refund_id' => $refundId,
                    'already_refunded' => $alreadyRefunded,
                ];
            }

            $mpMessage = (string) ($res->json('message') ?: 'HTTP '.$res->status());
            Log::error("Mercado Pago refund failed for order #{$order->id}", [
                'status' => $res->status(),
                'body' => mb_substr($res->body(), 0, 500),
            ]);

            return [
                'success' => false,
                'error' => "O Mercado Pago não autorizou o estorno automático ({$mpMessage}). Verifique seu saldo no app do Mercado Pago.",
            ];
        } catch (\Throwable $e) {
            Log::error("Error refunding order #{$order->id}: ".$e->getMessage());

            return ['success' => false, 'error' => 'Falha de conexão ao solicitar estorno no Mercado Pago. Tente novamente.'];
        }
    }

    /**
     * Check payment status directly from gateway.
     */
    public function checkPaymentStatus(Order $order): ?string
    {
        if (! $order->payment_gateway_id) {
            return null;
        }

        $this->syncAccessToken();

        try {
            $client = new PaymentClient;
            $payment = $client->get($order->payment_gateway_id);

            return $payment->status;
        } catch (\Exception $e) {
            Log::error("Error checking payment status for order #{$order->id}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Resolves the platform-level Mercado Pago Access Token exclusively for SaaS subscription billing.
     * Never falls back to an individual restaurant tenant's StoreSetting token.
     */
    public function resolveSaasPlatformAccessToken(): string
    {
        return trim((string) config('services.mercadopago.access_token', ''));
    }

    /**
     * Check SaaS subscription invoice payment status strictly using the platform's master Mercado Pago token.
     */
    public function checkSaasInvoicePaymentStatus(string|int $gatewayPaymentId): ?string
    {
        $token = $this->resolveSaasPlatformAccessToken();
        if ($token === '') {
            return null;
        }

        MercadoPagoConfig::setAccessToken($token);

        try {
            $client = new PaymentClient;
            $payment = $client->get((int) $gatewayPaymentId);

            return $payment->status ?? null;
        } catch (\Throwable $e) {
            Log::error("Error checking SaaS invoice payment status #{$gatewayPaymentId}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Create a Mercado Pago PIX payment for a monthly SaaS subscription invoice.
     *
     * @return array<string, mixed>
     */
    public function createSaasInvoicePixPayment(SaasInvoice $invoice, string $payerEmail, string $restaurantName = 'Cliente Pedido Feito'): array
    {
        $token = $this->resolveSaasPlatformAccessToken();
        if ($token === '') {
            return [
                'success' => false,
                'error' => 'Gateway PIX Mercado Pago da plataforma (MERCADOPAGO_ACCESS_TOKEN no .env) ainda não configurado para cobrança SaaS.',
            ];
        }

        MercadoPagoConfig::setAccessToken($token);

        try {
            $client = new PaymentClient;
            $requestBody = [
                'transaction_amount' => round((float) $invoice->amount, 2),
                'description' => "Mensalidade Pedido Feito ({$invoice->reference_month}) - {$restaurantName}",
                'payment_method_id' => 'pix',
                'payer' => [
                    'email' => $payerEmail,
                    'first_name' => $restaurantName,
                    'last_name' => 'PedidoFeito',
                ],
                'external_reference' => "saas_invoice_{$invoice->id}",
            ];

            $options = new RequestOptions;
            $options->setCustomHeaders([
                'X-Idempotency-Key: saas_inv_'.$invoice->id.'_'.time(),
            ]);

            $payment = $client->create($requestBody, $options);
            $pixData = $payment->point_of_interaction?->transaction_data ?? null;

            $invoice->update([
                'gateway_payment_id' => (string) $payment->id,
                'pix_qr_code' => $pixData?->qr_code ?? null,
                'pix_qr_code_base64' => $pixData?->qr_code_base64 ?? null,
            ]);

            return [
                'success' => true,
                'data' => [
                    'gateway_payment_id' => (string) $payment->id,
                    'status' => $payment->status,
                    'qr_code' => $pixData?->qr_code ?? null,
                    'qr_code_base64' => $pixData?->qr_code_base64 ?? null,
                ],
            ];
        } catch (\Throwable $e) {
            Log::error("Error creating SaaS PIX invoice #{$invoice->id}: ".$e->getMessage());

            return [
                'success' => false,
                'error' => 'Não foi possível gerar o QR Code PIX no Mercado Pago no momento.',
            ];
        }
    }
}

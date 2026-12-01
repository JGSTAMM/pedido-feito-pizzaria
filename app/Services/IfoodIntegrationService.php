<?php

namespace App\Services;

use App\Events\OrderCreated;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class IfoodIntegrationService
{
    /**
     * Resolves iFood Merchant API v1.0 credentials from StoreSetting or config/services.php.
     *
     * @return array{base_url: string, client_id: string, client_secret: string, merchant_id: string, auto_accept: bool}
     */
    public function resolveCredentials(?StoreSetting $settings = null): array
    {
        $settings ??= StoreSetting::current();

        return [
            'base_url' => rtrim((string) config('services.ifood.base_url', 'https://merchant-api.ifood.com.br'), '/'),
            'client_id' => trim((string) ($settings->ifood_client_id ?: config('services.ifood.client_id', ''))),
            'client_secret' => trim((string) ($settings->ifood_client_secret ?: config('services.ifood.client_secret', ''))),
            'merchant_id' => trim((string) ($settings->ifood_merchant_id ?: config('services.ifood.merchant_id', ''))),
            'auto_accept' => (bool) ($settings->ifood_auto_accept ?? false),
        ];
    }

    public function isConfigured(?StoreSetting $settings = null): bool
    {
        $creds = $this->resolveCredentials($settings);

        return $creds['client_id'] !== '' && $creds['client_secret'] !== '' && $creds['merchant_id'] !== '';
    }

    /**
     * Obtains or refreshes an OAuth 2.0 Bearer token from iFood Authentication API v1.0.
     */
    public function getAccessToken(?StoreSetting $settings = null, bool $forceRefresh = false): ?string
    {
        $creds = $this->resolveCredentials($settings);
        if ($creds['client_id'] === '' || $creds['client_secret'] === '') {
            return null;
        }

        $cacheKey = app(TenantContext::class)->cacheKey('ifood_oauth_token:'.md5($creds['client_id'].':'.$creds['merchant_id']));
        if (! $forceRefresh && Cache::has($cacheKey)) {
            $cached = (string) Cache::get($cacheKey);
            if ($cached !== '') {
                return $cached;
            }
        }

        try {
            $res = Http::asForm()
                ->acceptJson()
                ->timeout(12)
                ->post("{$creds['base_url']}/authentication/v1.0/oauth/token", [
                    'grantType' => 'client_credentials',
                    'clientId' => $creds['client_id'],
                    'clientSecret' => $creds['client_secret'],
                ]);

            if ($res->successful() && $res->json('accessToken')) {
                $token = (string) $res->json('accessToken');
                $ttl = max(60, ((int) ($res->json('expiresIn') ?? 3600)) - 120);
                Cache::put($cacheKey, $token, now()->addSeconds($ttl));

                return $token;
            }

            Log::warning('iFood OAuth token failed: HTTP '.$res->status().' '.$res->body());
        } catch (\Throwable $e) {
            Log::warning('iFood OAuth exception: '.$e->getMessage());
        }

        return null;
    }

    /**
     * Verifies live connection to iFood Merchant API v1.0 (OAuth + Merchant Status).
     *
     * @return array<string, mixed>
     */
    public function verifyConnection(?StoreSetting $settings = null): array
    {
        $creds = $this->resolveCredentials($settings);
        if (! $this->isConfigured($settings)) {
            return [
                'connected' => false,
                'merchant_id' => $creds['merchant_id'],
                'message' => 'Informe Client ID, Client Secret e Merchant ID do iFood para ativar o polling OAuth2.',
            ];
        }

        $token = $this->getAccessToken($settings, true);
        if ($token === null) {
            return [
                'connected' => false,
                'merchant_id' => $creds['merchant_id'],
                'message' => 'Falha ao autenticar no OAuth2 do iFood. Verifique Client ID e Client Secret.',
            ];
        }

        try {
            $res = Http::withToken($token)
                ->acceptJson()
                ->timeout(12)
                ->get("{$creds['base_url']}/merchant/v1.0/merchants/{$creds['merchant_id']}/status");

            if ($res->successful()) {
                $state = (string) ($res->json('0.state') ?? $res->json('state') ?? 'OK');

                return [
                    'connected' => true,
                    'merchant_id' => $creds['merchant_id'],
                    'state' => $state,
                    'message' => "iFood Merchant API v1.0 conectada ao vivo! (Merchant: {$creds['merchant_id']} • Status: {$state})",
                ];
            }

            return [
                'connected' => false,
                'merchant_id' => $creds['merchant_id'],
                'message' => 'OAuth iFood válido, porém status do Merchant retornou HTTP '.$res->status(),
            ];
        } catch (\Throwable $e) {
            return [
                'connected' => false,
                'merchant_id' => $creds['merchant_id'],
                'message' => 'Erro ao consultar status no iFood: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Polls iFood /order/v1.0/events:polling, imports PLACED orders, updates statuses,
     * and acknowledges all processed events via /order/v1.0/events/acknowledgment.
     *
     * @return array{success: bool, events_processed: int, orders_imported: int, orders_updated: int, error?: string}
     */
    public function pollAndProcessEvents(?StoreSetting $settings = null): array
    {
        $settings ??= StoreSetting::current();
        if (! $this->isConfigured($settings)) {
            return [
                'success' => false,
                'events_processed' => 0,
                'orders_imported' => 0,
                'orders_updated' => 0,
                'error' => 'iFood OAuth credentials not configured.',
            ];
        }

        $creds = $this->resolveCredentials($settings);
        $token = $this->getAccessToken($settings);
        if ($token === null) {
            return [
                'success' => false,
                'events_processed' => 0,
                'orders_imported' => 0,
                'orders_updated' => 0,
                'error' => 'Unable to acquire iFood OAuth access token.',
            ];
        }

        try {
            $pollRes = Http::withToken($token)
                ->acceptJson()
                ->withHeaders(['x-polling-merchants' => $creds['merchant_id']])
                ->timeout(15)
                ->get("{$creds['base_url']}/order/v1.0/events:polling");

            if ($pollRes->status() === 204) {
                return [
                    'success' => true,
                    'events_processed' => 0,
                    'orders_imported' => 0,
                    'orders_updated' => 0,
                ];
            }

            if (! $pollRes->successful()) {
                return [
                    'success' => false,
                    'events_processed' => 0,
                    'orders_imported' => 0,
                    'orders_updated' => 0,
                    'error' => 'iFood polling returned HTTP '.$pollRes->status(),
                ];
            }

            $events = (array) $pollRes->json();
            $ackPayload = [];
            $imported = 0;
            $updated = 0;

            foreach ($events as $evt) {
                if (! is_array($evt)) {
                    continue;
                }

                $eventId = trim((string) ($evt['id'] ?? ''));
                $orderId = trim((string) ($evt['orderId'] ?? ''));
                $code = strtoupper(trim((string) ($evt['code'] ?? $evt['fullCode'] ?? '')));

                if ($eventId !== '') {
                    $ackPayload[] = ['id' => $eventId];
                }

                if ($orderId === '') {
                    continue;
                }

                if (in_array($code, ['PLC', 'PLACED'], true)) {
                    $order = $this->importOrderFromIfood($orderId, $token, $creds, $settings);
                    if ($order) {
                        $imported++;
                        if ($creds['auto_accept']) {
                            $order->update([
                                'status' => Order::STATUS_ACCEPTED,
                                'accepted_at' => now(),
                            ]);
                            $this->syncOrderStatus($order, Order::STATUS_ACCEPTED, null, $settings);
                        }
                    }
                } elseif (in_array($code, ['CFM', 'CONFIRMED'], true)) {
                    $updated += Order::where('external_order_id', $orderId)->update([
                        'status' => Order::STATUS_ACCEPTED,
                        'accepted_at' => now(),
                    ]);
                } elseif (in_array($code, ['RTP', 'READY_TO_PICKUP'], true)) {
                    $updated += Order::where('external_order_id', $orderId)->update([
                        'status' => Order::STATUS_READY,
                    ]);
                } elseif (in_array($code, ['DSP', 'DISPATCHED'], true)) {
                    $updated += Order::where('external_order_id', $orderId)->update([
                        'status' => Order::STATUS_DISPATCHED,
                        'dispatched_at' => now(),
                    ]);
                } elseif (in_array($code, ['CON', 'CONCLUDED'], true)) {
                    $updated += Order::where('external_order_id', $orderId)->update([
                        'status' => Order::STATUS_COMPLETED,
                    ]);
                } elseif (in_array($code, ['CAN', 'CANCELLED'], true)) {
                    $updated += Order::where('external_order_id', $orderId)->update([
                        'status' => Order::STATUS_CANCELLED,
                        'rejected_at' => now(),
                    ]);
                }
            }

            if ($ackPayload !== []) {
                Http::withToken($token)
                    ->acceptJson()
                    ->timeout(12)
                    ->post("{$creds['base_url']}/order/v1.0/events/acknowledgment", $ackPayload);
            }

            return [
                'success' => true,
                'events_processed' => count($ackPayload),
                'orders_imported' => $imported,
                'orders_updated' => $updated,
            ];
        } catch (\Throwable $e) {
            Log::warning('iFood pollAndProcessEvents exception: '.$e->getMessage());

            return [
                'success' => false,
                'events_processed' => 0,
                'orders_imported' => 0,
                'orders_updated' => 0,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Fetches full order details from iFood /order/v1.0/orders/{orderId} and creates/updates the local Order.
     */
    public function importOrderFromIfood(string $externalOrderId, ?string $token = null, ?array $creds = null, ?StoreSetting $settings = null): ?Order
    {
        $settings ??= StoreSetting::current();
        $creds ??= $this->resolveCredentials($settings);
        $token ??= $this->getAccessToken($settings);

        if (! $token) {
            return null;
        }

        $existing = Order::where('external_order_id', $externalOrderId)->first();
        if ($existing) {
            return $existing;
        }

        $detailRes = Http::withToken($token)
            ->acceptJson()
            ->timeout(15)
            ->get("{$creds['base_url']}/order/v1.0/orders/{$externalOrderId}");

        if (! $detailRes->successful()) {
            Log::warning("iFood order detail fetch failed for {$externalOrderId}: HTTP ".$detailRes->status());

            return null;
        }

        $payload = (array) $detailRes->json();
        $displayId = (string) ($payload['displayId'] ?? substr(preg_replace('/[^A-Za-z0-9]/', '', $externalOrderId), -4));
        $shortCode = 'IF'.strtoupper(substr($displayId ?: '001', -3));

        $customerName = (string) ($payload['customer']['name'] ?? 'Cliente iFood');
        $customerPhone = preg_replace('/\D+/', '', (string) ($payload['customer']['phone']['number'] ?? '')) ?: null;

        $orderType = strtoupper((string) ($payload['orderType'] ?? 'DELIVERY')) === 'TAKEOUT' ? 'pickup' : 'delivery';
        $addr = (array) ($payload['delivery']['deliveryAddress'] ?? []);
        $formattedAddress = trim(implode(', ', array_filter([
            $addr['streetName'] ?? null,
            $addr['streetNumber'] ?? null,
            $addr['neighborhood'] ?? null,
            $addr['city'] ?? null,
        ]))) ?: 'Entrega via iFood';

        $itemsPayload = (array) ($payload['items'] ?? []);
        $itemsSum = 0.0;
        foreach ($itemsPayload as $it) {
            $unit = (float) ($it['unitPrice'] ?? $it['price'] ?? 0);
            $qty = max(1, (int) ($it['quantity'] ?? 1));
            $itemsSum += ($unit * $qty);
        }

        $deliveryFee = (float) ($payload['total']['deliveryFee'] ?? 0);
        $totalAmount = (float) ($payload['total']['orderAmount'] ?? ($itemsSum + $deliveryFee));
        if ($totalAmount <= 0) {
            $totalAmount = max(0.01, $itemsSum + $deliveryFee);
        }

        $prepaid = (bool) ($payload['payments']['prepaid'] ?? true);

        $order = DB::transaction(function () use (
            $externalOrderId,
            $shortCode,
            $orderType,
            $customerName,
            $customerPhone,
            $formattedAddress,
            $addr,
            $deliveryFee,
            $totalAmount,
            $prepaid,
            $itemsPayload,
            $payload
        ): Order {
            if ($customerPhone) {
                Customer::firstOrCreate(
                    ['phone' => $customerPhone],
                    ['name' => $customerName, 'last_order_at' => now()]
                );
            }

            $uniqueCode = Order::where('short_code', $shortCode)->exists()
                ? 'IF'.strtoupper(substr(md5($externalOrderId), 0, 3))
                : $shortCode;

            $order = Order::create([
                'short_code' => $uniqueCode,
                'type' => $orderType,
                'status' => Order::STATUS_PENDING,
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'delivery_address' => $formattedAddress,
                'delivery_complement' => $addr['complement'] ?? null,
                'delivery_fee' => $deliveryFee,
                'total_amount' => $totalAmount,
                'paid_at' => $prepaid ? now() : null,
                'online_payment_status' => $prepaid ? Order::ONLINE_PAYMENT_APPROVED : Order::ONLINE_PAYMENT_PENDING,
                'payment_method_online' => 'ifood',
                'source_channel' => 'ifood',
                'external_order_id' => $externalOrderId,
                'external_metadata' => $payload,
            ]);

            foreach ($itemsPayload as $it) {
                $name = (string) ($it['name'] ?? 'Item iFood');
                $qty = max(1, (int) ($it['quantity'] ?? 1));
                $unit = (float) ($it['unitPrice'] ?? $it['price'] ?? 0);
                $matchedProduct = Product::where('name', 'like', '%'.$name.'%')->first();

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $matchedProduct?->id,
                    'type' => 'product',
                    'description' => $name,
                    'quantity' => $qty,
                    'unit_price' => $unit,
                    'subtotal' => round($unit * $qty, 2),
                    'notes' => $it['observations'] ?? null,
                ]);
            }

            return $order;
        });

        try {
            event(new OrderCreated(
                orderId: $order->id,
                status: $order->status,
                type: (string) $order->type,
                shortCode: (string) $order->short_code,
                tableId: null,
            ));
        } catch (\Throwable $e) {
            Log::warning('iFood OrderCreated broadcast failed: '.$e->getMessage());
        }

        return $order;
    }

    /**
     * Pushes order status transitions (confirm, startPreparation, readyToPickup, dispatch, requestCancellation)
     * back to the official iFood Merchant API v1.0 when an iFood order is updated in Kanban or KDS.
     *
     * @return array{synced: bool, action?: string, status_code?: int, reason?: string}
     */
    public function syncOrderStatus(Order $order, string $newStatus, ?string $reason = null, ?StoreSetting $settings = null): array
    {
        if ($order->source_channel !== 'ifood' || empty($order->external_order_id)) {
            return ['synced' => false, 'reason' => 'not_ifood_order'];
        }

        $settings ??= StoreSetting::current();
        if (! $this->isConfigured($settings)) {
            return ['synced' => false, 'reason' => 'ifood_not_configured'];
        }

        $actionMap = [
            Order::STATUS_ACCEPTED => 'confirm',
            Order::STATUS_PREPARING => 'startPreparation',
            Order::STATUS_READY => 'readyToPickup',
            Order::STATUS_DISPATCHED => 'dispatch',
            Order::STATUS_REJECTED => 'requestCancellation',
            Order::STATUS_CANCELLED => 'requestCancellation',
        ];

        $action = $actionMap[$newStatus] ?? null;
        if ($action === null) {
            return ['synced' => false, 'reason' => 'unmapped_status'];
        }

        $token = $this->getAccessToken($settings);
        if ($token === null) {
            return ['synced' => false, 'reason' => 'oauth_failed'];
        }

        $creds = $this->resolveCredentials($settings);
        $url = "{$creds['base_url']}/order/v1.0/orders/{$order->external_order_id}/{$action}";
        $body = $action === 'requestCancellation'
            ? [
                'reason' => $reason ?: 'Cancelado pelo restaurante no painel Pedido Feito',
                'cancellationCode' => '501',
            ]
            : [];

        try {
            $res = Http::withToken($token)
                ->acceptJson()
                ->timeout(12)
                ->post($url, $body);

            return [
                'synced' => $res->successful(),
                'action' => $action,
                'status_code' => $res->status(),
            ];
        } catch (\Throwable $e) {
            Log::warning("iFood syncOrderStatus ({$action}) failed for #{$order->external_order_id}: ".$e->getMessage());

            return [
                'synced' => false,
                'action' => $action,
                'reason' => $e->getMessage(),
            ];
        }
    }
}

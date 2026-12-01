<?php

namespace App\Http\Controllers\Api;

use App\Events\OrderCreated;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MarketplaceWebhookController extends Controller
{
    /**
     * Receives real external marketplace orders (iFood / 99Food / Keeta)
     * with optional HMAC-SHA256 verification and idempotency deduplication.
     */
    public function receive(Request $request, ?string $tenantSlug = null): JsonResponse
    {
        $tenantContext = app(TenantContext::class);
        $resolvedTenantId = $tenantSlug
            ? $tenantContext->resolveBySlug($tenantSlug)?->id
            : $tenantContext->id();

        if ($resolvedTenantId === null) {
            $merchantId = trim((string) ($request->input('merchantId') ?? $request->input('merchant_id') ?? ''));
            if ($merchantId !== '') {
                $resolvedTenantId = StoreSetting::withoutGlobalScopes()
                    ->where('ifood_merchant_id', $merchantId)
                    ->value('saas_tenant_id');
            }
        }

        if ($resolvedTenantId === null) {
            $resolvedTenantId = StoreSetting::withoutGlobalScopes()
                ->orderBy('created_at')
                ->value('saas_tenant_id');
        }

        return $tenantContext->runForTenant($resolvedTenantId, fn (): JsonResponse => $this->handleWebhookPayload($request));
    }

    private function handleWebhookPayload(Request $request): JsonResponse
    {
        $settings = StoreSetting::current();
        $secret = trim((string) ($settings->ifood_webhook_secret ?: config('services.ifood.webhook_secret', '')));

        if ($secret !== '') {
            $signature = (string) ($request->header('X-iFood-Signature') ?: $request->header('X-Marketplace-Signature', ''));
            $expected = hash_hmac('sha256', $request->getContent(), $secret);
            $provided = str_starts_with($signature, 'sha256=') ? substr($signature, 7) : $signature;

            if ($provided === '' || ! hash_equals($expected, $provided)) {
                return response()->json(['success' => false, 'error' => 'Invalid marketplace signature'], 401);
            }
        }

        $provider = strtolower(trim((string) $request->input('provider', 'ifood')));
        if (! in_array($provider, ['ifood', '99food', 'keeta', 'rappi'], true)) {
            $provider = 'ifood';
        }

        $externalId = trim((string) ($request->input('external_order_id') ?? $request->input('orderId') ?? $request->input('id') ?? ''));
        if ($externalId === '') {
            $externalId = 'MKT-'.Str::upper(Str::random(8));
        }

        $dedupKey = app(TenantContext::class)->cacheKey("marketplace_order:{$provider}:{$externalId}");
        if (! Cache::add($dedupKey, true, now()->addDays(7))) {
            return response()->json([
                'success' => true,
                'deduplicated' => true,
                'external_order_id' => $externalId,
            ]);
        }

        $validated = $request->validate([
            'customer_name' => ['nullable', 'string', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
            'delivery_address' => ['nullable', 'string', 'max:500'],
            'type' => ['nullable', 'in:delivery,pickup'],
            'total_amount' => ['nullable', 'numeric', 'min:0'],
            'is_paid_online' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.name' => ['required', 'string', 'max:200'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:300'],
        ]);

        $itemsTotal = 0.0;
        foreach ($validated['items'] as $item) {
            $itemsTotal += ((float) $item['unit_price']) * ((int) $item['quantity']);
        }
        $totalAmount = isset($validated['total_amount']) ? max(0.01, (float) $validated['total_amount']) : max(0.01, $itemsTotal);
        $isPaidOnline = (bool) ($validated['is_paid_online'] ?? true);

        $order = DB::transaction(function () use ($validated, $provider, $externalId, $totalAmount, $isPaidOnline): Order {
            $displayCode = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $externalId) ?: 'MKT', -5));
            $order = Order::create([
                'short_code' => $displayCode,
                'type' => $validated['type'] ?? 'delivery',
                'status' => Order::STATUS_PENDING,
                'customer_name' => $validated['customer_name'] ?? 'Cliente '.strtoupper($provider),
                'customer_phone' => preg_replace('/\D+/', '', (string) ($validated['customer_phone'] ?? '')) ?: null,
                'delivery_address' => $validated['delivery_address'] ?? 'Endereço via '.strtoupper($provider),
                'total_amount' => $totalAmount,
                'paid_at' => $isPaidOnline ? now() : null,
                'online_payment_status' => $isPaidOnline ? Order::ONLINE_PAYMENT_APPROVED : null,
                'payment_method_online' => $isPaidOnline ? $provider : null,
                'notes' => '['.strtoupper($provider)."] Pedido externo #{$externalId}",
                'source_channel' => $provider,
                'external_order_id' => $externalId,
                'external_metadata' => $validated,
            ]);

            foreach ($validated['items'] as $item) {
                $qty = (int) $item['quantity'];
                $unit = (float) $item['unit_price'];
                $matchedProduct = Product::where('name', 'like', '%'.$item['name'].'%')->first();
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $matchedProduct?->id,
                    'type' => 'product',
                    'description' => $item['name'],
                    'quantity' => $qty,
                    'unit_price' => $unit,
                    'subtotal' => $unit * $qty,
                    'notes' => $item['notes'] ?? null,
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
            Log::warning('MarketplaceWebhook broadcast failed: '.$e->getMessage());
        }

        return response()->json([
            'success' => true,
            'provider' => $provider,
            'external_order_id' => $externalId,
            'order_id' => $order->id,
            'short_code' => $order->short_code,
        ], 201);
    }
}

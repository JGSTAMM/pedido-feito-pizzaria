<?php

namespace App\Http\Controllers;

use App\Models\AdCampaign;
use App\Models\Order;
use App\Models\PartnerRestaurant;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\Table;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class CustomerMenuController extends Controller
{
    public function storeBySlug(Request $request, string $storeSlug): Response|RedirectResponse
    {
        if ($this->isInternalHqSlug($storeSlug)) {
            return redirect('/');
        }

        if (! $this->storeSlugExists($storeSlug)) {
            abort(404);
        }

        return $this->index($request);
    }

    public function tableQrBySlug(Request $request, string $storeSlug, string $tableId): RedirectResponse
    {
        if ($this->isInternalHqSlug($storeSlug)) {
            return redirect('/');
        }

        if (! $this->storeSlugExists($storeSlug)) {
            abort(404);
        }

        $table = Table::find($tableId);
        if (! $table) {
            abort(404);
        }

        $request->session()->put('qr_table_session', [
            'table_id' => $table->id,
            'table_name' => $table->name,
            'store_slug' => $storeSlug,
            'tenant_id' => $table->saas_tenant_id,
            'expires_at' => now()->addHours(3)->timestamp,
        ]);

        return redirect("/{$storeSlug}")
            ->withCookie(cookie('menu_locale_selected', '1', 60 * 24 * 365));
    }

    public function exitTableQrBySlug(Request $request, string $storeSlug): RedirectResponse
    {
        $request->session()->forget('qr_table_session');

        return redirect("/{$storeSlug}");
    }

    private function storeSlugExists(string $storeSlug): bool
    {
        $normalized = str_replace('-', '', strtolower(trim($storeSlug)));

        $flagshipAliases = [
            'sresralucchese',
            'sresralucchesepizzaria',
            'srsralucchese',
            'srsralucchesepizzaria',
        ];

        $matched = in_array($normalized, $flagshipAliases, true);

        if (! $matched && Schema::hasTable('saas_tenants')) {
            $matched = SaasTenant::where('slug', $storeSlug)
                ->orWhereRaw("REPLACE(LOWER(slug), '-', '') = ?", [$normalized])
                ->exists();
        }

        if (! $matched && Schema::hasTable('partner_restaurants')) {
            $matched = PartnerRestaurant::where('is_active', true)
                ->where(function ($q) use ($storeSlug, $normalized) {
                    $q->where('slug', $storeSlug)
                        ->orWhereRaw("REPLACE(LOWER(slug), '-', '') = ?", [$normalized]);
                })
                ->exists();
        }

        return $matched;
    }

    public function checkoutBySlug(Request $request, string $storeSlug): Response|RedirectResponse
    {
        if ($this->isInternalHqSlug($storeSlug)) {
            return redirect('/');
        }

        return $this->checkout($request);
    }

    public function ordersBySlug(Request $request, string $storeSlug): Response|RedirectResponse
    {
        if ($this->isInternalHqSlug($storeSlug)) {
            return redirect('/');
        }

        return $this->orders($request);
    }

    public function cartBySlug(string $storeSlug): Response|RedirectResponse
    {
        if ($this->isInternalHqSlug($storeSlug)) {
            return redirect('/');
        }

        return $this->cart();
    }

    public function storeProfileBySlug(string $storeSlug): Response|RedirectResponse
    {
        if ($this->isInternalHqSlug($storeSlug)) {
            return redirect('/');
        }

        return $this->storeProfile();
    }

    public function statusBySlug(Request $request, string $storeSlug, Order $order): Response|RedirectResponse
    {
        if ($this->isInternalHqSlug($storeSlug)) {
            return redirect('/');
        }

        return $this->status($request, $order);
    }

    private function isInternalHqSlug(string $storeSlug): bool
    {
        $slug = strtolower(trim($storeSlug));
        if ($slug === 'pedido-feito-hq') {
            return true;
        }

        return Schema::hasTable('saas_tenants')
            && SaasTenant::where('slug', $slug)->where('is_internal_hq', true)->exists();
    }

    public function index(Request $request): Response
    {
        $utmCampaign = trim((string) $request->query('utm_campaign', ''));
        if ($utmCampaign !== '' && ! $request->session()->has("utm_clicked_{$utmCampaign}")) {
            $adCamp = AdCampaign::where('utm_campaign', $utmCampaign)->first();
            if ($adCamp) {
                $adCamp->increment('clicks_count');
                $request->session()->put("utm_clicked_{$utmCampaign}", true);
            }
        }
        $hasLocaleSelection = $request->has('lang')
            || $request->has('locale')
            || $request->cookie('menu_locale_selected') === '1'
            || ($request->hasSession() && $request->session()->has('qr_table_session'));

        if (! $hasLocaleSelection) {
            return Inertia::render('CustomerMenu/WelcomeLanguage', [
                'availableLocales' => [
                    ['code' => 'pt-BR'],
                    ['code' => 'es-ES'],
                    ['code' => 'en-US'],
                ],
                'menuUrl' => $request->is('/') ? '/' : '/'.ltrim($request->path(), '/'),
            ]);
        }

        $ownedIds = (array) $request->session()->get('owned_order_ids', []);
        $lastOrder = null;

        if (! empty($ownedIds)) {
            $order = Order::with(['items.product', 'items.flavors', 'items.pizzaSize'])
                ->whereIn('id', $ownedIds)
                ->orderByDesc('created_at')
                ->first();

            if ($order) {
                $lastOrder = [
                    'id' => $order->id,
                    'order_code' => $order->short_code ?? $order->id,
                    'status' => $order->status,
                    'total' => (float) $order->total_amount,
                    'items' => $order->items->map(fn ($item) => [
                        'id' => $item->id,
                        'name' => $this->resolveItemName($item),
                        'quantity' => $item->quantity ?? 1,
                        'price' => (float) $item->unit_price,
                    ])->all(),
                    'created_at_formatted' => $order->created_at?->format('d/m/Y \à\s H:i'),
                ];
            }
        }

        return Inertia::render('CustomerMenu/Index', [
            'catalogEndpoint' => '/api/digital-menu',
            'lastOrder' => $lastOrder,
        ]);
    }

    public function checkout(Request $request): Response
    {
        $storeSetting = StoreSetting::first();

        return Inertia::render('CustomerMenu/Checkout', [
            'checkoutEndpoint' => '/api/online-orders',
            'prefilledTableCode' => $request->query('table') ?: $request->query('mesa'),
            'mercadoPagoPublicKey' => $storeSetting?->mercadopago_public_key ?: config('services.mercadopago.public_key'),
        ]);
    }

    public function orders(Request $request): Response
    {
        $ownedIds = (array) $request->session()->get('owned_order_ids', []);
        $orders = [];

        if (! empty($ownedIds)) {
            $orders = Order::with(['table', 'items.product', 'items.flavors', 'items.pizzaSize'])
                ->whereIn('id', $ownedIds)
                ->orderByDesc('created_at')
                ->limit(30)
                ->get()
                ->map(fn (Order $order) => $this->formatOrderForCustomer($order))
                ->all();
        }

        return Inertia::render('CustomerMenu/Orders', [
            'orders' => $orders,
        ]);
    }

    private function formatOrderForCustomer(Order $order): array
    {
        return [
            'id' => $order->id,
            'short_code' => $order->short_code ?? strtoupper(substr($order->id, 0, 5)),
            'status' => $order->status,
            'type' => $order->type,
            'table_id' => $order->table_id,
            'table_name' => $order->table?->name,
            'source_channel' => $order->source_channel,
            'customer_name' => $order->customer_name,
            'customer_phone' => $order->customer_phone,
            'delivery_address' => $order->delivery_address,
            'delivery_complement' => $order->delivery_complement,
            'notes' => $order->notes,
            'payment_method_online' => $order->payment_method_online,
            'online_payment_status' => $order->online_payment_status,
            'total_amount' => (float) $order->total_amount,
            'delivery_fee' => (float) $order->delivery_fee,
            'items' => $order->items->map(fn ($item) => [
                'id' => $item->id,
                'name' => $this->resolveItemName($item),
                'quantity' => $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'subtotal' => (float) $item->subtotal,
                'notes' => $item->notes,
                'description' => $item->description,
                'type' => $item->type,
            ])->all(),
            'items_count' => $order->items->sum('quantity'),
            'created_at_formatted' => $order->created_at?->format('d/m/Y \à\s H:i'),
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }

    private function resolveItemName($item): string
    {
        if ($item->type === 'pizza_custom' || $item->type === 'pizza') {
            $size = $item->pizzaSize?->name ?? '';
            $flavors = $item->flavors->pluck('name')->join(', ');

            return trim("{$size} — {$flavors}", ' — ') ?: 'Pizza';
        }

        return $item->product?->name ?? 'Item';
    }

    public function cart(): Response
    {
        return Inertia::render('CustomerMenu/CartPage', [
            'catalogEndpoint' => '/api/digital-menu',
        ]);
    }

    public function storeProfile(): Response
    {
        return Inertia::render('CustomerMenu/StoreProfile');
    }

    public function resetLocale(): RedirectResponse
    {
        return redirect('/')
            ->withCookie(Cookie::forget('menu_locale_selected'))
            ->withCookie(Cookie::forget('app_locale'));
    }

    public function status(Request $request, Order $order): Response
    {
        $ownedIds = (array) $request->session()->get('owned_order_ids', []);
        $currentOrderId = $request->session()->get('current_order_id');
        $user = $request->user();
        $isStaff = $user && in_array(strtolower(trim((string) $user->role)), ['admin', 'cashier', 'caixa', 'waiter', 'garcom'], true);

        abort_unless(
            $isStaff || $currentOrderId === $order->id || in_array($order->id, $ownedIds, true),
            403,
            __('digital_menu.errors.unauthorized_order_access')
        );

        // Instant reconciliation when returning from Mercado Pago Checkout Pro (Apple Pay / Google Pay / Wallet)
        $returnedPaymentId = trim((string) ($request->query('payment_id') ?: $request->query('collection_id') ?: ''));
        if ($order->status === Order::STATUS_AWAITING_PAYMENT && $returnedPaymentId !== '' && ctype_digit($returnedPaymentId)) {
            try {
                app(\App\Services\PaymentGatewayService::class)->handleWebhook([
                    'type' => 'payment',
                    'data' => ['id' => $returnedPaymentId],
                ]);
                $order->refresh();
            } catch (\Throwable) {
                // Polling fallback continues cleanly if Mercado Pago API is momentarily slow
            }
        }

        $order->load(['table', 'items.product', 'items.flavors', 'items.pizzaSize']);
        $storeSetting = StoreSetting::first();
        $rawStoreWhatsapp = trim((string) ($storeSetting?->whatsapp_phone_number ?: $storeSetting?->phone ?: config('services.whatsapp.support_number', '')));
        $cleanStoreWhatsapp = app(\App\Services\WhatsAppDispatchService::class)->normalizePhone($rawStoreWhatsapp);
        $trackingUrl = app(\App\Services\OrderNotificationService::class)->buildTrackingUrl($order);

        return Inertia::render('CustomerMenu/PaymentStatus', [
            'orderId' => $order->id,
            'orderDetail' => $this->formatOrderForCustomer($order),
            'statusEndpoint' => "/api/orders/{$order->id}/payment-status",
            'whatsappSupportNumber' => $cleanStoreWhatsapp ?: config('services.whatsapp.support_number'),
            'storeName' => $storeSetting?->store_name ?: 'Pedido Feito',
            'trackingUrl' => $trackingUrl,
        ]);
    }
}

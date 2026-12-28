<?php

namespace App\Services;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Courier;
use App\Models\Order;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

class OrderNotificationService
{
    public function __construct(
        private readonly WhatsAppDispatchService $dispatchService,
    ) {}

    /**
     * Generates a 24-hour signed tracking & payment URL pinned to canonical config('app.url')
     * so webhook requests from subdomains never leak legacy hostnames.
     */
    public function buildTrackingUrl(Order $order): string
    {
        $slug = app(TenantContext::class)->tenant()?->slug;
        if (! $slug && ! empty($order->saas_tenant_id)) {
            $slug = SaasTenant::where('id', $order->saas_tenant_id)->value('slug');
        }
        $slug = $slug ?: 'sresralucchese';

        $canonicalRoot = rtrim((string) config('app.url', 'https://www.pedidofeito.tech'), '/');
        if ($canonicalRoot !== '' && ! app()->runningUnitTests()) {
            URL::forceRootUrl($canonicalRoot);
        }

        try {
            return URL::temporarySignedRoute('public.order.pay', now()->addHours(24), [
                'storeSlug' => $slug,
                'order' => $order->id,
            ]);
        } finally {
            if ($canonicalRoot !== '' && ! app()->runningUnitTests()) {
                URL::forceRootUrl(null);
            }
        }
    }

    /**
     * Determines whether an order is eligible for automatic customer WhatsApp updates.
     * - Digital Menu & Omnichannel AI orders: always eligible when customer_phone is present.
     * - POS manual orders: ONLY eligible when the cashier explicitly opted in ("Avisar no WhatsApp"),
     *   preventing misrouted messages from homonym autocomplete (e.g. two customers named "Jorge").
     * - Dine-in / Table QR orders: never eligible.
     */
    public function isEligibleForCustomerWhatsApp(Order $order): bool
    {
        if (empty($order->customer_phone)) {
            return false;
        }
        if (in_array((string) $order->type, ['salon', 'dine_in'], true)) {
            return false;
        }

        $source = strtolower(trim((string) ($order->source_channel ?? '')));
        if (in_array($source, ['salon', 'table_qr'], true)) {
            return false;
        }

        if ($source === 'pos') {
            return str_contains(mb_strtolower((string) ($order->notes ?? '')), 'avisar no whatsapp');
        }

        return true;
    }

    public static function formatStatusLabel(string $status, string $type = 'delivery'): string
    {
        return match ($status) {
            Order::STATUS_AWAITING_PAYMENT => 'Aguardando pagamento',
            Order::STATUS_PENDING => 'Recebido na fila da cozinha',
            Order::STATUS_ACCEPTED => 'Confirmado pela cozinha',
            Order::STATUS_PREPARING => 'Em preparo no forno',
            Order::STATUS_READY => $type === 'pickup' ? 'Pronto para retirada no balcão' : 'Pronto — aguardando entregador',
            Order::STATUS_DISPATCHED => $type === 'pickup' ? 'Pronto para retirada no balcão' : 'Saiu para entrega',
            Order::STATUS_DELIVERED, Order::STATUS_COMPLETED => $type === 'pickup' ? 'Retirado / Finalizado' : 'Entregue',
            Order::STATUS_CANCELLED => 'Cancelado',
            Order::STATUS_REJECTED => 'Recusado',
            default => ucfirst($status),
        };
    }

    /**
     * Notifies the customer when a pay-on-delivery / cash online order is received and sent to the kitchen.
     */
    public function notifyOrderReceived(Order $order): void
    {
        $settings = StoreSetting::current();
        if (! ($settings->whatsapp_order_updates_enabled ?? true) || ! $this->isEligibleForCustomerWhatsApp($order)) {
            return;
        }
        if (! Cache::add("order_wa_notify:{$order->id}:received", true, now()->addHours(12))) {
            return;
        }

        $order->loadMissing(['items.product', 'items.flavors', 'items.pizzaSize']);
        $storeName = $settings->store_name ?: 'Pedido Feito';
        $shortCode = $order->short_code ?: strtoupper(substr((string) $order->id, 0, 5));
        $totalFormatted = number_format((float) $order->total_amount, 2, ',', '.');
        $trackingUrl = $this->buildTrackingUrl($order);
        $itemsSummary = $this->formatOrderItemsBulletList($order);
        $modality = $order->type === 'pickup' ? 'Retirada no balcão' : 'Entrega';

        $firstName = $this->firstName($order->customer_name);
        $nameComma = $firstName !== '' ? ", {$firstName}" : '';
        $message = "✅ *Pedido #{$shortCode} recebido{$nameComma}!*\n"
            ."Já foi pra cozinha da *{$storeName}* ({$modality} · *R$ {$totalFormatted}*):\n"
            .($itemsSummary !== '' ? "{$itemsSummary}\n\n" : "\n")
            ."📲 Acompanhe ao vivo:\n{$trackingUrl}\n\n"
            .'Te aviso aqui assim que ficar pronto! 🍕';

        $this->sendAndLogCustomerUpdate(
            order: $order,
            settings: $settings,
            message: $message,
            idempotencyKey: "order_{$order->id}_received",
            intentTag: 'order_received_update',
            trackingUrl: $trackingUrl
        );
    }

    public function notifyPaymentApproved(Order $order): void
    {
        $settings = StoreSetting::current();
        if (! ($settings->whatsapp_order_updates_enabled ?? true) || ! $this->isEligibleForCustomerWhatsApp($order)) {
            return;
        }
        if (! Cache::add("order_wa_notify:{$order->id}:paid_online", true, now()->addHours(12))) {
            return;
        }

        $order->loadMissing(['items.product', 'items.flavors', 'items.pizzaSize']);
        $storeName = $settings->store_name ?: 'Pedido Feito';
        $shortCode = $order->short_code ?: strtoupper(substr((string) $order->id, 0, 5));
        $totalFormatted = number_format((float) $order->total_amount, 2, ',', '.');
        $trackingUrl = $this->buildTrackingUrl($order);
        $itemsSummary = $this->formatOrderItemsBulletList($order);

        $firstName = $this->firstName($order->customer_name);
        $nameComma = $firstName !== '' ? ", {$firstName}" : '';
        $preorderLine = $order->scheduled_for !== null
            ? "\n🗓️ *Pré-reserva:* {$order->scheduled_for->format('d/m')} às *{$order->scheduled_for->format('H:i')}*"
            : '';
        $message = "✅ *Pagamento confirmado{$nameComma}!*\n"
            ."Seu pedido *#{$shortCode}* (*R$ {$totalFormatted}*) já entrou na cozinha da *{$storeName}* 🍕{$preorderLine}\n"
            .($itemsSummary !== '' ? "{$itemsSummary}\n\n" : "\n")
            ."📲 Acompanhe ao vivo:\n{$trackingUrl}\n\n"
            .($order->scheduled_for !== null ? 'Vamos deixar tudo agendado pro horário combinado!' : 'Te aviso aqui assim que ficar pronto!');

        $this->sendAndLogCustomerUpdate(
            order: $order,
            settings: $settings,
            message: $message,
            idempotencyKey: "order_{$order->id}_paid_online",
            intentTag: 'order_paid_update',
            trackingUrl: $trackingUrl
        );
    }

    public function notifyOrderCancelledAndRefunded(Order $order, string $reason, bool $refundedOnline): void
    {
        $settings = StoreSetting::current();
        if (! ($settings->whatsapp_order_updates_enabled ?? true) || ! $this->isEligibleForCustomerWhatsApp($order)) {
            return;
        }

        $storeName = $settings->store_name ?: 'Pedido Feito';
        $shortCode = $order->short_code ?: strtoupper(substr((string) $order->id, 0, 5));
        $totalFormatted = number_format((float) $order->total_amount, 2, ',', '.');
        $cleanReason = trim($reason) !== '' ? trim($reason) : 'Imprevisto operacional na cozinha';

        if ($refundedOnline) {
            $message = "😔 Olá {$order->customer_name}, infelizmente precisamos cancelar o seu pedido *#{$shortCode}* na *{$storeName}*.\n\n"
                ."• Motivo: *{$cleanReason}*\n"
                ."• Reembolso: *R$ {$totalFormatted} estornado automaticamente no Mercado Pago* (PIX volta na hora / Cartão estorna na fatura).\n\n"
                .'Pedimos desculpas pelo transtorno! Esperamos te atender muito em breve. 🍕';
        } else {
            $message = "😔 Olá {$order->customer_name}, infelizmente precisamos cancelar o seu pedido *#{$shortCode}* na *{$storeName}*.\n\n"
                ."• Motivo: *{$cleanReason}*\n\n"
                .'Como o pagamento não foi cobrado online, nenhum valor foi debitado. Pedimos desculpas pelo transtorno!';
        }

        $this->sendAndLogCustomerUpdate(
            order: $order,
            settings: $settings,
            message: $message,
            idempotencyKey: "order_{$order->id}_cancelled_refund",
            intentTag: 'order_cancelled_update',
            trackingUrl: null
        );
    }

    /**
     * Sends automatic WhatsApp updates on order status transitions:
     * - Customer receives ONLY the single "ready" alert (pickup ready at counter OR delivery ready awaiting courier),
     *   avoiding message spam while the live tracking URL stays updated in real time.
     * - Courier still receives full dispatch instructions when status becomes "dispatched".
     *
     * @return array<string, mixed>|null Courier WhatsApp dispatch result when dispatched to a courier.
     */
    public function notifyStatusChange(Order $order, string $newStatus, ?Courier $courier = null): ?array
    {
        $settings = StoreSetting::current();
        $storeName = $settings?->store_name ?: 'Pedido Feito';
        $shortCode = $order->short_code ?: strtoupper(substr((string) $order->id, 0, 5));

        if (($settings?->whatsapp_order_updates_enabled ?? true) && $this->isEligibleForCustomerWhatsApp($order)) {
            $customerMsg = null;
            $trackingUrl = null;

            if ($newStatus === Order::STATUS_READY) {
                $trackingUrl = $this->buildTrackingUrl($order);
                $firstName = $this->firstName($order->customer_name);
                $nameSpace = $firstName !== '' ? " {$firstName}" : '';
                $customerMsg = $order->type === 'pickup'
                    ? "✅ Oi{$nameSpace}! Seu pedido *#{$shortCode}* já está *pronto para retirada no balcão* 🍕\n\n📲 Detalhes:\n{$trackingUrl}"
                    : "🍕 Oi{$nameSpace}! Seu pedido *#{$shortCode}* ficou *pronto* e já está aguardando o motoboy pra sair até você 🛵\n\n📲 Acompanhe:\n{$trackingUrl}";
            }

            if ($customerMsg !== null && Cache::add("order_wa_notify:{$order->id}:ready", true, now()->addHours(12))) {
                $this->sendAndLogCustomerUpdate(
                    order: $order,
                    settings: $settings,
                    message: $customerMsg,
                    idempotencyKey: "order_{$order->id}_ready",
                    intentTag: 'order_status_ready',
                    trackingUrl: $trackingUrl
                );
            }
        }

        if ($newStatus === 'dispatched' && $courier && ! empty($courier->phone)) {
            $order->loadMissing('neighborhood');
            $address = trim((string) ($order->delivery_address ?? 'Retirada / Balcão'));
            if (! empty($order->delivery_complement)) {
                $address .= " ({$order->delivery_complement})";
            }
            $neighborhoodName = trim((string) ($order->neighborhood?->name ?? $order->custom_neighborhood ?? ''));

            if ($order->paid_at !== null || $order->online_payment_status === 'approved') {
                $paymentStatus = '✅ JÁ PAGO ONLINE';
            } else {
                $notesLower = mb_strtolower((string) ($order->notes ?? ''));
                $totalFormatted = number_format((float) $order->total_amount, 2, ',', '.');
                if (str_contains($notesLower, 'maquininha') || str_contains($notesLower, 'cartão na entrega') || str_contains($notesLower, 'cartao na entrega')) {
                    $paymentStatus = "💳 LEVAR MAQUININHA — COBRAR R$ {$totalFormatted}";
                } else {
                    $paymentStatus = "💵 COBRAR NA ENTREGA: R$ {$totalFormatted}";
                    if ((float) ($order->change_amount ?? 0) > 0) {
                        $paymentStatus .= ' (Troco: R$ '.number_format((float) $order->change_amount, 2, ',', '.').')';
                    } elseif (preg_match('/troco\s+para\s+r\$\s*[\d\.,]+/iu', (string) ($order->notes ?? ''), $m)) {
                        $paymentStatus .= " ({$m[0]})";
                    }
                }
            }

            $mapsQuery = trim($address.($neighborhoodName !== '' ? ", {$neighborhoodName}" : ''));
            $mapsUrl = 'https://www.google.com/maps/search/?api=1&query='.urlencode($mapsQuery);
            $routeInfoLine = '';
            try {
                $gmaps = app(GoogleMapsService::class);
                if ($gmaps->isConfigured($settings)) {
                    $quote = $gmaps->calculateDeliveryQuote($mapsQuery, null, $settings);
                    if (! empty($quote['distance_text']) && ! empty($quote['duration_text'])) {
                        $routeInfoLine = "🛣️ Distância: {$quote['distance_text']} (~{$quote['duration_text']})\n";
                    }
                }
            } catch (\Throwable) {
                // Best-effort route distance enrichment
            }

            $courierMsg = "🛵 *Nova Entrega #{$shortCode} — PODE VIR BUSCAR!*\n\n"
                ."• Cliente: *{$order->customer_name}*\n"
                ."• Endereço: *{$address}*\n"
                .($neighborhoodName !== '' ? "• Bairro: *{$neighborhoodName}*\n" : '')
                .$routeInfoLine
                ."• {$paymentStatus}\n\n"
                ."📍 Rota GPS: {$mapsUrl}\n"
                ."🏪 *{$storeName}* — Pedido pronto, pode vir buscar!";

            try {
                return $this->dispatchService->sendMessage(
                    (string) $courier->phone,
                    $courierMsg,
                    $settings,
                    "courier_{$order->id}_{$courier->id}_".time()
                );
            } catch (\Throwable $e) {
                Log::warning("OrderNotificationService courier notify failed for #{$order->id}: ".$e->getMessage());
            }
        }

        return null;
    }

    public function formatOrderItemsBulletList(Order $order): string
    {
        $order->loadMissing(['items.product', 'items.flavors', 'items.pizzaSize']);

        return $order->items->map(function ($item): string {
            $qty = max(1, (int) ($item->quantity ?? 1));
            $isPizza = in_array($item->type, ['pizza', 'pizza_custom'], true) || $item->pizzaSize !== null;
            if ($isPizza) {
                $size = $item->pizzaSize?->name ?: '';
                $uniqueFlavors = $item->flavors->pluck('name')->filter()->unique()->values()->implode(' / ');
                $label = trim("Pizza {$size}".($uniqueFlavors !== '' ? " ({$uniqueFlavors})" : ''));
            } else {
                $label = trim((string) ($item->description ?: ($item->product?->name ?: 'Item')));
            }

            $rawNotes = trim((string) ($item->notes ?? ''));
            $dedupedNotes = '';
            if ($rawNotes !== '') {
                $noteSegments = array_values(array_unique(array_filter(
                    array_map('trim', explode('|', $rawNotes)),
                    fn (string $part) => $part !== ''
                )));
                $dedupedNotes = implode(' | ', $noteSegments);
            }
            $noteTxt = $dedupedNotes !== '' ? " _({$dedupedNotes})_" : '';

            return "• {$qty}x *{$label}*{$noteTxt}";
        })->implode("\n");
    }

    /**
     * Dispatches a customer WhatsApp update, resolves/links the tenant's AiConversation (handling @lid),
     * and logs the outbound message in ai_messages so Maya keeps full awareness of what she sent.
     */
    private function sendAndLogCustomerUpdate(
        Order $order,
        ?StoreSetting $settings,
        string $message,
        string $idempotencyKey,
        string $intentTag,
        ?string $trackingUrl
    ): void {
        try {
            $conversation = $this->findExistingConversationForOrder($order);
            $explicitJid = ($conversation && ! empty($conversation->external_recipient_id) && str_contains((string) $conversation->external_recipient_id, '@'))
                ? (string) $conversation->external_recipient_id
                : null;

            $delivery = $this->dispatchService->sendMessage(
                (string) $order->customer_phone,
                $message,
                $settings,
                $idempotencyKey,
                $explicitJid
            );

            $resolvedLid = trim((string) ($delivery['lid'] ?? ''));
            $resolvedJid = trim((string) ($delivery['jid'] ?? ''));
            $effectiveJid = ($resolvedLid !== '' && str_contains($resolvedLid, '@'))
                ? $resolvedLid
                : (($resolvedJid !== '' && str_contains($resolvedJid, '@')) ? $resolvedJid : null);

            // Deduplicate by resolved @lid before creating a new conversation (avoids splitting inbound @lid chats)
            if (! $conversation && $effectiveJid !== null) {
                $conversation = AiConversation::where('channel', 'whatsapp')
                    ->where('external_recipient_id', $effectiveJid)
                    ->latest('last_message_at')
                    ->first();
            }

            if (! $conversation) {
                $normalizedPhone = $this->dispatchService->normalizePhone((string) $order->customer_phone);
                if ($normalizedPhone !== '') {
                    $conversation = AiConversation::create([
                        'channel' => 'whatsapp',
                        'customer_id' => $order->customer_id,
                        'customer_name' => $order->customer_name ?: 'Cliente WhatsApp',
                        'customer_phone' => $normalizedPhone,
                        'external_recipient_id' => $effectiveJid,
                        'status' => 'order_closed',
                        'ai_enabled' => true,
                        'last_order_id' => $order->id,
                        'last_message_at' => now(),
                    ]);
                }
            }

            if ($conversation) {
                $normalizedPhone = $this->dispatchService->normalizePhone((string) $order->customer_phone);
                $updates = [
                    'last_order_id' => $order->id,
                    'last_message_at' => now(),
                ];
                if (! empty($order->customer_id) && empty($conversation->customer_id)) {
                    $updates['customer_id'] = $order->customer_id;
                }
                if ($effectiveJid !== null && ($resolvedLid !== '' || empty($conversation->external_recipient_id))) {
                    $updates['external_recipient_id'] = $effectiveJid;
                }
                $existingDigits = preg_replace('/\D+/', '', (string) $conversation->customer_phone);
                if ($normalizedPhone !== '' && strlen($normalizedPhone) <= 13 && (strlen($existingDigits) >= 14 || $existingDigits === '')) {
                    $updates['customer_phone'] = $normalizedPhone;
                }

                // Clear any stale WhatsApp draft cart when an online/digital-menu order is confirmed/received
                if (in_array($intentTag, ['order_paid_update', 'order_received_update'], true)) {
                    $oldCart = is_array($conversation->draft_cart) ? $conversation->draft_cart : [];
                    $updates['draft_cart'] = [
                        'items' => [],
                        'subtotal' => 0.0,
                        'delivery_fee' => 0.0,
                        'discount' => 0.0,
                        'coupon_code' => null,
                        'total' => 0.0,
                        'awaiting' => null,
                        'pending_pizza' => null,
                        'pending_pizzas' => [],
                        'pending_flavor_choice' => null,
                        'pending_product_choice' => null,
                        'delivery_type_chosen' => false,
                        'payment_method_chosen' => false,
                        'neighborhood_id' => null,
                        'change_for' => null,
                        'cart_reset_at' => now()->toIso8601String(),
                        'menu_link_sent_at' => $oldCart['menu_link_sent_at'] ?? null,
                        'closed_notice_sent_at' => $oldCart['closed_notice_sent_at'] ?? null,
                    ];
                    if ($conversation->status !== 'human_takeover') {
                        $updates['status'] = 'order_closed';
                    }
                }

                $conversation->update($updates);

                AiMessage::create([
                    'ai_conversation_id' => $conversation->id,
                    'sender' => 'bot',
                    'agent_id' => 'bia',
                    'content' => $message,
                    'metadata' => array_filter([
                        'intent' => $intentTag,
                        'order_id' => $order->id,
                        'order_short_code' => $order->short_code,
                        'tracking_url' => $trackingUrl,
                        'delivered_via' => $delivery['delivered_via'] ?? null,
                    ], fn ($v) => $v !== null),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning("OrderNotificationService customer notify ({$intentTag}) failed for #{$order->id}: ".$e->getMessage());
        }
    }

    private function findExistingConversationForOrder(Order $order): ?AiConversation
    {
        $normalizedPhone = $this->dispatchService->normalizePhone((string) $order->customer_phone);
        if ($normalizedPhone === '') {
            return null;
        }

        $localPhone = preg_replace('/^55/', '', $normalizedPhone) ?: $normalizedPhone;
        $phoneVariants = array_values(array_unique(array_filter([
            $normalizedPhone,
            $localPhone,
            strlen($normalizedPhone) === 13 && str_starts_with($normalizedPhone, '55')
                ? substr($normalizedPhone, 0, 4).substr($normalizedPhone, 5)
                : null,
            strlen($normalizedPhone) === 12 && str_starts_with($normalizedPhone, '55')
                ? substr($normalizedPhone, 0, 4).'9'.substr($normalizedPhone, 4)
                : null,
        ])));

        return AiConversation::where('channel', 'whatsapp')
            ->where(function ($q) use ($order, $phoneVariants) {
                $q->where('last_order_id', $order->id)
                    ->orWhereIn('customer_phone', $phoneVariants);
                if (! empty($order->customer_id)) {
                    $q->orWhere('customer_id', $order->customer_id);
                }
            })
            ->latest('last_message_at')
            ->first();
    }

    private function firstName(?string $name): string
    {
        $trimmed = trim((string) $name);
        if ($trimmed === '' || preg_match('/[\x{1F300}-\x{1FAFF}\d]/u', $trimmed)) {
            return '';
        }
        $parts = preg_split('/[\s\-]+/u', $trimmed) ?: [];
        $first = trim((string) ($parts[0] ?? ''));

        return mb_strlen($first, 'UTF-8') >= 2 ? $first : '';
    }
}

<?php

namespace App\Services;

use App\Application\Printing\PrintQueueService;
use App\Events\OrderCreated;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\CashRegister;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Neighborhood;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PizzaFlavor;
use App\Models\PizzaSize;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\TrialLead;
use App\Support\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class OmnichannelAiService
{
    public function __construct(
        private readonly ?WhatsAppCatalogContextBuilder $catalogBuilder = null,
        private readonly ?PizzaPriceService $pizzaPriceService = null,
        private readonly ?PaymentGatewayService $paymentGatewayService = null,
        private readonly ?PrintQueueService $printQueueService = null,
    ) {}

    private function catalog(): WhatsAppCatalogContextBuilder
    {
        return $this->catalogBuilder ?? app(WhatsAppCatalogContextBuilder::class);
    }

    private function pizzaPricing(): PizzaPriceService
    {
        return $this->pizzaPriceService ?? app(PizzaPriceService::class);
    }

    private function paymentGateway(): PaymentGatewayService
    {
        return $this->paymentGatewayService ?? app(PaymentGatewayService::class);
    }

    private function printQueue(): PrintQueueService
    {
        return $this->printQueueService ?? app(PrintQueueService::class);
    }

    /**
     * Processes an incoming customer message, updates the conversation draft_cart
     * against the real tenant catalog, and generates an intelligent guided reply
     * or closes the order with payment links.
     *
     * @param  array<string, mixed>  $clientMetadata
     * @return array<string, mixed>
     */
    public function processIncomingMessage(AiConversation $conversation, string $messageText, array $clientMetadata = []): array
    {
        $clientMessage = AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'sender' => 'client',
            'content' => $messageText,
            'metadata' => $clientMetadata !== [] ? $clientMetadata : null,
        ]);

        if (app(TenantContext::class)->isHq()) {
            return $this->processIncomingSaasHqMessage($conversation, $messageText, $clientMessage);
        }

        // Auto-resume AI if a timed human_takeover window (30 min from phone reply) has expired
        $this->maybeResumeExpiredHumanTakeover($conversation);

        // Grant marketing opt-in whenever customer initiates/replies on WhatsApp & respect allow_ai_reply toggle
        app(SmartDispatchRulesService::class)->grantWhatsappOptIn($conversation->customer_phone);

        if ($conversation->customer_phone) {
            $normPhone = preg_replace('/\D+/', '', (string) $conversation->customer_phone);
            $matchedCustomer = $conversation->customer ?? Customer::where('phone', $normPhone)
                ->orWhere('phone', preg_replace('/^55/', '', $normPhone))
                ->first();
            if ($matchedCustomer && ! ($matchedCustomer->allow_ai_reply ?? true)) {
                $conversation->update(['last_message_at' => now()]);

                return [
                    'client_message' => $clientMessage,
                    'bot_message' => null,
                    'outbound_messages' => [],
                    'conversation' => $conversation->fresh(['messages']),
                    'order_created' => null,
                ];
            }
        }

        // Check if message is answering a recent satisfaction survey (1-5)
        $reviewHandled = app(OrderReviewService::class)->tryConsumeIncomingReviewReply($conversation, $messageText);
        if ($reviewHandled !== null && ($reviewHandled['handled'] ?? false)) {
            $conversation->update(['last_message_at' => now()]);
            $outbound = ! empty($reviewHandled['reply']) ? [$reviewHandled['reply']] : [];

            return [
                'client_message' => $clientMessage,
                'bot_message' => null,
                'outbound_messages' => $outbound,
                'conversation' => $conversation->fresh(['messages']),
                'order_created' => null,
                'review_handled' => $reviewHandled['review'],
            ];
        }

        $catalog = $this->catalog()->load();

        // Check explicit request to talk to a human attendant
        if ($this->wantsHumanAttendant($messageText)) {
            $conversation->update([
                'status' => 'human_takeover',
                'ai_enabled' => false,
                'last_message_at' => now(),
            ]);

            $storeName = $catalog['settings']?->store_name ?: 'nossa equipe';
            $handoffReply = "Claro! Já chamei um atendente da *{$storeName}* pra falar com você por aqui. Só um minutinho 🙌";

            $botMessage = AiMessage::create([
                'ai_conversation_id' => $conversation->id,
                'sender' => 'bot',
                'agent_id' => $conversation->channel === 'google_business' ? 'kleber' : 'bia',
                'content' => $handoffReply,
                'metadata' => ['intent' => 'human_handoff'],
            ]);

            return [
                'client_message' => $clientMessage,
                'bot_message' => $botMessage,
                'outbound_messages' => [$handoffReply],
                'conversation' => $conversation->fresh(['messages']),
                'order_created' => null,
            ];
        }

        $aiGloballyEnabled = (bool) ($catalog['settings']?->whatsapp_ai_enabled ?? true);

        // Check online-order confirmation, live tracking inquiry, or post-order complaint BEFORE mutating draft_cart
        if ($aiGloballyEnabled && $conversation->ai_enabled && $conversation->status !== 'human_takeover') {
            $orderHandled = $this->tryHandleExistingOrderOrComplaint($conversation, $messageText, $catalog, $clientMessage);
            if ($orderHandled !== null) {
                return $orderHandled;
            }
        }

        // Parse entities from the message against the real catalog (always keeps draft_cart updated)
        $parseResult = $this->parseMessageAndUpdateCart($conversation, $messageText, $catalog);

        // If human takeover is active OR AI is disabled globally/for this conversation, don't auto-reply
        if (! $aiGloballyEnabled || ! $conversation->ai_enabled || $conversation->status === 'human_takeover') {
            $conversation->update(['last_message_at' => now()]);

            return [
                'client_message' => $clientMessage,
                'bot_message' => null,
                'outbound_messages' => [],
                'conversation' => $conversation->fresh(['messages']),
                'order_created' => null,
            ];
        }

        $orderCreated = null;
        $outboundMessages = [];
        $paymentMeta = [];

        $availability = $catalog['availability'];
        $storeExplicitlyClosed = ! ($availability['is_store_open'] ?? true)
            || ! ($availability['is_within_opening_hours'] ?? true);
        $allowPreorder = (bool) ($availability['allow_preorder_when_closed'] ?? false);

        if ($storeExplicitlyClosed && ! $allowPreorder) {
            $replyText = $this->buildClosedStoreWarmReply($conversation, $messageText, $parseResult, $catalog);
            $outboundMessages = [$replyText];
            $intentTag = 'store_closed';
        } elseif ($parseResult['intent'] === 'already_confirmed_recent') {
            $replyText = $this->generateAiReply($conversation, $messageText, $parseResult, $catalog);
            $outboundMessages = [$replyText];
            $intentTag = $parseResult['intent'];
        } elseif ($parseResult['intent'] === 'confirm_order' && empty($conversation->draft_cart['items'])) {
            $replyText = $storeExplicitlyClosed && $allowPreorder
                ? $this->buildClosedPreorderWelcomeReply($conversation, $catalog)
                : "Ainda não tenho nenhum item anotado por aqui 😅\nMe diga o *tamanho e os sabores* que eu já monto pra você!";
            $outboundMessages = [$replyText];
            $intentTag = $parseResult['intent'];
        } elseif ($parseResult['intent'] === 'confirm_order' && ! empty($conversation->draft_cart['items'])) {
            $prunedUnavailable = $this->pruneUnavailablePizzaItemsFromCart($conversation);
            if ($prunedUnavailable !== []) {
                $replyText = $this->formatUnavailableFlavorsReply(
                    unavailableNames: $prunedUnavailable,
                    catalog: $catalog,
                    removedBeforeConfirm: true,
                    hasRemainingCartItems: ! empty($conversation->draft_cart['items'])
                );
                $outboundMessages = [$replyText];
            } elseif ($this->hasMissingOrderFields($conversation, $catalog)) {
                $replyText = $this->buildGuidedPromptForNextStep($conversation, $catalog, false);
                $outboundMessages = [$replyText];
            } else {
                $conversion = $this->convertConversationToOrderWithPayment($conversation, [], $catalog);
                $orderCreated = $conversion['order'];
                $outboundMessages = $conversion['messages'];
                $paymentMeta = $conversion['payment_meta'];
                $replyText = implode("\n\n", $outboundMessages);
            }
            $intentTag = $parseResult['intent'];
        } elseif ($storeExplicitlyClosed && $allowPreorder && empty($conversation->draft_cart['items']) && empty($conversation->draft_cart['pending_pizzas']) && empty($conversation->draft_cart['pending_flavor_choice']) && empty($conversation->draft_cart['pending_product_choice']) && $parseResult['intent'] === 'general') {
            $replyText = $this->buildClosedPreorderWelcomeReply($conversation, $messageText, $catalog);
            $outboundMessages = [$replyText];
            $intentTag = 'store_closed_preorder_invite';
        } else {
            $replyText = $this->generateAiReply($conversation, $messageText, $parseResult, $catalog);
            $outboundMessages = [$replyText];
            $intentTag = $parseResult['intent'];
        }

        $agentId = $conversation->channel === 'google_business' ? 'kleber' : 'bia';

        $botMessage = AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'sender' => 'bot',
            'agent_id' => $agentId,
            'content' => $replyText,
            'metadata' => array_filter([
                'intent' => $intentTag,
                'matched_items' => $parseResult['matched_items'],
                'order_id' => $orderCreated?->id,
                'payment_url' => $paymentMeta['payment_url'] ?? null,
                'pix_generated' => ! empty($paymentMeta['pix_qr_code']),
            ], fn ($v) => $v !== null),
        ]);

        $conversation->update(['last_message_at' => now()]);

        if ($intentTag === 'cancel_active_order_handoff') {
            $this->markHumanTakeoverFromPhone($conversation, 30);
        }

        return [
            'client_message' => $clientMessage,
            'bot_message' => $botMessage,
            'outbound_messages' => $outboundMessages,
            'conversation' => $conversation->fresh(['messages']),
            'order_created' => $orderCreated,
        ];
    }

    /**
     * Pauses AI on a conversation for a temporary window (e.g. when staff replies from WhatsApp phone).
     */
    public function markHumanTakeoverFromPhone(AiConversation $conversation, int $pauseMinutes = 30): void
    {
        $cart = is_array($conversation->draft_cart) ? $conversation->draft_cart : [];
        $cart['human_takeover_until'] = now()->addMinutes(max(5, $pauseMinutes))->toIso8601String();

        $conversation->update([
            'status' => 'human_takeover',
            'ai_enabled' => false,
            'draft_cart' => $cart,
            'last_message_at' => now(),
        ]);
    }

    private function maybeResumeExpiredHumanTakeover(AiConversation $conversation): void
    {
        if ($conversation->status !== 'human_takeover') {
            return;
        }

        $untilRaw = $conversation->draft_cart['human_takeover_until'] ?? null;
        if (! is_string($untilRaw) || trim($untilRaw) === '') {
            return;
        }

        try {
            if (now()->greaterThan(\Carbon\Carbon::parse($untilRaw))) {
                $cart = is_array($conversation->draft_cart) ? $conversation->draft_cart : [];
                unset($cart['human_takeover_until']);
                $conversation->update([
                    'status' => 'bot_attending',
                    'ai_enabled' => true,
                    'draft_cart' => $cart,
                ]);
            }
        } catch (\Throwable) {
            // Keep current status if timestamp is malformed
        }
    }

    private function wantsHumanAttendant(string $text): bool
    {
        $norm = WhatsAppCatalogContextBuilder::normalize($text);

        return (bool) preg_match('/\b(falar com atendente|quero atendente|atendente humano|falar com humano|falar com pessoa|falar com alguem|chamar atendente|suporte humano)\b/', $norm);
    }

    /**
     * Handles online-order confirmation messages from the Digital Menu ("Acabei de fazer o pedido #ABC12..."),
     * live order status inquiries ("já está pronto?", "cadê meu pedido?"), and post-order complaints
     * ("não chegou", "faltou refrigerante" -> immediate lookup + human takeover).
     *
     * @param  array<string, mixed>  $catalog
     * @return array<string, mixed>|null
     */
    private function tryHandleExistingOrderOrComplaint(
        AiConversation $conversation,
        string $messageText,
        array $catalog,
        AiMessage $clientMessage
    ): ?array {
        $norm = WhatsAppCatalogContextBuilder::normalize($messageText);
        $explicitCode = $this->extractOrderShortCodeFromText($messageText);
        $hasOrderCode = $explicitCode !== null;

        $hasActiveDraftCart = ! empty($conversation->draft_cart['items'])
            || ! empty($conversation->draft_cart['pending_pizzas'])
            || ! empty($conversation->draft_cart['pending_flavor_choice'])
            || ! empty($conversation->draft_cart['pending_product_choice']);

        $isStrongComplaint = (bool) preg_match(
            '/\b(nao chegou|ainda nao chegou|nao veio|veio errado|pedido errado|pizza fria|muito atrasado|atrasou demais|diz que foi entregue|marcou entregue|marcou como entregue|esqueceram|reclamacao|problema com meu pedido|problema no pedido|veio faltando)\b/',
            $norm
        );

        // "Faltou uma broto de milho" while actively building a draft cart means the customer
        // forgot to add an extra item — NOT a post-delivery complaint.
        $isMissingItemComplaint = ! $hasActiveDraftCart && (bool) preg_match('/\bfaltou\b/', $norm);

        $isComplaint = $isStrongComplaint || $isMissingItemComplaint;

        $isOrderConfirmationOrStatus = $hasOrderCode || (bool) preg_match(
            '/\b(acabei de fazer um pedido|acabei de fazer o pedido|fiz um pedido|fiz o pedido|pedido pelo site|pedido online|ja esta pronto|ja ficou pronto|esta pronto|cade meu pedido|onde esta meu pedido|status do meu pedido|acompanhar meu pedido|acompanhar pedido|ja saiu|saiu para entrega|meu pedido ja saiu|que horas chega meu pedido|confirmar meu pedido online)\b/',
            $norm
        );

        if (! $isComplaint && ! $isOrderConfirmationOrStatus) {
            return null;
        }

        $order = $this->resolveCustomerRecentOrder($conversation, $messageText);
        $storeName = $catalog['settings']?->store_name ?: 'nossa equipe';
        $agentId = $conversation->channel === 'google_business' ? 'kleber' : 'bia';
        $notificationService = app(OrderNotificationService::class);

        if ($order) {
            $order->loadMissing(['items.product', 'items.flavors', 'items.pizzaSize']);

            // Link conversation <-> order and upgrade LID-only phone to customer's real phone number
            $syncData = [
                'last_order_id' => $order->id,
                'last_message_at' => now(),
            ];
            if (! empty($order->customer_id) && empty($conversation->customer_id)) {
                $syncData['customer_id'] = $order->customer_id;
            }
            $existingDigits = preg_replace('/\D+/', '', (string) $conversation->customer_phone);
            $orderPhoneDigits = app(WhatsAppDispatchService::class)->normalizePhone((string) $order->customer_phone);
            if ($orderPhoneDigits !== '' && strlen($orderPhoneDigits) <= 13 && (strlen($existingDigits) >= 14 || $existingDigits === '')) {
                $syncData['customer_phone'] = $orderPhoneDigits;
            }
            $conversation->update($syncData);
        }

        if ($isComplaint) {
            // Escalate immediately to human attendant while referencing real order data
            $this->markHumanTakeoverFromPhone($conversation, 45);

            if ($order) {
                $shortCode = $order->short_code ?: strtoupper(substr((string) $order->id, 0, 5));
                $statusLabel = OrderNotificationService::formatStatusLabel((string) $order->status, (string) $order->type);
                $trackingUrl = $notificationService->buildTrackingUrl($order);
                $replyText = "Sinto muito pelo transtorno, {$order->customer_name}! 😔\n\n"
                    ."Localizei seu pedido *#{$shortCode}* (status atual: *{$statusLabel}*).\n"
                    ."Já acionei *agora mesmo* um atendente humano da *{$storeName}* para verificar e resolver isso para você com prioridade!\n\n"
                    ."📲 Detalhes do pedido:\n{$trackingUrl}";
            } else {
                $replyText = "Sinto muito pelo transtorno! 😔\n\n"
                    ."Já acionei *agora mesmo* um atendente humano da *{$storeName}* para resolver isso com prioridade.\n"
                    .'Se puder, envie o *código do pedido* (ex.: #ABC12) ou o *nome usado no pedido* para agilizar!';
            }

            $botMessage = AiMessage::create([
                'ai_conversation_id' => $conversation->id,
                'sender' => 'bot',
                'agent_id' => $agentId,
                'content' => $replyText,
                'metadata' => array_filter([
                    'intent' => 'order_complaint_handoff',
                    'order_id' => $order?->id,
                ], fn ($v) => $v !== null),
            ]);

            return [
                'client_message' => $clientMessage,
                'bot_message' => $botMessage,
                'outbound_messages' => [$replyText],
                'conversation' => $conversation->fresh(['messages']),
                'order_created' => null,
            ];
        }

        if (! $order) {
            $replyText = "Recebi sua mensagem! 😊 Para eu localizar seu pedido online rapidinho e te mandar o acompanhamento ao vivo, me informe o *código do pedido* (ex.: *#ABC12*) ou o *telefone/nome completo* usado no site!";

            $botMessage = AiMessage::create([
                'ai_conversation_id' => $conversation->id,
                'sender' => 'bot',
                'agent_id' => $agentId,
                'content' => $replyText,
                'metadata' => ['intent' => 'order_lookup_ask_code'],
            ]);
            $conversation->update(['last_message_at' => now()]);

            return [
                'client_message' => $clientMessage,
                'bot_message' => $botMessage,
                'outbound_messages' => [$replyText],
                'conversation' => $conversation->fresh(['messages']),
                'order_created' => null,
            ];
        }

        $shortCode = $order->short_code ?: strtoupper(substr((string) $order->id, 0, 5));
        $statusLabel = OrderNotificationService::formatStatusLabel((string) $order->status, (string) $order->type);
        $totalFormatted = number_format((float) $order->total_amount, 2, ',', '.');
        $itemsSummary = $notificationService->formatOrderItemsBulletList($order);
        $trackingUrl = $notificationService->buildTrackingUrl($order);
        $firstName = $this->firstName($order->customer_name);
        $nameComma = $firstName !== '' ? ", {$firstName}" : '';
        $modality = $order->type === 'pickup'
            ? 'Retirada no balcão'
            : ('Entrega'.($order->delivery_address ? " — {$order->delivery_address}" : ''));

        $waitLine = '';
        if ($order->scheduled_for !== null) {
            $waitLine = "\n• Pré-reserva: *{$order->scheduled_for->format('d/m')} às {$order->scheduled_for->format('H:i')}*";
        } elseif (in_array($order->status, [Order::STATUS_PENDING, Order::STATUS_ACCEPTED, Order::STATUS_PREPARING], true)) {
            $wait = $this->estimateQueueWaitRange((string) ($order->type ?: 'pickup'), $catalog['settings'] ?? null);
            $waitLine = "\n• Previsão atual: *{$wait['min']} a {$wait['max']} min* ({$wait['queue_count']} na fila)";
        }

        $cameFromTrackingLink = str_contains($norm, 'pelo link') || str_contains($norm, 'acompanhando o pedido');

        if ($order->status === Order::STATUS_AWAITING_PAYMENT) {
            $footerNote = '⏳ Assim que confirmar o pagamento, já entra na cozinha!';
        } elseif (in_array($order->status, [Order::STATUS_DELIVERED, Order::STATUS_COMPLETED], true)) {
            $footerNote = 'Se precisar de qualquer coisa, é só chamar por aqui! 🍕';
        } else {
            $footerNote = 'Vou te avisando por aqui assim que ficar pronto! 🍕';
        }

        $linkBlock = $cameFromTrackingLink ? '' : "\n\n📲 Acompanhe: {$trackingUrl}";

        $replyText = "✅ *Pedido #{$shortCode} localizado{$nameComma}!*\n"
            ."• Status: *{$statusLabel}* · {$modality}{$waitLine}\n"
            ."• Total: *R$ {$totalFormatted}*"
            .($itemsSummary !== '' ? "\n{$itemsSummary}" : '')
            .$linkBlock
            ."\n\n{$footerNote}";

        $botMessage = AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'sender' => 'bot',
            'agent_id' => $agentId,
            'content' => $replyText,
            'metadata' => [
                'intent' => 'order_status_confirmed',
                'order_id' => $order->id,
                'tracking_url' => $trackingUrl,
            ],
        ]);

        return [
            'client_message' => $clientMessage,
            'bot_message' => $botMessage,
            'outbound_messages' => [$replyText],
            'conversation' => $conversation->fresh(['messages']),
            'order_created' => null,
        ];
    }

    private function extractOrderShortCodeFromText(string $messageText): ?string
    {
        if (preg_match('/#([A-Z0-9]{4,8})\b/i', $messageText, $m)) {
            return strtoupper(trim($m[1]));
        }

        if (preg_match('/\bpedido\s+(?:n[º°]?\s*|numero\s+|codigo\s+|código\s+)?([A-Z0-9]{4,8})\b/i', $messageText, $m)) {
            $token = strtoupper(trim($m[1]));
            // Without "#", require at least one digit so common words ("pedido grande", "pedido novo") never false-positive
            if (preg_match('/\d/', $token)) {
                return $token;
            }
        }

        return null;
    }

    /**
     * Resolves a customer's recent Order via explicit #SHORT_CODE, conversation link,
     * normalized phone variants, or recent customer name match (handles WhatsApp @lid contacts).
     */
    private function resolveCustomerRecentOrder(AiConversation $conversation, string $messageText): ?Order
    {
        // 1. Explicit #SHORT_CODE in message (e.g. "#5P16N", "pedido 5P16N")
        $code = $this->extractOrderShortCodeFromText($messageText);
        if ($code !== null) {
            $byCode = Order::whereRaw('UPPER(short_code) = ?', [$code])
                ->where('created_at', '>=', now()->subHours(48))
                ->latest('created_at')
                ->first();
            if ($byCode) {
                return $byCode;
            }
        }

        // 2. Previously linked order on this conversation (last 24h)
        if (! empty($conversation->last_order_id)) {
            $linked = Order::where('id', $conversation->last_order_id)
                ->where('created_at', '>=', now()->subHours(24))
                ->first();
            if ($linked) {
                return $linked;
            }
        }

        // 3. Phone number match (all Brazilian 55 + 9th digit variants, last 24h)
        $digits = preg_replace('/\D+/', '', (string) $conversation->customer_phone);
        if ($digits !== '' && strlen($digits) <= 13) {
            $norm = app(WhatsAppDispatchService::class)->normalizePhone($digits);
            $local = preg_replace('/^55/', '', $norm) ?: $norm;
            $variants = array_values(array_unique(array_filter([
                $digits,
                $norm,
                $local,
                strlen($norm) === 13 && str_starts_with($norm, '55') ? substr($norm, 0, 4).substr($norm, 5) : null,
                strlen($norm) === 12 && str_starts_with($norm, '55') ? substr($norm, 0, 4).'9'.substr($norm, 4) : null,
                strlen($local) === 11 ? substr($local, 0, 2).substr($local, 3) : null,
                strlen($local) === 10 ? substr($local, 0, 2).'9'.substr($local, 2) : null,
            ])));

            $byPhone = Order::where('created_at', '>=', now()->subHours(24))
                ->whereIn('customer_phone', $variants)
                ->latest('created_at')
                ->first();
            if ($byPhone) {
                return $byPhone;
            }
        }

        // 4. Fallback for WhatsApp @lid contacts: match customer name against online/POS orders from last 6h
        $candidateNames = array_values(array_filter([
            trim((string) $conversation->customer_name),
        ], fn (string $n) => $n !== '' && ! $this->isSuspiciousCustomerName($n)));

        if ($candidateNames !== []) {
            $recentOrders = Order::where('created_at', '>=', now()->subHours(6))
                ->whereNotIn('type', ['salon', 'dine_in'])
                ->latest('created_at')
                ->limit(30)
                ->get();

            $convNameNorm = WhatsAppCatalogContextBuilder::normalize($candidateNames[0]);
            $convTokens = array_values(array_filter(explode(' ', $convNameNorm), fn (string $t) => mb_strlen($t) >= 3));

            foreach ($recentOrders as $ord) {
                $ordNameNorm = WhatsAppCatalogContextBuilder::normalize((string) $ord->customer_name);
                if ($ordNameNorm === '') {
                    continue;
                }
                if ($ordNameNorm === $convNameNorm || str_contains($convNameNorm, $ordNameNorm) || str_contains($ordNameNorm, $convNameNorm)) {
                    return $ord;
                }
                if (count($convTokens) >= 1 && mb_strlen($convTokens[0]) >= 4 && str_starts_with($ordNameNorm, $convTokens[0])) {
                    return $ord;
                }
            }
        }

        return null;
    }

    /**
     * Removes specific items from draft_cart when customer says e.g.
     * "Cancela a pizza grande", "Não quero a pizza grande, somente a broto", "Tira a calabresa".
     *
     * @param  array<string, mixed>  $cart
     */
    private function tryRemoveTargetedItemsFromCart(string $norm, array &$cart): bool
    {
        $items = (array) ($cart['items'] ?? []);
        $pendingPizzas = (array) ($cart['pending_pizzas'] ?? []);
        if ($items === [] && $pendingPizzas === []) {
            return false;
        }

        $sizeKeywords = ['broto', 'media', 'grande', 'familia', 'gigante'];

        // Case A: "somente a broto" / "apenas a broto" / "só a broto" -> keep ONLY matching size
        if ($items !== [] && preg_match('/\b(?:somente|apenas|so quero|quero so|fica so|deixa so|so)\s+(?:a|o)?\s*(?:pizza\s+)?(broto|media|grande|familia|gigante)\b/', $norm, $keepMatch)) {
            $keepSize = $keepMatch[1];
            $kept = array_values(array_filter($items, function (array $item) use ($keepSize): bool {
                $nameNorm = WhatsAppCatalogContextBuilder::normalize((string) ($item['size_name'] ?? $item['name'] ?? ''));

                return str_contains($nameNorm, $keepSize);
            }));

            if (count($kept) > 0 && count($kept) < count($items)) {
                $cart['items'] = $kept;
                $cart['pending_pizzas'] = [];
                $cart['pending_pizza'] = null;

                return true;
            }
        }

        // Case B: "cancela a pizza grande" / "não quero a pizza grande" / "não pedi broto" / "tira a grande"
        if ($items !== [] && preg_match('/\b(?:cancela|cancelar|remover|remove|tirar|tira|retirar|retira|excluir|exclui|nao quero|nao vou querer|nao pedi|nunca pedi)\s+(?:a|o|essa|esse|aquela|aquele)?\s*(?:pizza\s+)?(broto|media|grande|familia|gigante)\b/', $norm, $rmMatch)) {
            $removeSize = $rmMatch[1];
            $kept = array_values(array_filter($items, function (array $item) use ($removeSize): bool {
                $nameNorm = WhatsAppCatalogContextBuilder::normalize((string) ($item['size_name'] ?? $item['name'] ?? ''));

                return ! str_contains($nameNorm, $removeSize);
            }));

            if (count($kept) < count($items)) {
                $cart['items'] = $kept;
                if ($kept === []) {
                    $cart['pending_pizzas'] = [];
                    $cart['pending_pizza'] = null;
                }

                return true;
            }
        }

        // Case C: Remove by flavor/product name ("tira a coca", "cancela a de calabresa", "não pedi toscana")
        if (preg_match('/\b(?:cancela|cancelar|remover|remove|tirar|tira|retirar|retira|excluir|exclui|nao quero|nao pedi|nunca pedi)\s+(?:a|o|essa|esse)?\s*(?:pizza\s+)?(?:de\s+)?([a-z0-9\s]{3,30})$/', $norm, $nameMatch)) {
            $target = trim($nameMatch[1]);
            if ($target !== '' && ! in_array($target, $sizeKeywords, true)) {
                $changed = false;

                $keptItems = array_values(array_filter($items, function (array $item) use ($target): bool {
                    $itemNorm = WhatsAppCatalogContextBuilder::normalize((string) ($item['name'] ?? ''));

                    return ! str_contains($itemNorm, $target);
                }));
                if (count($keptItems) < count($items)) {
                    $cart['items'] = $keptItems;
                    $changed = true;
                }

                $keptPending = array_values(array_filter($pendingPizzas, function (array $p) use ($target): bool {
                    $namesNorm = WhatsAppCatalogContextBuilder::normalize(implode(' ', (array) ($p['flavor_names'] ?? [])));

                    return ! str_contains($namesNorm, $target);
                }));
                if (count($keptPending) < count($pendingPizzas)) {
                    $cart['pending_pizzas'] = $keptPending;
                    $cart['pending_pizza'] = $keptPending[0] ?? null;
                    $changed = true;
                }

                if ($changed) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Answers price questions ("Qual o valor da grande?", "Quanto??", "Quero o valor das duas pizzas")
     * using exact PizzaPriceService calculations WITHOUT adding items to draft_cart.
     *
     * @param  array<string, mixed>  $catalog
     */
    private function buildPriceInquiryReply(AiConversation $conversation, string $userMessage, array $catalog): string
    {
        $norm = WhatsAppCatalogContextBuilder::normalize($userMessage);
        $cart = is_array($conversation->draft_cart) ? $conversation->draft_cart : [];
        $items = (array) ($cart['items'] ?? []);
        $pendingPizzas = (array) ($cart['pending_pizzas'] ?? (! empty($cart['pending_pizza']) ? [$cart['pending_pizza']] : []));

        /** @var Collection<int, PizzaSize> $sizes */
        $sizes = $catalog['sizes'];
        $askedSize = $this->matchPizzaSize($norm, $sizes, false);

        // 1. Customer has pending pizza(s) and asked price for a specific size (e.g. "Qual o valor da grande?")
        if ($pendingPizzas !== []) {
            $lines = [];
            $existingSubtotal = collect($items)->sum(fn (array $i) => (float) ($i['subtotal'] ?? 0));

            if ($items !== []) {
                foreach ($items as $it) {
                    $lines[] = "• {$it['quantity']}x *{$it['name']}* — R$ ".number_format((float) ($it['subtotal'] ?? 0), 2, ',', '.');
                }
            }

            $pendingTotalForSize = 0.0;
            $targetSize = $askedSize;
            if (! $targetSize && $sizes->isNotEmpty()) {
                // Default quote to the largest size that fits the flavors (e.g. Grande)
                $targetSize = $sizes->sortByDesc('max_flavors')->first();
            }

            foreach ($pendingPizzas as $pending) {
                $fIds = array_values(array_unique((array) ($pending['flavor_ids'] ?? [])));
                $fNames = implode(' / ', (array) ($pending['flavor_names'] ?? []));
                $qty = max(1, (int) ($pending['quantity'] ?? 1));

                if ($targetSize && $fIds !== []) {
                    $validIds = array_slice($fIds, 0, max(1, (int) $targetSize->max_flavors));
                    $price = $this->pizzaPricing()->calculateItemPrice($targetSize->id, $validIds) * $qty;
                    $pendingTotalForSize += $price;
                    $lines[] = "• {$qty}x *Pizza {$targetSize->name} ({$fNames})* — R$ ".number_format($price, 2, ',', '.');
                }
            }

            $grandTotal = round($existingSubtotal + $pendingTotalForSize, 2);
            $feeLine = (($cart['delivery_type_chosen'] ?? false) && $conversation->delivery_type === 'delivery' && (float) ($cart['delivery_fee'] ?? 0) > 0)
                ? "\n• Entrega ({$conversation->neighborhood_name}): R$ ".number_format((float) $cart['delivery_fee'], 2, ',', '.')
                : '';
            $grandWithFee = round($grandTotal + (($cart['delivery_type_chosen'] ?? false) && $conversation->delivery_type === 'delivery' ? (float) ($cart['delivery_fee'] ?? 0) : 0.0), 2);

            $sizeChoices = $sizes->values()->map(fn (PizzaSize $s, int $i) => '*'.($i + 1)."* — {$s->name} ({$s->slices} fatias, até {$s->max_flavors} ".((int) $s->max_flavors === 1 ? 'sabor' : 'sabores').')')->implode("\n");

            return "💰 *Cotação do seu pedido:*\n\n"
                .implode("\n", $lines)
                .$feeLine
                ."\n*Total estimado: R$ ".number_format($grandWithFee, 2, ',', '.')."*\n\n"
                ."Se quiser adicionar, qual *tamanho* você confirma?\n{$sizeChoices}";
        }

        // 2. Customer already has items in cart and asks "Qual o valor total?"
        if ($items !== []) {
            return $this->buildGuidedPromptForNextStep($conversation, $catalog, false);
        }

        // 3. Empty cart price question -> show size/flavor price overview + menu link
        $sizePreview = $sizes->map(fn (PizzaSize $s) => "• *{$s->name}* ({$s->slices} fatias, até {$s->max_flavors} ".((int) $s->max_flavors === 1 ? 'sabor' : 'sabores').')')->implode("\n");
        $minFlavorPrice = $catalog['flavors']->min('base_price');
        $priceFrom = $minFlavorPrice ? ' a partir de *R$ '.number_format((float) $minFlavorPrice, 2, ',', '.').'*' : '';

        return "🍕 Nossas pizzas saem{$priceFrom} conforme o tamanho e sabor escolhido:\n\n"
            .($sizePreview ? "{$sizePreview}\n\n" : '')
            ."🔗 Veja todos os preços com fotos no cardápio:\n{$catalog['menu_url']}\n\n"
            .'Me diga o *tamanho* e os *sabores* que calculo o valor exato na hora!';
    }

    /**
     * Records an incoming audio/image message whose transcription/analysis could not run
     * and returns an explicit, honest fallback reply instead of pretending a fake order text.
     *
     * @param  array<string, mixed>  $mediaResult
     */
    public function recordMediaFallback(AiConversation $conversation, string $mediaType, array $mediaResult): array
    {
        $label = $mediaType === 'audio'
            ? '[Áudio recebido no WhatsApp — transcrição indisponível]'
            : '[Imagem recebida no WhatsApp — leitura indisponível]';

        $clientMessage = AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'sender' => 'client',
            'content' => $label,
            'metadata' => [
                'media_type' => $mediaType,
                'media_id' => $mediaResult['media_id'] ?? null,
                'mime_type' => $mediaResult['mime_type'] ?? null,
                'transcription_status' => $mediaResult['status'] ?? 'fallback',
                'transcription_provider' => $mediaResult['provider'] ?? 'none',
            ],
        ]);

        if (! $conversation->ai_enabled || $conversation->status === 'human_takeover') {
            $conversation->update(['last_message_at' => now()]);

            return [
                'client_message' => $clientMessage,
                'bot_message' => null,
                'outbound_messages' => [],
                'conversation' => $conversation->fresh(['messages']),
                'order_created' => null,
            ];
        }

        $replyText = (string) ($mediaResult['fallback_reply'] ?? 'Recebi sua mídia! Pode me escrever por texto o que gostaria de pedir?');
        $botMessage = AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'sender' => 'bot',
            'agent_id' => $conversation->channel === 'google_business' ? 'kleber' : 'bia',
            'content' => $replyText,
            'metadata' => [
                'intent' => 'media_fallback',
                'media_type' => $mediaType,
                'transcription_status' => $mediaResult['status'] ?? 'fallback',
            ],
        ]);

        $conversation->update(['last_message_at' => now()]);

        return [
            'client_message' => $clientMessage,
            'bot_message' => $botMessage,
            'outbound_messages' => [$replyText],
            'conversation' => $conversation->fresh(['messages']),
            'order_created' => null,
        ];
    }

    /**
     * Real Catalog NLP & Guided State Parser: matches pizza sizes, multi-flavor pizzas
     * priced via PizzaPriceService, borders, beverages/products, neighborhoods, addresses,
     * coupons, and payment methods from natural Portuguese text.
     *
     * @param  array<string, mixed>|null  $catalog
     */
    public function parseMessageAndUpdateCart(AiConversation $conversation, string $text, ?array $catalog = null): array
    {
        $catalog ??= $this->catalog()->load();
        $lower = mb_strtolower(trim($text));
        $norm = WhatsAppCatalogContextBuilder::normalize($text);

        $cart = is_array($conversation->draft_cart) ? $conversation->draft_cart : [];
        $cart = array_merge([
            'items' => [],
            'subtotal' => 0.0,
            'delivery_fee' => (float) ($conversation->delivery_fee ?? 0),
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
            'is_preorder' => false,
            'scheduled_for' => null,
            'scheduled_for_label' => null,
        ], $cart);

        $availability = is_array($catalog['availability'] ?? null) ? $catalog['availability'] : [];
        $storeExplicitlyClosed = ! ($availability['is_store_open'] ?? true)
            || ! ($availability['is_within_opening_hours'] ?? true);
        $allowPreorderWhenClosed = (bool) ($availability['allow_preorder_when_closed'] ?? false);
        $isPreorderContext = ($storeExplicitlyClosed && $allowPreorderWhenClosed) || ! empty($cart['is_preorder']);
        if ($isPreorderContext) {
            $cart['is_preorder'] = true;
        }

        // Migrate legacy single pending_pizza into pending_pizzas queue
        if (empty($cart['pending_pizzas']) && ! empty($cart['pending_pizza']) && is_array($cart['pending_pizza'])) {
            $cart['pending_pizzas'] = [$cart['pending_pizza']];
        }

        $awaiting = $cart['awaiting'] ?? null;
        $actionNote = null;
        $skipItemParsing = false;
        $customerName = trim((string) ($conversation->customer_name ?? ''));
        $customerPhone = trim((string) ($conversation->customer_phone ?? ''));
        $deliveryType = ($cart['delivery_type_chosen'] ?? false) ? $conversation->delivery_type : null;
        $deliveryTypeChosen = (bool) ($cart['delivery_type_chosen'] ?? false);
        $neighborhoodName = $conversation->neighborhood_name;
        $neighborhoodId = $cart['neighborhood_id'] ?? null;
        $deliveryFee = $deliveryType === 'delivery' ? (float) ($cart['delivery_fee'] ?? $conversation->delivery_fee ?? 0.0) : 0.0;
        $deliveryAddress = $conversation->delivery_address;
        $paymentMethod = ($cart['payment_method_chosen'] ?? false) ? $conversation->payment_method : null;
        $paymentMethodChosen = (bool) ($cart['payment_method_chosen'] ?? false);
        $initialDeliveryType = $deliveryType;
        $initialDeliveryAddress = $deliveryAddress;
        $initialPaymentMethod = $paymentMethod;
        $rawTextForPizza = $text;
        $cart['preorder_time_error'] = null;

        // 0. If Maya asked for the customer's real name (profile had emoji/code/placeholder), capture it cleanly
        if ($awaiting === 'customer_name' && $norm !== '' && ! preg_match('/^(sim|nao|não|cancelar|limpar|pix|cartao|dinheiro|retirada|entrega)$/u', $norm)) {
            $cleanedName = trim((string) preg_replace(
                '/^(meu nome e|meu nome é|me chamo|sou o|sou a|pode colocar|coloca|nome:?)\s+/iu',
                '',
                trim($text)
            ));
            $cleanedName = trim($cleanedName, " \t\n\r\0\x0B.,!?:;-_~*");
            if ($cleanedName !== '' && mb_strlen($cleanedName) <= 80 && ! $this->isSuspiciousCustomerName($cleanedName)) {
                $customerName = mb_convert_case($cleanedName, MB_CASE_TITLE, 'UTF-8');
                $awaiting = null;
                $actionNote = 'customer_name_saved';
            }
        }

        // 0b. If Maya asked for a real cell phone number (for identified pre-orders when sender is @lid)
        if ($awaiting === 'customer_phone' && $norm !== '') {
            $parsedPhone = $this->parseBrazilianPhoneInput($text);
            if ($parsedPhone !== null) {
                $customerPhone = $parsedPhone;
                $awaiting = null;
                $actionNote = 'customer_phone_saved';
                $skipItemParsing = true;
            }
        }

        // 0c. Pre-order time capture (e.g. "20:30", "20h", "amanha 20h", "na abertura")
        if ($isPreorderContext && $norm !== '' && ! preg_match('/\b(troco|600\s*ml|2\s*l|473\s*ml|350\s*ml)\b/', $norm)) {
            $preorderTimeResult = $this->parsePreorderTimeInput($text, $norm, $catalog['settings'] ?? null, $availability, $awaiting === 'preorder_time');
            if ($preorderTimeResult !== null) {
                if (! empty($preorderTimeResult['ok']) && ! empty($preorderTimeResult['scheduled_for'])) {
                    /** @var \Carbon\CarbonInterface $schedDt */
                    $schedDt = $preorderTimeResult['scheduled_for'];
                    $cart['scheduled_for'] = $schedDt->toIso8601String();
                    $cart['scheduled_for_label'] = "{$preorderTimeResult['day_label']} ({$preorderTimeResult['date_br']}) às {$preorderTimeResult['time_br']}";
                    if ($awaiting === 'preorder_time') {
                        $awaiting = null;
                        $skipItemParsing = true;
                    }
                    if ($actionNote === null) {
                        $actionNote = 'preorder_time_saved';
                    }
                } elseif (! empty($preorderTimeResult['error'])) {
                    $cart['preorder_time_error'] = (string) $preorderTimeResult['error'];
                    if ($awaiting === 'preorder_time') {
                        $actionNote = 'preorder_time_invalid';
                        $skipItemParsing = true;
                    }
                }
            }
        }

        // 1. Clear ENTIRE cart / cancel everything commands (e.g. "cancela tudo", "esquece", "limpar carrinho")
        $isFullCancel = (bool) preg_match(
            '/\b(limpar carrinho|cancelar pedido|cancela o pedido|cancela pedido|cancelar o pedido|cancelar essa compra|cancela essa compra|cancelar tudo|cancela tudo|vamos cancelar|quero cancelar|pode cancelar|esquece|esqueca|deixa quieto|desisto|nao quero mais|zerar|recomecar|comecar de novo|pedido diferente|novo pedido|nao quero o pedido antigo|esqueca o pedido|esquecer pedido|trocar o pedido|trocar pedido|mudar o pedido|apaga tudo|apagar tudo)\b/',
            $norm
        );

        if ($isFullCancel) {
            $hadDraftItems = ! empty($cart['items']) || ! empty($cart['pending_pizzas']) || ! empty($cart['pending_flavor_choice']) || ! empty($cart['pending_product_choice']);
            $cart['items'] = [];
            $cart['subtotal'] = 0.0;
            $cart['delivery_fee'] = 0.0;
            $cart['total'] = 0.0;
            $cart['coupon_code'] = null;
            $cart['discount'] = 0.0;
            $cart['pending_pizza'] = null;
            $cart['pending_pizzas'] = [];
            $cart['pending_flavor_choice'] = null;
            $cart['pending_product_choice'] = null;
            $cart['selected_size_id'] = null;
            $cart['scheduled_for'] = null;
            $cart['scheduled_for_label'] = null;
            $cart['is_preorder'] = false;
            $cart['awaiting'] = null;
            $cart['delivery_type_chosen'] = false;
            $cart['payment_method_chosen'] = false;
            $cart['neighborhood_id'] = null;
            $cart['change_for'] = null;
            $cart['cart_reset_at'] = now()->toIso8601String();
            $cart['cart_cancelled_at'] = now()->toIso8601String();
            $deliveryType = null;
            $deliveryTypeChosen = false;
            $neighborhoodName = null;
            $neighborhoodId = null;
            $deliveryFee = 0.0;
            $paymentMethod = null;
            $paymentMethodChosen = false;
            $awaiting = null;
            $skipItemParsing = true;

            $recentOrd = $this->resolveCustomerRecentOrder($conversation, $text);
            $hasRecentOrd = $recentOrd && $recentOrd->created_at && $recentOrd->created_at->gte(now()->subHours(12));
            if ($hasRecentOrd) {
                $recentCode = $recentOrd->short_code ?: strtoupper(substr((string) $recentOrd->id, 0, 5));
                $cart['context_order_code'] = $recentCode;
                if (! $hadDraftItems) {
                    if (in_array((string) $recentOrd->status, [Order::STATUS_CANCELLED, Order::STATUS_REJECTED], true)) {
                        $actionNote = 'recent_order_already_cancelled';
                    } else {
                        $actionNote = 'cancel_active_order_handoff';
                    }
                } elseif (! in_array((string) $recentOrd->status, [Order::STATUS_CANCELLED, Order::STATUS_REJECTED], true)) {
                    $actionNote = 'cart_cleared_with_recent';
                } else {
                    $actionNote = 'cart_cleared';
                }
            } else {
                $actionNote = 'cart_cleared';
            }
        } elseif (
            empty($cart['items'])
            && empty($cart['pending_pizzas'])
            && preg_match('/\b(manter|mantenha|pode\s+manter|quero\s+manter|manter\s+o\s+pedido)\b/', $norm)
        ) {
            $recentOrd = $this->resolveCustomerRecentOrder($conversation, $text);
            if ($recentOrd && $recentOrd->created_at && $recentOrd->created_at->gte(now()->subHours(12)) && ! in_array((string) $recentOrd->status, [Order::STATUS_CANCELLED, Order::STATUS_REJECTED], true)) {
                $cart['context_order_code'] = $recentOrd->short_code ?: strtoupper(substr((string) $recentOrd->id, 0, 5));
                $actionNote = 'keep_active_order';
                $skipItemParsing = true;
            }
        } elseif (
            (! empty($cart['pending_product_choice']) || ! empty($cart['pending_flavor_choice']))
            && preg_match('/\b(nao\s+quero|deixa\s+sem|sem\s+(?:refri|refrigerante|bebida|agua|suco|cerveja)|so\s+a\s+pizza|somente\s+a\s+pizza|so\s+isso|nada\s+mais|esquece\s+(?:o\s+|a\s+)?(?:refri|bebida|agua|suco|cerveja|outra))\b/', $norm)
        ) {
            $cart['pending_product_choice'] = null;
            $cart['pending_flavor_choice'] = null;
            $awaiting = null;
            $actionNote = 'item_removed';
            $skipItemParsing = true;
        } elseif ($this->tryRemoveTargetedItemsFromCart($norm, $cart)) {
            $actionNote = 'item_removed';
            $skipItemParsing = true;
        } elseif (preg_match('/^\s*(?:nao\s+pedi|nunca\s+pedi|nao\s+quero|nao\s+era|nao\s+foi)\b/', $norm)) {
            // Customer is correcting/denying an item not even in cart — NEVER parse the denied flavor as a new addition!
            $skipItemParsing = true;
            $actionNote = 'negation_correction';
        } elseif (preg_match('/\b(remover|remove|tirar|tira|excluir|exclui|cancela|cancelar)\s+(?:o\s+|a\s+)?(ultimo|item|pizza|bebida)\b/', $norm) && ! empty($cart['items'])) {
            array_pop($cart['items']);
            $actionNote = 'item_removed';
            $skipItemParsing = true;
        }

        // 1b. Wait time inquiry guard ("Quanto tempo?", "Demora muito?", "Qual o tempo de espera?")
        // Must NEVER be misclassified as price_inquiry, and must NOT drop items if customer ordered in the same message!
        $hasOrderIntentInMessage = (bool) preg_match('/\b(quero\s+pedir|pode\s+mandar|manda|anota|coloca|confirmar|confirmo|fechar\s+pedido|me\s+ve|quero\s+(?:[1-9]|uma|um|duas|dois)|(?:[1-9]\s*x?|uma|um|duas|dois)\s+(?:pizza|broto|grande|meia))\b/', $norm);
        $isWaitTimeQuestion = ! $skipItemParsing
            && ! $hasOrderIntentInMessage
            && (bool) preg_match('/\b(quanto\s+tempo|quanto\s+demora|demora\s+muito|demora\s+quanto|tempo\s+de\s+espera|tempo\s+de\s+preparo|tempo\s+medio|previsao|horari[oa]\s+que\s+fica|ideia\s+de\s+horari[oa]|quando\s+fica\s+pront[ao]|que\s+horas\s+(?:fica\s+pront|chega|sai))\b/', $norm);

        // 1c. Rodízio / À la carte inquiry guard ("Qual o valor do rodízio?", "Tem rodízio?", "Valor da lacarte?")
        $isRodizioOrAlacarteQuestion = ! $skipItemParsing
            && (bool) preg_match('/\b(rodizio|a\s+la\s+carte|alacarte|lacarte)\b/', $norm)
            && ! preg_match('/\b(quero\s+pedir|pode\s+mandar|manda|anota|coloca)\b/', $norm);

        // 1d. Pure price inquiry guard (e.g. "Qual o valor da grande?", "Quanto fica?", "Quanto??")
        // Excludes wait-time and rodízio/à la carte questions so they get exact contextual answers.
        $isPriceQuestion = ! $skipItemParsing
            && ! $isWaitTimeQuestion
            && ! $isRodizioOrAlacarteQuestion
            && (bool) preg_match('/\b(qual\s+o\s+valor|qual\s+valor|quanto\s+custa|quanto\s+fica|quanto\s+e|quanto\s+da|quanto\s+sai|quanto\s+ta|quanto\s+esta|valor\s+da|valor\s+das|valor\s+do|valor\s+dos|preco\s+da|preco\s+das|quero\s+o\s+valor)\b|^quanto\s*\?*$/', $norm)
            && ! preg_match('/\b(quero\s+pedir|pode\s+mandar|manda|anota|coloca|confirmar|confirmo|fechar\s+pedido|tempo|demora|minutos?|horas?|rodizio)\b/', $norm);

        if ($isWaitTimeQuestion) {
            $skipItemParsing = true;
            $actionNote = 'ask_wait_time';
        } elseif ($isRodizioOrAlacarteQuestion) {
            $skipItemParsing = true;
            $actionNote = 'ask_rodizio_alacarte';
        } elseif ($isPriceQuestion) {
            $skipItemParsing = true;
            $actionNote = 'price_inquiry';
        }

        // 1e. "Mais uma igual" / "Outra dessa" / "Duplica" -> increment last cart item directly
        if (
            ! $skipItemParsing
            && ! empty($cart['items'])
            && preg_match('/\b(mais\s+uma\s+igual|mais\s+um\s+igual|outra\s+igual|outro\s+igual|outra\s+dessa|outro\s+desse|mais\s+uma\s+dessa|mais\s+um\s+desse|duplica|duplicar|faz\s+duas\s+dessa|quero\s+duas\s+dessa|manda\s+duas\s+dessa|bota\s+mais\s+uma\s+igual)\b/', $norm)
        ) {
            $lastIdx = count($cart['items']) - 1;
            $currentQty = max(1, (int) ($cart['items'][$lastIdx]['quantity'] ?? 1));
            if (preg_match('/\b(duplica|duplicar)\b/', $norm)) {
                $newQty = $currentQty * 2;
            } elseif (preg_match('/\b(faz|quero|manda)\s+duas\b/', $norm)) {
                $newQty = max(2, $currentQty);
            } else {
                $newQty = $currentQty + 1;
            }
            $cart['items'][$lastIdx]['quantity'] = $newQty;
            $cart['items'][$lastIdx]['subtotal'] = round((float) ($cart['items'][$lastIdx]['unit_price'] ?? 0) * $newQty, 2);
            $actionNote = 'item_duplicated';
            $skipItemParsing = true;
        }

        // 1f. Post-close extra order inquiry ("Posso pedir outra?", "Esqueci de pedir mais uma", "Quero fazer outro pedido")
        if (
            ! $skipItemParsing
            && empty($cart['items'])
            && empty($cart['pending_pizzas'])
            && empty($cart['pending_flavor_choice'])
            && empty($cart['pending_product_choice'])
            && preg_match('/^\s*(?:oi|ola|opa)?\s*(?:posso\s+pedir\s+(?:outra|outro|mais\s+uma|mais\s+um)|posso\s+fazer\s+(?:outro\s+pedido|mais\s+um\s+pedido)|quero\s+pedir\s+(?:outra|outro|mais\s+uma|mais\s+um)|esqueci\s+de\s+pedir(?:\s+(?:outra|outro|mais\s+uma|mais\s+um))?|da\s+pra\s+pedir\s+(?:outra|mais\s+uma))\s*\??\s*$/', $norm)
        ) {
            $skipItemParsing = true;
            $actionNote = 'start_extra_order';
        }

        // 2. Detect quantity prefix
        $defaultQty = $this->extractQuantity($norm);
        $itemNotes = $this->extractItemNotes($text);

        /** @var Collection<int, PizzaSize> $sizes */
        $sizes = $catalog['sizes'];
        /** @var Collection<int, PizzaFlavor> $flavors */
        $flavors = $catalog['flavors'];
        /** @var Collection<int, PizzaFlavor> $unavailableFlavors */
        $unavailableFlavors = $catalog['unavailable_flavors'] ?? collect();
        /** @var Collection<int, Product> $borders */
        $borders = $catalog['borders'];
        /** @var Collection<int, Product> $products */
        $products = $catalog['products'];

        $allFlavorsByLength = $flavors
            ->concat($unavailableFlavors)
            ->unique('id')
            ->sortByDesc(fn (PizzaFlavor $f) => mb_strlen((string) $f->name))
            ->values();

        $matchedItems = [];
        $rejectedUnavailableFlavors = [];
        $workingNorm = $norm;

        // 2a. Resolve pending ambiguous flavor choice (e.g. "Preto" / "Branco" / "1" / "2" after "meia chocolate morango")
        if (! $skipItemParsing && ! empty($cart['pending_flavor_choice']) && is_array($cart['pending_flavor_choice'])) {
            $choiceCtx = $cart['pending_flavor_choice'];
            $chosenFlavor = $this->resolvePendingFlavorChoice($workingNorm, (array) ($choiceCtx['options'] ?? []), $flavors);
            if ($chosenFlavor) {
                $choiceSize = ! empty($choiceCtx['size_id'])
                    ? $sizes->firstWhere('id', $choiceCtx['size_id'])
                    : ($this->matchPizzaSize($workingNorm, $sizes, false) ?: ($sizes->count() === 1 ? $sizes->first() : null));
                $choiceBorder = ! empty($choiceCtx['border_id'])
                    ? $borders->firstWhere('id', $choiceCtx['border_id'])
                    : $this->matchBorder($workingNorm, $borders);
                $choiceQty = max(1, (int) ($choiceCtx['quantity'] ?? 1));
                $choiceNotes = $this->mergeItemNotes($choiceCtx['notes'] ?? null, $itemNotes);

                if ($choiceSize) {
                    $builtChoice = $this->buildPizzaCartItem(
                        size: $choiceSize,
                        flavorIds: [$chosenFlavor->id],
                        flavors: $flavors,
                        border: $choiceBorder,
                        quantity: $choiceQty,
                        notes: $choiceNotes
                    );
                    if ($builtChoice) {
                        $matchedItems[] = $builtChoice;
                    }
                } else {
                    $pendingList = is_array($cart['pending_pizzas'] ?? null) ? $cart['pending_pizzas'] : [];
                    $pendingList[] = [
                        'flavor_ids' => [$chosenFlavor->id],
                        'flavor_names' => [$chosenFlavor->name],
                        'border_id' => $choiceBorder?->id,
                        'border_name' => $choiceBorder?->name,
                        'quantity' => $choiceQty,
                        'notes' => $choiceNotes,
                    ];
                    $cart['pending_pizzas'] = $pendingList;
                }

                $cart['pending_flavor_choice'] = null;
                $awaiting = null;
                $actionNote = 'flavor_choice_resolved';
                // Avoid re-matching the same short reply ("preto", "1") as a separate pizza below
                $skipItemParsing = true;
            }
        }

        // 2a-bis. Resolve pending product choice (e.g. "lata", "600ml", "2 litros", "1", "2" after "um refri")
        if (! $skipItemParsing && ! empty($cart['pending_product_choice']) && is_array($cart['pending_product_choice'])) {
            $prodChoiceCtx = $cart['pending_product_choice'];
            $chosenProduct = $this->resolvePendingProductChoice($workingNorm, (array) ($prodChoiceCtx['options'] ?? []), $products);
            if ($chosenProduct) {
                $unitPrice = ($chosenProduct->promotional_price !== null && (float) $chosenProduct->promotional_price > 0)
                    ? (float) $chosenProduct->promotional_price
                    : (float) $chosenProduct->price;
                $choiceQty = max(1, (int) ($prodChoiceCtx['quantity'] ?? 1));
                $matchedItems[] = [
                    'type' => 'product',
                    'product_id' => $chosenProduct->id,
                    'name' => $chosenProduct->name,
                    'quantity' => $choiceQty,
                    'unit_price' => $unitPrice,
                    'subtotal' => round($unitPrice * $choiceQty, 2),
                    'notes' => $this->mergeItemNotes($prodChoiceCtx['notes'] ?? null, $itemNotes),
                ];
                $cart['pending_product_choice'] = null;
                $awaiting = null;
                $actionNote = 'product_choice_resolved';
                $skipItemParsing = true;
            }
        }

        // 2b. Resolve pending pizza(s) size selection if customer previously picked flavors without size
        if (! $skipItemParsing && ! empty($cart['pending_pizzas']) && $sizes->isNotEmpty()) {
            $chosenSize = $this->matchPizzaSize($workingNorm, $sizes, $awaiting === 'pizza_size');
            if ($chosenSize) {
                $remainingPending = [];
                foreach ((array) $cart['pending_pizzas'] as $pending) {
                    $pendingFlavorIds = array_values(array_unique((array) ($pending['flavor_ids'] ?? [])));
                    $pendingUnavailable = $unavailableFlavors
                        ->filter(fn (PizzaFlavor $f) => in_array($f->id, $pendingFlavorIds, true))
                        ->pluck('name')
                        ->all();

                    if ($pendingUnavailable !== []) {
                        $rejectedUnavailableFlavors = array_merge($rejectedUnavailableFlavors, $pendingUnavailable);
                        continue;
                    }

                    $border = ! empty($pending['border_id']) ? $borders->firstWhere('id', $pending['border_id']) : $this->matchBorder($workingNorm, $borders);
                    $builtPizza = $this->buildPizzaCartItem(
                        size: $chosenSize,
                        flavorIds: $pendingFlavorIds,
                        flavors: $flavors,
                        border: $border,
                        quantity: max(1, (int) ($pending['quantity'] ?? 1)),
                        notes: $this->mergeItemNotes($pending['notes'] ?? null, $itemNotes)
                    );
                    if ($builtPizza) {
                        $matchedItems[] = $builtPizza;
                    }
                }
                $cart['pending_pizzas'] = $remainingPending;
                $cart['pending_pizza'] = null;
                $awaiting = null;
            }
        }

        // 3a. Match catalog Products in 2 safe passes:
        // Pass 1: exact full product name ("Coca-Cola 2L", "Água Mineral (Sem Gás)")
        // Pass 2: unique short alias before "(" ("Pizza do Dia (Calabresa, ...)" -> "pizza do dia") ONLY if unambiguous
        $matchedProductIds = [];
        if (! $skipItemParsing) {
            // Pass 1: full name match
            foreach ($products as $prod) {
                $prodNorm = WhatsAppCatalogContextBuilder::normalize($prod->name);
                if ($prodNorm === '' || ! str_contains($workingNorm, $prodNorm)) {
                    continue;
                }

                $qtyForProd = $this->extractQuantityNearMatch($workingNorm, $prodNorm, $defaultQty);
                $unitPrice = ($prod->promotional_price !== null && (float) $prod->promotional_price > 0)
                    ? (float) $prod->promotional_price
                    : (float) $prod->price;

                $matchedItems[] = [
                    'type' => 'product',
                    'product_id' => $prod->id,
                    'name' => $prod->name,
                    'quantity' => $qtyForProd,
                    'unit_price' => $unitPrice,
                    'subtotal' => round($unitPrice * $qtyForProd, 2),
                    'notes' => $itemNotes,
                ];
                $matchedProductIds[] = $prod->id;
                $workingNorm = trim(str_replace($prodNorm, ' ', $workingNorm));
            }

            // Build uniqueness map for parenthesized base prefixes (e.g. "pizza do dia" -> count 1)
            $baseNormCounts = [];
            foreach ($products as $prod) {
                $rawBeforeParen = trim((string) preg_replace('/\s*\(.*$/u', '', (string) $prod->name));
                $bNorm = WhatsAppCatalogContextBuilder::normalize($rawBeforeParen);
                if ($bNorm !== '') {
                    $baseNormCounts[$bNorm] = ($baseNormCounts[$bNorm] ?? 0) + 1;
                }
            }

            // Pass 2: unique short parenthesized alias match (supports plural on 1st word, e.g. "2 pizzas do dia")
            foreach ($products as $prod) {
                if (in_array($prod->id, $matchedProductIds, true)) {
                    continue;
                }
                $prodNorm = WhatsAppCatalogContextBuilder::normalize($prod->name);
                $rawBeforeParen = trim((string) preg_replace('/\s*\(.*$/u', '', (string) $prod->name));
                $baseNorm = WhatsAppCatalogContextBuilder::normalize($rawBeforeParen);

                if (
                    $baseNorm === ''
                    || $baseNorm === $prodNorm
                    || ($baseNormCounts[$baseNorm] ?? 0) !== 1
                    || mb_strlen($baseNorm) < 5
                    || ! str_contains($baseNorm, ' ')
                ) {
                    continue;
                }

                $baseWords = explode(' ', $baseNorm);
                $pluralAwareRegex = '\b'.preg_quote($baseWords[0], '/').'s?\s+'.preg_quote(implode(' ', array_slice($baseWords, 1)), '/').'\b';
                $isPromoProduct = strtolower(trim((string) $prod->category)) === 'promocoes'
                    || str_contains(WhatsAppCatalogContextBuilder::normalize((string) $prod->category), 'promoc')
                    || str_starts_with($baseNorm, 'pizza do dia');

                $matchedAliasText = null;
                $matchedRawStrip = null;
                if (preg_match('/'.$pluralAwareRegex.'/', $workingNorm, $aliasHit)) {
                    $matchedAliasText = (string) $aliasHit[0];
                    $matchedRawStrip = '/'.preg_quote($rawBeforeParen, '/').'s?(?:\s+(?:tamanho\s+)?(?:grande|broto|m[eé]dia|fam[ií]lia|gigante))?/iu';
                } elseif ($isPromoProduct && preg_match('/\b(pizzas?\s+da\s+promocao(?:\s+de\s+hoje)?|promocao\s+de\s+hoje|promo\s+do\s+dia|pizza\s+promocional)\b/', $workingNorm, $promoHit)) {
                    $matchedAliasText = (string) $promoHit[0];
                    $matchedRawStrip = '/\b(?:pizzas?\s+da\s+promo[cç][aã]o(?:\s+de\s+hoje)?|promo[cç][aã]o\s+de\s+hoje|promo\s+do\s+dia|pizza\s+promocional)\b/iu';
                } elseif ($isPromoProduct && preg_match('/\b([1-9]\s*(?:x\s*)?(?:dela|dessas?|dessa|essa)|sim\s*,?\s*dela)\b/', $workingNorm, $followHit)) {
                    $lastBotMsg = $conversation->messages()->where('sender', 'bot')->latest('id')->value('content');
                    $lastBotNorm = WhatsAppCatalogContextBuilder::normalize((string) $lastBotMsg);
                    if (str_contains($lastBotNorm, $baseNorm) || str_contains($lastBotNorm, 'promocao de hoje')) {
                        $matchedAliasText = (string) $followHit[0];
                        $matchedRawStrip = '/'.preg_quote($matchedAliasText, '/').'/iu';
                    }
                }

                if ($matchedAliasText === null) {
                    continue;
                }

                $qtyForProd = $this->extractQuantityNearMatch($workingNorm, $matchedAliasText, $defaultQty);
                $unitPrice = ($prod->promotional_price !== null && (float) $prod->promotional_price > 0)
                    ? (float) $prod->promotional_price
                    : (float) $prod->price;

                $matchedItems[] = [
                    'type' => 'product',
                    'product_id' => $prod->id,
                    'name' => $prod->name,
                    'quantity' => $qtyForProd,
                    'unit_price' => $unitPrice,
                    'subtotal' => round($unitPrice * $qtyForProd, 2),
                    'notes' => $itemNotes,
                ];
                $matchedProductIds[] = $prod->id;

                $stripPattern = '/\b(?:(?:[1-9]\s*x?|uma|um|duas|dois|tres)\s+)?'.preg_quote($matchedAliasText, '/').'(?:\s+(?:tamanho\s+)?(?:grande|broto|media|familia|gigante))?\b/';
                $workingNorm = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace($stripPattern, ' ', $workingNorm, 1)));
                if ($matchedRawStrip !== null) {
                    $rawTextForPizza = trim((string) preg_replace($matchedRawStrip, ' ', $rawTextForPizza, 1));
                }
            }
        }

        // 3b. Match Pizza Size + Multi-Flavor Pizzas (supports MULTIPLE pizzas per message & newline lists!)
        $matchedBorder = $skipItemParsing ? null : $this->matchBorder($workingNorm, $borders);
        $pizzaSegments = $skipItemParsing
            ? []
            : $this->splitPizzaSegments($workingNorm, $sizes, $rawTextForPizza, empty($cart['items']));
        $anyMatchedFlavors = false;
        $isMultiSegment = count($pizzaSegments) > 1;
        $rememberedSizeId = ! empty($cart['selected_size_id']) ? (string) $cart['selected_size_id'] : null;

        foreach ($pizzaSegments as $segEntry) {
            $segment = is_array($segEntry) ? (string) ($segEntry['norm'] ?? '') : (string) $segEntry;
            $rawSegment = is_array($segEntry) ? (string) ($segEntry['raw'] ?? $segment) : ($isMultiSegment ? $segment : $text);

            $segAllFlavors = $this->matchPizzaFlavors($segment, $allFlavorsByLength, $rawSegment);
            if ($segAllFlavors->isEmpty()) {
                // Check if customer wrote an ambiguous compound flavor (e.g. "meia chocolate morango" -> Preto vs Branco, or "strogonoff" -> Carne vs Frango)
                $ambiguousCandidates = $this->findAmbiguousFlavorCandidates($segment, $flavors);
                if ($ambiguousCandidates->count() === 1) {
                    $segAllFlavors = $ambiguousCandidates;
                } elseif ($ambiguousCandidates->count() >= 2) {
                    $segSize = $this->matchPizzaSize($segment, $sizes, false)
                        ?: ($rememberedSizeId ? $sizes->firstWhere('id', $rememberedSizeId) : null);
                    $segBorder = $this->matchBorder($segment, $borders);
                    $segQty = $this->extractQuantity($segment, pizzaOnly: true);
                    $segNotes = $this->extractItemNotes($rawSegment, [], $segBorder?->name);
                    $cart['pending_flavor_choice'] = [
                        'size_id' => $segSize?->id,
                        'size_name' => $segSize?->name,
                        'border_id' => $segBorder?->id,
                        'border_name' => $segBorder?->name,
                        'quantity' => $segQty,
                        'notes' => $segNotes,
                        'options' => $ambiguousCandidates->take(4)->map(fn (PizzaFlavor $f) => [
                            'id' => $f->id,
                            'name' => $f->name,
                            'base_price' => (float) $f->base_price,
                        ])->values()->all(),
                    ];
                    $cart['selected_size_id'] = null;
                    $rememberedSizeId = null;
                    $anyMatchedFlavors = true;
                    continue;
                } else {
                    continue;
                }
            }

            $segUnavailable = $segAllFlavors
                ->filter(fn (PizzaFlavor $f) => ! $f->is_active_delivery)
                ->values();

            if ($segUnavailable->isNotEmpty()) {
                $rejectedUnavailableFlavors = array_merge(
                    $rejectedUnavailableFlavors,
                    $segUnavailable->pluck('name')->all()
                );
                continue;
            }

            $segFlavors = $segAllFlavors;
            $anyMatchedFlavors = true;
            $segSize = $this->matchPizzaSize($segment, $sizes, false);
            $segBorder = $this->matchBorder($segment, $borders);
            $segQty = $this->extractQuantity($segment, pizzaOnly: true);
            $segNotes = $this->extractItemNotes(
                $rawSegment,
                $segFlavors->pluck('name')->all(),
                $segBorder?->name
            );

            // Auto-select size when customer previously chose size ("Grande"), when only 1 size exists,
            // or when customer chose 2+ flavors and ONLY 1 size supports that count
            $effectiveSize = $segSize;
            if (! $effectiveSize && $rememberedSizeId !== null) {
                $candidateSize = $sizes->firstWhere('id', $rememberedSizeId);
                if ($candidateSize && max(1, (int) $candidateSize->max_flavors) >= $segFlavors->count()) {
                    $effectiveSize = $candidateSize;
                }
            }
            if (! $effectiveSize && $sizes->count() === 1) {
                $effectiveSize = $sizes->first();
            } elseif (! $effectiveSize && $segFlavors->count() >= 2 && $sizes->isNotEmpty()) {
                $compatibleSizes = $sizes->filter(fn (PizzaSize $s) => max(1, (int) $s->max_flavors) >= $segFlavors->count())->values();
                if ($compatibleSizes->count() === 1) {
                    $effectiveSize = $compatibleSizes->first();
                }
            }

            if ($effectiveSize) {
                $builtPizza = $this->buildPizzaCartItem(
                    size: $effectiveSize,
                    flavorIds: $segFlavors->pluck('id')->all(),
                    flavors: $flavors,
                    border: $segBorder,
                    quantity: $segQty,
                    notes: $segNotes
                );
                if ($builtPizza) {
                    $matchedItems[] = $builtPizza;
                }
            } elseif ($sizes->isNotEmpty()) {
                // Queue into pending_pizzas without overwriting earlier pending pizzas!
                $newFlavorIds = $segFlavors->pluck('id')->all();
                $pendingList = is_array($cart['pending_pizzas'] ?? null) ? $cart['pending_pizzas'] : [];
                $updatedExisting = false;
                foreach ($pendingList as $pIdx => $existingPending) {
                    if ((array) ($existingPending['flavor_ids'] ?? []) === $newFlavorIds) {
                        $pendingList[$pIdx]['border_id'] = $segBorder?->id ?? ($existingPending['border_id'] ?? null);
                        $pendingList[$pIdx]['border_name'] = $segBorder?->name ?? ($existingPending['border_name'] ?? null);
                        $pendingList[$pIdx]['notes'] = $this->mergeItemNotes($existingPending['notes'] ?? null, $segNotes);
                        $updatedExisting = true;
                        break;
                    }
                }
                if (! $updatedExisting) {
                    $pendingList[] = [
                        'flavor_ids' => $newFlavorIds,
                        'flavor_names' => $segFlavors->pluck('name')->all(),
                        'border_id' => $segBorder?->id,
                        'border_name' => $segBorder?->name,
                        'quantity' => $segQty,
                        'notes' => $segNotes,
                    ];
                }
                $cart['pending_pizzas'] = $pendingList;
            } else {
                // Store has flavors but no PizzaSize configured: use flavor real base_price
                $flavor = $segFlavors->first();
                $unitPrice = (float) ($flavor->base_price ?: 59.90);
                $matchedItems[] = [
                    'type' => 'product',
                    'product_id' => null,
                    'flavor_id' => $flavor->id,
                    'name' => 'Pizza '.$segFlavors->pluck('name')->implode(' / '),
                    'quantity' => $segQty,
                    'unit_price' => $unitPrice,
                    'subtotal' => round($unitPrice * $segQty, 2),
                    'notes' => $segNotes,
                ];
            }
        }

        // Consume remembered size once pizzas in this turn have been added
        if ($matchedItems !== []) {
            $cart['selected_size_id'] = null;
        }

        // Sync backwards-compatible pending_pizza pointer
        $cart['pending_pizza'] = ! empty($cart['pending_pizzas']) ? $cart['pending_pizzas'][0] : null;

        // Remember standalone size choice (e.g. customer replied "Grande" before naming flavors on the next message)
        if (
            ! $skipItemParsing
            && ! $anyMatchedFlavors
            && $matchedItems === []
            && empty($cart['pending_pizzas'])
            && empty($cart['pending_flavor_choice'])
            && $sizes->isNotEmpty()
        ) {
            $standaloneSize = $this->matchPizzaSize($workingNorm, $sizes, false);
            if ($standaloneSize) {
                $cart['selected_size_id'] = $standaloneSize->id;
            }
        }

        if (! $skipItemParsing && ! $anyMatchedFlavors && $matchedBorder && ! empty($cart['items'])) {
            // Attach border to the last pizza in cart if customer replies "com borda de catupiry"
            for ($i = count($cart['items']) - 1; $i >= 0; $i--) {
                if (($cart['items'][$i]['type'] ?? '') === 'pizza' && empty($cart['items'][$i]['border_id'])) {
                    $pizzaSize = $sizes->firstWhere('id', $cart['items'][$i]['pizza_size_id'] ?? null);
                    if (! ($pizzaSize?->is_special_broto_rule)) {
                        $borderPrice = (float) $matchedBorder->price;
                        $cart['items'][$i]['border_id'] = $matchedBorder->id;
                        $cart['items'][$i]['border_name'] = $matchedBorder->name;
                        $cart['items'][$i]['unit_price'] = round((float) $cart['items'][$i]['unit_price'] + $borderPrice, 2);
                        $cart['items'][$i]['subtotal'] = round($cart['items'][$i]['unit_price'] * (int) $cart['items'][$i]['quantity'], 2);
                        if (! str_contains((string) $cart['items'][$i]['name'], 'Borda')) {
                            $cart['items'][$i]['name'] .= " + Borda {$matchedBorder->name}";
                        }
                        $actionNote = 'border_added';
                        break;
                    }
                }
            }
        }

        // 3c. Smart beverage matcher (works BOTH standalone AND alongside pizzas in the same message!)
        if (! $skipItemParsing) {
            $bevResult = $this->matchBeverageProducts($workingNorm, $products, $matchedProductIds, $defaultQty);
            foreach ($bevResult['items'] as $bevItem) {
                $matchedItems[] = $bevItem;
            }
            if ($bevResult['pending_choice'] !== null) {
                $cart['pending_product_choice'] = $bevResult['pending_choice'];
            }
        }

        // 3c-bis. Secondary keyword match for non-beverage products not matched by exact full name
        $isStreetAddressMessage = (bool) preg_match('/\b(rua|av|avenida|travessa|estrada|alameda|servidao|rodovia|beco|praca|hotel|pousada|condominio)\b/', $workingNorm);
        if (! $skipItemParsing && ! $isStreetAddressMessage && $matchedItems === [] && ! $anyMatchedFlavors && empty($cart['pending_product_choice'])) {
            $keywordMatched = $this->matchProductsByKeywords($workingNorm, $products, $defaultQty, $itemNotes);
            foreach ($keywordMatched as $prodItem) {
                $matchedItems[] = $prodItem;
            }
        }

        // 3d. If customer sent only a follow-up observation/adaptation (e.g. "com palha por cima", "sem cebola"), attach to pending pizza or last pizza
        $followUpNotes = (! $skipItemParsing && ! $anyMatchedFlavors && $matchedItems === [])
            ? $this->extractItemNotes($text, [], $matchedBorder?->name)
            : null;
        if ($followUpNotes !== null) {
            if (! empty($cart['pending_pizzas'])) {
                $lastPendingIdx = count($cart['pending_pizzas']) - 1;
                $cart['pending_pizzas'][$lastPendingIdx]['notes'] = $this->mergeItemNotes($cart['pending_pizzas'][$lastPendingIdx]['notes'] ?? null, $followUpNotes);
                $cart['pending_pizza'] = $cart['pending_pizzas'][0];
            } elseif (! empty($cart['items'])) {
                for ($i = count($cart['items']) - 1; $i >= 0; $i--) {
                    if (($cart['items'][$i]['type'] ?? '') === 'pizza') {
                        $cart['items'][$i]['notes'] = $this->mergeItemNotes($cart['items'][$i]['notes'] ?? null, $followUpNotes);
                        break;
                    }
                }
            }
        }

        // Consolidate identical items extracted within the same message (e.g. 2 identical pizza lines)
        $consolidatedMatched = [];
        foreach ($matchedItems as $newItem) {
            $dupKey = ($newItem['name'] ?? '').'|'.($newItem['notes'] ?? '');
            if (isset($consolidatedMatched[$dupKey])) {
                $nextQty = (int) $consolidatedMatched[$dupKey]['quantity'] + (int) $newItem['quantity'];
                $consolidatedMatched[$dupKey]['quantity'] = $nextQty;
                $consolidatedMatched[$dupKey]['subtotal'] = round((float) $consolidatedMatched[$dupKey]['unit_price'] * $nextQty, 2);
            } else {
                $consolidatedMatched[$dupKey] = $newItem;
            }
        }
        $matchedItems = array_values($consolidatedMatched);

        // Merge newly matched items into draft_cart (and clear cancelled flag once customer adds new items)
        if ($matchedItems !== [] || ! empty($cart['pending_pizzas']) || ! empty($cart['pending_product_choice'])) {
            unset($cart['cart_cancelled_at']);
        }
        $isAdditiveMessage = (bool) preg_match(
            '/\b(mais\s+uma|mais\s+um|mais\s+[1-9]|outra|outro|tambem|tb|tbm|esqueci|faltou|adiciona|adicionar|acrescenta|acrescentar|inclui|incluir|bota|coloca|poe|manda\s+junto|mandar\s+junto|manda\s+mais|quero\s+mais|vou\s+querer\s+mais|aproveita|alem\s+disso|segunda|terceira|e\s+uma|e\s+um|e\s+[1-9]|e\s+mais|pedido\s+extra|pedir\s+outra|pedir\s+outro|pedir\s+mais)\b/',
            $norm
        );
        $isCorrectionMessage = (bool) preg_match(
            '/\b(certo\s+ficou|ficou\s+[234]\s+sabores|na\s+verdade|sao\s+[234]\s+sabores|corrige|corrigir|errado|nao\s+era|troca|trocar|muda|mudar|alterar|altera)\b/',
            $norm
        );

        foreach ($matchedItems as $newItem) {
            $foundIdx = null;
            foreach ($cart['items'] as $idx => $existing) {
                if (($existing['name'] ?? '') === ($newItem['name'] ?? '') && ($existing['notes'] ?? null) === ($newItem['notes'] ?? null)) {
                    $foundIdx = $idx;
                    break;
                }
            }
            if ($foundIdx !== null) {
                if ($isAdditiveMessage && ! $isCorrectionMessage) {
                    $nextQty = (int) ($cart['items'][$foundIdx]['quantity'] ?? 1) + (int) $newItem['quantity'];
                    $cart['items'][$foundIdx]['quantity'] = $nextQty;
                    $cart['items'][$foundIdx]['subtotal'] = round((float) $cart['items'][$foundIdx]['unit_price'] * $nextQty, 2);
                } else {
                    $cart['items'][$foundIdx]['quantity'] = $newItem['quantity'];
                    $cart['items'][$foundIdx]['subtotal'] = round((float) $newItem['unit_price'] * (int) $newItem['quantity'], 2);
                }
                continue;
            }

            // If customer is correcting/restating flavors of their existing pizza (same size, overlapping flavor, no additive cue),
            // replace in place instead of creating duplicate pizzas in the cart!
            if (
                ! $isAdditiveMessage
                && count($matchedItems) === 1
                && ($newItem['type'] ?? '') === 'pizza'
                && count($cart['items']) === 1
                && (($cart['items'][0]['type'] ?? '') === 'pizza')
                && (($cart['items'][0]['pizza_size_id'] ?? null) === ($newItem['pizza_size_id'] ?? null))
                && (
                    $isCorrectionMessage
                    || (! in_array($awaiting, ['payment_method', 'confirm_order'], true) && $this->hasOverlappingPizzaFlavors($cart['items'][0], $newItem))
                )
            ) {
                $cart['items'][0] = $newItem;
                continue;
            }

            $cart['items'][] = $newItem;
        }

        // 4. Detect Delivery vs Pickup (only when not a full cancel)
        if (! $isFullCancel) {
            // Reuse recent closed order modality/address if customer confirms "mesmo/igual/sim" on an extra order
            $recentClosedCtx = $this->getRecentClosedContext($cart);
            if (
                $awaiting === 'delivery_type'
                && $recentClosedCtx !== null
                && ! $deliveryTypeChosen
                && $matchedItems === []
                && preg_match('/^(?:sim|s|mesmo|mesma|igual|mesma\s+coisa|no\s+mesmo|mesmo\s+endereco|mesmo\s+jeito|isso|isso\s+mesmo)\b/', $norm)
                && ! preg_match('/\b(entrega|retirada|retirar|balcao|outro\s+endereco|mudar|trocar)\b/', $norm)
            ) {
                $deliveryType = $recentClosedCtx['delivery_type'] ?? 'pickup';
                $deliveryTypeChosen = true;
                if ($deliveryType === 'pickup') {
                    $deliveryFee = 0.0;
                    $neighborhoodId = null;
                    $neighborhoodName = null;
                } else {
                    $deliveryAddress = $recentClosedCtx['delivery_address'] ?? $deliveryAddress;
                    $neighborhoodId = $recentClosedCtx['neighborhood_id'] ?? $neighborhoodId;
                    $neighborhoodName = $recentClosedCtx['neighborhood_name'] ?? $neighborhoodName;
                    $deliveryFee = (float) ($recentClosedCtx['delivery_fee'] ?? $deliveryFee);
                }
            }

            if (preg_match('/\b(retirada|retirar|balcao|buscar|buscamos|busco|pegar ai|pegar na pizzaria|pegar no local|vamos pegar|vou pegar|pegamos|vou buscar|retiro|retiramos)\b/', $norm) || ($awaiting === 'delivery_type' && $norm === '2')) {
                $deliveryType = 'pickup';
                $deliveryTypeChosen = true;
                $deliveryFee = 0.0;
                $neighborhoodId = null;
                $neighborhoodName = null;
            } elseif (preg_match('/\b(entregar|entrega|delivery|tele|tele-entrega|mandar em casa)\b/', $norm) || ($awaiting === 'delivery_type' && $norm === '1')) {
                $deliveryType = 'delivery';
                $deliveryTypeChosen = true;
            }

            // 5. Match Neighborhood & Street Address (supports plural stem e.g. "Guaritas" -> "Guarita")
            /** @var Collection<int, Neighborhood> $neighborhoods */
            $neighborhoods = $catalog['neighborhoods'];
            foreach ($neighborhoods as $nb) {
                $nbNorm = WhatsAppCatalogContextBuilder::normalize($nb->name);
                if ($nbNorm === '' || mb_strlen($nbNorm) < 3) {
                    continue;
                }
                if (preg_match('/\b'.preg_quote($nbNorm, '/').'s?\b/', $norm)) {
                    $neighborhoodName = $nb->name;
                    $neighborhoodId = $nb->id;
                    $deliveryFee = (float) $nb->delivery_fee;
                    if (! $deliveryTypeChosen) {
                        $deliveryType = 'delivery';
                        $deliveryTypeChosen = true;
                    }
                    break;
                }
            }

            $looksLikeFoodOrQuestion = str_contains($text, '?')
                || (bool) preg_match('/\b(esqueci|pizza|broto|grande|sabor|sabores|coca|refri|refrigerante|agua|suco|cerveja|borda|mais\s+uma|outra|quanto|tempo|demora|rodizio)\b/', $norm);

            if (preg_match('/((?:rua|r\.|av\.?|avenida|travessa|estrada|alameda|servidao|servidão|rodovia|beco|praca|praça|hotel|pousada|condominio|condomínio)\s+[^,\.\!\?\n]+(?:,\s*(?:n[º°]?\s*)?\d+[^,\.\!\?\n]*)?)/iu', $text, $addrMatch)) {
                $deliveryAddress = trim($addrMatch[1]);
                if (! $deliveryTypeChosen) {
                    $deliveryType = 'delivery';
                    $deliveryTypeChosen = true;
                }
            } elseif (preg_match('/\bentregar\s+(?:no|na|em)\s+([^\.\!\?\n]{5,120})/iu', $text, $deliverPlaceMatch)) {
                $deliveryAddress = trim($deliverPlaceMatch[1]);
                if (! $deliveryTypeChosen) {
                    $deliveryType = 'delivery';
                    $deliveryTypeChosen = true;
                }
            } elseif (
                $awaiting === 'address'
                && $matchedItems === []
                && empty($cart['pending_pizzas'])
                && empty($cart['pending_flavor_choice'])
                && empty($cart['pending_product_choice'])
                && ! $isPriceQuestion
                && ! $isWaitTimeQuestion
                && ! $looksLikeFoodOrQuestion
                && mb_strlen(trim($text)) >= 6
                && ! preg_match('/^(nao|não|cancelar|limpar|cardapio|menu|pix|dinheiro|cartao|retirar|retirada)$/u', $norm)
            ) {
                $deliveryAddress = trim($text);
                $deliveryType = 'delivery';
                $deliveryTypeChosen = true;
            }

            if ($deliveryType === 'pickup' || ! $deliveryTypeChosen) {
                $deliveryFee = 0.0;
            }

            // If customer switched from pickup to delivery while pay_on_pickup was chosen, require a valid delivery payment method
            if ($deliveryType === 'delivery' && in_array($paymentMethod, ['pay_on_pickup', 'card_on_delivery'], true)) {
                $paymentMethod = null;
                $paymentMethodChosen = false;
            }

            // 6. Detect Payment Method
            // Rule: Card is ONLY online (Mercado Pago link) OR in-person at pickup counter.
            // Couriers do NOT carry card machines ("sem maquininha na entrega").
            $hasExplicitCash = (bool) preg_match('/\b(dinheiro|especie|troco)\b/', $norm);
            $explicitOnlineCard = (bool) preg_match(
                '/\b(cartao\s+on[\s\-]?line|credito\s+on[\s\-]?line|debito\s+on[\s\-]?line|link\s+de\s+pagamento|pelo\s+link|link\s+do\s+cartao|pagar\s+on[\s\-]?line)\b/',
                $norm
            ) || ($awaiting === 'payment_method' && preg_match('/^(on[\s\-]?line|link|pelo\s+link|cartao\s+on[\s\-]?line)$/', $norm));

            $explicitPayOnPickup = ! $hasExplicitCash && ! $explicitOnlineCard && (
                (bool) preg_match(
                    '/\b(?:pagamento|pagar|pago|pgto|pagto|pg|cartao|credito|debito)\s+(?:em\s+(?:cartao|credito|debito)\s+)?(?:na\s+retirada|no\s+balcao|retirada|balcao|presencial|ai)\b|\b(?:pagamento|pagar|pago|pgto|pagto|pg)\s+presencial\b|\b(?:na\s+retirada|no\s+balcao)\s+(?:no\s+)?(?:cartao|credito|debito|pix)\b|\b(retirada\s+presencial|pagamento\s+presencial|pagar\s+presencial)\b/',
                    $norm
                ) || ($deliveryType === 'pickup' && (
                    preg_match('/\b(pagar\s+na\s+hora|pago\s+na\s+hora|pagamento\s+na\s+hora|presencial|pago\s+ai|pagar\s+ai)\b/', $norm)
                    || ($awaiting === 'payment_method' && (
                        preg_match('/\b(na\s+retirada|no\s+balcao|na\s+hora)\b/', $norm)
                        || $norm === '3'
                    ))
                ))
            );

            $explicitCardOnDelivery = (bool) preg_match(
                '/\b(cartao\s+na\s+entrega|debito\s+na\s+entrega|credito\s+na\s+entrega|maquininha|pagar\s+no\s+cartao\s+na\s+entrega|cartao\s+(?:pro|para\s+o|com\s+o)\s+motoboy)\b/',
                $norm
            );

            $genericCardMention = (bool) preg_match('/\b(cartao|credito|debito)\b/', $norm);

            if ($explicitPayOnPickup) {
                $deliveryType = 'pickup';
                $deliveryTypeChosen = true;
                $deliveryFee = 0.0;
                $neighborhoodId = null;
                $neighborhoodName = null;
                $paymentMethod = 'pay_on_pickup';
                $paymentMethodChosen = true;
            } elseif ($explicitCardOnDelivery && $deliveryType !== 'pickup') {
                $actionNote = 'card_on_delivery_unavailable';
            } elseif (preg_match('/\b(pix)\b/', $norm) || ($awaiting === 'payment_method' && $norm === '1')) {
                $paymentMethod = 'pix';
                $paymentMethodChosen = true;
            } elseif (
                preg_match('/\b(dinheiro|especie|troco)\b/', $norm)
                || ($awaiting === 'payment_method' && $deliveryType !== 'pickup' && $norm === '3')
            ) {
                $paymentMethod = 'cash';
                $paymentMethodChosen = true;
                if (preg_match('/troco\s*(?:para|pra|p\/)?\s*r?\$?\s*(\d+(?:[.,]\d{1,2})?)/i', $text, $changeMatch)) {
                    $cart['change_for'] = (float) str_replace(',', '.', $changeMatch[1]);
                }
            } elseif ($explicitOnlineCard || ($awaiting === 'payment_method' && $norm === '2')) {
                $paymentMethod = 'credit_card';
                $paymentMethodChosen = true;
            } elseif ($genericCardMention) {
                if ($deliveryType === 'pickup') {
                    // Ambiguous on pickup: could be in-person card at counter OR online card link -> clarify before locking!
                    $paymentMethod = null;
                    $paymentMethodChosen = false;
                    $actionNote = 'clarify_pickup_card_mode';
                } else {
                    $paymentMethod = 'credit_card';
                    $paymentMethodChosen = true;
                }
            }
        }

        // 7. Detect Coupon Code
        $subtotal = collect($cart['items'])->sum(fn ($i) => (float) ($i['subtotal'] ?? 0));
        /** @var Collection<int, Coupon> $coupons */
        $coupons = $catalog['coupons'];
        foreach ($coupons as $cp) {
            $cpNorm = WhatsAppCatalogContextBuilder::normalize($cp->code);
            if ($cpNorm !== '' && preg_match('/\b'.preg_quote($cpNorm, '/').'\b/', $norm)) {
                $cart['coupon_code'] = $cp->code;
                break;
            }
        }

        $discount = 0.0;
        if (! empty($cart['coupon_code'])) {
            $activeCoupon = $coupons->first(fn (Coupon $c) => strcasecmp($c->code, (string) $cart['coupon_code']) === 0);
            if ($activeCoupon && $subtotal >= (float) $activeCoupon->min_order_amount) {
                if ($activeCoupon->discount_type === 'percentage') {
                    $discount = round($subtotal * ((float) $activeCoupon->discount_value / 100), 2);
                } elseif ($activeCoupon->discount_type === 'fixed') {
                    $discount = min($subtotal, (float) $activeCoupon->discount_value);
                } elseif ($activeCoupon->discount_type === 'free_shipping') {
                    $deliveryFee = 0.0;
                }
            }
        }

        $cart['subtotal'] = round($subtotal, 2);
        $cart['delivery_fee'] = round($deliveryFee, 2);
        $cart['discount'] = round($discount, 2);
        $cart['total'] = max(0.0, round($subtotal - $discount + $deliveryFee, 2));
        $cart['delivery_type_chosen'] = $deliveryTypeChosen;
        $cart['payment_method_chosen'] = $paymentMethodChosen;
        $cart['neighborhood_id'] = $neighborhoodId;

        // 8. Determine Primary Intent
        $deliveryOrPaymentChanged = ($deliveryType !== $initialDeliveryType)
            || ($deliveryAddress !== $initialDeliveryAddress)
            || ($paymentMethod !== $initialPaymentMethod);
        $isShortYes = (bool) preg_match('/^(sim|s|ok|okay|isso|isso mesmo|pode|pode sim|beleza|blz|confirma|fechou|show|bora|perfeito|tudo certo|certinho)$/', $norm);
        $isFlexibleConfirmYes = $actionNote === null
            && ! $deliveryOrPaymentChanged
            && ! $isAdditiveMessage
            && $matchedItems === []
            && empty($cart['pending_pizzas'])
            && empty($cart['pending_flavor_choice'])
            && empty($cart['pending_product_choice'])
            && ! str_contains($text, '?')
            && ! preg_match('/\b(nao|mas|so que|espera|troca|muda|altera|cancela|esqueci|mais uma|outra|duplica|borda|tira|remove|quanto|tempo|demora)\b/', $norm)
            && (bool) preg_match('/^(sim|s|ok|isso|pode|beleza|blz|perfeito|tudo certo|certinho|fechou|show|bora|manda|manda ver)\b/', $norm);
        $isProceedCheckout = (bool) preg_match('/^(nao|so isso|e so isso|somente isso|nada mais|finalizar|fechar|encerrar|pode finalizar)$/', $norm);
        $isPassiveThanks = (bool) preg_match('/^(obrigad[oa]|muito obrigad[oa]|valeu|vlw|ok|okay|blz|beleza|show|ta bom|combinado|fico no aguardo|obrigad[oa]\s+fico\s+no\s+aguardo|ok\s+obrigad[oa]|perfeito\s+obrigad[oa])[\!\.]*$/', $norm);

        $rejectedUnavailableFlavors = array_values(array_unique(array_filter($rejectedUnavailableFlavors)));
        $cart['last_unavailable_flavors'] = $rejectedUnavailableFlavors;

        $recentClosedCtx = $this->getRecentClosedContext($cart);
        $justClosedSecondsAgo = false;
        if ($recentClosedCtx !== null && ! empty($recentClosedCtx['closed_at'])) {
            try {
                $justClosedSecondsAgo = \Carbon\Carbon::parse((string) $recentClosedCtx['closed_at'])->diffInSeconds(now()) <= 120;
            } catch (\Throwable) {
                $justClosedSecondsAgo = false;
            }
        }

        $hasRecentOrderForThanks = false;
        if (empty($cart['items']) && $matchedItems === [] && empty($cart['pending_pizzas']) && $isPassiveThanks && ! empty($conversation->last_order_id)) {
            $hasRecentOrderForThanks = Order::where('id', $conversation->last_order_id)
                ->where('created_at', '>=', now()->subHours(4))
                ->exists();
        }

        $intent = 'general';
        $canConfirmOnShortYes = ! empty($cart['items']) && $awaiting === 'confirm_order' && $actionNote === null && ! $deliveryOrPaymentChanged;
        if (
            empty($cart['items'])
            && $justClosedSecondsAgo
            && preg_match('/^(sim|confirmo|confirmar|confirmado|fechado|pode confirmar)$/', $norm)
        ) {
            $intent = 'already_confirmed_recent';
        } elseif ($hasRecentOrderForThanks) {
            $intent = 'post_order_thanks';
        } elseif ($actionNote === 'preorder_time_invalid') {
            $intent = 'preorder_time_invalid';
        } elseif ($actionNote === 'keep_active_order') {
            $intent = 'keep_active_order';
        } elseif ($actionNote === 'cancel_active_order_handoff') {
            $intent = 'cancel_active_order_handoff';
        } elseif ($actionNote === 'recent_order_already_cancelled') {
            $intent = 'recent_order_already_cancelled';
        } elseif ($actionNote === 'cart_cleared_with_recent') {
            $intent = 'cart_cleared_with_recent';
        } elseif ($actionNote === 'cart_cleared') {
            $intent = 'cart_cleared';
        } elseif ($actionNote === 'item_removed') {
            $intent = 'item_removed';
        } elseif ($actionNote === 'ask_wait_time') {
            $intent = 'ask_wait_time';
        } elseif ($actionNote === 'ask_rodizio_alacarte') {
            $intent = 'ask_rodizio_alacarte';
        } elseif ($actionNote === 'start_extra_order') {
            $intent = 'start_extra_order';
        } elseif ($actionNote === 'clarify_pickup_card_mode') {
            $intent = 'clarify_pickup_card_mode';
        } elseif ($actionNote === 'price_inquiry') {
            $intent = 'price_inquiry';
        } elseif ($actionNote === 'card_on_delivery_unavailable') {
            $intent = 'card_on_delivery_unavailable';
        } elseif (in_array($actionNote, ['border_added', 'item_duplicated'], true)) {
            $intent = 'add_items';
        } elseif (
            (preg_match('/\b(confirmar|confirmo|fechar pedido|pode fechar|pode mandar|fechado|confirmado|enviar para a cozinha)\b/', $norm)
                && ! $isAdditiveMessage
                && ! $deliveryOrPaymentChanged
                && $matchedItems === [])
            || ($canConfirmOnShortYes && ($isShortYes || $isFlexibleConfirmYes))
        ) {
            $intent = 'confirm_order';
        } elseif ($rejectedUnavailableFlavors !== [] && $matchedItems === [] && empty($cart['pending_pizza'])) {
            $intent = 'unavailable_flavor';
        } elseif (! empty($cart['pending_flavor_choice'])) {
            $intent = 'need_flavor_choice';
        } elseif (! empty($cart['pending_product_choice'])) {
            $intent = 'need_product_choice';
        } elseif (! empty($cart['pending_pizza']) && $matchedItems === []) {
            $intent = 'need_pizza_size';
        } elseif ($matchedItems !== [] || in_array($actionNote, ['border_added', 'item_duplicated', 'product_choice_resolved', 'flavor_choice_resolved'], true)) {
            $intent = 'add_items';
        } elseif ($isProceedCheckout && ! empty($cart['items'])) {
            $intent = 'proceed_checkout';
        } elseif (preg_match('/\b(sabores|sabor|pizzas)\b/', $norm) && ! preg_match('/\b(quero|manda|me ve)\b/', $norm)) {
            $intent = 'ask_flavors';
        } elseif (preg_match('/\b(cardapio|menu|preco|valor|tabela|opcoes|o que voces tem)\b/', $norm)) {
            $intent = 'ask_menu';
        } elseif (preg_match('/\b(taxa|entrega|bairro|demora|tempo|frete)\b/', $norm) && empty($cart['items'])) {
            $intent = 'ask_delivery';
        } elseif (preg_match('/\b(cupom|desconto|promo|promocao)\b/', $norm)) {
            $intent = 'ask_promotions';
        } elseif (preg_match('/\b(pix|pagar|pagamento|cartao|dinheiro)\b/', $norm) && empty($cart['items'])) {
            $intent = 'ask_payment';
        }

        // Compute next awaiting stage for smooth guided replies
        $nextAwaiting = $this->computeNextAwaitingStage(
            cart: $cart,
            deliveryType: $deliveryType,
            deliveryAddress: $deliveryAddress,
            paymentMethod: $paymentMethod,
            customerName: $customerName,
            customerPhone: $customerPhone
        );
        $cart['awaiting'] = $nextAwaiting;

        $updatePayload = [
            'draft_cart' => $cart,
            'delivery_type' => $deliveryType ?: 'delivery',
            'delivery_address' => $deliveryAddress,
            'neighborhood_name' => $neighborhoodName,
            'delivery_fee' => $deliveryFee,
            'payment_method' => $paymentMethod ?: 'pix',
        ];
        if (
            $conversation->status === 'order_closed'
            && ($matchedItems !== [] || ! empty($cart['pending_pizzas']) || ! empty($cart['pending_flavor_choice']) || ! empty($cart['pending_product_choice']) || $actionNote === 'start_extra_order')
        ) {
            $updatePayload['status'] = 'bot_attending';
        }
        if ($customerName !== '' && $customerName !== $conversation->customer_name) {
            $updatePayload['customer_name'] = $customerName;
        }
        if ($customerPhone !== '' && $customerPhone !== $conversation->customer_phone) {
            $updatePayload['customer_phone'] = $customerPhone;
        }

        $conversation->update($updatePayload);

        return [
            'intent' => $intent,
            'action_note' => $actionNote,
            'matched_items' => $matchedItems,
            'unavailable_flavors' => $rejectedUnavailableFlavors,
            'cart' => $cart,
        ];
    }

    /**
     * @param  array<string, mixed>  $cart
     */
    private function computeNextAwaitingStage(
        array $cart,
        ?string $deliveryType,
        ?string $deliveryAddress,
        ?string $paymentMethod,
        ?string $customerName = null,
        ?string $customerPhone = null
    ): ?string {
        if (! empty($cart['pending_flavor_choice'])) {
            return 'flavor_choice';
        }
        if (! empty($cart['pending_product_choice'])) {
            return 'product_choice';
        }
        if (! empty($cart['pending_pizza']) || ! empty($cart['pending_pizzas'])) {
            return 'pizza_size';
        }
        if (empty($cart['items'])) {
            return null;
        }
        if (! empty($cart['is_preorder']) && empty($cart['scheduled_for'])) {
            return 'preorder_time';
        }
        if (! ($cart['delivery_type_chosen'] ?? false)) {
            return 'delivery_type';
        }
        if ($deliveryType !== 'pickup' && empty($deliveryAddress)) {
            return 'address';
        }
        if (! ($cart['payment_method_chosen'] ?? false) || empty($paymentMethod)) {
            return 'payment_method';
        }
        if ($this->isSuspiciousCustomerName($customerName)) {
            return 'customer_name';
        }
        if (! empty($cart['is_preorder']) && $this->isInvalidOrLidPhone($customerPhone)) {
            return 'customer_phone';
        }

        return 'confirm_order';
    }

    /**
     * Detects empty, generic, emoji-only, numeric/code or gibberish WhatsApp profile names
     * so Maya asks for the customer's real name before finalizing the order.
     */
    public function isSuspiciousCustomerName(?string $name): bool
    {
        $trimmed = trim((string) $name);
        if ($trimmed === '') {
            return true;
        }

        $lower = mb_strtolower($trimmed, 'UTF-8');
        $genericPlaceholders = [
            'cliente',
            'cliente whatsapp',
            'cliente instagram',
            'cliente facebook',
            'cliente tiktok',
            'sem nome',
            'desconhecido',
            'usuario',
            'usuário',
            'user',
            'visitante',
            'whatsapp',
            'anonimo',
            'anônimo',
            'admin',
            'teste',
            'test',
        ];
        if (in_array($lower, $genericPlaceholders, true)) {
            return true;
        }

        // Contains emojis or pictographic symbols
        if (preg_match('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}]/u', $trimmed)) {
            return true;
        }

        // Contains digits/codes (e.g. phone numbers, IDs, user_123, #445)
        if (preg_match('/\d/', $trimmed)) {
            return true;
        }

        // Must contain at least 2 real letters and mostly letters/spaces/hyphens/apostrophes
        $lettersOnly = preg_replace('/[^\p{L}]/u', '', $trimmed) ?? '';
        if (mb_strlen($lettersOnly, 'UTF-8') < 2) {
            return true;
        }

        $nonNameChars = preg_replace('/[\p{L}\s\.\-\']/u', '', $trimmed) ?? '';
        if ($nonNameChars !== '') {
            return true;
        }

        // Repeated identical character junk like "aaaa", "xxx"
        if (preg_match('/^(.)\1{2,}$/u', mb_strtolower($lettersOnly, 'UTF-8'))) {
            return true;
        }

        return false;
    }

    private function hasMissingOrderFields(AiConversation $conversation, ?array $catalog = null): bool
    {
        $cart = is_array($conversation->draft_cart) ? $conversation->draft_cart : [];
        if (! empty($cart['pending_flavor_choice']) || ! empty($cart['pending_product_choice']) || ! empty($cart['pending_pizza']) || ! empty($cart['pending_pizzas'])) {
            return true;
        }
        $availability = is_array($catalog['availability'] ?? null) ? $catalog['availability'] : [];
        $isPreorder = ! empty($cart['is_preorder']) || (
            (! ($availability['is_store_open'] ?? true) || ! ($availability['is_within_opening_hours'] ?? true))
            && (bool) ($availability['allow_preorder_when_closed'] ?? false)
        );
        if ($isPreorder && empty($cart['scheduled_for'])) {
            return true;
        }
        if (! ($cart['delivery_type_chosen'] ?? false)) {
            return true;
        }
        if (($conversation->delivery_type ?: 'delivery') === 'delivery' && empty($conversation->delivery_address)) {
            return true;
        }
        if (! ($cart['payment_method_chosen'] ?? false)) {
            return true;
        }
        if ($this->isSuspiciousCustomerName($conversation->customer_name)) {
            return true;
        }
        if ($isPreorder && $this->isInvalidOrLidPhone($conversation->customer_phone)) {
            return true;
        }

        return false;
    }

    /**
     * Generates a contextual AI reply using optional external LLM (OpenAI / Gemini if configured)
     * or the deterministic guided Catalog-Aware order state machine.
     *
     * @param  array<string, mixed>|null  $catalog
     */
    public function generateAiReply(AiConversation $conversation, string $userMessage, array $parseResult, ?array $catalog = null): string
    {
        $catalog ??= $this->catalog()->load();
        $settings = $catalog['settings'];
        $storeName = $settings?->store_name ?? 'Pedido Feito';
        $agentName = $conversation->channel === 'google_business'
            ? 'Kleber'
            : ($settings?->whatsapp_ai_agent_name ?? 'Bia');

        $cart = $parseResult['cart'];
        $intent = $parseResult['intent'];
        $unavailableRequested = array_values(array_unique((array) ($parseResult['unavailable_flavors'] ?? $cart['last_unavailable_flavors'] ?? [])));

        if ($intent === 'unavailable_flavor' && $unavailableRequested !== []) {
            return $this->formatUnavailableFlavorsReply(
                unavailableNames: $unavailableRequested,
                catalog: $catalog,
                removedBeforeConfirm: false,
                hasRemainingCartItems: ! empty($cart['items'])
            );
        }

        // Deterministic replies for cart cancellation, targeted item removal, wait time, rodízio,
        // extra order start, pickup card clarification, and exact price quotes so an external LLM
        // can NEVER hallucinate stale items or lie about removing a pizza!
        $firstName = $this->firstName($conversation->customer_name);
        $nameComma = $firstName !== '' ? ", {$firstName}" : '';
        $nameSpace = $firstName !== '' ? " {$firstName}" : '';

        if ($intent === 'already_confirmed_recent') {
            $recentCode = (string) (($cart['last_closed_context']['short_code'] ?? '') ?: '');
            $codeTxt = $recentCode !== '' ? " *#{$recentCode}*" : '';

            return "Já tá anotado sim{$nameComma}! Seu pedido{$codeTxt} já tá encaminhado 🍕";
        }

        if ($intent === 'post_order_thanks') {
            $recentOrder = ! empty($conversation->last_order_id) ? Order::find($conversation->last_order_id) : null;
            if ($recentOrder && in_array((string) $recentOrder->status, [Order::STATUS_PENDING, Order::STATUS_ACCEPTED, Order::STATUS_PREPARING, Order::STATUS_AWAITING_PAYMENT], true)) {
                return "Por nada{$nameComma}! Assim que sair do forno eu te aviso por aqui 🍕";
            }

            return "Por nada{$nameComma}! Qualquer coisa é só chamar por aqui 😊";
        }

        if ($intent === 'start_extra_order') {
            return "Claro{$nameComma}! Pode me dizer qual pizza ou bebida você quer que eu já anoto esse pedido extra 🍕";
        }

        if ($intent === 'ask_wait_time') {
            return $this->buildWaitTimeReply($conversation, $catalog);
        }

        if ($intent === 'ask_rodizio_alacarte') {
            $minFlavorPrice = $catalog['flavors']->min('base_price');
            $priceHint = $minFlavorPrice ? ' a partir de *R$ '.number_format((float) $minFlavorPrice, 2, ',', '.').'*' : '';
            $sizeNames = $catalog['sizes']->pluck('name')->implode(' e ');
            $sizesHint = $sizeNames !== '' ? ", nos tamanhos {$sizeNames}" : '';
            $linkLine = $this->shouldIncludeMenuLink($cart, true, false)
                ? "\nCardápio: {$catalog['menu_url']}"
                : '';
            if ($linkLine !== '') {
                $this->markMenuLinkSent($conversation);
            }

            return "Trabalhamos apenas *à la carte* (não temos rodízio) 🍕 As pizzas saem{$priceHint}{$sizesHint}.{$linkLine}\nQuer montar algum pedido?";
        }

        if ($intent === 'clarify_pickup_card_mode') {
            return "Vai passar o cartão *na retirada* (no balcão) ou prefere *Cartão Online* (link)?";
        }

        if ($intent === 'preorder_time_invalid') {
            return (string) ($cart['preorder_time_error'] ?? 'Qual horário depois da abertura você prefere deixar pré-reservado?');
        }

        if ($intent === 'keep_active_order') {
            $ctxCode = (string) ($cart['context_order_code'] ?? '');
            $codeTxt = $ctxCode !== '' ? " *#{$ctxCode}*" : '';

            return "Fica tranquilo{$nameComma}! Seu pedido{$codeTxt} continua confirmado normalmente na cozinha 🍕";
        }

        if ($intent === 'cancel_active_order_handoff') {
            $ctxCode = (string) ($cart['context_order_code'] ?? '');
            $codeTxt = $ctxCode !== '' ? " *#{$ctxCode}*" : '';

            return "Entendi{$nameComma}! Como o pedido{$codeTxt} já foi registrado no sistema, chamei agora mesmo um atendente nosso para verificar e cancelar/estornar certinho pra você 🙌";
        }

        if ($intent === 'recent_order_already_cancelled') {
            $ctxCode = (string) ($cart['context_order_code'] ?? '');
            $codeTxt = $ctxCode !== '' ? " *#{$ctxCode}*" : '';

            return "Oi{$nameComma}! Vi aqui que o pedido{$codeTxt} já consta como cancelado no sistema 👍 Se quiser montar outro, é só me chamar!";
        }

        if ($intent === 'cart_cleared_with_recent') {
            $ctxCode = (string) ($cart['context_order_code'] ?? '');
            $codeTxt = $ctxCode !== '' ? " (*#{$ctxCode}*)" : '';

            return "Pronto{$nameComma}! Zerei o rascunho novo aqui do chat. O seu pedido já pago{$codeTxt} continua confirmado normalmente na cozinha 🍕";
        }

        if ($intent === 'cart_cleared') {
            return "Pronto{$nameComma}! Cancelei e zerei tudo por aqui. Se quiser montar outro pedido, é só mandar os sabores e o tamanho 🍕";
        }

        if ($intent === 'item_removed') {
            if (empty($cart['items']) && empty($cart['pending_pizzas'])) {
                return 'Removi! O que você vai querer no lugar?';
            }

            return "Atualizei seu pedido ✅\n\n".$this->buildGuidedPromptForNextStep($conversation, $catalog, false);
        }

        if ($intent === 'price_inquiry') {
            return $this->buildPriceInquiryReply($conversation, $userMessage, $catalog);
        }

        if ($intent === 'card_on_delivery_unavailable') {
            return "Nosso motoboy *não leva maquininha* na entrega 🛵\n"
                ."Pra entrega pode ser:\n"
                ."*1* — PIX Online\n"
                ."*2* — Cartão Online (link)\n"
                ."*3* — Dinheiro na Entrega\n"
                .'Ou no cartão presencial na *retirada no balcão*. Qual prefere?';
        }

        if ($intent === 'need_flavor_choice' && ! empty($cart['pending_flavor_choice'])) {
            return $this->buildFlavorChoiceReply($conversation, $cart, $catalog);
        }

        if ($intent === 'need_product_choice' && ! empty($cart['pending_product_choice'])) {
            return $this->buildProductChoiceReply($conversation, $cart);
        }

        if ($intent === 'need_pizza_size' && ! empty($cart['pending_pizza'])) {
            $pendingList = (array) ($cart['pending_pizzas'] ?? [$cart['pending_pizza']]);
            $sizesList = $catalog['sizes']->values()->map(function (PizzaSize $s, int $i) {
                $flavorWord = (int) $s->max_flavors === 1 ? 'sabor' : 'sabores';

                return '*'.($i + 1)."* — {$s->name} ({$s->slices} fatias, até {$s->max_flavors} {$flavorWord})";
            })->implode("\n");

            if (count($pendingList) > 1) {
                $pendingLines = collect($pendingList)->map(function (array $p): string {
                    $q = max(1, (int) ($p['quantity'] ?? 1));
                    $fl = implode(' / ', (array) ($p['flavor_names'] ?? []));

                    return "• {$q}x *{$fl}*";
                })->implode("\n");

                return "Anotei as pizzas!\n{$pendingLines}\nQual tamanho você quer pra elas?\n{$sizesList}";
            }

            $flavorsLabel = implode(' + ', (array) ($cart['pending_pizza']['flavor_names'] ?? []));
            $pendingNote = trim((string) ($cart['pending_pizza']['notes'] ?? ''));
            $notePreview = $pendingNote !== '' ? " _({$pendingNote})_" : '';

            $prefix = ! empty($cart['items'])
                ? "Anotei também *{$flavorsLabel}*{$notePreview}! 🍕 Qual tamanho?"
                : "Anotei *{$flavorsLabel}*{$notePreview}! 🍕 Qual tamanho prefere?";

            return "{$prefix}\n{$sizesList}";
        }

        if (in_array($parseResult['action_note'] ?? null, ['flavor_choice_resolved', 'product_choice_resolved', 'item_duplicated'], true) && ! empty($cart['items'])) {
            return $this->buildGuidedPromptForNextStep($conversation, $catalog, true);
        }

        // Always render the exact deterministic Order Confirmation Card before final confirmation
        // so the customer explicitly reviews every pizza, flavors, total, modality, and payment.
        if (($cart['awaiting'] ?? null) === 'confirm_order' && ! empty($cart['items'])) {
            return $this->buildGuidedPromptForNextStep($conversation, $catalog, false);
        }

        // Always render the exact numbered payment menu (no card machine on delivery; pay-on-pickup on counter)
        if (
            ($cart['awaiting'] ?? null) === 'payment_method'
            && ! empty($cart['items'])
            && ! str_contains($userMessage, '?')
            && in_array($intent, ['general', 'add_items', 'proceed_checkout'], true)
        ) {
            return $this->buildGuidedPromptForNextStep($conversation, $catalog, $intent === 'add_items');
        }

        // Optional External LLM Call via Platform Master Key (zero-config) or Tenant BYOK + Monthly Quota
        $gateway = app(PlatformAiGateway::class);
        $externalReply = $this->callExternalLlmViaGateway($gateway, $settings, $conversation, $userMessage, $storeName, $agentName, $catalog);
        if ($externalReply !== null) {
            if (! empty($catalog['menu_url']) && str_contains($externalReply, (string) $catalog['menu_url'])) {
                $this->markMenuLinkSent($conversation);
            }
            if ($unavailableRequested !== [] && ! preg_match('/em falta|indispon|esgotad|acabou/iu', $externalReply)) {
                $warning = $this->formatUnavailableFlavorsInlineWarning($unavailableRequested);

                return "{$warning}\n\n{$externalReply}";
            }

            return $externalReply;
        }

        if ($intent === 'add_items' || $intent === 'proceed_checkout') {
            $baseReply = $this->buildGuidedPromptForNextStep($conversation, $catalog, $intent === 'add_items');
            if ($unavailableRequested !== []) {
                return $this->formatUnavailableFlavorsInlineWarning($unavailableRequested)."\n\n{$baseReply}";
            }

            return $baseReply;
        }

        if ($intent === 'ask_flavors') {
            /** @var Collection<int, PizzaFlavor> $flavors */
            $flavors = $catalog['flavors'];
            /** @var Collection<int, PizzaFlavor> $unavailableFlavors */
            $unavailableFlavors = $catalog['unavailable_flavors'] ?? collect();
            $topFlavors = $flavors->take(12)->map(fn (PizzaFlavor $f) => "• *{$f->name}* (R$ ".number_format((float) $f->base_price, 2, ',', '.').')')->implode("\n");
            $unavailableNotice = $unavailableFlavors->isNotEmpty()
                ? "\n\n⚠️ Em falta hoje: ".$unavailableFlavors->pluck('name')->implode(', ')
                : '';
            $this->markMenuLinkSent($conversation);

            return "🍕 *Alguns dos nossos sabores:*\n{$topFlavors}{$unavailableNotice}\n\n"
                ."Cardápio completo: {$catalog['menu_url']}\n"
                .'É só me dizer o tamanho e os sabores que já anoto!';
        }

        if ($intent === 'ask_menu') {
            $this->markMenuLinkSent($conversation);

            return "Oi{$nameSpace}! 😊 Aqui tá nosso cardápio completo com todos os sabores e valores:\n{$catalog['menu_url']}\n\nPode pedir por lá ou me mandar aqui mesmo o tamanho e os sabores 🍕";
        }

        if ($intent === 'ask_delivery') {
            return $this->buildWaitTimeReply($conversation, $catalog);
        }

        if ($intent === 'ask_promotions') {
            $activeCoupon = $catalog['coupons']->first();
            $cashbackPct = (float) ($settings?->cashback_percentage ?? 5);
            $couponTxt = $activeCoupon
                ? "Temos o cupom *{$activeCoupon->code}* ({$activeCoupon->discount_value}".($activeCoupon->discount_type === 'percentage' ? '%' : ' R$').' OFF)!'
                : 'Temos a Pizza do Dia e promoções no cardápio!';

            return "🎁 {$couponTxt} E todo pedido gera *{$cashbackPct}% de cashback* pra próxima compra. Qual pizza vai querer hoje?";
        }

        if ($intent === 'ask_payment') {
            return "Aceitamos *PIX Online*, *Cartão Online* (link), *Dinheiro na Entrega* e *Pagamento na Retirada* (cartão, PIX ou dinheiro no balcão).\n_(Motoboy não leva maquininha na entrega.)_\n\n"
                .(! empty($cart['items'])
                    ? $this->buildGuidedPromptForNextStep($conversation, $catalog, false)
                    : 'Qual pizza vai querer hoje?');
        }

        if (! empty($cart['items'])) {
            return $this->buildGuidedPromptForNextStep($conversation, $catalog, false);
        }

        $availability = $catalog['availability'];
        if (! ($availability['is_store_open'] ?? true) || ! ($availability['is_within_opening_hours'] ?? true)) {
            return "Oi{$nameSpace}! Ainda estamos fechados agora 😊\nCardápio: {$catalog['menu_url']}";
        }

        $includeMenu = $this->shouldIncludeMenuLink($cart, true, true);
        if ($includeMenu) {
            $this->markMenuLinkSent($conversation);

            return "Oi{$nameSpace}! Tudo bem? 🍕\nPode montar seu pedido aqui comigo ou olhar nosso cardápio:\n{$catalog['menu_url']}\n\nO que vai querer hoje?";
        }

        return "Oi{$nameSpace}! Como posso te ajudar hoje? 🍕";
    }

    /**
     * Formats the live cart summary and asks only the next missing piece of information.
     *
     * @param  array<string, mixed>  $catalog
     */
    private function buildGuidedPromptForNextStep(AiConversation $conversation, array $catalog, bool $itemsJustAdded): string
    {
        $cart = is_array($conversation->draft_cart) ? $conversation->draft_cart : [];
        $items = (array) ($cart['items'] ?? []);
        $firstName = $this->firstName($conversation->customer_name);
        $nameComma = $firstName !== '' ? ", {$firstName}" : '';

        $lines = collect($items)->map(function (array $i): string {
            $noteTxt = ! empty($i['notes']) ? " _({$i['notes']})_" : '';

            return "• {$i['quantity']}x *{$i['name']}*{$noteTxt} — R$ ".number_format((float) ($i['subtotal'] ?? 0), 2, ',', '.');
        })->implode("\n");

        $deliveryChosen = (bool) ($cart['delivery_type_chosen'] ?? false);
        $feeLine = '';
        if ($deliveryChosen && $conversation->delivery_type === 'delivery' && (float) ($cart['delivery_fee'] ?? 0) > 0) {
            $feeLine = "\n• Entrega".($conversation->neighborhood_name ? " ({$conversation->neighborhood_name})" : '').' — R$ '.number_format((float) ($cart['delivery_fee'] ?? 0), 2, ',', '.');
        }

        $discLine = (float) ($cart['discount'] ?? 0) > 0
            ? "\n• Cupom ({$cart['coupon_code']}) — -R$ ".number_format((float) $cart['discount'], 2, ',', '.')
            : '';

        $totalValue = $deliveryChosen
            ? (float) ($cart['total'] ?? 0)
            : max(0.0, (float) ($cart['subtotal'] ?? 0) - (float) ($cart['discount'] ?? 0));
        $totalLabel = $deliveryChosen ? 'Total' : 'Subtotal';

        $awaiting = $cart['awaiting'] ?? null;

        if ($awaiting === 'confirm_order') {
            $header = "📋 *Confira seu pedido antes de confirmar:*\n";
        } elseif ($itemsJustAdded) {
            $header = "Anotei{$nameComma}! 🍕\n";
        } else {
            $header = "Seu pedido até agora:\n";
        }

        $summary = "{$header}{$lines}{$feeLine}{$discLine}\n*{$totalLabel}: R$ ".number_format($totalValue, 2, ',', '.').'*';

        if ($awaiting === 'preorder_time') {
            $nextOpen = $catalog['availability']['next_opening'] ?? null;
            $windowNote = $nextOpen
                ? " ({$nextOpen['day_label']} das *{$nextOpen['open_time']} às {$nextOpen['close_time']}*)"
                : '';

            return "{$summary}\n\n🗓️ Pra qual *horário*{$windowNote} você quer deixar sua pré-reserva?";
        }

        if ($awaiting === 'delivery_type') {
            $recentCtx = $this->getRecentClosedContext($cart);
            if ($recentCtx !== null) {
                $prevLabel = ($recentCtx['delivery_type'] ?? '') === 'pickup'
                    ? 'Retirada no balcão'
                    : ('Entrega em '.($recentCtx['delivery_address'] ?: 'mesmo endereço'));

                return "{$summary}\n\nVai ser *{$prevLabel}* igual o outro pedido? (Responda *sim*, *1* Entrega ou *2* Retirada)";
            }

            return "{$summary}\n\nQuer mais alguma pizza ou bebida? Se for só isso, vai ser:\n*1* — Entrega 🛵\n*2* — Retirada no balcão 🏪";
        }

        if ($awaiting === 'address') {
            $nbHint = $catalog['neighborhoods']->take(5)->pluck('name')->implode(', ');

            return "{$summary}\n\n📍 Qual o *endereço com número e bairro*?"
                .($nbHint ? "\n_(Ex.: Rua das Flores, 120 - {$nbHint})_" : '');
        }

        if ($awaiting === 'payment_method') {
            if ($conversation->delivery_type === 'pickup') {
                return "{$summary}\n📍 Retirada no balcão\n\n💳 *Como prefere pagar?*\n"
                    ."*1* — PIX Online\n"
                    ."*2* — Cartão Online (link)\n"
                    .'*3* — Pagamento na Retirada (cartão, PIX ou dinheiro)';
            }

            return "{$summary}\n📍 {$conversation->delivery_address}\n\n💳 *Como prefere pagar?*\n"
                ."*1* — PIX Online\n"
                ."*2* — Cartão Online (link)\n"
                ."*3* — Dinheiro na Entrega (avise se precisa de troco)\n"
                .'_(Motoboy não leva maquininha na entrega.)_';
        }

        if ($awaiting === 'customer_name') {
            return "{$summary}\n\nQual é o seu *nome* pra eu colocar no pedido?";
        }

        if ($awaiting === 'customer_phone') {
            return "{$summary}\n\n📱 Qual seu *celular/WhatsApp com DDD* pra eu confirmar sua pré-reserva certinho?";
        }

        $payLabel = $this->formatPaymentMethodLabel((string) $conversation->payment_method, $cart['change_for'] ?? null, $conversation->delivery_type);
        $addrLabel = $conversation->delivery_type === 'pickup'
            ? 'Retirada no Balcão'
            : ($conversation->delivery_address.($conversation->neighborhood_name ? " ({$conversation->neighborhood_name})" : ''));
        $preorderSummaryLine = ! empty($cart['scheduled_for_label'])
            ? "\n🗓️ Pré-reserva: *{$cart['scheduled_for_label']}*\n👤 {$conversation->customer_name} · 📱 {$conversation->customer_phone}"
            : '';

        return "{$summary}{$preorderSummaryLine}\n"
            ."📍 {$addrLabel} · 💳 {$payLabel}\n\n"
            .'Tudo certinho? Responda *SIM* pra confirmar (ou me avise se quiser adicionar mais algo)!';
    }

    private function formatPaymentMethodLabel(string $method, mixed $changeFor = null, ?string $deliveryType = null): string
    {
        return match ($method) {
            'pix' => 'PIX Online',
            'credit_card' => 'Cartão Online (Link Mercado Pago)',
            'pay_on_pickup', 'card_on_delivery' => 'Pagamento na Retirada (Presencial no Balcão)',
            'cash' => $changeFor
                ? ($deliveryType === 'pickup' ? 'Dinheiro na Retirada' : 'Dinheiro na Entrega').' (troco para R$ '.number_format((float) $changeFor, 2, ',', '.').')'
                : ($deliveryType === 'pickup' ? 'Dinheiro na Retirada' : 'Dinheiro na Entrega'),
            default => strtoupper($method),
        };
    }

    /**
     * Re-validates all pizza items in draft_cart against live DB availability before order creation.
     * Removes any pizza containing an out-of-stock flavor and returns the unavailable flavor names.
     *
     * @return array<int, string>
     */
    private function pruneUnavailablePizzaItemsFromCart(AiConversation $conversation): array
    {
        $cart = is_array($conversation->draft_cart) ? $conversation->draft_cart : [];
        $items = (array) ($cart['items'] ?? []);
        if ($items === []) {
            return [];
        }

        $allFlavorIds = collect($items)
            ->filter(fn (array $i) => ($i['type'] ?? '') === 'pizza' && ! empty($i['flavor_ids']))
            ->flatMap(fn (array $i) => (array) $i['flavor_ids'])
            ->unique()
            ->values()
            ->all();

        if ($allFlavorIds === []) {
            return [];
        }

        $flavorMap = PizzaFlavor::whereIn('id', $allFlavorIds)->get()->keyBy('id');
        $unavailableNames = [];
        $keptItems = [];

        foreach ($items as $item) {
            $isPizza = ($item['type'] ?? '') === 'pizza' && ! empty($item['flavor_ids']);
            if (! $isPizza) {
                $keptItems[] = $item;
                continue;
            }

            $badNames = [];
            foreach (array_unique((array) $item['flavor_ids']) as $fid) {
                $flavor = $flavorMap->get($fid);
                if (! $flavor || ! $flavor->is_active_delivery) {
                    $badNames[] = $flavor?->name ?? 'Sabor indisponível';
                }
            }

            if ($badNames !== []) {
                $unavailableNames = array_merge($unavailableNames, $badNames);
                continue;
            }

            $keptItems[] = $item;
        }

        $unavailableNames = array_values(array_unique($unavailableNames));
        if ($unavailableNames === []) {
            return [];
        }

        $subtotal = collect($keptItems)->sum(fn (array $i) => (float) ($i['subtotal'] ?? 0));
        $discount = min((float) ($cart['discount'] ?? 0), $subtotal);
        $deliveryFee = $keptItems === [] ? 0.0 : (float) ($cart['delivery_fee'] ?? 0);

        $cart['items'] = $keptItems;
        $cart['subtotal'] = round($subtotal, 2);
        $cart['discount'] = round($discount, 2);
        $cart['delivery_fee'] = round($deliveryFee, 2);
        $cart['total'] = max(0.0, round($subtotal - $discount + $deliveryFee, 2));
        $cart['last_unavailable_flavors'] = $unavailableNames;
        $cart['awaiting'] = $this->computeNextAwaitingStage(
            cart: $cart,
            deliveryType: $conversation->delivery_type,
            deliveryAddress: $conversation->delivery_address,
            paymentMethod: $conversation->payment_method,
            customerName: $conversation->customer_name
        );

        $conversation->update(['draft_cart' => $cart]);

        return $unavailableNames;
    }

    /**
     * @param  array<int, string>  $unavailableNames
     */
    private function formatUnavailableFlavorsInlineWarning(array $unavailableNames): string
    {
        $boldList = collect($unavailableNames)->map(fn (string $n) => "*{$n}*")->implode(', ');

        if (count($unavailableNames) === 1) {
            return "⚠️ O sabor {$boldList} está *em falta* no momento e não foi adicionado ao pedido.";
        }

        return "⚠️ Os sabores {$boldList} estão *em falta* no momento e não foram adicionados ao pedido.";
    }

    /**
     * @param  array<int, string>  $unavailableNames
     * @param  array<string, mixed>  $catalog
     */
    private function formatUnavailableFlavorsReply(
        array $unavailableNames,
        array $catalog,
        bool $removedBeforeConfirm,
        bool $hasRemainingCartItems
    ): string {
        $boldList = collect($unavailableNames)->map(fn (string $n) => "*{$n}*")->implode(', ');
        $singular = count($unavailableNames) === 1;

        $lead = $removedBeforeConfirm
            ? ($singular
                ? "⚠️ Antes de finalizar, o sabor {$boldList} ficou *em falta* no momento e foi removido do seu carrinho 😕"
                : "⚠️ Antes de finalizar, os sabores {$boldList} ficaram *em falta* no momento e foram removidos do seu carrinho 😕")
            : ($singular
                ? "⚠️ Poxa, o sabor {$boldList} está *em falta* no momento e não pode ser incluído no pedido 😕"
                : "⚠️ Poxa, os sabores {$boldList} estão *em falta* no momento e não podem ser incluídos no pedido 😕");

        $suggestions = ($catalog['flavors'] ?? collect())->take(6)->pluck('name')->implode(', ');
        $suggestionLine = $suggestions !== ''
            ? "\n\n🍕 *Alguns sabores disponíveis agora:* {$suggestions}"
            : '';

        $nextLine = $hasRemainingCartItems
            ? "\n\nQual outro sabor você gostaria de escolher no lugar? (Ou responda *CONFIRMAR* se quiser seguir apenas com os demais itens do carrinho.)"
            : "\n\nQual outro sabor você gostaria de escolher?";

        return $lead.$suggestionLine.$nextLine;
    }

    /**
     * Converts the conversation's draft_cart into a real Order and OrderItems in the database.
     * Kept backwards-compatible for direct callers (e.g. createOrderFromChat / tests).
     */
    public function convertConversationToOrder(AiConversation $conversation, array $overrides = []): Order
    {
        return $this->convertConversationToOrderWithPayment(
            $conversation,
            array_merge(['skip_online_payment' => true], $overrides)
        )['order'];
    }

    /**
     * Converts conversation into a real Order, generates Mercado Pago PIX / Checkout Pro +
     * signed payment link when applicable, and returns outbound WhatsApp messages.
     *
     * @param  array<string, mixed>  $overrides
     * @param  array<string, mixed>|null  $catalog
     * @return array{order: Order, messages: array<int, string>, payment_meta: array<string, mixed>}
     */
    public function convertConversationToOrderWithPayment(AiConversation $conversation, array $overrides = [], ?array $catalog = null): array
    {
        $catalog ??= $this->catalog()->load();
        $settings = $catalog['settings'];
        $storeName = $settings?->store_name ?: 'Pedido Feito';

        $customerName = ! empty($overrides['customer_name']) ? $overrides['customer_name'] : ($conversation->customer_name ?: 'Cliente Omnichannel');
        $rawPhone = ! empty($overrides['customer_phone']) ? $overrides['customer_phone'] : ($conversation->customer_phone ?: '51999998888');
        $customerPhone = preg_replace('/\D+/', '', (string) $rawPhone) ?: '51999998888';
        $deliveryType = $conversation->delivery_type === 'pickup' ? 'pickup' : 'delivery';
        $deliveryAddress = ! empty($overrides['delivery_address'])
            ? $overrides['delivery_address']
            : ($deliveryType === 'pickup' ? 'Retirada no Balcão' : ($conversation->delivery_address ?: 'Endereço a confirmar'));

        $customer = Customer::firstOrCreate(
            ['phone' => $customerPhone],
            ['name' => $customerName]
        );

        $cart = is_array($conversation->draft_cart) ? $conversation->draft_cart : [];
        $items = (array) ($cart['items'] ?? []);

        // Backwards compatibility for manual "Convert to Order" from dashboard on empty draft
        if ($items === []) {
            $product = null;
            if (! empty($overrides['item_name'])) {
                $product = Product::where('name', 'like', '%'.$overrides['item_name'].'%')->first();
            }
            if (! $product) {
                $product = Product::where('is_active_delivery', true)->first();
            }
            if (! $product) {
                $product = Product::create([
                    'name' => 'Pizza Grande Calabresa Especial',
                    'price' => 59.90,
                    'category' => 'Pizzas',
                    'is_active_delivery' => true,
                    'is_active_pos' => true,
                    'show_on_digital_menu' => true,
                ]);
            }
            $unitPrice = (float) ($product->promotional_price ?: $product->price);
            $items = [[
                'type' => 'product',
                'product_id' => $product->id,
                'name' => $product->name,
                'quantity' => 1,
                'unit_price' => $unitPrice,
                'subtotal' => $unitPrice,
            ]];
        }

        $paymentMethod = (string) ($overrides['payment_method'] ?? $conversation->payment_method ?? 'pix');
        $skipOnlinePayment = (bool) ($overrides['skip_online_payment'] ?? false);
        $hasOnlineGateway = ! $skipOnlinePayment && $this->paymentGateway()->hasConfiguredAccessToken();
        $isOnlinePayment = in_array($paymentMethod, ['pix', 'credit_card'], true) && $hasOnlineGateway;

        $deliveryFee = $deliveryType === 'pickup' ? 0.0 : (float) ($cart['delivery_fee'] ?? $conversation->delivery_fee ?? 0.0);
        $discount = (float) ($cart['discount'] ?? 0.0);
        $neighborhoodId = $cart['neighborhood_id'] ?? null;
        $openRegisterId = CashRegister::where('status', 'open')->latest('opened_at')->value('id');

        $channelSourceMap = [
            'whatsapp' => 'whatsapp_ai',
            'instagram' => 'instagram_ai',
            'facebook' => 'facebook_ai',
            'google_business' => 'google_ai',
        ];
        $sourceChannel = $channelSourceMap[$conversation->channel] ?? 'whatsapp_ai';

        $scheduledForCarbon = null;
        if (! empty($cart['scheduled_for'])) {
            try {
                $scheduledForCarbon = \Carbon\Carbon::parse((string) $cart['scheduled_for']);
            } catch (\Throwable) {
                $scheduledForCarbon = null;
            }
        }

        $orderNotesParts = [];
        if ($scheduledForCarbon !== null) {
            $orderNotesParts[] = '🕒 PRÉ-RESERVA para '.$scheduledForCarbon->format('d/m H:i');
        }
        if ($paymentMethod === 'cash' && ! empty($cart['change_for'])) {
            $orderNotesParts[] = ($deliveryType === 'pickup' ? 'Retirada — ' : '').'Troco para R$ '.number_format((float) $cart['change_for'], 2, ',', '.');
        } elseif ($paymentMethod === 'pay_on_pickup' || ($paymentMethod === 'card_on_delivery' && $deliveryType === 'pickup')) {
            $orderNotesParts[] = 'Pagamento: Na retirada (presencial no balcão)';
        } elseif ($paymentMethod === 'cash') {
            $orderNotesParts[] = $deliveryType === 'pickup'
                ? 'Pagamento: Dinheiro na retirada'
                : 'Pagamento: Dinheiro na entrega';
        }
        $orderNotes = $orderNotesParts !== [] ? implode(' | ', $orderNotesParts) : null;

        /** @var Order $order */
        $order = DB::transaction(function () use (
            $isOnlinePayment,
            $deliveryType,
            $customerName,
            $customerPhone,
            $customer,
            $deliveryAddress,
            $neighborhoodId,
            $deliveryFee,
            $discount,
            $cart,
            $sourceChannel,
            $openRegisterId,
            $orderNotes,
            $items,
            $conversation,
            $scheduledForCarbon
        ): Order {
            $order = new Order;
            $order->forceFill([
                'status' => $isOnlinePayment ? Order::STATUS_AWAITING_PAYMENT : Order::STATUS_PENDING,
                'type' => $deliveryType,
                'cash_register_id' => $openRegisterId,
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'customer_id' => $customer->id,
                'neighborhood_id' => $deliveryType === 'delivery' ? $neighborhoodId : null,
                'delivery_address' => $deliveryAddress,
                'delivery_fee' => $deliveryFee,
                'discount_amount' => (int) round($discount * 100),
                'coupon_code' => $cart['coupon_code'] ?? null,
                'total_amount' => 0,
                'short_code' => strtoupper(Str::random(5)),
                'source_channel' => $sourceChannel,
                'scheduled_for' => $scheduledForCarbon,
                'notes' => $orderNotes,
            ]);
            $order->save();

            $computedSubtotal = 0.0;

            foreach ($items as $item) {
                $qty = max(1, (int) ($item['quantity'] ?? 1));
                $isPizza = ($item['type'] ?? '') === 'pizza'
                    && ! empty($item['pizza_size_id'])
                    && ! empty($item['flavor_ids']);

                if ($isPizza) {
                    $flavorIds = array_values(array_unique((array) $item['flavor_ids']));
                    $selectedFlavorModels = PizzaFlavor::whereIn('id', $flavorIds)->get()->keyBy('id');
                    $unavailableInOrder = collect($flavorIds)
                        ->map(fn ($id) => $selectedFlavorModels->get($id))
                        ->filter(fn (?PizzaFlavor $f) => ! $f || ! $f->is_active_delivery)
                        ->map(fn (?PizzaFlavor $f) => $f?->name ?? 'Sabor indisponível')
                        ->values();

                    if ($unavailableInOrder->isNotEmpty()) {
                        throw new \InvalidArgumentException(
                            'Sabor em falta no momento: '.$unavailableInOrder->implode(', ').'.'
                        );
                    }

                    $unitPrice = $this->pizzaPricing()->calculateItemPrice((string) $item['pizza_size_id'], $flavorIds);
                    $notes = isset($item['notes']) ? trim((string) $item['notes']) : null;

                    if (! empty($item['border_id'])) {
                        $borderProd = Product::find($item['border_id']);
                        $sizeModel = PizzaSize::find($item['pizza_size_id']);
                        if ($borderProd && ! ($sizeModel?->is_special_broto_rule)) {
                            $unitPrice += (float) $borderProd->price;
                            if (! $notes || ! str_contains(mb_strtolower($notes), 'borda:')) {
                                $notes = $notes ? "Borda: {$borderProd->name} | {$notes}" : "Borda: {$borderProd->name}";
                            }
                        }
                    }

                    $lineSubtotal = round($unitPrice * $qty, 2);
                    $computedSubtotal += $lineSubtotal;

                    $orderItem = OrderItem::create([
                        'order_id' => $order->id,
                        'pizza_size_id' => $item['pizza_size_id'],
                        'quantity' => $qty,
                        'unit_price' => $unitPrice,
                        'subtotal' => $lineSubtotal,
                        'type' => 'pizza',
                        'description' => $item['name'] ?? null,
                        'notes' => $notes,
                    ]);

                    $fraction = '1/'.count($flavorIds);
                    $attach = [];
                    foreach ($flavorIds as $fid) {
                        $attach[$fid] = [
                            'id' => Str::uuid()->toString(),
                            'fraction' => $fraction,
                        ];
                    }
                    $orderItem->flavors()->attach($attach);
                } else {
                    $productId = $item['product_id'] ?? Product::where('is_active_delivery', true)->value('id');
                    $unitPrice = (float) ($item['unit_price'] ?? 0);
                    if ($unitPrice <= 0 && $productId) {
                        $prod = Product::find($productId);
                        $unitPrice = (float) ($prod?->promotional_price ?: $prod?->price ?: 0);
                    }
                    $lineSubtotal = round($unitPrice * $qty, 2);
                    $computedSubtotal += $lineSubtotal;

                    OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $productId,
                        'quantity' => $qty,
                        'unit_price' => $unitPrice,
                        'subtotal' => $lineSubtotal,
                        'type' => 'product',
                        'description' => $item['name'] ?? 'Item do Cardápio',
                        'notes' => ! empty($item['notes'])
                            ? (string) $item['notes']
                            : "Fechado via IA ({$conversation->channel})",
                    ]);
                }
            }

            $totalAmount = max(0.0, round($computedSubtotal - $discount + $deliveryFee, 2));
            $order->forceFill(['total_amount' => $totalAmount])->save();

            return $order;
        });

        // Reset cart items after closing the order so a subsequent order starts fresh,
        // while keeping last_closed_context so extra orders reuse modality/address smoothly
        $conversation->update([
            'customer_id' => $customer->id,
            'customer_name' => $customerName,
            'customer_phone' => $customerPhone,
            'delivery_address' => null,
            'neighborhood_name' => null,
            'delivery_fee' => 0.0,
            'draft_cart' => [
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
                'menu_link_sent_at' => $cart['menu_link_sent_at'] ?? null,
                'last_closed_context' => [
                    'order_id' => $order->id,
                    'short_code' => $order->short_code,
                    'closed_at' => now()->toIso8601String(),
                    'delivery_type' => $deliveryType,
                    'delivery_address' => $deliveryType === 'delivery' ? $deliveryAddress : null,
                    'neighborhood_id' => $deliveryType === 'delivery' ? $neighborhoodId : null,
                    'neighborhood_name' => $deliveryType === 'delivery' ? $conversation->neighborhood_name : null,
                    'delivery_fee' => $deliveryType === 'delivery' ? $deliveryFee : 0.0,
                    'payment_method' => $paymentMethod,
                ],
            ],
            'status' => 'order_closed',
            'last_order_id' => $order->id,
            'last_message_at' => now(),
        ]);

        $slug = app(TenantContext::class)->tenant()?->slug ?: 'sresralucchese';
        $signedPaymentUrl = URL::temporarySignedRoute('public.order.pay', now()->addHours(24), [
            'storeSlug' => $slug,
            'order' => $order->id,
        ]);

        $paymentMeta = [
            'payment_url' => $signedPaymentUrl,
            'pix_qr_code' => null,
            'checkout_url' => null,
        ];

        $messages = [];
        $totalFormatted = number_format((float) $order->total_amount, 2, ',', '.');
        $payLabel = $this->formatPaymentMethodLabel($paymentMethod, $cart['change_for'] ?? null, $deliveryType);

        $preorderHeaderLine = $scheduledForCarbon !== null
            ? "\n🗓️ *Pré-reserva:* {$scheduledForCarbon->format('d/m')} às *{$scheduledForCarbon->format('H:i')}*"
            : '';

        if ($isOnlinePayment) {
            if ($paymentMethod === 'pix') {
                $pixResult = $this->paymentGateway()->createPixPayment($order, 'cliente@pedidofeito.tech', (float) $order->total_amount);
                $qrCode = $pixResult['data']['qr_code'] ?? null;
                $paymentMeta['pix_qr_code'] = $qrCode;

                $messages[] = "🧾 *Pedido #{$order->short_code}* registrado! (*R$ {$totalFormatted}* · PIX Online){$preorderHeaderLine}\n"
                    ."Assim que confirmar o pagamento, já entra certinho na programação da cozinha 🍕\n\n"
                    ."🔗 Pagar e acompanhar:\n{$signedPaymentUrl}"
                    .($qrCode ? "\n\n👇 *PIX Copia e Cola* na próxima mensagem:" : '');

                if ($qrCode) {
                    $messages[] = (string) $qrCode;
                }
            } else {
                $prefResult = $this->paymentGateway()->createCheckoutPreference($order, $signedPaymentUrl);
                $checkoutUrl = $prefResult['data']['init_point'] ?? null;
                $paymentMeta['checkout_url'] = $checkoutUrl;

                $messages[] = "🧾 *Pedido #{$order->short_code}* registrado! (*R$ {$totalFormatted}* · Cartão Online){$preorderHeaderLine}\n"
                    ."Assim que aprovar o pagamento, já entra certinho na programação da cozinha 🍕\n\n"
                    ."💳 Pagar e acompanhar:\n{$signedPaymentUrl}";
            }
        } else {
            // Offline payment (Cash / Pay on pickup) or store without online gateway -> straight to Kanban/KDS/Thermal Printer
            try {
                $this->printQueue()->enqueueKitchenTicket($order);
            } catch (\Throwable $e) {
                Log::warning("Failed to enqueue kitchen ticket for WhatsApp order #{$order->id}: ".$e->getMessage());
            }

            try {
                event(new OrderCreated(
                    orderId: $order->id,
                    status: 'pending',
                    type: $deliveryType,
                    shortCode: $order->short_code,
                    tableId: null,
                ));
            } catch (\Throwable) {
                // Broadcast optional in local/test
            }

            if ($scheduledForCarbon !== null) {
                $messages[] = "✅ *Pré-reserva #{$order->short_code} confirmada!* 🎉\n"
                    ."🗓️ Agendada para *{$scheduledForCarbon->format('d/m')} às {$scheduledForCarbon->format('H:i')}* na *{$storeName}* (*R$ {$totalFormatted}* · {$payLabel}).\n\n"
                    ."🔗 Acompanhe:\n{$signedPaymentUrl}";
            } else {
                $wait = $this->estimateQueueWaitRange($deliveryType, $settings);
                $messages[] = "✅ *Pedido #{$order->short_code} confirmado!* 🎉\n"
                    ."Já foi pra cozinha da *{$storeName}* (*R$ {$totalFormatted}* · {$payLabel}).\n"
                    ."Previsão agora: *{$wait['min']} a {$wait['max']} min* 🍕\n\n"
                    ."🔗 Acompanhe ao vivo:\n{$signedPaymentUrl}";
            }
        }

        return [
            'order' => $order->fresh(['items.flavors', 'items.pizzaSize', 'items.product']),
            'messages' => $messages,
            'payment_meta' => $paymentMeta,
        ];
    }

    private function extractQuantity(string $norm, bool $pizzaOnly = false): int
    {
        // Strip non-quantity numbers such as "2 sabores", "4 queijos", "8 fatias", "2 litros", "1/2"
        $cleaned = preg_replace([
            '/\b1\/[234]\b/',
            '/\b\d+\s*(?:sabores?|fatias?|queijos?|litros?|l|ml|g|kg|reais?)\b/',
            '/\b(?:dois|duas|tres|quatro)\s+(?:sabores?|fatias?|queijos?)\b/',
        ], ' ', $norm) ?? $norm;
        if ($pizzaOnly) {
            // Strip beverage quantities ("e 2 refri lata", "e 3 cervejas") so they never multiply the pizza count!
            $cleaned = preg_replace('/\b(?:[1-9]\s*x?|dois|duas|tres)\s*(?:refris?|refrigerantes?|cocas?|guaranas?|cervejas?|sucos?|aguas?|garrafas?|latas?|latoes?|long\s*necks?)\b/', ' ', $cleaned) ?? $cleaned;
        }
        $cleaned = trim(preg_replace('/\s+/', ' ', $cleaned) ?? $cleaned);

        $unitPattern = $pizzaOnly
            ? '(?:x|pizzas?|brotos?|brotinhos?|grandes?|medias?|familias?|gigantes?|inteiras?|pequenas?)'
            : '(?:x|pizzas?|brotos?|brotinhos?|grandes?|medias?|familias?|gigantes?|inteiras?|pequenas?|combos?|refris?|refri|cocas?|unidades?|garrafas?|latas?)';

        if (preg_match('/\b([2-9])\s*'.$unitPattern.'\b/', $cleaned, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/\b(?:duas|dois)\s+'.$unitPattern.'\b/', $cleaned)) {
            return 2;
        }
        if (preg_match('/\btres\s+'.$unitPattern.'\b/', $cleaned)) {
            return 3;
        }
        if (preg_match('/^([2-9])\s+[a-z]/', $cleaned, $m)) {
            return (int) $m[1];
        }

        return 1;
    }

    /**
     * Splits a multi-pizza WhatsApp message into independent per-pizza text segments
     * (e.g. "1 pizza grande - 2 sabores: Filé, Camarão \n 1 pizza broto: Chocolate" -> 2 segments).
     * Each segment preserves both normalized text and raw punctuation (commas/slashes/newlines)
     * so compound flavor matching never crosses an explicit comma separator ("Camarão, 4 queijos").
     *
     * @param  Collection<int, PizzaSize>  $sizes
     * @return array<int, array{norm: string, raw: string}>
     */
    private function splitPizzaSegments(string $workingNorm, Collection $sizes, string $rawText = '', bool $cartIsEmpty = true): array
    {
        $sizeTerms = [
            'extra grande',
            'brotinhos',
            'brotinho',
            'pequenas',
            'pequena',
            'familias',
            'familia',
            'gigantes',
            'gigante',
            'grandes',
            'grande',
            'inteiras',
            'inteira',
            'brotos',
            'broto',
            'medias',
            'media',
            'meias',
            'meia',
        ];

        foreach ($sizes as $size) {
            $sNorm = WhatsAppCatalogContextBuilder::normalize($size->name);
            if ($sNorm !== '' && mb_strlen($sNorm) >= 3) {
                $sizeTerms[] = $sNorm;
            }
        }

        $sizeTerms = array_values(array_unique($sizeTerms));
        usort($sizeTerms, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));
        $sizeAlt = implode('|', array_map(fn (string $t) => preg_quote($t, '/'), $sizeTerms));

        $qtyPrefix = '(?:(?:[1-9]\s*x?|\buma\b|\bum\b|\bduas\b|\bdois\b|\btres\b)\s+)';
        $anchorPattern = '/(?:'
            .'(?:'.$qtyPrefix.')?(?:'.$sizeAlt.')\s+\bpizzas?\b'
            .'|(?:'.$qtyPrefix.')?\bpizzas?\b(?:\s+(?:'.$sizeAlt.')\b)?'
            .'|'.$qtyPrefix.'(?:'.$sizeAlt.')\b'
            .'|\b(?:e|mais)\s+(?:'.$qtyPrefix.')?(?:'.$sizeAlt.')\b(?:\s+\bpizzas?\b)?'
            .')/';

        // 1. Group multi-line messages separated by blank lines or per-line pizza/size starters
        // (e.g. "Uma filé gorgonzola, camarão 4 queijos, marguerita\n\nMeia chocolate morango"),
        // while keeping bulleted flavor lines ("• Filé...", "- Camarão") and lines right after a ":" header attached.
        if ($rawText !== '' && str_contains($rawText, "\n")) {
            $totalMeiaCount = preg_match_all('/\bmeias?\b/', $workingNorm);
            $rawLines = preg_split('/\r?\n/', $rawText) ?: [];
            $groups = [];
            $currentGroup = [];
            $currentGroupRaw = [];
            $currentLastRaw = '';
            $sawBlankLine = false;

            $nonMeiaSizeTerms = array_values(array_filter($sizeTerms, fn (string $t) => ! in_array($t, ['meia', 'meias'], true)));
            $nonMeiaSizeAlt = implode('|', array_map(fn (string $t) => preg_quote($t, '/'), $nonMeiaSizeTerms));
            $strongLineStarter = '/^(?:(?:e|mais)\s+)?(?:(?:[1-9]\s*x?|uma|um|duas|dois|tres)\s+)?(?:pizzas?'.($nonMeiaSizeAlt !== '' ? '|'.$nonMeiaSizeAlt : '').')\b/';
            $meiaLineStarter = '/^(?:(?:e|mais)\s+)?(?:(?:[1-9]\s*x?|uma|um|duas|dois|tres)\s+)?meias?\b/';

            foreach ($rawLines as $rawLine) {
                $trimmedRaw = trim($rawLine);
                if ($trimmedRaw === '') {
                    $sawBlankLine = true;
                    continue;
                }

                $isBullet = (bool) preg_match('/^[•\-\*▪◦–]\s*/u', $trimmedRaw);
                $lineNorm = WhatsAppCatalogContextBuilder::normalize($trimmedRaw);
                if ($lineNorm === '') {
                    continue;
                }

                $startsStrong = (bool) preg_match($strongLineStarter, $lineNorm);
                $startsMeia = (bool) preg_match($meiaLineStarter, $lineNorm);
                $prevEndedWithColon = str_ends_with($currentLastRaw, ':');

                $shouldStartNewGroup = false;
                if ($currentGroup !== [] && ! $isBullet) {
                    if ($startsStrong) {
                        $shouldStartNewGroup = true;
                    } elseif ($startsMeia && $totalMeiaCount === 1 && ! $prevEndedWithColon) {
                        $shouldStartNewGroup = true;
                    } elseif ($sawBlankLine && ! $prevEndedWithColon) {
                        $shouldStartNewGroup = true;
                    }
                }

                if ($shouldStartNewGroup) {
                    $groups[] = [
                        'norm' => implode(' ', $currentGroup),
                        'raw' => implode("\n", $currentGroupRaw),
                    ];
                    $currentGroup = [$lineNorm];
                    $currentGroupRaw = [$trimmedRaw];
                } else {
                    $currentGroup[] = $lineNorm;
                    $currentGroupRaw[] = $trimmedRaw;
                }

                $currentLastRaw = $trimmedRaw;
                $sawBlankLine = false;
            }

            if ($currentGroup !== []) {
                $groups[] = [
                    'norm' => implode(' ', $currentGroup),
                    'raw' => implode("\n", $currentGroupRaw),
                ];
            }

            if (count($groups) > 1) {
                $expanded = [];
                foreach ($groups as $group) {
                    $inlineParts = $this->splitInlinePizzaAnchors($group['norm'], $anchorPattern);
                    if (count($inlineParts) === 1) {
                        $expanded[] = $group;
                    } else {
                        foreach ($inlineParts as $segNorm) {
                            $expanded[] = ['norm' => $segNorm, 'raw' => $segNorm];
                        }
                    }
                }

                return $expanded !== [] ? $expanded : [['norm' => $workingNorm, 'raw' => $rawText !== '' ? $rawText : $workingNorm]];
            }
        }

        // 2. Single-line or same-block inline anchors (e.g. "1 pizza grande X e 1 broto Y")
        $inlineSegments = $this->splitInlinePizzaAnchors($workingNorm, $anchorPattern);
        if (count($inlineSegments) > 1) {
            return array_map(fn (string $segNorm) => ['norm' => $segNorm, 'raw' => $segNorm], $inlineSegments);
        }

        // 2b. Multi-line explicit quantity + flavor list (e.g. "2 calabresa\n1 mussarela\n1 frango")
        // Excludes "4 queijos" / "5 queijos" / "1/2" fractions so mixed single pizzas stay intact.
        if ($rawText !== '' && str_contains($rawText, "\n")) {
            $nonEmptyRawLines = array_values(array_filter(
                array_map('trim', preg_split('/\r?\n/', $rawText) ?: []),
                fn (string $l) => $l !== ''
            ));
            $qtyStarterRegex = '/^(?:(?:e|mais)\s+)?[1-9]\s*x?\s+(?!queijos?\b|sabores?\b|fatias?\b|litros?\b|\/|\d)[a-z]/';
            $qtyLinesCount = 0;
            foreach ($nonEmptyRawLines as $rl) {
                $rn = WhatsAppCatalogContextBuilder::normalize($rl);
                if (preg_match($qtyStarterRegex, $rn)) {
                    $qtyLinesCount++;
                }
            }
            if ($qtyLinesCount >= 2) {
                $qtyEntries = [];
                foreach ($nonEmptyRawLines as $rl) {
                    $rn = WhatsAppCatalogContextBuilder::normalize($rl);
                    if ($rn === '' || preg_match('/^(sabores?|pizzas?|itens?)$/', $rn)) {
                        continue;
                    }
                    if (preg_match($qtyStarterRegex, $rn) || $qtyEntries === []) {
                        $qtyEntries[] = ['norm' => $rn, 'raw' => $rl];
                    } else {
                        $last = count($qtyEntries) - 1;
                        $qtyEntries[$last]['norm'] .= ' '.$rn;
                        $qtyEntries[$last]['raw'] .= "\n".$rl;
                    }
                }
                if (count($qtyEntries) >= 2) {
                    return $qtyEntries;
                }
            }
        }

        // 3. Fallback: explicit standalone list header ("Sabores\nCalabresa\nMarguerita\nPalmito") on empty cart
        // Bare newline flavor lists WITHOUT a standalone header (e.g. "Camarão\n4 queijos\nfilé com gorgonzola")
        // represent multiple flavors of ONE single pizza, NOT multiple separate pizzas!
        if ($cartIsEmpty && $rawText !== '' && str_contains($rawText, "\n") && ! preg_match('/\b(pizza|'.$sizeAlt.')\b/', $workingNorm)) {
            $nonEmptyRaw = array_values(array_filter(
                array_map('trim', preg_split('/\r?\n/', $rawText) ?: []),
                fn (string $l) => $l !== ''
            ));
            $firstLineNorm = isset($nonEmptyRaw[0]) ? WhatsAppCatalogContextBuilder::normalize($nonEmptyRaw[0]) : '';
            if (preg_match('/^(sabores?|pizzas?|itens?)$/', $firstLineNorm)) {
                $bodyLines = array_slice($nonEmptyRaw, 1);
                $entries = [];
                foreach ($bodyLines as $line) {
                    $ln = WhatsAppCatalogContextBuilder::normalize($line);
                    if ($ln !== '') {
                        $entries[] = ['norm' => $ln, 'raw' => $line];
                    }
                }
                if (count($entries) >= 2) {
                    return $entries;
                }
            }
        }

        return [['norm' => $workingNorm, 'raw' => $rawText !== '' ? $rawText : $workingNorm]];
    }

    /**
     * @return array<int, string>
     */
    private function splitInlinePizzaAnchors(string $workingNorm, string $anchorPattern): array
    {
        if (preg_match_all($anchorPattern, $workingNorm, $matches, PREG_OFFSET_CAPTURE) && count($matches[0]) > 1) {
            $anchors = $matches[0];
            $segments = [];
            $firstOffset = (int) $anchors[0][1];
            if ($firstOffset > 0) {
                $prefix = trim(substr($workingNorm, 0, $firstOffset));
                if ($prefix !== '') {
                    $segments[] = $prefix;
                }
            }

            $count = count($anchors);
            for ($i = 0; $i < $count; $i++) {
                $start = (int) $anchors[$i][1];
                $end = ($i + 1 < $count) ? (int) $anchors[$i + 1][1] : strlen($workingNorm);
                $chunk = trim(substr($workingNorm, $start, $end - $start));
                if ($chunk !== '') {
                    $segments[] = $chunk;
                }
            }

            return $segments !== [] ? $segments : [$workingNorm];
        }

        return [$workingNorm];
    }

    private function extractQuantityNearMatch(string $norm, string $targetNorm, int $fallback): int
    {
        if (preg_match('/\b([1-9])\s*x?\s+'.preg_quote($targetNorm, '/').'/', $norm, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/\b(duas|dois)\s+'.preg_quote($targetNorm, '/').'/', $norm)) {
            return 2;
        }
        if (preg_match('/\b(tres)\s+'.preg_quote($targetNorm, '/').'/', $norm)) {
            return 3;
        }

        return $fallback;
    }

    /**
     * @param  array<int, string>  $matchedFlavorNames
     */
    private function extractItemNotes(string $rawText, array $matchedFlavorNames = [], ?string $matchedBorderName = null): ?string
    {
        $parts = [];

        // 1. Removals & preparation adjustments (sem cebola, tirar azeitona, bem assada, pouco sal...)
        if (preg_match_all('/\b((?:sem|tirar|retirar|pouco|pouca|bem|mal)\s+[\p{L}]{3,20}(?:\s+[\p{L}]{2,15})?)/iu', $rawText, $matches)) {
            foreach ($matches[1] as $m) {
                $clean = trim((string) $m);
                if (! preg_match('/\b(sem\s+taxa|sem\s+troco|bem\s+vind[oa]|bem\s+obrigad[oa])\b/iu', $clean)) {
                    $parts[] = $clean;
                }
            }
        }

        // 2. Additions / custom adaptations for kitchen notes (e.g. "com palha", "com batata palha por cima", "com extra de bacon")
        $normalizedFlavorNames = array_map(
            fn (string $name) => WhatsAppCatalogContextBuilder::normalize($name),
            $matchedFlavorNames
        );
        $normalizedBorder = $matchedBorderName ? WhatsAppCatalogContextBuilder::normalize($matchedBorderName) : '';

        if (preg_match_all('/\b((?:com|c\/|acrescentar|colocar|botar|extra\s+de|adicional\s+de)\s+[\p{L}]{3,20}(?:\s+[\p{L}]{2,15}){0,3})/iu', $rawText, $addMatches)) {
            $nonFoodPattern = '/^(?:com|c\/)\s+(?:borda|pix|cart[aã]o|cr[eé]dito|d[eé]bito|dinheiro|troco|entrega|retirada|taxa|cupom|desconto|cashback|voc[eê]|voce|certeza|calma|urg[eê]ncia|favor|gentileza|tudo|eles|elas|a\s+gente|o\s+pedido|um\s+pedido|uma\s+pizza|duas\s+pizzas)\b/iu';

            foreach ($addMatches[1] as $m) {
                $clean = trim((string) preg_replace('/\b(?:tele|entrega|retirada|broto|grande|media|familia|gigante|pix|cartao|dinheiro)\b.*$/iu', '', (string) $m));
                $clean = trim($clean, " \t\n\r\0\x0B.,;:!?");
                if ($clean === '' || mb_strlen($clean) < 6) {
                    continue;
                }
                if (preg_match($nonFoodPattern, $clean)) {
                    continue;
                }

                $cleanNorm = WhatsAppCatalogContextBuilder::normalize($clean);
                $insideMatchedFlavor = false;
                foreach ($normalizedFlavorNames as $fNorm) {
                    if ($fNorm !== '' && str_contains($fNorm, $cleanNorm)) {
                        $insideMatchedFlavor = true;
                        break;
                    }
                }
                if ($insideMatchedFlavor) {
                    continue;
                }
                if ($normalizedBorder !== '' && str_contains($normalizedBorder, $cleanNorm)) {
                    continue;
                }

                $parts[] = $clean;
            }
        }

        $result = collect($parts)
            ->map(fn (string $s) => trim($s))
            ->filter()
            ->unique(fn (string $s) => WhatsAppCatalogContextBuilder::normalize($s))
            ->implode(', ');

        return $result !== '' ? $result : null;
    }

    private function mergeItemNotes(?string $existing, ?string $incoming): ?string
    {
        $a = trim((string) ($existing ?? ''));
        $b = trim((string) ($incoming ?? ''));
        if ($a === '') {
            return $b !== '' ? $b : null;
        }
        if ($b === '') {
            return $a;
        }
        if (str_contains(WhatsAppCatalogContextBuilder::normalize($a), WhatsAppCatalogContextBuilder::normalize($b))) {
            return $a;
        }

        return "{$a}, {$b}";
    }

    /**
     * @param  Collection<int, PizzaSize>  $sizes
     */
    private function matchPizzaSize(string $norm, Collection $sizes, bool $allowNumericChoice): ?PizzaSize
    {
        if ($allowNumericChoice && preg_match('/^([1-9])$/', $norm, $m)) {
            $idx = (int) $m[1] - 1;
            $byIndex = $sizes->values()->get($idx);
            if ($byIndex) {
                return $byIndex;
            }
        }

        $aliases = [
            'broto' => ['broto', 'brotos', 'brotinho', 'brotinhos', 'pequena', 'pequenas', 'p '],
            'media' => ['media', 'medias', 'm '],
            'grande' => ['grande', 'grandes', 'inteira', 'inteiras', 'g '],
            'familia' => ['familia', 'familias', 'gigante', 'gigantes', 'gg', 'big', 'extra grande'],
            'gigante' => ['gigante', 'gigantes', 'familia', 'familias', 'gg', 'big'],
        ];

        foreach ($sizes->sortByDesc(fn (PizzaSize $s) => mb_strlen($s->name)) as $size) {
            $sizeNorm = WhatsAppCatalogContextBuilder::normalize($size->name);
            if ($sizeNorm !== '' && preg_match('/\b'.preg_quote($sizeNorm, '/').'\b/', $norm)) {
                return $size;
            }
            if ($size->slices && preg_match('/\b'.$size->slices.'\s*fatias?\b/', $norm)) {
                return $size;
            }
            foreach ($aliases as $key => $terms) {
                if (str_contains($sizeNorm, $key)) {
                    foreach ($terms as $term) {
                        $t = trim($term);
                        if ($t !== '' && preg_match('/\b'.preg_quote($t, '/').'\b/', $norm)) {
                            return $size;
                        }
                    }
                }
            }
        }

        // Regional RS synonym: "uma meia" / "mais uma meia" / "meia pizza" / single "meia <sabor>" = Broto (small 6-slice pizza).
        // Never treat half-and-half ("meia calabresa meia 4 queijos", i.e. 2+ occurrences of "meia") as Broto.
        $meiaCount = preg_match_all('/\bmeias?\b/', $norm);
        $isExplicitMeiaSize = (bool) preg_match('/\b(?:uma|um|1|duas|dois|2|tres|3|mais uma|e uma|pizza)\s+meias?\b|\bmeia\s+pizza\b/', $norm)
            || $meiaCount === 1;
        if ($isExplicitMeiaSize && $meiaCount >= 1 && $meiaCount <= 1) {
            $brotoSize = $sizes->first(fn (PizzaSize $s) => $s->is_special_broto_rule || str_contains(WhatsAppCatalogContextBuilder::normalize($s->name), 'broto'));
            if ($brotoSize) {
                return $brotoSize;
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, PizzaFlavor>  $flavors
     * @return Collection<int, PizzaFlavor>
     */
    private function matchPizzaFlavors(string $workingNorm, Collection $flavors, ?string $rawSegment = null): Collection
    {
        // When the raw text separates flavors with commas, semicolons, slashes, or newlines
        // (e.g. "Camarão, 4 queijos e filé com gorgonzola"), match clause-by-clause so a compound
        // flavor like "Camarão ao 4 Queijos" NEVER greedily swallows two flavors across a comma!
        if ($rawSegment !== null && preg_match('/[,;\/\r\n]/', $rawSegment)) {
            $clauses = array_values(array_filter(
                array_map(
                    fn (string $c) => WhatsAppCatalogContextBuilder::normalize($c),
                    preg_split('/[,;\/\r\n]+/', $rawSegment) ?: []
                ),
                fn (string $c) => $c !== ''
            ));

            if (count($clauses) >= 2) {
                $matched = collect();
                foreach ($clauses as $clause) {
                    foreach ($this->matchPizzaFlavorsInClause($clause, $flavors) as $f) {
                        $matched->push($f);
                    }
                }

                if ($matched->isNotEmpty()) {
                    return $matched->unique('id')->values();
                }
            }
        }

        return $this->matchPizzaFlavorsInClause($workingNorm, $flavors);
    }

    /**
     * @param  Collection<int, PizzaFlavor>  $flavors
     * @return Collection<int, PizzaFlavor>
     */
    private function matchPizzaFlavorsInClause(string $clauseNorm, Collection $flavors): Collection
    {
        $matched = collect();
        $remaining = $clauseNorm;

        // Flavors are already ordered longest-name-first in WhatsAppCatalogContextBuilder
        foreach ($flavors as $flavor) {
            $flavorNorm = WhatsAppCatalogContextBuilder::normalize($flavor->name);
            if ($flavorNorm === '' || mb_strlen($flavorNorm) < 3) {
                continue;
            }

            $variants = $this->buildFlavorMatchVariants($flavorNorm);

            foreach ($variants as $variant) {
                if (preg_match('/\b'.preg_quote($variant, '/').'\b/', $remaining)) {
                    $matched->push($flavor);
                    $remaining = trim((string) preg_replace('/\b'.preg_quote($variant, '/').'\b/', ' ', $remaining, 1));
                    break;
                }
            }
        }

        return $matched->unique('id')->values();
    }

    /**
     * Detects whether a new pizza shares flavor identity with an existing single pizza in cart
     * (used to replace in place when the customer corrects flavors instead of duplicating pizzas).
     *
     * @param  array<string, mixed>  $existing
     * @param  array<string, mixed>  $incoming
     */
    private function hasOverlappingPizzaFlavors(array $existing, array $incoming): bool
    {
        $existingIds = (array) ($existing['flavor_ids'] ?? []);
        $incomingIds = (array) ($incoming['flavor_ids'] ?? []);
        if (array_intersect($existingIds, $incomingIds) !== []) {
            return true;
        }

        $existingNames = array_map(
            fn ($n) => WhatsAppCatalogContextBuilder::normalize((string) $n),
            (array) ($existing['flavor_names'] ?? [])
        );
        $incomingNames = array_map(
            fn ($n) => WhatsAppCatalogContextBuilder::normalize((string) $n),
            (array) ($incoming['flavor_names'] ?? [])
        );

        foreach ($existingNames as $eName) {
            foreach ($incomingNames as $iName) {
                if ($eName !== '' && $iName !== '' && (str_contains($eName, $iName) || str_contains($iName, $eName))) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Generates normalized match variants for compound pizza flavor names:
     * - Full numeric <-> Portuguese word swaps (2/dois, 3/tres, 4/quatro, 5/cinco)
     * - Preposition-omitted forms ("filé gorgonzola" -> "Filé com Gorgonzola", "frango catupiry" -> "Frango com Catupiry")
     * - Natural connector swaps ("camarão com 4 queijos" -> "Camarão ao 4 Queijos", "filé e gorgonzola" -> "Filé com Gorgonzola")
     *
     * @return array<int, string>
     */
    private function buildFlavorMatchVariants(string $flavorNorm): array
    {
        $numberSwaps = [
            'dois' => '2',
            'tres' => '3',
            'quatro' => '4',
            'cinco' => '5',
        ];

        $seeds = [$flavorNorm];
        foreach ($numberSwaps as $word => $digit) {
            foreach ($seeds as $seed) {
                if (preg_match('/\b'.$word.'\b/', $seed)) {
                    $seeds[] = (string) preg_replace('/\b'.$word.'\b/', $digit, $seed);
                }
                if (preg_match('/\b'.$digit.'\b/', $seed)) {
                    $seeds[] = (string) preg_replace('/\b'.$digit.'\b/', $word, $seed);
                }
            }
        }
        $seeds = array_values(array_unique($seeds));

        $variants = $seeds;
        foreach ($seeds as $seed) {
            // Swap "ao" <-> "aos" <-> "com" (e.g. "Camarão ao 4 Queijos" <-> "camarao aos 4 queijos" / "camarao com 4 queijos")
            if (preg_match('/\baos?\b/', $seed)) {
                $variants[] = (string) preg_replace('/\baos?\b/', 'aos', $seed);
                $variants[] = (string) preg_replace('/\baos?\b/', 'ao', $seed);
                $variants[] = (string) preg_replace('/\baos?\b/', 'com', $seed);
            }

            // Omit prepositions ("com", "de", "do", "da", "ao", "aos") so "filé gorgonzola", "frango catupiry",
            // "lombo abacaxi", "4 queijos bacon", "strogonoff carne", "camarão 4 queijos" match the exact compound flavor
            if (preg_match('/\b(com|de|do|da|aos?)\b/', $seed)) {
                $stripped = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/\b(com|de|do|da|aos?)\b/', ' ', $seed)));
                $contentWords = array_values(array_filter(explode(' ', $stripped), fn (string $w) => $w !== ''));
                if (count($contentWords) >= 2 && mb_strlen($stripped) >= 6) {
                    $variants[] = $stripped;
                }
            }

            // Allow "com" -> "e" when the right-hand ingredient is a non-standalone garnish/cheese/fruit
            // (e.g. "filé e gorgonzola", "frango e catupiry", "lombo e abacaxi", "chocolate preto e morango")
            if (preg_match('/^(.+?)\s+com\s+(gorgonzola|catupiry|cebola|abacaxi|morango|confete|pacoca|doce de leite)$/', $seed, $m)) {
                $variants[] = trim($m[1]).' e '.trim($m[2]);
            }
        }

        $variants = array_values(array_unique(array_filter($variants)));
        usort($variants, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));

        return $variants;
    }

    /**
     * Detects ambiguous flavor phrases that match 2+ catalog flavors (e.g. "chocolate morango" ->
     * "Chocolate Preto com Morango" vs "Chocolate Branco com Morango", or "strogonoff" -> Carne vs Frango).
     *
     * @param  Collection<int, PizzaFlavor>  $flavors
     * @return Collection<int, PizzaFlavor>
     */
    private function findAmbiguousFlavorCandidates(string $segment, Collection $flavors): Collection
    {
        $patterns = [
            // "chocolate morango" / "chocolate com morango" (without specifying preto/branco)
            ['regex' => '/\bchocolate\b.*\bmorango\b/', 'must_contain' => ['chocolate', 'morango']],
            ['regex' => '/\bchocolate\b.*\babacaxi\b/', 'must_contain' => ['chocolate', 'abacaxi']],
            ['regex' => '/\bchocolate\b.*\bconfete\b/', 'must_contain' => ['chocolate', 'confete']],
            ['regex' => '/\bchocolate\b.*\bpacoca\b/', 'must_contain' => ['chocolate', 'pacoca']],
            ['regex' => '/\bstrogonoff\b/', 'must_contain' => ['strogonoff']],
            ['regex' => '/\bfrango\b/', 'must_contain' => ['frango'], 'exclude_contain' => ['strogonoff']],
            ['regex' => '/\bchocolate\b/', 'must_contain' => ['chocolate'], 'exact_word_max' => 2],
        ];

        foreach ($patterns as $rule) {
            if (! preg_match($rule['regex'], $segment)) {
                continue;
            }

            $candidates = $flavors->filter(function (PizzaFlavor $f) use ($rule): bool {
                $fNorm = WhatsAppCatalogContextBuilder::normalize($f->name);
                foreach ($rule['must_contain'] as $req) {
                    if (! str_contains($fNorm, $req)) {
                        return false;
                    }
                }
                foreach ((array) ($rule['exclude_contain'] ?? []) as $exc) {
                    if (str_contains($fNorm, $exc)) {
                        return false;
                    }
                }
                if (! empty($rule['exact_word_max'])) {
                    $words = array_values(array_filter(explode(' ', $fNorm)));
                    if (count($words) > (int) $rule['exact_word_max']) {
                        return false;
                    }
                }

                return true;
            })->values();

            if ($candidates->isNotEmpty()) {
                return $candidates;
            }
        }

        return collect();
    }

    /**
     * Resolves a customer's reply ("preto", "branco", "carne", "frango", "1", "2") against pending_flavor_choice options.
     *
     * @param  array<int, array<string, mixed>>  $options
     * @param  Collection<int, PizzaFlavor>  $flavors
     */
    private function resolvePendingFlavorChoice(string $norm, array $options, Collection $flavors): ?PizzaFlavor
    {
        if ($options === []) {
            return null;
        }

        if (preg_match('/^([1-9])$/', $norm, $m)) {
            $opt = $options[(int) $m[1] - 1] ?? null;

            return $opt ? $flavors->firstWhere('id', $opt['id'] ?? null) : null;
        }

        foreach ($options as $opt) {
            $optNorm = WhatsAppCatalogContextBuilder::normalize((string) ($opt['name'] ?? ''));
            if ($optNorm === '') {
                continue;
            }
            if (str_contains($norm, $optNorm)) {
                return $flavors->firstWhere('id', $opt['id'] ?? null);
            }
        }

        // Match distinguishing keyword ("preto", "branco", "carne", "frango", "catupiry", "especial")
        $distinguishers = ['preto', 'branco', 'carne', 'frango', 'catupiry', 'especial'];
        foreach ($distinguishers as $kw) {
            if (preg_match('/\b'.$kw.'\b/', $norm)) {
                foreach ($options as $opt) {
                    $optNorm = WhatsAppCatalogContextBuilder::normalize((string) ($opt['name'] ?? ''));
                    if (str_contains($optNorm, $kw)) {
                        return $flavors->firstWhere('id', $opt['id'] ?? null);
                    }
                }
            }
        }

        return null;
    }

    /**
     * Builds a crisp, friendly clarification message showing items already added to cart
     * and asking the customer to pick between the matching flavor variants (e.g. Preto vs Branco).
     *
     * @param  array<string, mixed>  $cart
     * @param  array<string, mixed>  $catalog
     */
    private function buildFlavorChoiceReply(AiConversation $conversation, array $cart, array $catalog): string
    {
        $choice = (array) ($cart['pending_flavor_choice'] ?? []);
        $options = (array) ($choice['options'] ?? []);
        $sizeLabel = ! empty($choice['size_name'])
            ? "Pizza *{$choice['size_name']}*"
            : (! empty($cart['pending_pizzas']) ? 'essa pizza' : 'outra pizza');
        $items = (array) ($cart['items'] ?? []);
        $pendingPizzas = (array) ($cart['pending_pizzas'] ?? []);

        $cartLines = '';
        if ($items !== []) {
            $formattedItems = collect($items)
                ->map(fn (array $i) => "• {$i['quantity']}x *{$i['name']}* — R$ ".number_format((float) ($i['subtotal'] ?? 0), 2, ',', '.'))
                ->implode("\n");
            $cartLines = "Já anotei no seu pedido:\n{$formattedItems}\n\n";
        } elseif ($pendingPizzas !== []) {
            $formattedPending = collect($pendingPizzas)
                ->map(fn (array $p) => '• '.max(1, (int) ($p['quantity'] ?? 1)).'x *'.implode(' / ', (array) ($p['flavor_names'] ?? [])).'*')
                ->implode("\n");
            $cartLines = "Já anotei:\n{$formattedPending}\n\n";
        }

        $optLines = collect($options)->values()->map(function (array $opt, int $idx): string {
            return '*'.($idx + 1)."* — {$opt['name']}";
        })->implode("\n");

        return "{$cartLines}Para a {$sizeLabel}, qual sabor você prefere?\n{$optLines}";
    }

    /**
     * @param  Collection<int, Product>  $borders
     */
    private function matchBorder(string $norm, Collection $borders): ?Product
    {
        if (! str_contains($norm, 'borda')) {
            return null;
        }

        foreach ($borders as $border) {
            $borderNorm = WhatsAppCatalogContextBuilder::normalize($border->name);
            $shortNorm = trim((string) preg_replace('/^borda\s*(?:recheada\s*)?(?:[\-\:]\s*)?(?:de\s+)?/', '', $borderNorm));
            $shortNorm = trim($shortNorm, " \t\n\r\0\x0B-:");
            if ($borderNorm !== '' && str_contains($norm, $borderNorm)) {
                return $border;
            }
            if ($shortNorm !== '' && mb_strlen($shortNorm) >= 4 && str_contains($norm, $shortNorm)) {
                return $border;
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $flavorIds
     * @param  Collection<int, PizzaFlavor>  $flavors
     * @return array<string, mixed>|null
     */
    private function buildPizzaCartItem(
        PizzaSize $size,
        array $flavorIds,
        Collection $flavors,
        ?Product $border,
        int $quantity,
        ?string $notes
    ): ?array {
        $maxFlavors = max(1, (int) ($size->max_flavors ?: 2));
        $limitedIds = array_slice(array_values(array_unique($flavorIds)), 0, $maxFlavors);
        if ($limitedIds === []) {
            return null;
        }

        $flavorNames = collect($limitedIds)
            ->map(fn (string $id) => $flavors->firstWhere('id', $id)?->name)
            ->filter()
            ->values()
            ->all();

        $unitPrice = $this->pizzaPricing()->calculateItemPrice($size->id, $limitedIds);

        $appliedBorder = ($border && ! $size->is_special_broto_rule) ? $border : null;
        if ($appliedBorder) {
            $unitPrice = round($unitPrice + (float) $appliedBorder->price, 2);
        }

        $displayName = 'Pizza '.$size->name.' ('.implode(' / ', $flavorNames).')'
            .($appliedBorder ? " + Borda {$appliedBorder->name}" : '');

        return [
            'type' => 'pizza',
            'pizza_size_id' => $size->id,
            'size_name' => $size->name,
            'flavor_ids' => $limitedIds,
            'flavor_names' => $flavorNames,
            'border_id' => $appliedBorder?->id,
            'border_name' => $appliedBorder?->name,
            'name' => $displayName,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'subtotal' => round($unitPrice * $quantity, 2),
            'notes' => $notes,
        ];
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return array<int, array<string, mixed>>
     */
    private function matchProductsByKeywords(string $workingNorm, Collection $products, int $defaultQty, ?string $itemNotes): array
    {
        $matched = [];
        $stopWords = ['pizza', 'grande', 'media', 'broto', 'refrigerante', 'combo', 'especial', 'artesanal', 'tradicional', 'litro', 'litros', 'lata', 'com', 'sem', 'para'];

        foreach ($products as $prod) {
            $prodNorm = WhatsAppCatalogContextBuilder::normalize($prod->name);
            $keywords = array_values(array_filter(
                preg_split('/[\s\-\/]+/', $prodNorm) ?: [],
                fn (string $w) => mb_strlen($w) >= 4 && ! in_array($w, $stopWords, true)
            ));

            if ($keywords === []) {
                continue;
            }

            $hit = false;
            foreach ($keywords as $kw) {
                if (preg_match('/\b'.preg_quote($kw, '/').'\b/', $workingNorm)) {
                    $hit = true;
                    break;
                }
            }

            if ($hit) {
                $qty = $this->extractQuantityNearMatch($workingNorm, $keywords[0], $defaultQty);
                $unitPrice = ($prod->promotional_price !== null && (float) $prod->promotional_price > 0)
                    ? (float) $prod->promotional_price
                    : (float) $prod->price;

                $matched[] = [
                    'type' => 'product',
                    'product_id' => $prod->id,
                    'name' => $prod->name,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'subtotal' => round($unitPrice * $qty, 2),
                    'notes' => $itemNotes,
                ];
            }
        }

        return $matched;
    }

    /**
     * Handles B2B SaaS commercial qualification when running inside the Pedido Feito HQ workspace.
     */
    private function processIncomingSaasHqMessage(AiConversation $conversation, string $messageText, AiMessage $clientMessage): array
    {
        $parseResult = $this->parseSaasLeadMessage($conversation, $messageText);

        if (! $conversation->ai_enabled || $conversation->status === 'human_takeover') {
            $conversation->update(['last_message_at' => now()]);

            return [
                'client_message' => $clientMessage,
                'bot_message' => null,
                'outbound_messages' => [],
                'conversation' => $conversation->fresh(['messages']),
                'order_created' => null,
                'lead' => $this->syncConversationLead($conversation, $parseResult['profile']),
            ];
        }

        $lead = $this->syncConversationLead($conversation, $parseResult['profile']);
        $replyText = $this->generateSaasAiReply($conversation, $messageText, $parseResult);

        $botMessage = AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'sender' => 'bot',
            'agent_id' => 'maya',
            'content' => $replyText,
            'metadata' => [
                'mode' => 'saas_b2b',
                'intent' => $parseResult['intent'],
                'lead_id' => $lead->id,
            ],
        ]);

        $conversation->update(['last_message_at' => now()]);

        if ($intentTag === 'cancel_active_order_handoff') {
            $this->markHumanTakeoverFromPhone($conversation, 30);
        }

        return [
            'client_message' => $clientMessage,
            'bot_message' => $botMessage,
            'outbound_messages' => [$replyText],
            'conversation' => $conversation->fresh(['messages']),
            'order_created' => null,
            'lead' => $lead,
        ];
    }

    /**
     * Extracts restaurant segment, name, city, monthly volume, and B2B purchase intent from prospect messages.
     *
     * @return array{intent: string, profile: array<string, mixed>, cart: array<string, mixed>}
     */
    public function parseSaasLeadMessage(AiConversation $conversation, string $text): array
    {
        $lower = mb_strtolower($text);
        $cart = is_array($conversation->draft_cart) ? $conversation->draft_cart : [];
        $profile = is_array($cart['lead_profile'] ?? null) ? $cart['lead_profile'] : [
            'restaurant_name' => null,
            'segment' => null,
            'city' => null,
            'monthly_revenue' => null,
            'pain_point' => null,
            'email' => null,
        ];

        $segmentKeywords = [
            'pizzaria' => 'Pizzaria',
            'pizza' => 'Pizzaria',
            'hamburgueria' => 'Hamburgueria',
            'hambúrguer' => 'Hamburgueria',
            'burger' => 'Hamburgueria',
            'sushi' => 'Culinária Japonesa',
            'japonesa' => 'Culinária Japonesa',
            'açaí' => 'Açaiteria',
            'acai' => 'Açaiteria',
            'marmita' => 'Marmitaria',
            'lanchonete' => 'Lanchonete',
            'padaria' => 'Padaria',
            'esfiha' => 'Esfiharia',
            'pastel' => 'Pastelaria',
            'restaurante' => 'Restaurante',
        ];
        foreach ($segmentKeywords as $kw => $label) {
            if (str_contains($lower, $kw)) {
                $profile['segment'] = $label;
                break;
            }
        }

        if (preg_match('/(?:pizzaria|hamburgueria|restaurante|lanchonete|sushi|açaiteria|padaria|loja)\s+([a-zà-ú0-9\s&\.\-]{2,40})/ui', $text, $nameMatch)) {
            $candidate = trim(preg_replace('/\b(em|de|com|que|no|na|e|pago|tenho)\b.*$/iu', '', $nameMatch[0]) ?? '');
            if (mb_strlen($candidate) >= 4) {
                $profile['restaurant_name'] = Str::title($candidate);
            }
        }

        if (preg_match('/([a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,})/i', $text, $emailMatch)) {
            $profile['email'] = strtolower($emailMatch[1]);
        }

        if (preg_match('/\b(?:em|de)\s+([A-ZÀ-Ú][a-zà-ú]+(?:\s+[A-ZÀ-Ú][a-zà-ú]+)?(?:\s*-\s*[A-Z]{2})?)/u', $text, $cityMatch)) {
            $profile['city'] = trim($cityMatch[1]);
        }

        if (preg_match('/(\d{1,3}(?:\.\d{3})*|\d+)\s*(mil|k|pedidos)/iu', $lower, $volMatch)) {
            $profile['monthly_revenue'] = trim($volMatch[0]);
        }

        if (str_contains($lower, 'ifood') || str_contains($lower, '99food') || str_contains($lower, 'rappi') || str_contains($lower, 'taxa') || str_contains($lower, 'comissão')) {
            $profile['pain_point'] = 'Altas taxas de marketplace (27%)';
        }

        $intent = 'qualify_lead';
        if (str_contains($lower, 'preço') || str_contains($lower, 'valor') || str_contains($lower, 'quanto custa') || str_contains($lower, 'plano') || str_contains($lower, 'mensalidade')) {
            $intent = 'ask_price';
        } elseif (str_contains($lower, 'ifood') || str_contains($lower, 'comissão') || str_contains($lower, 'taxa')) {
            $intent = 'ask_ifood_economy';
        } elseif (str_contains($lower, 'testar') || str_contains($lower, 'teste') || str_contains($lower, 'grátis') || str_contains($lower, 'criar conta') || str_contains($lower, 'quero começar')) {
            $intent = 'ready_for_trial';
        } elseif (str_contains($lower, 'demo') || str_contains($lower, 'demonstração') || str_contains($lower, 'reunião') || str_contains($lower, 'funções') || str_contains($lower, 'como funciona')) {
            $intent = 'ask_features';
        }

        $cart['lead_profile'] = $profile;
        $conversation->update(['draft_cart' => $cart]);

        return [
            'intent' => $intent,
            'profile' => $profile,
            'cart' => $cart,
        ];
    }

    public function generateSaasAiReply(AiConversation $conversation, string $userMessage, array $parseResult): string
    {
        $settings = StoreSetting::first();
        $agentName = $settings?->whatsapp_ai_agent_name ?: 'Maya';
        $baseUrl = rtrim((string) config('app.url', 'https://www.pedidofeito.tech'), '/');
        $plansUrl = "{$baseUrl}/planos";

        $profileJson = json_encode($parseResult['profile'] ?? [], JSON_UNESCAPED_UNICODE);
        $systemPrompt = "Você é {$agentName}, consultora comercial B2B do SaaS Pedido Feito 2.0 (Pixirica Tecnologias) no canal {$conversation->channel}. "
            .'Seu objetivo é qualificar donos de restaurantes (nome do restaurante, cidade, volume mensal/dor com iFood), apresentar o Plano Único sem comissão por pedido (R$ 120 até R$ 3.000 de faturamento, 4% até R$ 7.500 e teto fixo de R$ 300/mês) com Cardápio Digital, PDV, Salão, KDS e 11 IAs, e convidar para ativar os 15 dias grátis em '
            ."{$plansUrl}. Perfil já captado: {$profileJson}. Responda em português curto, consultivo e direto para conversão.";

        $llm = app(PlatformAiGateway::class)->simpleChat($systemPrompt, $userMessage, $settings, 260);
        if ($llm['ok'] && ! empty($llm['text'])) {
            return $llm['text'];
        }

        $intent = $parseResult['intent'] ?? 'qualify_lead';
        $profile = $parseResult['profile'] ?? [];
        $name = $conversation->customer_name ?: 'parceiro(a)';
        $restLabel = ! empty($profile['restaurant_name']) ? "da *{$profile['restaurant_name']}*" : 'do seu restaurante';

        if ($intent === 'ready_for_trial') {
            return "Excelente escolha, {$name}! 🚀 Você pode ativar seus *15 dias grátis agora* sem cartão de crédito e já sair com o cardápio próprio, PDV, KDS e as 11 IAs funcionando:\n\n"
                ."👉 {$plansUrl}\n\n"
                .'Se preferir, me envie aqui o *nome do restaurante* e o *e-mail* do gestor que eu já deixo sua conta Trial pronta na hora!';
        }

        if ($intent === 'ask_price') {
            return "No *Pedido Feito 2.0* temos *Plano Único completo com 0% de comissão* por pedido (inclui Cardápio Digital, PDV, Salão, KDS e 11 IAs):\n\n"
                ."• Até R$ 3.000/mês: *R$ 120,00 fixo*\n"
                ."• De R$ 3.000 a R$ 7.500: *apenas 4%*\n"
                ."• Acima de R$ 7.500: *teto fixo de R$ 300,00/mês*\n\n"
                ."E você testa tudo *15 dias grátis* aqui: {$plansUrl}\nQual o nome {$restLabel} e quantos pedidos vocês fazem por dia?";
        }

        if ($intent === 'ask_ifood_economy') {
            return "Sair dos 27% dos marketplaces muda o jogo! 💰 No *Pedido Feito 2.0*, cada R$ 10.000 vendidos no seu cardápio próprio economizam até *R$ 2.700/mês* — e nossa IA ainda atende e recupera clientes no WhatsApp automaticamente.\n\n"
                ."Teste 15 dias grátis e simule sua economia: {$plansUrl}\nMe conta: qual a cidade e especialidade {$restLabel}?";
        }

        if ($intent === 'ask_features') {
            return "O *Pedido Feito 2.0* unifica toda a operação {$restLabel} em 1 só lugar:\n"
                ."• Cardápio Digital 0% comissão (PIX & Cartão direto na sua conta)\n"
                ."• PDV, Mapa de Salão, App Garçom & KDS na cozinha\n"
                ."• 11 Agentes de IA (atendimento WhatsApp 24h, disparos e tráfego pago)\n\n"
                ."Libere seus *15 dias grátis* agora: {$plansUrl}";
        }

        $capturedHint = ! empty($profile['segment']) || ! empty($profile['city'])
            ? 'Já anotei o perfil inicial ('.collect([$profile['restaurant_name'] ?? null, $profile['segment'] ?? null, $profile['city'] ?? null])->filter()->implode(' · ').'). '
            : '';

        return "Olá {$name}! Aqui é a {$agentName} do *Pedido Feito 2.0* 🚀\n\n"
            ."{$capturedHint}Ajudamos restaurantes e pizzarias a faturar no canal próprio com *0% de comissão*, PDV, KDS e 11 IAs no WhatsApp.\n\n"
            ."Quer liberar seu teste grátis de *15 dias* agora ou prefere tirar alguma dúvida sobre valores e migração? Acesse: {$plansUrl}";
    }

    /**
     * Synchronizes an omnichannel B2B conversation with a TrialLead record in the SaaS CRM funnel.
     *
     * @param  array<string, mixed>  $overrides
     */
    public function syncConversationLead(AiConversation $conversation, array $overrides = []): TrialLead
    {
        $profile = is_array($conversation->draft_cart['lead_profile'] ?? null)
            ? $conversation->draft_cart['lead_profile']
            : [];

        $merged = array_merge($profile, array_filter($overrides, fn ($v) => $v !== null && $v !== ''));
        $phoneDigits = preg_replace('/\D+/', '', (string) ($merged['phone'] ?? $conversation->customer_phone ?? ''));

        $lead = TrialLead::where('ai_conversation_id', $conversation->id)->first();
        if (! $lead && $phoneDigits !== '') {
            $lead = TrialLead::where('phone', $phoneDigits)->first();
        }
        if (! $lead && ! empty($merged['email'])) {
            $lead = TrialLead::where('email', strtolower(trim((string) $merged['email'])))->first();
        }

        $restaurantName = trim((string) ($merged['restaurant_name'] ?? ''))
            ?: ($conversation->customer_name ? "Restaurante {$conversation->customer_name}" : 'Lead Omnichannel');

        $payload = [
            'name' => trim((string) ($merged['name'] ?? $conversation->customer_name ?: 'Contato Omnichannel')),
            'restaurant_name' => $restaurantName,
            'segment' => $merged['segment'] ?? null,
            'city' => $merged['city'] ?? null,
            'phone' => $phoneDigits,
            'email' => ! empty($merged['email']) ? strtolower(trim((string) $merged['email'])) : ($lead?->email ?: ''),
            'monthly_revenue' => $merged['monthly_revenue'] ?? $lead?->monthly_revenue,
            'source' => $lead?->source ?: ($conversation->channel ?: 'whatsapp'),
            'status' => $lead?->converted_tenant_id ? 'converted' : ($lead?->status ?: 'qualified'),
            'notes' => $merged['notes'] ?? $merged['pain_point'] ?? $lead?->notes,
            'ai_conversation_id' => $conversation->id,
            'last_contacted_at' => now(),
        ];

        if ($lead) {
            $lead->update($payload);

            return $lead->fresh();
        }

        return TrialLead::create($payload);
    }

    private function formatOpeningHoursSummary(?StoreSetting $settings): string
    {
        $hours = is_array($settings?->opening_hours) ? $settings->opening_hours : [];
        if ($hours === []) {
            return '';
        }

        $dayLabels = [
            'monday' => 'Seg',
            'tuesday' => 'Ter',
            'wednesday' => 'Qua',
            'thursday' => 'Qui',
            'friday' => 'Sex',
            'saturday' => 'Sáb',
            'sunday' => 'Dom',
        ];

        $openDays = [];
        foreach ($dayLabels as $key => $label) {
            $cfg = $hours[$key] ?? null;
            if (! is_array($cfg) || ! empty($cfg['closed'])) {
                continue;
            }
            $open = trim((string) ($cfg['open'] ?? ''));
            $close = trim((string) ($cfg['close'] ?? ''));
            if ($open !== '' && $close !== '') {
                $openDays[] = "• {$label}: {$open} às {$close}";
            }
        }

        return implode("\n", $openDays);
    }

    /**
     * @param  array<string, mixed>  $catalog
     */
    private function callExternalLlmViaGateway(
        PlatformAiGateway $gateway,
        ?StoreSetting $settings,
        AiConversation $conversation,
        string $userMessage,
        string $storeName,
        string $agentName,
        array $catalog
    ): ?string {
        try {
            $catalogPrompt = $this->catalog()->formatLlmCatalogPrompt($catalog);
            $draftCart = is_array($conversation->draft_cart) ? $conversation->draft_cart : [];
            $resetAt = ! empty($draftCart['cart_reset_at']) ? (string) $draftCart['cart_reset_at'] : null;
            $availability = is_array($catalog['availability'] ?? null) ? $catalog['availability'] : [];
            $storeExplicitlyClosed = ! ($availability['is_store_open'] ?? true)
                || ! ($availability['is_within_opening_hours'] ?? true);
            $allowPreorderWhenClosed = (bool) ($availability['allow_preorder_when_closed'] ?? false);

            $cutoff = now()->subHours(4);
            if ($resetAt !== null) {
                try {
                    $parsedReset = \Carbon\Carbon::parse($resetAt);
                    if ($parsedReset->greaterThan($cutoff)) {
                        $cutoff = $parsedReset;
                    }
                } catch (\Throwable) {
                    // Keep 4h cutoff
                }
            }

            $historyQuery = $conversation->messages()
                ->where('created_at', '>=', $cutoff)
                ->latest('created_at')
                ->limit(6);

            $recentHistory = $historyQuery
                ->get()
                ->reverse()
                ->filter(function (AiMessage $m) use ($storeExplicitlyClosed): bool {
                    if ($storeExplicitlyClosed) {
                        return true;
                    }
                    $intentMeta = is_array($m->metadata) ? ($m->metadata['intent'] ?? null) : null;

                    return $intentMeta !== 'store_closed';
                })
                ->map(fn (AiMessage $m) => ($m->sender === 'client' ? 'Cliente' : $agentName).': '.$m->content)
                ->implode("\n");

            $cartJson = json_encode($draftCart, JSON_UNESCAPED_UNICODE);
            $exactTotalBrl = number_format((float) ($draftCart['total'] ?? 0), 2, ',', '.');
            $menuUrl = (string) ($catalog['menu_url'] ?? 'https://www.pedidofeito.tech/menu');
            $isFirstBotTurn = $conversation->messages()->where('sender', 'bot')->where('created_at', '>=', now()->subHours(4))->count() === 0;
            $isGreetingMsg = (bool) preg_match('/^(oi|ola|olá|bom dia|boa tarde|boa noite|opa|eai|e ai|tudo bem|hello|hi)\b/iu', trim($userMessage));
            $mustIncludeMenuLink = empty($draftCart['items']) && $this->shouldIncludeMenuLink($draftCart, $isFirstBotTurn, $isGreetingMsg);
            $needsCustomerName = $this->isSuspiciousCustomerName($conversation->customer_name);
            $firstName = $this->firstName($conversation->customer_name);
            $nameStatus = $needsCustomerName
                ? 'INVÁLIDO/AUSENTE (perfil com código, emoji ou genérico — PEÇA O NOME REAL DO CLIENTE antes de finalizar!)'
                : ($firstName !== '' ? $firstName : 'não informado');
            $unavailableNow = array_values(array_unique((array) ($draftCart['last_unavailable_flavors'] ?? [])));
            $unavailableLine = $unavailableNow !== []
                ? 'SABORES EM FALTA SOLICITADOS PELO CLIENTE AGORA (NÃO FORAM ADICIONADOS AO CARRINHO): '.implode(', ', $unavailableNow)."\n"
                : '';

            $deliveryLabel = ($draftCart['delivery_type_chosen'] ?? false)
                ? ($conversation->delivery_type === 'pickup' ? 'Retirada no balcão' : 'Entrega')
                : 'ainda não escolhido';
            $paymentLabel = ($draftCart['payment_method_chosen'] ?? false)
                ? (string) ($conversation->payment_method ?: 'não definido')
                : 'ainda não escolhido';

            $nextOpeningPhrase = (string) ($availability['next_opening']['natural_phrase'] ?? 'no próximo horário');
            $storeStatusLine = $storeExplicitlyClosed
                ? ($allowPreorderWhenClosed
                    ? "STATUS DA LOJA AGORA: FECHADA (abrindo {$nextOpeningPhrase}) — PRÉ-RESERVA ATIVADA (só conclui com nome real, celular com DDD e horário dentro do turno).\n"
                    : "STATUS DA LOJA AGORA: FECHADA (abrindo {$nextOpeningPhrase}) — PRÉ-RESERVA DESATIVADA (acolha sem dar balde de água fria e convide para a abertura).\n")
                : "STATUS DA LOJA AGORA: ABERTA E RECEBENDO PEDIDOS NORMALMENTE!\n";

            $pickupWait = $this->estimateQueueWaitRange('pickup', $settings);
            $deliveryWait = $this->estimateQueueWaitRange('delivery', $settings);
            $waitLine = "TEMPO REAL DA COZINHA AGORA ({$pickupWait['queue_count']} pedidos na fila): Retirada {$pickupWait['min']} a {$pickupWait['max']} min | Entrega {$deliveryWait['min']} a {$deliveryWait['max']} min.\n";

            $lastOrderLine = '';
            if (! empty($conversation->last_order_id)) {
                $recentOrd = Order::find($conversation->last_order_id);
                if ($recentOrd && $recentOrd->created_at && $recentOrd->created_at->gte(now()->subHours(6))) {
                    $stLabel = OrderNotificationService::formatStatusLabel((string) $recentOrd->status, (string) $recentOrd->type);
                    $lastOrderLine = "ÚLTIMO PEDIDO RECENTE DO CLIENTE: #{$recentOrd->short_code} ({$stLabel}, R$ ".number_format((float) $recentOrd->total_amount, 2, ',', '.').").\n";
                }
            }

            // Build transparent per-flavor price breakdown for items in draft_cart so Maya can answer "Subiu?" / "Por que esse valor?"
            $flavorPriceBreakdownLines = [];
            /** @var Collection<int, PizzaFlavor> $catalogFlavors */
            $catalogFlavors = $catalog['flavors'] ?? collect();
            foreach ((array) ($draftCart['items'] ?? []) as $cartItem) {
                if (($cartItem['type'] ?? '') === 'pizza' && ! empty($cartItem['flavor_ids'])) {
                    $parts = [];
                    foreach ((array) $cartItem['flavor_ids'] as $fid) {
                        $fModel = $catalogFlavors->firstWhere('id', $fid);
                        if ($fModel) {
                            $parts[] = "{$fModel->name} (R$ ".number_format((float) $fModel->base_price, 2, ',', '.').')';
                        }
                    }
                    if ($parts !== []) {
                        $flavorPriceBreakdownLines[] = ($cartItem['name'] ?? 'Pizza').': '.implode(' + ', $parts)
                            .' => cobrado R$ '.number_format((float) ($cartItem['unit_price'] ?? 0), 2, ',', '.');
                    }
                }
            }
            $pricingBreakdownBlock = $flavorPriceBreakdownLines !== []
                ? "DETALHAMENTO DE PREÇO DO CARRINHO (Regra da casa: em pizza com mais de 1 sabor, vale o valor do sabor de maior preço; na Broto vale metade do maior sabor + R$ 5,00):\n- "
                    .implode("\n- ", $flavorPriceBreakdownLines)."\n"
                : '';

            $storeAddress = trim((string) ($settings?->full_address ?? $settings?->address ?? ''));
            $storeAddressLine = $storeAddress !== '' ? "ENDEREÇO FÍSICO DA LOJA (para quem quiser comer no local/salão): {$storeAddress}\n" : '';
            $menuLinkStatusLine = $mustIncludeMenuLink
                ? "LINK DO CARDÁPIO: envie o link {$menuUrl} de forma leve e natural nesta mensagem.\n"
                : "LINK DO CARDÁPIO: JÁ FOI ENVIADO antes — NÃO mande o link de novo a menos que o cliente peça cardápio/sabores.\n";
            $turnContextNote = $isFirstBotTurn
                ? 'PRIMEIRO turno — cumprimente de forma leve e curta (máx 2 linhas).'
                : 'A conversa JÁ está em andamento — NÃO repita "Oi [Nome]! Tudo bem?", "Boa noite!" ou o nome completo da pizzaria; vá direto ao ponto como um humano no WhatsApp.';

            $systemPrompt = "Você é {$agentName}, atendente da {$storeName} no {$conversation->channel}. Fale como uma pessoa real, simpática e direta no WhatsApp — SEM textão, SEM formalidade robótica, SEM repetir o nome completo da pizzaria em toda mensagem.\n"
                .$storeStatusLine
                ."LINK DO CARDÁPIO: {$menuUrl}\n"
                .$storeAddressLine
                ."SALÃO / MODELO DE ATENDIMENTO: trabalhamos APENAS à la carte (NÃO temos rodízio) e o atendimento no salão é por *ordem de chegada* (NÃO precisa reservar mesa).\n"
                .$waitLine
                .$lastOrderLine
                .$menuLinkStatusLine
                ."CATÁLOGO REAL DA LOJA:\n{$catalogPrompt}\n\n"
                ."CARRINHO ATUAL (ÚNICA FONTE DA VERDADE — total exato: R$ {$exactTotalBrl}): {$cartJson}\n"
                .$pricingBreakdownBlock
                .$unavailableLine
                ."PRIMEIRO NOME DO CLIENTE (use só o primeiro nome, nunca sobrenome/handle): {$nameStatus}\n"
                .'ENDEREÇO ATUAL: '.($conversation->delivery_address ?: 'não informado')." | TIPO: {$deliveryLabel} | PAGAMENTO: {$paymentLabel}\n"
                ."CONTEXTO DO TURNO: {$turnContextNote}\n"
                ."REGRAS OBRIGATÓRIAS:\n"
                ."1. TAMANHO E TOM HUMANO: responda em **1 a 3 linhas curtas** (estilo WhatsApp real, caloroso e objetivo), pensando antes de responder e sem textão.\n"
                ."2. O CARRINHO ATUAL é a ÚNICA fonte da verdade. NUNCA diga 'Anotei' ou confirme que adicionou itens se CARRINHO ATUAL.items estiver vazio (`[]`) — peça tamanho/sabor ou confirmação específica. NUNCA invente sabores ou valores.\n"
                ."3. Se o cliente questionar preço ('Subiu?', 'Por que esse valor?'), explique rápido com o DETALHAMENTO DE PREÇO acima (pizza mista cobra pelo maior sabor).\n"
                ."4. Se o cliente disser que vai comer no local / vir aí, acolha com simpatia (informe o endereço se tiver) sem insistir em delivery.\n"
                ."5. NUNCA aceite sabor listado em 'EM FALTA' — avise que está em falta e sugira outro. Adaptações ('sem cebola', 'com palha', 'com gorgonzola') são aceitas normalmente nas observações.\n"
                ."6. Se o cliente pedir mais uma pizza/bebida ('esqueci', 'bota mais uma', 'posso pedir outra?'), acolha com naturalidade — nunca diga que não pode ou que substituiu a anterior.\n"
                ."7. NUNCA diga 'pedido confirmado' ou 'já foi pra cozinha' — só o sistema confirma após o cliente responder SIM.\n"
                ."8. Formatação WhatsApp: negrito com UM asterisco (*texto*), NUNCA dois (**texto**).\n"
                ."9. Vocabulário regional: 'uma meia <sabor>' como 2ª pizza = tamanho *Broto* (6 fatias).\n"
                ."10. Pagamento: *PIX Online*, *Cartão Online*, *Dinheiro na Entrega* e *Pagamento na Retirada* (balcão). Motoboy NÃO leva maquininha na entrega (nunca ofereça 'Cartão na entrega').";

            $res = $gateway->simpleChat(
                systemPrompt: $systemPrompt,
                userMessage: "Histórico recente:\n{$recentHistory}\n\nÚltima mensagem do cliente: {$userMessage}",
                settings: $settings,
                maxTokens: 190
            );

            if (! $res['ok'] || empty($res['text'])) {
                return null;
            }

            // Convert Markdown **bold** to native WhatsApp *bold*
            $reply = (string) preg_replace('/\*\*(.+?)\*\*/s', '*$1*', trim((string) $res['text']));

            if ($mustIncludeMenuLink && $menuUrl !== '' && ! str_contains($reply, $menuUrl)) {
                $reply .= "\nCardápio: {$menuUrl}";
            }

            return $reply;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Extracts a clean, natural first name for warm WhatsApp replies (never full profile name or emojis).
     */
    private function firstName(?string $name): string
    {
        if ($this->isSuspiciousCustomerName($name)) {
            return '';
        }

        $trimmed = trim((string) $name);
        $parts = preg_split('/[\s\-]+/u', $trimmed) ?: [];
        $first = trim((string) ($parts[0] ?? ''));
        if (mb_strlen($first, 'UTF-8') < 2) {
            return '';
        }

        return mb_strtolower($first, 'UTF-8') === $first
            ? mb_convert_case($first, MB_CASE_TITLE, 'UTF-8')
            : $first;
    }

    /**
     * Returns the recent closed order context if the customer placed an order within the last 60 minutes.
     *
     * @param  array<string, mixed>  $cart
     * @return array<string, mixed>|null
     */
    private function getRecentClosedContext(array $cart): ?array
    {
        $ctx = $cart['last_closed_context'] ?? null;
        if (! is_array($ctx) || empty($ctx['closed_at'])) {
            return null;
        }

        try {
            if (\Carbon\Carbon::parse((string) $ctx['closed_at'])->diffInMinutes(now()) <= 60) {
                return $ctx;
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    /**
     * Prevents spamming the digital menu URL on every turn (sends at most once every 6 hours unless requested).
     *
     * @param  array<string, mixed>  $cart
     */
    private function shouldIncludeMenuLink(array $cart, bool $isFirstBotTurn, bool $isGreetingMsg): bool
    {
        $lastSent = $cart['menu_link_sent_at'] ?? null;
        if (is_string($lastSent) && trim($lastSent) !== '') {
            try {
                if (\Carbon\Carbon::parse($lastSent)->diffInHours(now()) < 6) {
                    return false;
                }
            } catch (\Throwable) {
                // Ignore malformed timestamp
            }
        }

        return $isFirstBotTurn || $isGreetingMsg;
    }

    private function markMenuLinkSent(AiConversation $conversation): void
    {
        $cart = is_array($conversation->draft_cart) ? $conversation->draft_cart : [];
        $cart['menu_link_sent_at'] = now()->toIso8601String();
        $conversation->update(['draft_cart' => $cart]);
    }

    /**
     * Dynamically calculates wait time range starting at 30 min based on live kitchen queue depth.
     *
     * @return array{min: int, max: int, queue_count: int}
     */
    public function estimateQueueWaitRange(string $modality, ?StoreSetting $settings = null): array
    {
        $queueCount = Order::whereIn('status', [
            Order::STATUS_PENDING,
            Order::STATUS_ACCEPTED,
            Order::STATUS_PREPARING,
        ])
            ->where('created_at', '>=', now()->subHours(6))
            ->count();

        $queueBump = match (true) {
            $queueCount >= 11 => 30,
            $queueCount >= 7 => 20,
            $queueCount >= 4 => 10,
            default => 0,
        };

        $highDemandExtra = ($settings?->high_demand_active ?? false)
            ? max(0, (int) ($settings->high_demand_extra_minutes ?? 20))
            : 0;

        $pickupMin = 30 + $queueBump + $highDemandExtra;
        $pickupMax = $pickupMin + ($queueCount >= 11 ? 15 : 10);

        if ($modality === 'pickup') {
            return [
                'min' => $pickupMin,
                'max' => $pickupMax,
                'queue_count' => $queueCount,
            ];
        }

        $configuredDelivery = max(35, (int) ($settings?->estimated_delivery_minutes ?? 45));
        $deliveryMin = max($configuredDelivery + $queueBump + $highDemandExtra, $pickupMin + 15);
        $deliveryMax = $deliveryMin + 15;

        return [
            'min' => $deliveryMin,
            'max' => $deliveryMax,
            'queue_count' => $queueCount,
        ];
    }

    /**
     * Builds a short, natural queue-aware wait time response for both active orders and new inquiries.
     *
     * @param  array<string, mixed>  $catalog
     */
    private function buildWaitTimeReply(AiConversation $conversation, array $catalog): string
    {
        $settings = $catalog['settings'] ?? null;
        $cart = is_array($conversation->draft_cart) ? $conversation->draft_cart : [];
        $items = (array) ($cart['items'] ?? []);

        // 1. Customer already has a recent active order -> check live status + queue time
        if ($items === [] && ! empty($conversation->last_order_id)) {
            $recentOrder = Order::find($conversation->last_order_id);
            if ($recentOrder && $recentOrder->created_at && $recentOrder->created_at->gte(now()->subHours(4))) {
                $shortCode = $recentOrder->short_code ?: strtoupper(substr((string) $recentOrder->id, 0, 5));
                $wait = $this->estimateQueueWaitRange((string) ($recentOrder->type ?: 'pickup'), $settings);
                $modalityLabel = $recentOrder->type === 'pickup' ? 'retirada' : 'entrega';

                if ($recentOrder->status === Order::STATUS_AWAITING_PAYMENT) {
                    return "Seu pedido *#{$shortCode}* ainda tá aguardando o pagamento. Assim que confirmar já entra no forno — pra {$modalityLabel} tá levando uns *{$wait['min']} a {$wait['max']} min* agora 🍕";
                }
                if (in_array((string) $recentOrder->status, [Order::STATUS_READY, Order::STATUS_DISPATCHED], true)) {
                    $statusLabel = OrderNotificationService::formatStatusLabel((string) $recentOrder->status, (string) $recentOrder->type);

                    return "Seu pedido *#{$shortCode}* já tá *{$statusLabel}*! 🍕";
                }
                if (in_array((string) $recentOrder->status, [Order::STATUS_PENDING, Order::STATUS_ACCEPTED, Order::STATUS_PREPARING], true)) {
                    $queueNote = $wait['queue_count'] >= 4 ? ' (a cozinha tá com bastante movimento agora)' : '';

                    return "Seu pedido *#{$shortCode}* já tá na fila da cozinha! Pra {$modalityLabel} tá levando uns *{$wait['min']} a {$wait['max']} min*{$queueNote} — te aviso aqui assim que ficar pronto 🍕";
                }
            }
        }

        // 2. Customer is building an order in cart -> answer wait time directly + concise next step
        $pickupWait = $this->estimateQueueWaitRange('pickup', $settings);
        $deliveryWait = $this->estimateQueueWaitRange('delivery', $settings);

        if ($items !== []) {
            $deliveryChosen = (bool) ($cart['delivery_type_chosen'] ?? false);
            $timeTxt = $deliveryChosen
                ? ($conversation->delivery_type === 'pickup'
                    ? "Pra retirada tá levando uns *{$pickupWait['min']} a {$pickupWait['max']} min* agora 🍕"
                    : "Pra entrega tá levando uns *{$deliveryWait['min']} a {$deliveryWait['max']} min* agora 🛵")
                : "Agora tá levando uns *{$pickupWait['min']} a {$pickupWait['max']} min* pra retirada e *{$deliveryWait['min']} a {$deliveryWait['max']} min* pra entrega 🍕";

            $awaiting = $cart['awaiting'] ?? null;
            if ($awaiting === 'confirm_order') {
                return "{$timeTxt}\nPosso confirmar seu pedido?";
            }
            if ($awaiting === 'payment_method') {
                return "{$timeTxt}\nQual forma de pagamento você prefere?";
            }
            if ($awaiting === 'preorder_time') {
            $nextOpen = $catalog['availability']['next_opening'] ?? null;
            $windowNote = $nextOpen
                ? " ({$nextOpen['day_label']} das *{$nextOpen['open_time']} às {$nextOpen['close_time']}*)"
                : '';

            return "{$summary}\n\n🗓️ Pra qual *horário*{$windowNote} você quer deixar sua pré-reserva?";
        }

        if ($awaiting === 'delivery_type') {
                return "{$timeTxt}\nVai ser *1* Entrega ou *2* Retirada?";
            }

            return $timeTxt;
        }

        // 3. Empty cart wait time question
        return "Com o movimento de agora, tá levando uns *{$pickupWait['min']} a {$pickupWait['max']} min* pra retirada e *{$deliveryWait['min']} a {$deliveryWait['max']} min* pra entrega 🍕\nQuer montar seu pedido por aqui?";
    }

    /**
     * Resolves customer's choice ("1", "2", "lata", "600ml", "2 litros") for a pending ambiguous beverage/product.
     *
     * @param  array<int, array<string, mixed>>  $options
     * @param  Collection<int, Product>  $products
     */
    private function resolvePendingProductChoice(string $norm, array $options, Collection $products): ?Product
    {
        if ($options === []) {
            return null;
        }

        if (preg_match('/^([1-9])$/', $norm, $m)) {
            $opt = $options[(int) $m[1] - 1] ?? null;

            return $opt ? $products->firstWhere('id', $opt['id'] ?? null) : null;
        }

        foreach ($options as $opt) {
            $optNorm = WhatsAppCatalogContextBuilder::normalize((string) ($opt['name'] ?? ''));
            if ($optNorm !== '' && str_contains($norm, $optNorm)) {
                return $products->firstWhere('id', $opt['id'] ?? null);
            }
        }

        $sizeChecks = [
            '/\b(2l|2\s*litros?|dois\s*litros?)\b/' => ['2 litros', '2l'],
            '/\b(600\s*ml|600)\b/' => ['600'],
            '/\b(latao|473)\b/' => ['latao'],
            '/\b(long\s*neck)\b/' => ['long neck'],
            '/\b(lata|350)\b/' => ['lata'],
            '/\b(integral)\b/' => ['integral'],
            '/\b(artesanal)\b/' => ['artesanal'],
        ];

        foreach ($sizeChecks as $regex => $needles) {
            if (! preg_match($regex, $norm)) {
                continue;
            }
            foreach ($options as $opt) {
                $optNorm = WhatsAppCatalogContextBuilder::normalize((string) ($opt['name'] ?? ''));
                foreach ($needles as $needle) {
                    if (str_contains($optNorm, $needle) && ! ($needle === 'lata' && str_contains($optNorm, 'latao'))) {
                        return $products->firstWhere('id', $opt['id'] ?? null);
                    }
                }
            }
        }

        // Match distinguishing tokens unique to an option (e.g. "sem gas", "com gas", "zero", "laranja", "uva")
        $normalizedOpts = array_map(
            fn (array $opt) => WhatsAppCatalogContextBuilder::normalize((string) ($opt['name'] ?? '')),
            $options
        );
        $matchedOptIdx = null;
        $matchCount = 0;
        foreach ($normalizedOpts as $idx => $optNorm) {
            if ($optNorm === '') {
                continue;
            }
            $otherOpts = array_filter($normalizedOpts, fn ($v, $k) => $k !== $idx, ARRAY_FILTER_USE_BOTH);
            $tokens = array_values(array_filter(explode(' ', $optNorm), fn (string $t) => mb_strlen($t) >= 3));
            $uniqueHits = false;
            // Check 2-word phrases first (e.g. "sem gas", "com gas")
            for ($i = 0; $i + 1 < count($tokens); $i++) {
                $bigram = $tokens[$i].' '.$tokens[$i + 1];
                $inOthers = collect($otherOpts)->contains(fn (string $o) => str_contains($o, $bigram));
                if (! $inOthers && preg_match('/\b'.preg_quote($bigram, '/').'\b/', $norm)) {
                    $uniqueHits = true;
                    break;
                }
            }
            if (! $uniqueHits) {
                foreach ($tokens as $tok) {
                    $inOthers = collect($otherOpts)->contains(fn (string $o) => preg_match('/\b'.preg_quote($tok, '/').'\b/', $o) === 1);
                    if (! $inOthers && preg_match('/\b'.preg_quote($tok, '/').'\b/', $norm)) {
                        $uniqueHits = true;
                        break;
                    }
                }
            }
            if ($uniqueHits) {
                $matchedOptIdx = $idx;
                $matchCount++;
            }
        }
        if ($matchCount === 1 && $matchedOptIdx !== null) {
            return $products->firstWhere('id', $options[$matchedOptIdx]['id'] ?? null);
        }

        return null;
    }

    /**
     * Builds a short clarification message when customer asks for a generic beverage (e.g. "um refri").
     *
     * @param  array<string, mixed>  $cart
     */
    private function buildProductChoiceReply(AiConversation $conversation, array $cart): string
    {
        $choice = (array) ($cart['pending_product_choice'] ?? []);
        $options = (array) ($choice['options'] ?? []);
        $label = (string) ($choice['label'] ?? 'opção');

        $optLines = collect($options)->values()->map(function (array $opt, int $idx): string {
            $priceTxt = number_format((float) ($opt['price'] ?? 0), 2, ',', '.');

            return '*'.($idx + 1)."* — {$opt['name']} (R$ {$priceTxt})";
        })->implode("\n");

        return "Qual tamanho de *{$label}* você prefere?\n{$optLines}";
    }

    /**
     * Matches common Brazilian beverages & brands ("coca 2L", "refri lata", "guaraná", "água", "suco", "cerveja")
     * against generic or branded catalog Products, working cleanly even alongside pizzas in the same message.
     *
     * @param  Collection<int, Product>  $products
     * @param  array<int, string>  $alreadyMatchedIds
     * @return array{items: array<int, array<string, mixed>>, pending_choice: ?array<string, mixed>}
     */
    private function matchBeverageProducts(string $workingNorm, Collection $products, array $alreadyMatchedIds, int $defaultQty): array
    {
        $items = [];
        $pendingChoice = null;

        // Never false-positive on street addresses like "Rua Água Viva, 120" or "Av Stella Maris, 200"
        if (
            preg_match('/\b(rua|av|avenida|travessa|estrada|alameda|servidao|rodovia|beco|praca|hotel|pousada|condominio)\b/', $workingNorm)
            && ! preg_match('/\b(coca|guarana|fanta|sprite|pepsi|refri|refrigerante|cerveja|suco|lata|latao|600ml|2l|2\s*litros)\b/', $workingNorm)
        ) {
            return ['items' => [], 'pending_choice' => null];
        }

        $families = [
            'refrigerante' => [
                'label' => 'refrigerante',
                'trigger' => '/\b(coca\s*cola|cocas?|guaranas?|fantas?|sprites?|pepsis?|refris?|refrigerantes?|sodas?)\b/',
                'catalog_match' => ['refrigerante', 'coca', 'guarana', 'refri'],
                'brand_map' => [
                    'coca cola' => 'Coca-Cola',
                    'coca' => 'Coca-Cola',
                    'guarana' => 'Guaraná',
                    'fanta' => 'Fanta',
                    'sprite' => 'Sprite',
                    'pepsi' => 'Pepsi',
                ],
            ],
            'cerveja' => [
                'label' => 'cerveja',
                'trigger' => '/\b(cervejas?|heinekens?|skols?|brahmas?|budweisers?|stellas?|coronas?|amstels?|eisenbahns?|long\s*necks?|latoes|latao)\b/',
                'catalog_match' => ['cerveja', 'heineken', 'long neck', 'latao'],
                'brand_map' => [
                    'heineken' => 'Heineken',
                    'skol' => 'Skol',
                    'brahma' => 'Brahma',
                    'budweiser' => 'Budweiser',
                    'stella' => 'Stella Artois',
                    'corona' => 'Corona',
                    'amstel' => 'Amstel',
                    'eisenbahn' => 'Eisenbahn',
                ],
            ],
            'agua' => [
                'label' => 'água',
                'trigger' => '/\b(aguas?\s+minerais|agua\s+mineral|aguas?)\b/',
                'catalog_match' => ['agua'],
                'brand_map' => [],
            ],
            'suco' => [
                'label' => 'suco',
                'trigger' => '/\b(sucos?|del\s*valle)\b/',
                'catalog_match' => ['suco'],
                'brand_map' => [],
            ],
        ];

        $sizeMatchers = [
            '2l' => ['input' => '/\b(2l|2\s*litros?|dois\s*litros?)\b/', 'catalog' => ['2 litros', '2l']],
            '600ml' => ['input' => '/\b(600\s*ml|600)\b/', 'catalog' => ['600']],
            'latao' => ['input' => '/\b(latao|latoes|473\s*ml?)\b/', 'catalog' => ['latao']],
            'long_neck' => ['input' => '/\b(long\s*necks?)\b/', 'catalog' => ['long neck']],
            'lata' => ['input' => '/\b(latas?|latinhas?|350\s*ml?)\b/', 'catalog' => ['lata']],
            'integral' => ['input' => '/\b(integral|integrais)\b/', 'catalog' => ['integral']],
            'artesanal' => ['input' => '/\b(artesanal|artesanais)\b/', 'catalog' => ['artesanal']],
        ];

        foreach ($families as $cfg) {
            if (! preg_match($cfg['trigger'], $workingNorm, $trigMatch, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $matchedWord = (string) $trigMatch[1][0];
            $matchOffset = (int) $trigMatch[0][1];
            $prefixWindow = trim(substr($workingNorm, max(0, $matchOffset - 22), min(22, $matchOffset)));
            if (preg_match('/\b(sem|nao\s+quero|dispenso|tirar?|retirar?|cancela)\s*(?:o|a|um|uma)?$/', $prefixWindow)) {
                continue;
            }

            $candidates = $products->filter(function (Product $p) use ($cfg, $alreadyMatchedIds): bool {
                if (in_array($p->id, $alreadyMatchedIds, true)) {
                    return false;
                }
                $pNorm = WhatsAppCatalogContextBuilder::normalize($p->name);
                foreach ($cfg['catalog_match'] as $needle) {
                    if (str_contains($pNorm, $needle)) {
                        return true;
                    }
                }

                return false;
            })->values();

            if ($candidates->isEmpty()) {
                continue;
            }

            // Detect brand note (e.g. "Coca-Cola" when catalog product is generic "Refrigerante 2 Litros")
            $brandNote = null;
            foreach ($cfg['brand_map'] as $kw => $prettyBrand) {
                if (preg_match('/\b'.preg_quote($kw, '/').'s?\b/', $workingNorm)) {
                    $brandNote = $prettyBrand;
                    break;
                }
            }
            if ($cfg['label'] === 'água') {
                if (preg_match('/\bcom\s+gas\b/', $workingNorm)) {
                    $brandNote = 'com gás';
                } elseif (preg_match('/\bsem\s+gas\b/', $workingNorm)) {
                    $brandNote = 'sem gás';
                }
            }

            // Narrow candidates by explicit size/packaging token if present
            $narrowed = $candidates;
            foreach ($sizeMatchers as $sizeKey => $sm) {
                if (preg_match($sm['input'], $workingNorm)) {
                    $filtered = $candidates->filter(function (Product $p) use ($sm, $sizeKey): bool {
                        $pNorm = WhatsAppCatalogContextBuilder::normalize($p->name);
                        foreach ($sm['catalog'] as $catNeedle) {
                            if (str_contains($pNorm, $catNeedle) && ! ($sizeKey === 'lata' && str_contains($pNorm, 'latao'))) {
                                return true;
                            }
                        }

                        return false;
                    })->values();

                    if ($filtered->isNotEmpty()) {
                        $narrowed = $filtered;
                        break;
                    }
                }
            }

            // If still multiple and a brand name matches one product specifically (e.g. "Coca-Cola 2L"), prefer it
            if ($narrowed->count() > 1 && $brandNote !== null) {
                $brandNorm = WhatsAppCatalogContextBuilder::normalize($brandNote);
                $byBrand = $narrowed->filter(fn (Product $p) => str_contains(WhatsAppCatalogContextBuilder::normalize($p->name), $brandNorm))->values();
                if ($byBrand->isNotEmpty()) {
                    $narrowed = $byBrand;
                }
            }

            $qty = $this->extractQuantityNearMatch($workingNorm, $matchedWord, 1);

            if ($narrowed->count() === 1) {
                /** @var Product $chosen */
                $chosen = $narrowed->first();
                $unitPrice = ($chosen->promotional_price !== null && (float) $chosen->promotional_price > 0)
                    ? (float) $chosen->promotional_price
                    : (float) $chosen->price;
                $chosenNorm = WhatsAppCatalogContextBuilder::normalize($chosen->name);
                $effectiveNote = ($brandNote !== null && ! str_contains($chosenNorm, WhatsAppCatalogContextBuilder::normalize($brandNote)))
                    ? $brandNote
                    : null;

                $items[] = [
                    'type' => 'product',
                    'product_id' => $chosen->id,
                    'name' => $chosen->name,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'subtotal' => round($unitPrice * $qty, 2),
                    'notes' => $effectiveNote,
                ];
                $alreadyMatchedIds[] = $chosen->id;
            } elseif ($narrowed->count() >= 2 && $pendingChoice === null) {
                $pendingChoice = [
                    'label' => $cfg['label'],
                    'quantity' => $qty,
                    'notes' => $brandNote,
                    'options' => $narrowed->take(4)->map(fn (Product $p) => [
                        'id' => $p->id,
                        'name' => $p->name,
                        'price' => ($p->promotional_price !== null && (float) $p->promotional_price > 0)
                            ? (float) $p->promotional_price
                            : (float) $p->price,
                    ])->values()->all(),
                ];
            }
        }

        return ['items' => $items, 'pending_choice' => $pendingChoice];
    }

    /**
     * Builds a warm, natural reply when the store is closed and pre-order is OFF,
     * welcoming the customer toward the next real opening shift and answering questions without spam.
     *
     * @param  array<string, mixed>  $parseResult
     * @param  array<string, mixed>  $catalog
     */
    private function buildClosedStoreWarmReply(
        AiConversation $conversation,
        string $userMessage,
        array $parseResult,
        array $catalog
    ): string {
        $cart = is_array($conversation->draft_cart) ? $conversation->draft_cart : [];
        // Never leave dangling un-schedulable items in draft cart when pre-order is OFF
        if (! empty($cart['items']) || ! empty($cart['pending_pizzas']) || ! empty($cart['pending_flavor_choice']) || ! empty($cart['pending_product_choice'])) {
            $cart['items'] = [];
            $cart['pending_pizzas'] = [];
            $cart['pending_pizza'] = null;
            $cart['pending_flavor_choice'] = null;
            $cart['pending_product_choice'] = null;
            $cart['subtotal'] = 0.0;
            $cart['total'] = 0.0;
            $cart['awaiting'] = null;
        }

        $availability = is_array($catalog['availability'] ?? null) ? $catalog['availability'] : [];
        $nextOpening = is_array($availability['next_opening'] ?? null) ? $availability['next_opening'] : null;
        $openPhrase = $nextOpening['natural_phrase'] ?? 'no próximo turno';
        $menuUrl = (string) ($catalog['menu_url'] ?? 'https://www.pedidofeito.tech/menu');
        $firstName = $this->firstName($conversation->customer_name);
        $nameSpace = $firstName !== '' ? " {$firstName}" : '';
        $nameComma = $firstName !== '' ? ", {$firstName}" : '';

        $questionAnswer = $this->answerClosedStoreQuestion($userMessage, $catalog, false);
        if ($questionAnswer !== null) {
            $cart['closed_notice_sent_at'] = now()->toIso8601String();
            $conversation->update(['draft_cart' => $cart]);

            return $questionAnswer;
        }

        $recentlyNotified = false;
        if (! empty($cart['closed_notice_sent_at'])) {
            try {
                $recentlyNotified = \Carbon\Carbon::parse((string) $cart['closed_notice_sent_at'])->diffInMinutes(now()) < 60;
            } catch (\Throwable) {
                $recentlyNotified = false;
            }
        }

        $norm = WhatsAppCatalogContextBuilder::normalize($userMessage);
        if ($recentlyNotified && preg_match('/^(oi|oii+|ola|olá|tudo bem|td bem|blz|beleza|ok|obrigado|obrigada|boa noite|boa tarde|bom dia)/', $norm)) {
            return "Tudo ótimo por aqui{$nameComma}! 😊 Assim que abrirmos ({$openPhrase}), já começamos a atender por aqui 🍕";
        }

        $cart['closed_notice_sent_at'] = now()->toIso8601String();
        $includeLink = $this->shouldIncludeMenuLink($cart, true, true);
        if ($includeLink) {
            $cart['menu_link_sent_at'] = now()->toIso8601String();
        }
        $conversation->update(['draft_cart' => $cart]);

        $linkPart = $includeLink
            ? "\nSe quiser já ir espiando os sabores:\n{$menuUrl}\n"
            : "\n";

        return "Oi{$nameSpace}! No momento ainda estamos fechados, mas já estamos preparando tudo por aqui pra abrir *{$openPhrase}* 🍕{$linkPart}Te espero assim que abrir!";
    }

    /**
     * Warm closed-store greeting when pre-reservation (pré-reserva) is enabled.
     *
     * @param  array<string, mixed>  $catalog
     */
    private function buildClosedPreorderWelcomeReply(AiConversation $conversation, string $userMessage, array $catalog): string
    {
        $questionAnswer = $this->answerClosedStoreQuestion($userMessage, $catalog, true);
        if ($questionAnswer !== null) {
            return $questionAnswer;
        }

        $cart = is_array($conversation->draft_cart) ? $conversation->draft_cart : [];
        $availability = is_array($catalog['availability'] ?? null) ? $catalog['availability'] : [];
        $nextOpening = is_array($availability['next_opening'] ?? null) ? $availability['next_opening'] : null;
        $openPhrase = $nextOpening['natural_phrase'] ?? 'no próximo turno';
        $menuUrl = (string) ($catalog['menu_url'] ?? 'https://www.pedidofeito.tech/menu');
        $firstName = $this->firstName($conversation->customer_name);
        $nameSpace = $firstName !== '' ? " {$firstName}" : '';

        $includeLink = $this->shouldIncludeMenuLink($cart, true, true);
        if ($includeLink) {
            $this->markMenuLinkSent($conversation);
        }

        $linkBlock = $includeLink
            ? "\nCardápio: {$menuUrl}\n"
            : "\n";

        return "Oi{$nameSpace}! Agora ainda estamos fechados, preparando tudo pra abrir *{$openPhrase}* 🍕\n"
            ."Se quiser, já posso deixar seu pedido *pré-reservado* pro horário que você preferir!{$linkBlock}"
            .'Qual pizza ou bebida vai querer?';
    }

    /**
     * Answers real catalog/operational questions concisely while the store is closed.
     *
     * @param  array<string, mixed>  $catalog
     */
    private function answerClosedStoreQuestion(string $userMessage, array $catalog, bool $allowPreorder): ?string
    {
        $norm = WhatsAppCatalogContextBuilder::normalize($userMessage);
        $availability = is_array($catalog['availability'] ?? null) ? $catalog['availability'] : [];
        $nextOpening = is_array($availability['next_opening'] ?? null) ? $availability['next_opening'] : null;
        $openPhrase = $nextOpening['natural_phrase'] ?? 'no próximo turno';
        $tailInvite = $allowPreorder
            ? "Se quiser, já posso deixar pré-reservado pra *{$openPhrase}*!"
            : "Abrimos *{$openPhrase}* e vai ser um prazer te atender!";

        // Drinks / beer / chopp inquiry ("Tem cerveja/chopp?")
        if (preg_match('/\b(cerveja|chopp|chope|bebida|refrigerante|refri|suco|latao|long\s*neck)\b/', $norm) && str_contains($userMessage, '?')) {
            /** @var Collection<int, Product> $products */
            $products = $catalog['products'] ?? collect();
            $drinkNames = $products
                ->filter(fn (Product $p) => preg_match('/cerveja|refrigerante|suco|agua/i', (string) $p->category.' '.$p->name))
                ->take(6)
                ->map(fn (Product $p) => $p->name.' (R$ '.number_format((float) ($p->promotional_price ?: $p->price), 2, ',', '.').')')
                ->implode(', ');

            $drinksTxt = $drinkNames !== '' ? $drinkNames : 'cervejas (lata, latão e long neck), refrigerantes, sucos e água';

            return "Não temos chopp no momento — trabalhamos com {$drinksTxt} 🍻\n{$tailInvite}";
        }

        // Table reservation / dine-in seating ("Precisa reservar lugar hoje?")
        if (preg_match('/\b(reservar|reserva)\s+(?:lugar|mesa|mesas|espaco|salao)\b|\b(precisa\s+reservar|faz\s+reserva|atendimento\s+no\s+salao)\b/', $norm)) {
            $addr = trim((string) ($catalog['settings']?->full_address ?? ''));
            $addrNote = $addr !== '' ? " ({$addr})" : '';

            return "No salão atendemos por *ordem de chegada*, não precisa reservar mesa 😊\nAbrimos *{$openPhrase}*{$addrNote} — é só chegar!";
        }

        // Rodízio vs À la carte question
        if (preg_match('/\b(rodizio|a\s+la\s+carte|alacarte|lacarte)\b/', $norm)) {
            return "Trabalhamos apenas *à la carte* (sem rodízio) 🍕\n{$tailInvite}";
        }

        // Opening hours question ("Que horas abre?")
        if (preg_match('/\b(que\s+horas|horario|horarios|quando\s+abre|abrem|ta\s+aberto|esta\s+aberto)\b/', $norm)) {
            return "Agora ainda estamos preparando tudo pra abrir *{$openPhrase}* 🍕\n{$tailInvite}";
        }

        return null;
    }

    /**
     * Parses a customer's requested pre-order time and validates against upcoming opening shifts.
     *
     * @param  array<string, mixed>  $availability
     * @return array<string, mixed>|null
     */
    private function parsePreorderTimeInput(
        string $rawText,
        string $norm,
        ?StoreSetting $settings,
        array $availability,
        bool $isAwaitingTime
    ): ?array {
        $availService = app(StoreAvailabilityService::class);
        $openingHours = is_array($settings?->opening_hours) ? $settings->opening_hours : null;
        $nextOpening = is_array($availability['next_opening'] ?? null) ? $availability['next_opening'] : $availService->resolveNextOpening($openingHours);
        $timezone = config('app.timezone', 'America/Sao_Paulo');
        $now = \Carbon\CarbonImmutable::now($timezone);

        if (preg_match('/\b(na\s+abertura|assim\s+que\s+abrir|quando\s+abrir|horario\s+de\s+abertura)\b/', $norm) && $nextOpening && ! empty($nextOpening['open_at'])) {
            return $availService->validatePreorderTime(\Carbon\CarbonImmutable::parse((string) $nextOpening['open_at']), $openingHours, $now);
        }

        $hour = null;
        $minute = 0;
        if (preg_match('/\b([01]?\d|2[0-3])\s*:\s*([0-5]\d)\b/', $rawText, $tm)) {
            $hour = (int) $tm[1];
            $minute = (int) $tm[2];
        } elseif (preg_match('/\b([01]?\d|2[0-3])\s*(?:h|hs|hrs)\s*([0-5]\d)?\b/i', $rawText, $tm)) {
            $hour = (int) $tm[1];
            $minute = isset($tm[2]) && $tm[2] !== '' ? (int) $tm[2] : 0;
        } elseif (preg_match('/\b(?:para\s+as|pras|as|para|pro)\s+([01]?\d|2[0-3])\s*(?:horas?)?\b/', $norm, $tm) && (int) $tm[1] >= 10) {
            $hour = (int) $tm[1];
            $minute = 0;
        } elseif ($isAwaitingTime && preg_match('/^\s*([01]?\d|2[0-3])\s*$/', $norm, $tm)) {
            $hour = (int) $tm[1];
            $minute = 0;
        }

        if ($hour === null) {
            return null;
        }

        $baseDate = ! empty($nextOpening['date'])
            ? \Carbon\CarbonImmutable::parse((string) $nextOpening['date'], $timezone)
            : $now;

        if (preg_match('/\bamanha\b/', $norm)) {
            $baseDate = $now->addDay();
        } elseif (preg_match('/\bhoje\b/', $norm)) {
            $baseDate = $now;
        } else {
            $weekdayMap = [
                'domingo' => 0, 'segunda' => 1, 'terca' => 2, 'quarta' => 3,
                'quinta' => 4, 'sexta' => 5, 'sabado' => 6,
            ];
            foreach ($weekdayMap as $wName => $wNum) {
                if (preg_match('/\b'.$wName.'\b/', $norm)) {
                    for ($off = 0; $off <= 7; $off++) {
                        $cand = $now->addDays($off);
                        if ($cand->dayOfWeek === $wNum) {
                            $baseDate = $cand;
                            break 2;
                        }
                    }
                }
            }
        }

        $candidate = $baseDate->setTime($hour, $minute, 0);
        if ($hour < 6 && $nextOpening && ! empty($nextOpening['open_time']) && (int) substr((string) $nextOpening['open_time'], 0, 2) >= 12) {
            $candidate = $candidate->addDay();
        }

        return $availService->validatePreorderTime($candidate, $openingHours, $now);
    }

    private function parseBrazilianPhoneInput(string $text): ?string
    {
        $digits = preg_replace('/\D+/', '', $text) ?? '';
        if ($digits === '') {
            return null;
        }
        if (strlen($digits) === 10 || strlen($digits) === 11) {
            return '55'.$digits;
        }
        if ((strlen($digits) === 12 || strlen($digits) === 13) && str_starts_with($digits, '55')) {
            return $digits;
        }

        return null;
    }

    private function isInvalidOrLidPhone(?string $phone): bool
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if ($digits === '' || strlen($digits) < 10 || strlen($digits) >= 14) {
            return true;
        }

        return false;
    }
}

<?php

namespace App\Services;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\BlockedContact;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderReview;
use App\Models\StoreSetting;

class OrderReviewService
{
    public function __construct(
        private readonly WhatsAppDispatchService $dispatchService,
        private readonly StoreAvailabilityService $availabilityService,
    ) {}

    public function frequencyMinDays(string $frequency): int
    {
        return match ($frequency) {
            'low' => 15,      // ~2x/mês
            'high' => 5,      // ~6x/mês
            default => 7,     // ~4x/mês ('balanced')
        };
    }

    /**
     * Dispatches satisfaction survey (1-5) for recently delivered/completed orders.
     */
    public function sendDueOrderReviews(?StoreSetting $settings = null): int
    {
        $settings ??= StoreSetting::current();
        if (! (bool) ($settings->review_enabled ?? false)) {
            return 0;
        }

        if ((bool) ($settings->review_skip_when_closed ?? true)) {
            $avail = $this->availabilityService->evaluate($settings);
            if (! ($avail['is_store_open'] ?? true) || ! ($avail['is_within_opening_hours'] ?? true)) {
                return 0;
            }
        }

        $delayMinutes = max(5, min(720, (int) ($settings->review_delay_minutes ?: 45)));
        $cutoff = now()->subMinutes($delayMinutes);
        $minDays = $this->frequencyMinDays((string) ($settings->review_frequency ?: 'balanced'));

        $orders = Order::whereIn('status', [Order::STATUS_DISPATCHED, Order::STATUS_DELIVERED, Order::STATUS_COMPLETED])
            ->whereNotNull('customer_phone')
            ->where('customer_phone', '!=', '')
            ->where('updated_at', '<=', $cutoff)
            ->where('created_at', '>=', now()->subHours(24))
            ->limit(25)
            ->get();

        $sentCount = 0;

        foreach ($orders as $order) {
            if (OrderReview::where('order_id', $order->id)->exists()) {
                continue;
            }

            $phone = $this->dispatchService->normalizePhone((string) $order->customer_phone);
            if ($phone === '' || BlockedContact::where('phone', $phone)->exists()) {
                continue;
            }

            $customer = Customer::where('phone', $phone)
                ->orWhere('phone', preg_replace('/^55/', '', $phone))
                ->first();

            if ($customer && $customer->last_review_requested_at && $customer->last_review_requested_at->gt(now()->subDays($minDays))) {
                continue;
            }

            $storeName = $settings->store_name ?: 'Pedido Feito';
            $customerName = $order->customer_name ?: ($customer?->name ?: 'Cliente');
            $format = (string) ($settings->review_message_format ?: 'auto');
            $googleLink = trim((string) ($settings->google_maps_place_url ?? ''));

            if ($format === 'external_link' && $googleLink !== '') {
                $message = "Olá {$customerName}! Esperamos que tenha gostado do seu pedido na *{$storeName}*! ⭐\n\nAvalie sua experiência com uma nota de *1 a 5* respondendo aqui ou deixando seu comentário no Google:\n{$googleLink}";
            } else {
                $message = "Olá {$customerName}! Tudo bem? 😋\nSeu pedido *#{$order->short_code}* na *{$storeName}* já chegou por aí!\n\nDe *1 a 5*, qual nota você dá para o pedido hoje? (Responda apenas com o número de 1 a 5 e, se quiser, um comentário.)";
            }

            $this->dispatchService->sendMessage(
                $phone,
                $message,
                $settings,
                "order-review-{$order->id}"
            );

            OrderReview::create([
                'order_id' => $order->id,
                'customer_id' => $customer?->id,
                'customer_name' => $customerName,
                'customer_phone' => $phone,
                'source' => 'whatsapp',
                'sent_at' => now(),
            ]);

            if ($customer) {
                $customer->update(['last_review_requested_at' => now()]);
            }

            $sentCount++;
        }

        return $sentCount;
    }

    /**
     * Checks if an inbound WhatsApp message is answering a recent satisfaction survey (1-5).
     *
     * @return array{handled: bool, reply: ?string, review: OrderReview}|null
     */
    public function tryConsumeIncomingReviewReply(
        AiConversation $conversation,
        string $messageText,
        ?StoreSetting $settings = null
    ): ?array {
        // Never hijack numeric checkout replies ("1", "2", "3") while a customer is actively building an order
        $cart = is_array($conversation->draft_cart) ? $conversation->draft_cart : [];
        if (! empty($cart['items']) || ! empty($cart['awaiting']) || ! empty($cart['pending_pizzas']) || ! empty($cart['pending_flavor_choice']) || ! empty($cart['pending_product_choice'])) {
            return null;
        }

        $phone = $this->dispatchService->normalizePhone((string) $conversation->customer_phone);
        $phoneVariants = [];
        if ($phone !== '') {
            $shortPhone = preg_replace('/^55/', '', $phone) ?: $phone;
            $phoneVariants = array_values(array_unique(array_filter([
                $phone,
                $shortPhone,
                strlen($phone) === 13 && str_starts_with($phone, '55') ? substr($phone, 0, 4).substr($phone, 5) : null,
                strlen($phone) === 12 && str_starts_with($phone, '55') ? substr($phone, 0, 4).'9'.substr($phone, 4) : null,
                strlen($shortPhone) === 11 ? substr($shortPhone, 0, 2).substr($shortPhone, 3) : null,
                strlen($shortPhone) === 10 ? substr($shortPhone, 0, 2).'9'.substr($shortPhone, 2) : null,
            ])));
        }

        if ($phoneVariants === [] && empty($conversation->last_order_id)) {
            return null;
        }

        $pendingReview = OrderReview::where(function ($q) use ($phoneVariants, $conversation): void {
            if ($phoneVariants !== []) {
                $q->whereIn('customer_phone', $phoneVariants);
            }
            if (! empty($conversation->last_order_id)) {
                $q->orWhere('order_id', $conversation->last_order_id);
            }
        })
            ->whereNotNull('sent_at')
            ->whereNull('answered_at')
            ->where('sent_at', '>=', now()->subHours(48))
            ->latest('sent_at')
            ->first();

        if (! $pendingReview) {
            return null;
        }

        $trimmed = trim($messageText);
        if (! preg_match('/^(?:nota\s*)?([1-5])(?:\s*(?:estrelas?|\/\s*5))?(?:[\s,:\.\-]+(.+))?$/iu', $trimmed, $m)) {
            return null;
        }

        // Never hijack a new pizza/product order starting with a quantity (e.g. "1 grande de calabresa", "2 brotos", "1 coca")
        $commentRaw = isset($m[2]) ? trim((string) $m[2]) : '';
        if (
            $commentRaw !== ''
            && ! preg_match('/^nota\s/iu', $trimmed)
            && ! preg_match('/^\d\s*(?:estrelas?|\/\s*5)/iu', $trimmed)
            && preg_match('/\b(pizza|pizzas|grande|grandes|broto|brotos|brotinho|meia|inteira|sabor|sabores|coca|refri|refrigerante|cerveja|suco|agua|água|borda|calabresa|mussarela|marguerita|milho|bacon|portuguesa|frango|file|filé|camarao|camarão|chocolate|queijos|quatro|cinco|pepperoni|entrega|retirada|pix|cartao|cartão)\b|^x\b/iu', $commentRaw)
        ) {
            return null;
        }

        $rating = (int) $m[1];
        $comment = isset($m[2]) ? trim((string) $m[2]) : null;
        if ($comment === '') {
            $comment = null;
        }

        $settings ??= StoreSetting::current();
        $policy = (string) ($settings->review_ai_reply_policy ?: 'all');
        $storeName = $settings->store_name ?: 'Pedido Feito';
        $googleLink = trim((string) ($settings->google_maps_place_url ?? ''));

        $isLowRating = $rating <= 3;
        $needsHuman = $isLowRating;
        $aiReplied = false;
        $replyText = null;

        if ($isLowRating && $policy === 'positive_only') {
            // Pause AI on this conversation so the store team reaches out personally
            $conversation->update([
                'status' => 'human_takeover',
                'ai_enabled' => false,
                'last_message_at' => now(),
            ]);
        } elseif ($policy !== 'none') {
            if ($rating >= 4) {
                $replyText = "Muito obrigado pela nota *{$rating}/5*, {$pendingReview->customer_name}! ⭐ Ficamos muito felizes que tenha gostado da *{$storeName}*!";
                if ($googleLink !== '') {
                    $replyText .= "\n\nSe puder deixar essa avaliação no nosso Google Meu Negócio, ajuda muito nossa equipe:\n{$googleLink}";
                }
            } else {
                $replyText = "Recebemos sua nota *{$rating}/5*, {$pendingReview->customer_name}, e agradecemos muito pela sinceridade! Já encaminhamos seu feedback para a gerência da *{$storeName}* melhorar sua próxima experiência.";
            }
            $aiReplied = true;
        }

        $pendingReview->update([
            'rating' => $rating,
            'comment' => $comment,
            'answered_at' => now(),
            'ai_replied' => $aiReplied,
            'needs_human_attention' => $needsHuman,
            'ai_reply_text' => $replyText,
        ]);

        if ($replyText !== null) {
            AiMessage::create([
                'ai_conversation_id' => $conversation->id,
                'sender' => 'bot',
                'agent_id' => 'maya',
                'content' => $replyText,
                'metadata' => ['intent' => 'order_review_reply', 'rating' => $rating],
            ]);
        }

        return [
            'handled' => true,
            'reply' => $replyText,
            'review' => $pendingReview->fresh(),
        ];
    }
}

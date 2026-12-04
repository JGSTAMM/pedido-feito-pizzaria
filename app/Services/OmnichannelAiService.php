<?php

namespace App\Services;

use App\Events\OrderCreated;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Neighborhood;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PizzaFlavor;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\TrialLead;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class OmnichannelAiService
{
    /**
     * Processes an incoming customer message, parses catalog items/address/coupons/payment,
     * updates the conversation draft_cart, and generates an intelligent AI response.
     *
     * @param  array<string, mixed>  $clientMetadata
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

        // Parse entities from the message against the real SQLite catalog
        $parseResult = $this->parseMessageAndUpdateCart($conversation, $messageText);

        // If human takeover is active and AI is disabled for this conversation, don't auto-reply
        if (! $conversation->ai_enabled || $conversation->status === 'human_takeover') {
            $conversation->update(['last_message_at' => now()]);

            return [
                'client_message' => $clientMessage,
                'bot_message' => null,
                'conversation' => $conversation->fresh(['messages']),
                'order_created' => null,
            ];
        }

        // Check if customer explicitly confirmed closing the order
        $orderCreated = null;
        if ($parseResult['intent'] === 'confirm_order' && ! empty($conversation->draft_cart['items'])) {
            $orderCreated = $this->convertConversationToOrder($conversation);
            $replyText = "✅ *Pedido #{$orderCreated->short_code} Confirmado!* 🎉\n\n"
                .'Já enviei seu pedido direto para o Gestor de Pedidos e para a tela da cozinha (KDS)!\n'
                .'• Valor Total: *R$ '.number_format((float) $orderCreated->total_amount, 2, ',', '.')."*\n"
                .'• Forma de pagamento: *'.strtoupper($conversation->payment_method)."*\n"
                .'Qualquer dúvida estou por aqui 24h!';
        } else {
            $replyText = $this->generateAiReply($conversation, $messageText, $parseResult);
        }

        $agentId = $conversation->channel === 'google_business' ? 'kleber' : 'bia';

        $botMessage = AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'sender' => 'bot',
            'agent_id' => $agentId,
            'content' => $replyText,
            'metadata' => [
                'intent' => $parseResult['intent'],
                'matched_items' => $parseResult['matched_items'],
                'order_id' => $orderCreated?->id,
            ],
        ]);

        $conversation->update(['last_message_at' => now()]);

        return [
            'client_message' => $clientMessage,
            'bot_message' => $botMessage,
            'conversation' => $conversation->fresh(['messages']),
            'order_created' => $orderCreated,
        ];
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
            'conversation' => $conversation->fresh(['messages']),
            'order_created' => null,
        ];
    }

    /**
     * Real Catalog NLP Parser: matches products, pizza flavors, quantities, neighborhoods,
     * street addresses, coupons, and payment methods from natural Portuguese text.
     */
    public function parseMessageAndUpdateCart(AiConversation $conversation, string $text): array
    {
        $lower = mb_strtolower($text);
        $cart = $conversation->draft_cart ?? [
            'items' => [],
            'subtotal' => 0,
            'delivery_fee' => (float) ($conversation->delivery_fee ?? 0),
            'discount' => 0,
            'coupon_code' => null,
            'total' => 0,
        ];

        // 1. Check clear cart intent
        if (str_contains($lower, 'limpar carrinho') || str_contains($lower, 'cancelar pedido') || str_contains($lower, 'zerar')) {
            $cart['items'] = [];
            $cart['coupon_code'] = null;
            $cart['discount'] = 0;
        }

        // 2. Detect quantity prefix (e.g. "2 pizzas", "duas", "3x")
        $defaultQty = 1;
        if (preg_match('/\b([2-9])\s*(?:x|pizzas?|combos?|refris?|unidades?)?\b/u', $lower, $m)) {
            $defaultQty = (int) $m[1];
        } elseif (preg_match('/\b(duas|dois)\b/u', $lower)) {
            $defaultQty = 2;
        } elseif (preg_match('/\b(três|tres)\b/u', $lower)) {
            $defaultQty = 3;
        }

        // 3. Match Products & Pizza Flavors from real database
        $matchedItems = [];
        $products = Product::where('is_active_delivery', true)->get();
        foreach ($products as $prod) {
            $prodLower = mb_strtolower($prod->name);
            // Match full name or significant keyword (>= 4 chars)
            $keywords = array_filter(
                preg_split('/[\s\-\/]+/u', $prodLower),
                fn ($w) => mb_strlen($w) >= 4 && ! in_array($w, ['pizza', 'grande', 'media', 'broto', 'refrigerante', 'combo', 'especial', 'artesanal', 'tradicional'], true)
            );

            $isMatch = str_contains($lower, $prodLower);
            if (! $isMatch && ! empty($keywords)) {
                foreach ($keywords as $kw) {
                    if (str_contains($lower, $kw)) {
                        $isMatch = true;
                        break;
                    }
                }
            }

            if ($isMatch) {
                $unitPrice = (float) ($prod->promotional_price ?: $prod->price);
                $matchedItems[] = [
                    'product_id' => $prod->id,
                    'name' => $prod->name,
                    'quantity' => $defaultQty,
                    'unit_price' => $unitPrice,
                    'subtotal' => round($unitPrice * $defaultQty, 2),
                ];
            }
        }

        // Also check PizzaFlavors if no product matched directly
        if (empty($matchedItems)) {
            $flavors = PizzaFlavor::where('is_active_delivery', true)->get();
            foreach ($flavors as $flavor) {
                $flavorLower = mb_strtolower($flavor->name);
                if (str_contains($lower, $flavorLower)) {
                    $price = 59.90;
                    $matchedItems[] = [
                        'product_id' => null,
                        'flavor_id' => $flavor->id,
                        'name' => 'Pizza Grande '.$flavor->name,
                        'quantity' => $defaultQty,
                        'unit_price' => $price,
                        'subtotal' => round($price * $defaultQty, 2),
                    ];
                }
            }
        }

        // Merge matched items into draft_cart
        foreach ($matchedItems as $newItem) {
            $foundIdx = null;
            foreach ($cart['items'] as $idx => $existing) {
                if (($existing['name'] ?? '') === $newItem['name']) {
                    $foundIdx = $idx;
                    break;
                }
            }
            if ($foundIdx !== null) {
                $cart['items'][$foundIdx]['quantity'] = $newItem['quantity'];
                $cart['items'][$foundIdx]['subtotal'] = round($newItem['unit_price'] * $newItem['quantity'], 2);
            } else {
                $cart['items'][] = $newItem;
            }
        }

        // 4. Detect Delivery vs Pickup
        $deliveryType = $conversation->delivery_type ?: 'delivery';
        if (str_contains($lower, 'retirada') || str_contains($lower, 'retirar') || str_contains($lower, 'balcão') || str_contains($lower, 'balcao') || str_contains($lower, 'buscar')) {
            $deliveryType = 'pickup';
            $cart['delivery_fee'] = 0;
        } elseif (str_contains($lower, 'entregar') || str_contains($lower, 'entrega') || str_contains($lower, 'delivery')) {
            $deliveryType = 'delivery';
        }

        // 5. Match Neighborhood from database
        $neighborhoodName = $conversation->neighborhood_name;
        $deliveryFee = (float) ($cart['delivery_fee'] ?? $conversation->delivery_fee ?? 0);
        if ($deliveryType === 'delivery') {
            $neighborhoods = Neighborhood::all();
            foreach ($neighborhoods as $nb) {
                if (str_contains($lower, mb_strtolower($nb->name))) {
                    $neighborhoodName = $nb->name;
                    $deliveryFee = (float) $nb->delivery_fee;
                    break;
                }
            }
            if ($deliveryFee <= 0) {
                $firstNb = Neighborhood::first();
                $deliveryFee = (float) ($firstNb?->delivery_fee ?? 8.00);
                $neighborhoodName = $neighborhoodName ?: ($firstNb?->name ?? 'Centro');
            }
        } else {
            $deliveryFee = 0.0;
        }

        // 6. Detect Street Address pattern (Rua / Av / Avenida / Travessa)
        $deliveryAddress = $conversation->delivery_address;
        if (preg_match('/((?:rua|av\.?|avenida|travessa|estrada)\s+[^,\.\!\?\n]+(?:,\s*(?:n[º°]?\s*)?\d+)?)/iu', $text, $addrMatch)) {
            $deliveryAddress = trim($addrMatch[1]);
        }

        // 7. Detect Payment Method
        $paymentMethod = $conversation->payment_method ?: 'pix';
        if (str_contains($lower, 'pix')) {
            $paymentMethod = 'pix';
        } elseif (str_contains($lower, 'cartão') || str_contains($lower, 'cartao') || str_contains($lower, 'crédito') || str_contains($lower, 'credito') || str_contains($lower, 'débito')) {
            $paymentMethod = 'credit_card';
        } elseif (str_contains($lower, 'dinheiro') || str_contains($lower, 'espécie') || str_contains($lower, 'troco')) {
            $paymentMethod = 'cash';
        }

        // 8. Detect Coupon Code
        $subtotal = collect($cart['items'])->sum(fn ($i) => (float) ($i['subtotal'] ?? 0));
        $coupons = Coupon::where('is_active', true)->get();
        foreach ($coupons as $cp) {
            if (str_contains($lower, mb_strtolower($cp->code))) {
                $cart['coupon_code'] = $cp->code;
                break;
            }
        }

        $discount = 0.0;
        if (! empty($cart['coupon_code'])) {
            $activeCoupon = Coupon::where('code', $cart['coupon_code'])->where('is_active', true)->first();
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
        $cart['total'] = max(0, round($subtotal - $discount + $deliveryFee, 2));

        // 9. Determine Primary Intent
        $intent = 'general';
        if (preg_match('/\b(confirmar|confirmo|fechar pedido|pode fechar|pode mandar|fechado|confirmado|enviar para a cozinha)\b/iu', $lower)) {
            $intent = 'confirm_order';
        } elseif (! empty($matchedItems)) {
            $intent = 'add_items';
        } elseif (str_contains($lower, 'cardápio') || str_contains($lower, 'cardapio') || str_contains($lower, 'menu') || str_contains($lower, 'sabor') || str_contains($lower, 'preço') || str_contains($lower, 'valor')) {
            $intent = 'ask_menu';
        } elseif (str_contains($lower, 'taxa') || str_contains($lower, 'entrega') || str_contains($lower, 'bairro') || str_contains($lower, 'demora') || str_contains($lower, 'tempo')) {
            $intent = 'ask_delivery';
        } elseif (str_contains($lower, 'cupom') || str_contains($lower, 'desconto') || str_contains($lower, 'promo')) {
            $intent = 'ask_promotions';
        } elseif (str_contains($lower, 'pix') || str_contains($lower, 'pagar') || str_contains($lower, 'pagamento') || str_contains($lower, 'cartão')) {
            $intent = 'ask_payment';
        }

        $conversation->update([
            'draft_cart' => $cart,
            'delivery_type' => $deliveryType,
            'delivery_address' => $deliveryAddress,
            'neighborhood_name' => $neighborhoodName,
            'delivery_fee' => $deliveryFee,
            'payment_method' => $paymentMethod,
        ]);

        return [
            'intent' => $intent,
            'matched_items' => $matchedItems,
            'cart' => $cart,
        ];
    }

    /**
     * Generates a contextual AI reply using external LLM (OpenAI / Gemini if configured)
     * or the deterministic Catalog-Aware AI engine.
     */
    public function generateAiReply(AiConversation $conversation, string $userMessage, array $parseResult): string
    {
        $settings = StoreSetting::first();
        $storeName = $settings?->store_name ?? 'Pedido Feito';
        $agentName = $conversation->channel === 'google_business'
            ? 'Kleber'
            : ($settings?->whatsapp_ai_agent_name ?? 'Bia');

        // Optional External LLM Call if API Key is configured in StoreSetting or .env
        $aiProvider = $settings?->ai_provider ?: config('services.ai.provider', 'native_nlp');
        $aiKey = trim((string) ($settings?->ai_api_key ?? ''));
        if ($aiKey === '' && $aiProvider === 'gemini') {
            $aiKey = trim((string) config('services.ai.gemini_key', ''));
        } elseif ($aiKey === '' && $aiProvider === 'openai') {
            $aiKey = trim((string) config('services.ai.openai_key', ''));
        } elseif ($aiKey === '' && config('services.ai.gemini_key')) {
            $aiProvider = 'gemini';
            $aiKey = trim((string) config('services.ai.gemini_key', ''));
        } elseif ($aiKey === '' && config('services.ai.openai_key')) {
            $aiProvider = 'openai';
            $aiKey = trim((string) config('services.ai.openai_key', ''));
        }

        if ($aiKey !== '' && in_array($aiProvider, ['openai', 'gemini'], true)) {
            $externalReply = $this->callExternalLlm($aiProvider, $aiKey, $conversation, $userMessage, $storeName, $agentName);
            if ($externalReply !== null) {
                return $externalReply;
            }
        }

        $cart = $parseResult['cart'];
        $intent = $parseResult['intent'];

        if ($intent === 'add_items' && ! empty($cart['items'])) {
            $lines = collect($cart['items'])->map(fn ($i) => "• {$i['quantity']}x {$i['name']} — R$ ".number_format((float) $i['subtotal'], 2, ',', '.'))->join("\n");
            $feeLine = $conversation->delivery_type === 'pickup'
                ? '• Retirada no Balcão — R$ 0,00'
                : "• Taxa de Entrega ({$conversation->neighborhood_name}) — R$ ".number_format((float) $cart['delivery_fee'], 2, ',', '.');
            $discLine = $cart['discount'] > 0
                ? "\n• Cupom ({$cart['coupon_code']}) — -R$ ".number_format((float) $cart['discount'], 2, ',', '.')
                : '';

            $addrPrompt = ($conversation->delivery_type === 'delivery' && empty($conversation->delivery_address))
                ? "\n\n📍 Qual o seu endereço completo com número para entrega?"
                : "\n\n📍 Endereço: ".($conversation->delivery_address ?: 'Retirada no Balcão')."\n💳 Pagamento: ".strtoupper($conversation->payment_method)."\n\nDigite *CONFIRMAR PEDIDO* (ou clique em Converter em Pedido Real) para enviar agora para a cozinha!";

            return "Perfeito, {$conversation->customer_name}! Atualizei seu pedido na *{$storeName}*:\n\n"
                ."{$lines}\n{$feeLine}{$discLine}\n"
                .'*Total: R$ '.number_format((float) $cart['total'], 2, ',', '.')."*{$addrPrompt}";
        }

        if ($intent === 'ask_menu') {
            $topProducts = Product::where('is_active_delivery', true)->limit(5)->get();
            $menuList = $topProducts->map(function (Product $p) {
                $price = (float) ($p->promotional_price ?: $p->price);
                $promoTag = $p->promotional_price ? ' 🔥 (Promoção)' : '';

                return "• *{$p->name}* — R$ ".number_format($price, 2, ',', '.').$promoTag;
            })->join("\n");

            if ($menuList === '') {
                $flavors = PizzaFlavor::where('is_active_delivery', true)->limit(5)->pluck('name')->join(', ');
                $menuList = $flavors ? "Sabores disponíveis: {$flavors}" : 'Pizzas Artesanais, Combos e Bebidas';
            }

            $slug = app(TenantContext::class)->tenant()?->slug;
            $menuPath = $slug ? '/'.$slug : '/menu';

            return "Olá {$conversation->customer_name}! Aqui é a {$agentName} da *{$storeName}* 😊\n\n"
                ."Confira nossas opções mais pedidas de hoje:\n{$menuList}\n\n"
                ."Você pode digitar o nome do item que deseja pedir por aqui mesmo (ex.: *\"Quero 1 Pizza Calabresa\"*) ou acessar `{$menuPath}`!";
        }

        if ($intent === 'ask_delivery') {
            $eta = (int) ($settings?->estimated_delivery_minutes ?? 45)
                + (($settings?->high_demand_active ?? false) ? (int) ($settings?->high_demand_extra_minutes ?? 20) : 0);
            $neighborhoods = Neighborhood::limit(5)->get()
                ->map(fn ($n) => "{$n->name}: R$ ".number_format((float) $n->delivery_fee, 2, ',', '.'))
                ->join(' | ');

            return "Nosso tempo estimado de entrega agora é de *{$eta} minutos* 🛵\n"
                .($neighborhoods ? "Taxas por bairro: {$neighborhoods}.\n" : '')
                .'Me informe seu endereço ou o item que deseja pedir que já calculo tudo para você!';
        }

        if ($intent === 'ask_promotions') {
            $activeCoupon = Coupon::where('is_active', true)->first();
            $cashbackPct = (float) ($settings?->cashback_percentage ?? 5);
            $couponTxt = $activeCoupon
                ? "Temos o cupom ativo *{$activeCoupon->code}* ({$activeCoupon->discount_value}".($activeCoupon->discount_type === 'percentage' ? '%' : ' R$').' OFF)!'
                : 'Temos combos com desconto direto no cardápio!';

            return "🎁 {$couponTxt}\nAlém disso, todo pedido gera *{$cashbackPct}% de Cashback automático* para sua próxima compra! Basta citar o cupom na mensagem que aplico no seu carrinho.";
        }

        if ($intent === 'ask_payment') {
            return 'Aceitamos *PIX Online com aprovação instantânea*, Cartão de Crédito/Débito e Dinheiro! '
                .(! empty($cart['items'])
                    ? 'Seu carrinho atual está em *R$ '.number_format((float) $cart['total'], 2, ',', '.').'*. Digite *CONFIRMAR PEDIDO* para fechar!'
                    : 'Qual sabor ou produto você quer adicionar ao seu pedido?');
        }

        if (! empty($cart['items'])) {
            return 'Anotei suas informações! Seu carrinho está com *'.count($cart['items']).' item(ns)* totalizando *R$ '.number_format((float) $cart['total'], 2, ',', '.')."*.\n"
                .'Se estiver tudo certo, responda *CONFIRMAR PEDIDO* para eu enviar direto para a cozinha!';
        }

        return "Olá {$conversation->customer_name}! Sou a {$agentName} da *{$storeName}* 💜\n"
            .'Posso anotar seu pedido agora mesmo! Me diga qual pizza, combo ou bebida você gostaria hoje, ou pergunte sobre nossas promoções e taxas de entrega.';
    }

    /**
     * Converts the conversation's draft_cart into a real Order and OrderItems in the database.
     */
    public function convertConversationToOrder(AiConversation $conversation, array $overrides = []): Order
    {
        $customerName = ! empty($overrides['customer_name']) ? $overrides['customer_name'] : ($conversation->customer_name ?: 'Cliente Omnichannel');
        $rawPhone = ! empty($overrides['customer_phone']) ? $overrides['customer_phone'] : ($conversation->customer_phone ?: '51999998888');
        $customerPhone = preg_replace('/\D+/', '', $rawPhone) ?: '51999998888';
        $deliveryAddress = ! empty($overrides['delivery_address'])
            ? $overrides['delivery_address']
            : ($conversation->delivery_address ?: 'Rua XV de Novembro, 450 - Centro');

        $customer = Customer::firstOrCreate(
            ['phone' => $customerPhone],
            ['name' => $customerName]
        );

        $cart = $conversation->draft_cart ?? [];
        $items = $cart['items'] ?? [];

        // If conversation had no specific product parsed yet, use requested item_name or first active catalog product
        if (empty($items)) {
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
                'product_id' => $product->id,
                'name' => $product->name,
                'quantity' => 1,
                'unit_price' => $unitPrice,
                'subtotal' => $unitPrice,
            ]];
        }

        $subtotal = collect($items)->sum(fn ($i) => (float) ($i['subtotal'] ?? ((float) ($i['unit_price'] ?? 59.90) * (int) ($i['quantity'] ?? 1))));
        $deliveryType = $conversation->delivery_type === 'pickup' ? 'pickup' : 'delivery';
        $deliveryFee = $deliveryType === 'pickup' ? 0.0 : (float) ($cart['delivery_fee'] ?? $conversation->delivery_fee ?? 8.00);
        $discount = (float) ($cart['discount'] ?? 0.0);
        $totalAmount = max(0, round($subtotal - $discount + $deliveryFee, 2));

        $channelSourceMap = [
            'whatsapp' => 'whatsapp_ai',
            'instagram' => 'instagram_ai',
            'facebook' => 'facebook_ai',
            'google_business' => 'google_ai',
        ];
        $sourceChannel = $channelSourceMap[$conversation->channel] ?? 'whatsapp_ai';

        $order = Order::create([
            'status' => 'pending',
            'type' => $deliveryType,
            'customer_name' => $customerName,
            'customer_phone' => $customerPhone,
            'customer_id' => $customer->id,
            'delivery_address' => $deliveryType === 'pickup' ? 'Retirada no Balcão' : $deliveryAddress,
            'delivery_fee' => $deliveryFee,
            'discount_amount' => (int) round($discount * 100),
            'coupon_code' => $cart['coupon_code'] ?? null,
            'total_amount' => $totalAmount,
            'short_code' => strtoupper(Str::random(5)),
            'source_channel' => $sourceChannel,
        ]);

        foreach ($items as $item) {
            $productId = $item['product_id'] ?? Product::where('is_active_delivery', true)->value('id');
            $qty = max(1, (int) ($item['quantity'] ?? 1));
            $unitPrice = (float) ($item['unit_price'] ?? 59.90);

            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $productId,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'subtotal' => round($unitPrice * $qty, 2),
                'type' => 'product',
                'description' => $item['name'] ?? 'Item do Cardápio',
                'notes' => "Fechado automaticamente via IA ({$conversation->channel})",
            ]);
        }

        $conversation->update([
            'customer_id' => $customer->id,
            'customer_name' => $customerName,
            'customer_phone' => $customerPhone,
            'delivery_address' => $deliveryAddress,
            'status' => 'order_closed',
            'last_order_id' => $order->id,
            'last_message_at' => now(),
        ]);

        try {
            event(new OrderCreated(
                orderId: $order->id,
                status: 'pending',
                type: $deliveryType,
                shortCode: $order->short_code,
                tableId: null,
            ));
        } catch (\Throwable $e) {
            // Broadcast optional in local/test
        }

        return $order;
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

        return [
            'client_message' => $clientMessage,
            'bot_message' => $botMessage,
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

        $aiProvider = $settings?->ai_provider ?: config('services.ai.provider', 'native_nlp');
        $aiKey = trim((string) ($settings?->ai_api_key ?? ''));
        if ($aiKey === '' && config('services.ai.gemini_key')) {
            $aiProvider = 'gemini';
            $aiKey = trim((string) config('services.ai.gemini_key'));
        } elseif ($aiKey === '' && config('services.ai.openai_key')) {
            $aiProvider = 'openai';
            $aiKey = trim((string) config('services.ai.openai_key'));
        }

        if ($aiKey !== '' && in_array($aiProvider, ['openai', 'gemini'], true)) {
            $profileJson = json_encode($parseResult['profile'] ?? [], JSON_UNESCAPED_UNICODE);
            $systemPrompt = "Você é {$agentName}, consultora comercial B2B do SaaS Pedido Feito 2.0 (Pixirica Tecnologias) no canal {$conversation->channel}. "
                .'Seu objetivo é qualificar donos de restaurantes (nome do restaurante, cidade, volume mensal/dor com iFood), apresentar o Plano Único sem comissão por pedido (R$ 120 até R$ 3.000 de faturamento, 4% até R$ 7.500 e teto fixo de R$ 300/mês) com Cardápio Digital, PDV, Salão, KDS e 11 IAs, e convidar para ativar os 15 dias grátis em '
                ."{$plansUrl}. Perfil já captado: {$profileJson}. Responda em português curto, consultivo e direto para conversão.";

            try {
                if ($aiProvider === 'openai') {
                    $res = Http::timeout(8)->withToken($aiKey)->post('https://api.openai.com/v1/chat/completions', [
                        'model' => 'gpt-4o-mini',
                        'messages' => [
                            ['role' => 'system', 'content' => $systemPrompt],
                            ['role' => 'user', 'content' => $userMessage],
                        ],
                        'max_tokens' => 260,
                    ]);
                    if ($res->successful() && ($text = trim((string) $res->json('choices.0.message.content'))) !== '') {
                        return $text;
                    }
                } elseif ($aiProvider === 'gemini') {
                    $res = Http::timeout(8)->post("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key={$aiKey}", [
                        'contents' => [['parts' => [['text' => $systemPrompt."\n\nLead: ".$userMessage]]]],
                    ]);
                    if ($res->successful() && ($text = trim((string) $res->json('candidates.0.content.parts.0.text'))) !== '') {
                        return $text;
                    }
                }
            } catch (\Throwable) {
                // Fall back cleanly to deterministic SaaS closer copy below.
            }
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

    private function callExternalLlm(
        string $provider,
        string $apiKey,
        AiConversation $conversation,
        string $userMessage,
        string $storeName,
        string $agentName
    ): ?string {
        try {
            $catalogSummary = Product::where('is_active_delivery', true)
                ->limit(15)
                ->get()
                ->map(fn ($p) => "{$p->name}: R$ ".number_format((float) ($p->promotional_price ?: $p->price), 2, ',', '.'))
                ->join('; ');

            $cartJson = json_encode($conversation->draft_cart ?? [], JSON_UNESCAPED_UNICODE);
            $systemPrompt = "Você é {$agentName}, assistente virtual de vendas 24h da {$storeName} no canal {$conversation->channel}. "
                ."Catálogo ativo: {$catalogSummary}. Carrinho atual do cliente: {$cartJson}. "
                .'Responda em português de forma cordial, curta e focada em fechar o pedido.';

            if ($provider === 'openai') {
                $res = Http::timeout(8)
                    ->withToken($apiKey)
                    ->post('https://api.openai.com/v1/chat/completions', [
                        'model' => 'gpt-4o-mini',
                        'messages' => [
                            ['role' => 'system', 'content' => $systemPrompt],
                            ['role' => 'user', 'content' => $userMessage],
                        ],
                        'max_tokens' => 250,
                    ]);

                if ($res->successful()) {
                    return $res->json('choices.0.message.content');
                }
            } elseif ($provider === 'gemini') {
                $res = Http::timeout(8)
                    ->post("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key={$apiKey}", [
                        'contents' => [
                            ['parts' => [['text' => $systemPrompt."\n\nCliente: ".$userMessage]]],
                        ],
                    ]);

                if ($res->successful()) {
                    return $res->json('candidates.0.content.parts.0.text');
                }
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }
}

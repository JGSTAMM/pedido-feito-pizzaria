<?php

namespace App\Services;

use App\Models\Courier;
use App\Models\Order;
use App\Models\StoreSetting;
use Illuminate\Support\Facades\Log;

class OrderNotificationService
{
    public function __construct(
        private readonly WhatsAppDispatchService $dispatchService,
    ) {}

    public function notifyPaymentApproved(Order $order): void
    {
        $settings = StoreSetting::current();
        if (! ($settings->whatsapp_order_updates_enabled ?? true) || empty($order->customer_phone)) {
            return;
        }

        $storeName = $settings->store_name ?: 'Pedido Feito';
        $shortCode = $order->short_code ?: strtoupper(substr((string) $order->id, 0, 5));
        $totalFormatted = number_format((float) $order->total_amount, 2, ',', '.');

        $message = "✅ *Pagamento confirmado, {$order->customer_name}!*\n\n"
            ."Recebemos seu pagamento de *R$ {$totalFormatted}* para o pedido *#{$shortCode}*.\n"
            ."Seu pedido já entrou na fila da cozinha da *{$storeName}*! Assim que for para o forno e sair para entrega eu te aviso por aqui. 🍕";

        try {
            $this->dispatchService->sendMessage(
                (string) $order->customer_phone,
                $message,
                $settings,
                "order_{$order->id}_paid_online"
            );
        } catch (\Throwable $e) {
            Log::warning("OrderNotificationService payment approved notify failed for #{$order->id}: ".$e->getMessage());
        }
    }

    public function notifyOrderCancelledAndRefunded(Order $order, string $reason, bool $refundedOnline): void
    {
        $settings = StoreSetting::current();
        if (! ($settings->whatsapp_order_updates_enabled ?? true) || empty($order->customer_phone)) {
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

        try {
            $this->dispatchService->sendMessage(
                (string) $order->customer_phone,
                $message,
                $settings,
                "order_{$order->id}_cancelled_refund"
            );
        } catch (\Throwable $e) {
            Log::warning("OrderNotificationService cancel/refund notify failed for #{$order->id}: ".$e->getMessage());
        }
    }

    /**
     * Sends automatic WhatsApp updates on order status transitions (to customer and, on dispatch, to courier).
     *
     * @return array<string, mixed>|null Courier WhatsApp dispatch result when dispatched to a courier.
     */
    public function notifyStatusChange(Order $order, string $newStatus, ?Courier $courier = null): ?array
    {
        $settings = StoreSetting::current();
        $storeName = $settings?->store_name ?: 'Pedido Feito';
        $shortCode = $order->short_code ?: strtoupper(substr((string) $order->id, 0, 5));

        if (($settings?->whatsapp_order_updates_enabled ?? true) && ! empty($order->customer_phone)) {
            $customerMsg = match ($newStatus) {
                'preparing' => "👨‍🍳 Olá {$order->customer_name}! Seu pedido *#{$shortCode}* entrou em preparo na cozinha da *{$storeName}*.",
                'ready' => $order->type === 'pickup'
                    ? "✅ Olá {$order->customer_name}! Seu pedido *#{$shortCode}* já está pronto para retirada no balcão da *{$storeName}*!"
                    : null,
                'dispatched' => "🛵 Olá {$order->customer_name}! Seu pedido *#{$shortCode}* saiu para entrega"
                    .($courier ? " com *{$courier->name}*" : '')
                    .'! Em breve chegará até você.',
                default => null,
            };

            if ($customerMsg !== null) {
                try {
                    $this->dispatchService->sendMessage(
                        (string) $order->customer_phone,
                        $customerMsg,
                        $settings,
                        "order_{$order->id}_{$newStatus}"
                    );
                } catch (\Throwable $e) {
                    Log::warning("OrderNotificationService customer notify failed for #{$order->id}: ".$e->getMessage());
                }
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
}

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

    public function notifyStatusChange(Order $order, string $newStatus, ?Courier $courier = null): void
    {
        $settings = StoreSetting::current();
        if (! ($settings->whatsapp_order_updates_enabled ?? true)) {
            return;
        }

        $storeName = $settings->store_name ?: 'Pedido Feito';
        $shortCode = $order->short_code ?: strtoupper(substr((string) $order->id, 0, 5));

        if (! empty($order->customer_phone)) {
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
            $address = trim((string) ($order->delivery_address ?? 'Retirada / Balcão'));
            if (! empty($order->delivery_complement)) {
                $address .= " ({$order->delivery_complement})";
            }

            $paymentStatus = $order->paid_at !== null
                ? '✅ JÁ PAGO ONLINE'
                : '💵 COBRAR NA ENTREGA: R$ '.number_format((float) $order->total_amount, 2, ',', '.');

            $mapsUrl = 'https://www.google.com/maps/search/?api=1&query='.urlencode($address);
            $routeInfoLine = '';
            try {
                $gmaps = app(GoogleMapsService::class);
                if ($gmaps->isConfigured($settings)) {
                    $quote = $gmaps->calculateDeliveryQuote($address, null, $settings);
                    if (! empty($quote['distance_text']) && ! empty($quote['duration_text'])) {
                        $routeInfoLine = "🛣️ Distância: {$quote['distance_text']} (~{$quote['duration_text']})\n";
                    }
                }
            } catch (\Throwable) {
                // Best-effort route distance enrichment
            }

            $courierMsg = "🛵 *Nova Entrega #{$shortCode}*\n"
                ."Cliente: {$order->customer_name}\n"
                ."Endereço: {$address}\n"
                .$routeInfoLine
                ."{$paymentStatus}\n"
                ."📍 Rota GPS: {$mapsUrl}";

            try {
                $this->dispatchService->sendMessage(
                    (string) $courier->phone,
                    $courierMsg,
                    $settings,
                    "courier_{$order->id}_{$courier->id}"
                );
            } catch (\Throwable $e) {
                Log::warning("OrderNotificationService courier notify failed for #{$order->id}: ".$e->getMessage());
            }
        }
    }
}

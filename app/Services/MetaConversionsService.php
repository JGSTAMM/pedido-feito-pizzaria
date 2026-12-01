<?php

namespace App\Services;

use App\Models\Order;
use App\Models\StoreSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MetaConversionsService
{
    /**
     * Sends a server-side Purchase event to Meta Conversions API (CAPI)
     * with SHA-256 normalized user_data and deduplicated event_id.
     *
     * @return array<string, mixed>
     */
    public function sendOrderPurchaseEvent(Order $order, ?StoreSetting $settings = null, ?string $eventId = null): array
    {
        $settings ??= StoreSetting::current();

        $pixelId = trim((string) ($settings?->meta_pixel_id ?: config('services.meta.pixel_id', '')));
        $token = trim((string) (
            $settings?->meta_capi_token
            ?: $settings?->meta_access_token
            ?: config('services.meta.capi_token')
            ?: config('services.meta.access_token', '')
        ));

        if ($pixelId === '' || $token === '') {
            return ['sent' => false, 'reason' => 'not_configured'];
        }

        $graphUrl = rtrim((string) config('services.meta.graph_url', 'https://graph.facebook.com/v22.0'), '/');
        $userData = [];

        $phoneDigits = preg_replace('/\D+/', '', (string) ($order->customer_phone ?? ''));
        if ($phoneDigits !== '') {
            if (! str_starts_with($phoneDigits, '55') && strlen($phoneDigits) <= 11) {
                $phoneDigits = '55'.$phoneDigits;
            }
            $userData['ph'] = [hash('sha256', $phoneDigits)];
        }

        if (! empty($order->customer_name)) {
            $firstName = mb_strtolower(trim(explode(' ', (string) $order->customer_name)[0]));
            if ($firstName !== '') {
                $userData['fn'] = [hash('sha256', $firstName)];
            }
        }

        $payload = [
            'data' => [
                [
                    'event_name' => 'Purchase',
                    'event_time' => time(),
                    'event_id' => $eventId ?: "order_{$order->id}",
                    'action_source' => 'website',
                    'event_source_url' => rtrim((string) config('app.url', 'http://127.0.0.1:8000'), '/').'/menu/checkout',
                    'user_data' => $userData,
                    'custom_data' => [
                        'currency' => 'BRL',
                        'value' => round((float) $order->total_amount, 2),
                        'order_id' => (string) $order->id,
                        'utm_campaign' => $order->utm_campaign,
                    ],
                ],
            ],
        ];

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(10)
                ->post("{$graphUrl}/{$pixelId}/events", $payload);

            return [
                'sent' => $response->successful(),
                'http_code' => $response->status(),
                'events_received' => $response->json('events_received'),
                'fbtrace_id' => $response->json('fbtrace_id'),
            ];
        } catch (\Throwable $e) {
            Log::warning('MetaConversionsService CAPI dispatch failed: '.$e->getMessage());

            return ['sent' => false, 'reason' => $e->getMessage()];
        }
    }
}

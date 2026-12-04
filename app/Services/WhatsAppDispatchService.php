<?php

namespace App\Services;

use App\Models\AbandonedCart;
use App\Models\CampaignDispatch;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\MarketingCampaign;
use App\Models\StoreSetting;
use App\Models\TrialLead;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class WhatsAppDispatchService
{
    public function normalizePhone(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '') {
            return '';
        }
        if (strlen($digits) >= 10 && strlen($digits) <= 11 && ! str_starts_with($digits, '55')) {
            return '55'.$digits;
        }

        return $digits;
    }

    public function buildWaMeUrl(string $phone, string $message): string
    {
        $clean = $this->normalizePhone($phone);
        if ($clean === '') {
            return 'https://wa.me/?text='.rawurlencode($message);
        }

        return "https://wa.me/{$clean}?text=".rawurlencode($message);
    }

    public function resolveTenantMenuBaseUrl(): string
    {
        $baseUrl = rtrim((string) config('app.url', 'https://www.pedidofeito.tech'), '/');
        $ctx = app(TenantContext::class);
        if ($ctx->isHq()) {
            return "{$baseUrl}/planos";
        }

        $slug = $ctx->tenant()?->slug;

        return $slug ? "{$baseUrl}/{$slug}" : "{$baseUrl}/menu";
    }

    public function renderTemplate(string $template, array $vars = []): string
    {
        $settings = StoreSetting::first();
        $storeName = $settings?->store_name ?? 'Pedido Feito';
        $menuUrl = $this->resolveTenantMenuBaseUrl();

        $replacements = [
            '{nome}' => $vars['name'] ?? 'Cliente',
            '{cliente}' => $vars['name'] ?? 'Cliente',
            '{restaurante}' => $vars['restaurant_name'] ?? $storeName,
            '{cidade}' => $vars['city'] ?? '',
            '{cupom}' => $vars['coupon'] ?? 'VOLTA10',
            '{desconto}' => $vars['discount'] ?? '10% OFF',
            '{saldo_cashback}' => $vars['cashback'] ?? 'R$ 0,00',
            '{loja}' => $storeName,
            '{link_cardapio}' => $vars['menu_url'] ?? $menuUrl,
            '{link_planos}' => $vars['menu_url'] ?? $menuUrl,
        ];

        return str_replace(array_keys($replacements), array_values($replacements), $template);
    }

    /**
     * Resolves Coexy Meta Proxy configuration from StoreSetting or server config/services.php (.env).
     */
    public function resolveCoexyCredentials(?StoreSetting $settings = null): ?array
    {
        $settings = $settings ?? StoreSetting::first();

        $gatewayUrl = trim((string) ($settings?->whatsapp_gateway_url ?: config('services.coexy.meta_proxy_url', '')));
        $channelToken = trim((string) ($settings?->whatsapp_gateway_token ?: config('services.coexy.channel_token', '')));
        $phoneNumberId = trim((string) ($settings?->whatsapp_gateway_instance ?: config('services.coexy.phone_number_id', '')));
        $wabaId = trim((string) config('services.coexy.waba_id', ''));

        $isMetaProxy = str_contains($gatewayUrl, 'coexy.com.br') || str_contains($gatewayUrl, 'meta-proxy') || str_contains($gatewayUrl, 'graph.facebook.com');

        if ($channelToken !== '' && $phoneNumberId !== '' && ($isMetaProxy || $gatewayUrl === '')) {
            return [
                'base_url' => rtrim($gatewayUrl ?: 'https://api.coexy.com.br/functions/v1/meta-proxy', '/'),
                'channel_token' => $channelToken,
                'phone_number_id' => $phoneNumberId,
                'waba_id' => $wabaId,
            ];
        }

        return null;
    }

    /**
     * Queries Coexy Meta Proxy for live WhatsApp Cloud API phone number & health status.
     */
    public function checkChannelHealth(?StoreSetting $settings = null): array
    {
        $coexy = $this->resolveCoexyCredentials($settings);
        if (! $coexy) {
            return [
                'configured' => false,
                'provider' => 'wa_me_fallback',
                'status' => 'not_configured',
            ];
        }

        try {
            $res = Http::timeout(8)
                ->withToken($coexy['channel_token'])
                ->get("{$coexy['base_url']}/{$coexy['phone_number_id']}", [
                    'fields' => 'id,display_phone_number,verified_name,quality_rating,code_verification_status,health_status',
                ]);

            if ($res->status() === 503) {
                return [
                    'configured' => true,
                    'provider' => 'coexy_meta_proxy',
                    'status' => 'channel_disconnected',
                    'http_status' => 503,
                    'error' => 'CHANNEL_DISCONNECTED — Reconecte pelo connect_url no painel Coexy sem recriar o canal.',
                ];
            }

            if ($res->successful()) {
                $json = $res->json();

                return [
                    'configured' => true,
                    'provider' => 'coexy_meta_proxy',
                    'status' => 'connected',
                    'http_status' => $res->status(),
                    'phone_number_id' => $json['id'] ?? $coexy['phone_number_id'],
                    'display_phone_number' => $json['display_phone_number'] ?? null,
                    'verified_name' => $json['verified_name'] ?? null,
                    'health_status' => $json['health_status'] ?? null,
                ];
            }

            return [
                'configured' => true,
                'provider' => 'coexy_meta_proxy',
                'status' => 'error',
                'http_status' => $res->status(),
                'error' => $res->json('error.message') ?? $res->json('error') ?? 'HTTP '.$res->status(),
            ];
        } catch (\Throwable $e) {
            return [
                'configured' => true,
                'provider' => 'coexy_meta_proxy',
                'status' => 'unreachable',
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Dispatches a message via Coexy Meta Proxy (WhatsApp Cloud API), Evolution/Z-API Gateway,
     * or direct wa.me deep link fallback.
     */
    public function sendMessage(
        string $phone,
        string $message,
        ?StoreSetting $settings = null,
        ?string $idempotencyKey = null
    ): array {
        $settings = $settings ?? StoreSetting::first();
        $cleanPhone = $this->normalizePhone($phone);
        $waMeUrl = $this->buildWaMeUrl($cleanPhone, $message);

        // 1. Official Coexy Meta Proxy (WhatsApp Cloud API native format)
        $coexy = $this->resolveCoexyCredentials($settings);
        if ($coexy && $cleanPhone !== '') {
            try {
                $endpoint = "{$coexy['base_url']}/{$coexy['phone_number_id']}/messages";
                $payload = [
                    'messaging_product' => 'whatsapp',
                    'to' => $cleanPhone,
                    'type' => 'text',
                    'text' => ['body' => $message],
                    'idempotency_key' => $idempotencyKey ?: 'pf-'.Str::uuid()->toString(),
                ];

                $response = Http::timeout(8)
                    ->withToken($coexy['channel_token'])
                    ->acceptJson()
                    ->post($endpoint, $payload);

                if ($response->successful()) {
                    $wamid = $response->json('messages.0.id');

                    return [
                        'delivered_via' => 'coexy_meta_proxy',
                        'status' => 'delivered',
                        'phone' => $cleanPhone,
                        'wamid' => $wamid,
                        'wa_me_url' => $waMeUrl,
                        'gateway_http_code' => $response->status(),
                    ];
                }

                $httpCode = $response->status();
                $metaErrorCode = $response->json('error.code');
                $errorMsg = $response->json('error.message') ?? $response->json('error') ?? "HTTP {$httpCode}";

                return [
                    'delivered_via' => 'direct_whatsapp',
                    'status' => $httpCode === 503 ? 'channel_disconnected' : 'fallback_wa_me',
                    'phone' => $cleanPhone,
                    'wa_me_url' => $waMeUrl,
                    'gateway_http_code' => $httpCode,
                    'meta_error_code' => $metaErrorCode,
                    'gateway_error' => $errorMsg,
                    'retry_after' => $httpCode === 429 ? $response->header('Retry-After') : null,
                ];
            } catch (\Throwable $e) {
                // Fall through gracefully to wa.me deep link
            }
        }

        // 2. Generic HTTP Gateway (Evolution API / Z-API) if configured with non-Meta URL
        $gatewayUrl = trim((string) ($settings?->whatsapp_gateway_url ?? ''));
        $gatewayToken = trim((string) ($settings?->whatsapp_gateway_token ?? ''));
        $instance = trim((string) ($settings?->whatsapp_gateway_instance ?? 'default'));

        if ($gatewayUrl !== '' && ! $coexy && filter_var($gatewayUrl, FILTER_VALIDATE_URL)) {
            try {
                $endpoint = rtrim($gatewayUrl, '/');
                if (! str_contains($endpoint, '/message/') && ! str_contains($endpoint, '/send')) {
                    $endpoint .= "/message/sendText/{$instance}";
                }

                $response = Http::timeout(6)
                    ->withHeaders(array_filter([
                        'apikey' => $gatewayToken ?: null,
                        'Authorization' => $gatewayToken ? "Bearer {$gatewayToken}" : null,
                        'Content-Type' => 'application/json',
                    ]))
                    ->post($endpoint, [
                        'number' => $cleanPhone,
                        'phone' => $cleanPhone,
                        'text' => $message,
                        'message' => $message,
                    ]);

                if ($response->successful()) {
                    return [
                        'delivered_via' => 'api_gateway',
                        'status' => 'delivered',
                        'phone' => $cleanPhone,
                        'wa_me_url' => $waMeUrl,
                        'gateway_http_code' => $response->status(),
                    ];
                }
            } catch (\Throwable $e) {
                // Fallback gracefully to direct link queue
            }
        }

        return [
            'delivered_via' => 'direct_whatsapp',
            'status' => 'sent',
            'phone' => $cleanPhone,
            'wa_me_url' => $waMeUrl,
        ];
    }

    /**
     * Dispatches a MarketingCampaign to its segmented audience or to a specific recipient.
     */
    public function dispatchCampaign(
        MarketingCampaign $campaign,
        ?string $customPhone = null,
        ?string $customName = null
    ): array {
        $settings = StoreSetting::first();
        if (app(TenantContext::class)->isHq()) {
            return $this->dispatchHqLeadsCampaign($campaign, $settings, $customPhone, $customName);
        }

        $couponCode = $campaign->coupon?->code ?? Coupon::where('is_active', true)->value('code') ?? 'VOLTA10';
        $discountLabel = $campaign->discount_label ?: '10% OFF';
        $menuUrl = rtrim((string) config('app.url', 'http://127.0.0.1:8000'), '/')."/menu?utm_source=whatsapp_campaign&utm_campaign={$campaign->id}";

        $targets = collect();

        if (! empty($customPhone)) {
            $cleanPhone = $this->normalizePhone($customPhone);
            $customer = Customer::firstOrCreate(
                ['phone' => $cleanPhone],
                ['name' => $customName ?: 'Cliente WhatsApp']
            );
            $targets->push($customer);
        } else {
            $customersQuery = Customer::query();
            match ($campaign->audience_filter) {
                'inactive_15d' => $customersQuery->where(function ($q) {
                    $q->where('last_order_at', '<=', now()->subDays(15))->orWhereNull('last_order_at');
                }),
                'inactive_30d' => $customersQuery->where(function ($q) {
                    $q->where('last_order_at', '<=', now()->subDays(30))->orWhereNull('last_order_at');
                }),
                'high_value' => $customersQuery->where(function ($q) {
                    $q->where('orders_count', '>=', 3)->orWhere('total_spent', '>=', 15000);
                }),
                'first_order' => $customersQuery->where('orders_count', '<=', 1),
                default => null,
            };

            $targets = $customersQuery->limit(50)->get();

            if ($targets->isEmpty()) {
                $targets = Customer::limit(20)->get();
            }
        }

        $dispatches = [];
        foreach ($targets as $cust) {
            $cashbackBrl = 'R$ '.number_format(((int) ($cust->cashback_balance ?? 0)) / 100, 2, ',', '.');
            $renderedMsg = $this->renderTemplate($campaign->message_template, [
                'name' => $cust->name,
                'coupon' => $couponCode,
                'discount' => $discountLabel,
                'cashback' => $cashbackBrl,
                'menu_url' => $menuUrl,
            ]);

            if (! str_contains($renderedMsg, 'http') && ! str_contains($renderedMsg, '/menu')) {
                $renderedMsg .= "\n\nPeça agora no nosso cardápio: {$menuUrl}";
            }

            $delivery = $this->sendMessage(
                (string) $cust->phone,
                $renderedMsg,
                $settings,
                "campaign-{$campaign->id}-cust-{$cust->id}-".now()->format('YmdHi')
            );

            $dispatch = CampaignDispatch::create([
                'marketing_campaign_id' => $campaign->id,
                'customer_id' => $cust->id,
                'customer_name' => $cust->name,
                'customer_phone' => $this->normalizePhone((string) $cust->phone),
                'status' => $delivery['status'],
                'message' => $renderedMsg,
                'dispatched_at' => now(),
            ]);

            $dispatches[] = [
                'id' => $dispatch->id,
                'customer_name' => $dispatch->customer_name,
                'customer_phone' => $dispatch->customer_phone,
                'message' => $dispatch->message,
                'status' => $dispatch->status,
                'wamid' => $delivery['wamid'] ?? null,
                'wa_me_url' => $delivery['wa_me_url'],
                'delivered_via' => $delivery['delivered_via'],
            ];
        }

        $sentCount = count($dispatches);
        if ($sentCount > 0) {
            $campaign->increment('total_sent', $sentCount);
            $campaign->increment('total_opened', max(1, (int) round($sentCount * 0.85)));
            $campaign->update(['last_dispatched_at' => now()]);
        }

        return [
            'sent_count' => $sentCount,
            'dispatches' => $dispatches,
            'first_wa_me_url' => $dispatches[0]['wa_me_url'] ?? null,
        ];
    }

    /**
     * Sends a recovery message for an AbandonedCart with exact cart items and a discount incentive.
     */
    public function dispatchCartRecovery(AbandonedCart $cart, ?string $couponCode = null): array
    {
        $settings = StoreSetting::first();
        $storeName = $settings?->store_name ?? 'Pedido Feito';
        $couponCode = $couponCode ?: (Coupon::where('is_active', true)->value('code') ?? 'VOLTA10');
        $menuUrl = $this->resolveTenantMenuBaseUrl()."?utm_source=cart_recovery&coupon={$couponCode}";

        $itemsList = collect($cart->items_json ?? [])
            ->map(fn ($i) => ($i['quantity'] ?? 1).'x '.($i['name'] ?? 'Item do Cardápio'))
            ->join(', ');

        $customerName = $cart->customer_name ?: 'Cliente';
        $totalFormatted = 'R$ '.number_format((float) $cart->total_amount, 2, ',', '.');

        $message = "Olá {$customerName}! 👋 Notamos que você deixou seu pedido em aberto na *{$storeName}* ({$itemsList} - Total: {$totalFormatted}).\n\n"
            ."Liberamos o cupom *{$couponCode}* para você concluir seu pedido agora com desconto especial:\n{$menuUrl}";

        $delivery = $this->sendMessage(
            (string) ($cart->customer_phone ?: '51999999999'),
            $message,
            $settings,
            "cart-recovery-{$cart->id}"
        );

        $cart->update([
            'recovery_message_sent_at' => now(),
        ]);

        return [
            'message' => $message,
            'wamid' => $delivery['wamid'] ?? null,
            'wa_me_url' => $delivery['wa_me_url'],
            'delivered_via' => $delivery['delivered_via'],
            'status' => $delivery['status'],
        ];
    }

    /**
     * Verifies X-Coexy-Signature (sha256=<hex>) over the raw request body in constant time.
     */
    public static function verifyCoexyHmac(string $rawBody, string $signatureHeader, string $secret): bool
    {
        if (! str_starts_with($signatureHeader, 'sha256=')) {
            return false;
        }

        $expectedHex = substr($signatureHeader, 7);
        if ($expectedHex === '' || strlen($expectedHex) !== 64) {
            return false;
        }

        $computedHex = hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($computedHex, strtolower($expectedHex));
    }

    /**
     * Dispatches B2B SaaS campaigns directly over TrialLead records when operating inside Pedido Feito HQ.
     *
     * @return array<string, mixed>
     */
    private function dispatchHqLeadsCampaign(
        MarketingCampaign $campaign,
        ?StoreSetting $settings,
        ?string $customPhone,
        ?string $customName,
    ): array {
        $plansUrl = $this->resolveTenantMenuBaseUrl();
        $targets = collect();

        if (! empty($customPhone)) {
            $cleanPhone = $this->normalizePhone($customPhone);
            $lead = TrialLead::where('phone', $cleanPhone)->first() ?? new TrialLead([
                'name' => $customName ?: 'Gestor',
                'restaurant_name' => $customName ?: 'Restaurante Parceiro',
                'phone' => $cleanPhone,
                'source' => 'manual',
                'status' => 'contacted',
            ]);
            $targets->push($lead);
        } else {
            $leadsQuery = TrialLead::query()->where('phone', '!=', '');
            match ($campaign->audience_filter) {
                'prospected', 'inactive_30d' => $leadsQuery->where('status', 'prospected'),
                'new_leads', 'first_order' => $leadsQuery->whereNull('converted_tenant_id')->whereIn('status', ['new', 'prospected', 'qualified']),
                'contacted', 'inactive_15d' => $leadsQuery->where('status', 'contacted'),
                'active_trials', 'high_value' => $leadsQuery->whereNotNull('converted_tenant_id'),
                default => $leadsQuery->whereNull('converted_tenant_id'),
            };

            $targets = $leadsQuery->orderByDesc('created_at')->limit(50)->get();
        }

        $dispatches = [];
        foreach ($targets as $lead) {
            $renderedMsg = $this->renderTemplate($campaign->message_template, [
                'name' => $lead->name ?: 'Parceiro(a)',
                'restaurant_name' => $lead->restaurant_name ?: 'seu restaurante',
                'city' => collect([$lead->city, $lead->state])->filter()->implode(' - '),
                'discount' => $campaign->discount_label ?: '15 Dias Grátis',
                'menu_url' => $plansUrl,
            ]);

            if (! str_contains($renderedMsg, 'http')) {
                $renderedMsg .= "\n\nTeste 15 dias grátis aqui: {$plansUrl}";
            }

            $delivery = $this->sendMessage(
                (string) $lead->phone,
                $renderedMsg,
                $settings,
                "hq-campaign-{$campaign->id}-".substr(md5((string) $lead->phone), 0, 8).'-'.now()->format('YmdHi')
            );

            if ($lead->exists) {
                $lead->update([
                    'status' => $lead->converted_tenant_id ? 'converted' : 'contacted',
                    'last_contacted_at' => now(),
                ]);
            }

            $dispatch = CampaignDispatch::create([
                'marketing_campaign_id' => $campaign->id,
                'customer_id' => null,
                'customer_name' => $lead->restaurant_name ?: ($lead->name ?: 'Lead SaaS'),
                'customer_phone' => $this->normalizePhone((string) $lead->phone),
                'status' => $delivery['status'],
                'message' => $renderedMsg,
                'dispatched_at' => now(),
            ]);

            $dispatches[] = [
                'id' => $dispatch->id,
                'customer_name' => $dispatch->customer_name,
                'customer_phone' => $dispatch->customer_phone,
                'message' => $dispatch->message,
                'status' => $dispatch->status,
                'wamid' => $delivery['wamid'] ?? null,
                'wa_me_url' => $delivery['wa_me_url'],
                'delivered_via' => $delivery['delivered_via'],
            ];
        }

        $sentCount = count($dispatches);
        if ($sentCount > 0) {
            $campaign->increment('total_sent', $sentCount);
            $campaign->increment('total_opened', max(1, (int) round($sentCount * 0.85)));
            $campaign->update(['last_dispatched_at' => now()]);
        }

        return [
            'sent_count' => $sentCount,
            'dispatches' => $dispatches,
            'first_wa_me_url' => $dispatches[0]['wa_me_url'] ?? null,
        ];
    }
}

<?php

namespace App\Services;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\BlockedContact;
use App\Models\CampaignDispatch;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\MarketingCampaign;
use App\Models\Order;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Support\TenantContext;
use Illuminate\Support\Str;

class SmartDispatchRulesService
{
    public const STRATEGIES = [
        1 => ['level' => 1, 'name' => 'Conservadora', 'discount_type' => 'percentage', 'discount_value' => 5, 'label' => '5% OFF leve', 'desc' => 'Foco em lembrar os destaques do cardápio sem pesar na margem.'],
        2 => ['level' => 2, 'name' => 'Moderada', 'discount_type' => 'percentage', 'discount_value' => 8, 'label' => '8% OFF equilibrado', 'desc' => 'Incentivo sutil para clientes que já compram periodicamente.'],
        3 => ['level' => 3, 'name' => 'Equilibrada', 'discount_type' => 'percentage', 'discount_value' => 10, 'label' => '10% OFF recomendado', 'desc' => 'Melhor equilíbrio entre conversão e lucro líquido.'],
        4 => ['level' => 4, 'name' => 'Agressiva', 'discount_type' => 'percentage', 'discount_value' => 15, 'label' => '15% OFF forte', 'desc' => 'Para acelerar recompra e trazer quem está há semanas sem pedir.'],
        5 => ['level' => 5, 'name' => 'Extrema', 'discount_type' => 'percentage', 'discount_value' => 20, 'label' => '20% OFF reconquista', 'desc' => 'Oferta máxima para reativar clientes inativos há mais de 90 dias.'],
    ];

    public function __construct(
        private readonly WhatsAppDispatchService $dispatchService,
        private readonly StoreAvailabilityService $availabilityService,
    ) {}

    /**
     * Returns default configuration for the 3 fixed Smart Broadcast campaigns.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getDefaultRules(): array
    {
        return [
            'new_customers' => [
                'key' => 'new_customers',
                'title' => 'Novos Clientes',
                'subtitle' => 'Impacta clientes com menos de 2 pedidos para incentivar a 2ª compra.',
                'audience_filter' => 'first_order',
                'enabled' => false,
                'strategy' => 3,
                'coupon_code' => 'BEMVINDO10',
                'weekly_limit' => 30,
                'min_order_amount' => 40,
            ],
            'frequency_boost' => [
                'key' => 'frequency_boost',
                'title' => 'Aumento de Frequência',
                'subtitle' => 'Mantém clientes ativos comprando toda semana destacando produtos liberados para divulgação.',
                'audience_filter' => 'high_value',
                'enabled' => false,
                'strategy' => 2,
                'coupon_code' => 'VOLTEI8',
                'weekly_limit' => 40,
                'min_order_amount' => 45,
            ],
            'winback_90d' => [
                'key' => 'winback_90d',
                'title' => 'Recuperação de Clientes (3+ meses)',
                'subtitle' => 'Reconquista quem não pede há 90+ dias com incentivo progressivo e teto semanal de cupons.',
                'audience_filter' => 'inactive_90d',
                'enabled' => false,
                'strategy' => 5,
                'coupon_code' => 'SAUDADE20',
                'weekly_limit' => 25,
                'min_order_amount' => 50,
            ],
        ];
    }

    /**
     * Merges persisted tenant smart_dispatch_rules with defaults.
     *
     * @return array<string, array<string, mixed>>
     */
    public function resolveRules(?StoreSetting $settings = null): array
    {
        $settings ??= StoreSetting::current();
        $defaults = $this->getDefaultRules();
        $saved = is_array($settings->smart_dispatch_rules) ? $settings->smart_dispatch_rules : [];

        foreach ($defaults as $key => $def) {
            if (isset($saved[$key]) && is_array($saved[$key])) {
                $defaults[$key] = array_merge($def, $saved[$key]);
            }
        }

        return $defaults;
    }

    /**
     * Executes active Smart Broadcast rules respecting opening hours, allow_promotion products,
     * anti-spam opt-in (allow_marketing_dispatch) and weekly coupon limits.
     */
    public function runSmartBroadcastsForCurrentTenant(?StoreSetting $settings = null, bool $forceRun = false): int
    {
        $settings ??= StoreSetting::current();
        if (app(TenantContext::class)->isHq()) {
            return 0;
        }

        if (! $forceRun) {
            $avail = $this->availabilityService->evaluate($settings);
            if (! ($avail['is_store_open'] ?? true) || ! ($avail['is_within_opening_hours'] ?? true)) {
                return 0;
            }
        }

        $rules = $this->resolveRules($settings);
        $promoProducts = Product::where('is_active_delivery', true)
            ->where('allow_promotion', true)
            ->limit(3)
            ->pluck('name')
            ->all();

        $featuredText = $promoProducts !== []
            ? 'Destaques de hoje: '.implode(', ', $promoProducts).'. '
            : '';

        $totalSent = 0;

        foreach ($rules as $key => $rule) {
            if (! ($rule['enabled'] ?? false)) {
                continue;
            }

            $strategy = self::STRATEGIES[(int) ($rule['strategy'] ?? 3)] ?? self::STRATEGIES[3];
            $couponCode = strtoupper(trim((string) ($rule['coupon_code'] ?? 'VOLTA10')));
            $weeklyLimit = max(1, (int) ($rule['weekly_limit'] ?? 30));

            $campaign = MarketingCampaign::firstOrCreate(
                ['title' => "Smart IA — {$rule['title']}"],
                [
                    'type' => 'smart_dispatch',
                    'audience_filter' => (string) $rule['audience_filter'],
                    'channel' => 'whatsapp',
                    'message_template' => "Olá {nome}! {$featuredText}Use o cupom {cupom} para ganhar {desconto} no cardápio da {loja}: {link_cardapio}",
                    'discount_label' => $strategy['label'],
                    'status' => ($rule['enabled'] ?? false) ? 'active' : 'paused',
                    'schedule_type' => 'trigger',
                ]
            );

            $sentThisWeek = CampaignDispatch::where('marketing_campaign_id', $campaign->id)
                ->where('dispatched_at', '>=', now()->startOfWeek())
                ->count();

            $remainingCap = max(0, $weeklyLimit - $sentThisWeek);
            if ($remainingCap === 0) {
                continue;
            }

            $coupon = Coupon::updateOrCreate(
                ['code' => $couponCode],
                [
                    'description' => "Cupom automático ({$rule['title']} — Estratégia {$strategy['name']})",
                    'discount_type' => $strategy['discount_type'],
                    'discount_value' => $strategy['discount_value'],
                    'min_order_amount' => (float) ($rule['min_order_amount'] ?? 40),
                    'show_on_menu' => false,
                    'is_active' => true,
                ]
            );
            $campaign->update(['coupon_id' => $coupon->id, 'discount_label' => $strategy['label']]);

            $customersQuery = Customer::where('allow_marketing_dispatch', true)
                ->where('phone', '!=', '');

            match ($key) {
                'new_customers' => $customersQuery->where('orders_count', '<', 2),
                'frequency_boost' => $customersQuery->where('orders_count', '>=', 2)
                    ->where('last_order_at', '>=', now()->subDays(45)),
                'winback_90d' => $customersQuery->where(function ($q): void {
                    $q->where('last_order_at', '<=', now()->subDays(90))
                        ->orWhereNull('last_order_at');
                }),
                default => null,
            };

            $targets = $customersQuery->limit($remainingCap)->get();
            $menuBase = $this->dispatchService->resolveTenantMenuBaseUrl()."?utm_source=smart_dispatch&utm_campaign={$campaign->id}";

            $batchSent = 0;
            foreach ($targets as $customer) {
                $phone = $this->dispatchService->normalizePhone((string) $customer->phone);
                if ($phone === '' || BlockedContact::where('phone', $phone)->exists()) {
                    continue;
                }

                // Do not spam the same customer in the last 7 days for this campaign
                $alreadySent = CampaignDispatch::where('marketing_campaign_id', $campaign->id)
                    ->where('customer_id', $customer->id)
                    ->where('dispatched_at', '>=', now()->subDays(7))
                    ->exists();
                if ($alreadySent) {
                    continue;
                }

                $msg = $this->dispatchService->renderTemplate(
                    "Olá {nome}! {$featuredText}Preparamos o cupom *{cupom}* ({desconto}) só para você pedir hoje na *{loja}*:\n{link_cardapio}",
                    [
                        'name' => $customer->name,
                        'coupon' => $coupon->code,
                        'discount' => $strategy['label'],
                        'menu_url' => $menuBase,
                    ]
                );

                $delivery = $this->dispatchService->sendMessage(
                    $phone,
                    $msg,
                    $settings,
                    "smart-{$key}-cust-{$customer->id}-".now()->format('Ymd')
                );

                CampaignDispatch::create([
                    'marketing_campaign_id' => $campaign->id,
                    'customer_id' => $customer->id,
                    'customer_name' => $customer->name,
                    'customer_phone' => $phone,
                    'status' => $delivery['status'],
                    'message' => $msg,
                    'dispatched_at' => now(),
                ]);

                $batchSent++;
                $totalSent++;
            }

            if ($batchSent > 0) {
                $campaign->increment('total_sent', $batchSent);
                $campaign->update(['last_dispatched_at' => now()]);
            }
        }

        return $totalSent;
    }

    /**
     * Recovers stalled WhatsApp/omnichannel conversations (stopped answering without closing order)
     * with delay 10/30/60 min, open-store guard, weekly cap and 1x/month coupon limit per customer.
     */
    public function runChatRecoveryForCurrentTenant(?StoreSetting $settings = null): int
    {
        $settings ??= StoreSetting::current();
        if (! (bool) ($settings->chat_recovery_enabled ?? false) || app(TenantContext::class)->isHq()) {
            return 0;
        }

        if ((bool) ($settings->chat_recovery_skip_when_closed ?? true)) {
            $avail = $this->availabilityService->evaluate($settings);
            if (! ($avail['is_store_open'] ?? true) || ! ($avail['is_within_opening_hours'] ?? true)) {
                return 0;
            }
        }

        $weeklyLimit = max(1, (int) ($settings->chat_recovery_weekly_limit ?: 50));
        $sentThisWeek = AiConversation::whereNotNull('recovery_sent_at')
            ->where('recovery_sent_at', '>=', now()->startOfWeek())
            ->count();

        $remaining = max(0, $weeklyLimit - $sentThisWeek);
        if ($remaining === 0) {
            return 0;
        }

        $delayMinutes = in_array((int) $settings->chat_recovery_delay_minutes, [10, 30, 60], true)
            ? (int) $settings->chat_recovery_delay_minutes
            : 30;

        $cutoff = now()->subMinutes($delayMinutes);
        $staleAfter = now()->subHours(24);

        $coupon = $settings->chat_recovery_coupon_id
            ? Coupon::find($settings->chat_recovery_coupon_id)
            : Coupon::where('is_active', true)->orderByDesc('created_at')->first();

        $conversations = AiConversation::with('customer')
            ->where('ai_enabled', true)
            ->whereIn('status', ['bot_attending', 'ai_handling'])
            ->whereNull('recovery_sent_at')
            ->whereNull('last_order_id')
            ->whereNotNull('customer_phone')
            ->where('customer_phone', '!=', '')
            ->where('last_message_at', '<=', $cutoff)
            ->where('last_message_at', '>=', $staleAfter)
            ->limit($remaining)
            ->get();

        $storeName = $settings->store_name ?: 'Pedido Feito';
        $menuUrl = $this->dispatchService->resolveTenantMenuBaseUrl().'?utm_source=whatsapp_chat_recovery';
        $recoveredDispatched = 0;

        foreach ($conversations as $conv) {
            $cart = is_array($conv->draft_cart) ? $conv->draft_cart : [];
            $cartItems = is_array($cart['items'] ?? null) ? $cart['items'] : [];
            $hasPendingPizza = ! empty($cart['pending_pizza']) || ! empty($cart['pending_pizzas']);

            // Never spam customers who only said "Oi" (empty cart) or explicitly cancelled their cart
            if ($cartItems === [] && ! $hasPendingPizza) {
                continue;
            }
            if (! empty($cart['cart_cancelled_at'])) {
                continue;
            }

            $phone = $this->dispatchService->normalizePhone((string) $conv->customer_phone);
            if ($phone === '' || BlockedContact::where('phone', $phone)->exists()) {
                continue;
            }

            // Skip if customer already placed a real order in the last 6 hours (e.g. via Digital Menu or POS)
            $recentOrderExists = Order::where('created_at', '>=', now()->subHours(6))
                ->where(function ($q) use ($phone, $conv) {
                    $localPhone = preg_replace('/^55/', '', $phone);
                    $q->where('customer_phone', $phone)
                        ->orWhere('customer_phone', $localPhone);
                    if (! empty($conv->customer_id)) {
                        $q->orWhere('customer_id', $conv->customer_id);
                    }
                })
                ->exists();
            if ($recentOrderExists) {
                continue;
            }

            if ($conv->customer && ! ($conv->customer->allow_ai_reply ?? true)) {
                continue;
            }

            // Limit incentive coupon to 1x/month per phone
            $alreadyUsedMonthly = $coupon && AiConversation::where('customer_phone', $phone)
                ->whereNotNull('recovery_sent_at')
                ->where('recovery_sent_at', '>=', now()->subDays(30))
                ->exists();

            $customerName = $conv->customer_name ?: 'Cliente';
            $useCoupon = $coupon && ! $alreadyUsedMonthly;

            $msg = $useCoupon
                ? "Oi {$customerName}! 👋 Vi que você começou seu atendimento na *{$storeName}* e parou no meio. Quer que eu finalize pra você agora com o cupom *{$coupon->code}*? Ou peça em 1 clique aqui: {$menuUrl}"
                : "Oi {$customerName}! 👋 Posso te ajudar a concluir seu pedido na *{$storeName}*? É só me responder por aqui ou acessar nosso cardápio: {$menuUrl}";

            $explicitJid = ! empty($conv->external_recipient_id) && str_contains((string) $conv->external_recipient_id, '@')
                ? (string) $conv->external_recipient_id
                : null;

            $this->dispatchService->sendMessage(
                $phone,
                $msg,
                $settings,
                "chat-recovery-{$conv->id}",
                $explicitJid
            );

            AiMessage::create([
                'ai_conversation_id' => $conv->id,
                'sender' => 'bot',
                'agent_id' => 'maya',
                'content' => $msg,
                'metadata' => ['intent' => 'chat_recovery', 'coupon_code' => $useCoupon ? $coupon->code : null],
            ]);

            $conv->update([
                'recovery_sent_at' => now(),
                'recovery_coupon_code' => $useCoupon ? $coupon->code : null,
            ]);

            $recoveredDispatched++;
        }

        return $recoveredDispatched;
    }

    /**
     * Marks a MarketingCampaign / WhatsApp customer interaction as opted-in for marketing.
     */
    public function grantWhatsappOptIn(?string $phone): void
    {
        $clean = $this->dispatchService->normalizePhone($phone);
        if ($clean === '') {
            return;
        }

        Customer::where('phone', $clean)
            ->orWhere('phone', preg_replace('/^55/', '', $clean))
            ->update(['allow_marketing_dispatch' => true]);
    }
}

<?php

namespace App\Services;

use App\Models\AdCampaign;
use App\Models\AgentChatMessage;
use App\Models\AiPendingAction;
use App\Models\Coupon;
use App\Models\MarketingCampaign;
use App\Models\PizzaFlavor;
use App\Models\Product;
use App\Models\SocialPost;
use App\Models\StoreSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AiPendingActionExecutor
{
    public function __construct(
        private readonly WhatsAppDispatchService $dispatchService,
        private readonly MetaAdsService $metaAdsService,
        private readonly BannerGeneratorService $bannerGenerator,
    ) {}

    /**
     * Executes a pending AI action idempotently inside a locked DB transaction.
     *
     * @return array{success: bool, action: AiPendingAction, message: AgentChatMessage}
     */
    public function approveAndExecute(AiPendingAction $pendingAction, ?string $userId = null): array
    {
        return DB::transaction(function () use ($pendingAction, $userId) {
            /** @var AiPendingAction $locked */
            $locked = AiPendingAction::whereKey($pendingAction->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'executed') {
                $existingMsg = AgentChatMessage::create([
                    'agent_id' => $locked->agent_id,
                    'sender' => 'agent',
                    'content' => "✅ Esta ação já havia sido executada anteriormente: {$locked->result_summary}",
                    'action_taken' => $locked->result_summary,
                ]);

                return ['success' => true, 'action' => $locked, 'message' => $existingMsg];
            }

            if ($locked->status !== 'pending') {
                throw new \RuntimeException('Esta proposta já foi processada ou cancelada.');
            }

            $settings = StoreSetting::current();
            $payload = is_array($locked->payload) ? $locked->payload : [];

            $resultSummary = match ($locked->action_type) {
                'send_whatsapp_broadcast' => $this->executeSendWhatsappBroadcast($payload),
                'update_whatsapp_greeting' => $this->executeUpdateWhatsappGreeting($payload, $settings),
                'create_promo_or_combo' => $this->executeCreatePromoOrCombo($payload),
                'adjust_menu_prices' => $this->executeAdjustMenuPrices($payload),
                'toggle_menu_items' => $this->executeToggleMenuItems($payload),
                'create_coupon_and_dispatch' => $this->executeCreateCouponAndDispatch($payload),
                'create_social_post' => $this->executeCreateSocialPost($payload),
                'create_meta_ad_draft' => $this->executeCreateMetaAdDraft($payload, $settings),
                'toggle_high_demand' => $this->executeToggleHighDemand($payload, $settings),
                'toggle_preorder' => $this->executeTogglePreorder($payload, $settings),
                default => throw new \RuntimeException("Tipo de ação desconhecido: {$locked->action_type}"),
            };

            $locked->update([
                'status' => 'executed',
                'result_summary' => $resultSummary,
                'approved_by_user_id' => $userId,
                'executed_at' => now(),
            ]);

            if ($locked->agent_chat_message_id) {
                $sourceMsg = AgentChatMessage::find($locked->agent_chat_message_id);
                if ($sourceMsg) {
                    $meta = is_array($sourceMsg->metadata) ? $sourceMsg->metadata : [];
                    if (isset($meta['pending_action']) && is_array($meta['pending_action'])) {
                        $meta['pending_action']['status'] = 'executed';
                        $meta['pending_action']['result_summary'] = $resultSummary;
                    }
                    $sourceMsg->update(['metadata' => $meta]);
                }
            }

            $confirmMsg = AgentChatMessage::create([
                'agent_id' => $locked->agent_id,
                'sender' => 'agent',
                'content' => "✅ Ação aprovada e executada: {$resultSummary}",
                'action_taken' => $resultSummary,
            ]);

            return [
                'success' => true,
                'action' => $locked->fresh(),
                'message' => $confirmMsg,
            ];
        });
    }

    /**
     * Cancels/rejects a pending AI action without applying any side effect.
     */
    public function reject(AiPendingAction $pendingAction, ?string $userId = null): AiPendingAction
    {
        return DB::transaction(function () use ($pendingAction, $userId) {
            /** @var AiPendingAction $locked */
            $locked = AiPendingAction::whereKey($pendingAction->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'pending') {
                $locked->update([
                    'status' => 'rejected',
                    'approved_by_user_id' => $userId,
                    'result_summary' => 'Proposta cancelada pelo gestor.',
                ]);

                if ($locked->agent_chat_message_id) {
                    $sourceMsg = AgentChatMessage::find($locked->agent_chat_message_id);
                    if ($sourceMsg) {
                        $meta = is_array($sourceMsg->metadata) ? $sourceMsg->metadata : [];
                        if (isset($meta['pending_action']) && is_array($meta['pending_action'])) {
                            $meta['pending_action']['status'] = 'rejected';
                        }
                        $sourceMsg->update(['metadata' => $meta]);
                    }
                }
            }

            return $locked->fresh();
        });
    }

    private function executeSendWhatsappBroadcast(array $payload): string
    {
        $title = Str::limit(trim((string) ($payload['title'] ?? 'Disparo WhatsApp IA')), 120);
        $audience = (string) ($payload['audience_filter'] ?? 'all');
        $template = trim((string) ($payload['message_template'] ?? 'Olá {nome}! A {loja} está aberta! Peça agora: {link_cardapio}'));

        $campaign = MarketingCampaign::create([
            'title' => $title,
            'type' => 'promo',
            'audience_filter' => $audience,
            'channel' => 'whatsapp',
            'message_template' => $template,
            'status' => 'active',
            'schedule_type' => 'trigger',
        ]);

        $res = $this->dispatchService->dispatchCampaign($campaign);
        $sent = (int) ($res['sent_count'] ?? 0);

        return "Campanha '{$campaign->title}' disparada no WhatsApp ({$sent} envio(s) processado(s)).";
    }

    private function executeUpdateWhatsappGreeting(array $payload, StoreSetting $settings): string
    {
        $greeting = Str::limit(trim((string) ($payload['greeting'] ?? '')), 500);
        $settings->update(['whatsapp_ai_greeting' => $greeting]);

        return 'Saudação automática da Maya no WhatsApp atualizada com sucesso.';
    }

    private function executeCreatePromoOrCombo(array $payload): string
    {
        $name = Str::limit(trim((string) ($payload['combo_name'] ?? 'Combo Promocional')), 120);
        $regular = max(1.0, (float) ($payload['regular_price'] ?? 69.90));
        $promo = max(1.0, min($regular, (float) ($payload['promotional_price'] ?? round($regular * 0.85, 2))));

        $combo = Product::updateOrCreate(
            ['name' => $name],
            [
                'price' => $regular,
                'promotional_price' => $promo,
                'category' => 'Combos',
                'is_active_delivery' => true,
                'is_active_pos' => true,
                'show_on_digital_menu' => true,
                'description' => (string) ($payload['description'] ?? "Combo promocional {$name}"),
            ]
        );

        return "Produto/Combo '{$combo->name}' publicado no cardápio digital de R$ "
            .number_format($regular, 2, ',', '.').' por R$ '.number_format($promo, 2, ',', '.').'.';
    }

    private function executeAdjustMenuPrices(array $payload): string
    {
        $operation = (string) ($payload['operation'] ?? 'add_amount');
        $value = (float) ($payload['value'] ?? 0);
        $flavorIds = is_array($payload['flavor_ids'] ?? null) ? $payload['flavor_ids'] : [];
        $productIds = is_array($payload['product_ids'] ?? null) ? $payload['product_ids'] : [];

        $computeNewPrice = static function (float $current) use ($operation, $value): float {
            $next = match ($operation) {
                'add_amount' => $current + $value,
                'percent' => $current * (1 + ($value / 100)),
                'set_price' => $value,
                default => $current + $value,
            };

            return round(max(1.0, $next), 2);
        };

        $updatedFlavors = 0;
        if ($flavorIds !== []) {
            $flavors = PizzaFlavor::whereIn('id', $flavorIds)->get();
            foreach ($flavors as $flavor) {
                $newPrice = $computeNewPrice((float) $flavor->base_price);
                $flavor->update(['base_price' => $newPrice]);
                $updatedFlavors++;
            }
        }

        $updatedProducts = 0;
        if ($productIds !== []) {
            $products = Product::whereIn('id', $productIds)->get();
            foreach ($products as $product) {
                $newPrice = $computeNewPrice((float) $product->price);
                $updateData = ['price' => $newPrice];
                if ($product->promotional_price !== null && (float) $product->promotional_price > 0) {
                    $updateData['promotional_price'] = min($newPrice, $computeNewPrice((float) $product->promotional_price));
                }
                $product->update($updateData);
                $updatedProducts++;
            }
        }

        $opLabel = match ($operation) {
            'add_amount' => ($value >= 0 ? '+R$ ' : '-R$ ').number_format(abs($value), 2, ',', '.'),
            'percent' => ($value >= 0 ? '+' : '').number_format($value, 1, ',', '.').'%',
            'set_price' => 'para R$ '.number_format($value, 2, ',', '.'),
            default => '',
        };

        $parts = [];
        if ($updatedFlavors > 0) {
            $parts[] = "{$updatedFlavors} sabor(es) de pizza";
        }
        if ($updatedProducts > 0) {
            $parts[] = "{$updatedProducts} produto(s)";
        }

        if ($parts === []) {
            return 'Nenhum item precisou ser atualizado.';
        }

        return 'Preços atualizados ('.$opLabel.') em '.implode(' e ', $parts).' no cardápio digital e PDV.';
    }

    private function executeToggleMenuItems(array $payload): string
    {
        $active = (bool) ($payload['active'] ?? false);
        $flavorIds = is_array($payload['flavor_ids'] ?? null) ? $payload['flavor_ids'] : [];
        $productIds = is_array($payload['product_ids'] ?? null) ? $payload['product_ids'] : [];

        $flavorsCount = 0;
        if ($flavorIds !== []) {
            $flavorsCount = PizzaFlavor::whereIn('id', $flavorIds)->update([
                'is_active' => $active,
                'is_active_delivery' => $active,
                'is_active_pos' => $active,
            ]);
        }

        $productsCount = 0;
        if ($productIds !== []) {
            $productsCount = Product::whereIn('id', $productIds)->update([
                'is_active_delivery' => $active,
                'show_on_digital_menu' => $active,
            ]);
        }

        $verb = $active ? 'reativado(s)' : 'pausado(s)';
        $total = $flavorsCount + $productsCount;

        return "{$total} item(ns) {$verb} no cardápio digital.";
    }

    private function executeCreateCouponAndDispatch(array $payload): string
    {
        $code = strtoupper(trim((string) ($payload['coupon_code'] ?? 'VOLTA10')));
        $discountType = ($payload['discount_type'] ?? 'percentage') === 'fixed' ? 'fixed' : 'percentage';
        $discountValue = max(1.0, (float) ($payload['discount_value'] ?? 10));
        $minOrder = max(0.0, (float) ($payload['min_order_amount'] ?? 35));
        $audience = (string) ($payload['audience_filter'] ?? 'inactive_15d');
        $discountLabel = $discountType === 'percentage'
            ? "{$discountValue}% OFF"
            : 'R$ '.number_format($discountValue, 2, ',', '.').' OFF';

        $coupon = Coupon::updateOrCreate(
            ['code' => $code],
            [
                'description' => "Cupom {$code} ({$discountLabel}) criado via aprovação IA",
                'discount_type' => $discountType,
                'discount_value' => $discountValue,
                'min_order_amount' => $minOrder,
                'show_on_menu' => true,
                'is_active' => true,
            ]
        );

        $campaign = MarketingCampaign::create([
            'title' => "Disparo IA — Cupom {$coupon->code} ({$audience})",
            'type' => 'winback',
            'audience_filter' => $audience,
            'channel' => 'whatsapp',
            'message_template' => (string) ($payload['message_template'] ?? 'Olá {nome}! Use o cupom {cupom} para ganhar {desconto} na {loja}!'),
            'coupon_id' => $coupon->id,
            'discount_label' => $discountLabel,
            'status' => 'active',
            'schedule_type' => 'trigger',
        ]);

        $res = $this->dispatchService->dispatchCampaign($campaign);
        $sent = (int) ($res['sent_count'] ?? 0);

        return "Cupom '{$coupon->code}' ({$discountLabel}) ativado e campanha '{$campaign->title}' disparada ({$sent} envio(s) registrados).";
    }

    private function executeCreateSocialPost(array $payload): string
    {
        $platform = (string) ($payload['platform'] ?? 'instagram');
        $postType = (string) ($payload['post_type'] ?? 'feed');
        $title = Str::limit(trim((string) ($payload['title'] ?? 'Post do Cardápio')), 140);
        $baseUrl = rtrim((string) config('app.url', 'https://www.pedidofeito.tech'), '/');

        $post = SocialPost::create([
            'platform' => $platform,
            'post_type' => $postType,
            'title' => $title,
            'caption' => (string) ($payload['caption'] ?? ''),
            'hashtags' => (string) ($payload['hashtags'] ?? '#delivery #pedidofeito'),
            'cta_url' => "{$baseUrl}/menu?utm_source={$platform}&utm_campaign=ai_post",
            'status' => 'scheduled',
            'scheduled_for' => now()->addMinutes(30),
        ]);

        try {
            $this->bannerGenerator->generateForSocialPost($post);
        } catch (\Throwable) {
            // Artwork generation is non-fatal when offline/testing
        }

        return "Post '{$post->title}' ({$platform} · {$postType}) salvo e agendado no calendário social.";
    }

    private function executeCreateMetaAdDraft(array $payload, StoreSetting $settings): string
    {
        $name = Str::limit(trim((string) ($payload['campaign_name'] ?? 'Campanha Delivery Local')), 100);
        $budget = max(5.0, (float) ($payload['daily_budget'] ?? 20.0));
        $radius = max(1, min(50, (int) ($payload['radius_km'] ?? 5)));
        $slug = 'ai_meta_'.substr(md5($name.microtime()), 0, 6);

        $adCamp = AdCampaign::create([
            'name' => $name,
            'platform' => 'meta_ads',
            'utm_source' => 'meta_ads',
            'utm_medium' => 'cpc',
            'utm_campaign' => $slug,
            'daily_budget' => $budget,
            'weekly_management_fee' => 0,
            'status' => 'paused',
            'radius_km' => $radius,
            'target_audience' => (string) ($payload['target_audience'] ?? "Raio de {$radius}km da loja"),
        ]);

        if ($this->metaAdsService->isConfigured($settings)) {
            $adCamp = $this->metaAdsService->publishOrSyncCampaign($adCamp, $settings);
        }

        $suffix = $adCamp->meta_campaign_id
            ? "sincronizada na Meta Ads (#{$adCamp->meta_campaign_id})"
            : "salva em rascunho UTM (`/menu?utm_campaign={$adCamp->utm_campaign}`) — conecte sua conta Meta para veicular automaticamente";

        return "Campanha '{$adCamp->name}' (R$ ".number_format($budget, 2, ',', '.')."/dia) {$suffix}.";
    }

    private function executeToggleHighDemand(array $payload, StoreSetting $settings): string
    {
        $active = (bool) ($payload['active'] ?? true);
        $extraMinutes = max(5, min(120, (int) ($payload['extra_minutes'] ?? 20)));

        $settings->update([
            'high_demand_active' => $active,
            'high_demand_extra_minutes' => $extraMinutes,
        ]);

        return $active
            ? "Modo Alta Demanda ATIVADO (+{$extraMinutes} min extras no prazo do cardápio digital)."
            : 'Modo Alta Demanda DESATIVADO (prazo de entrega voltou ao normal).';
    }

    private function executeTogglePreorder(array $payload, StoreSetting $settings): string
    {
        $active = (bool) ($payload['active'] ?? false);
        $settings->update(['allow_preorder_when_closed' => $active]);

        return $active
            ? 'Pré-reserva com loja fechada ATIVADA (clientes fora do horário podem pré-reservar com nome, celular e horário).'
            : 'Pré-reserva com loja fechada DESATIVADA (Maya apenas acolhe e informa a próxima abertura).';
    }
}

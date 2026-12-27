<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\CashRegister;
use App\Models\Neighborhood;
use App\Models\Order;
use App\Models\OrderReview;
use App\Models\PizzaFlavor;
use App\Models\PizzaSize;
use App\Models\Product;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\OmnichannelAiService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MayaDec26LogRegressionTest extends TestCase
{
    use RefreshDatabase;

    private SaasTenant $tenant;

    private StoreSetting $settings;

    private PizzaSize $broto;

    private PizzaSize $grande;

    private PizzaFlavor $calabresa;

    private PizzaFlavor $milho;

    private Product $pizzaDoDia;

    private Product $refriLata;

    private Product $refri600;

    private Product $refri2L;

    private string $bridgeSecret = 'dec26-test-secret';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        config([
            'services.ai.gemini_key' => null,
            'services.ai.openai_key' => null,
            'services.whatsapp_bridge.url' => 'http://127.0.0.1:3010',
            'services.whatsapp_bridge.secret' => $this->bridgeSecret,
            'app.url' => 'https://www.pedidofeito.tech',
        ]);

        $plan = SaasPlan::create([
            'name' => 'Plano Único',
            'slug' => 'plano-unico-'.uniqid(),
            'monthly_price' => 120,
            'trial_days' => 15,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->tenant = SaasTenant::create([
            'restaurant_name' => 'Sr & Sra Lucchese Pizzaria',
            'slug' => 'sresralucchese',
            'owner_name' => 'João Lucchese',
            'owner_email' => 'lucchese@test.local',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        app(TenantContext::class)->set($this->tenant);

        $this->settings = StoreSetting::create([
            'store_name' => 'Sr & Sra Lucchese Pizzaria',
            'is_open' => true,
            'whatsapp_ai_enabled' => true,
            'whatsapp_ai_agent_name' => 'Bia',
            'whatsapp_order_updates_enabled' => true,
            'estimated_delivery_minutes' => 45,
            'high_demand_active' => false,
            'high_demand_extra_minutes' => 20,
            'review_enabled' => true,
            'review_ai_reply_policy' => 'all',
        ]);

        $admin = User::factory()->create([
            'role' => 'admin',
            'saas_tenant_id' => $this->tenant->id,
        ]);

        CashRegister::create([
            'user_id' => $admin->id,
            'opening_balance' => 100.00,
            'opened_at' => now()->subHour(),
            'status' => 'open',
        ]);

        $this->broto = PizzaSize::create([
            'name' => 'Broto',
            'slices' => 6,
            'max_flavors' => 1,
            'is_special_broto_rule' => true,
        ]);

        $this->grande = PizzaSize::create([
            'name' => 'Grande',
            'slices' => 12,
            'max_flavors' => 3,
            'is_special_broto_rule' => false,
        ]);

        $this->calabresa = PizzaFlavor::create([
            'name' => 'Calabresa',
            'base_price' => 85.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $this->milho = PizzaFlavor::create([
            'name' => 'Milho',
            'base_price' => 85.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $this->pizzaDoDia = Product::create([
            'name' => 'Pizza do Dia (Calabresa, Mussarela e Frango c/ Catupiry)',
            'category' => 'Promoções',
            'price' => 80.00,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $this->refriLata = Product::create([
            'name' => 'Refrigerante Lata',
            'category' => 'Bebidas',
            'price' => 6.00,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $this->refri600 = Product::create([
            'name' => 'Refrigerante 600ml',
            'category' => 'Bebidas',
            'price' => 8.00,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $this->refri2L = Product::create([
            'name' => 'Refrigerante 2 Litros',
            'category' => 'Bebidas',
            'price' => 20.00,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        Neighborhood::create([
            'name' => 'Centro',
            'city' => 'Torres',
            'delivery_fee' => 10.00,
        ]);
    }

    private function postSignedBridgeWebhook(array $payload)
    {
        $raw = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $sig = hash_hmac('sha256', (string) $raw, $this->bridgeSecret);

        return $this->call(
            'POST',
            "/api/webhooks/omnichannel/{$this->tenant->slug}",
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_BRIDGE_SIGNATURE' => $sig,
                'HTTP_X_SKIP_EXTERNAL_DISPATCH' => '1',
            ],
            $raw
        );
    }

    public function test_ali_pickup_card_clarification_pgto_na_retirada_and_flexible_confirm(): void
    {
        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Ali',
            'customer_phone' => '5551991295800',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $service = app(OmnichannelAiService::class);

        $res1 = $service->processIncomingMessage($conv, 'Queria uma pizza de milho');
        $this->assertStringContainsString('1 sabor', (string) $res1['bot_message']->content);
        $this->assertStringNotContainsString('1 sabores', (string) $res1['bot_message']->content);

        $service->processIncomingMessage($conv->fresh(), 'Broto');
        $service->processIncomingMessage($conv->fresh(), 'Eu retiro ai');

        // Saying only "Cartao" on pickup MUST ask whether in-person at counter or online link (NOT lock credit_card!)
        $resCard = $service->processIncomingMessage($conv->fresh(), 'Cartao');
        $conv->refresh();
        $this->assertFalse((bool) ($conv->draft_cart['payment_method_chosen'] ?? false));
        $this->assertEquals('payment_method', $conv->draft_cart['awaiting']);
        $this->assertStringContainsString('na retirada', mb_strtolower((string) $resCard['bot_message']->content));

        // "Pgto na retirada" abbreviation MUST resolve pay_on_pickup (NEVER Cartão Online!)
        $resPgto = $service->processIncomingMessage($conv->fresh(), 'Pgto na retirada');
        $conv->refresh();
        $this->assertEquals('pay_on_pickup', $conv->payment_method);
        $this->assertEquals('confirm_order', $conv->draft_cart['awaiting']);
        $this->assertStringContainsString('Pagamento na Retirada', (string) $resPgto['bot_message']->content);
        $this->assertStringNotContainsString('Cartão Online', (string) $resPgto['bot_message']->content);

        // "Sim retirar" MUST confirm immediately!
        $resConfirm = $service->processIncomingMessage($conv->fresh(), 'Sim retirar');
        $this->assertNotNull($resConfirm['order_created']);
        $order = $resConfirm['order_created'];
        $this->assertEquals(Order::STATUS_PENDING, $order->status);
        $this->assertEquals('pickup', $order->type);

        // Follow-up duplicate "Confirmo" 4s later MUST NOT say "Ops! Ainda não consegui anotar"
        $resDup = $service->processIncomingMessage($conv->fresh(), 'Confirmo');
        $this->assertNull($resDup['order_created']);
        $this->assertStringContainsString($order->short_code, (string) $resDup['bot_message']->content);
        $this->assertStringNotContainsString('não tenho nenhum item', mb_strtolower((string) $resDup['bot_message']->content));
    }

    public function test_quanto_tempo_uses_live_kitchen_queue_and_never_returns_price_list(): void
    {
        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Ali',
            'customer_phone' => '5551991295800',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $service = app(OmnichannelAiService::class);

        // 0 orders in queue -> 30 a 40 min for pickup
        $resEmpty = $service->processIncomingMessage($conv, 'Quanto tempo?');
        $reply0 = (string) $resEmpty['bot_message']->content;
        $this->assertStringContainsString('30 a 40 min', $reply0);
        $this->assertStringNotContainsString('R$ 80,00', $reply0);

        // Add 5 active kitchen orders -> queue scales dynamically to 40 a 50 min
        for ($i = 0; $i < 5; $i++) {
            Order::create([
                'status' => Order::STATUS_PREPARING,
                'type' => 'pickup',
                'customer_name' => "Cliente {$i}",
                'customer_phone' => "555199990000{$i}",
                'total_amount' => 85.00,
                'short_code' => "Q000{$i}",
                'source_channel' => 'pos',
            ]);
        }

        $resBusy = $service->processIncomingMessage($conv->fresh(), 'Quanto tempo?');
        $this->assertStringContainsString('40 a 50 min', (string) $resBusy['bot_message']->content);

        // Add 4 more active orders (total 9) -> scales to 50 a 60 min
        for ($i = 5; $i < 9; $i++) {
            Order::create([
                'status' => Order::STATUS_PENDING,
                'type' => 'delivery',
                'customer_name' => "Cliente {$i}",
                'customer_phone' => "555199990000{$i}",
                'total_amount' => 95.00,
                'short_code' => "Q000{$i}",
                'source_channel' => 'pos',
            ]);
        }

        $resVeryBusy = $service->processIncomingMessage($conv->fresh(), 'Quanto tempo demora?');
        $this->assertStringContainsString('50 a 60 min', (string) $resVeryBusy['bot_message']->content);
    }

    public function test_ali_extra_order_after_closing_and_pizza_do_dia_match(): void
    {
        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Ali',
            'customer_phone' => '5551991295800',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $service = app(OmnichannelAiService::class);

        // 1st order: Broto Milho, Retirada, Pagamento na Retirada
        $service->processIncomingMessage($conv, '1 broto de milho');
        $service->processIncomingMessage($conv->fresh(), 'Retirada');
        $service->processIncomingMessage($conv->fresh(), '3');
        $resOrder1 = $service->processIncomingMessage($conv->fresh(), 'Sim');
        $order1 = $resOrder1['order_created'];
        $this->assertNotNull($order1);

        // 2nd order minutes later: "Posso pedir outra?" -> "Uma pizza do dia tamanho grande" -> "Pagamento na retirada no crédito"
        $resAsk = $service->processIncomingMessage($conv->fresh(), 'Posso pedir outra?');
        $conv->refresh();
        $this->assertEquals('bot_attending', $conv->status);
        $this->assertStringContainsString('pedido extra', mb_strtolower((string) $resAsk['bot_message']->content));

        $resPromo = $service->processIncomingMessage($conv->fresh(), 'Uma pizza do dia tamanho grande');
        $conv->refresh();
        $this->assertCount(1, $conv->draft_cart['items']);
        $this->assertEquals($this->pizzaDoDia->id, $conv->draft_cart['items'][0]['product_id']);
        $this->assertEquals(80.0, (float) $conv->draft_cart['items'][0]['subtotal']);
        $this->assertStringContainsString('Retirada no balcão', (string) $resPromo['bot_message']->content);

        // Customer specifies payment on pickup with credit card -> sets pickup + pay_on_pickup and moves to confirm!
        $resPay2 = $service->processIncomingMessage($conv->fresh(), 'Pagamento na retirada no crédito');
        $conv->refresh();
        $this->assertEquals('pickup', $conv->delivery_type);
        $this->assertEquals('pay_on_pickup', $conv->payment_method);
        $this->assertEquals('confirm_order', $conv->draft_cart['awaiting']);

        $resOrder2 = $service->processIncomingMessage($conv->fresh(), 'Sim');
        $order2 = $resOrder2['order_created'];
        $this->assertNotNull($order2);
        $this->assertNotEquals($order1->id, $order2->id);
        $this->assertEquals(80.0, (float) $order2->total_amount);

        // 3rd extra order reusing modality + payment in a single reply ("Sim, PIX")
        $service->processIncomingMessage($conv->fresh(), 'Esqueci, quero mais uma broto de calabresa');
        $resReuse = $service->processIncomingMessage($conv->fresh(), 'Sim, PIX');
        $conv->refresh();
        $this->assertEquals('pickup', $conv->delivery_type);
        $this->assertEquals('pix', $conv->payment_method);
        $this->assertEquals('confirm_order', $conv->draft_cart['awaiting']);
        $this->assertStringContainsString('PIX Online', (string) $resReuse['bot_message']->content);
    }

    public function test_extra_items_forgotten_mid_checkout_sum_quantities_and_preserve_progress(): void
    {
        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Lucas',
            'customer_phone' => '5551999110001',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $service = app(OmnichannelAiService::class);

        // Reach confirm_order stage with 1x Grande Calabresa + Retirada + PIX
        $service->processIncomingMessage($conv, '1 grande de calabresa');
        $service->processIncomingMessage($conv->fresh(), 'Retirada');
        $service->processIncomingMessage($conv->fresh(), 'PIX');
        $conv->refresh();
        $this->assertEquals('confirm_order', $conv->draft_cart['awaiting']);

        // Customer forgets and asks for a SECOND identical pizza -> MUST sum quantity to 2 (never overwrite to 1!)
        $service->processIncomingMessage($conv->fresh(), 'Esqueci, quero mais uma grande de calabresa');
        $conv->refresh();
        $this->assertCount(1, $conv->draft_cart['items']);
        $this->assertEquals(2, $conv->draft_cart['items'][0]['quantity']);
        $this->assertEquals(170.0, (float) $conv->draft_cart['subtotal']);
        $this->assertEquals('confirm_order', $conv->draft_cart['awaiting']);

        // Customer says "Mais uma igual" -> quantity becomes 3!
        $service->processIncomingMessage($conv->fresh(), 'Mais uma igual');
        $conv->refresh();
        $this->assertEquals(3, $conv->draft_cart['items'][0]['quantity']);
        $this->assertEquals(255.0, (float) $conv->draft_cart['subtotal']);

        // Customer forgets a different pizza without size -> asks ONLY size, preserves cart + pickup + pix!
        $resExtra = $service->processIncomingMessage($conv->fresh(), 'Esqueci, bota mais uma de milho');
        $conv->refresh();
        $this->assertEquals('pizza_size', $conv->draft_cart['awaiting']);
        $this->assertCount(1, $conv->draft_cart['items']);
        $this->assertStringContainsString('Milho', (string) $resExtra['bot_message']->content);

        // Customer picks Broto -> cart now has 2 line items (3x Grande Calabresa + 1x Broto Milho) and jumps straight back to confirm_order!
        $service->processIncomingMessage($conv->fresh(), 'Broto');
        $conv->refresh();
        $this->assertCount(2, $conv->draft_cart['items']);
        $this->assertEquals('confirm_order', $conv->draft_cart['awaiting']);
        $this->assertEquals('pickup', $conv->delivery_type);
        $this->assertEquals('pix', $conv->payment_method);
        $this->assertEquals(302.5, (float) $conv->draft_cart['total']);
    }

    public function test_pizza_plus_beverage_same_message_generic_refri_disambiguation_and_address_guard(): void
    {
        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Marina',
            'customer_phone' => '5551999110002',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $service = app(OmnichannelAiService::class);

        // Pizza + Coca 2L in the SAME message -> both matched!
        $service->processIncomingMessage($conv, 'Quero 1 pizza grande de calabresa e 1 coca 2L');
        $conv->refresh();
        $this->assertCount(2, $conv->draft_cart['items']);
        $bev = collect($conv->draft_cart['items'])->firstWhere('type', 'product');
        $this->assertNotNull($bev);
        $this->assertEquals($this->refri2L->id, $bev['product_id']);
        $this->assertEquals('Coca-Cola', $bev['notes']);

        // Move to awaiting address
        $service->processIncomingMessage($conv->fresh(), 'Entrega');
        $conv->refresh();
        $this->assertEquals('address', $conv->draft_cart['awaiting']);

        // Customer forgets a generic "um refri" while awaiting address -> MUST NOT save as delivery_address!
        $resRefri = $service->processIncomingMessage($conv->fresh(), 'Esqueci, coloca um refri');
        $conv->refresh();
        $this->assertNull($conv->delivery_address);
        $this->assertEquals('product_choice', $conv->draft_cart['awaiting']);
        $this->assertStringContainsString('Refrigerante Lata', (string) $resRefri['bot_message']->content);
        $this->assertStringContainsString('Refrigerante 600ml', (string) $resRefri['bot_message']->content);

        // Customer replies "lata" -> adds Refrigerante Lata and resumes asking for address!
        $service->processIncomingMessage($conv->fresh(), 'lata');
        $conv->refresh();
        $this->assertCount(3, $conv->draft_cart['items']);
        $this->assertEquals('address', $conv->draft_cart['awaiting']);
        $this->assertEquals(111.0, (float) $conv->draft_cart['subtotal']);
    }

    public function test_rodizio_and_alacarte_reply_clearly_without_delivery_price_template(): void
    {
        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Antônio Luiz',
            'customer_phone' => '5551999110003',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $service = app(OmnichannelAiService::class);

        $res = $service->processIncomingMessage($conv, 'Qual o valor do rodízio?');
        $reply = mb_strtolower((string) $res['bot_message']->content);
        $this->assertStringContainsString('à la carte', $reply);
        $this->assertStringContainsString('não temos rodízio', $reply);
    }

    public function test_review_reply_matches_brazilian_ninth_digit_even_when_store_is_closed(): void
    {
        $this->settings->update(['is_open' => false]);

        $order = Order::create([
            'status' => Order::STATUS_DELIVERED,
            'type' => 'pickup',
            'customer_name' => 'Hainzenreder',
            'customer_phone' => '5551980584528',
            'total_amount' => 125.00,
            'short_code' => 'KSD58',
            'source_channel' => 'whatsapp_ai',
        ]);

        OrderReview::create([
            'order_id' => $order->id,
            'customer_name' => 'Hainzenreder',
            'customer_phone' => '5551980584528', // 13 digits WITH 9th digit
            'source' => 'whatsapp',
            'sent_at' => now()->subMinutes(20),
        ]);

        // Inbound WhatsApp JID comes with 12 digits (WITHOUT 9th digit)
        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Hainzenreder 🍺🍺🍺',
            'customer_phone' => '555180584528',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $res = app(OmnichannelAiService::class)->processIncomingMessage($conv, '5');
        $this->assertNotEmpty($res['outbound_messages']);
        $reply = (string) $res['outbound_messages'][0];
        $this->assertStringContainsString('5/5', $reply);
        $this->assertStringNotContainsString('fechados', mb_strtolower($reply));
    }

    public function test_humanized_replies_use_first_name_avoid_menu_link_spam_and_handle_post_order_thanks(): void
    {
        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Adriano Luis Costa',
            'customer_phone' => '5551999110004',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $service = app(OmnichannelAiService::class);

        $res1 = $service->processIncomingMessage($conv, 'Oi');
        $reply1 = (string) $res1['bot_message']->content;
        $this->assertStringContainsString('Adriano', $reply1);
        $this->assertStringNotContainsString('Adriano Luis Costa', $reply1);
        $this->assertStringContainsString('https://www.pedidofeito.tech/sresralucchese', $reply1);
        $this->assertLessThan(200, mb_strlen($reply1));

        // Second greeting shortly after does NOT spam menu link again
        $res2 = $service->processIncomingMessage($conv->fresh(), 'Oi');
        $reply2 = (string) $res2['bot_message']->content;
        $this->assertStringNotContainsString('https://www.pedidofeito.tech/sresralucchese', $reply2);

        // After an order exists, "Obrigado, fico no aguardo." gets a short warm reply (no greeting/menu link)
        $order = Order::create([
            'status' => Order::STATUS_PREPARING,
            'type' => 'pickup',
            'customer_name' => 'Adriano Luis Costa',
            'customer_phone' => '5551999110004',
            'total_amount' => 85.00,
            'short_code' => '4NOPV',
            'source_channel' => 'whatsapp_ai',
        ]);
        $conv->update(['last_order_id' => $order->id]);

        $resThanks = $service->processIncomingMessage($conv->fresh(), 'Obrigado, fico no aguardo.');
        $thanksReply = (string) $resThanks['bot_message']->content;
        $this->assertLessThan(120, mb_strlen($thanksReply));
        $this->assertStringContainsString('Por nada', $thanksReply);
        $this->assertStringNotContainsString('Boa noite', $thanksReply);
        $this->assertStringNotContainsString('https://www.pedidofeito.tech', $thanksReply);
    }

    public function test_bridge_webhook_transcribes_audio_and_handles_pix_receipt_image_via_gemini(): void
    {
        config(['services.ai.gemini_key' => 'test-gemini-master-key']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => 'Quero 1 pizza grande de calabresa']]],
                    ]],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => 'Comprovante PIX no valor de R$ 85,00 enviado pelo cliente.']]],
                    ]],
                ], 200),
        ]);

        // 1. Audio via local WhatsApp Bridge -> Gemini transcribes -> adds pizza to cart!
        $audioRes = $this->postSignedBridgeWebhook([
            'source' => 'whatsapp_bridge',
            'event' => 'inbound_message',
            'phone' => '5551999110099',
            'remote_jid' => '5551999110099@s.whatsapp.net',
            'message_id' => 'bridge-audio-1',
            'customer_name' => 'Berenice Bassa',
            'message' => '',
            'media_type' => 'audio',
            'media_base64' => base64_encode('FAKE_OGG_AUDIO'),
            'media_mime_type' => 'audio/ogg',
        ]);

        $audioRes->assertOk()->assertJsonPath('success', true);
        $this->assertCount(1, $audioRes->json('draft_cart.items'));
        $this->assertStringContainsString('Calabresa', (string) $audioRes->json('draft_cart.items.0.name'));

        // Simulate closed order on that conversation, then customer sends PIX receipt image
        $conv = AiConversation::findOrFail($audioRes->json('conversation_id'));
        $order = Order::create([
            'status' => Order::STATUS_AWAITING_PAYMENT,
            'type' => 'pickup',
            'customer_name' => 'Berenice Bassa',
            'customer_phone' => '5551999110099',
            'total_amount' => 85.00,
            'short_code' => 'XWZEH',
            'source_channel' => 'whatsapp_ai',
        ]);
        $conv->update([
            'draft_cart' => ['items' => []],
            'last_order_id' => $order->id,
            'status' => 'order_closed',
        ]);

        $imgRes = $this->postSignedBridgeWebhook([
            'source' => 'whatsapp_bridge',
            'event' => 'inbound_message',
            'phone' => '5551999110099',
            'remote_jid' => '5551999110099@s.whatsapp.net',
            'message_id' => 'bridge-img-1',
            'customer_name' => 'Berenice Bassa',
            'message' => '',
            'media_type' => 'image',
            'media_base64' => base64_encode('FAKE_JPEG_RECEIPT'),
            'media_mime_type' => 'image/jpeg',
        ]);

        $imgRes->assertOk();
        $imgReply = (string) $imgRes->json('reply');
        $this->assertStringContainsString('comprovante', mb_strtolower($imgReply));
        $this->assertStringNotContainsString('gostaria de pedir', mb_strtolower($imgReply));
    }

    public function test_code_review_edge_cases_delivery_na_hora_confirm_guard_and_address_safety(): void
    {
        $service = app(OmnichannelAiService::class);

        // 1. "Pago na hora" on an active DELIVERY order MUST NOT flip to pickup or zero delivery fee!
        $delConv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Carlos',
            'customer_phone' => '5551999110050',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);
        $service->processIncomingMessage($delConv, '1 grande de calabresa');
        $service->processIncomingMessage($delConv->fresh(), 'Entrega na Rua Água Viva, 120 Centro');
        $delConv->refresh();
        // Street named "Rua Água Viva" must NOT add Água beverage!
        $this->assertCount(1, $delConv->draft_cart['items']);
        $this->assertEquals('delivery', $delConv->delivery_type);
        $this->assertEquals(10.0, (float) $delConv->delivery_fee);

        $service->processIncomingMessage($delConv->fresh(), 'Pago na hora');
        $delConv->refresh();
        $this->assertEquals('delivery', $delConv->delivery_type);
        $this->assertEquals(10.0, (float) $delConv->delivery_fee);
        $this->assertNotEquals('pay_on_pickup', $delConv->payment_method);

        // 2. "Ok, duplica" at confirm_order MUST NOT immediately place the order — must show updated summary first!
        $service->processIncomingMessage($delConv->fresh(), 'PIX');
        $delConv->refresh();
        $this->assertEquals('confirm_order', $delConv->draft_cart['awaiting']);

        $resDup = $service->processIncomingMessage($delConv->fresh(), 'Ok, duplica');
        $delConv->refresh();
        $this->assertNull($resDup['order_created']);
        $this->assertEquals(2, $delConv->draft_cart['items'][0]['quantity']);
        $this->assertEquals('confirm_order', $delConv->draft_cart['awaiting']);

        // Confirm order #1, then start order #2 and reply "Sim" -> reuses address AND R$ 10 delivery fee!
        $resOrd1 = $service->processIncomingMessage($delConv->fresh(), 'Sim');
        $this->assertNotNull($resOrd1['order_created']);

        $service->processIncomingMessage($delConv->fresh(), 'Quero mais uma broto de milho');
        $service->processIncomingMessage($delConv->fresh(), 'Sim');
        $delConv->refresh();
        $this->assertEquals('delivery', $delConv->delivery_type);
        $this->assertEquals(10.0, (float) $delConv->delivery_fee);
        $this->assertNotEmpty($delConv->delivery_address);

        // 3. Cancelling pending_product_choice ("Deixa sem refri") clears it without wiping the pizza!
        $service->processIncomingMessage($delConv->fresh(), 'Esqueci, coloca um refri');
        $delConv->refresh();
        $this->assertNotEmpty($delConv->draft_cart['pending_product_choice']);

        $service->processIncomingMessage($delConv->fresh(), 'Deixa sem refri');
        $delConv->refresh();
        $this->assertEmpty($delConv->draft_cart['pending_product_choice']);
        $this->assertCount(1, $delConv->draft_cart['items']);
    }
}

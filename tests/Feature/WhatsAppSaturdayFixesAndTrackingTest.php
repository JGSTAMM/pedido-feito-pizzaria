<?php

namespace Tests\Feature;

use App\Application\Checkout\ProcessOnlineCheckoutAction;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\CashRegister;
use App\Models\Neighborhood;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PizzaFlavor;
use App\Models\PizzaSize;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\OmnichannelAiService;
use App\Services\OrderNotificationService;
use App\Services\SmartDispatchRulesService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppSaturdayFixesAndTrackingTest extends TestCase
{
    use RefreshDatabase;

    private SaasTenant $tenant;

    private PizzaSize $broto;

    private PizzaSize $grande;

    private PizzaFlavor $calabresa;

    private PizzaFlavor $quatroQueijosBacon;

    private PizzaFlavor $palmito;

    private PizzaFlavor $fileGorgonzola;

    private PizzaFlavor $marguerita;

    private Neighborhood $guarita;

    private Neighborhood $reservaDasAguas;

    private string $bridgeSecret = 'sat-fix-bridge-secret-999';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        config([
            'services.whatsapp_bridge.url' => 'http://127.0.0.1:3010',
            'services.whatsapp_bridge.secret' => $this->bridgeSecret,
            'services.ai.gemini_key' => '',
            'services.ai.openai_key' => '',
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
            'owner_name' => 'Admin Lucchese',
            'owner_email' => 'admin@lucchese.test',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        app(TenantContext::class)->set($this->tenant);

        StoreSetting::create([
            'store_name' => 'Sr & Sra Lucchese Pizzaria',
            'whatsapp_phone_number' => '51981579562',
            'is_open' => true,
            'whatsapp_ai_enabled' => true,
            'whatsapp_ai_agent_name' => 'Maya',
            'whatsapp_order_updates_enabled' => true,
            'chat_recovery_enabled' => true,
            'chat_recovery_delay_minutes' => 30,
            'chat_recovery_skip_when_closed' => false,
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

        $this->quatroQueijosBacon = PizzaFlavor::create([
            'name' => 'Quatro Queijos com Bacon',
            'base_price' => 95.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $this->palmito = PizzaFlavor::create([
            'name' => 'Palmito',
            'base_price' => 90.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $this->fileGorgonzola = PizzaFlavor::create([
            'name' => 'Filé com Gorgonzola',
            'base_price' => 125.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $this->marguerita = PizzaFlavor::create([
            'name' => 'Marguerita',
            'base_price' => 85.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $this->guarita = Neighborhood::create([
            'name' => 'Guarita',
            'city' => 'Torres',
            'delivery_fee' => 12.00,
        ]);

        $this->reservaDasAguas = Neighborhood::create([
            'name' => 'Reserva das águas',
            'city' => 'Torres',
            'delivery_fee' => 25.00,
        ]);
    }

    public function test_greeting_does_not_auto_assign_longest_neighborhood_delivery_fee(): void
    {
        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Sarah Cervantes',
            'customer_phone' => '267925126701136',
            'external_recipient_id' => '267925126701136@lid',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        app(OmnichannelAiService::class)->processIncomingMessage($conv, 'Oi');
        $conv->refresh();

        $this->assertEquals(0.0, (float) $conv->delivery_fee);
        $this->assertNull($conv->neighborhood_name);
        $this->assertNull($conv->draft_cart['neighborhood_id'] ?? null);
        $this->assertEquals(0.0, (float) ($conv->draft_cart['total'] ?? 0));
    }

    public function test_ester_price_question_does_not_add_item_and_cancel_commands_actually_mutate_cart(): void
    {
        $service = app(OmnichannelAiService::class);
        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Ester Padovan',
            'customer_phone' => '201980944511',
            'external_recipient_id' => '201980944511@lid',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        // 1. Pick single flavor without size -> queued in pending_pizzas
        $service->processIncomingMessage($conv, 'Quero pizza de calabresa, entregar no Guaritas Park hotel - Apto 105');
        $conv->refresh();
        $this->assertCount(0, $conv->draft_cart['items']);
        $this->assertNotEmpty($conv->draft_cart['pending_pizzas']);
        $this->assertEquals('Guarita', $conv->neighborhood_name);
        $this->assertEquals(12.00, (float) $conv->delivery_fee);

        // 2. Ask price of Grande -> MUST NOT add Pizza Grande to cart!
        $priceRes = $service->processIncomingMessage($conv, 'Qual o valor da grande?');
        $conv->refresh();
        $this->assertCount(0, $conv->draft_cart['items']);
        $this->assertNotEmpty($conv->draft_cart['pending_pizzas']);
        $this->assertStringContainsString('85,00', (string) $priceRes['bot_message']->content);

        // 3. Choose option 1 (Broto) -> adds ONLY Broto
        $service->processIncomingMessage($conv, '1');
        $conv->refresh();
        $this->assertCount(1, $conv->draft_cart['items']);
        $this->assertEquals('Broto', $conv->draft_cart['items'][0]['size_name']);

        // 4. Add a Grande too, then say "Cancela a pizza grande" -> removes ONLY Grande!
        $service->processIncomingMessage($conv, '1 pizza grande de palmito');
        $conv->refresh();
        $this->assertCount(2, $conv->draft_cart['items']);

        $removeRes = $service->processIncomingMessage($conv, 'Cancela a pizza grande');
        $conv->refresh();
        $this->assertCount(1, $conv->draft_cart['items']);
        $this->assertEquals('Broto', $conv->draft_cart['items'][0]['size_name']);
        $this->assertStringNotContainsString('Palmito', (string) $removeRes['bot_message']->content);

        // 5. "Cancela tudo" -> zeroes cart completely and sets cart_cancelled_at
        $cancelRes = $service->processIncomingMessage($conv, 'Esquece, cancela tudo');
        $conv->refresh();
        $this->assertCount(0, $conv->draft_cart['items']);
        $this->assertEmpty($conv->draft_cart['pending_pizzas']);
        $this->assertNotEmpty($conv->draft_cart['cart_cancelled_at'] ?? null);
        $this->assertStringContainsString('Cancelei', (string) $cancelRes['bot_message']->content);
    }

    public function test_carini_and_jorge_multi_pizza_messages_never_overwrite_previous_pizzas(): void
    {
        $service = app(OmnichannelAiService::class);
        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Carini',
            'customer_phone' => '165704267473049',
            'external_recipient_id' => '165704267473049@lid',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        // Two multi-flavor pizzas sent in separate messages (only Grande supports 2+ flavors)
        $service->processIncomingMessage($conv, 'Uma salgada filé com gorgonzola e palmito');
        $service->processIncomingMessage($conv, 'Outra salgada marguerita e calabresa');
        $conv->refresh();

        $this->assertCount(2, $conv->draft_cart['items']);
        $this->assertEquals(210.0, (float) $conv->draft_cart['subtotal']); // 125 + 85

        // Jorge newline-separated list of flavors
        $jorgeConv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Jorge Viecelli',
            'customer_phone' => '208825621729434',
            'external_recipient_id' => '208825621729434@lid',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $service->processIncomingMessage($jorgeConv, "Sabores\nCalabresa\nMarguerita\nPalmito");
        $jorgeConv->refresh();
        $this->assertCount(3, $jorgeConv->draft_cart['pending_pizzas']);

        $service->processIncomingMessage($jorgeConv, 'Todas grande');
        $jorgeConv->refresh();
        $this->assertCount(3, $jorgeConv->draft_cart['items']);
        $this->assertEmpty($jorgeConv->draft_cart['pending_pizzas']);
    }

    public function test_kelvin_online_order_confirmation_on_whatsapp_returns_real_order_and_signed_tracking_link(): void
    {
        $order = new Order;
        $order->forceFill([
            'status' => Order::STATUS_PREPARING,
            'type' => 'pickup',
            'customer_name' => 'Kelvin Maggi',
            'customer_phone' => '51995897207',
            'total_amount' => 125.00,
            'short_code' => '5P16N',
            'source_channel' => 'digital_menu',
        ])->save();

        OrderItem::create([
            'order_id' => $order->id,
            'pizza_size_id' => $this->grande->id,
            'quantity' => 1,
            'unit_price' => 125.00,
            'subtotal' => 125.00,
            'type' => 'pizza',
            'description' => 'Pizza Grande (Filé com Gorgonzola)',
        ]);

        // Customer arrives on WhatsApp as @lid (no real phone yet) using 1-click site button
        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Kelvin Maggi',
            'customer_phone' => '63724463333380',
            'external_recipient_id' => '63724463333380@lid',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $res = app(OmnichannelAiService::class)->processIncomingMessage(
            $conv,
            'Oi! Acabei de fazer o pedido #5P16N pelo site (Kelvin Maggi). Pode confirmar e me mandar o acompanhamento?'
        );
        $conv->refresh();

        $reply = (string) $res['bot_message']->content;
        $this->assertStringContainsString('#5P16N', $reply);
        $this->assertStringContainsString('Em preparo no forno', $reply);
        $this->assertStringContainsString('/sresralucchese/pagar/'.$order->id, $reply);
        $this->assertEquals($order->id, $conv->last_order_id);
        $this->assertEquals('5551995897207', $conv->customer_phone);

        // Extract signed tracking URL from Maya's reply and verify it opens with HTTP 200 without session/login!
        preg_match('/https?:\/\/[^\s]+/', $reply, $urlMatch);
        $this->assertNotEmpty($urlMatch[0] ?? null);
        $this->get($urlMatch[0])->assertOk();
    }

    public function test_juliana_post_order_complaint_looks_up_order_and_escalates_to_human_takeover(): void
    {
        $order = new Order;
        $order->forceFill([
            'status' => Order::STATUS_DELIVERED,
            'type' => 'delivery',
            'customer_name' => 'Juliana Lopes',
            'customer_phone' => '51999322233',
            'delivery_address' => 'Rua Central, 100',
            'total_amount' => 238.00,
            'short_code' => 'ESGN6',
            'source_channel' => 'digital_menu',
        ])->save();

        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Juliana Lopes',
            'customer_phone' => '109332771381451',
            'external_recipient_id' => '109332771381451@lid',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $res = app(OmnichannelAiService::class)->processIncomingMessage($conv, 'Diz que foi entregue mas não chegou');
        $conv->refresh();

        $this->assertEquals('human_takeover', $conv->status);
        $this->assertFalse((bool) $conv->ai_enabled);
        $this->assertEquals($order->id, $conv->last_order_id);
        $this->assertStringContainsString('#ESGN6', (string) $res['bot_message']->content);
        $this->assertStringContainsString('atendente humano', (string) $res['bot_message']->content);
    }

    public function test_lean_whatsapp_notifications_send_only_confirmation_and_ready_dedup_lid_and_skip_pos_without_optin(): void
    {
        $sentPayloads = [];
        Http::fake([
            'http://127.0.0.1:3010/sessions/*/send' => function ($request) use (&$sentPayloads) {
                $sentPayloads[] = $request->data();

                return Http::response([
                    'ok' => true,
                    'jid' => '99887766554433@lid',
                    'lid' => '99887766554433@lid',
                    'phone' => '5551985461801',
                    'message_ids' => ['m-'.count($sentPayloads)],
                ], 200);
            },
        ]);

        // Pre-existing inbound @lid conversation for Mauricio (before his real phone was known)
        $existingLidConv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Mauricio',
            'customer_phone' => '99887766554433',
            'external_recipient_id' => '99887766554433@lid',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now()->subMinutes(5),
        ]);

        // 1. Cash online delivery order triggers notifyOrderReceived immediately
        $checkoutRes = app(ProcessOnlineCheckoutAction::class)->execute([
            'customer_name' => 'Mauricio Online',
            'customer_phone' => '51985461801',
            'type' => 'delivery',
            'payment_method' => 'cash',
            'neighborhood_id' => $this->guarita->id,
            'delivery_address' => 'Av. Barão do Rio Branco, 500',
            'items' => [
                [
                    'type' => 'pizza',
                    'pizza_size_id' => $this->grande->id,
                    'flavor_ids' => [$this->calabresa->id],
                    'quantity' => 1,
                ],
            ],
        ]);

        $this->assertEquals(201, $checkoutRes['status']);
        $order = Order::findOrFail($checkoutRes['payload']['order_id']);

        $notifier = app(OrderNotificationService::class);
        $notifier->notifyStatusChange($order, Order::STATUS_PREPARING);
        $notifier->notifyStatusChange($order, Order::STATUS_READY);
        $notifier->notifyStatusChange($order, Order::STATUS_DISPATCHED);
        $notifier->notifyStatusChange($order, Order::STATUS_DELIVERED);

        // Lean cadence: ONLY 2 customer messages sent (received + ready awaiting courier) — zero spam on preparing/dispatched/delivered!
        $this->assertCount(2, $sentPayloads);
        $this->assertStringContainsString('/sresralucchese/pagar/'.$order->id, (string) ($sentPayloads[0]['messages'][0] ?? ''));
        $this->assertStringContainsString('aguardando o motoboy', mb_strtolower((string) ($sentPayloads[1]['messages'][0] ?? '')));

        // Must reuse the existing @lid conversation (zero duplicate AiConversation!) and upgrade its phone
        $this->assertEquals(1, AiConversation::where('external_recipient_id', '99887766554433@lid')->count());
        $existingLidConv->refresh();
        $this->assertEquals($order->id, $existingLidConv->last_order_id);
        $this->assertEquals('5551985461801', $existingLidConv->customer_phone);
        $this->assertEquals('99887766554433@lid', $sentPayloads[1]['jid'] ?? null);
        $this->assertEquals(2, AiMessage::where('ai_conversation_id', $existingLidConv->id)->count());

        // 2. Pickup online order (Marco Antônio case): ready sends counter-pickup message, dispatched sends NOTHING!
        $pickupOrder = new Order;
        $pickupOrder->forceFill([
            'status' => Order::STATUS_READY,
            'type' => 'pickup',
            'source_channel' => 'digital_menu',
            'customer_name' => 'Marco Antônio',
            'customer_phone' => '51994122060',
            'total_amount' => 125.00,
            'short_code' => 'UHUJO',
        ])->save();

        $beforePickup = count($sentPayloads);
        $notifier->notifyStatusChange($pickupOrder, Order::STATUS_READY);
        $notifier->notifyStatusChange($pickupOrder, Order::STATUS_DISPATCHED);
        $notifier->notifyStatusChange($pickupOrder, Order::STATUS_DELIVERED);

        $this->assertCount($beforePickup + 1, $sentPayloads);
        $this->assertStringContainsString('pronto para retirada no balcão', mb_strtolower((string) ($sentPayloads[$beforePickup]['messages'][0] ?? '')));

        // 3. POS manual order WITHOUT opt-in (Jorge #YYZMO case) MUST NOT send WhatsApp to old homonym phone!
        $posNoOptIn = new Order;
        $posNoOptIn->forceFill([
            'status' => Order::STATUS_READY,
            'type' => 'pickup',
            'source_channel' => 'pos',
            'customer_name' => 'jorge',
            'customer_phone' => '51992987225',
            'total_amount' => 65.00,
            'short_code' => 'YYZMO',
            'notes' => null,
        ])->save();

        $beforePos = count($sentPayloads);
        $notifier->notifyStatusChange($posNoOptIn, Order::STATUS_READY);
        $this->assertCount($beforePos, $sentPayloads);

        // 4. POS manual order WITH explicit opt-in DOES send ready message!
        $posOptIn = new Order;
        $posOptIn->forceFill([
            'status' => Order::STATUS_READY,
            'type' => 'pickup',
            'source_channel' => 'pos',
            'customer_name' => 'Cliente Balcão Confirmado',
            'customer_phone' => '51991112222',
            'total_amount' => 65.00,
            'short_code' => 'POS99',
            'notes' => 'Avisar no WhatsApp',
        ])->save();

        $notifier->notifyStatusChange($posOptIn, Order::STATUS_READY);
        $this->assertCount($beforePos + 1, $sentPayloads);
        $this->assertStringContainsString('pronto para retirada no balcão', mb_strtolower((string) ($sentPayloads[$beforePos]['messages'][0] ?? '')));

        // 5. Fran's "Vamos cancelar" actually clears draft_cart
        $franConv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Fran',
            'customer_phone' => '72735422177501',
            'external_recipient_id' => '72735422177501@lid',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'draft_cart' => ['items' => [['name' => 'Pizza Grande (Calabresa)', 'quantity' => 1, 'subtotal' => 85]]],
            'last_message_at' => now(),
        ]);
        app(OmnichannelAiService::class)->processIncomingMessage($franConv, 'Vamos cancelar');
        $franConv->refresh();
        $this->assertEmpty($franConv->draft_cart['items']);
        $this->assertNotEmpty($franConv->draft_cart['cart_cancelled_at'] ?? null);
    }

    public function test_chat_recovery_skips_empty_and_cancelled_chats_and_sends_explicit_lid_for_real_carts(): void
    {
        $sentPayloads = [];
        Http::fake([
            'http://127.0.0.1:3010/sessions/*/send' => function ($request) use (&$sentPayloads) {
                $sentPayloads[] = $request->data();

                return Http::response(['ok' => true, 'jid' => $request->data()['jid'] ?? '', 'message_ids' => ['r1']], 200);
            },
        ]);

        // 1. Empty greeting chat (Sarah) -> MUST BE SKIPPED
        AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Sarah',
            'customer_phone' => '267925126701136',
            'external_recipient_id' => '267925126701136@lid',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'draft_cart' => ['items' => []],
            'last_message_at' => now()->subMinutes(40),
        ]);

        // 2. Cancelled chat (Ester) -> MUST BE SKIPPED
        AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Ester',
            'customer_phone' => '201980944511',
            'external_recipient_id' => '201980944511@lid',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'draft_cart' => ['items' => [['name' => 'Pizza Broto']], 'cart_cancelled_at' => now()->subMinutes(40)->toIso8601String()],
            'last_message_at' => now()->subMinutes(40),
        ]);

        // 3. Real abandoned cart with items -> MUST SEND using explicit @lid!
        AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Cliente Real',
            'customer_phone' => '165704267473049',
            'external_recipient_id' => '165704267473049@lid',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'draft_cart' => ['items' => [['name' => 'Pizza Grande (Calabresa)', 'quantity' => 1, 'subtotal' => 85]]],
            'last_message_at' => now()->subMinutes(40),
        ]);

        $count = app(SmartDispatchRulesService::class)->runChatRecoveryForCurrentTenant();

        $this->assertEquals(1, $count);
        $this->assertCount(1, $sentPayloads);
        $this->assertEquals('165704267473049@lid', $sentPayloads[0]['jid'] ?? null);
    }

    public function test_fran_compound_flavors_without_prepositions_and_numeric_swaps_match_exact_flavors(): void
    {
        $fileSimples = PizzaFlavor::create([
            'name' => 'Filé',
            'base_price' => 125.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);
        $quatroQueijos = PizzaFlavor::create([
            'name' => 'Quatro Queijos',
            'base_price' => 90.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);
        $cincoQueijos = PizzaFlavor::create([
            'name' => 'Cinco Queijos',
            'base_price' => 90.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);
        $frangoCatupiry = PizzaFlavor::create([
            'name' => 'Frango com Catupiry',
            'base_price' => 90.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);
        $lomboAbacaxi = PizzaFlavor::create([
            'name' => 'Lombo com Abacaxi',
            'base_price' => 95.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);
        $camarao4Queijos = PizzaFlavor::create([
            'name' => 'Camarão ao 4 Queijos',
            'base_price' => 135.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $service = app(OmnichannelAiService::class);

        // 1. Fran's exact message: "1 grande filé gorgonzola/ 4 queijos" MUST match Filé com Gorgonzola (NOT plain Filé!)
        $franConv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Fran',
            'customer_phone' => '72735422177501',
            'external_recipient_id' => '72735422177501@lid',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $service->processIncomingMessage($franConv, '1 grande filé gorgonzola/ 4 queijos');
        $franConv->refresh();

        $this->assertCount(1, $franConv->draft_cart['items']);
        $matchedIds = $franConv->draft_cart['items'][0]['flavor_ids'];
        $this->assertContains($this->fileGorgonzola->id, $matchedIds);
        $this->assertContains($quatroQueijos->id, $matchedIds);
        $this->assertNotContains($fileSimples->id, $matchedIds);

        // 2. "1 grande frango catupiry / 5 queijos" -> Frango com Catupiry + Cinco Queijos
        $conv2 = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Cliente 2',
            'customer_phone' => '5551988881111',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);
        $service->processIncomingMessage($conv2, '1 grande frango catupiry / 5 queijos');
        $conv2->refresh();
        $this->assertEqualsCanonicalizing(
            [$frangoCatupiry->id, $cincoQueijos->id],
            $conv2->draft_cart['items'][0]['flavor_ids']
        );

        // 3. "1 grande 4 queijos bacon / lombo abacaxi" -> Quatro Queijos com Bacon + Lombo com Abacaxi
        $conv3 = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Cliente 3',
            'customer_phone' => '5551988882222',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);
        $service->processIncomingMessage($conv3, '1 grande 4 queijos bacon / lombo abacaxi');
        $conv3->refresh();
        $this->assertEqualsCanonicalizing(
            [$this->quatroQueijosBacon->id, $lomboAbacaxi->id],
            $conv3->draft_cart['items'][0]['flavor_ids']
        );

        // 4. "1 grande camarão 4 queijos" -> Camarão ao 4 Queijos (single flavor, no duplicate Quatro Queijos)
        $conv4 = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Cliente 4',
            'customer_phone' => '5551988883333',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);
        $service->processIncomingMessage($conv4, '1 grande camarão 4 queijos');
        $conv4->refresh();
        $this->assertSame([$camarao4Queijos->id], $conv4->draft_cart['items'][0]['flavor_ids']);
    }

    public function test_gemini_simple_chat_joins_parts_without_spurious_newlines_and_sends_price_breakdown_on_subiu(): void
    {
        config([
            'services.ai.master_provider' => 'gemini',
            'services.ai.gemini_key' => 'test-gemini-key',
            'services.ai.gemini_model' => 'gemini-3.5-flash-lite',
            'services.ai.gemini_fallback_model' => 'gemini-2.5-flash',
        ]);

        $capturedSystemPrompt = '';
        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => Http::response(['error' => 'overloaded'], 503),
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent' => function ($request) use (&$capturedSystemPrompt) {
                $capturedSystemPrompt = (string) ($request->data()['system_instruction']['parts'][0]['text'] ?? '');

                return Http::response([
                    'candidates' => [[
                        'content' => [
                            'parts' => [
                                ['thought' => true, 'text' => 'internal reasoning'],
                                ['text' => 'O valor fica em (R'],
                                ['text' => '$ 125,00) porque *Filé com Gorgonzola* é R$ 125,00'],
                                ['text' => '!'],
                            ],
                        ],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 50, 'candidatesTokenCount' => 20],
                ], 200);
            },
        ]);

        PizzaFlavor::create([
            'name' => 'Quatro Queijos',
            'base_price' => 90.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $franConv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Fran',
            'customer_phone' => '72735422177501',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $service = app(OmnichannelAiService::class);
        $service->processIncomingMessage($franConv, '1 grande filé gorgonzola/ 4 queijos');
        $res = $service->processIncomingMessage($franConv->fresh(), 'Subiu?');

        $reply = (string) $res['bot_message']->content;
        // Must join Gemini parts seamlessly without mid-token "\n" and without leaking thought text
        $this->assertEquals('O valor fica em (R$ 125,00) porque *Filé com Gorgonzola* é R$ 125,00!', $reply);
        // System prompt must carry per-flavor breakdown + anti-greeting-repetition rule
        $this->assertStringContainsString('Filé com Gorgonzola (R$ 125,00)', $capturedSystemPrompt);
        $this->assertStringContainsString('Quatro Queijos (R$ 90,00)', $capturedSystemPrompt);
        $this->assertStringContainsString('NÃO repita', $capturedSystemPrompt);
    }

    public function test_joao_grande_plus_meia_broto_chocolate_morango_splits_two_pizzas_and_clarifies_preto_vs_branco(): void
    {
        $camarao4 = PizzaFlavor::create([
            'name' => 'Camarão ao 4 Queijos',
            'base_price' => 135.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);
        $chocPretoMorango = PizzaFlavor::create([
            'name' => 'Chocolate Preto com Morango',
            'base_price' => 90.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);
        PizzaFlavor::create([
            'name' => 'Chocolate Branco com Morango',
            'base_price' => 90.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'João Stamm',
            'customer_phone' => '86582346399748',
            'external_recipient_id' => '86582346399748@lid',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $service = app(OmnichannelAiService::class);

        // 1. Exact message: 1 Grande (Filé com Gorgonzola + Camarão aos 4 Queijos) + 1 meia (Broto) chocolate morango
        $res1 = $service->processIncomingMessage(
            $conv,
            "Quero uma pizza filé gorgonzola e camarão aos 4 queijos\nE uma meia chocolate morango"
        );
        $conv->refresh();

        // 1st pizza Grande MUST already be added cleanly
        $this->assertCount(1, $conv->draft_cart['items']);
        $this->assertEquals('Grande', $conv->draft_cart['items'][0]['size_name']);
        $this->assertEqualsCanonicalizing(
            [$this->fileGorgonzola->id, $camarao4->id],
            $conv->draft_cart['items'][0]['flavor_ids']
        );
        $this->assertEquals(135.0, (float) $conv->draft_cart['items'][0]['subtotal']);

        // 2nd pizza "uma meia chocolate morango" MUST be queued as Broto asking Preto vs Branco
        $choice = $conv->draft_cart['pending_flavor_choice'] ?? null;
        $this->assertNotNull($choice);
        $this->assertEquals($this->broto->id, $choice['size_id']);
        $this->assertEquals('Broto', $choice['size_name']);
        $this->assertCount(2, $choice['options']);
        $this->assertStringContainsString('Broto', (string) $res1['bot_message']->content);
        $this->assertStringContainsString('Chocolate Preto com Morango', (string) $res1['bot_message']->content);
        $this->assertStringContainsString('Chocolate Branco com Morango', (string) $res1['bot_message']->content);

        // 2. Customer replies "preto" -> adds Pizza Broto (Chocolate Preto com Morango) for R$ 50,00 (90/2 + 5)
        $service->processIncomingMessage($conv, 'preto');
        $conv->refresh();

        $this->assertCount(2, $conv->draft_cart['items']);
        $this->assertNull($conv->draft_cart['pending_flavor_choice'] ?? null);
        $brotoItem = collect($conv->draft_cart['items'])->firstWhere('size_name', 'Broto');
        $this->assertNotNull($brotoItem);
        $this->assertSame([$chocPretoMorango->id], $brotoItem['flavor_ids']);
        $this->assertEquals(50.0, (float) $brotoItem['subtotal']);
        $this->assertEquals(185.0, (float) $conv->draft_cart['subtotal']);

        // 3. Also test "1 meia pizza chocolate morango" phrasing + "Não pedi Toscana" NEVER adds Toscana!
        PizzaFlavor::create([
            'name' => 'Toscana',
            'base_price' => 90.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $conv2 = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'João Stamm',
            'customer_phone' => '86582346399749',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $service->processIncomingMessage($conv2, "1 pizza grande filé gorgonzola, camarão aos 4 queijos\n\n1 meia pizza chocolate morango");
        $conv2->refresh();
        $this->assertEquals('Broto', $conv2->draft_cart['pending_flavor_choice']['size_name'] ?? null);

        // Negation MUST NEVER add Toscana to items or pending_pizzas
        $service->processIncomingMessage($conv2, 'Não pedi Toscana');
        $conv2->refresh();
        $this->assertCount(1, $conv2->draft_cart['items']);
        $this->assertEmpty($conv2->draft_cart['pending_pizzas']);

        // Replying "Preto" finishes the Broto directly with deterministic R$ 185,00 summary
        $resPreto = $service->processIncomingMessage($conv2, 'Preto');
        $conv2->refresh();
        $this->assertCount(2, $conv2->draft_cart['items']);
        $this->assertEquals(185.0, (float) $conv2->draft_cart['subtotal']);
        $this->assertStringContainsString('185,00', (string) $resPreto['bot_message']->content);
        $this->assertStringContainsString('Chocolate Preto com Morango', (string) $resPreto['bot_message']->content);
    }

    public function test_joao_blank_line_salgada_plus_meia_never_collapses_and_requires_confirmation_summary_before_closing(): void
    {
        $camarao4 = PizzaFlavor::create([
            'name' => 'Camarão ao 4 Queijos',
            'base_price' => 135.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);
        $chocPretoMorango = PizzaFlavor::create([
            'name' => 'Chocolate Preto com Morango',
            'base_price' => 90.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);
        PizzaFlavor::create([
            'name' => 'Chocolate Branco com Morango',
            'base_price' => 90.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        // Ensure Grande supports 3 flavors (matches Sr. & Sra. Lucchese production catalog)
        $this->grande->update(['max_flavors' => 3]);

        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'João Stamm',
            'customer_phone' => '86582346399750',
            'external_recipient_id' => '86582346399750@lid',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'delivery_type' => 'delivery', // DB default that previously triggered premature confirmation!
            'payment_method' => 'pix',     // DB default that previously triggered premature confirmation!
            'last_message_at' => now(),
        ]);

        $service = app(OmnichannelAiService::class);

        // 1. Exact message from João's 18:16 WhatsApp test (no "pizza" and no "grande" on line 1, blank line, "Meia chocolate morango" on line 2)
        $res1 = $service->processIncomingMessage(
            $conv,
            "Uma filé gorgonzola, camarão 4 queijos, marguerita com gorgonzola\n\nMeia chocolate morango"
        );
        $conv->refresh();

        $this->assertNull($res1['order_created']);
        $this->assertCount(1, $conv->draft_cart['items']);
        $this->assertEquals('Grande', $conv->draft_cart['items'][0]['size_name']);
        $this->assertEqualsCanonicalizing(
            [$this->fileGorgonzola->id, $camarao4->id, $this->marguerita->id],
            $conv->draft_cart['items'][0]['flavor_ids']
        );
        $this->assertEquals(135.0, (float) $conv->draft_cart['items'][0]['subtotal']);
        $this->assertEquals('Broto', $conv->draft_cart['pending_flavor_choice']['size_name'] ?? null);
        $this->assertStringContainsString('Filé com Gorgonzola', (string) $res1['bot_message']->content);
        $this->assertStringContainsString('Camarão ao 4 Queijos', (string) $res1['bot_message']->content);
        $this->assertStringContainsString('Marguerita', (string) $res1['bot_message']->content);

        // 2. Customer replies "Preto morango" -> cart now has BOTH pizzas (Grande R$ 135 + Broto R$ 50 = R$ 185)
        $res2 = $service->processIncomingMessage($conv, 'Preto morango');
        $conv->refresh();

        $this->assertNull($res2['order_created']);
        $this->assertCount(2, $conv->draft_cart['items']);
        $this->assertEquals(185.0, (float) $conv->draft_cart['subtotal']);
        $this->assertEquals('delivery_type', $conv->draft_cart['awaiting']);
        $this->assertStringContainsString('185,00', (string) $res2['bot_message']->content);

        // 3. Customer replies "Sim" BEFORE choosing delivery/payment -> MUST NOT create an order!
        $resPrematureYes = $service->processIncomingMessage($conv, 'Sim');
        $conv->refresh();

        $this->assertNull($resPrematureYes['order_created']);
        $this->assertEquals('delivery_type', $conv->draft_cart['awaiting']);

        // 4. Customer chooses pickup ("Retirada") and payment ("PIX") -> MUST display deterministic Order Confirmation Card first!
        $resPickup = $service->processIncomingMessage($conv, 'Retirada');
        $conv->refresh();
        $this->assertNull($resPickup['order_created']);
        $this->assertEquals('payment_method', $conv->draft_cart['awaiting']);

        $resPix = $service->processIncomingMessage($conv, 'PIX');
        $conv->refresh();
        $this->assertNull($resPix['order_created']);
        $this->assertEquals('confirm_order', $conv->draft_cart['awaiting']);
        $confirmCard = (string) $resPix['bot_message']->content;
        $this->assertStringContainsString('Confira seu pedido', $confirmCard);
        $this->assertStringContainsString('Pizza Grande', $confirmCard);
        $this->assertStringContainsString('Filé com Gorgonzola', $confirmCard);
        $this->assertStringContainsString('Camarão ao 4 Queijos', $confirmCard);
        $this->assertStringContainsString('Marguerita', $confirmCard);
        $this->assertStringContainsString('Pizza Broto (Chocolate Preto com Morango)', $confirmCard);
        $this->assertStringContainsString('185,00', $confirmCard);
        $this->assertStringContainsString('SIM', $confirmCard);

        // 5. ONLY after seeing the confirmation card does "Sim" create the real order with BOTH pizzas!
        $resConfirm = $service->processIncomingMessage($conv, 'Sim');
        $this->assertNotNull($resConfirm['order_created']);
        $order = $resConfirm['order_created'];
        $this->assertEquals(185.0, (float) $order->total_amount);
        $this->assertCount(2, $order->items);
        $this->assertTrue($order->items->contains(fn ($i) => $i->pizza_size_id === $this->grande->id && $i->flavors->count() === 3));
        $this->assertTrue($order->items->contains(fn ($i) => $i->pizza_size_id === $this->broto->id && $i->flavors->pluck('id')->contains($chocPretoMorango->id)));
    }

    public function test_payment_rules_allow_pay_on_pickup_and_block_card_on_delivery_without_courier_machine(): void
    {
        $service = app(OmnichannelAiService::class);

        // Case 1: Delivery -> rejects "Cartão na entrega" / "maquininha" and only offers PIX Online, Cartão Online, or Dinheiro
        $deliveryConv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Mariana Entrega',
            'customer_phone' => '5551999110011',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $service->processIncomingMessage($deliveryConv, 'Quero 1 pizza grande de calabresa');
        $resAddr = $service->processIncomingMessage($deliveryConv->fresh(), 'Entrega na Rua das Flores, 120 Guarita');
        $addrReply = (string) $resAddr['bot_message']->content;

        $this->assertStringContainsString('PIX Online', $addrReply);
        $this->assertStringContainsString('Cartão Online', $addrReply);
        $this->assertStringContainsString('Dinheiro na Entrega', $addrReply);
        $this->assertStringNotContainsString('Cartão na Entrega / Balcão', $addrReply);
        $this->assertStringContainsString('não leva maquininha', $addrReply);

        $resCardDelivery = $service->processIncomingMessage($deliveryConv->fresh(), 'Pode trazer maquininha, quero cartão na entrega');
        $deliveryConv->refresh();
        $this->assertNull($resCardDelivery['order_created']);
        $this->assertFalse((bool) ($deliveryConv->draft_cart['payment_method_chosen'] ?? false));
        $this->assertEquals('payment_method', $deliveryConv->draft_cart['awaiting']);
        $this->assertStringContainsString('não leva maquininha', (string) $resCardDelivery['bot_message']->content);

        // Option 3 on delivery selects Dinheiro na Entrega
        $resCash = $service->processIncomingMessage($deliveryConv->fresh(), '3');
        $deliveryConv->refresh();
        $this->assertEquals('cash', $deliveryConv->payment_method);
        $this->assertEquals('confirm_order', $deliveryConv->draft_cart['awaiting']);
        $this->assertStringContainsString('Dinheiro na Entrega', (string) $resCash['bot_message']->content);

        // Case 2: Pickup -> offers "Pagamento na Retirada" (option 3) and creates pending kitchen order on confirm
        $pickupConv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'João Retirada',
            'customer_phone' => '5551999110022',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $service->processIncomingMessage($pickupConv, 'Quero 1 pizza grande de calabresa');
        $resPickup = $service->processIncomingMessage($pickupConv->fresh(), 'Retirada');
        $pickupReply = (string) $resPickup['bot_message']->content;
        $this->assertStringContainsString('Pagamento na Retirada', $pickupReply);
        $this->assertStringNotContainsString('Cartão na Entrega', $pickupReply);

        $resPayPickup = $service->processIncomingMessage($pickupConv->fresh(), '3');
        $pickupConv->refresh();
        $this->assertEquals('pay_on_pickup', $pickupConv->payment_method);
        $this->assertEquals('confirm_order', $pickupConv->draft_cart['awaiting']);
        $this->assertStringContainsString('Pagamento na Retirada (Presencial no Balcão)', (string) $resPayPickup['bot_message']->content);

        $resConfirm = $service->processIncomingMessage($pickupConv->fresh(), 'Sim');
        $this->assertNotNull($resConfirm['order_created']);
        $order = $resConfirm['order_created'];
        $this->assertEquals(Order::STATUS_PENDING, $order->status);
        $this->assertEquals('pickup', $order->type);
        $this->assertStringContainsString('Na retirada (presencial no balcão)', (string) $order->notes);
    }

    public function test_adriano_comma_and_newline_three_flavors_never_merge_across_comma_or_multiply_into_four_pizzas(): void
    {
        $camarao = PizzaFlavor::create([
            'name' => 'Camarão',
            'base_price' => 130.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);
        PizzaFlavor::create([
            'name' => 'Camarão ao 4 Queijos',
            'base_price' => 135.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);
        $quatroQueijos = PizzaFlavor::create([
            'name' => 'Quatro Queijos',
            'base_price' => 90.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $this->grande->update(['max_flavors' => 3]);

        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Adriano Luis Costa',
            'customer_phone' => '151440664322256',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $service = app(OmnichannelAiService::class);

        // 1. Customer says "Grande" first -> size remembered
        $service->processIncomingMessage($conv, 'Grande');
        $conv->refresh();
        $this->assertEquals($this->grande->id, $conv->draft_cart['selected_size_id'] ?? null);

        // 2. Customer sends "Camarão, 4 queijos e filé com gorgonzola" -> comma MUST keep Camarão and Quatro Queijos separate (R$ 130, NOT Camarão ao 4 Queijos R$ 135!)
        $service->processIncomingMessage($conv, 'Camarão, 4 queijos e filé com gorgonzola');
        $conv->refresh();

        $this->assertCount(1, $conv->draft_cart['items']);
        $this->assertEmpty($conv->draft_cart['pending_pizzas']);
        $this->assertEquals('Grande', $conv->draft_cart['items'][0]['size_name']);
        $this->assertEqualsCanonicalizing(
            [$camarao->id, $quatroQueijos->id, $this->fileGorgonzola->id],
            $conv->draft_cart['items'][0]['flavor_ids']
        );
        $this->assertEquals(130.0, (float) $conv->draft_cart['items'][0]['subtotal']);

        // 3. Even if customer re-sends 3 newline-separated flavors ("Camarão\n4 queijos\nfilé com gorgonzola"),
        // it MUST remain 1 single pizza (never 3 pending pizzas, never 4 pizzas!)
        $service->processIncomingMessage($conv, "Camarão\n4 queijos\nfilé com gorgonzola");
        $conv->refresh();
        $this->assertCount(1, $conv->draft_cart['items']);
        $this->assertEmpty($conv->draft_cart['pending_pizzas']);
        $this->assertEquals('delivery_type', $conv->draft_cart['awaiting']);

        // 4. Customer replies "2" (Retirada no balcão) -> sets pickup, still ONLY 1 pizza!
        $res2 = $service->processIncomingMessage($conv, '2');
        $conv->refresh();
        $this->assertEquals('pickup', $conv->delivery_type);
        $this->assertCount(1, $conv->draft_cart['items']);
        $this->assertEquals(130.0, (float) $conv->draft_cart['total']);
        $this->assertStringContainsString('Pagamento na Retirada', (string) $res2['bot_message']->content);

        // 5. Customer replies "Pagamento na retirada" -> deterministic confirmation card shows ONLY 1 pizza for R$ 130,00!
        $resPay = $service->processIncomingMessage($conv, 'Pagamento na retirada');
        $conv->refresh();
        $card = (string) $resPay['bot_message']->content;
        $this->assertEquals('confirm_order', $conv->draft_cart['awaiting']);
        $this->assertCount(1, $conv->draft_cart['items']);
        $this->assertStringContainsString('130,00', $card);
        $this->assertStringNotContainsString('480,00', $card);
        $this->assertStringContainsString('Pagamento na Retirada (Presencial no Balcão)', $card);

        // 6. Also verify standalone "Grande" followed by 1 single flavor uses remembered size immediately
        $convSingle = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Lucas',
            'customer_phone' => '5551999110099',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);
        $service->processIncomingMessage($convSingle, 'Grande');
        $service->processIncomingMessage($convSingle->fresh(), 'Calabresa');
        $convSingle->refresh();
        $this->assertCount(1, $convSingle->draft_cart['items']);
        $this->assertEmpty($convSingle->draft_cart['pending_pizzas']);
        $this->assertEquals('Grande', $convSingle->draft_cart['items'][0]['size_name']);
    }
}

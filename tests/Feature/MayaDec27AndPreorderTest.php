<?php

namespace Tests\Feature;

use App\Application\Printing\Formatters\ReceiptFormatter;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiPendingAction;
use App\Models\CashRegister;
use App\Models\Neighborhood;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PizzaFlavor;
use App\Models\PizzaSize;
use App\Models\Product;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\AiAgentToolRegistry;
use App\Services\AiPendingActionExecutor;
use App\Services\OmnichannelAiService;
use App\Services\OrderNotificationService;
use App\Services\StoreAvailabilityService;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mike42\Escpos\PrintConnectors\DummyPrintConnector;
use Mike42\Escpos\Printer;
use Tests\TestCase;

class MayaDec27AndPreorderTest extends TestCase
{
    use RefreshDatabase;

    private SaasTenant $tenant;

    private StoreSetting $settings;

    private User $admin;

    private PizzaSize $broto;

    private PizzaSize $grande;

    private PizzaFlavor $calabresa;

    private PizzaFlavor $mussarela;

    private PizzaFlavor $frangoCatupiry;

    private PizzaFlavor $frangoEspecial;

    private PizzaFlavor $strogFrango;

    private PizzaFlavor $file;

    private Product $pizzaDoDia;

    private Product $cervejaLongNeck;

    private Product $refriLata;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        config([
            'services.ai.gemini_key' => null,
            'services.ai.openai_key' => null,
            'app.url' => 'https://www.pedidofeito.tech',
            'app.timezone' => 'America/Sao_Paulo',
        ]);

        $plan = SaasPlan::create([
            'name' => 'Plano Único',
            'slug' => 'plano-dec27-'.uniqid(),
            'monthly_price' => 120,
            'trial_days' => 15,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->tenant = SaasTenant::create([
            'restaurant_name' => 'Sr & Sra Lucchese Pizzaria',
            'slug' => 'sresralucchese',
            'owner_name' => 'João Lucchese',
            'owner_email' => 'dec27@test.local',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        app(TenantContext::class)->set($this->tenant);

        $openAll = [
            'monday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
            'tuesday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
            'wednesday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
            'thursday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
            'friday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
            'saturday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
            'sunday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
        ];

        $this->settings = StoreSetting::create([
            'store_name' => 'Sr & Sra Lucchese Pizzaria',
            'is_open' => true,
            'allow_preorder_when_closed' => false,
            'whatsapp_ai_enabled' => true,
            'whatsapp_ai_agent_name' => 'Bia',
            'whatsapp_order_updates_enabled' => true,
            'estimated_delivery_minutes' => 45,
            'high_demand_active' => false,
            'high_demand_extra_minutes' => 20,
            'full_address' => 'Rua São Pedro, 517, Praia da Cal, Torres-RS',
            'opening_hours' => $openAll,
        ]);

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'saas_tenant_id' => $this->tenant->id,
        ]);

        CashRegister::create([
            'user_id' => $this->admin->id,
            'opening_balance' => 100.00,
            'opened_at' => now()->subHour(),
            'status' => 'open',
        ]);

        $this->broto = PizzaSize::create(['name' => 'Broto', 'slices' => 6, 'max_flavors' => 1, 'is_special_broto_rule' => true]);
        $this->grande = PizzaSize::create(['name' => 'Grande', 'slices' => 12, 'max_flavors' => 3, 'is_special_broto_rule' => false]);

        $this->calabresa = PizzaFlavor::create(['name' => 'Calabresa', 'base_price' => 85.00, 'flavor_category' => 'tradicionais', 'is_active_delivery' => true]);
        $this->mussarela = PizzaFlavor::create(['name' => 'Mussarela', 'base_price' => 80.00, 'flavor_category' => 'tradicionais', 'is_active_delivery' => true]);
        $this->frangoCatupiry = PizzaFlavor::create(['name' => 'Frango com Catupiry', 'base_price' => 90.00, 'flavor_category' => 'tradicionais', 'is_active_delivery' => true]);
        $this->frangoEspecial = PizzaFlavor::create(['name' => 'Frango Especial', 'base_price' => 95.00, 'flavor_category' => 'especiais', 'is_active_delivery' => true]);
        $this->strogFrango = PizzaFlavor::create(['name' => 'Strogonoff de Frango', 'base_price' => 95.00, 'flavor_category' => 'especiais', 'is_active_delivery' => true]);
        $this->file = PizzaFlavor::create(['name' => 'Filé', 'base_price' => 125.00, 'flavor_category' => 'especiais', 'is_active_delivery' => true]);

        $this->pizzaDoDia = Product::create([
            'name' => 'Pizza do Dia (Calabresa, Mussarela e Frango c/ Catupiry)',
            'category' => 'Promoções',
            'price' => 80.00,
            'is_active_delivery' => true,
            'is_active_pos' => true,
        ]);

        $this->cervejaLongNeck = Product::create([
            'name' => 'Cerveja Long Neck',
            'category' => 'Bebidas',
            'price' => 15.00,
            'is_active_delivery' => true,
            'is_active_pos' => true,
        ]);

        $this->refriLata = Product::create([
            'name' => 'Refrigerante Lata',
            'category' => 'Bebidas',
            'price' => 6.00,
            'is_active_delivery' => true,
            'is_active_pos' => true,
        ]);

        Neighborhood::create(['name' => 'Centro', 'city' => 'Torres', 'delivery_fee' => 12.00]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // =========================================================================
    // BUG #1 (MAIRA 27/12): Old store_closed history from 12 days ago must NOT
    // leak into Gemini prompt when store is OPEN today
    // =========================================================================
    public function test_maira_stale_closed_history_is_excluded_from_llm_when_store_is_open(): void
    {
        config(['services.ai.gemini_key' => 'fake-gemini-key']);

        $capturedPayload = null;
        Http::fake(function ($request) use (&$capturedPayload) {
            $capturedPayload = $request->data();

            return Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'Oii Maira! Tudo bem? Pode pedir por aqui comigo 🍕']]],
                ]],
            ], 200);
        });

        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'MAIRA',
            'customer_phone' => '83511428051072',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        // 12-day-old closed store conversation from Dec 15
        $oldClient = AiMessage::create([
            'ai_conversation_id' => $conv->id,
            'sender' => 'client',
            'content' => 'Boa tarde',
        ]);
        $oldClient->forceFill(['created_at' => now()->subDays(12)])->saveQuietly();

        $oldBot = AiMessage::create([
            'ai_conversation_id' => $conv->id,
            'sender' => 'bot',
            'agent_id' => 'bia',
            'content' => 'No momento a pizzaria está fechada. Sex: 18:30 às 23:00.',
            'metadata' => ['intent' => 'store_closed'],
        ]);
        $oldBot->forceFill(['created_at' => now()->subDays(12)])->saveQuietly();

        $service = app(OmnichannelAiService::class);
        $res = $service->processIncomingMessage($conv, 'Oii');

        $this->assertNotNull($capturedPayload);
        $userPrompt = json_encode($capturedPayload['contents'] ?? [], JSON_UNESCAPED_UNICODE);
        $systemPrompt = json_encode($capturedPayload['system_instruction'] ?? $capturedPayload['systemInstruction'] ?? [], JSON_UNESCAPED_UNICODE);

        $this->assertStringNotContainsString('18:30 às 23:00', $userPrompt);
        $this->assertStringContainsString('ABERTA E RECEBENDO PEDIDOS NORMALMENTE', $systemPrompt);
        $this->assertStringNotContainsString('fechados', mb_strtolower((string) $res['bot_message']->content));
    }

    // =========================================================================
    // BUG #2 & #3 (Tiago Cecchini 27/12): Promo alias + "4 dela" + multi-line qty + bare Frango
    // =========================================================================
    public function test_tiago_promo_alias_and_follow_up_dela_match_pizza_do_dia(): void
    {
        $service = app(OmnichannelAiService::class);

        // Case A: direct "4 pizzas da promoção de hoje" adds 4x Pizza do Dia = R$ 320 immediately
        $convA = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Tiago Cecchini',
            'customer_phone' => '5551992268067',
            'status' => 'bot_attending',
            'ai_enabled' => true,
        ]);

        $resA = $service->processIncomingMessage($convA, '4 pizzas da promoção de hoje');
        $convA->refresh();
        $this->assertCount(1, $convA->draft_cart['items']);
        $this->assertEquals(4, $convA->draft_cart['items'][0]['quantity']);
        $this->assertEquals(320.0, (float) $convA->draft_cart['subtotal']);
        $this->assertEquals($this->pizzaDoDia->id, $convA->draft_cart['items'][0]['product_id']);
        $this->assertStringContainsString('Pizza do Dia', (string) $resA['bot_message']->content);

        // Case B: bot previously offered Pizza do Dia, customer replies "4 dela"
        $convB = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Tiago Cecchini',
            'customer_phone' => '5551992268068',
            'status' => 'bot_attending',
            'ai_enabled' => true,
        ]);
        AiMessage::create([
            'ai_conversation_id' => $convB->id,
            'sender' => 'bot',
            'agent_id' => 'bia',
            'content' => 'Nossa promoção de hoje é a *Pizza do Dia* (Calabresa, Mussarela e Frango c/ Catupiry) por R$ 80,00 cada. Vai querer as 4 dela?',
        ]);
        $service->processIncomingMessage($convB, '4 dela');
        $convB->refresh();
        $this->assertCount(1, $convB->draft_cart['items']);
        $this->assertEquals(4, $convB->draft_cart['items'][0]['quantity']);
        $this->assertEquals(320.0, (float) $convB->draft_cart['subtotal']);
    }

    public function test_tiago_multiline_quantity_flavors_and_bare_frango_disambiguation(): void
    {
        $service = app(OmnichannelAiService::class);
        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Tiago Cecchini',
            'customer_phone' => '5551992268069',
            'status' => 'bot_attending',
            'ai_enabled' => true,
        ]);

        // Send multiline quantity flavor list: 2 calabresa + 1 mussarela + 1 frango (4 pizzas total!)
        $r1 = $service->processIncomingMessage($conv, "2 calabresa\n1 mussarela\n1 frango");
        $conv->refresh();

        $this->assertCount(2, $conv->draft_cart['pending_pizzas'], 'Calabresa (2x) and Mussarela (1x) must be queued separately');
        $this->assertEquals(2, $conv->draft_cart['pending_pizzas'][0]['quantity']);
        $this->assertEquals(1, $conv->draft_cart['pending_pizzas'][1]['quantity']);
        $this->assertNotEmpty($conv->draft_cart['pending_flavor_choice'], 'Bare frango must ask Frango com Catupiry vs Frango Especial');
        $this->assertStringContainsString('Frango com Catupiry', (string) $r1['bot_message']->content);
        $this->assertStringContainsString('Frango Especial', (string) $r1['bot_message']->content);

        // Customer picks option 1 (Frango com Catupiry)
        $r2 = $service->processIncomingMessage($conv->fresh(), '1');
        $conv->refresh();
        $this->assertEmpty($conv->draft_cart['pending_flavor_choice']);
        $this->assertCount(3, $conv->draft_cart['pending_pizzas']);
        $this->assertStringContainsString('Qual tamanho', (string) $r2['bot_message']->content);

        // Customer picks Grande -> creates 3 lines summing 4 pizzas = 2*85 + 1*80 + 1*90 = R$ 340
        $service->processIncomingMessage($conv->fresh(), 'Grande');
        $conv->refresh();
        $this->assertCount(3, $conv->draft_cart['items']);
        $this->assertEquals(340.0, (float) $conv->draft_cart['subtotal']);
    }

    // =========================================================================
    // BUG #4 & #6 & #7: Online cart reset + cancel/manter + 9th-digit lookup +
    // deduplicated item bullets + concise order_status_confirmed with wait time
    // =========================================================================
    public function test_online_paid_update_clears_draft_dedupes_notes_and_handles_cancel_manter_safely(): void
    {
        $service = app(OmnichannelAiService::class);
        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Gustavo Corrêa',
            'customer_phone' => '5554999121160',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'delivery_type' => 'pickup',
            'draft_cart' => [
                'items' => [[
                    'type' => 'pizza',
                    'pizza_size_id' => $this->grande->id,
                    'name' => 'Pizza Grande (Calabresa)',
                    'quantity' => 1,
                    'unit_price' => 85,
                    'subtotal' => 85,
                ]],
                'subtotal' => 85,
                'total' => 85,
                'awaiting' => 'delivery_type',
            ],
        ]);

        $order = Order::create([
            'status' => Order::STATUS_PENDING,
            'type' => 'delivery',
            'customer_name' => 'Gustavo Corrêa',
            'customer_phone' => '54999121160',
            'delivery_address' => 'Av. Beira Mar, 500',
            'delivery_fee' => 15,
            'total_amount' => 140,
            'short_code' => '0BQF7',
            'source_channel' => 'digital_menu',
        ]);
        $oi = OrderItem::create([
            'order_id' => $order->id,
            'pizza_size_id' => $this->grande->id,
            'quantity' => 1,
            'unit_price' => 125,
            'subtotal' => 125,
            'type' => 'pizza',
            'notes' => '⚠️ Filé: S/ Orégano|⚠️ Filé: S/ Orégano|⚠️ Filé: S/ Orégano',
        ]);
        $oi->flavors()->attach([
            $this->file->id => ['id' => \Illuminate\Support\Str::uuid()->toString(), 'fraction' => '1/3'],
        ]);

        Http::fake(['*' => Http::response(['ok' => true, 'delivered_via' => 'whatsapp_bridge'], 200)]);

        $notifier = app(OrderNotificationService::class);
        $notifier->notifyPaymentApproved($order->fresh());

        $conv->refresh();
        // Old draft_cart was cleared!
        $this->assertSame([], $conv->draft_cart['items']);
        $this->assertEquals('order_closed', $conv->status);

        // Notification deduplicated notes ("⚠️ Filé: S/ Orégano" appears only ONCE!)
        $paidMsg = $conv->messages()->latest('id')->first();
        $this->assertEquals(1, substr_count((string) $paidMsg->content, '⚠️ Filé: S/ Orégano'));

        // Customer says "Manter" or "Manter o pedido que já foi pago" -> deterministic confirmation!
        $keepRes = $service->processIncomingMessage($conv->fresh(), 'Manter o pedido que já foi pago');
        $this->assertStringContainsString('#0BQF7', (string) $keepRes['bot_message']->content);
        $this->assertStringNotContainsString('cancelado', mb_strtolower((string) $keepRes['bot_message']->content));

        // Customer says "Quero cancelar o pedido" when cart is empty and #0BQF7 is active -> escalates to human, NEVER claims cancelled
        $cancelRes = $service->processIncomingMessage($conv->fresh(), 'Quero cancelar o pedido');
        $conv->refresh();
        $this->assertEquals('human_takeover', $conv->status);
        $this->assertFalse($conv->ai_enabled);
        $this->assertStringContainsString('atendente', mb_strtolower((string) $cancelRes['bot_message']->content));
        $this->assertStringContainsString('#0BQF7', (string) $cancelRes['bot_message']->content);
    }

    public function test_gabriela_ninth_digit_lookup_on_rejected_order_and_rodrigo_concise_status_with_wait_time(): void
    {
        $service = app(OmnichannelAiService::class);

        // Gabriela (#PJLYQ): order stored with 10 local digits (54992244666 -> wait: 11 digits vs 10 digits 555492244666)
        Order::create([
            'status' => Order::STATUS_REJECTED,
            'type' => 'pickup',
            'customer_name' => 'Gabriela',
            'customer_phone' => '54992244666',
            'total_amount' => 95,
            'short_code' => 'PJLYQ',
            'source_channel' => 'digital_menu',
        ]);
        $gabrielaConv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Gabriela',
            'customer_phone' => '555492244666',
            'status' => 'bot_attending',
            'ai_enabled' => true,
        ]);
        $gabRes = $service->processIncomingMessage($gabrielaConv, 'Gostaria de cancelar o pedido');
        $this->assertStringContainsString('#PJLYQ', (string) $gabRes['bot_message']->content);
        $this->assertStringContainsString('cancelado', mb_strtolower((string) $gabRes['bot_message']->content));

        // Rodrigo (#SWWGJ): concise tracking status + wait estimate without echoing tracking link
        $rodrigoOrder = Order::create([
            'status' => Order::STATUS_PENDING,
            'type' => 'pickup',
            'customer_name' => 'Rodrigo',
            'customer_phone' => '5554991563423',
            'total_amount' => 95,
            'short_code' => 'SWWGJ',
            'source_channel' => 'digital_menu',
        ]);
        $rodrigoConv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Rodrigo',
            'customer_phone' => '5554991563423',
            'status' => 'order_closed',
            'ai_enabled' => true,
            'last_order_id' => $rodrigoOrder->id,
        ]);
        $rStatus = $service->processIncomingMessage($rodrigoConv, 'Oi! Estou acompanhando o pedido #SWWGJ (Rodrigo) pelo link e queria falar sobre ele.');
        $statusText = (string) $rStatus['bot_message']->content;
        $this->assertStringContainsString('#SWWGJ', $statusText);
        $this->assertStringContainsString('Previsão atual', $statusText);
        $this->assertStringNotContainsString('https://www.pedidofeito.tech', $statusText);

        $rWait = $service->processIncomingMessage($rodrigoConv->fresh(), 'Tem ideia de horário que fica pronta?');
        $this->assertEquals('ask_wait_time', $rWait['bot_message']->metadata['intent'] ?? null);
        $this->assertStringContainsString('30 a 40 min', (string) $rWait['bot_message']->content);
    }

    // =========================================================================
    // BUG #5 (Guilherme 27/12) + WARM CLOSED-STORE ATTRACTION (Today / Tomorrow / Weekday)
    // =========================================================================
    public function test_closed_store_warm_copy_no_spam_and_answers_drinks_and_salon_questions(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 27, 18, 41, 0, 'America/Sao_Paulo'));
        $this->settings->update([
            'is_open' => true,
            'allow_preorder_when_closed' => false,
            'opening_hours' => [
                'monday' => ['open' => '18:00', 'close' => '23:30', 'closed' => true],
                'tuesday' => ['open' => '18:00', 'close' => '23:30', 'closed' => true],
                'wednesday' => ['open' => '18:00', 'close' => '23:30', 'closed' => true],
                'thursday' => ['open' => '19:30', 'close' => '23:30', 'closed' => false],
                'friday' => ['open' => '19:30', 'close' => '23:30', 'closed' => false],
                'saturday' => ['open' => '19:30', 'close' => '23:30', 'closed' => false],
                'sunday' => ['open' => '19:30', 'close' => '23:30', 'closed' => false],
            ],
        ]);

        $service = app(OmnichannelAiService::class);
        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Guilherme Amaro',
            'customer_phone' => '206657367834633',
            'status' => 'bot_attending',
            'ai_enabled' => true,
        ]);

        // 1. Greeting on Sunday 18:41 -> warm welcome for "hoje a partir das 19:30" (no giant timetable!)
        $r1 = $service->processIncomingMessage($conv, 'Oiii');
        $txt1 = (string) $r1['bot_message']->content;
        $this->assertStringContainsString('hoje a partir das 19:30', $txt1);
        $this->assertStringContainsString('fechados', mb_strtolower($txt1));
        $this->assertStringNotContainsString('• Qui:', $txt1);

        // 2. Immediate follow-up "Tudo bem?" -> short warm reply, NO repeated menu link
        $r2 = $service->processIncomingMessage($conv->fresh(), 'Tudo bem?');
        $txt2 = (string) $r2['bot_message']->content;
        $this->assertLessThan(150, mb_strlen($txt2));
        $this->assertStringNotContainsString('http', $txt2);

        // 3. Question "Tem cerveja/chopp? Se sim, quais as opções?" -> real catalog answer!
        $r3 = $service->processIncomingMessage($conv->fresh(), 'Tem cerveja/chopp? Se sim, quais as opções?');
        $txt3 = (string) $r3['bot_message']->content;
        $this->assertStringContainsString('Cerveja Long Neck', $txt3);
        $this->assertStringNotContainsString('horários', mb_strtolower($txt3));

        // 4. Question "Precisa reservar lugar hoje?" -> order of arrival!
        $r4 = $service->processIncomingMessage($conv->fresh(), 'Precisa reservar lugar hoje?');
        $this->assertStringContainsString('ordem de chegada', mb_strtolower((string) $r4['bot_message']->content));

        // 5. Same check on Monday -> says "quinta-feira a partir das 19:30" dynamically!
        Carbon::setTestNow(Carbon::create(2026, 12, 28, 15, 0, 0, 'America/Sao_Paulo'));
        $avail = app(StoreAvailabilityService::class)->evaluate($this->settings->fresh());
        $this->assertEquals('quinta-feira a partir das 19:30', $avail['next_opening']['natural_phrase']);
        $this->assertFalse($avail['can_accept_preorder']);
    }

    // =========================================================================
    // FULL PRE-RESERVATION (Pré-reserva) SYSTEM + OWNER TOGGLE + AI TOOLS
    // =========================================================================
    public function test_preorder_toggle_defaults_false_and_works_via_panel_and_ai_tools(): void
    {
        // Default on migration / fresh settings is ALWAYS false
        $fresh = StoreSetting::create(['store_name' => 'Nova Pizzaria Teste', 'is_open' => false]);
        $this->assertFalse((bool) $fresh->allow_preorder_when_closed);

        // Owner toggles via POST /settings/preorder and Inertia shared storeSetting reflects true
        $this->actingAs($this->admin)
            ->post('/settings/preorder', ['allow_preorder_when_closed' => true])
            ->assertRedirect();
        $this->assertTrue((bool) $this->settings->fresh()->allow_preorder_when_closed);
        $this->actingAs($this->admin)
            ->get('/orders')
            ->assertInertia(fn ($page) => $page->where('storeSetting.allow_preorder_when_closed', true));

        $this->actingAs($this->admin)
            ->post('/settings/preorder', ['allow_preorder_when_closed' => false])
            ->assertRedirect();
        $this->assertFalse((bool) $this->settings->fresh()->allow_preorder_when_closed);
        $this->actingAs($this->admin)
            ->get('/orders')
            ->assertInertia(fn ($page) => $page->where('storeSetting.allow_preorder_when_closed', false));

        // Specialist AI (Maya / Clara / Bia) can also toggle via propose_toggle_preorder + PendingActionExecutor
        $registry = app(AiAgentToolRegistry::class);
        $collector = [];
        $toolRes = $registry->executeToolCall('propose_toggle_preorder', ['active' => true], 'maya', $this->settings->fresh(), $collector);
        $this->assertTrue($toolRes['pending_approval']);

        $pending = AiPendingAction::findOrFail($toolRes['pending_action_id']);
        app(AiPendingActionExecutor::class)->approveAndExecute($pending, $this->admin->id);
        $this->assertTrue((bool) $this->settings->fresh()->allow_preorder_when_closed);
    }

    public function test_full_preorder_flow_identifies_name_and_phone_validates_time_creates_scheduled_order_and_prints_banner(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 27, 17, 0, 0, 'America/Sao_Paulo'));
        $this->settings->update([
            'is_open' => false,
            'allow_preorder_when_closed' => true,
            'opening_hours' => [
                'sunday' => ['open' => '19:30', 'close' => '23:30', 'closed' => false],
                'monday' => ['open' => '18:00', 'close' => '23:30', 'closed' => true],
            ],
        ]);
        // Even with NO open cash register, pre-orders must be accepted when toggle is ON!
        CashRegister::query()->update(['status' => 'closed', 'closed_at' => now()]);

        $service = app(OmnichannelAiService::class);
        $conv = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Raafih 💋',
            'customer_phone' => '206657367834633', // @lid placeholder (>=14 digits)
            'status' => 'bot_attending',
            'ai_enabled' => true,
        ]);

        // 1. Greeting invites warm pre-reservation
        $r1 = $service->processIncomingMessage($conv, 'Oi');
        $this->assertStringContainsString('pré-reservado', mb_strtolower((string) $r1['bot_message']->content));
        $this->assertStringContainsString('hoje a partir das 19:30', (string) $r1['bot_message']->content);

        // 2. Customer orders pizza without time -> asks valid time window
        $r2 = $service->processIncomingMessage($conv->fresh(), 'Quero 1 grande de calabresa');
        $this->assertStringContainsString('19:30 às 23:30', (string) $r2['bot_message']->content);
        $this->assertEquals('preorder_time', $conv->fresh()->draft_cart['awaiting']);

        // 3. Invalid time (18:00 before opening) -> rejected politely
        $rInvalid = $service->processIncomingMessage($conv->fresh(), '18:00');
        $this->assertNull($conv->fresh()->draft_cart['scheduled_for'] ?? null);
        $this->assertStringContainsString('19:30 às 23:30', (string) $rInvalid['bot_message']->content);

        // 4. Valid time (20:30) -> saved, proceeds to delivery_type
        $rTime = $service->processIncomingMessage($conv->fresh(), '20:30');
        $conv->refresh();
        $this->assertNotNull($conv->draft_cart['scheduled_for']);
        $this->assertEquals('delivery_type', $conv->draft_cart['awaiting']);
        $this->assertStringContainsString('Entrega', (string) $rTime['bot_message']->content);

        // 5. Delivery + payment -> asks real Name because profile was "Raafih 💋"
        $service->processIncomingMessage($conv->fresh(), 'Retirada');
        $rPay = $service->processIncomingMessage($conv->fresh(), '3');
        $this->assertEquals('customer_name', $conv->fresh()->draft_cart['awaiting']);
        $this->assertStringContainsString('nome', mb_strtolower((string) $rPay['bot_message']->content));

        // 6. Real name -> asks real Cell Phone because sender was @lid
        $rPhonePrompt = $service->processIncomingMessage($conv->fresh(), 'Rafael Martins');
        $conv->refresh();
        $this->assertEquals('Rafael Martins', $conv->customer_name);
        $this->assertEquals('customer_phone', $conv->draft_cart['awaiting']);
        $this->assertStringContainsString('celular', mb_strtolower((string) $rPhonePrompt['bot_message']->content));

        // 7. Cell phone with DDD -> shows Confirmation Card with scheduled time, name & phone
        $rCard = $service->processIncomingMessage($conv->fresh(), '(51) 99876-5432');
        $conv->refresh();
        $this->assertEquals('5551998765432', $conv->customer_phone);
        $this->assertEquals('confirm_order', $conv->draft_cart['awaiting']);
        $cardTxt = (string) $rCard['bot_message']->content;
        $this->assertStringContainsString('27/12', $cardTxt);
        $this->assertStringContainsString('20:30', $cardTxt);
        $this->assertStringContainsString('Rafael Martins', $cardTxt);
        $this->assertStringContainsString('5551998765432', $cardTxt);

        // 8. Final confirmation -> Order created with scheduled_for!
        $rFinal = $service->processIncomingMessage($conv->fresh(), 'Sim');
        $order = $rFinal['order_created'];
        $this->assertNotNull($order);
        $this->assertEquals('Rafael Martins', $order->customer_name);
        $this->assertEquals('5551998765432', $order->customer_phone);
        $this->assertNotNull($order->scheduled_for);
        $this->assertEquals('27/12 20:30', $order->scheduled_for->format('d/m H:i'));
        $this->assertStringContainsString('Pré-reserva', (string) $rFinal['bot_message']->content);

        // 9. Thermal receipt includes clear *** PRE-RESERVA: 27/12 20:30 *** banner
        $connector = new DummyPrintConnector;
        $printer = new Printer($connector);
        app(ReceiptFormatter::class)->formatKitchenTicket($printer, $order);
        $ticketRaw = $connector->getData();
        $printer->close();
        $this->assertStringContainsString('PRE-RESERVA: 27/12 20:30', $ticketRaw);
    }
}

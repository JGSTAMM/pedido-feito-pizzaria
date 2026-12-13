<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\CashRegister;
use App\Models\Neighborhood;
use App\Models\Order;
use App\Models\PizzaFlavor;
use App\Models\PizzaSize;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\PaymentGatewayService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Mockery;
use Tests\TestCase;

class WhatsAppOrderAndPaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    private SaasTenant $tenant;

    private User $admin;

    private PizzaSize $sizeGrande;

    private PizzaFlavor $calabresa;

    private PizzaFlavor $quatroQueijos;

    private Product $bordaCatupiry;

    private Product $coca2l;

    private Neighborhood $centro;

    private CashRegister $register;

    private string $bridgeSecret = 'test-bridge-secret-123456';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        config([
            'services.whatsapp_bridge.url' => 'http://127.0.0.1:3010',
            'services.whatsapp_bridge.secret' => $this->bridgeSecret,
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
            'restaurant_name' => 'Pizzaria Teste WhatsApp',
            'slug' => 'pizzariatestewa',
            'owner_name' => 'Admin Teste',
            'owner_email' => 'admin@pizzariatestewa.com',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        app(TenantContext::class)->set($this->tenant);

        StoreSetting::create([
            'store_name' => 'Pizzaria Teste WhatsApp',
            'is_open' => true,
            'whatsapp_ai_enabled' => true,
            'whatsapp_ai_agent_name' => 'Bia',
            'whatsapp_order_updates_enabled' => true,
            'mercadopago_access_token' => 'TEST-MP-TOKEN',
        ]);

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'saas_tenant_id' => $this->tenant->id,
        ]);

        $this->register = CashRegister::create([
            'user_id' => $this->admin->id,
            'opening_balance' => 100.00,
            'opened_at' => now()->subHour(),
            'status' => 'open',
        ]);

        $this->sizeGrande = PizzaSize::create([
            'name' => 'Grande',
            'slices' => 8,
            'max_flavors' => 2,
            'is_special_broto_rule' => false,
        ]);

        $this->calabresa = PizzaFlavor::create([
            'name' => 'Calabresa',
            'base_price' => 75.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $this->quatroQueijos = PizzaFlavor::create([
            'name' => 'Quatro Queijos',
            'base_price' => 85.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $this->bordaCatupiry = Product::create([
            'name' => 'Borda de Catupiry',
            'category' => 'Extras',
            'price' => 12.00,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $this->coca2l = Product::create([
            'name' => 'Coca-Cola 2L',
            'category' => 'Bebidas',
            'price' => 14.00,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $this->centro = Neighborhood::create([
            'name' => 'Centro',
            'city' => 'Porto Alegre',
            'delivery_fee' => 8.00,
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
            ],
            $raw
        );
    }

    public function test_guided_whatsapp_pizza_order_with_two_flavors_border_beverage_and_pix_payment_link(): void
    {
        Http::fake([
            'http://127.0.0.1:3010/sessions/*/send' => Http::response([
                'ok' => true,
                'jid' => '5551999112233@s.whatsapp.net',
                'message_ids' => ['msg-1', 'msg-2'],
            ], 200),
        ]);

        $gatewayMock = Mockery::mock(PaymentGatewayService::class)->makePartial();
        $gatewayMock->shouldReceive('hasConfiguredAccessToken')->andReturn(true);
        $gatewayMock->shouldReceive('createPixPayment')
            ->once()
            ->andReturnUsing(function (Order $order) {
                $pixCode = '00020126580014BR.GOV.BCB.PIX0136test-pix-copia-e-cola-123456';
                $order->update([
                    'payment_gateway_id' => '99887766',
                    'payment_method_online' => 'pix',
                    'online_payment_status' => 'pending',
                    'pix_qr_code' => $pixCode,
                    'pix_qr_code_base64' => base64_encode('fake-png'),
                ]);

                return [
                    'success' => true,
                    'data' => [
                        'gateway_payment_id' => '99887766',
                        'status' => 'pending',
                        'qr_code' => $pixCode,
                    ],
                ];
            });
        $this->app->instance(PaymentGatewayService::class, $gatewayMock);

        // 1. Customer orders 2-flavor pizza with border + beverage
        $res1 = $this->postSignedBridgeWebhook([
            'source' => 'whatsapp_bridge',
            'event' => 'inbound_message',
            'phone' => '5551999112233',
            'remote_jid' => '5551999112233@s.whatsapp.net',
            'message_id' => 'wa-1',
            'customer_name' => 'Carlos Cliente',
            'message' => 'Oi! Quero 1 pizza grande metade calabresa metade 4 queijos com borda de catupiry e 1 coca-cola 2l',
        ]);

        $res1->assertOk()->assertJson(['success' => true]);
        $items = $res1->json('draft_cart.items');
        $this->assertCount(2, $items);
        $this->assertEquals('pizza', collect($items)->firstWhere('type', 'pizza')['type']);
        $this->assertStringContainsString('Entrega', (string) $res1->json('reply'));

        // 2. Customer sends delivery address & neighborhood
        $res2 = $this->postSignedBridgeWebhook([
            'source' => 'whatsapp_bridge',
            'event' => 'inbound_message',
            'phone' => '5551999112233',
            'remote_jid' => '5551999112233@s.whatsapp.net',
            'message_id' => 'wa-2',
            'customer_name' => 'Carlos Cliente',
            'message' => 'Entrega na Rua das Flores, 120 Centro',
        ]);

        $res2->assertOk();
        $this->assertStringContainsString('Como prefere pagar', (string) $res2->json('reply'));

        // 3. Customer picks option 1 (PIX Online)
        $res3 = $this->postSignedBridgeWebhook([
            'source' => 'whatsapp_bridge',
            'event' => 'inbound_message',
            'phone' => '5551999112233',
            'remote_jid' => '5551999112233@s.whatsapp.net',
            'message_id' => 'wa-3',
            'customer_name' => 'Carlos Cliente',
            'message' => '1',
        ]);

        $res3->assertOk();
        $this->assertStringContainsString('PIX Online', (string) $res3->json('reply'));
        $this->assertStringContainsString('SIM', (string) $res3->json('reply'));

        // 4. Customer confirms with "Sim"
        $res4 = $this->postSignedBridgeWebhook([
            'source' => 'whatsapp_bridge',
            'event' => 'inbound_message',
            'phone' => '5551999112233',
            'remote_jid' => '5551999112233@s.whatsapp.net',
            'message_id' => 'wa-4',
            'customer_name' => 'Carlos Cliente',
            'message' => 'Sim',
        ]);

        $res4->assertOk();
        $orderId = $res4->json('order_created_id');
        $this->assertNotNull($orderId);

        $order = Order::with(['items.flavors', 'items.pizzaSize'])->findOrFail($orderId);
        $this->assertEquals(Order::STATUS_AWAITING_PAYMENT, $order->status);
        $this->assertEquals('whatsapp_ai', $order->source_channel);
        $this->assertEquals($this->register->id, $order->cash_register_id);
        $this->assertEquals($this->centro->id, $order->neighborhood_id);
        $this->assertEquals(8.00, (float) $order->delivery_fee);

        // Verify real pizza item with 2 flavors attached and border in notes
        $pizzaItem = $order->items->firstWhere('type', 'pizza');
        $this->assertNotNull($pizzaItem);
        $this->assertEquals($this->sizeGrande->id, $pizzaItem->pizza_size_id);
        $this->assertCount(2, $pizzaItem->flavors);
        $this->assertStringContainsString('Borda: Borda de Catupiry', (string) $pizzaItem->notes);

        // Kitchen must NOT print yet while PIX is awaiting payment
        $this->assertEquals(0, PrintJob::where('order_id', $order->id)->count());

        // Verify 2 outbound WhatsApp messages: summary + signed link, then raw PIX Copia e Cola
        $outboundMessages = $res4->json('outbound_messages');
        $this->assertCount(2, $outboundMessages);
        $this->assertStringContainsString("/{$this->tenant->slug}/pagar/{$order->id}", $outboundMessages[0]);
        $this->assertEquals('00020126580014BR.GOV.BCB.PIX0136test-pix-copia-e-cola-123456', $outboundMessages[1]);

        // 5. Public signed payment page works without login, unsigned returns 403
        $this->get("/{$this->tenant->slug}/pagar/{$order->id}")->assertForbidden();

        $signedUrl = URL::temporarySignedRoute('public.order.pay', now()->addHour(), [
            'storeSlug' => $this->tenant->slug,
            'order' => $order->id,
        ]);
        $this->get($signedUrl)->assertOk();

        // 6. When Mercado Pago approves payment -> transitions to pending, prints kitchen ticket, notifies WhatsApp
        $gatewayMock->markOrderAsPaidOnline($order, '99887766');
        $order->refresh();

        $this->assertEquals(Order::STATUS_PENDING, $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertEquals(1, PrintJob::where('order_id', $order->id)->where('type', 'kitchen')->count());
    }

    public function test_whatsapp_cash_order_prints_immediately_and_enters_kanban(): void
    {
        Http::fake([
            'http://127.0.0.1:3010/sessions/*/send' => Http::response(['ok' => true, 'message_ids' => ['m1']], 200),
        ]);

        $this->postSignedBridgeWebhook([
            'source' => 'whatsapp_bridge',
            'event' => 'inbound_message',
            'phone' => '5551988887777',
            'message_id' => 'cash-1',
            'customer_name' => 'Ana Retirada',
            'message' => 'Quero 1 pizza grande de calabresa retirada no balcão dinheiro troco para 100',
        ])->assertOk();

        $confirmRes = $this->postSignedBridgeWebhook([
            'source' => 'whatsapp_bridge',
            'event' => 'inbound_message',
            'phone' => '5551988887777',
            'message_id' => 'cash-2',
            'customer_name' => 'Ana Retirada',
            'message' => 'Sim',
        ])->assertOk();

        $order = Order::findOrFail($confirmRes->json('order_created_id'));
        $this->assertEquals(Order::STATUS_PENDING, $order->status);
        $this->assertEquals('pickup', $order->type);
        $this->assertEquals(0.0, (float) $order->delivery_fee);
        $this->assertStringContainsString('Troco para R$ 100,00', (string) $order->notes);
        $this->assertEquals(1, PrintJob::where('order_id', $order->id)->where('type', 'kitchen')->count());
    }

    public function test_whatsapp_bridge_rejects_invalid_hmac_and_pauses_ai_on_human_takeover(): void
    {
        Http::fake([
            'http://127.0.0.1:3010/sessions/*/send' => Http::response(['ok' => true, 'message_ids' => ['m1']], 200),
        ]);

        // Invalid signature must be rejected with 401
        $this->withHeaders(['X-Bridge-Signature' => 'invalid-hmac'])
            ->postJson("/api/webhooks/omnichannel/{$this->tenant->slug}", [
                'source' => 'whatsapp_bridge',
                'event' => 'inbound_message',
                'phone' => '5551977776666',
                'message' => 'Oi',
            ])
            ->assertUnauthorized();

        // Start conversation
        $this->postSignedBridgeWebhook([
            'source' => 'whatsapp_bridge',
            'event' => 'inbound_message',
            'phone' => '5551977776666',
            'message_id' => 'ht-1',
            'customer_name' => 'Bruno',
            'message' => 'Oi, qual o cardápio?',
        ])->assertOk();

        // Owner replies manually from WhatsApp phone -> human_takeover pauses AI
        $this->postSignedBridgeWebhook([
            'source' => 'whatsapp_bridge',
            'event' => 'human_takeover',
            'phone' => '5551977776666',
            'message_id' => 'ht-owner-1',
        ])->assertOk();

        $conv = AiConversation::where('customer_phone', '5551977776666')->firstOrFail();
        $this->assertEquals('human_takeover', $conv->status);
        $this->assertFalse($conv->ai_enabled);

        // Next customer message must NOT trigger bot reply
        $silentRes = $this->postSignedBridgeWebhook([
            'source' => 'whatsapp_bridge',
            'event' => 'inbound_message',
            'phone' => '5551977776666',
            'message_id' => 'ht-2',
            'customer_name' => 'Bruno',
            'message' => 'Obrigado pelo atendimento!',
        ])->assertOk();

        $this->assertNull($silentRes->json('reply'));
    }

    public function test_multi_pizza_message_with_grande_two_flavors_and_broto_extracts_separate_pizzas_with_exact_quantities(): void
    {
        Http::fake([
            'http://127.0.0.1:3010/sessions/*/send' => Http::response(['ok' => true, 'message_ids' => ['m-desiree']], 200),
        ]);

        $sizeBroto = PizzaSize::create([
            'name' => 'Broto',
            'slices' => 4,
            'max_flavors' => 1,
            'is_special_broto_rule' => true,
        ]);

        $fileCebola = PizzaFlavor::create([
            'name' => 'Filé com Cebola',
            'base_price' => 95.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $camarao = PizzaFlavor::create([
            'name' => 'Camarão',
            'base_price' => 100.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $chocMorango = PizzaFlavor::create([
            'name' => 'Chocolate Preto com Morango',
            'base_price' => 80.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        // Desiree's exact real WhatsApp message
        $desireeMessage = "Boa noite! Gostaria de fazer um pedido:\n\n"
            ."🍕 1 pizza grande – 2 sabores:\n\n"
            ."• Filé com cebola caramelizada\n"
            ."• Camarão\n\n"
            ."🍫 1 pizza broto:\n\n"
            ."• Chocolate preto com morango\n\n"
            .'Desde já, obrigada!';

        $res = $this->postSignedBridgeWebhook([
            'source' => 'whatsapp_bridge',
            'event' => 'inbound_message',
            'phone' => '5551998086000',
            'remote_jid' => '5551998086000@s.whatsapp.net',
            'message_id' => 'wa-desiree-1',
            'customer_name' => 'Desiree',
            'message' => $desireeMessage,
        ]);

        $res->assertOk()->assertJson(['success' => true]);

        $items = $res->json('draft_cart.items');
        $this->assertCount(2, $items);

        $grandeItem = collect($items)->firstWhere('pizza_size_id', $this->sizeGrande->id);
        $brotoItem = collect($items)->firstWhere('pizza_size_id', $sizeBroto->id);

        $this->assertNotNull($grandeItem, 'Pizza Grande must be extracted as its own item');
        $this->assertNotNull($brotoItem, 'Pizza Broto must be extracted as its own item');

        $this->assertSame(1, $grandeItem['quantity']);
        $this->assertEqualsCanonicalizing(
            [$fileCebola->id, $camarao->id],
            $grandeItem['flavor_ids']
        );
        $this->assertNotContains($chocMorango->id, $grandeItem['flavor_ids']);

        $this->assertSame(1, $brotoItem['quantity']);
        $this->assertSame([$chocMorango->id], $brotoItem['flavor_ids']);

        // Grande (max 95/100 = 100) + Broto (special broto rule, priced separately, never 200 for 2x Grande)
        $this->assertEquals(100.0, (float) $grandeItem['subtotal']);
        $this->assertLessThan(100.0, (float) $brotoItem['subtotal']);
    }

    public function test_quantity_parser_ignores_flavor_and_slice_counts_and_scopes_quantities_and_borders_per_pizza(): void
    {
        Http::fake([
            'http://127.0.0.1:3010/sessions/*/send' => Http::response(['ok' => true, 'message_ids' => ['m-qty']], 200),
        ]);

        $sizeBroto = PizzaSize::create([
            'name' => 'Broto',
            'slices' => 4,
            'max_flavors' => 1,
            'is_special_broto_rule' => true,
        ]);

        $choc = PizzaFlavor::create([
            'name' => 'Chocolate Preto com Morango',
            'base_price' => 80.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        // Case 1: "4 queijos", "8 fatias", "2 sabores" must NOT trigger qty 4, 8, or 2
        $res1 = $this->postSignedBridgeWebhook([
            'source' => 'whatsapp_bridge',
            'event' => 'inbound_message',
            'phone' => '5551991110001',
            'message_id' => 'wa-qty-1',
            'customer_name' => 'Marcos',
            'message' => 'Quero 1 pizza grande (8 fatias, 2 sabores): 4 queijos e calabresa',
        ]);
        $res1->assertOk();
        $items1 = $res1->json('draft_cart.items');
        $this->assertCount(1, $items1);
        $this->assertSame(1, $items1[0]['quantity']);

        // Case 2: 2 Pizzas Grandes with border + 1 Pizza Broto without border + "pizza inteira" alias
        $res2 = $this->postSignedBridgeWebhook([
            'source' => 'whatsapp_bridge',
            'event' => 'inbound_message',
            'phone' => '5551991110002',
            'message_id' => 'wa-qty-2',
            'customer_name' => 'Fernanda',
            'message' => 'Quero 2 pizzas grandes de calabresa com borda de catupiry e 1 broto de chocolate preto com morango',
        ]);
        $res2->assertOk();
        $items2 = $res2->json('draft_cart.items');
        $this->assertCount(2, $items2);

        $grande = collect($items2)->firstWhere('pizza_size_id', $this->sizeGrande->id);
        $broto = collect($items2)->firstWhere('pizza_size_id', $sizeBroto->id);

        $this->assertSame(2, $grande['quantity']);
        $this->assertSame($this->bordaCatupiry->id, $grande['border_id']);
        $this->assertSame(1, $broto['quantity']);
        $this->assertNull($broto['border_id']);
        $this->assertSame([$choc->id], $broto['flavor_ids']);

        // Case 3: "1 pizza inteira" alias maps to Grande alongside "1 broto"
        $res3 = $this->postSignedBridgeWebhook([
            'source' => 'whatsapp_bridge',
            'event' => 'inbound_message',
            'phone' => '5551991110003',
            'message_id' => 'wa-qty-3',
            'customer_name' => 'Paulo',
            'message' => 'Quero 1 pizza inteira de calabresa e 1 broto de chocolate preto com morango',
        ]);
        $res3->assertOk();
        $items3 = $res3->json('draft_cart.items');
        $this->assertCount(2, $items3);
        $this->assertNotNull(collect($items3)->firstWhere('pizza_size_id', $this->sizeGrande->id));
        $this->assertNotNull(collect($items3)->firstWhere('pizza_size_id', $sizeBroto->id));
    }
}

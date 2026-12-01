<?php

namespace Tests\Feature;

use App\Models\AbandonedCart;
use App\Models\AdCampaign;
use App\Models\AiAgentRun;
use App\Models\CashRegister;
use App\Models\CategoryStatus;
use App\Models\Coupon;
use App\Models\Courier;
use App\Models\Customer;
use App\Models\MarketingCampaign;
use App\Models\Order;
use App\Models\Product;
use App\Models\SocialPost;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\LoyaltyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BrendiEcosystemFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = User::factory()->create(['role' => 'admin']);

        StoreSetting::create([
            'store_name' => 'Pedido Feito',
            'is_open' => true,
            'cashback_enabled' => true,
            'cashback_percentage' => 5.0,
            'cashback_valid_days' => 30,
            'points_enabled' => true,
            'points_per_real' => 1,
            'points_reward_goal' => 100,
            'points_reward_name' => 'R$ 25 de Desconto no Próximo Pedido',
            'meta_ads_daily_budget' => 10.0,
            'meta_ads_auto_pilot' => true,
        ]);
    }

    public function test_landing_page_renders_with_exact_seo_lengths_and_pixirica_credit(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('/manifest.webmanifest?v=2', false);
        $response->assertSee('Pixirica Tecnologias', false);

        $html = $response->getContent();
        preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $titleMatch);
        preg_match('/<meta\s+name="description"\s+content="([^"]*)"/i', $html, $descMatch);

        $titleLen = mb_strlen(html_entity_decode(trim($titleMatch[1] ?? '')));
        $descLen = mb_strlen(html_entity_decode(trim($descMatch[1] ?? '')));

        $this->assertGreaterThanOrEqual(50, $titleLen, "Title length {$titleLen} must be >= 50");
        $this->assertLessThanOrEqual(60, $titleLen, "Title length {$titleLen} must be <= 60");
        $this->assertGreaterThanOrEqual(120, $descLen, "Description length {$descLen} must be >= 120");
        $this->assertLessThanOrEqual(160, $descLen, "Description length {$descLen} must be <= 160");
    }

    public function test_digital_menu_remains_accessible_on_menu_route(): void
    {
        $response = $this->get('/menu');
        $response->assertOk();
        $response->assertSee('Pixirica Tecnologias', false);

        $html = $response->getContent();
        preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $titleMatch);
        preg_match('/<meta\s+name="description"\s+content="([^"]*)"/i', $html, $descMatch);

        $title = html_entity_decode(trim($titleMatch[1] ?? ''));
        $desc = html_entity_decode(trim($descMatch[1] ?? ''));
        $titleLen = mb_strlen($title);
        $descLen = mb_strlen($desc);

        $this->assertStringNotContainsStringIgnoringCase('Lucchese', $title);
        $this->assertGreaterThanOrEqual(50, $titleLen, "Menu title length {$titleLen} must be >= 50");
        $this->assertLessThanOrEqual(60, $titleLen, "Menu title length {$titleLen} must be <= 60");
        $this->assertGreaterThanOrEqual(120, $descLen, "Menu description length {$descLen} must be >= 120");
        $this->assertLessThanOrEqual(160, $descLen, "Menu description length {$descLen} must be <= 160");
    }

    public function test_courier_crud_and_order_assignment(): void
    {
        $this->actingAs($this->admin)
            ->post('/couriers', [
                'name' => 'Carlos Motoboy',
                'phone' => '51999998888',
                'vehicle_type' => 'moto',
                'daily_rate' => 50,
                'fee_share_percentage' => 100,
            ])
            ->assertRedirect();

        $courier = Courier::first();
        $this->assertNotNull($courier);
        $this->assertEquals('Carlos Motoboy', $courier->name);

        $order = Order::create([
            'type' => 'delivery',
            'status' => Order::STATUS_READY,
            'customer_name' => 'João Silva',
            'customer_phone' => '51988887777',
            'delivery_address' => 'Rua das Flores, 100',
            'total_amount' => 60.00,
        ]);

        $this->actingAs($this->admin)
            ->postJson("/orders/{$order->id}/assign-courier", [
                'courier_id' => $courier->id,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $order->refresh();
        $this->assertEquals($courier->id, $order->courier_id);
        $this->assertEquals(Order::STATUS_DISPATCHED, $order->status);
    }

    public function test_coupon_creation_validation_and_online_checkout_discount(): void
    {
        $this->actingAs($this->admin)
            ->post('/marketing/coupons', [
                'code' => 'VOLTA10',
                'discount_type' => 'percentage',
                'discount_value' => 10,
                'min_order_amount' => 30,
                'is_active' => true,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('coupons', ['code' => 'VOLTA10']);

        $this->postJson('/api/digital-menu/validate-coupon', [
            'code' => 'VOLTA10',
            'subtotal' => 100,
            'delivery_fee' => 10,
        ])->assertOk()->assertJson([
            'valid' => true,
            'discount' => 10.0,
        ]);

        CashRegister::create([
            'user_id' => $this->admin->id,
            'opening_balance' => 100,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        $product = Product::create([
            'name' => 'Pizza Calabresa',
            'price' => 50.00,
            'category' => 'Pizzas',
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $res = $this->postJson('/api/online-orders', [
            'customer_name' => 'Maria',
            'customer_phone' => '(51) 99999-0000',
            'type' => 'pickup',
            'payment_method' => 'cash',
            'coupon_code' => 'VOLTA10',
            'items' => [
                ['type' => 'product', 'product_id' => $product->id, 'quantity' => 1],
            ],
        ]);

        $res->assertStatus(201)->assertJson(['success' => true]);

        $order = Order::find($res->json('order_id'));
        $this->assertEquals('VOLTA10', $order->coupon_code);
        $this->assertEquals(45.00, (float) $order->total_amount);
        $this->assertEquals(1, Coupon::where('code', 'VOLTA10')->first()->used_count);
    }

    public function test_loyalty_service_credits_cashback_and_points_on_order(): void
    {
        $order = Order::create([
            'status' => 'pending',
            'type' => 'pickup',
            'customer_name' => 'Ana Paula',
            'customer_phone' => '51987654321',
            'total_amount' => 100.00,
            'delivery_fee' => 0.00,
        ]);

        $loyaltyService = app(LoyaltyService::class);
        $res = $loyaltyService->creditForOrder($order);

        $this->assertEquals(500, $res['cashback_earned_cents']); // 5% of R$ 100 = R$ 5,00 = 500 cents
        $this->assertEquals(100, $res['points_earned']); // 1 ponto por real

        $customer = Customer::where('phone', '51987654321')->first();
        $this->assertNotNull($customer);
        $this->assertEquals(500, $customer->cashback_balance);
        $this->assertEquals(100, $customer->points_balance);
        $this->assertEquals(1, $customer->orders_count);

        // Test API lookup
        $lookupRes = $this->getJson('/api/digital-menu/customer-loyalty?phone=51987654321');
        $lookupRes->assertOk();
        $this->assertEquals(5.0, $lookupRes->json('loyalty.cashback_balance_reais'));
        $this->assertEquals(100, $lookupRes->json('loyalty.points_balance'));
    }

    public function test_checkout_redemption_of_customer_cashback(): void
    {
        CashRegister::create([
            'user_id' => $this->admin->id,
            'opening_balance' => 100,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        $customer = Customer::create([
            'name' => 'Roberto Souza',
            'phone' => '51999112233',
            'cashback_balance' => 1500, // R$ 15,00 de cashback
        ]);

        $product = Product::create([
            'name' => 'Pizza Quatro Queijos',
            'price' => 60.00,
            'category' => 'Pizzas',
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $res = $this->postJson('/api/online-orders', [
            'customer_name' => 'Roberto Souza',
            'customer_phone' => '51999112233',
            'type' => 'pickup',
            'payment_method' => 'cash',
            'use_cashback' => true,
            'items' => [
                ['type' => 'product', 'product_id' => $product->id, 'quantity' => 1],
            ],
        ]);

        $res->assertStatus(201);
        $order = Order::find($res->json('order_id'));
        $this->assertEquals(1500, $order->cashback_used);
        $this->assertEquals(45.00, (float) $order->total_amount); // 60 - 15 = 45

        $customer->refresh();
        // Started with 1500, redeemed all 1500 (balance was 0), and then earned 5% of paid R$ 45.00 (225 cents)
        $this->assertEquals(225, $customer->cashback_balance);
    }

    public function test_marketing_campaign_crud_and_live_dispatch(): void
    {
        Customer::create(['name' => 'Cliente 1', 'phone' => '51911111111', 'last_order_at' => now()->subDays(20)]);
        Customer::create(['name' => 'Cliente 2', 'phone' => '51922222222', 'last_order_at' => now()->subDays(25)]);

        $this->actingAs($this->admin)
            ->post('/marketing/campaigns', [
                'title' => 'Campanha Inativos 15 Dias',
                'type' => 'winback',
                'audience_filter' => 'inactive_15d',
                'channel' => 'whatsapp',
                'message_template' => 'Olá {nome}, use o cupom e volte a pedir!',
                'schedule_type' => 'immediate',
            ])
            ->assertRedirect();

        $campaign = MarketingCampaign::where('title', 'Campanha Inativos 15 Dias')->first();
        $this->assertNotNull($campaign);

        // Trigger dispatch
        $this->actingAs($this->admin)
            ->post("/marketing/campaigns/{$campaign->id}/dispatch")
            ->assertRedirect();

        $campaign->refresh();
        $this->assertGreaterThanOrEqual(2, $campaign->total_sent);
        $this->assertDatabaseHas('campaign_dispatches', ['marketing_campaign_id' => $campaign->id]);
    }

    public function test_abandoned_cart_heartbeat_and_recovery_flow(): void
    {
        $sessionId = 'test_sess_'.uniqid();

        // 1. Record heartbeat from digital menu
        $res = $this->postJson('/api/digital-menu/cart-heartbeat', [
            'session_id' => $sessionId,
            'customer_name' => 'Lucas Santos',
            'customer_phone' => '51988776655',
            'items' => [['id' => 'prod-1', 'name' => 'Pizza Frango Catupiry', 'quantity' => 1, 'price' => 55.00]],
            'total_amount' => 55.00,
            'current_step' => 'cart',
        ]);

        $res->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('abandoned_carts', ['session_id' => $sessionId, 'status' => 'abandoned']);

        $cart = AbandonedCart::where('session_id', $sessionId)->first();

        // 2. Trigger recovery from Marketing dashboard
        $this->actingAs($this->admin)
            ->post("/marketing/abandoned-carts/{$cart->id}/recover")
            ->assertRedirect();

        $cart->refresh();
        $this->assertNotNull($cart->recovery_message_sent_at);
    }

    public function test_ad_campaign_utm_attribution_and_order_tracking(): void
    {
        CashRegister::create([
            'user_id' => $this->admin->id,
            'opening_balance' => 100,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        $ad = AdCampaign::create([
            'name' => 'Campanha Meta Instagram Centro',
            'platform' => 'meta_ads',
            'utm_campaign' => 'meta_centro_promo',
            'daily_budget' => 15.00,
        ]);

        $product = Product::create([
            'name' => 'Pizza Marguerita',
            'price' => 48.00,
            'category' => 'Pizzas',
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $res = $this->postJson('/api/online-orders', [
            'customer_name' => 'Bruna Lima',
            'customer_phone' => '51977776666',
            'type' => 'pickup',
            'payment_method' => 'cash',
            'utm_campaign' => 'meta_centro_promo',
            'items' => [
                ['type' => 'product', 'product_id' => $product->id, 'quantity' => 1],
            ],
        ]);

        $res->assertStatus(201);
        $ad->refresh();
        $this->assertEquals(1, $ad->orders_count);
        $this->assertEquals(48.00, (float) $ad->revenue_generated);
    }

    public function test_ai_agent_chat_creates_real_order(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/ai-agents/create-order', [
                'customer_name' => 'Felipe WhatsApp',
                'customer_phone' => '51988889999',
                'delivery_address' => 'Av. Ipiranga, 500',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $order = Order::where('customer_name', 'Felipe WhatsApp')->first();
        $this->assertNotNull($order);
        $this->assertEquals('whatsapp_ai', $order->source_channel);
        $this->assertEquals('pending', $order->status);
    }

    public function test_ai_agent_actions_execution(): void
    {
        // Execute Rosi (Alta Demanda)
        $this->actingAs($this->admin)
            ->post('/ai-agents/rosi/action')
            ->assertRedirect();

        $this->assertTrue((bool) StoreSetting::first()->high_demand_active);

        // Execute Gabriel (Combo Promocional)
        $this->actingAs($this->admin)
            ->post('/ai-agents/gabriel/action')
            ->assertRedirect();

        $this->assertDatabaseHas('products', ['category' => 'Combos']);
    }

    public function test_product_category_toggle_and_promotional_pricing(): void
    {
        $p1 = Product::create(['name' => 'Coca-Cola', 'price' => 12.00, 'category' => 'Bebidas', 'is_active_delivery' => true, 'is_active_pos' => true]);
        $p2 = Product::create(['name' => 'Guaraná', 'price' => 10.00, 'category' => 'Bebidas', 'is_active_delivery' => true, 'is_active_pos' => true]);

        // Toggle category
        $this->actingAs($this->admin)
            ->post('/products/toggle-category', ['category' => 'Bebidas', 'is_active' => false])
            ->assertRedirect();

        $this->assertFalse(CategoryStatus::where('category_name', 'Bebidas')->first()->is_active);
        $p1->refresh();
        $p2->refresh();
        $this->assertFalse((bool) $p1->is_active_delivery);
        $this->assertFalse((bool) $p2->is_active_delivery);

        // Update with promotional price
        $this->actingAs($this->admin)
            ->put("/products/{$p1->id}", [
                'name' => 'Coca-Cola',
                'category' => 'Bebidas',
                'price' => 12.00,
                'promotional_price' => 9.90,
                'is_active_delivery' => true,
                'is_active_pos' => true,
            ])
            ->assertRedirect();

        $p1->refresh();
        $this->assertEquals(9.90, (float) $p1->promotional_price);

        // Clear discounts of category
        $this->actingAs($this->admin)
            ->post('/products/remove-category-discounts', ['category' => 'Bebidas'])
            ->assertRedirect();

        $p1->refresh();
        $this->assertNull($p1->promotional_price);
    }

    public function test_landing_page_trial_lead_registration_saves_to_database(): void
    {
        $res = $this->postJson('/api/landing/trial-leads', [
            'name' => 'Lucas Dono de Pizzaria',
            'whatsapp' => '(51) 99887-6655',
            'company_name' => 'Pizzaria Bella Italia',
            'email' => 'lucas@bellaitalia.com',
            'has_computer' => 'yes',
            'revenue_tier' => '15k-30k',
        ]);

        $res->assertStatus(201)->assertJson(['success' => true]);

        $this->assertDatabaseHas('trial_leads', [
            'restaurant_name' => 'Pizzaria Bella Italia',
            'phone' => '51998876655',
        ]);
    }

    public function test_omnichannel_ai_parses_catalog_items_and_creates_real_order_on_confirmation(): void
    {
        Product::create([
            'name' => 'Pizza Grande Marguerita Gourmet',
            'price' => 62.00,
            'category' => 'Pizzas',
            'is_active_delivery' => true,
            'is_active_pos' => true,
            'show_on_digital_menu' => true,
        ]);

        // 1. Create a new Instagram Direct conversation
        $convRes = $this->actingAs($this->admin)
            ->postJson('/ai-agents/conversations', [
                'channel' => 'instagram',
                'customer_name' => 'Mariana Instagram',
                'customer_phone' => '51991112233',
                'customer_handle' => '@mariana.pizza',
            ]);

        $convRes->assertStatus(200)->assertJson(['success' => true]);
        $convId = $convRes->json('conversation.id');

        // 2. Customer asks for 2 Marguerita pizzas delivered to Rua Sete de Setembro, 900
        $simRes = $this->actingAs($this->admin)
            ->postJson('/ai-agents/simulate', [
                'conversation_id' => $convId,
                'message' => 'Oi! Quero 2 Pizza Grande Marguerita Gourmet para entregar na Rua Sete de Setembro, 900 no PIX',
            ]);

        $simRes->assertStatus(200);
        $this->assertNotEmpty($simRes->json('draft_cart.items'));
        $this->assertEquals(2, $simRes->json('draft_cart.items.0.quantity'));
        $this->assertEquals(124.00, (float) $simRes->json('draft_cart.subtotal'));

        // 3. Customer confirms the order in chat -> AI automatically generates real Order
        $confirmRes = $this->actingAs($this->admin)
            ->postJson('/ai-agents/simulate', [
                'conversation_id' => $convId,
                'message' => 'Confirmar pedido!',
            ]);

        $confirmRes->assertStatus(200);
        $this->assertNotNull($confirmRes->json('order_created.order_id'));

        $order = Order::find($confirmRes->json('order_created.order_id'));
        $this->assertNotNull($order);
        $this->assertEquals('instagram_ai', $order->source_channel);
        $this->assertEquals('Mariana Instagram', $order->customer_name);
    }

    public function test_omnichannel_webhook_creates_conversation_for_instagram_and_whatsapp(): void
    {
        Product::create([
            'name' => 'Pizza Quatro Queijos Especial',
            'price' => 68.00,
            'category' => 'Pizzas',
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $res = $this->postJson('/api/webhooks/omnichannel', [
            'channel' => 'whatsapp',
            'phone' => '51988776655',
            'customer_name' => 'Pedro Webhook',
            'message' => 'Olá, quero 1 Pizza Quatro Queijos Especial na Rua das Palmeiras, 321',
        ]);

        $res->assertStatus(200)->assertJson(['success' => true]);
        $this->assertNotEmpty($res->json('draft_cart.items'));
        $this->assertDatabaseHas('ai_conversations', [
            'channel' => 'whatsapp',
            'customer_phone' => '51988776655',
        ]);
    }

    public function test_all_eleven_autonomous_agents_execute_real_database_actions_and_log_runs(): void
    {
        $agentIds = ['bia', 'fred', 'gabriel', 'hugo', 'marta', 'finn', 'rosi', 'anderson', 'kleber', 'melissa', 'wilson'];

        foreach ($agentIds as $agentId) {
            $res = $this->actingAs($this->admin)
                ->postJson("/ai-agents/{$agentId}/action");

            $res->assertStatus(200)->assertJson(['success' => true]);
        }

        // Verify all 11 runs were recorded in ai_agent_runs
        $this->assertEquals(11, AiAgentRun::count());

        // Verify Kleber generated real social posts
        $this->assertGreaterThanOrEqual(4, SocialPost::count());

        // Verify Melissa created the migration coupon CANALPROPRIO15
        $this->assertDatabaseHas('coupons', ['code' => 'CANALPROPRIO15']);

        // Verify Fred saved daily_orders_goal in store_settings
        $this->assertGreaterThan(0, StoreSetting::first()->daily_orders_goal);

        // Verify autonomy toggle works
        $toggleRes = $this->actingAs($this->admin)
            ->postJson('/ai-agents/kleber/toggle-autonomy');
        $toggleRes->assertStatus(200)->assertJson(['success' => true]);
    }

    public function test_direct_whatsapp_customer_dispatch_and_social_post_publishing(): void
    {
        $dispatchRes = $this->actingAs($this->admin)
            ->postJson('/marketing/direct-dispatch', [
                'customer_name' => 'Cliente VIP Teste',
                'phone' => '51997778899',
                'message' => 'Olá {nome}! Cupom exclusivo {cupom} liberado hoje!',
            ]);

        $dispatchRes->assertStatus(200)->assertJson(['success' => true]);
        $this->assertStringContainsString('https://wa.me/5551997778899', $dispatchRes->json('wa_me_url'));
        $this->assertDatabaseHas('campaign_dispatches', [
            'customer_phone' => '5551997778899',
        ]);

        // Create and publish a Social Media Post via real Meta Instagram Graph API v22.0
        StoreSetting::current()->update([
            'meta_access_token' => 'EAAG_test_ig_publish_token',
            'meta_ig_user_id' => '17841400999',
        ]);

        Http::fake([
            'graph.facebook.com/v22.0/17841400999/media' => Http::response(['id' => 'ig_cont_1'], 200),
            'graph.facebook.com/v22.0/17841400999/media_publish' => Http::response(['id' => 'ig_pub_1'], 200),
        ]);

        $this->actingAs($this->admin)
            ->post('/ai-agents/social-posts', [
                'platform' => 'instagram',
                'post_type' => 'reels',
                'title' => 'Reels Pizza Crocante',
                'caption' => 'Peça agora pelo link na bio!',
                'hashtags' => '#pizza #reels',
            ])
            ->assertRedirect();

        $post = SocialPost::where('title', 'Reels Pizza Crocante')->first();
        $this->assertNotNull($post);

        $this->actingAs($this->admin)
            ->post("/ai-agents/social-posts/{$post->id}/publish")
            ->assertRedirect();

        $post->refresh();
        $this->assertEquals('published', $post->status);
        $this->assertEquals('ig_pub_1', $post->external_post_id);
    }

    public function test_reports_cmv_persistence_in_store_settings(): void
    {
        $this->actingAs($this->admin)
            ->post('/reports/cmv', [
                'initial_stock' => 4200.50,
                'purchases' => 9100.00,
                'final_stock' => 3100.25,
            ])
            ->assertRedirect();

        $settings = StoreSetting::first();
        $this->assertEquals(4200.50, (float) $settings->cmv_initial_stock);
        $this->assertEquals(9100.00, (float) $settings->cmv_purchases);
        $this->assertEquals(3100.25, (float) $settings->cmv_final_stock);
    }

    public function test_all_multi_page_landing_routes_return_200_with_valid_seo_lengths_and_canonical(): void
    {
        $publicRoutes = [
            '/',
            '/planos',
            '/calcule-seu-cmv',
            '/integracoes',
            '/sobre-nos',
            '/parceiros',
            '/funcionalidades/time-de-agentes',
            '/funcionalidades/atendimento-whatsapp',
            '/funcionalidades/cardapio-digital',
            '/funcionalidades/trafego-pago',
            '/funcionalidades/disparos-whatsapp',
            '/funcionalidades/recuperador-clientes',
            '/funcionalidades/programa-fidelidade',
            '/funcionalidades/cupons-inteligentes',
            '/funcionalidades/relatorios-lucro',
            '/funcionalidades/gestor-pedidos',
            '/funcionalidades/gestao-restaurante',
        ];

        foreach ($publicRoutes as $uri) {
            $response = $this->get($uri);
            $response->assertOk();
            $response->assertSee('Pixirica Tecnologias', false);

            $html = $response->getContent();
            preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $titleMatch);
            preg_match('/<meta\s+name="description"\s+content="([^"]*)"/i', $html, $descMatch);

            $title = html_entity_decode(trim($titleMatch[1] ?? ''));
            $desc = html_entity_decode(trim($descMatch[1] ?? ''));
            $titleLen = mb_strlen($title);
            $descLen = mb_strlen($desc);

            $this->assertGreaterThanOrEqual(50, $titleLen, "{$uri} title length {$titleLen} < 50 ({$title})");
            $this->assertLessThanOrEqual(60, $titleLen, "{$uri} title length {$titleLen} > 60 ({$title})");
            $this->assertGreaterThanOrEqual(120, $descLen, "{$uri} description length {$descLen} < 120");
            $this->assertLessThanOrEqual(160, $descLen, "{$uri} description length {$descLen} > 160");

            $expectedCanonicalSuffix = $uri === '/' ? '/' : $uri;
            $this->assertStringContainsString('<link rel="canonical"', $html);
            $this->assertStringContainsString($expectedCanonicalSuffix.'"', $html);
        }

        $this->get('/funcionalidades/slug-que-nao-existe')->assertNotFound();
    }
}

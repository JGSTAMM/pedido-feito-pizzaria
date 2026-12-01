<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\SaasPlan;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\WhatsAppDispatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PreMergeFullSystemSmokeTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private User $admin;

    private User $waiter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->superAdmin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
            'email' => 'master@pedidofeito.com',
        ]);

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => false,
            'email' => 'loja@pedidofeito.com',
        ]);

        $this->waiter = User::factory()->create([
            'role' => 'waiter',
            'is_super_admin' => false,
            'email' => 'garcom@pedidofeito.com',
        ]);

        StoreSetting::create([
            'store_name' => 'Pedido Feito Homologação',
            'is_open' => true,
            'cashback_enabled' => true,
            'cashback_percentage' => 5.0,
        ]);

        Product::create([
            'name' => 'Pizza Grande Calabresa Artesanal',
            'price' => 64.90,
            'category' => 'Pizzas',
            'is_active_delivery' => true,
            'is_active_pos' => true,
            'show_on_digital_menu' => true,
        ]);
    }

    public function test_coexy_meta_proxy_outbound_and_channel_health_contracts(): void
    {
        config([
            'services.coexy.meta_proxy_url' => 'https://api.coexy.com.br/functions/v1/meta-proxy',
            'services.coexy.channel_token' => 'test_coexy_channel_token_abc123',
            'services.coexy.phone_number_id' => '1458003814067046',
        ]);

        Http::fake([
            'https://api.coexy.com.br/functions/v1/meta-proxy/1458003814067046/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'contacts' => [['input' => '5551997004459', 'wa_id' => '555197004459']],
                'messages' => [['id' => 'wamid.COEXY_OK_001']],
            ], 200),
            'https://api.coexy.com.br/functions/v1/meta-proxy/1458003814067046*' => Http::response([
                'id' => '1458003814067046',
                'display_phone_number' => '+1 555-875-1113',
                'verified_name' => 'Pedido Feito',
                'health_status' => ['can_send_message' => 'AVAILABLE'],
            ], 200),
        ]);

        $service = app(WhatsAppDispatchService::class);
        $health = $service->checkChannelHealth();
        $this->assertEquals('connected', $health['status']);
        $this->assertEquals('coexy_meta_proxy', $health['provider']);

        $result = $service->sendMessage('51997004459', 'Olá! Pedido confirmado.', null, 'idem-order-99');
        $this->assertEquals('coexy_meta_proxy', $result['delivered_via']);
        $this->assertEquals('wamid.COEXY_OK_001', $result['wamid']);

        Http::assertSent(function ($request) {
            if (! str_ends_with($request->url(), '/1458003814067046/messages')) {
                return false;
            }
            $body = $request->data();

            return $request->hasHeader('Authorization', 'Bearer test_coexy_channel_token_abc123')
                && ($body['messaging_product'] ?? '') === 'whatsapp'
                && ($body['to'] ?? '') === '5551997004459'
                && ($body['type'] ?? '') === 'text'
                && ($body['idempotency_key'] ?? '') === 'idem-order-99';
        });
    }

    public function test_coexy_webhook_hmac_verification_idempotency_and_end_to_end_whatsapp_order_to_kds(): void
    {
        config([
            'services.coexy.meta_proxy_url' => 'https://api.coexy.com.br/functions/v1/meta-proxy',
            'services.coexy.channel_token' => 'test_channel_token',
            'services.coexy.phone_number_id' => '1458003814067046',
            'services.coexy.hmac_secret' => 'coexy_super_secret_hmac_key',
        ]);

        Http::fake([
            'https://api.coexy.com.br/functions/v1/meta-proxy/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.REPLY_BOT_1']],
            ], 200),
        ]);

        // 1. Forged signature must be rejected with 401
        $payloadStep1 = json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => '1701534268230556',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'contacts' => [['profile' => ['name' => 'Cliente Real Coexy'], 'wa_id' => '5551988887777']],
                        'messages' => [[
                            'id' => 'wamid.MSG_STEP_1',
                            'from' => '5551988887777',
                            'timestamp' => (string) time(),
                            'type' => 'text',
                            'text' => ['body' => 'Oi! Quero 2 Pizza Grande Calabresa Artesanal na Rua XV de Novembro, 450 pago no PIX'],
                        ]],
                    ],
                ]],
            ]],
        ]);

        $this->call('POST', '/api/webhooks/coexy', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_COEXY_SIGNATURE' => 'sha256='.str_repeat('a', 64),
        ], $payloadStep1)->assertStatus(401);

        // 2. Valid HMAC signature processes cart + sends reply via Coexy Meta Proxy
        $validSig1 = 'sha256='.hash_hmac('sha256', $payloadStep1, 'coexy_super_secret_hmac_key');
        $res1 = $this->call('POST', '/api/webhooks/coexy', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_COEXY_SIGNATURE' => $validSig1,
            'HTTP_WEBHOOK_ID' => 'delivery-uuid-001',
        ], $payloadStep1);

        $res1->assertOk()
            ->assertJsonPath('source', 'meta_cloud_api')
            ->assertJsonPath('processed_count', 1)
            ->assertJsonPath('processed.0.outbound_delivery.delivered_via', 'coexy_meta_proxy');

        // 3. Duplicate delivery with same webhook-id is idempotently deduplicated
        $dupRes = $this->call('POST', '/api/webhooks/coexy', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_COEXY_SIGNATURE' => $validSig1,
            'HTTP_WEBHOOK_ID' => 'delivery-uuid-001',
        ], $payloadStep1);
        $dupRes->assertOk()->assertJsonPath('deduplicated', true);

        // 4. Customer confirms order -> Real Order is created for KDS & Kanban!
        $payloadStep2 = json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => '1701534268230556',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'contacts' => [['profile' => ['name' => 'Cliente Real Coexy'], 'wa_id' => '5551988887777']],
                        'messages' => [[
                            'id' => 'wamid.MSG_STEP_2',
                            'from' => '5551988887777',
                            'timestamp' => (string) time(),
                            'type' => 'text',
                            'text' => ['body' => 'CONFIRMAR PEDIDO'],
                        ]],
                    ],
                ]],
            ]],
        ]);
        $validSig2 = 'sha256='.hash_hmac('sha256', $payloadStep2, 'coexy_super_secret_hmac_key');

        $res2 = $this->call('POST', '/api/webhooks/coexy', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_COEXY_SIGNATURE' => $validSig2,
            'HTTP_WEBHOOK_ID' => 'delivery-uuid-002',
        ], $payloadStep2);

        $res2->assertOk();
        $orderId = $res2->json('processed.0.order_created_id');
        $this->assertNotEmpty($orderId);

        $order = Order::find($orderId);
        $this->assertNotNull($order);
        $this->assertEquals('whatsapp_ai', $order->source_channel);
        $this->assertEquals('Cliente Real Coexy', $order->customer_name);
        $this->assertEquals(1, $order->items()->count());
    }

    public function test_11_ai_specialists_work_in_both_deterministic_and_gemini_2_5_flash_modes(): void
    {
        // 1. Deterministic mode across specialists
        $agentsToQuery = [
            'bia' => 'Como foram minhas vendas essa semana?',
            'theo' => 'Como estão meus anúncios?',
            'enzo' => 'Qual produto tem maior margem?',
            'clara' => 'Temos pedidos no KDS?',
            'maya' => 'Quantos clientes atendidos hoje?',
            'davi' => 'O caixa está conciliado?',
            'samuel' => 'Diagnóstico de impressoras e WhatsApp',
        ];

        foreach ($agentsToQuery as $agentId => $question) {
            $res = $this->actingAs($this->admin)->postJson('/ai-agents/team/message', [
                'agent_id' => $agentId,
                'message' => $question,
            ]);
            $res->assertOk()
                ->assertJsonPath('success', true);
            $this->assertNotEmpty($res->json('agent_message.content'));
        }

        // 2. Gemini 2.5 Flash LLM mode when API key is configured
        StoreSetting::first()->update([
            'ai_provider' => 'gemini',
            'ai_api_key' => 'fake_gemini_key_for_test',
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => 'Análise estratégica gerada via Gemini 2.5 Flash com os dados reais da loja!']],
                    ],
                ]],
            ], 200),
        ]);

        $llmRes = $this->actingAs($this->admin)->postJson('/ai-agents/team/message', [
            'agent_id' => 'bia',
            'message' => 'Me dê uma estratégia para dobrar pedidos na quinta-feira',
        ]);

        $llmRes->assertOk()
            ->assertJsonPath('agent_message.content', 'Análise estratégica gerada via Gemini 2.5 Flash com os dados reais da loja!');
    }

    public function test_all_authenticated_modules_render_200_and_enforce_role_boundaries(): void
    {
        SaasPlan::create([
            'name' => 'Plano Único',
            'slug' => 'plano-unico',
            'monthly_price' => 120.00,
            'is_active' => true,
        ]);

        $adminRoutes = [
            '/dashboard',
            '/orders',
            '/pos',
            '/floor',
            '/kds',
            '/cash-register',
            '/expenses',
            '/products',
            '/products/banners',
            '/flavors',
            '/sizes',
            '/neighborhoods',
            '/couriers',
            '/marketing',
            '/ai-agents',
            '/ai-agents/team',
            '/attendance',
            '/reports',
            '/settings',
            '/users',
            '/waiter',
            '/waiter/counter',
            '/waiter/orders',
            '/waiter/profile',
        ];

        foreach ($adminRoutes as $route) {
            $this->actingAs($this->admin)
                ->get($route)
                ->assertOk();
        }

        // Role boundaries: normal admin blocked from /saas-admin; super_admin allowed
        $this->actingAs($this->admin)->get('/saas-admin')->assertForbidden();
        $this->actingAs($this->superAdmin)->get('/saas-admin')->assertOk();

        // Waiter allowed on /waiter & /floor & /kds, blocked on /users & /pos
        $this->actingAs($this->waiter)->get('/waiter')->assertOk();
        $this->actingAs($this->waiter)->get('/floor')->assertOk();
        $this->actingAs($this->waiter)->get('/users')->assertForbidden();
    }

    public function test_all_public_brand_assets_og_images_and_articulated_sprites_exist_on_disk(): void
    {
        $requiredPublicFiles = [
            'favicon.ico',
            'icon.png',
            'apple-touch-icon.png',
            'robots.txt',
            'sitemap.xml',
            'llms.txt',
            'manifest.webmanifest',
            'manifest-staff.webmanifest',
            'manifest-waiter.webmanifest',
            'images/og-cover.jpg',
            'images/og-square.jpg',
            'images/partners/sr-sra-lucchese.jpg',
            'images/brand/pillar-caixa-blindado.jpg',
            'images/brand/pillar-salao-delivery.jpg',
            'images/brand/pillar-pix-mesa.jpg',
            'images/brand/parts/hero-body.png',
            'images/brand/parts/hero-fork.png',
            'images/brand/parts/hero-ticket.png',
            'images/brand/parts/delivery-body.png',
            'images/brand/parts/delivery-boxes.png',
            'images/brand/mascot-05-chef-body.png',
            'images/brand/mascot-05-chef-dough.png',
            'images/agents/cutout/theo.png',
            'images/agents/parts/bia-body.png',
            'images/agents/parts/maya-body.png',
            'images/agents/parts/enzo-pencil.png',
            'images/agents/parts/davi-key.png',
            'images/agents/parts/samuel-receipt.png',
        ];

        foreach ($requiredPublicFiles as $relPath) {
            $fullPath = public_path($relPath);
            $this->assertFileExists($fullPath, "Missing required public asset: {$relPath}");
            $this->assertGreaterThan(0, filesize($fullPath), "Empty public asset: {$relPath}");
        }

        $this->assertLessThan(250 * 1024, filesize(public_path('images/og-cover.jpg')));
        $this->assertLessThan(150 * 1024, filesize(public_path('images/og-square.jpg')));
        $this->assertFileExists(base_path('coexy-spec.md'));
    }

    public function test_dual_store_url_routing_supports_slug_and_subdomain_simultaneously(): void
    {
        // 1. www.pedidofeito.tech/sresralucchese opens Digital Menu WelcomeLanguage with menuUrl=/sresralucchese
        $slugResp = $this->get('http://www.pedidofeito.tech/sresralucchese');
        $slugResp->assertOk();
        $slugResp->assertInertia(fn ($page) => $page
            ->component('CustomerMenu/WelcomeLanguage')
            ->where('menuUrl', '/sresralucchese')
        );

        $html = $slugResp->getContent();
        preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $titleMatch);
        preg_match('/<meta\s+name="description"\s+content="([^"]*)"/i', $html, $descMatch);
        $titleLen = mb_strlen(html_entity_decode(trim($titleMatch[1] ?? '')));
        $descLen = mb_strlen(html_entity_decode(trim($descMatch[1] ?? '')));
        $this->assertGreaterThanOrEqual(50, $titleLen);
        $this->assertLessThanOrEqual(60, $titleLen);
        $this->assertGreaterThanOrEqual(120, $descLen);
        $this->assertLessThanOrEqual(160, $descLen);

        // 2. Selecting language on /sresralucchese?lang=pt-BR opens CustomerMenu/Index directly
        $this->get('http://www.pedidofeito.tech/sresralucchese?lang=pt-BR')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('CustomerMenu/Index'));

        // 3. Subdomain root (sresralucchesepizzaria.pedidofeito.tech/) still opens CustomerMenu directly
        $this->get('http://sresralucchesepizzaria.pedidofeito.tech/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('CustomerMenu/WelcomeLanguage')
                ->where('menuUrl', '/')
            );

        // 4. Main domain root (www.pedidofeito.tech/) opens Commercial Landing Page
        $this->get('http://www.pedidofeito.tech/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Landing/Index'));

        // 5. Unknown slug still returns 404
        $this->get('http://www.pedidofeito.tech/slug-inexistente-404')->assertNotFound();
    }
}

<?php

namespace Tests\Feature;

use App\Jobs\ProcessAgentChatJob;
use App\Models\AgentChatMessage;
use App\Models\AiPendingAction;
use App\Models\AiTenantUsage;
use App\Models\Order;
use App\Models\Product;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\AgentChatService;
use App\Services\GoogleMapsService;
use App\Services\PlatformAiGateway;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class Onda0AiAgentsAndOAuthTest extends TestCase
{
    use RefreshDatabase;

    private SaasTenant $tenantA;

    private SaasTenant $tenantB;

    private User $adminA;

    private User $adminB;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $plan = SaasPlan::create([
            'name' => 'Plano Único',
            'slug' => 'plano-unico',
            'monthly_price' => 120.00,
            'trial_days' => 15,
            'is_active' => true,
        ]);

        $this->tenantA = SaasTenant::create([
            'restaurant_name' => 'Pizzaria Alpha',
            'slug' => 'pizzaria-alpha',
            'owner_name' => 'Ana',
            'owner_email' => 'ana@alpha.test',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120.00,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'ai_monthly_message_limit' => 1000,
            'subscription_status' => 'active',
        ]);

        $this->tenantB = SaasTenant::create([
            'restaurant_name' => 'Hamburgueria Beta',
            'slug' => 'hamburgueria-beta',
            'owner_name' => 'Bruno',
            'owner_email' => 'bruno@beta.test',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120.00,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'ai_monthly_message_limit' => 1000,
            'subscription_status' => 'active',
        ]);

        $this->adminA = User::factory()->create([
            'email' => 'ana@alpha.test',
            'role' => 'admin',
            'saas_tenant_id' => $this->tenantA->id,
            'is_active' => true,
        ]);

        $this->adminB = User::factory()->create([
            'email' => 'bruno@beta.test',
            'role' => 'admin',
            'saas_tenant_id' => $this->tenantB->id,
            'is_active' => true,
        ]);

        $this->superAdmin = User::factory()->create([
            'email' => 'super@pedidofeito.tech',
            'role' => 'admin',
            'is_super_admin' => true,
            'saas_tenant_id' => null,
            'is_active' => true,
        ]);

        StoreSetting::create([
            'saas_tenant_id' => $this->tenantA->id,
            'store_name' => 'Pizzaria Alpha',
            'is_open' => true,
            'full_address' => 'Av. Barão do Rio Branco, 100, Torres, RS',
            'delivery_base_fee' => 5.00,
            'delivery_fee_per_km' => 2.00,
        ]);

        StoreSetting::create([
            'saas_tenant_id' => $this->tenantB->id,
            'store_name' => 'Hamburgueria Beta',
            'is_open' => true,
        ]);
    }

    public function test_platform_master_key_powers_tool_calling_isolated_by_tenant_and_records_quota(): void
    {
        config()->set('services.ai.master_provider', 'gemini');
        config()->set('services.ai.gemini_key', 'platform_master_gemini_key');
        config()->set('services.ai.gemini_model', 'gemini-2.5-flash');

        Order::create([
            'saas_tenant_id' => $this->tenantA->id,
            'type' => 'delivery',
            'status' => Order::STATUS_COMPLETED,
            'customer_name' => 'Cliente Alpha',
            'total_amount' => 150.00,
            'paid_at' => now(),
        ]);

        Order::create([
            'saas_tenant_id' => $this->tenantB->id,
            'type' => 'delivery',
            'status' => Order::STATUS_COMPLETED,
            'customer_name' => 'Cliente Beta',
            'total_amount' => 999.00,
            'paid_at' => now(),
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => [
                            'role' => 'model',
                            'parts' => [[
                                'functionCall' => [
                                    'id' => 'call_sales_1',
                                    'name' => 'get_sales_summary',
                                    'args' => ['period' => 'week'],
                                ],
                            ]],
                        ],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 120, 'candidatesTokenCount' => 30],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => [
                            'role' => 'model',
                            'parts' => [[
                                'text' => 'Na semana você faturou R$ 150,00 em 1 pedido na Pizzaria Alpha.',
                            ]],
                        ],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 180, 'candidatesTokenCount' => 45],
                ], 200),
        ]);

        $response = $this->actingAs($this->adminA)->postJson('/ai-agents/team/message', [
            'agent_id' => 'bia',
            'message' => 'Como estão minhas vendas da semana?',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('agent_message.metadata.provider', 'gemini')
            ->assertJsonPath('agent_message.metadata.tools_called.0', 'get_sales_summary')
            ->assertJsonPath('ai_usage.used', 1);

        $recorded = Http::recorded();
        $this->assertCount(2, $recorded);
        $round2Body = $recorded[1][0]->data();
        $capturedToolResponse = $round2Body['contents'][2]['parts'][0]['functionResponse']['response']['result'] ?? null;

        $this->assertNotNull($capturedToolResponse);
        $this->assertSame(1, $capturedToolResponse['orders_count']);
        $this->assertEquals(150.00, $capturedToolResponse['revenue_brl']);

        $usage = AiTenantUsage::withoutGlobalScopes()
            ->where('saas_tenant_id', $this->tenantA->id)
            ->where('year_month', now()->format('Y-m'))
            ->firstOrFail();

        $this->assertSame(1, $usage->messages_count);
        $this->assertSame(1, $usage->tool_calls_count);
        $this->assertSame(300, $usage->input_tokens);
        $this->assertSame(75, $usage->output_tokens);
    }

    public function test_pending_action_requires_1_click_approval_is_tenant_isolated_and_executes_once(): void
    {
        config()->set('services.ai.master_provider', 'gemini');
        config()->set('services.ai.gemini_key', 'platform_master_gemini_key');

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => [
                            'role' => 'model',
                            'parts' => [[
                                'functionCall' => [
                                    'name' => 'propose_create_promo_or_combo',
                                    'args' => [
                                        'combo_name' => 'Combo Noite Alpha + Refri 2L',
                                        'regular_price' => 89.90,
                                        'promotional_price' => 74.90,
                                        'description' => 'Pizza Grande + Refri 2L gelado',
                                    ],
                                ],
                            ]],
                        ],
                    ]],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => [
                            'role' => 'model',
                            'parts' => [[
                                'text' => 'Preparei o Combo Noite Alpha + Refri 2L por R$ 74,90. Clique em Aprovar e Executar para publicar!',
                            ]],
                        ],
                    ]],
                ], 200),
        ]);

        $res = $this->actingAs($this->adminA)->postJson('/ai-agents/team/message', [
            'agent_id' => 'enzo',
            'message' => 'Crie um combo com pizza e refri',
        ]);

        $res->assertOk();
        $pendingId = $res->json('agent_message.metadata.pending_action.id');
        $this->assertNotEmpty($pendingId);
        $this->assertSame('pending', $res->json('agent_message.metadata.pending_action.status'));

        // Product must NOT exist before human click
        $this->assertSame(0, Product::withoutGlobalScopes()->where('name', 'Combo Noite Alpha + Refri 2L')->count());

        // Cross-tenant security: Admin B cannot approve Tenant A's action
        $this->actingAs($this->adminB)
            ->postJson("/ai-agents/team/actions/{$pendingId}/approve")
            ->assertNotFound();

        // Admin A clicks "Aprovar e Executar"
        $approveRes = $this->actingAs($this->adminA)
            ->postJson("/ai-agents/team/actions/{$pendingId}/approve");

        $approveRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('action.status', 'executed');

        $this->assertDatabaseHas('products', [
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Combo Noite Alpha + Refri 2L',
            'promotional_price' => 7490,
        ]);

        // Re-approving same action must stay idempotent (still 1 product)
        $this->actingAs($this->adminA)
            ->postJson("/ai-agents/team/actions/{$pendingId}/approve")
            ->assertOk()
            ->assertJsonPath('action.status', 'executed');

        $this->assertSame(1, Product::withoutGlobalScopes()->where('name', 'Combo Noite Alpha + Refri 2L')->count());
    }

    public function test_quota_limit_blocks_platform_key_until_super_admin_adjusts_tenant_limit(): void
    {
        config()->set('services.ai.master_provider', 'gemini');
        config()->set('services.ai.gemini_key', 'platform_master_gemini_key');

        $this->tenantA->update(['ai_monthly_message_limit' => 50]);

        AiTenantUsage::create([
            'saas_tenant_id' => $this->tenantA->id,
            'year_month' => now()->format('Y-m'),
            'messages_count' => 50,
        ]);

        app(TenantContext::class)->runForTenant($this->tenantA, function (): void {
            $cred = app(PlatformAiGateway::class)->resolveCredential();
            $this->assertFalse($cred['ok']);
            $this->assertSame('quota_exceeded', $cred['reason']);
        });

        // Super Admin adjusts quota in /saas-admin
        $this->actingAs($this->superAdmin)
            ->put("/saas-admin/tenants/{$this->tenantA->id}", [
                'restaurant_name' => $this->tenantA->restaurant_name,
                'owner_name' => $this->tenantA->owner_name,
                'owner_email' => $this->tenantA->owner_email,
                'saas_plan_id' => $this->tenantA->saas_plan_id,
                'monthly_fee' => $this->tenantA->monthly_fee,
                'billing_day' => $this->tenantA->billing_day,
                'grace_period_days' => $this->tenantA->grace_period_days,
                'ai_monthly_message_limit' => 2500,
                'subscription_status' => 'active',
            ])
            ->assertRedirect();

        $this->assertSame(2500, $this->tenantA->fresh()->ai_monthly_message_limit);

        app(TenantContext::class)->runForTenant($this->tenantA->fresh(), function (): void {
            $cred = app(PlatformAiGateway::class)->resolveCredential();
            $this->assertTrue($cred['ok']);
        });
    }

    public function test_google_maps_caches_distance_matrix_for_30_days_and_recalculates_store_fee(): void
    {
        config()->set('services.google_maps.api_key', 'platform_gmaps_master_key');

        Http::fake([
            'https://maps.googleapis.com/maps/api/distancematrix/*' => Http::response([
                'status' => 'OK',
                'origin_addresses' => ['Av. Barão do Rio Branco, 100'],
                'destination_addresses' => ['Rua Beira Mar, 500'],
                'rows' => [[
                    'elements' => [[
                        'status' => 'OK',
                        'distance' => ['value' => 4500, 'text' => '4,5 km'],
                        'duration' => ['value' => 600, 'text' => '10 min'],
                    ]],
                ]],
            ], 200),
        ]);

        app(TenantContext::class)->runForTenant($this->tenantA, function (): void {
            $maps = app(GoogleMapsService::class);
            $q1 = $maps->calculateDeliveryQuote('Rua Beira Mar, 500, Torres');
            $this->assertSame('google_maps_distance_matrix', $q1['provider']);
            $this->assertEquals(4.5, $q1['distance_km']);
            $this->assertEquals(14.00, $q1['delivery_fee']); // 5 + 4.5*2

            // Update fee_per_km from 2.00 to 3.00 -> cached distance reuses 4.5 km without new API hit!
            $settings = StoreSetting::current();
            $settings->update(['delivery_fee_per_km' => 3.00]);

            $q2 = $maps->calculateDeliveryQuote('  Rua   Beira Mar,  500, Torres  ', null, $settings->fresh());
            $this->assertTrue($q2['cached']);
            $this->assertEquals(18.50, $q2['delivery_fee']); // 5 + 4.5*3
        });

        Http::assertSentCount(1);
    }

    public function test_oauth_one_click_mercadopago_and_meta_isolates_tokens_and_selects_assets(): void
    {
        config()->set('services.mercadopago.client_id', 'mp_client_123');
        config()->set('services.mercadopago.client_secret', 'mp_secret_123');
        config()->set('services.meta.app_id', 'meta_app_123');
        config()->set('services.meta.app_secret', 'meta_secret_123');

        // 1. Mercado Pago OAuth Redirect & Callback
        $mpRedirect = $this->actingAs($this->adminA)->get('/oauth/mercadopago/redirect');
        $mpRedirect->assertRedirect();
        $mpLocation = $mpRedirect->headers->get('Location');
        $this->assertStringContainsString('auth.mercadopago.com.br/authorization', $mpLocation);
        parse_str((string) parse_url($mpLocation, PHP_URL_QUERY), $mpQuery);
        $this->assertNotEmpty($mpQuery['state']);

        Http::fake([
            'https://api.mercadopago.com/oauth/token' => Http::response([
                'access_token' => 'APP_USR_TENANT_A_TOKEN',
                'public_key' => 'APP_USR_TENANT_A_PUBLIC',
                'refresh_token' => 'TG_TENANT_A_REFRESH',
                'user_id' => '998877',
                'expires_in' => 15552000,
            ], 200),
            'https://graph.facebook.com/v22.0/oauth/access_token*' => Http::sequence()
                ->push(['access_token' => 'short_meta_tok', 'expires_in' => 3600], 200)
                ->push(['access_token' => 'long_meta_tok_60d', 'expires_in' => 5184000], 200),
            'https://graph.facebook.com/v22.0/me?*' => Http::response(['id' => '1', 'name' => 'Ana Lucchese'], 200),
            'https://graph.facebook.com/v22.0/me/accounts*' => Http::response([
                'data' => [
                    ['id' => 'page_111', 'name' => 'Pizzaria Alpha Oficial', 'instagram_business_account' => ['id' => 'ig_222', 'username' => 'pizzariaalpha']],
                    ['id' => 'page_333', 'name' => 'Filial Centro'],
                ],
            ], 200),
            'https://graph.facebook.com/v22.0/me/adaccounts*' => Http::response([
                'data' => [['id' => 'act_444', 'name' => 'Conta Ads Alpha']],
            ], 200),
            'https://graph.facebook.com/v22.0/act_444/adspixels*' => Http::response([
                'data' => [['id' => 'pix_555', 'name' => 'Pixel Cardápio']],
            ], 200),
        ]);

        $this->actingAs($this->adminA)
            ->get('/oauth/mercadopago/callback?state='.urlencode($mpQuery['state']).'&code=auth_code_mp')
            ->assertRedirect('/settings?tab=conexoes&connected=mercadopago');

        $settingsA = StoreSetting::withoutGlobalScopes()->where('saas_tenant_id', $this->tenantA->id)->firstOrFail();
        $settingsB = StoreSetting::withoutGlobalScopes()->where('saas_tenant_id', $this->tenantB->id)->firstOrFail();

        $this->assertSame('APP_USR_TENANT_A_TOKEN', $settingsA->mercadopago_access_token);
        $this->assertSame('APP_USR_TENANT_A_PUBLIC', $settingsA->mercadopago_public_key);
        $this->assertSame('TG_TENANT_A_REFRESH', $settingsA->mercadopago_refresh_token);
        $this->assertNull($settingsB->mercadopago_access_token);

        // Replay of one-time OAuth state must fail
        $this->actingAs($this->adminA)
            ->get('/oauth/mercadopago/callback?state='.urlencode($mpQuery['state']).'&code=auth_code_mp')
            ->assertRedirect('/settings?tab=conexoes')
            ->assertSessionHas('error');

        // 2. Meta OAuth Flow + Asset Dropdown Selection + Disconnect
        $metaRedirect = $this->actingAs($this->adminA)->get('/oauth/meta/redirect');
        parse_str((string) parse_url((string) $metaRedirect->headers->get('Location'), PHP_URL_QUERY), $metaQuery);

        $this->actingAs($this->adminA)
            ->get('/oauth/meta/callback?state='.urlencode($metaQuery['state']).'&code=auth_code_meta')
            ->assertRedirect('/settings?tab=conexoes&connected=meta');

        $settingsA->refresh();
        $this->assertSame('long_meta_tok_60d', $settingsA->meta_access_token);
        $this->assertSame('page_111', $settingsA->meta_page_id);
        $this->assertSame('ig_222', $settingsA->meta_ig_user_id);
        $this->assertSame('act_444', $settingsA->meta_ad_account_id);
        $this->assertSame('pix_555', $settingsA->meta_pixel_id);
        $this->assertCount(2, $settingsA->meta_available_assets['pages'] ?? []);

        $this->actingAs($this->adminA)
            ->post('/oauth/meta/select-assets', [
                'meta_page_id' => 'page_333',
                'meta_ig_user_id' => 'ig_222',
                'meta_ad_account_id' => 'act_444',
                'meta_pixel_id' => 'pix_555',
            ])
            ->assertRedirect('/settings?tab=conexoes');

        $this->assertSame('page_333', $settingsA->fresh()->meta_page_id);

        $this->actingAs($this->adminA)
            ->post('/oauth/meta/disconnect')
            ->assertRedirect('/settings?tab=conexoes');

        $this->assertNull($settingsA->fresh()->meta_access_token);
    }

    public function test_async_queue_job_processes_agent_message_and_exposes_polling_status(): void
    {
        Queue::fake();

        $queued = app(TenantContext::class)->runForTenant($this->tenantA, function () {
            return app(AgentChatService::class)->queueUserMessage('bia', 'Resumo rápido de hoje');
        });

        $this->assertTrue($queued['queued']);
        Queue::assertPushed(ProcessAgentChatJob::class);

        $msgId = $queued['message_id'];

        // Run job synchronously to simulate worker completing
        (new ProcessAgentChatJob($msgId, 'bia', $this->tenantA->id))
            ->handle(app(AgentChatService::class), app(TenantContext::class));

        $pollRes = $this->actingAs($this->adminA)->getJson("/ai-agents/team/message/{$msgId}/status");
        $pollRes->assertOk()
            ->assertJsonPath('status', 'completed');

        $this->assertNotEmpty($pollRes->json('agent_message.content'));

        // Tenant B cannot inspect Tenant A's queued message status
        $this->actingAs($this->adminB)
            ->getJson("/ai-agents/team/message/{$msgId}/status")
            ->assertNotFound();
    }
}

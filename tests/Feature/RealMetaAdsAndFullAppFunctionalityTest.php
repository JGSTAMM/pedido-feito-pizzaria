<?php

namespace Tests\Feature;

use App\Models\AbandonedCart;
use App\Models\AdCampaign;
use App\Models\Courier;
use App\Models\Order;
use App\Models\Product;
use App\Models\SocialPost;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\MetaAdsService;
use App\Services\MetaConversionsService;
use App\Services\MetaSocialPublishService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RealMetaAdsAndFullAppFunctionalityTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
            'is_super_admin' => true,
        ]);
    }

    public function test_meta_ads_service_publishes_toggles_and_syncs_insights_via_graph_api(): void
    {
        $settings = StoreSetting::current();
        $settings->update([
            'store_name' => 'Pizzaria Teste Meta',
            'meta_access_token' => 'EAAG_TEST_META_TOKEN',
            'meta_ad_account_id' => '987654321',
            'meta_page_id' => '1122334455',
            'store_latitude' => -29.3350,
            'store_longitude' => -49.7269,
            'meta_ads_radius_km' => 6,
        ]);

        Http::fake([
            'https://graph.facebook.com/v22.0/act_987654321/campaigns' => Http::response(['id' => '1202000111'], 200),
            'https://graph.facebook.com/v22.0/act_987654321/adsets' => Http::response(['id' => '1202000222'], 200),
            'https://graph.facebook.com/v22.0/act_987654321/adcreatives' => Http::response(['id' => '1202000333'], 200),
            'https://graph.facebook.com/v22.0/act_987654321/ads' => Http::response(['id' => '1202000444'], 200),
            'https://graph.facebook.com/v22.0/1202000444*' => Http::response(['effective_status' => 'ACTIVE'], 200),
            'https://graph.facebook.com/v22.0/1202000111/insights*' => Http::response([
                'data' => [[
                    'impressions' => '2450',
                    'reach' => '1980',
                    'clicks' => '87',
                    'spend' => '42.50',
                    'cpc' => '0.49',
                    'ctr' => '3.55',
                ]],
            ], 200),
            'https://graph.facebook.com/v22.0/1202000111' => Http::response(['success' => true], 200),
        ]);

        $campaign = AdCampaign::create([
            'name' => 'Calabresa Raio 6km',
            'platform' => 'meta_ads',
            'utm_source' => 'meta_ads',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'calabresa_6km',
            'daily_budget' => 25.00,
            'status' => 'active',
        ]);

        $service = app(MetaAdsService::class);
        $published = $service->publishOrSyncCampaign($campaign, $settings);

        $this->assertSame('1202000111', $published->meta_campaign_id);
        $this->assertSame('1202000222', $published->meta_adset_id);
        $this->assertSame('1202000333', $published->meta_creative_id);
        $this->assertSame('1202000444', $published->meta_ad_id);
        $this->assertSame('ACTIVE', $published->effective_status);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/adsets')
                && ($request->data()['daily_budget'] ?? null) === 2500
                && ($request->data()['targeting']['geo_locations']['custom_locations'][0]['radius'] ?? null) === 6;
        });

        $synced = $service->syncInsights($published, $settings);
        $this->assertSame(2450, $synced->impressions_count);
        $this->assertSame(87, $synced->clicks_count);
        $this->assertEquals(42.50, $synced->spend_amount);

        $paused = $service->updateRemoteStatus($synced, 'paused', $settings);
        $this->assertSame('paused', $paused->status);
        $this->assertSame('PAUSED', $paused->effective_status);
    }

    public function test_meta_ads_falls_back_cleanly_to_local_only_when_unconfigured(): void
    {
        $campaign = AdCampaign::create([
            'name' => 'Campanha Local Sem Token',
            'platform' => 'meta_ads',
            'utm_campaign' => 'local_utm_1',
            'daily_budget' => 15.00,
            'status' => 'active',
        ]);

        $result = app(MetaAdsService::class)->publishOrSyncCampaign($campaign);

        $this->assertNull($result->meta_campaign_id);
        $this->assertSame('LOCAL_ONLY', $result->effective_status);
    }

    public function test_meta_conversions_api_sends_hashed_purchase_event(): void
    {
        $settings = StoreSetting::current();
        $settings->update([
            'meta_pixel_id' => '5566778899',
            'meta_capi_token' => 'EAAG_CAPI_TEST',
        ]);

        Http::fake([
            'https://graph.facebook.com/v22.0/5566778899/events' => Http::response([
                'events_received' => 1,
                'fbtrace_id' => 'TRACE_OK',
            ], 200),
        ]);

        $order = Order::create([
            'status' => Order::STATUS_PENDING,
            'type' => 'delivery',
            'customer_name' => 'Maria Souza',
            'customer_phone' => '51997004459',
            'total_amount' => 89.90,
            'utm_campaign' => 'calabresa_6km',
        ]);

        $res = app(MetaConversionsService::class)->sendOrderPurchaseEvent($order, $settings, 'evt_123');

        $this->assertTrue($res['sent']);
        $this->assertSame(1, $res['events_received']);

        Http::assertSent(function ($request) {
            $data = $request->data()['data'][0] ?? [];

            return ($data['event_name'] ?? null) === 'Purchase'
                && ($data['event_id'] ?? null) === 'evt_123'
                && ($data['user_data']['ph'][0] ?? null) === hash('sha256', '5551997004459');
        });
    }

    public function test_meta_social_publish_service_posts_to_facebook_page(): void
    {
        $settings = StoreSetting::current();
        $settings->update([
            'meta_access_token' => 'EAAG_USER_TOKEN',
            'meta_ad_account_id' => 'act_123',
            'meta_page_id' => '99887766',
        ]);

        Http::fake([
            'https://graph.facebook.com/v22.0/99887766?fields=access_token' => Http::response(['access_token' => 'PAGE_TOKEN'], 200),
            'https://graph.facebook.com/v22.0/99887766/feed' => Http::response(['id' => '99887766_112233'], 200),
        ]);

        $post = SocialPost::create([
            'platform' => 'facebook',
            'post_type' => 'feed',
            'title' => 'Pizza Quentinha',
            'caption' => 'Peça agora no cardápio digital!',
            'hashtags' => '#pizza',
            'cta_url' => 'https://pedidofeito.tech/menu',
            'status' => 'scheduled',
        ]);

        $res = app(MetaSocialPublishService::class)->publishPost($post, $settings);

        $this->assertTrue($res['published_externally']);
        $this->assertSame('99887766_112233', $post->fresh()->external_post_id);
        $this->assertSame('published', $post->fresh()->status);
    }

    public function test_scheduled_automations_command_recovers_abandoned_carts_automatically(): void
    {
        StoreSetting::current()->update([
            'whatsapp_auto_recovery_enabled' => true,
            'whatsapp_recovery_delay_minutes' => 5,
        ]);

        $cart = AbandonedCart::create([
            'session_id' => 'sess_auto_1',
            'customer_name' => 'Lucas Teste',
            'customer_phone' => '51998887766',
            'items_json' => [['name' => 'Calabresa', 'quantity' => 1, 'price' => 75]],
            'total_amount' => 75.00,
            'status' => 'abandoned',
            'last_heartbeat_at' => now()->subMinutes(12),
        ]);

        $this->artisan('pf:run-automations')
            ->assertExitCode(0);

        $this->assertNotNull($cart->fresh()->recovery_message_sent_at);
    }

    public function test_marketplace_webhook_verifies_hmac_and_creates_real_order(): void
    {
        StoreSetting::current()->update([
            'ifood_webhook_secret' => 'secret_ifood_123',
        ]);

        $payload = [
            'provider' => 'ifood',
            'external_order_id' => 'IFOOD-998877',
            'customer_name' => 'Ana iFood',
            'customer_phone' => '51991112233',
            'delivery_address' => 'Av. Beira Mar, 100',
            'items' => [
                ['name' => 'Pizza Portuguesa', 'quantity' => 1, 'unit_price' => 79.90],
            ],
        ];
        $raw = json_encode($payload);
        $sig = 'sha256='.hash_hmac('sha256', $raw, 'secret_ifood_123');

        $this->postJson('/api/webhooks/marketplace', $payload, ['X-iFood-Signature' => 'invalid'])
            ->assertStatus(401);

        $this->call('POST', '/api/webhooks/marketplace', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_IFOOD_SIGNATURE' => $sig,
        ], $raw)->assertStatus(201)->assertJsonPath('success', true);

        $this->assertDatabaseHas('orders', [
            'customer_name' => 'Ana iFood',
            'source_channel' => 'ifood',
        ]);
    }

    public function test_referral_route_and_trial_lead_attribution(): void
    {
        $response = $this->get('/r/PF-ADMI-15');
        $response->assertRedirect('/?ref=PF-ADMI-15&trial=1');
        $response->assertCookie('pf_referral_code', 'PF-ADMI-15');

        $this->postJson('/landing/trial', [
            'name' => 'Indicado Teste',
            'whatsapp' => '51995554433',
            'company_name' => 'Burger Indicado',
            'email' => 'indicado@teste.com',
            'has_computer' => 'yes',
            'referral_code' => 'PF-ADMI-15',
        ])->assertStatus(201);

        $this->assertDatabaseHas('trial_leads', [
            'restaurant_name' => 'Burger Indicado',
            'referral_code' => 'PF-ADMI-15',
        ]);
    }

    public function test_attendance_config_saves_and_team_chat_executes_real_actions(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)->postJson('/ai-agents/whatsapp-config', [
            'enabled' => true,
            'agent_name' => 'Maya Pro',
            'greeting' => 'Bem-vindo!',
            'auto_recovery_enabled' => true,
            'recovery_delay_minutes' => 12,
            'order_updates_enabled' => true,
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseHas('store_settings', [
            'whatsapp_ai_agent_name' => 'Maya Pro',
            'whatsapp_recovery_delay_minutes' => 12,
        ]);

        Product::create([
            'name' => 'Pizza Quatro Queijos',
            'category' => 'Pizzas',
            'price' => 78.00,
            'is_active_delivery' => true,
            'is_active_pos' => true,
        ]);

        // Theo creates an AdCampaign directly from team chat
        $this->actingAs($admin)->postJson('/ai-agents/team/message', [
            'agent_id' => 'theo',
            'message' => 'Crie um anúncio de R$ 20 para Pizza Quatro Queijos',
        ])->assertOk();

        $this->assertDatabaseHas('ad_campaigns', [
            'daily_budget' => 20.00,
            'effective_status' => 'LOCAL_ONLY',
        ]);

        // Enzo creates a promotional combo directly from team chat
        $this->actingAs($admin)->postJson('/ai-agents/team/message', [
            'agent_id' => 'enzo',
            'message' => 'Crie um combo promocional com refrigerante',
        ])->assertOk();

        $this->assertDatabaseHas('products', [
            'category' => 'Combos',
        ]);

        // Courier assign triggers OrderNotificationService cleanly without errors
        $courier = Courier::create([
            'name' => 'Motoboy Carlos',
            'phone' => '51994443322',
            'is_active' => true,
        ]);
        $order = Order::create([
            'status' => Order::STATUS_READY,
            'type' => 'delivery',
            'customer_name' => 'Cliente Entrega',
            'customer_phone' => '51993332211',
            'delivery_address' => 'Rua Central, 100',
            'total_amount' => 78.00,
        ]);

        $this->actingAs($admin)->postJson("/orders/{$order->id}/assign-courier", [
            'courier_id' => $courier->id,
        ])->assertOk()->assertJsonPath('success', true);
    }
}

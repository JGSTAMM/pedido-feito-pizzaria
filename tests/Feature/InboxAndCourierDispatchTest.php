<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\Courier;
use App\Models\Neighborhood;
use App\Models\Order;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InboxAndCourierDispatchTest extends TestCase
{
    use RefreshDatabase;

    private SaasTenant $tenant;

    private User $admin;

    private string $bridgeSecret = 'test-bridge-secret-inbox-999';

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
            'restaurant_name' => 'Pizzaria Inbox Teste',
            'slug' => 'pizzariainboxteste',
            'owner_name' => 'Admin Inbox',
            'owner_email' => 'admin@pizzariainboxteste.com',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        app(TenantContext::class)->set($this->tenant);

        StoreSetting::create([
            'store_name' => 'Pizzaria Inbox Teste',
            'is_open' => true,
            'whatsapp_ai_enabled' => true,
            'whatsapp_ai_agent_name' => 'Maya',
            'whatsapp_order_updates_enabled' => true,
        ]);

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'saas_tenant_id' => $this->tenant->id,
        ]);
    }

    private function postSignedBridgeWebhook(array $payload)
    {
        $rawBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $sig = hash_hmac('sha256', $rawBody, $this->bridgeSecret);

        return $this->call(
            'POST',
            '/api/webhooks/omnichannel/'.$this->tenant->slug,
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_BRIDGE_SIGNATURE' => $sig,
            ],
            $rawBody
        );
    }

    public function test_operator_manual_reply_auto_pauses_bot_and_dispatches_whatsapp(): void
    {
        Http::fake([
            'http://127.0.0.1:3010/*' => Http::response(['ok' => true, 'sent' => true], 200),
        ]);

        $conversation = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Desiree',
            'customer_phone' => '5551998086001',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/ai-agents/conversations/{$conversation->id}/operator-message", [
                'message' => 'Oi Desiree! Já ajustei seu pedido aqui no balcão.',
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('auto_paused', true)
            ->assertJsonPath('sent', true)
            ->assertJsonPath('conversation.ai_enabled', false)
            ->assertJsonPath('conversation.status', 'human_takeover')
            ->assertJsonPath('whatsapp_delivery.status', 'delivered');

        $conversation->refresh();
        $this->assertFalse((bool) $conversation->ai_enabled);
        $this->assertSame('human_takeover', $conversation->status);
        $this->assertNull($conversation->human_takeover_until);

        Http::assertSent(function ($request) {
            $body = implode("\n", (array) ($request['messages'] ?? []));

            return str_contains($request->url(), '127.0.0.1:3010')
                && str_contains($body, 'Já ajustei seu pedido aqui no balcão');
        });
    }

    public function test_global_bot_pause_silences_ai_on_existing_conversations_and_can_resume(): void
    {
        Http::fake([
            'http://127.0.0.1:3010/*' => Http::response(['ok' => true, 'sent' => true], 200),
        ]);

        $conversation = AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => 'Carlos Cliente',
            'customer_phone' => '5551998086002',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        // Pause bot globally
        $this->actingAs($this->admin)
            ->postJson('/ai-agents/toggle-global-ai', ['enabled' => false])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('enabled', false);

        $this->assertFalse((bool) StoreSetting::current()->whatsapp_ai_enabled);

        // Inbound message for existing ai_enabled conversation must be recorded WITHOUT auto-reply
        $webhookRes = $this->postSignedBridgeWebhook([
            'source' => 'whatsapp_bridge',
            'event' => 'inbound_message',
            'phone' => '5551998086002',
            'customer_name' => 'Carlos Cliente',
            'message_id' => 'msg-global-pause-1',
            'message' => 'Oi, quero pedir uma pizza grande',
        ]);

        $webhookRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('reply', null);

        $this->assertDatabaseHas('ai_messages', [
            'ai_conversation_id' => $conversation->id,
            'sender' => 'client',
            'content' => 'Oi, quero pedir uma pizza grande',
        ]);
        Http::assertNothingSent();

        // Resume bot globally
        $this->actingAs($this->admin)
            ->postJson('/ai-agents/toggle-global-ai', ['enabled' => true])
            ->assertOk()
            ->assertJsonPath('enabled', true);

        $this->assertTrue((bool) StoreSetting::current()->whatsapp_ai_enabled);
    }

    public function test_inbound_whatsapp_from_registered_active_courier_is_ignored_by_maya_ai(): void
    {
        Http::fake([
            'http://127.0.0.1:3010/*' => Http::response(['ok' => true, 'sent' => true], 200),
        ]);

        Courier::create([
            'name' => 'João Motoboy',
            'phone' => '(51) 99988-7766',
            'vehicle_type' => 'moto',
            'is_active' => true,
        ]);

        // Exact normalized match with country code 55
        $res1 = $this->postSignedBridgeWebhook([
            'source' => 'whatsapp_bridge',
            'event' => 'inbound_message',
            'phone' => '5551999887766',
            'customer_name' => 'João',
            'message_id' => 'msg-courier-1',
            'message' => 'Cheguei na porta da loja!',
        ]);

        $res1->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('ignored', 'registered_courier');

        // Without 9th digit variation (WhatsApp JID normalization)
        $res2 = $this->postSignedBridgeWebhook([
            'source' => 'whatsapp_bridge',
            'event' => 'inbound_message',
            'phone' => '555199887766',
            'customer_name' => 'João',
            'message_id' => 'msg-courier-2',
            'message' => 'Já estou saindo com a tele',
        ]);

        $res2->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('ignored', 'registered_courier');

        $this->assertSame(0, AiConversation::count());
        Http::assertNothingSent();
    }

    public function test_assign_courier_sends_pode_vir_buscar_with_address_neighborhood_payment_and_gps(): void
    {
        Http::fake([
            'http://127.0.0.1:3010/*' => Http::response(['ok' => true, 'sent' => true], 200),
        ]);

        $neighborhood = Neighborhood::create([
            'name' => 'Getúlio Vargas',
            'delivery_fee' => 12.00,
            'is_active' => true,
        ]);

        $courier = Courier::create([
            'name' => 'Marcos Entregador',
            'phone' => '51991234567',
            'vehicle_type' => 'moto',
            'is_active' => true,
        ]);

        $order = Order::create([
            'short_code' => 'TL901',
            'type' => 'delivery',
            'status' => 'ready',
            'customer_name' => 'Desiree',
            'customer_phone' => '51998086009',
            'delivery_address' => 'Av. Cristóvão Colombo, 1420',
            'delivery_complement' => 'Apto 202',
            'neighborhood_id' => $neighborhood->id,
            'delivery_fee' => 12.00,
            'total_amount' => 157.00,
            'notes' => 'Cartão na entrega (levar maquininha)',
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/orders/{$order->id}/assign-courier", [
                'courier_id' => $courier->id,
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('courier_notified', true);

        $order->refresh();
        $this->assertSame('dispatched', $order->status);
        $this->assertSame($courier->id, $order->courier_id);

        Http::assertSent(function ($request) {
            $phone = preg_replace('/\D+/', '', (string) ($request['phone'] ?? ''));
            $text = implode("\n", (array) ($request['messages'] ?? []));

            return str_ends_with($phone, '51991234567')
                && str_contains($text, 'PODE VIR BUSCAR!')
                && str_contains($text, '#TL901')
                && str_contains($text, 'Av. Cristóvão Colombo, 1420')
                && str_contains($text, 'Apto 202')
                && str_contains($text, 'Getúlio Vargas')
                && str_contains($text, 'LEVAR MAQUININHA')
                && str_contains($text, 'https://www.google.com/maps/search/');
        });
    }

    public function test_manual_call_courier_endpoint_dispatches_preset_and_optional_order_details(): void
    {
        Http::fake([
            'http://127.0.0.1:3010/*' => Http::response(['ok' => true, 'sent' => true], 200),
        ]);

        $neighborhood = Neighborhood::create([
            'name' => 'Centro',
            'delivery_fee' => 8.00,
            'is_active' => true,
        ]);

        $courier = Courier::create([
            'name' => 'Lucas Motoboy',
            'phone' => '51992223344',
            'vehicle_type' => 'moto',
            'is_active' => true,
        ]);

        $order = Order::create([
            'short_code' => 'TL902',
            'type' => 'delivery',
            'status' => 'ready',
            'customer_name' => 'Ana Paula',
            'customer_phone' => '51998887777',
            'delivery_address' => 'Rua Sete de Setembro, 500',
            'neighborhood_id' => $neighborhood->id,
            'delivery_fee' => 8.00,
            'total_amount' => 98.00,
            'paid_at' => now(),
            'online_payment_status' => Order::ONLINE_PAYMENT_APPROVED,
            'payment_method_online' => 'pix',
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/couriers/{$courier->id}/call", [
                'message' => '🛵 Tem tele saindo, pode vir buscar!',
                'order_id' => $order->id,
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('sent', true)
            ->assertJsonPath('courier.name', 'Lucas Motoboy');

        $this->assertStringContainsString('https://wa.me/5551992223344?text=', (string) $response->json('whatsapp_fallback_url'));

        Http::assertSent(function ($request) {
            $text = implode("\n", (array) ($request['messages'] ?? []));

            return str_contains($text, 'Tem tele saindo, pode vir buscar!')
                && str_contains($text, '#TL902')
                && str_contains($text, 'Rua Sete de Setembro, 500')
                && str_contains($text, 'Centro')
                && str_contains($text, 'PAGO ONLINE')
                && str_contains($text, 'https://www.google.com/maps/search/');
        });
    }
}

<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\CashRegister;
use App\Models\PizzaFlavor;
use App\Models\PizzaSize;
use App\Models\Product;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\OmnichannelAiService;
use App\Services\PlatformAiGateway;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class MayaPizzaObservationNotesTest extends TestCase
{
    use RefreshDatabase;

    private function bootFixture(): array
    {
        $plan = SaasPlan::firstOrCreate(
            ['slug' => 'pro-maya-obs'],
            ['name' => 'Pro Maya Obs', 'monthly_price' => 199.90, 'is_active' => true]
        );

        $tenant = SaasTenant::create([
            'saas_plan_id' => $plan->id,
            'restaurant_name' => 'Sr & Sra Lucchese Pizzaria',
            'slug' => 'sresralucchese-obs',
            'owner_name' => 'Dono',
            'owner_email' => 'mayaobs@example.com',
            'owner_phone' => '51999990099',
            'subscription_status' => 'active',
            'monthly_fee' => 199.90,
            'is_internal_hq' => false,
        ]);

        app(TenantContext::class)->set($tenant);

        $user = User::factory()->create(['role' => 'admin', 'saas_tenant_id' => $tenant->id]);
        CashRegister::create([
            'saas_tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => 'open',
            'opening_balance' => 100.00,
            'opened_at' => now(),
        ]);

        StoreSetting::create([
            'saas_tenant_id' => $tenant->id,
            'store_name' => 'Sr & Sra Lucchese Pizzaria',
            'is_open' => true,
            'whatsapp_ai_enabled' => true,
            'whatsapp_ai_agent_name' => 'Maya',
            'opening_hours' => [
                'sunday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'monday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'tuesday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'wednesday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'thursday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'friday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'saturday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
            ],
        ]);

        PizzaSize::create([
            'saas_tenant_id' => $tenant->id,
            'name' => 'Grande',
            'slices' => 12,
            'max_flavors' => 3,
            'is_special_broto_rule' => false,
        ]);

        PizzaSize::create([
            'saas_tenant_id' => $tenant->id,
            'name' => 'Broto',
            'slices' => 6,
            'max_flavors' => 1,
            'is_special_broto_rule' => true,
        ]);

        PizzaFlavor::create([
            'saas_tenant_id' => $tenant->id,
            'name' => 'Filé',
            'base_price' => 95.00,
            'is_active_delivery' => true,
            'is_active_pos' => true,
            'show_on_digital_menu' => true,
        ]);

        PizzaFlavor::create([
            'saas_tenant_id' => $tenant->id,
            'name' => 'Frango com Catupiry',
            'base_price' => 80.00,
            'is_active_delivery' => true,
            'is_active_pos' => true,
            'show_on_digital_menu' => true,
        ]);

        PizzaFlavor::create([
            'saas_tenant_id' => $tenant->id,
            'name' => 'Calabresa',
            'base_price' => 75.00,
            'is_active_delivery' => true,
            'is_active_pos' => true,
            'show_on_digital_menu' => true,
        ]);

        Product::create([
            'saas_tenant_id' => $tenant->id,
            'name' => 'Borda de Catupiry',
            'category' => 'Extras',
            'price' => 20.00,
            'is_active_delivery' => true,
            'is_active_pos' => true,
            'show_on_digital_menu' => true,
        ]);

        // Force deterministic fallback path so tests never depend on external LLM network calls
        $mockGateway = Mockery::mock(PlatformAiGateway::class);
        $mockGateway->shouldReceive('isConfigured')->andReturn(false);
        $this->app->instance(PlatformAiGateway::class, $mockGateway);

        return [$tenant];
    }

    public function test_maya_captures_custom_additions_like_file_com_palha_into_pizza_notes_for_kitchen(): void
    {
        [$tenant] = $this->bootFixture();

        /** @var OmnichannelAiService $service */
        $service = app(OmnichannelAiService::class);

        $conv = AiConversation::create([
            'saas_tenant_id' => $tenant->id,
            'channel' => 'whatsapp',
            'customer_phone' => '5551999998888',
            'customer_name' => 'Junara',
            'status' => 'open',
            'ai_enabled' => true,
        ]);

        $res1 = $service->processIncomingMessage($conv, 'Tele pizza filé com palha');
        $replyText = (string) ($res1['bot_message']->content ?? $res1['reply'] ?? '');
        $this->assertStringContainsString('Filé', $replyText);
        $this->assertStringContainsString('com palha', mb_strtolower($replyText));

        $conv->refresh();
        $this->assertSame(['Filé'], $conv->draft_cart['pending_pizza']['flavor_names'] ?? null);
        $this->assertSame('com palha', $conv->draft_cart['pending_pizza']['notes'] ?? null);

        // Customer picks size -> built pizza preserves the observation for kitchen!
        $service->processIncomingMessage($conv, 'Grande');
        $conv->refresh();
        $this->assertCount(1, $conv->draft_cart['items'] ?? []);
        $this->assertSame('com palha', $conv->draft_cart['items'][0]['notes'] ?? null);
    }

    public function test_maya_does_not_put_flavor_name_borders_or_payment_methods_into_notes(): void
    {
        [$tenant] = $this->bootFixture();

        /** @var OmnichannelAiService $service */
        $service = app(OmnichannelAiService::class);

        $conv = AiConversation::create([
            'saas_tenant_id' => $tenant->id,
            'channel' => 'whatsapp',
            'customer_phone' => '5551999997777',
            'customer_name' => 'Carlos',
            'status' => 'open',
            'ai_enabled' => true,
        ]);

        $service->processIncomingMessage($conv, 'Quero uma pizza grande frango com catupiry');
        $conv->refresh();
        $this->assertCount(1, $conv->draft_cart['items'] ?? []);
        $this->assertNull($conv->draft_cart['items'][0]['notes'] ?? null);

        // Payment message with "com pix" must NOT pollute pizza notes
        $service->processIncomingMessage($conv, 'Vou pagar com pix');
        $conv->refresh();
        $this->assertNull($conv->draft_cart['items'][0]['notes'] ?? null);
    }
}

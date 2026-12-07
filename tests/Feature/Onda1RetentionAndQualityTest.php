<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\CampaignDispatch;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderReview;
use App\Models\Product;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\OmnichannelAiService;
use App\Services\OrderReviewService;
use App\Services\SmartDispatchRulesService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Onda1RetentionAndQualityTest extends TestCase
{
    use RefreshDatabase;

    private SaasTenant $tenantA;

    private SaasTenant $tenantB;

    private User $adminA;

    private User $adminB;

    private StoreSetting $settingsA;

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
            'subscription_status' => 'active',
        ]);

        $this->tenantB = SaasTenant::create([
            'restaurant_name' => 'Burger Beta',
            'slug' => 'burger-beta',
            'owner_name' => 'Bruno',
            'owner_email' => 'bruno@beta.test',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120.00,
            'billing_day' => 10,
            'grace_period_days' => 5,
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

        $this->settingsA = StoreSetting::create([
            'saas_tenant_id' => $this->tenantA->id,
            'store_name' => 'Pizzaria Alpha',
            'is_open' => true,
            'opening_hours' => [],
            'google_maps_place_url' => 'https://g.page/r/alpha-review',
        ]);

        StoreSetting::create([
            'saas_tenant_id' => $this->tenantB->id,
            'store_name' => 'Burger Beta',
            'is_open' => true,
        ]);
    }

    public function test_order_review_respects_open_store_frequency_positive_google_redirect_and_negative_escalation(): void
    {
        $this->settingsA->update([
            'is_open' => false,
            'review_enabled' => true,
            'review_delay_minutes' => 30,
            'review_skip_when_closed' => true,
            'review_ai_reply_policy' => 'positive_only',
            'review_frequency' => 'balanced',
        ]);

        $cust5 = Customer::create([
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Maria Cinco',
            'phone' => '5551999991111',
            'orders_count' => 3,
        ]);

        $order5 = Order::create([
            'saas_tenant_id' => $this->tenantA->id,
            'type' => 'delivery',
            'status' => Order::STATUS_DELIVERED,
            'customer_name' => 'Maria Cinco',
            'customer_phone' => '5551999991111',
            'total_amount' => 89.90,
        ]);
        Order::withoutGlobalScopes()->whereKey($order5->id)->update(['updated_at' => now()->subMinutes(50)]);

        // Closed store must skip sending reviews
        app(TenantContext::class)->runForTenant($this->tenantA, function (): void {
            $sentWhileClosed = app(OrderReviewService::class)->sendDueOrderReviews($this->settingsA->fresh());
            $this->assertSame(0, $sentWhileClosed);
        });

        // Open store sends 1 review request
        $this->settingsA->update(['is_open' => true]);
        app(TenantContext::class)->runForTenant($this->tenantA, function (): void {
            $sentOpen = app(OrderReviewService::class)->sendDueOrderReviews($this->settingsA->fresh());
            $this->assertSame(1, $sentOpen);
        });

        $this->assertDatabaseHas('order_reviews', [
            'saas_tenant_id' => $this->tenantA->id,
            'order_id' => $order5->id,
            'rating' => null,
        ]);

        // Positive reply (5) includes Google review link
        $conv5 = AiConversation::create([
            'saas_tenant_id' => $this->tenantA->id,
            'channel' => 'whatsapp',
            'customer_id' => $cust5->id,
            'customer_name' => 'Maria Cinco',
            'customer_phone' => '5551999991111',
            'status' => 'bot_attending',
            'ai_enabled' => true,
        ]);

        $res5 = app(TenantContext::class)->runForTenant($this->tenantA, function () use ($conv5) {
            return app(OmnichannelAiService::class)->processIncomingMessage($conv5, '5 Pizza maravilhosa!');
        });

        $this->assertNotEmpty($res5['outbound_messages']);
        $this->assertStringContainsString('https://g.page/r/alpha-review', $res5['outbound_messages'][0]);
        $review5 = OrderReview::withoutGlobalScopes()->where('order_id', $order5->id)->firstOrFail();
        $this->assertSame(5, $review5->rating);
        $this->assertSame('Pizza maravilhosa!', $review5->comment);
        $this->assertTrue($review5->ai_replied);
        $this->assertFalse($review5->needs_human_attention);

        // Negative reply (2) under 'positive_only' pauses AI & marks needs_human_attention = true
        $negReview = OrderReview::create([
            'saas_tenant_id' => $this->tenantA->id,
            'customer_name' => 'Pedro Triste',
            'customer_phone' => '5551999992222',
            'source' => 'whatsapp',
            'sent_at' => now()->subMinutes(10),
        ]);

        $conv2 = AiConversation::create([
            'saas_tenant_id' => $this->tenantA->id,
            'channel' => 'whatsapp',
            'customer_name' => 'Pedro Triste',
            'customer_phone' => '5551999992222',
            'status' => 'bot_attending',
            'ai_enabled' => true,
        ]);

        $res2 = app(TenantContext::class)->runForTenant($this->tenantA, function () use ($conv2) {
            return app(OmnichannelAiService::class)->processIncomingMessage($conv2, '2 chegou fria');
        });

        $this->assertSame([], $res2['outbound_messages']);
        $this->assertFalse($conv2->fresh()->ai_enabled);
        $this->assertSame('human_takeover', $conv2->fresh()->status);
        $this->assertTrue($negReview->fresh()->needs_human_attention);

        // Cross-tenant security check on resolve endpoint
        $this->actingAs($this->adminB)->postJson("/reports/quality/{$negReview->id}/resolve")->assertNotFound();
        $this->actingAs($this->adminA)->postJson("/reports/quality/{$negReview->id}/resolve")->assertOk();
        $this->assertFalse($negReview->fresh()->needs_human_attention);
    }

    public function test_review_stories_generator_creates_1080x1920_png(): void
    {
        Storage::fake('public');

        OrderReview::create([
            'saas_tenant_id' => $this->tenantA->id,
            'customer_name' => 'Lucas VIP',
            'customer_phone' => '5551999993333',
            'rating' => 5,
            'comment' => 'Melhor pizza da cidade, chegou quentinha!',
            'sent_at' => now()->subHour(),
            'answered_at' => now(),
        ]);

        $res = $this->actingAs($this->adminA)->postJson('/reports/quality/story');
        $res->assertOk()->assertJsonPath('success', true);

        $path = $res->json('path');
        Storage::disk('public')->assertExists($path);

        $binary = Storage::disk('public')->get($path);
        $gdImg = @imagecreatefromstring($binary);
        $this->assertNotFalse($gdImg);
        $this->assertSame(1080, imagesx($gdImg));
        $this->assertSame(1920, imagesy($gdImg));
        imagedestroy($gdImg);
    }

    public function test_csv_template_preview_commit_with_anti_spam_opt_in_and_whatsapp_unlock(): void
    {
        $templateRes = $this->actingAs($this->adminA)->get('/reports/customers/csv-template');
        $templateRes->assertOk();
        $this->assertStringContainsString('nome;telefone;cashback;pontos;numero_de_pedidos', $templateRes->streamedContent());

        $csvInput = "nome;telefone;cashback;pontos;numero_de_pedidos\n"
            ."Ana Paula;51999887766;18.50;90;4\n"
            ."Contato Ruim;123;0;0;1\n";

        $previewRes = $this->actingAs($this->adminA)->postJson('/reports/customers/csv-preview', [
            'csv_text' => $csvInput,
        ]);

        $previewRes->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('valid_count', 1)
            ->assertJsonPath('error_count', 1);

        $rows = $previewRes->json('rows');

        $commitRes = $this->actingAs($this->adminA)->postJson('/reports/customers/csv-import', [
            'rows' => $rows,
        ]);

        $commitRes->assertOk()
            ->assertJsonPath('imported', 1)
            ->assertJsonPath('skipped', 1);

        $importedCustomer = Customer::withoutGlobalScopes()
            ->where('saas_tenant_id', $this->tenantA->id)
            ->where('phone', '5551999887766')
            ->firstOrFail();

        $this->assertSame(1850, $importedCustomer->cashback_balance);
        $this->assertSame(90, $importedCustomer->points_balance);
        $this->assertTrue($importedCustomer->imported_from_csv);
        $this->assertFalse($importedCustomer->allow_marketing_dispatch); // Anti-spam!

        // When imported customer sends a WhatsApp message, marketing opt-in unlocks automatically
        $conv = AiConversation::create([
            'saas_tenant_id' => $this->tenantA->id,
            'channel' => 'whatsapp',
            'customer_id' => $importedCustomer->id,
            'customer_name' => 'Ana Paula',
            'customer_phone' => '5551999887766',
            'status' => 'bot_attending',
            'ai_enabled' => true,
        ]);

        app(TenantContext::class)->runForTenant($this->tenantA, function () use ($conv): void {
            app(OmnichannelAiService::class)->processIncomingMessage($conv, 'Oi, tem cardápio?');
        });

        $this->assertTrue($importedCustomer->fresh()->allow_marketing_dispatch);

        $exportRes = $this->actingAs($this->adminA)->get('/reports/customers/csv-export');
        $exportRes->assertOk();
        $this->assertStringContainsString('Ana Paula;5551999887766;18.50;90;4', $exportRes->streamedContent());
    }

    public function test_smart_broadcasts_respect_allow_promotion_opt_in_and_weekly_limit(): void
    {
        Product::create([
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Pizza Liberada Divulgação',
            'category' => 'Pizzas',
            'price' => 70.00,
            'is_active_delivery' => true,
            'allow_promotion' => true,
        ]);

        Product::create([
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Produto Secreto Proibido',
            'category' => 'Bebidas',
            'price' => 10.00,
            'is_active_delivery' => true,
            'allow_promotion' => false,
        ]);

        // CSV customer without WhatsApp opt-in must NOT receive marketing dispatch
        Customer::create([
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'CSV Sem Optin',
            'phone' => '5551981110001',
            'orders_count' => 0,
            'allow_marketing_dispatch' => false,
        ]);

        Customer::create([
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Optin Um',
            'phone' => '5551981110002',
            'orders_count' => 0,
            'allow_marketing_dispatch' => true,
        ]);

        Customer::create([
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Optin Dois',
            'phone' => '5551981110003',
            'orders_count' => 0,
            'allow_marketing_dispatch' => true,
        ]);

        $this->actingAs($this->adminA)->post('/marketing/smart-rules', [
            'rules' => [
                [
                    'key' => 'new_customers',
                    'enabled' => true,
                    'strategy' => 3,
                    'coupon_code' => 'BEMVINDO10',
                    'weekly_limit' => 1,
                    'min_order_amount' => 40,
                ],
            ],
            'run_now' => true,
        ])->assertRedirect();

        $dispatches = CampaignDispatch::withoutGlobalScopes()
            ->where('saas_tenant_id', $this->tenantA->id)
            ->get();

        // Weekly limit = 1 respected AND CSV non-opted-in customer skipped
        $this->assertCount(1, $dispatches);
        $this->assertSame('5551981110002', $dispatches[0]->customer_phone);
        $this->assertStringContainsString('Pizza Liberada Divulgação', $dispatches[0]->message);
        $this->assertStringNotContainsString('Produto Secreto Proibido', $dispatches[0]->message);
    }

    public function test_stalled_chat_recovery_and_customer_allow_ai_reply_toggle(): void
    {
        $coupon = Coupon::create([
            'saas_tenant_id' => $this->tenantA->id,
            'code' => 'VOLTACHAT15',
            'discount_type' => 'percentage',
            'discount_value' => 15,
            'is_active' => true,
        ]);

        $this->actingAs($this->adminA)->postJson('/attendance/automations', [
            'chat_recovery_enabled' => true,
            'chat_recovery_delay_minutes' => 30,
            'chat_recovery_coupon_id' => $coupon->id,
            'chat_recovery_weekly_limit' => 20,
            'chat_recovery_skip_when_closed' => true,
        ])->assertOk();

        $custBlockedAi = Customer::create([
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Sem IA',
            'phone' => '5551977770001',
            'allow_ai_reply' => true,
        ]);

        // Toggle allow_ai_reply OFF via Attendance API
        $this->actingAs($this->adminA)
            ->postJson("/attendance/customers/{$custBlockedAi->id}/flags", ['allow_ai_reply' => false])
            ->assertOk();

        $this->assertFalse($custBlockedAi->fresh()->allow_ai_reply);

        AiConversation::create([
            'saas_tenant_id' => $this->tenantA->id,
            'channel' => 'whatsapp',
            'customer_id' => $custBlockedAi->id,
            'customer_name' => 'Sem IA',
            'customer_phone' => '5551977770001',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now()->subMinutes(45),
        ]);

        $stalledConv = AiConversation::create([
            'saas_tenant_id' => $this->tenantA->id,
            'channel' => 'whatsapp',
            'customer_name' => 'João Sumido',
            'customer_phone' => '5551977770002',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now()->subMinutes(40),
        ]);

        app(TenantContext::class)->runForTenant($this->tenantA, function (): void {
            $count = app(SmartDispatchRulesService::class)->runChatRecoveryForCurrentTenant($this->settingsA->fresh());
            $this->assertSame(1, $count);
        });

        $this->assertNotNull($stalledConv->fresh()->recovery_sent_at);
        $this->assertSame('VOLTACHAT15', $stalledConv->fresh()->recovery_coupon_code);
    }

    public function test_send_test_review_survey_creates_pending_review_and_returns_status(): void
    {
        $res = $this->actingAs($this->adminA)->postJson('/reports/quality/test-send', [
            'phone' => '51999112233',
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('review.customer_phone', '5551999112233')
            ->assertJsonPath('review.customer_name', 'Teste Manual');

        $this->assertDatabaseHas('order_reviews', [
            'saas_tenant_id' => $this->tenantA->id,
            'customer_phone' => '5551999112233',
            'source' => 'whatsapp',
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\AdCampaign;
use App\Models\AiConversation;
use App\Models\MarketingCampaign;
use App\Models\Order;
use App\Models\Product;
use App\Models\SaasInvoice;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\SocialPost;
use App\Models\StoreSetting;
use App\Models\TrialLead;
use App\Models\User;
use App\Services\AgentChatService;
use App\Services\AutonomousAgentsService;
use App\Services\LeadProspectorService;
use App\Services\SaasHqWorkspaceService;
use App\Services\WhatsAppDispatchService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SaasHqWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private function seedClientRestaurant(): array
    {
        $plan = SaasPlan::create([
            'name' => 'Plano Único',
            'slug' => 'plano-unico',
            'description' => 'Plano completo por faturamento',
            'monthly_price' => 120.00,
            'trial_days' => 15,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $lucchese = SaasTenant::create([
            'restaurant_name' => 'Sr. & Sra. Lucchese Pizzaria',
            'slug' => 'sresralucchese',
            'is_internal_hq' => false,
            'city' => 'Torres',
            'state' => 'RS',
            'owner_name' => 'Lucchese',
            'owner_email' => 'lucchese@pedidofeito.tech',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 300.00,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        app(TenantContext::class)->runForTenant($lucchese, function () use ($lucchese): void {
            StoreSetting::create([
                'saas_tenant_id' => $lucchese->id,
                'store_name' => 'Sr. & Sra. Lucchese Pizzaria',
                'meta_access_token' => 'client_secret_meta_token_123',
                'google_maps_api_key' => 'client_gmaps_key_123',
                'whatsapp_gateway_token' => 'client_coexy_123',
            ]);

            Product::create([
                'name' => 'Pizza Quatro Queijos Especial',
                'price' => 79.90,
                'category' => 'Pizzas',
                'is_active_delivery' => true,
                'is_active_pos' => true,
                'show_on_digital_menu' => true,
            ]);
        });

        $superAdmin = User::factory()->create([
            'name' => 'Admin Master Pedido Feito',
            'email' => 'admin@pedidofeito.tech',
            'password' => Hash::make('master123'),
            'role' => 'admin',
            'is_active' => true,
            'is_super_admin' => true,
            'saas_tenant_id' => null,
        ]);

        return [$superAdmin, $lucchese, $plan];
    }

    public function test_super_admin_logs_into_isolated_saas_hq_dashboard_and_can_impersonate_and_return(): void
    {
        [$superAdmin, $lucchese] = $this->seedClientRestaurant();

        // 1. Login as Super Admin redirects to /dashboard (never /pos)
        $this->post('/login', [
            'login_mode' => 'email',
            'email' => 'admin@pedidofeito.tech',
            'password' => 'master123',
        ])->assertRedirect('/dashboard');

        // 1b. Clicking /login while already authenticated as Super Admin redirects to /dashboard
        $this->actingAs($superAdmin)
            ->get('/login')
            ->assertRedirect('/dashboard');

        // Seed an HQ ad campaign with spend_amount so DashboardController::renderHqDashboard() sums real column
        $hq = app(SaasHqWorkspaceService::class)->ensureWorkspace($superAdmin);
        AdCampaign::create([
            'saas_tenant_id' => $hq->id,
            'name' => 'Campanha SaaS Brasil',
            'platform' => 'meta_ads',
            'utm_source' => 'meta',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'saas-brasil-test',
            'daily_budget' => 50,
            'clicks_count' => 42,
            'spend_amount' => 185.50,
            'status' => 'active',
        ]);

        // 2. Dashboard loads HqIndex inside Pedido Feito HQ without leaking Lucchese credentials
        $this->actingAs($superAdmin)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard/HqIndex')
                ->where('isSaasHqMode', true)
                ->where('activeTenant.slug', 'pedido-feito-hq')
                ->where('activeTenant.is_internal_hq', true)
                ->where('storeSetting.store_name', 'Pedido Feito HQ')
                ->where('hqStats.mrr', 300)
                ->where('hqStats.ad_campaigns_count', 1)
                ->where('hqStats.ad_clicks', 42)
                ->where('hqStats.ad_spend', 185.5)
                ->where('integrationsStatus.whatsapp_coexy', false)
                ->where('integrationsStatus.meta_ads', false)
                ->where('integrationsStatus.google_places', false)
            );

        $hqSettings = StoreSetting::withoutGlobalScopes()->where('saas_tenant_id', $hq->id)->firstOrFail();
        $this->assertNull($hqSettings->meta_access_token);
        $this->assertNull($hqSettings->google_maps_api_key);
        $this->assertNull($hqSettings->whatsapp_gateway_token);

        // 3. Super Admin can switch to Demo / Support Mode on Sr. & Sra. Lucchese in 1 click
        $this->actingAs($superAdmin)
            ->post("/saas-admin/tenants/{$lucchese->id}/impersonate")
            ->assertRedirect('/dashboard');

        $this->actingAs($superAdmin)
            ->withSession(['impersonated_tenant_id' => $lucchese->id])
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard/Index')
                ->where('isSaasHqMode', false)
                ->where('impersonatingTenant.slug', 'sresralucchese')
                ->where('storeSetting.store_name', 'Sr. & Sra. Lucchese Pizzaria')
            );

        // 4. Stopping impersonation with redirect_to=/dashboard returns directly to Pedido Feito HQ
        $this->actingAs($superAdmin)
            ->withSession(['impersonated_tenant_id' => $lucchese->id])
            ->post('/saas-admin/stop-impersonation', ['redirect_to' => '/dashboard'])
            ->assertRedirect('/dashboard')
            ->assertSessionMissing('impersonated_tenant_id');
    }

    public function test_internal_hq_is_excluded_from_saas_billing_mrr_sitemap_and_public_food_menus(): void
    {
        [$superAdmin, $lucchese] = $this->seedClientRestaurant();
        $hq = app(SaasHqWorkspaceService::class)->ensureWorkspace($superAdmin);

        // Excluded from /saas-admin tenants table & invoice batch & protected from suspend/delete
        $this->actingAs($superAdmin)
            ->get('/saas-admin')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('tenants', 1)
                ->where('tenants.0.slug', 'sresralucchese')
                ->where('kpis.active_tenants', 1)
                ->where('kpis.mrr', 300)
            );

        $this->actingAs($superAdmin)->post('/saas-admin/invoices/batch', [
            'reference_month' => '2026-12',
            'pricing_mode' => 'fixed_fee',
        ])->assertRedirect();

        $this->assertSame(1, SaasInvoice::where('saas_tenant_id', $lucchese->id)->count());
        $this->assertSame(0, SaasInvoice::where('saas_tenant_id', $hq->id)->count());

        $this->actingAs($superAdmin)->patch("/saas-admin/tenants/{$hq->id}/toggle-suspension")->assertRedirect();
        $this->assertSame('active', $hq->fresh()->subscription_status);

        $this->actingAs($superAdmin)->delete("/saas-admin/tenants/{$hq->id}")->assertRedirect();
        $this->assertNotNull($hq->fresh());

        // Excluded from /sitemap.xml and visiting /{hq-slug} redirects to landing /
        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('/sresralucchese', $sitemap);
        $this->assertStringNotContainsString('/pedido-feito-hq', $sitemap);

        $this->get('/pedido-feito-hq')->assertRedirect('/');
        $this->get('/sresralucchese?lang=pt-BR')->assertOk();
    }

    public function test_maya_ia_omnichannel_operates_in_b2b_saas_mode_and_converts_conversation_to_trial(): void
    {
        [$superAdmin] = $this->seedClientRestaurant();
        app(SaasHqWorkspaceService::class)->ensureWorkspace($superAdmin);

        // Create TikTok conversation in HQ & simulate prospect inquiry
        $convRes = $this->actingAs($superAdmin)
            ->postJson('/ai-agents/conversations', [
                'channel' => 'tiktok',
                'customer_name' => 'Carlos Pizzaiolo',
                'customer_phone' => '51998887766',
                'customer_handle' => '@pizzariafornosul',
            ])
            ->assertOk()
            ->json();

        $convId = $convRes['conversation']['id'];

        $simRes = $this->actingAs($superAdmin)
            ->postJson('/ai-agents/simulate', [
                'conversation_id' => $convId,
                'channel' => 'tiktok',
                'message' => 'Tenho uma pizzaria em Torres com 40 pedidos e pago muito iFood. Quanto custa?',
            ])
            ->assertOk()
            ->json();

        $this->assertNull($simRes['order_created']);
        $this->assertSame(0, Order::withoutGlobalScopes()->count());
        $this->assertStringContainsString('/planos', $simRes['reply']);
        $this->assertSame('Pizzaria', $simRes['conversation']['draft_cart']['lead_profile']['segment']);

        // Synchronized TrialLead created with source=tiktok
        $lead = TrialLead::where('ai_conversation_id', $convId)->firstOrFail();
        $this->assertSame('tiktok', $lead->source);

        // Convert conversation to live 15-day Trial tenant
        $trialRes = $this->actingAs($superAdmin)
            ->postJson("/ai-agents/conversations/{$convId}/convert-trial", [
                'name' => 'Carlos Pizzaiolo',
                'restaurant_name' => 'Pizzaria Forno Sul',
                'email' => 'carlos@fornosul.com.br',
                'whatsapp' => '51998887766',
                'revenue_tier' => 'R$ 15 - 30 mil',
            ])
            ->assertOk()
            ->json();

        $this->assertTrue($trialRes['success']);
        $this->assertSame('pizzaria-forno-sul', $trialRes['tenant']['slug']);
        $this->assertDatabaseHas('saas_tenants', [
            'slug' => 'pizzaria-forno-sul',
            'subscription_status' => 'trial',
            'is_internal_hq' => false,
        ]);
    }

    public function test_eleven_ai_agents_and_team_chat_run_b2b_saas_operations_in_hq(): void
    {
        [$superAdmin] = $this->seedClientRestaurant();
        $hq = app(SaasHqWorkspaceService::class)->ensureWorkspace($superAdmin);

        app(TenantContext::class)->runForTenant($hq, function () use ($superAdmin): void {
            $agentsService = app(AutonomousAgentsService::class);
            $agents = $agentsService->getSyncedAgents();
            $this->assertCount(11, $agents);
            $this->assertStringContainsString('MRR:', $agents[1]['status']);

            // Run Lucas IA (kleber) -> creates 4 SaaS SocialPosts (IG, TikTok, FB, GMB) + SaaS banners
            $run = $agentsService->executeAgent('kleber', 'manual');
            $this->assertStringContainsString('Pedido Feito 2.0', $run->result_summary);
            $this->assertSame(4, SocialPost::count());
            $tiktokPost = SocialPost::where('platform', 'tiktok')->firstOrFail();
            $this->assertStringContainsString('/images/banners/saas_', (string) $tiktokPost->image_url);
            $this->assertStringContainsString('/planos', (string) $tiktokPost->cta_url);

            // Team chat responds with real MRR and SaaS KPIs
            $chatService = app(AgentChatService::class);
            $roster = $chatService->getAgentsRoster();
            $this->assertSame('Diretora de Growth SaaS', $roster[0]['role']);
            $reply = $chatService->handleUserMessage('bia', 'Qual o nosso MRR ativo?');
            $this->assertStringContainsString('300,00', $reply['agent_message']['content']);
        });
    }

    public function test_google_places_lead_prospector_whatsapp_lead_dispatch_and_hq_cron(): void
    {
        [$superAdmin] = $this->seedClientRestaurant();
        $hq = app(SaasHqWorkspaceService::class)->ensureWorkspace($superAdmin);

        // 1. Without Google Maps API key, returns honest requires_credentials=true
        $this->actingAs($superAdmin)
            ->postJson('/marketing/prospector/search', [
                'segment' => 'Pizzaria',
                'city' => 'Torres, RS',
            ])
            ->assertStatus(422)
            ->assertJsonPath('requires_credentials', true);

        // 2. With HQ Google Maps key + fake Places API New response, finds & deduplicates prospects
        StoreSetting::withoutGlobalScopes()
            ->where('saas_tenant_id', $hq->id)
            ->update(['google_maps_api_key' => 'AIza_HQ_Places_Test']);

        Http::fake([
            LeadProspectorService::TEXT_SEARCH_URL => Http::response([
                'places' => [
                    [
                        'id' => 'place_torres_1',
                        'displayName' => ['text' => 'Pizzaria Beira Mar'],
                        'formattedAddress' => 'Av. Beira Mar, 100 - Torres, RS',
                        'nationalPhoneNumber' => '(51) 99555-1122',
                        'internationalPhoneNumber' => '+55 51 99555-1122',
                        'rating' => 4.8,
                        'userRatingCount' => 310,
                        'googleMapsUri' => 'https://maps.google.com/?cid=1',
                        'primaryTypeDisplayName' => ['text' => 'Pizzaria'],
                    ],
                ],
                'nextPageToken' => 'next_tok_123',
            ], 200),
        ]);

        $searchRes = $this->actingAs($superAdmin)
            ->postJson('/marketing/prospector/search', [
                'segment' => 'Pizzaria',
                'city' => 'Torres, RS',
            ])
            ->assertOk()
            ->json();

        $this->assertCount(1, $searchRes['results']);
        $this->assertTrue($searchRes['results'][0]['is_hot_lead']);

        $this->actingAs($superAdmin)
            ->postJson('/marketing/prospector/import', [
                'prospects' => $searchRes['results'],
            ])
            ->assertOk()
            ->assertJsonPath('imported', 1);

        $lead = TrialLead::where('google_place_id', 'place_torres_1')->firstOrFail();
        $this->assertSame('google_places', $lead->source);
        $this->assertSame('prospected', $lead->status);
        $this->assertSame('5551995551122', $lead->phone);

        // 3. WhatsApp dispatch in HQ mode targets TrialLead with /planos CTA
        app(TenantContext::class)->runForTenant($hq, function () use ($lead): void {
            $campaign = MarketingCampaign::create([
                'title' => 'Prospecção Torres',
                'type' => 'smart_dispatch',
                'audience_filter' => 'prospected',
                'channel' => 'whatsapp',
                'message_template' => 'Olá {nome}! Conheça o Pedido Feito para {restaurante}: {link_planos}',
                'status' => 'active',
                'schedule_type' => 'immediate',
            ]);

            $result = app(WhatsAppDispatchService::class)->dispatchCampaign($campaign);
            $this->assertSame(1, $result['sent_count']);
            $this->assertStringContainsString('/planos', $result['dispatches'][0]['message']);
            $this->assertSame('contacted', $lead->fresh()->status);
            $this->assertNotNull($lead->fresh()->last_contacted_at);
        });

        // 4. pf:run-automations runs cleanly across HQ + clients without errors
        $this->artisan('pf:run-automations')->assertExitCode(0);
    }
}

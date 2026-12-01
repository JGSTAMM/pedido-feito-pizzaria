<?php

namespace Tests\Feature;

use App\Models\SaasInvoice;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\TrialLead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaasMasterAdminTest extends TestCase
{
    use RefreshDatabase;

    private function seedPlan(): SaasPlan
    {
        return SaasPlan::create([
            'name' => 'Profissional PDV & Salão',
            'slug' => 'profissional-pdv-salao',
            'description' => 'Plano completo mensal',
            'monthly_price' => 249.90,
            'trial_days' => 15,
            'sort_order' => 1,
            'is_active' => true,
        ]);
    }

    public function test_only_super_admin_can_access_saas_master_panel(): void
    {
        $regularStoreAdmin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => false,
        ]);

        $superAdmin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $this->actingAs($regularStoreAdmin)->get('/saas-admin')->assertStatus(403);
        $this->actingAs($superAdmin)->get('/saas-admin')->assertOk();
    }

    public function test_super_admin_can_create_monthly_client_with_login_carousel_and_invoice(): void
    {
        $superAdmin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $plan = $this->seedPlan();

        $this->actingAs($superAdmin)->post('/saas-admin/tenants', [
            'restaurant_name' => 'Pizzaria Bella Torres',
            'cnpj_cpf' => '12.345.678/0001-90',
            'segment' => 'Pizzaria',
            'city' => 'Torres',
            'state' => 'RS',
            'menu_url' => '/menu',
            'owner_name' => 'Marcos Oliveira',
            'owner_email' => 'marcos@bellatorres.com.br',
            'owner_phone' => '(51) 99666-1122',
            'owner_password' => 'bella123',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 249.90,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
            'show_in_carousel' => true,
            'create_first_invoice' => true,
        ])->assertRedirect()->assertSessionHas('success');

        $tenant = SaasTenant::where('restaurant_name', 'Pizzaria Bella Torres')->firstOrFail();
        $owner = User::where('email', 'marcos@bellatorres.com.br')->firstOrFail();

        $this->assertSame('51996661122', $owner->phone);
        $this->assertSame($tenant->id, $owner->saas_tenant_id);
        $this->assertFalse($owner->is_super_admin);
        $this->assertNotNull($tenant->partner_restaurant_id);
        $this->assertSame(1, SaasInvoice::where('saas_tenant_id', $tenant->id)->count());
    }

    public function test_super_admin_can_convert_landing_trial_lead_into_15_day_trial_tenant(): void
    {
        $superAdmin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $plan = $this->seedPlan();

        $lead = TrialLead::create([
            'name' => 'Carla Mendes',
            'restaurant_name' => 'Hamburgueria do Porto',
            'phone' => '51994443322',
            'email' => 'carla@porto.com.br',
            'monthly_revenue' => 'R$ 15 - 30 mil',
            'status' => 'new',
        ]);

        $this->actingAs($superAdmin)->post("/saas-admin/leads/{$lead->id}/convert", [
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 249.90,
            'billing_day' => 15,
            'owner_password' => 'porto123',
        ])->assertRedirect()->assertSessionHas('success');

        $lead->refresh();
        $this->assertSame('converted', $lead->status);
        $this->assertNotNull($lead->converted_tenant_id);

        $tenant = SaasTenant::findOrFail($lead->converted_tenant_id);
        $this->assertSame('trial', $tenant->subscription_status);
        $this->assertNotNull($tenant->trial_ends_at);
    }

    public function test_billing_grace_period_blocks_after_cutoff_and_invoice_settlement_unlocks(): void
    {
        StoreSetting::current();
        $superAdmin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $plan = $this->seedPlan();

        $tenantOwner = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => false,
            'is_active' => true,
        ]);

        // Case 1: Due 2 days ago, grace 5 days -> allowed with warning
        $tenant = SaasTenant::create([
            'restaurant_name' => 'Cantina Grace',
            'slug' => 'cantina-grace',
            'owner_name' => $tenantOwner->name,
            'owner_email' => $tenantOwner->email,
            'owner_user_id' => $tenantOwner->id,
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 249.90,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
            'started_at' => now()->subMonth()->toDateString(),
            'next_due_date' => now()->subDays(2)->toDateString(),
        ]);
        $tenantOwner->forceFill(['saas_tenant_id' => $tenant->id])->save();

        $this->actingAs($tenantOwner)
            ->get('/pos')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->whereNot('subscriptionAlert', null));

        // Case 2: Due 8 days ago (exceeded 5-day grace) -> redirected to /subscription-blocked
        $tenant->update(['next_due_date' => now()->subDays(8)->toDateString()]);

        $this->actingAs($tenantOwner)
            ->get('/pos')
            ->assertRedirect(route('subscription.blocked'));

        $this->actingAs($tenantOwner)
            ->get('/subscription-blocked')
            ->assertOk();

        // Case 3: Invoice created and paid by Super Admin -> immediately unlocks and advances next_due_date
        $invoice = SaasInvoice::where('saas_tenant_id', $tenant->id)->firstOrFail();

        $this->actingAs($superAdmin)
            ->post("/saas-admin/invoices/{$invoice->id}/mark-paid", ['payment_method' => 'pix'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $tenant->refresh();
        $this->assertSame('active', $tenant->subscription_status);
        $this->assertTrue($tenant->next_due_date->gt(now()));

        $this->actingAs($tenantOwner)->get('/pos')->assertOk();
    }

    public function test_generate_monthly_batch_creates_invoices_without_duplicates(): void
    {
        $superAdmin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $plan = $this->seedPlan();

        SaasTenant::create([
            'restaurant_name' => 'Restaurante Lote',
            'slug' => 'restaurante-lote',
            'owner_name' => 'Paulo',
            'owner_email' => 'paulo@lote.com',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 249.90,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        $month = now()->format('Y-m');
        $this->actingAs($superAdmin)->post('/saas-admin/invoices/batch', ['reference_month' => $month])->assertRedirect();
        $this->actingAs($superAdmin)->post('/saas-admin/invoices/batch', ['reference_month' => $month])->assertRedirect();

        $this->assertSame(1, SaasInvoice::where('reference_month', $month)->count());
    }
}

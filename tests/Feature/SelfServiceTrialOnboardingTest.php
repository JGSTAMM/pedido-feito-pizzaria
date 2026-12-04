<?php

namespace Tests\Feature;

use App\Models\PizzaSize;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\TrialLead;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SelfServiceTrialOnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_trial_registration_provisions_isolated_tenant_logs_user_in_and_tracks_lead(): void
    {
        $response = $this->postJson('/landing/trial', [
            'name' => 'Mariana Dona',
            'whatsapp' => '(51) 99811-2233',
            'company_name' => 'Forneria Bella Vista',
            'email' => 'Mariana@BellaVista.com.br',
            'password' => 'SenhaForte123',
            'revenue_tier' => 'R$ 5 - 15 mil',
            'referral_code' => 'PF-PARC-15',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('authenticated', true)
            ->assertJsonPath('redirect_url', '/dashboard')
            ->assertJsonPath('tenant.restaurant_name', 'Forneria Bella Vista')
            ->assertJsonPath('tenant.slug', 'forneria-bella-vista')
            ->assertJsonPath('tenant.menu_url', '/forneria-bella-vista');

        $this->assertAuthenticated();
        $user = User::where('email', 'mariana@bellavista.com.br')->firstOrFail();
        $tenant = SaasTenant::where('slug', 'forneria-bella-vista')->firstOrFail();

        $this->assertSame('admin', $user->role);
        $this->assertSame($tenant->id, $user->saas_tenant_id);
        $this->assertSame('trial', $tenant->subscription_status);
        $this->assertNotNull($tenant->trial_ends_at);
        $this->assertSame(120.0, (float) $tenant->monthly_fee);

        // Lead recorded & converted for /saas-admin tracking
        $lead = TrialLead::where('email', 'mariana@bellavista.com.br')->firstOrFail();
        $this->assertSame('converted', $lead->status);
        $this->assertSame($tenant->id, $lead->converted_tenant_id);
        $this->assertSame('PF-PARC-15', $lead->referral_code);

        // Isolated tenant defaults provisioned (StoreSetting + PizzaSize Broto/Grande)
        app(TenantContext::class)->runForTenant($tenant, function (): void {
            $setting = StoreSetting::firstOrFail();
            $this->assertSame('Forneria Bella Vista', $setting->store_name);
            $this->assertSame(2, PizzaSize::count());
        });

        // Newly authenticated user immediately accesses /dashboard and public /{slug} menu
        $this->get('/dashboard')->assertOk();
        $this->get('/forneria-bella-vista')->assertOk();
    }

    public function test_landing_trial_rejects_duplicate_email_cleanly(): void
    {
        User::factory()->create([
            'email' => 'existente@restaurante.com',
            'role' => 'admin',
        ]);

        $this->postJson('/landing/trial', [
            'name' => 'Outro Nome',
            'whatsapp' => '51991112222',
            'company_name' => 'Restaurante Repetido',
            'email' => 'EXISTENTE@restaurante.com',
            'password' => 'SenhaSegura99',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }
}

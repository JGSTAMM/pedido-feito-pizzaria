<?php

namespace Tests\Feature;

use App\Models\PartnerRestaurant;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUsersAndPartnersTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_admin_cannot_access_users_or_partners_endpoints(): void
    {
        $cashier = User::factory()->create(['role' => 'caixa']);
        $storeAdmin = User::factory()->create(['role' => 'admin', 'is_super_admin' => false]);

        $this->actingAs($cashier)->get('/users')->assertStatus(403);
        $this->actingAs($cashier)->post('/partner-restaurants', [
            'name' => 'Teste',
            'menu_url' => '/menu',
        ])->assertStatus(403);

        // Regular store admin also cannot access public partner carousel management
        $this->actingAs($storeAdmin)->post('/partner-restaurants', [
            'name' => 'Teste Loja',
            'menu_url' => '/menu',
        ])->assertStatus(403);
    }

    public function test_admin_can_create_update_toggle_block_and_issue_reset_link_for_users(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);

        // Create supervisor with phone and 4-digit PIN
        $this->actingAs($admin)->post('/users', [
            'name' => 'Gerente Turno',
            'email' => 'gerente@pedidofeito.com',
            'phone' => '(51) 99555-4433',
            'password' => 'pass1234',
            'role' => 'supervisor',
            'pin' => '4321',
            'is_active' => true,
        ])->assertRedirect()->assertSessionHas('success');

        $supervisor = User::where('email', 'gerente@pedidofeito.com')->firstOrFail();
        $this->assertSame('51995554433', $supervisor->phone);
        $this->assertNotNull($supervisor->pin_hash);
        $this->assertTrue(Hash::check('4321', $supervisor->pin_hash));

        // Simulate active session and toggle active to block
        DB::table('sessions')->insert([
            'id' => 'sess-supervisor-1',
            'user_id' => $supervisor->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'TestAgent',
            'payload' => 'a:0:{}',
            'last_activity' => time(),
        ]);

        $this->actingAs($admin)->patch("/users/{$supervisor->id}/toggle-active")
            ->assertRedirect()
            ->assertSessionHas('success');

        $supervisor->refresh();
        $this->assertFalse($supervisor->is_active);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $supervisor->id)->count());

        // Generate 1-click reset link JSON with WhatsApp URL
        $resetResponse = $this->actingAs($admin)->postJson("/users/{$supervisor->id}/reset-link");
        $resetResponse->assertOk()
            ->assertJsonStructure(['success', 'user_name', 'reset_url', 'whatsapp_url']);
    }

    public function test_store_admin_users_management_is_strictly_isolated_to_own_tenant(): void
    {
        $plan = SaasPlan::create([
            'name' => 'Profissional',
            'slug' => 'profissional',
            'monthly_price' => 249.90,
            'trial_days' => 15,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $superAdmin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);

        $tenantA = SaasTenant::create([
            'restaurant_name' => 'Loja A',
            'slug' => 'loja-a',
            'owner_name' => 'Dono A',
            'owner_email' => 'donoa@test.com',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 249.90,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        $tenantB = SaasTenant::create([
            'restaurant_name' => 'Loja B',
            'slug' => 'loja-b',
            'owner_name' => 'Dono B',
            'owner_email' => 'donob@test.com',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 249.90,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        $adminA = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => false,
            'saas_tenant_id' => $tenantA->id,
        ]);
        $userB = User::factory()->create([
            'role' => 'caixa',
            'is_super_admin' => false,
            'saas_tenant_id' => $tenantB->id,
        ]);

        // Store A admin only sees Store A users and does not see partners tab
        $this->actingAs($adminA)->get('/users')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Users/Index')
                ->where('canManagePartners', false)
                ->has('partners', 0)
                ->has('users', 1)
                ->where('users.0.id', $adminA->id)
            );

        // Creating an employee inherits tenantA and cannot escalate is_super_admin
        $this->actingAs($adminA)->post('/users', [
            'name' => 'Caixa Loja A',
            'email' => 'caixaa@test.com',
            'password' => '1234',
            'role' => 'caixa',
        ])->assertRedirect();

        $created = User::where('email', 'caixaa@test.com')->firstOrFail();
        $this->assertSame($tenantA->id, $created->saas_tenant_id);
        $this->assertFalse($created->is_super_admin);

        // Store A admin cannot modify/block/delete Super Admin or Store B users
        $this->actingAs($adminA)->patch("/users/{$superAdmin->id}/toggle-active")->assertStatus(403);
        $this->actingAs($adminA)->patch("/users/{$userB->id}/toggle-active")->assertStatus(403);
        $this->actingAs($adminA)->delete("/users/{$userB->id}")->assertStatus(403);
    }

    public function test_super_admin_can_manage_partner_restaurants_and_rejects_unsafe_menu_url(): void
    {
        $superAdmin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);

        // Reject javascript: XSS scheme
        $this->actingAs($superAdmin)->post('/partner-restaurants', [
            'name' => 'Bad Partner',
            'menu_url' => 'javascript:alert(1)',
        ])->assertSessionHasErrors('menu_url');

        // Create valid partner
        $this->actingAs($superAdmin)->post('/partner-restaurants', [
            'name' => 'Cantina da Praia',
            'segment' => 'Massas Artesanais',
            'city' => 'Torres - RS',
            'menu_url' => 'https://cantina.pedidofeito.tech',
            'sort_order' => 2,
            'is_active' => true,
        ])->assertRedirect()->assertSessionHas('success');

        $partner = PartnerRestaurant::where('name', 'Cantina da Praia')->firstOrFail();
        $this->assertSame('CP', $partner->initials);

        // Toggle visibility
        $this->actingAs($superAdmin)->patch("/partner-restaurants/{$partner->id}/toggle")->assertRedirect();
        $partner->refresh();
        $this->assertFalse($partner->is_active);

        // Delete
        $this->actingAs($superAdmin)->delete("/partner-restaurants/{$partner->id}")->assertRedirect();
        $this->assertDatabaseMissing('partner_restaurants', ['id' => $partner->id]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\PartnerRestaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuthPhoneAndPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login_with_email_and_records_audit_metadata(): void
    {
        $admin = User::factory()->create([
            'email' => 'boss@pedidofeito.com',
            'phone' => '51997004459',
            'password' => Hash::make('secret123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $response = $this->post('/login', [
            'login_mode' => 'email',
            'email' => 'boss@pedidofeito.com',
            'password' => 'secret123',
        ]);

        $response->assertRedirect('/pos');
        $this->assertAuthenticatedAs($admin);

        $admin->refresh();
        $this->assertNotNull($admin->last_login_at);
        $this->assertNotNull($admin->last_login_ip);
    }

    public function test_user_can_login_with_masked_or_international_phone_number(): void
    {
        $waiter = User::factory()->create([
            'email' => 'garcom@pedidofeito.com',
            'phone' => '51999887766',
            'password' => Hash::make('waiterpass'),
            'role' => 'waiter',
            'is_active' => true,
        ]);

        $response = $this->post('/login', [
            'login_mode' => 'phone',
            'phone' => '+55 (51) 99988-7766',
            'password' => 'waiterpass',
        ]);

        $response->assertRedirect('/waiter');
        $this->assertAuthenticatedAs($waiter);
    }

    public function test_blocked_user_cannot_login_or_access_protected_routes(): void
    {
        $blocked = User::factory()->create([
            'email' => 'blocked@pedidofeito.com',
            'phone' => '51988887777',
            'password' => Hash::make('secret123'),
            'role' => 'caixa',
            'is_active' => false,
        ]);

        $this->post('/login', [
            'login_mode' => 'phone',
            'phone' => '(51) 98888-7777',
            'password' => 'secret123',
        ])->assertSessionHasErrors('phone');

        $this->assertGuest();

        $this->actingAs($blocked)->get('/pos')->assertStatus(403);
    }

    public function test_forgot_and_reset_password_flow_works_via_phone_and_token(): void
    {
        $user = User::factory()->create([
            'email' => 'recover@pedidofeito.com',
            'phone' => '51991112233',
            'password' => Hash::make('oldpass123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->post('/forgot-password', [
            'login_mode' => 'phone',
            'phone' => '(51) 99111-2233',
        ])->assertSessionHas('status');

        $user->refresh();
        $this->assertNotNull($user->password_reset_requested_at);

        $token = Password::broker()->createToken($user);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'recover@pedidofeito.com',
            'password' => 'newpass123',
            'password_confirmation' => 'newpass123',
        ])->assertRedirect(route('login'));

        $user->refresh();
        $this->assertNull($user->password_reset_requested_at);
        $this->assertTrue(Hash::check('newpass123', $user->password));
    }

    public function test_landing_page_includes_active_clickable_partner_restaurants(): void
    {
        PartnerRestaurant::create([
            'name' => 'Sr. & Sra. Lucchese Pizzaria',
            'slug' => 'sr-sra-lucchese-pizzaria',
            'initials' => 'SL',
            'menu_url' => '/menu',
            'segment' => 'Pizzaria Artesanal',
            'city' => 'Torres - RS',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Landing/Index')
                ->has('partnerRestaurants', 1)
                ->where('partnerRestaurants.0.name', 'Sr. & Sra. Lucchese Pizzaria')
                ->where('partnerRestaurants.0.menu_url', '/menu')
            );
    }
}

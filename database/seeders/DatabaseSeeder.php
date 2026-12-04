<?php

namespace Database\Seeders;

use App\Models\PartnerRestaurant;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\SaasHqWorkspaceService;
use App\Services\TenantProvisioningService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Clean bootstrap seeder for Pedido Feito 2.0 (zero mockups, zero sample catalog).
     */
    public function run(): void
    {
        // ── Essential Access Users ──
        if (! app()->isProduction() || env('SEED_DEFAULT_USERS', false)) {
            $waiterPassword = (string) env('SEED_WAITER_PASSWORD', app()->isProduction() ? bin2hex(random_bytes(16)) : 'password');
            $adminPassword = (string) env('SEED_ADMIN_PASSWORD', app()->isProduction() ? bin2hex(random_bytes(16)) : 'admin123');
            $adminPin = (string) env('SEED_ADMIN_PIN', app()->isProduction() ? '' : '1234');

            User::firstOrCreate(
                ['email' => 'waiter@pedidofeito.com'],
                [
                    'name' => 'Garçom Pedido Feito',
                    'phone' => '51999990002',
                    'password' => bcrypt($waiterPassword),
                    'role' => 'waiter',
                    'is_active' => true,
                    'is_super_admin' => false,
                ]
            );

            $admin = User::firstOrCreate(
                ['email' => 'admin@pedidofeito.com'],
                [
                    'name' => 'Admin',
                    'phone' => '51997004459',
                    'password' => bcrypt($adminPassword),
                    'role' => 'admin',
                    'is_active' => true,
                    'is_super_admin' => true,
                    'pin_hash' => preg_match('/^\d{4}$/', $adminPin) ? Hash::make($adminPin) : null,
                ]
            );

            $admin->forceFill([
                'phone' => $admin->phone ?: '51997004459',
                'is_active' => true,
                'is_super_admin' => true,
            ])->save();
        }

        // ── Base Editable Monthly SaaS Plans ──
        $plans = [
            [
                'slug' => 'essencial-delivery',
                'name' => 'Essencial Delivery',
                'description' => 'Cardápio digital próprio (0% comissão), PIX online, cupons e gestor de pedidos Kanban.',
                'monthly_price' => 149.90,
                'trial_days' => 15,
                'max_users' => 3,
                'features' => ['Cardápio Digital 0%', 'Montador de Pizzas', 'PIX Instantâneo', 'Gestor Kanban'],
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'slug' => 'profissional-pdv-salao',
                'name' => 'Profissional PDV & Salão',
                'description' => 'Tudo do Essencial + PDV Frente de Caixa (Box Lock), Mapa de Salão, App Garçom, KDS e Motoboys.',
                'monthly_price' => 249.90,
                'trial_days' => 15,
                'max_users' => 10,
                'features' => ['PDV & Box Lock', 'Mapa de Salão & QR Mesa', 'App Garçom & KDS', 'Motoboys & CMV'],
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'slug' => 'completo-full-ia',
                'name' => 'Completo Full + 11 IAs',
                'description' => 'Operação autônoma completa com 11 Agentes de IA, atendimento WhatsApp 24h, disparos e tráfego pago.',
                'monthly_price' => 397.00,
                'trial_days' => 15,
                'max_users' => null,
                'features' => ['11 Agentes de IA', 'Atendimento WhatsApp 24h', 'Disparos & Cashback', 'Impressão ESC/POS'],
                'sort_order' => 3,
                'is_active' => true,
            ],
        ];

        $fullPlan = null;
        foreach ($plans as $planData) {
            $plan = SaasPlan::firstOrCreate(
                ['slug' => $planData['slug']],
                $planData
            );
            if ($planData['slug'] === 'completo-full-ia') {
                $fullPlan = $plan;
            }
        }

        // ── Official Partner Restaurant (Landing Carousel & Login Showcase) ──
        $partner = PartnerRestaurant::firstOrCreate(
            ['slug' => 'sr-sra-lucchese-pizzaria'],
            [
                'name' => 'Sr. & Sra. Lucchese Pizzaria',
                'initials' => 'SL',
                'logo_url' => '/images/partners/sr-sra-lucchese.jpg',
                'tile_bg_color' => '#D8A46B',
                'tile_text_color' => '#FFFFFF',
                'segment' => 'Pizzaria Artesanal',
                'city' => 'Torres - RS',
                'menu_url' => '/menu',
                'testimonial_quote' => 'Operação completa rodando no Pedido Feito: cardápio digital próprio sem comissão, montador de pizzas, mapa de salão, PDV, KDS na cozinha e gestão financeira blindada.',
                'testimonial_author' => 'Sr. & Sra. Lucchese Pizzaria',
                'sort_order' => 1,
                'is_active' => true,
            ]
        );
        if (empty($partner->logo_url)) {
            $partner->update([
                'logo_url' => '/images/partners/sr-sra-lucchese.jpg',
                'tile_bg_color' => '#D8A46B',
            ]);
        }

        // ── Link Official Partner as Initial Active SaaS Client (idempotent across flagship slug aliases) ──
        $flagshipTenant = SaasTenant::whereIn('slug', ['sresralucchese', 'sr-sra-lucchese-pizzaria', 'sresralucchesepizzaria'])
            ->orderBy('created_at')
            ->first();

        if (! $flagshipTenant && $fullPlan) {
            $flagshipTenant = SaasTenant::create([
                'slug' => 'sresralucchese',
                'restaurant_name' => 'Sr. & Sra. Lucchese Pizzaria',
                'segment' => 'Pizzaria Artesanal',
                'city' => 'Torres',
                'state' => 'RS',
                'menu_url' => '/sresralucchese',
                'owner_name' => 'Sr. & Sra. Lucchese',
                'owner_email' => 'contato@pedidofeito.tech',
                'partner_restaurant_id' => $partner->id,
                'saas_plan_id' => $fullPlan->id,
                'monthly_fee' => $fullPlan->monthly_price,
                'billing_day' => 10,
                'grace_period_days' => 5,
                'subscription_status' => 'active',
                'started_at' => now()->toDateString(),
                'next_due_date' => now()->addMonthNoOverflow()->day(10)->toDateString(),
            ]);
        }

        if ($flagshipTenant) {
            User::where('is_super_admin', false)
                ->whereNull('saas_tenant_id')
                ->update(['saas_tenant_id' => $flagshipTenant->id]);

            app(TenantProvisioningService::class)->provision($flagshipTenant);
        } else {
            // ── Clean Singleton StoreSetting ──
            StoreSetting::current();
        }

        // ── Internal SaaS HQ Growth Workspace (isolated from restaurant clients) ──
        $hqService = app(SaasHqWorkspaceService::class);
        $superAdmins = User::where('is_super_admin', true)->get();
        if ($superAdmins->isNotEmpty()) {
            foreach ($superAdmins as $superAdmin) {
                $hqService->ensureWorkspace($superAdmin);
            }
        } else {
            $hqService->ensureWorkspace();
        }
    }
}

<?php

namespace App\Services;

use App\Application\Printing\PrintQueueService;
use App\Models\PizzaSize;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\TrialLead;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TenantProvisioningService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly PrintQueueService $printQueueService,
        private readonly AutonomousAgentsService $autonomousAgentsService,
    ) {}

    /**
     * Self-service 15-day trial onboarding from the public landing page:
     * atomically creates User (admin), SaasTenant (trial 15d), isolated defaults,
     * and converts the TrialLead record for visibility in /saas-admin.
     *
     * @param  array<string, mixed>  $data
     * @return array{tenant: SaasTenant, user: User, lead: TrialLead, temporary_password: ?string}
     */
    public function provisionSelfServiceTrial(array $data): array
    {
        return DB::transaction(function () use ($data): array {
            $ownerEmail = strtolower(trim((string) $data['email']));
            $normalizedPhone = User::normalizePhone($data['whatsapp'] ?? null);
            $restaurantName = trim((string) $data['company_name']);
            $ownerName = trim((string) $data['name']);
            $providedPassword = trim((string) ($data['password'] ?? ''));
            $temporaryPassword = $providedPassword === '' ? Str::password(12, true, true, false, false) : null;
            $plainPassword = $providedPassword !== '' ? $providedPassword : $temporaryPassword;

            $plan = SaasPlan::where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('monthly_price')
                ->first();

            if (! $plan) {
                $plan = SaasPlan::create([
                    'name' => 'Plano Único',
                    'slug' => SaasPlan::makeUniqueSlug('Plano Único'),
                    'description' => 'Plano Único por faturamento: R$ 120 mínimo, 4% entre R$ 3.000 e R$ 7.500, teto R$ 300/mês com 0% comissão.',
                    'monthly_price' => 120.00,
                    'trial_days' => 15,
                    'sort_order' => 1,
                    'is_active' => true,
                ]);
            }

            $trialDays = max(1, (int) ($plan->trial_days ?: 15));
            $trialEnds = now()->addDays($trialDays);
            $tenantSlug = SaasTenant::makeUniqueSlug($restaurantName);

            $phoneTaken = $normalizedPhone !== null && User::where('phone', $normalizedPhone)->exists();

            $user = User::create([
                'name' => $ownerName,
                'email' => $ownerEmail,
                'phone' => $phoneTaken ? null : $normalizedPhone,
                'password' => Hash::make((string) $plainPassword),
                'role' => 'admin',
                'is_active' => true,
                'is_super_admin' => false,
            ]);

            $tenant = SaasTenant::create([
                'restaurant_name' => $restaurantName,
                'slug' => $tenantSlug,
                'owner_name' => $ownerName,
                'owner_email' => $ownerEmail,
                'owner_phone' => $normalizedPhone,
                'owner_user_id' => $user->id,
                'saas_plan_id' => $plan->id,
                'monthly_fee' => 120.00,
                'billing_day' => min(28, max(1, (int) now()->day)),
                'grace_period_days' => 5,
                'subscription_status' => 'trial',
                'trial_ends_at' => $trialEnds,
                'started_at' => now()->toDateString(),
                'next_due_date' => $trialEnds->toDateString(),
                'menu_url' => '/'.$tenantSlug,
                'notes' => 'Auto-provisionado via cadastro Teste Grátis 15 dias na Landing Page.',
            ]);

            $user->forceFill(['saas_tenant_id' => $tenant->id])->save();

            $this->provision($tenant);

            $referralCode = trim((string) ($data['referral_code'] ?? ''));

            $lead = TrialLead::create([
                'name' => $ownerName,
                'restaurant_name' => $restaurantName,
                'phone' => preg_replace('/\D+/', '', (string) ($data['whatsapp'] ?? '')),
                'email' => $ownerEmail,
                'monthly_revenue' => $data['revenue_tier'] ?? null,
                'referral_code' => $referralCode !== '' ? strtoupper($referralCode) : null,
                'status' => 'converted',
                'converted_tenant_id' => $tenant->id,
                'converted_at' => now(),
            ]);

            return [
                'tenant' => $tenant,
                'user' => $user,
                'lead' => $lead,
                'temporary_password' => $temporaryPassword,
            ];
        });
    }

    /**
     * Provision isolated operational defaults for a newly created or converted SaaS tenant.
     */
    public function provision(SaasTenant $tenant): void
    {
        $canonicalMenuUrl = '/'.ltrim((string) $tenant->slug, '/');

        if (empty($tenant->menu_url) || trim((string) $tenant->menu_url) === '/menu') {
            $tenant->forceFill(['menu_url' => $canonicalMenuUrl])->save();
        }

        if ($tenant->partnerRestaurant && (empty($tenant->partnerRestaurant->menu_url) || trim((string) $tenant->partnerRestaurant->menu_url) === '/menu')) {
            $tenant->partnerRestaurant->update(['menu_url' => $canonicalMenuUrl]);
        }

        $this->tenantContext->runForTenant($tenant, function () use ($tenant): void {
            $setting = StoreSetting::current();

            $updates = [];
            if (empty($setting->store_name) || $setting->store_name === 'Pedido Feito') {
                $updates['store_name'] = $tenant->restaurant_name;
                $updates['receipt_header_1'] = $tenant->restaurant_name;
            }
            if (empty($setting->cnpj) && ! empty($tenant->cnpj_cpf)) {
                $updates['cnpj'] = $tenant->cnpj_cpf;
            }
            if (empty($setting->phone) && ! empty($tenant->owner_phone)) {
                $updates['phone'] = $tenant->owner_phone;
            }
            if (empty($setting->whatsapp_phone_number) && ! empty($tenant->owner_phone)) {
                $updates['whatsapp_phone_number'] = $tenant->owner_phone;
            }

            if ($updates !== []) {
                $setting->update($updates);
            }

            if (PizzaSize::count() === 0) {
                PizzaSize::create([
                    'name' => 'Broto',
                    'slices' => 4,
                    'max_flavors' => 2,
                    'is_special_broto_rule' => true,
                ]);

                PizzaSize::create([
                    'name' => 'Grande',
                    'slices' => 8,
                    'max_flavors' => 3,
                    'is_special_broto_rule' => false,
                ]);
            }

            $this->printQueueService->getOrCreateAgentToken();
            $this->autonomousAgentsService->getSyncedAgents();
        });
    }
}

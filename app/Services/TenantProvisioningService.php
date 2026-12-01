<?php

namespace App\Services;

use App\Application\Printing\PrintQueueService;
use App\Models\PizzaSize;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Support\TenantContext;

class TenantProvisioningService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly PrintQueueService $printQueueService,
        private readonly AutonomousAgentsService $autonomousAgentsService,
    ) {}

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

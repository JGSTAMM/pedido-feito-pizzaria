<?php

namespace App\Services;

use App\Models\Order;
use App\Models\SaasInvoice;
use App\Models\SaasTenant;
use App\Models\Scopes\TenantScope;
use Carbon\Carbon;

class SaasBillingService
{
    public const MIN_FEE = 120.00;

    public const PERCENTAGE_RATE = 0.04;

    public const MAX_FEE = 300.00;

    public const MIN_REVENUE_THRESHOLD = 3000.00;

    public const CAP_REVENUE_THRESHOLD = 7500.00;

    /**
     * Pure Plano Único commercial pricing rule:
     * - Revenue <= R$ 3.000,00 -> R$ 120,00 (mínimo fixo)
     * - R$ 3.000,00 < Revenue < R$ 7.500,00 -> 4% do faturamento
     * - Revenue >= R$ 7.500,00 -> R$ 300,00 (teto fixo)
     *
     * @return array{
     *   revenue: float,
     *   suggested_fee: float,
     *   tier: string,
     *   tier_label: string,
     *   formula_summary: string
     * }
     */
    public function calculateSinglePlanFee(float $monthlyRevenue): array
    {
        $revenue = max(0.0, round($monthlyRevenue, 2));

        if ($revenue <= self::MIN_REVENUE_THRESHOLD) {
            return [
                'revenue' => $revenue,
                'suggested_fee' => self::MIN_FEE,
                'tier' => 'minimum',
                'tier_label' => 'Mínimo fixo (até R$ 3.000)',
                'formula_summary' => 'Plano Único: faturamento de R$ '.number_format($revenue, 2, ',', '.').' → piso mínimo de R$ 120,00',
            ];
        }

        if ($revenue >= self::CAP_REVENUE_THRESHOLD) {
            return [
                'revenue' => $revenue,
                'suggested_fee' => self::MAX_FEE,
                'tier' => 'cap',
                'tier_label' => 'Teto fixo (acima de R$ 7.500)',
                'formula_summary' => 'Plano Único: faturamento de R$ '.number_format($revenue, 2, ',', '.').' → teto máximo de R$ 300,00',
            ];
        }

        $fee = round($revenue * self::PERCENTAGE_RATE, 2);
        $fee = max(self::MIN_FEE, min(self::MAX_FEE, $fee));

        return [
            'revenue' => $revenue,
            'suggested_fee' => $fee,
            'tier' => 'percentage',
            'tier_label' => '4% sobre faturamento',
            'formula_summary' => 'Plano Único: faturamento de R$ '.number_format($revenue, 2, ',', '.').' × 4% = R$ '.number_format($fee, 2, ',', '.'),
        ];
    }

    /**
     * Measures real non-cancelled gross order revenue for a specific tenant and YYYY-MM reference month.
     */
    public function measureTenantRevenue(SaasTenant $tenant, string $referenceMonth): float
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $referenceMonth)) {
            $referenceMonth = now()->format('Y-m');
        }

        [$year, $month] = array_map('intval', explode('-', $referenceMonth));
        $start = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $totalCents = Order::withoutGlobalScope(TenantScope::class)
            ->where('saas_tenant_id', $tenant->id)
            ->whereNotIn('status', [Order::STATUS_CANCELLED, Order::STATUS_REJECTED])
            ->whereBetween('created_at', [$start, $end])
            ->sum('total_amount');

        return round(((float) $totalCents) / 100, 2);
    }

    /**
     * Builds the complete revenue & suggested monthly fee snapshot for a tenant.
     *
     * @return array{
     *   billing_month: string,
     *   measured_revenue: float,
     *   current_month_revenue: float,
     *   suggested_fee: float,
     *   tier: string,
     *   tier_label: string,
     *   notes: string
     * }
     */
    public function buildBillingSnapshot(SaasTenant $tenant, ?string $measurementMonth = null): array
    {
        $billingMonth = $measurementMonth ?: now()->copy()->subMonthNoOverflow()->format('Y-m');
        $currentMonth = now()->format('Y-m');

        $measuredRevenue = $this->measureTenantRevenue($tenant, $billingMonth);
        $currentMonthRevenue = $billingMonth === $currentMonth
            ? $measuredRevenue
            : $this->measureTenantRevenue($tenant, $currentMonth);

        // If previous closed month has zero sales (brand-new tenant in first month), inspect current month as preview
        $effectiveRevenue = $measuredRevenue > 0 ? $measuredRevenue : $currentMonthRevenue;
        $effectiveMonth = $measuredRevenue > 0 ? $billingMonth : $currentMonth;
        $calc = $this->calculateSinglePlanFee($effectiveRevenue);

        return [
            'billing_month' => $effectiveMonth,
            'measured_revenue' => $measuredRevenue,
            'current_month_revenue' => $currentMonthRevenue,
            'suggested_fee' => $calc['suggested_fee'],
            'tier' => $calc['tier'],
            'tier_label' => $calc['tier_label'],
            'notes' => "{$calc['formula_summary']} (base {$effectiveMonth})",
        ];
    }

    /**
     * Synchronizes overdue SaaS invoices and past-due tenants during scheduled runs.
     *
     * @return array{overdue_invoices: int, past_due_tenants: int}
     */
    public function syncOverdueTenantsAndInvoices(): array
    {
        $today = now()->startOfDay();

        $overdueInvoices = SaasInvoice::where('status', 'pending')
            ->whereDate('due_date', '<', $today->toDateString())
            ->update(['status' => 'overdue']);

        $pastDueTenants = 0;
        $activeTenants = SaasTenant::clientTenants()
            ->where('subscription_status', 'active')
            ->whereNotNull('next_due_date')
            ->whereDate('next_due_date', '<', $today->toDateString())
            ->get();

        foreach ($activeTenants as $tenant) {
            if ($tenant->isOverdue($today)) {
                $tenant->update(['subscription_status' => 'past_due']);
                $pastDueTenants++;
            }
        }

        return [
            'overdue_invoices' => (int) $overdueInvoices,
            'past_due_tenants' => $pastDueTenants,
        ];
    }
}

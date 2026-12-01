<?php

namespace App\Http\Controllers;

use App\Application\Reports\BuildDailyReportAction;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Order;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ReportController extends Controller
{
    public function __construct(
        private readonly BuildDailyReportAction $buildDailyReportAction,
    ) {}

    public function index(Request $request)
    {
        $last30Days = now()->subDays(30);

        // Net revenue based on paid_at (including service fees and subtracting approved discounts)
        $grossRevenue = ((float) Order::whereNotNull('paid_at')
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->where('created_at', '>=', $last30Days)
            ->selectRaw('COALESCE(SUM(total_amount + COALESCE(service_fee_amount, 0) - COALESCE(discount_amount, 0)), 0) as net_total')
            ->value('net_total')) / 100;

        $totalOrders = Order::whereNotNull('paid_at')
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->where('created_at', '>=', $last30Days)
            ->excludingDrinkOnly()
            ->count();

        $avgTicket = $totalOrders > 0 ? $grossRevenue / $totalOrders : 0;

        // Calculate Expenses
        $totalExpenses = ((float) Expense::where('expense_date', '>=', $last30Days->toDateString())
            ->sum('amount')) / 100;

        // Calculate Net Profit
        $netProfit = $grossRevenue - $totalExpenses;

        // Calculate Profit Margin
        $profitMargin = $grossRevenue > 0 ? ($netProfit / $grossRevenue) * 100 : 0;

        // Top products by sales (last 30 days)
        $topFlavors = collect([]);
        try {
            $tenantId = app(TenantContext::class)->id();
            $topFlavors = DB::table('order_items')
                ->join('products', 'order_items.product_id', '=', 'products.id')
                ->join('orders', 'order_items.order_id', '=', 'orders.id')
                ->when($tenantId !== null, fn ($q) => $q->where('orders.saas_tenant_id', $tenantId))
                ->whereNull('orders.deleted_at')
                ->whereNull('order_items.deleted_at')
                ->whereNotNull('orders.paid_at')
                ->where('orders.created_at', '>=', $last30Days)
                ->select('products.name', DB::raw('SUM(order_items.quantity) as sales'))
                ->groupBy('products.name')
                ->orderByDesc('sales')
                ->limit(5)
                ->get()
                ->map(fn ($p) => ['name' => $p->name, 'sales' => (int) $p->sales]);
        } catch (\Exception $e) {
            // Table may not exist yet
        }

        // Order type distribution (last 30 days)
        $typeDistribution = Order::whereNotNull('paid_at')
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->where('created_at', '>=', $last30Days)
            ->excludingDrinkOnly()
            ->select('type', DB::raw('count(*) as count'))
            ->groupBy('type')
            ->get()
            ->map(fn ($t) => ['type' => $t->type, 'count' => $t->count]);

        $couponOrdersCount = Order::whereNotNull('paid_at')
            ->where('created_at', '>=', $last30Days)
            ->whereNotNull('coupon_code')
            ->count();

        $couponDiscountTotal = ((float) Order::whereNotNull('paid_at')
            ->where('created_at', '>=', $last30Days)
            ->whereNotNull('coupon_code')
            ->sum('discount_amount')) / 100;

        $channelDistribution = Order::whereNotNull('paid_at')
            ->where('created_at', '>=', $last30Days)
            ->selectRaw("COALESCE(source_channel, 'digital_menu') as channel, count(*) as count")
            ->groupBy('channel')
            ->get()
            ->map(fn ($c) => ['channel' => $c->channel, 'count' => (int) $c->count]);

        $settings = StoreSetting::current();
        $dailyReport = $this->buildDailyReportAction->execute($request->query('date'));

        return Inertia::render('Reports/Index', [
            'stats' => [
                'total_revenue' => $grossRevenue,
                'total_expenses' => $totalExpenses,
                'net_profit' => $netProfit,
                'profit_margin_pct' => round($profitMargin, 2),
                'total_orders' => $totalOrders,
                'avg_ticket' => round($avgTicket, 2),
                'coupon_orders_count' => $couponOrdersCount,
                'coupon_discount_total' => round($couponDiscountTotal, 2),
                'new_customers' => Customer::where('orders_count', '<=', 1)->count(),
                'recurring_customers' => Customer::where('orders_count', '>=', 2)->count(),
            ],
            'cmvConfig' => [
                'initial_stock' => (float) ($settings->cmv_initial_stock ?? 0),
                'purchases' => (float) ($settings->cmv_purchases ?: $totalExpenses),
                'final_stock' => (float) ($settings->cmv_final_stock ?? 0),
                'month_revenue' => (float) $grossRevenue,
            ],
            'topProducts' => $topFlavors,
            'typeDistribution' => $typeDistribution,
            'channelDistribution' => $channelDistribution,
            'productsCatalog' => Product::where('is_active_delivery', true)->limit(20)->get(['id', 'name', 'price', 'category']),
            'selectedDate' => $dailyReport['selectedDate'],
            'selectedDay' => $dailyReport['selectedDay'],
            'dailyHistory' => $dailyReport['dailyHistory'],
        ]);
    }

    public function saveCmv(Request $request)
    {
        $validated = $request->validate([
            'initial_stock' => ['required', 'numeric', 'min:0'],
            'purchases' => ['required', 'numeric', 'min:0'],
            'final_stock' => ['required', 'numeric', 'min:0'],
        ]);

        $settings = StoreSetting::current();
        $settings->update([
            'cmv_initial_stock' => (float) $validated['initial_stock'],
            'cmv_purchases' => (float) $validated['purchases'],
            'cmv_final_stock' => (float) $validated['final_stock'],
        ]);

        return redirect()->back()->with('success', 'Fechamento de CMV salvo no banco de dados com sucesso!');
    }

    public function export(Request $request)
    {
        $dateParam = $request->query('date');
        $dailyReport = $this->buildDailyReportAction->execute($dateParam);
        $day = $dailyReport['selectedDay'];

        $filename = ! empty($dateParam)
            ? 'relatorio_diario_'.str_replace('-', '_', $dailyReport['selectedDate']).'.csv'
            : 'relatorio_financeiro_'.now()->format('Y_m_d').'.csv';

        $headers = [
            'Content-type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename={$filename}",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($day, $dailyReport, $dateParam) {
            $file = fopen('php://output', 'w');

            // Add BOM for UTF-8 Excel support
            fwrite($file, "\xEF\xBB\xBF");

            if (! empty($dateParam)) {
                fputcsv($file, ['Relatório Diário', $day['date_label'].' ('.$day['weekday'].')'], ';');
                fputcsv($file, ['Métrica', 'Valor'], ';');
                fputcsv($file, ['Pizzas Equivalentes (2 Broto = 1 Inteira)', number_format($day['pizzas_equivalent'], 1, ',', '')], ';');
                fputcsv($file, ['Pizzas Grandes', $day['pizzas_grande']], ';');
                fputcsv($file, ['Pizzas Broto', $day['pizzas_broto']], ';');
                fputcsv($file, ['Pizzas Promoção / Dia', $day['pizzas_promo']], ';');
                fputcsv($file, ['Bebidas Vendidas (unid.)', $day['drinks_count']], ';');
                fputcsv($file, ['Pedidos (Refeição/Pizza)', $day['orders_count']], ';');
                fputcsv($file, ['Receita Líquida (R$)', number_format($day['revenue_net'], 2, ',', '')], ';');
                fputcsv($file, ['Taxa de Serviço (R$)', number_format($day['service_fee'], 2, ',', '')], ';');
                fputcsv($file, ['Descontos (R$)', number_format($day['discounts'], 2, ',', '')], ';');
                fputcsv($file, ['Despesas (R$)', number_format($day['expenses'], 2, ',', '')], ';');
                fputcsv($file, ['Lucro Líquido (R$)', number_format($day['net_profit'], 2, ',', '')], ';');
                fputcsv($file, [], ';');
                fputcsv($file, ['Código', 'Hora', 'Cliente / Mesa', 'Canal', 'Grandes', 'Brotos', 'Promo', 'Pizzas Equiv.', 'Bebidas', 'Itens', 'Total Líquido (R$)'], ';');

                foreach ($day['orders'] as $ord) {
                    fputcsv($file, [
                        '#'.$ord['short_code'],
                        $ord['time'],
                        $ord['table_name'] ?: $ord['customer_name'],
                        $ord['type'],
                        $ord['pizzas_grande'],
                        $ord['pizzas_broto'],
                        $ord['pizzas_promo'],
                        number_format($ord['pizzas_equivalent'], 1, ',', ''),
                        $ord['drinks_count'],
                        implode(' | ', $ord['items_summary']),
                        number_format($ord['net_total'], 2, ',', ''),
                    ], ';');
                }
            } else {
                fputcsv($file, ['Data', 'Dia', 'Pedidos (Refeição)', 'Grandes', 'Brotos', 'Promo', 'Pizzas Equiv.', 'Bebidas', 'Receita Líquida (R$)', 'Despesas (R$)', 'Lucro Líquido (R$)'], ';');
                foreach ($dailyReport['dailyHistory'] as $row) {
                    fputcsv($file, [
                        $row['date_label'],
                        $row['weekday'],
                        $row['orders_count'],
                        $row['pizzas_grande'],
                        $row['pizzas_broto'],
                        $row['pizzas_promo'],
                        number_format($row['pizzas_equivalent'], 1, ',', ''),
                        $row['drinks_count'],
                        number_format($row['revenue_net'], 2, ',', ''),
                        number_format($row['expenses'], 2, ',', ''),
                        number_format($row['net_profit'], 2, ',', ''),
                    ], ';');
                }
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}

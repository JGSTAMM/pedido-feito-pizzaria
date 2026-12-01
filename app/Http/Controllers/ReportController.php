<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\Order;
use App\Models\Product;
use App\Models\StoreSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ReportController extends Controller
{
    public function index()
    {
        $last30Days = now()->subDays(30);

        // Net revenue based on paid_at (including service fees and subtracting approved discounts)
        $grossRevenue = ((float) Order::whereNotNull('paid_at')
            ->where('created_at', '>=', $last30Days)
            ->selectRaw('COALESCE(SUM(total_amount + COALESCE(service_fee_amount, 0) - COALESCE(discount_amount, 0)), 0) as net_total')
            ->value('net_total')) / 100;

        $totalOrders = Order::whereNotNull('paid_at')
            ->where('created_at', '>=', $last30Days)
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
            $topFlavors = DB::table('order_items')
                ->join('products', 'order_items.product_id', '=', 'products.id')
                ->join('orders', 'order_items.order_id', '=', 'orders.id')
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
            ->where('created_at', '>=', $last30Days)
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

    public function export()
    {
        $last30Days = now()->subDays(30);

        // Net revenue based on paid_at (including service fees and subtracting approved discounts)
        $grossRevenue = ((float) Order::whereNotNull('paid_at')
            ->where('created_at', '>=', $last30Days)
            ->selectRaw('COALESCE(SUM(total_amount + COALESCE(service_fee_amount, 0) - COALESCE(discount_amount, 0)), 0) as net_total')
            ->value('net_total')) / 100;

        $totalOrders = Order::whereNotNull('paid_at')
            ->where('created_at', '>=', $last30Days)
            ->count();

        // Calculate Expenses
        $totalExpenses = ((float) Expense::where('expense_date', '>=', $last30Days->toDateString())
            ->sum('amount')) / 100;

        // Calculate Net Profit
        $netProfit = $grossRevenue - $totalExpenses;

        $headers = [
            'Content-type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename=relatorio_financeiro_'.now()->format('Y_m_d').'.csv',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($grossRevenue, $totalExpenses, $netProfit, $totalOrders) {
            $file = fopen('php://output', 'w');

            // Add BOM for UTF-8 Excel support
            fwrite($file, "\xEF\xBB\xBF");

            fputcsv($file, ['Métrica', 'Valor'], ';');
            fputcsv($file, ['Receita Bruta (R$)', number_format($grossRevenue, 2, ',', '')], ';');
            fputcsv($file, ['Despesas Operacionais (R$)', number_format($totalExpenses, 2, ',', '')], ';');
            fputcsv($file, ['Lucro Líquido (R$)', number_format($netProfit, 2, ',', '')], ';');
            fputcsv($file, ['Total de Pedidos', $totalOrders], ';');

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}

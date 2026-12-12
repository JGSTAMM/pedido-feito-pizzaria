<?php

namespace App\Http\Controllers;

use App\Application\Reports\BuildDailyReportAction;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Order;
use App\Models\OrderReview;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Services\CustomerCsvImportService;
use App\Services\ReviewStoriesGeneratorService;
use App\Services\WhatsAppDispatchService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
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
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->where('created_at', '>=', $last30Days)
            ->get(['source_channel', 'type', 'table_id', 'user_id', 'payment_method_online'])
            ->map(function (Order $o): string {
                $raw = strtolower(trim((string) ($o->source_channel ?? '')));
                if ($raw === 'table_qr') {
                    return 'table_qr';
                }
                if ($raw === 'salon' || $o->type === 'dine_in' || $o->table_id !== null) {
                    return 'salon';
                }
                if ($raw === 'pos' || ($o->user_id !== null && empty($o->payment_method_online) && in_array($raw, ['', 'digital_menu'], true))) {
                    return 'pos';
                }

                return $raw !== '' ? $raw : 'digital_menu';
            })
            ->countBy()
            ->sortDesc()
            ->map(fn (int $count, string $channel) => ['channel' => $channel, 'count' => $count])
            ->values();

        $settings = StoreSetting::current();
        $dailyReport = $this->buildDailyReportAction->execute($request->query('date'));

        $answeredReviews = OrderReview::whereNotNull('rating')->orderByDesc('answered_at')->limit(100)->get();
        $ratingBreakdown = [];
        for ($star = 5; $star >= 1; $star--) {
            $ratingBreakdown[$star] = $answeredReviews->where('rating', $star)->count();
        }
        $allReviews = OrderReview::orderByDesc('created_at')->limit(60)->get()->map(fn (OrderReview $r) => [
            'id' => $r->id,
            'customer_name' => $r->customer_name,
            'customer_phone' => $r->customer_phone,
            'rating' => $r->rating,
            'comment' => $r->comment,
            'source' => $r->source,
            'ai_replied' => (bool) $r->ai_replied,
            'needs_human_attention' => (bool) $r->needs_human_attention,
            'sent_at_human' => $r->sent_at?->format('d/m H:i'),
            'answered_at_human' => $r->answered_at?->format('d/m H:i'),
        ]);

        $customersDirectory = Customer::orderByDesc('orders_count')
            ->orderByDesc('created_at')
            ->limit(150)
            ->get()
            ->map(fn (Customer $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'phone' => $c->phone,
                'orders_count' => (int) ($c->orders_count ?? 0),
                'cashback_brl' => round(((int) ($c->cashback_balance ?? 0)) / 100, 2),
                'points_balance' => (int) ($c->points_balance ?? 0),
                'allow_ai_reply' => (bool) ($c->allow_ai_reply ?? true),
                'allow_marketing_dispatch' => (bool) ($c->allow_marketing_dispatch ?? false),
                'imported_from_csv' => (bool) ($c->imported_from_csv ?? false),
            ]);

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
            'qualityStats' => [
                'avg_rating' => $answeredReviews->count() > 0 ? round((float) $answeredReviews->avg('rating'), 1) : 0.0,
                'total_answered' => $answeredReviews->count(),
                'pending_count' => OrderReview::whereNull('rating')->count(),
                'needs_attention_count' => OrderReview::where('needs_human_attention', true)->count(),
                'breakdown' => $ratingBreakdown,
                'reviews' => $allReviews,
                'google_maps_place_url' => $settings->google_maps_place_url,
            ],
            'customersDirectory' => $customersDirectory,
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

    public function generateReviewsStory(ReviewStoriesGeneratorService $generator): JsonResponse
    {
        $story = $generator->generateCompiledStory();

        return response()->json(array_merge(['success' => true], $story));
    }

    public function sendTestReviewSurvey(Request $request, WhatsAppDispatchService $dispatchService): JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $settings = StoreSetting::current();
        $rawPhone = trim((string) ($validated['phone'] ?? '')) ?: trim((string) ($settings->whatsapp_phone_number ?? $settings->phone ?? ''));
        $phone = $dispatchService->normalizePhone($rawPhone);

        if (strlen($phone) < 10) {
            return response()->json([
                'success' => false,
                'message' => 'Informe um número de WhatsApp válido com DDD (ex: 51999999999).',
            ], 422);
        }

        $storeName = $settings->store_name ?: 'Pedido Feito';
        $message = "Olá! Teste real da Pesquisa de Satisfação da *{$storeName}* ⭐\n\nDe *1 a 5*, qual nota você dá para o pedido de hoje? (Responda com um número de 1 a 5 e um comentário para ver aparecer em Relatórios → Qualidade.)";

        $result = $dispatchService->sendMessage(
            $phone,
            $message,
            $settings,
            'order-review-test-'.now()->timestamp
        );

        $review = OrderReview::create([
            'order_id' => null,
            'customer_id' => null,
            'customer_name' => 'Teste Manual',
            'customer_phone' => $phone,
            'source' => 'whatsapp',
            'sent_at' => now(),
        ]);

        $deliveryStatus = (string) ($result['status'] ?? 'simulated');
        $statusHint = $deliveryStatus === 'sent'
            ? "Pesquisa enviada no WhatsApp ({$phone})! Responda de 1 a 5 para testar a nota."
            : "Pesquisa registrada para {$phone} (canal WhatsApp em modo {$deliveryStatus} — pareie o QR Code em Configurações → Conexões para envio real).";

        return response()->json([
            'success' => true,
            'status' => $deliveryStatus,
            'message' => $statusHint,
            'review' => $review,
        ]);
    }

    public function markReviewResolved(OrderReview $review): JsonResponse
    {
        $activeTenantId = app(TenantContext::class)->id();
        if ($activeTenantId !== null && (string) $review->saas_tenant_id !== (string) $activeTenantId) {
            abort(404);
        }

        $review->update(['needs_human_attention' => false]);

        return response()->json(['success' => true, 'review' => $review->fresh()]);
    }

    public function downloadCustomersCsvTemplate(CustomerCsvImportService $csvService)
    {
        $content = $csvService->generateTemplateCsv();

        return response()->streamDownload(function () use ($content): void {
            echo $content;
        }, 'modelo_clientes_pedido_feito.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportCustomersCsv(CustomerCsvImportService $csvService)
    {
        $content = $csvService->exportCustomersCsv();
        $filename = 'clientes_'.now()->format('Y_m_d').'.csv';

        return response()->streamDownload(function () use ($content): void {
            echo $content;
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function previewCustomersCsv(Request $request, CustomerCsvImportService $csvService): JsonResponse
    {
        $request->validate([
            'csv_file' => ['nullable', 'file', 'mimes:csv,txt', 'max:51200'],
            'csv_text' => ['nullable', 'string', 'max:2000000'],
        ]);

        $raw = $request->hasFile('csv_file')
            ? (string) $request->file('csv_file')->get()
            : (string) $request->input('csv_text', '');

        if (trim($raw) === '') {
            return response()->json(['success' => false, 'message' => 'Envie um arquivo CSV válido ou cole o conteúdo.'], 422);
        }

        $preview = $csvService->parseAndValidate($raw);

        return response()->json(array_merge(['success' => true], $preview));
    }

    public function commitCustomersCsv(Request $request, CustomerCsvImportService $csvService): JsonResponse
    {
        $validated = $request->validate([
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.name' => ['nullable', 'string', 'max:150'],
            'rows.*.phone' => ['nullable', 'string', 'max:30'],
            'rows.*.cashback_brl' => ['nullable', 'numeric', 'min:0'],
            'rows.*.points' => ['nullable', 'integer', 'min:0'],
            'rows.*.orders_count' => ['nullable', 'integer', 'min:0'],
        ]);

        $summary = $csvService->commitValidatedRows($validated['rows']);

        return response()->json(array_merge(['success' => true], $summary));
    }
}

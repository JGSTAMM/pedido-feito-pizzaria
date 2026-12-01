<?php

namespace App\Application\Reports;

use App\Application\Printing\OrderItemClassifier;
use App\Models\Expense;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class BuildDailyReportAction
{
    private const WEEKDAYS_PT = [
        0 => 'Dom',
        1 => 'Seg',
        2 => 'Ter',
        3 => 'Qua',
        4 => 'Qui',
        5 => 'Sex',
        6 => 'Sáb',
    ];

    /**
     * Build the selected-day detailed report and 30-day daily summary table.
     * Pizza equivalence rule: 2 Broto pizzas = 1 whole pizza (Grande/Promo = 1.0, Broto = 0.5).
     *
     * @return array{
     *     selectedDate: string,
     *     selectedDay: array<string, mixed>,
     *     dailyHistory: array<int, array<string, mixed>>
     * }
     */
    public function execute(?string $dateParam = null, int $historyDays = 30): array
    {
        $selectedDate = $this->resolveSelectedDate($dateParam);
        $selectedDateStr = $selectedDate->toDateString();

        $dayOrders = Order::whereDate('created_at', $selectedDateStr)
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->with(['items.pizzaSize', 'items.product', 'items.flavors', 'payments', 'table'])
            ->orderByDesc('created_at')
            ->get();

        $previousDaysClosedHere = Order::whereDate('paid_at', $selectedDateStr)
            ->whereDate('created_at', '<', $selectedDateStr)
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->with(['items.pizzaSize', 'items.product', 'items.flavors', 'payments', 'table'])
            ->orderByDesc('paid_at')
            ->get();

        $dayExpenses = ((float) Expense::whereDate('expense_date', $selectedDateStr)->sum('amount')) / 100;

        $selectedDay = $this->buildSelectedDayPayload(
            $selectedDate,
            $dayOrders,
            $previousDaysClosedHere,
            $dayExpenses
        );

        $dailyHistory = $this->buildDailyHistory($historyDays);

        return [
            'selectedDate' => $selectedDateStr,
            'selectedDay' => $selectedDay,
            'dailyHistory' => $dailyHistory,
        ];
    }

    private function resolveSelectedDate(?string $dateParam): Carbon
    {
        if (! empty($dateParam) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateParam)) {
            try {
                return Carbon::createFromFormat('Y-m-d', $dateParam)->startOfDay();
            } catch (\Throwable) {
                // fallback below
            }
        }

        $latestOrderDate = Order::whereNotIn('status', ['cancelled', 'rejected'])
            ->latest('created_at')
            ->value('created_at');

        if ($latestOrderDate) {
            return Carbon::parse($latestOrderDate)->startOfDay();
        }

        return today();
    }

    /**
     * @param  Collection<int, Order>  $dayOrders
     * @param  Collection<int, Order>  $previousDaysClosedHere
     * @return array<string, mixed>
     */
    private function buildSelectedDayPayload(
        Carbon $selectedDate,
        Collection $dayOrders,
        Collection $previousDaysClosedHere,
        float $dayExpenses
    ): array {
        $pizzasGrande = 0;
        $pizzasBroto = 0;
        $pizzasPromo = 0;
        $drinksCount = 0;
        $mealOrdersCount = 0;
        $paidOrdersCount = 0;
        $unpaidOrdersCount = 0;

        $revenueSubtotalCents = 0;
        $serviceFeeCents = 0;
        $discountsCents = 0;
        $revenueNetCents = 0;
        $unpaidAmountCents = 0;

        $byChannel = [];
        $byPaymentMethod = [];
        $ordersPayload = [];

        foreach ($dayOrders as $order) {
            $classified = $this->classifyOrderItems($order);
            $grossCents = (int) $order->getRawOriginal('total_amount');
            $feeCents = (int) ($order->service_fee_amount ?? 0);
            $discCents = (int) ($order->discount_amount ?? 0);
            $netCents = max(0, $grossCents + $feeCents - $discCents);
            $isPaid = $order->paid_at !== null;

            $pizzasGrande += $classified['pizzas_grande'];
            $pizzasBroto += $classified['pizzas_broto'];
            $pizzasPromo += $classified['pizzas_promo'];
            $drinksCount += $classified['drinks_count'];

            if ($classified['has_meal']) {
                $mealOrdersCount++;
            }

            if ($isPaid) {
                $paidOrdersCount++;
                $revenueSubtotalCents += $grossCents;
                $serviceFeeCents += $feeCents;
                $discountsCents += $discCents;
                $revenueNetCents += $netCents;

                foreach ($order->payments as $payment) {
                    $methodKey = (string) $payment->method;
                    $byPaymentMethod[$methodKey] = round(($byPaymentMethod[$methodKey] ?? 0) + (float) $payment->amount, 2);
                }
            } else {
                $unpaidOrdersCount++;
                $unpaidAmountCents += $netCents;
            }

            $channel = (string) ($order->type ?: 'pickup');
            if ($channel === 'salon') {
                $channel = 'dine_in';
            }
            if (! isset($byChannel[$channel])) {
                $byChannel[$channel] = [
                    'channel' => $channel,
                    'orders_count' => 0,
                    'pizzas_grande' => 0,
                    'pizzas_broto' => 0,
                    'pizzas_promo' => 0,
                    'pizzas_equivalent' => 0.0,
                    'drinks_count' => 0,
                    'revenue_net' => 0.0,
                ];
            }
            if ($classified['has_meal']) {
                $byChannel[$channel]['orders_count']++;
            }
            $byChannel[$channel]['pizzas_grande'] += $classified['pizzas_grande'];
            $byChannel[$channel]['pizzas_broto'] += $classified['pizzas_broto'];
            $byChannel[$channel]['pizzas_promo'] += $classified['pizzas_promo'];
            $byChannel[$channel]['pizzas_equivalent'] = round(
                $byChannel[$channel]['pizzas_grande']
                + $byChannel[$channel]['pizzas_promo']
                + ($byChannel[$channel]['pizzas_broto'] / 2),
                1
            );
            $byChannel[$channel]['drinks_count'] += $classified['drinks_count'];
            if ($isPaid) {
                $byChannel[$channel]['revenue_net'] = round($byChannel[$channel]['revenue_net'] + ($netCents / 100), 2);
            }

            $ordersPayload[] = [
                'id' => $order->id,
                'short_code' => $order->short_code ?: strtoupper(substr((string) $order->id, 0, 5)),
                'time' => $order->created_at?->format('H:i') ?? '',
                'customer_name' => $order->customer_name ?? 'Cliente',
                'table_name' => $order->table?->name,
                'type' => $channel,
                'status' => $order->status,
                'is_paid' => $isPaid,
                'has_meal' => $classified['has_meal'],
                'pizzas_grande' => $classified['pizzas_grande'],
                'pizzas_broto' => $classified['pizzas_broto'],
                'pizzas_promo' => $classified['pizzas_promo'],
                'pizzas_equivalent' => $classified['pizzas_equivalent'],
                'drinks_count' => $classified['drinks_count'],
                'items_summary' => $classified['items_summary'],
                'service_fee' => round($feeCents / 100, 2),
                'discount' => round($discCents / 100, 2),
                'net_total' => round($netCents / 100, 2),
                'payments' => $order->payments->map(fn ($p) => [
                    'method' => (string) $p->method,
                    'amount' => (float) $p->amount,
                ])->values()->all(),
            ];
        }

        $pizzasEquivalent = round($pizzasGrande + $pizzasPromo + ($pizzasBroto / 2), 1);
        $revenueNet = round($revenueNetCents / 100, 2);

        // Previous days' tables/orders closed on this selected date
        $prevGrande = 0;
        $prevBroto = 0;
        $prevPromo = 0;
        $prevNetCents = 0;
        $prevOrders = [];

        foreach ($previousDaysClosedHere as $prevOrder) {
            $classified = $this->classifyOrderItems($prevOrder);
            $netCents = max(
                0,
                (int) $prevOrder->getRawOriginal('total_amount')
                + (int) ($prevOrder->service_fee_amount ?? 0)
                - (int) ($prevOrder->discount_amount ?? 0)
            );
            $prevGrande += $classified['pizzas_grande'];
            $prevBroto += $classified['pizzas_broto'];
            $prevPromo += $classified['pizzas_promo'];
            $prevNetCents += $netCents;

            $prevOrders[] = [
                'short_code' => $prevOrder->short_code ?: strtoupper(substr((string) $prevOrder->id, 0, 5)),
                'origin_date' => $prevOrder->created_at?->format('d/m/Y H:i'),
                'paid_time' => $prevOrder->paid_at?->format('H:i'),
                'customer_name' => $prevOrder->customer_name ?? 'Cliente',
                'table_name' => $prevOrder->table?->name,
                'pizzas_equivalent' => $classified['pizzas_equivalent'],
                'items_summary' => $classified['items_summary'],
                'net_total' => round($netCents / 100, 2),
            ];
        }

        return [
            'date' => $selectedDate->toDateString(),
            'date_label' => $selectedDate->format('d/m/Y'),
            'weekday' => self::WEEKDAYS_PT[$selectedDate->dayOfWeek] ?? '',
            'orders_count' => $mealOrdersCount,
            'total_rows_count' => $dayOrders->count(),
            'paid_orders_count' => $paidOrdersCount,
            'unpaid_orders_count' => $unpaidOrdersCount,
            'pizzas_grande' => $pizzasGrande,
            'pizzas_broto' => $pizzasBroto,
            'pizzas_promo' => $pizzasPromo,
            'pizzas_total_units' => $pizzasGrande + $pizzasBroto + $pizzasPromo,
            'pizzas_equivalent' => $pizzasEquivalent,
            'drinks_count' => $drinksCount,
            'revenue_subtotal' => round($revenueSubtotalCents / 100, 2),
            'service_fee' => round($serviceFeeCents / 100, 2),
            'discounts' => round($discountsCents / 100, 2),
            'revenue_net' => $revenueNet,
            'unpaid_amount' => round($unpaidAmountCents / 100, 2),
            'expenses' => round($dayExpenses, 2),
            'net_profit' => round($revenueNet - $dayExpenses, 2),
            'by_channel' => array_values($byChannel),
            'by_payment_method' => $byPaymentMethod,
            'previous_days_closed_here' => [
                'count' => count($prevOrders),
                'pizzas_equivalent' => round($prevGrande + $prevPromo + ($prevBroto / 2), 1),
                'revenue_net' => round($prevNetCents / 100, 2),
                'orders' => $prevOrders,
            ],
            'orders' => $ordersPayload,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildDailyHistory(int $historyDays): array
    {
        $since = now()->subDays($historyDays)->startOfDay();

        $orders = Order::where('created_at', '>=', $since)
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->with(['items.pizzaSize', 'items.product'])
            ->get();

        $expensesByDate = Expense::where('expense_date', '>=', $since->toDateString())
            ->get()
            ->groupBy(fn ($e) => Carbon::parse($e->expense_date)->toDateString())
            ->map(fn ($group) => round($group->sum(fn ($e) => (int) $e->getRawOriginal('amount')) / 100, 2));

        $grouped = [];

        foreach ($orders as $order) {
            $dateKey = $order->created_at->toDateString();
            if (! isset($grouped[$dateKey])) {
                $carbon = Carbon::createFromFormat('Y-m-d', $dateKey);
                $grouped[$dateKey] = [
                    'date' => $dateKey,
                    'date_label' => $carbon->format('d/m/Y'),
                    'weekday' => self::WEEKDAYS_PT[$carbon->dayOfWeek] ?? '',
                    'orders_count' => 0,
                    'pizzas_grande' => 0,
                    'pizzas_broto' => 0,
                    'pizzas_promo' => 0,
                    'pizzas_equivalent' => 0.0,
                    'drinks_count' => 0,
                    'revenue_net_cents' => 0,
                ];
            }

            $classified = $this->classifyOrderItems($order);
            if ($classified['has_meal']) {
                $grouped[$dateKey]['orders_count']++;
            }
            $grouped[$dateKey]['pizzas_grande'] += $classified['pizzas_grande'];
            $grouped[$dateKey]['pizzas_broto'] += $classified['pizzas_broto'];
            $grouped[$dateKey]['pizzas_promo'] += $classified['pizzas_promo'];
            $grouped[$dateKey]['drinks_count'] += $classified['drinks_count'];

            if ($order->paid_at !== null) {
                $netCents = max(
                    0,
                    (int) $order->getRawOriginal('total_amount')
                    + (int) ($order->service_fee_amount ?? 0)
                    - (int) ($order->discount_amount ?? 0)
                );
                $grouped[$dateKey]['revenue_net_cents'] += $netCents;
            }
        }

        foreach ($expensesByDate as $dateKey => $expVal) {
            if (! isset($grouped[$dateKey])) {
                $carbon = Carbon::createFromFormat('Y-m-d', $dateKey);
                $grouped[$dateKey] = [
                    'date' => $dateKey,
                    'date_label' => $carbon->format('d/m/Y'),
                    'weekday' => self::WEEKDAYS_PT[$carbon->dayOfWeek] ?? '',
                    'orders_count' => 0,
                    'pizzas_grande' => 0,
                    'pizzas_broto' => 0,
                    'pizzas_promo' => 0,
                    'pizzas_equivalent' => 0.0,
                    'drinks_count' => 0,
                    'revenue_net_cents' => 0,
                ];
            }
        }

        krsort($grouped);

        $history = [];
        foreach ($grouped as $dateKey => $row) {
            $rev = round($row['revenue_net_cents'] / 100, 2);
            $exp = (float) ($expensesByDate[$dateKey] ?? 0.0);
            $equiv = round($row['pizzas_grande'] + $row['pizzas_promo'] + ($row['pizzas_broto'] / 2), 1);

            $history[] = [
                'date' => $row['date'],
                'date_label' => $row['date_label'],
                'weekday' => $row['weekday'],
                'orders_count' => $row['orders_count'],
                'pizzas_grande' => $row['pizzas_grande'],
                'pizzas_broto' => $row['pizzas_broto'],
                'pizzas_promo' => $row['pizzas_promo'],
                'pizzas_equivalent' => $equiv,
                'drinks_count' => $row['drinks_count'],
                'revenue_net' => $rev,
                'expenses' => $exp,
                'net_profit' => round($rev - $exp, 2),
            ];
        }

        return $history;
    }

    /**
     * @return array{
     *     pizzas_grande: int,
     *     pizzas_broto: int,
     *     pizzas_promo: int,
     *     pizzas_equivalent: float,
     *     drinks_count: int,
     *     has_meal: bool,
     *     items_summary: array<int, string>
     * }
     */
    public function classifyOrderItems(Order $order): array
    {
        $grande = 0;
        $broto = 0;
        $promo = 0;
        $drinks = 0;
        $hasMeal = false;
        $summary = [];

        foreach ($order->items as $item) {
            $qty = max(1, (int) $item->quantity);
            $isPizza = in_array($item->type, ['pizza', 'pizza_custom', 'pizza_flavor'], true)
                || $item->pizza_size_id !== null;

            if ($isPizza) {
                $hasMeal = true;
                $sizeName = (string) ($item->pizzaSize?->name ?? '');
                $isBroto = (bool) ($item->pizzaSize?->is_special_broto_rule)
                    || str_contains(mb_strtolower($sizeName), 'broto');

                if ($isBroto) {
                    $broto += $qty;
                } else {
                    $grande += $qty;
                }

                $flavors = $item->relationLoaded('flavors')
                    ? $item->flavors->pluck('name')->filter()->join(', ')
                    : '';
                $label = 'Pizza '.($sizeName ?: 'Custom').($flavors !== '' ? " ({$flavors})" : '');
                $summary[] = "{$qty}x {$label}";

                continue;
            }

            $productName = (string) ($item->product?->name ?? $item->description ?? 'Item');
            $category = (string) ($item->product?->category ?? '');
            $isBeverage = OrderItemClassifier::isBeverage(false, $category, $productName, $item->description);

            if ($isBeverage) {
                $drinks += $qty;
            } else {
                $hasMeal = true;
                $lowerName = mb_strtolower($productName);
                $lowerCat = mb_strtolower($category);
                if (str_contains($lowerName, 'pizza') || str_contains($lowerCat, 'promo')) {
                    $promo += $qty;
                }
            }

            $summary[] = "{$qty}x {$productName}";
        }

        return [
            'pizzas_grande' => $grande,
            'pizzas_broto' => $broto,
            'pizzas_promo' => $promo,
            'pizzas_equivalent' => round($grande + $promo + ($broto / 2), 1),
            'drinks_count' => $drinks,
            'has_meal' => $hasMeal,
            'items_summary' => $summary,
        ];
    }
}

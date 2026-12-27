<?php

namespace App\Http\Controllers;

use App\Application\Orders\CreateCounterOrderAction;
use App\Application\Orders\OrderActionException;
use App\Application\Printing\OrderItemClassifier;
use App\Application\Printing\OrderPrintPresenter;
use App\Models\CashRegister;
use App\Models\Order;
use App\Models\PizzaFlavor;
use App\Models\PizzaSize;
use App\Models\Product;
use App\Models\Table;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class WaiterController extends Controller
{
    public function __construct(
        private readonly CreateCounterOrderAction $createCounterOrderAction,
    ) {}

    public function index(): Response
    {
        $tables = Table::with(['activeOrders.items.product', 'activeOrders.items.pizzaSize', 'activeOrders.items.flavors', 'activeOrders.payments'])
            ->get()
            ->map(function ($table) {
                /** @var Table $table */
                $activeOrders = $table->activeOrders;
                $hasActive = $activeOrders->isNotEmpty();

                $resolveOrderPaidAmount = static function (Order $order): float {
                    $orderNet = max(0.0, round((float) $order->total_amount - ((float) ($order->discount_amount ?? 0) / 100), 2));
                    $recorded = round((float) $order->payments->sum(fn ($p) => (float) $p->amount), 2);
                    if ($recorded > 0) {
                        return min($orderNet, $recorded);
                    }
                    if ($order->paid_at !== null || $order->online_payment_status === Order::ONLINE_PAYMENT_APPROVED) {
                        return $orderNet;
                    }

                    return 0.0;
                };

                return [
                    'id' => $table->id,
                    'name' => $table->name,
                    'status' => ($hasActive || $table->status === 'occupied') ? 'occupied' : 'free',
                    'seats' => $table->capacity ?? 4,
                    'active_orders' => $activeOrders->map(function ($order) use ($resolveOrderPaidAmount) {
                        $orderTotal = (float) $order->total_amount;
                        $paidAmount = $resolveOrderPaidAmount($order);
                        $remainingAmount = max(0.0, round($orderTotal - $paidAmount, 2));

                        return [
                            'id' => $order->id,
                            'short_code' => $order->short_code,
                            'status' => $order->status,
                            'total' => $orderTotal,
                            'paid_amount' => $paidAmount,
                            'remaining_amount' => $remainingAmount,
                            'is_paid' => $paidAmount > 0 && $remainingAmount <= 0.01,
                            'notes' => $order->notes,
                            'elapsed_minutes' => (int) $order->created_at->diffInMinutes(now()),
                            'items' => $order->items->map(function ($item) {
                                $isPizza = in_array($item->type, ['pizza', 'pizza_custom'], true)
                                    || $item->pizzaSize !== null
                                    || $item->flavors->isNotEmpty();
                                $name = $isPizza
                                    ? ($item->description ?: ($item->pizzaSize?->name ? "Pizza {$item->pizzaSize->name}" : 'Pizza'))
                                    : ($item->description ?? $item->product?->name ?? 'Item');

                                return [
                                    'id' => $item->id,
                                    'quantity' => $item->quantity,
                                    'name' => $name,
                                    'price' => (float) $item->unit_price,
                                    'unit_price' => (float) $item->unit_price,
                                    'subtotal' => (float) $item->subtotal,
                                    'type' => $item->type ?? 'product',
                                    'is_pizza' => $isPizza,
                                    'size_name' => $isPizza ? ($item->pizzaSize?->name ?? null) : null,
                                    'flavor_names' => $isPizza ? $item->flavors->pluck('name')->values()->toArray() : [],
                                    'notes' => $item->notes ?? null,
                                ];
                            })->values()->toArray(),
                        ];
                    })->values()->toArray(),
                    // Consolidate for backward compatibility in the grid and ReceiptPrint
                    'active_order' => $hasActive ? [
                        'id' => $activeOrders->first()->id,
                        'table_id' => $table->id,
                        'table_name' => $table->name,
                        'short_code' => $activeOrders->first()->short_code,
                        'total' => (float) $activeOrders->sum('total_amount'),
                        'elapsed_minutes' => (int) $activeOrders->first()->created_at->diffInMinutes(now()),
                        'items' => $activeOrders->flatMap(function ($order) {
                            return $order->items->map(function ($item) {
                                $isPizza = in_array($item->type, ['pizza', 'pizza_custom'], true)
                                    || $item->pizzaSize !== null
                                    || $item->flavors->isNotEmpty();
                                $name = $isPizza
                                    ? ($item->description ?: ($item->pizzaSize?->name ? "Pizza {$item->pizzaSize->name}" : 'Pizza'))
                                    : ($item->description ?? $item->product?->name ?? 'Item');

                                return [
                                    'id' => $item->id,
                                    'quantity' => $item->quantity,
                                    'name' => $name,
                                    'price' => (float) $item->unit_price, // Needed for ReceiptPrint
                                    'unit_price' => (float) $item->unit_price,
                                    'subtotal' => (float) $item->subtotal,
                                    'type' => $item->type ?? 'product',
                                    'is_pizza' => $isPizza,
                                    'size_name' => $isPizza ? ($item->pizzaSize?->name ?? null) : null,
                                    'flavor_names' => $isPizza ? $item->flavors->pluck('name')->values()->toArray() : [],
                                    'notes' => $item->notes ?? null,
                                ];
                            });
                        })->values()->toArray(),
                    ] : null,
                ];
            })->values();

        $stats = [
            'total' => $tables->count(),
            'free' => $tables->where('status', 'free')->count(),
            'occupied' => $tables->where('status', 'occupied')->count(),
        ];

        return Inertia::render('Waiter/Index', [
            'tables' => $tables,
            'stats' => $stats,
            ...$this->loadCatalogData(posOnly: false),
            'userName' => Auth::user()?->name ?? 'Garçom',
        ]);
    }

    public function counter(): Response
    {
        $cashRegisterOpen = CashRegister::where('status', 'open')->exists();

        return Inertia::render('Waiter/Counter', [
            ...$this->loadCatalogData(posOnly: true),
            'cashRegisterOpen' => $cashRegisterOpen,
            'userName' => Auth::user()?->name ?? 'Garçom',
        ]);
    }

    public function storeCounterOrder(Request $request)
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1|max:50',
            'items.*.id' => 'nullable|string',
            'items.*.type' => 'required|in:product,pizza_flavor,pizza_custom',
            'items.*.quantity' => 'required|integer|min:1|max:50',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.size_id' => 'required_if:items.*.type,pizza_custom|nullable|uuid|exists:pizza_sizes,id',
            'items.*.flavor_ids' => 'required_if:items.*.type,pizza_custom|nullable|array|min:1',
            'items.*.flavor_ids.*' => 'uuid|exists:pizza_flavors,id',
            'items.*.border_id' => 'nullable|uuid|exists:products,id',
            'items.*.observation' => 'nullable|string|max:500',
            'items.*.selected_complements' => 'nullable|array|max:50',
            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'nullable|string|max:20',
            'pay_now' => 'required|boolean',
            'payments' => 'required_if:pay_now,true|array',
            'payments.*.method' => 'required_with:payments|string|in:dinheiro,pix,credito,debito',
            'payments.*.amount' => 'required_with:payments|numeric|min:0.01',
        ]);

        try {
            $payNow = (bool) $validated['pay_now'];
            $order = $this->createCounterOrderAction->execute($validated, $request->user(), $payNow);

            $statusLabel = $payNow ? 'pago na hora' : 'enviado para pagamento no caixa';

            return redirect()->back()->with(
                'success',
                "Pedido Balcão #{$order->short_code} lançado ({$statusLabel})!"
            );
        } catch (OrderActionException $exception) {
            return redirect()->back()->with('error', $exception->getMessage());
        } catch (\Throwable $e) {
            Log::error('Error creating counter order from waiter app', [
                'exception' => $e,
                'user_id' => Auth::id(),
            ]);

            return redirect()->back()->with('error', __('common.error.unexpected'));
        }
    }

    public function orders()
    {
        $user = Auth::user();
        $orders = Order::where(function ($query) {
            $query->whereIn('status', ['pending', 'preparing', 'ready'])
                ->orWhere(function ($sub) {
                    $sub->where('type', 'pickup')
                        ->whereNull('paid_at')
                        ->whereNotIn('status', ['cancelled', 'rejected', 'completed']);
                });
        })
            ->with(['items.product', 'items.pizzaSize', 'items.flavors', 'table'])
            ->orderByDesc('created_at')
            ->get()
            ->map(function ($o) {
                $gross = (float) $o->total_amount;
                $serviceFee = round(($o->service_fee_amount ?? 0) / 100, 2);
                $discount = round(($o->discount_amount ?? 0) / 100, 2);

                return [
                    'id' => $o->id,
                    'short_code' => $o->short_code,
                    'status' => $o->status,
                    'type' => $o->type,
                    'is_paid' => $o->paid_at !== null,
                    'customer_name' => $o->customer_name ?? 'Cliente',
                    'total' => max(0.0, round($gross + $serviceFee - $discount, 2)),
                    'discount_amount' => $discount,
                    'table_id' => $o->table_id,
                    'table_name' => OrderPrintPresenter::resolveUiLabel($o),
                    'created_at' => $o->created_at->format('H:i'),
                    'elapsed_minutes' => (int) $o->created_at->diffInMinutes(now()),
                    'items_count' => $o->items->sum('quantity'),
                    'notes' => $o->notes,
                    'items' => $o->items->map(function ($item) {
                        $isPizza = in_array($item->type, ['pizza', 'pizza_custom'], true) || $item->pizzaSize !== null || $item->flavors->isNotEmpty();
                        $sizeName = $item->pizzaSize?->name;
                        $flavors = $item->flavors;
                        $flavorCount = $flavors->count();
                        $name = $item->product
                            ? $item->product->name
                            : ($sizeName
                                ? 'Pizza '.$sizeName.($flavorCount > 0 ? ' ('.$flavors->pluck('name')->join(', ').')' : '')
                                : ($item->description ?: 'Item Customizado'));

                        return [
                            'id' => $item->id,
                            'quantity' => $item->quantity,
                            'name' => $name,
                            'total_price' => (float) $item->subtotal,
                            'notes' => OrderItemClassifier::cleanNotes(
                                rawCustom: $item->description,
                                rawNotes: $item->notes,
                                itemName: $item->product?->name,
                                productName: $item->product?->name,
                                isPizza: $isPizza,
                                sizeName: $sizeName
                            ),
                            'flavors_detail' => $flavors->map(fn ($f) => [
                                'name' => $f->name,
                                'ingredients' => $f->ingredients,
                                'fraction' => $flavorCount > 1 ? "1/{$flavorCount}" : '1/1',
                            ])->values()->all(),
                        ];
                    })->values()->all(),
                ];
            });

        return Inertia::render('Waiter/Orders', [
            'orders' => $orders,
            'userName' => $user->name ?? 'Garçom',
        ]);
    }

    public function profile()
    {
        $user = Auth::user();

        return Inertia::render('Waiter/Profile', [
            'user' => [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role ?? 'waiter',
                'created_at' => $user->created_at?->format('d/m/Y'),
            ],
        ]);
    }

    /**
     * Load shared product/pizza catalog props for Waiter tables and counter sales.
     *
     * @return array<string, mixed>
     */
    private function loadCatalogData(bool $posOnly): array
    {
        $productQuery = Product::whereNotIn('category', ['Arquivo', 'arquivo', 'Extras', 'extras'])
            ->with(['complementGroups' => fn ($q) => $q->where('status', 'active')->with(['options' => fn ($oq) => $oq->where('is_active', true)])])
            ->orderBy('name');

        $categoryQuery = Product::select('category')
            ->distinct()
            ->whereNotIn('category', ['Arquivo', 'arquivo', 'Extras', 'extras']);

        if ($posOnly) {
            $productQuery->where('is_active_pos', true);
            $categoryQuery->where('is_active_pos', true);
        }

        $products = $productQuery->get()->map(fn ($p) => [
            'id' => $p->id,
            'name' => $p->name,
            'price' => (float) ($p->promotional_price > 0 && $p->promotional_price < $p->price ? $p->promotional_price : $p->price),
            'category' => $p->category,
            'image_url' => $p->image_url,
            'variations' => $p->variations,
            'track_stock' => (bool) ($p->track_stock ?? false),
            'stock_quantity' => $p->stock_quantity !== null ? (int) $p->stock_quantity : null,
            'is_out_of_stock' => (bool) ($p->is_out_of_stock ?? false),
            'complement_groups' => $p->complementGroups->map(fn ($g) => [
                'id' => $g->id,
                'title' => $g->title,
                'selection_type' => $g->selection_type,
                'min_qty' => (int) $g->min_qty,
                'max_qty' => (int) $g->max_qty,
                'options' => $g->options->map(fn ($o) => [
                    'id' => $o->id,
                    'name' => $o->name,
                    'description' => $o->description,
                    'price' => (float) $o->price,
                    'image_url' => $o->image_url,
                    'pdv_code' => $o->pdv_code,
                    'max_qty_per_option' => $o->max_qty_per_option,
                ])->values()->all(),
            ])->values()->all(),
            'type' => 'product',
        ]);

        $pizzaFlavors = PizzaFlavor::orderBy('name')
            ->get()
            ->map(fn (PizzaFlavor $flavor) => $flavor->toStaffBuilderArray());

        $categories = $categoryQuery->pluck('category')->toArray();
        array_unshift($categories, 'Pizzas');

        $pizzaSizes = PizzaSize::orderBy('id')->get()->map(fn ($s) => [
            'id' => $s->id,
            'name' => $s->name,
            'slices' => $s->slices,
            'max_flavors' => $s->max_flavors,
            'is_broto' => (bool) $s->is_special_broto_rule,
        ]);

        $borderOptions = Product::where('category', 'Extras')
            ->where('name', 'like', '%Borda%')
            ->orderBy('price')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'price' => (float) $p->price,
            ]);

        return [
            'products' => $products,
            'pizzaFlavors' => $pizzaFlavors,
            'pizzaSizes' => $pizzaSizes,
            'categories' => $categories,
            'borderOptions' => $borderOptions,
        ];
    }
}

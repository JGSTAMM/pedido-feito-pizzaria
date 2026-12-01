<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Expense;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PizzaSize;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DailyReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        StoreSetting::create([
            'store_name' => 'Sr. & Sra. Lucchese Pizzaria',
            'is_open' => true,
        ]);

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->register = CashRegister::create([
            'user_id' => $this->admin->id,
            'opening_balance' => 100.00,
            'opened_at' => now(),
            'status' => 'open',
        ]);
    }

    public function test_daily_report_computes_pizza_equivalence_two_broto_equals_one_whole_and_tracks_previous_day_tables(): void
    {
        $grande = PizzaSize::create(['name' => 'Grande', 'slices' => 8, 'max_flavors' => 3, 'is_special_broto_rule' => false]);
        $broto = PizzaSize::create(['name' => 'Broto', 'slices' => 4, 'max_flavors' => 2, 'is_special_broto_rule' => true]);

        $soda = Product::factory()->create(['name' => 'Refrigerante 2L', 'category' => 'Bebidas', 'price' => 15.00]);
        $pizzaDia = Product::factory()->create(['name' => 'Pizza do Dia', 'category' => 'Promoções', 'price' => 70.00]);
        $table1 = Table::create(['name' => 'Mesa 1', 'capacity' => 4, 'status' => 'available']);

        // Order created on 2026-11-28: 2 Grandes + 2 Brotos (= 3 equivalent) + 2 sodas
        $order28 = Order::create([
            'status' => Order::STATUS_COMPLETED,
            'type' => 'dine_in',
            'table_id' => $table1->id,
            'short_code' => 'DAY28',
            'total_amount' => 270.00,
            'service_fee_amount' => 2700,
            'discount_amount' => 700,
            'paid_at' => '2026-11-28 21:00:00',
            'cash_register_id' => $this->register->id,
            'user_id' => $this->admin->id,
        ]);
        $order28->forceFill(['created_at' => '2026-11-28 20:00:00'])->save();

        OrderItem::create(['order_id' => $order28->id, 'type' => 'pizza', 'pizza_size_id' => $grande->id, 'quantity' => 2, 'unit_price' => 80.00, 'subtotal' => 160.00]);
        OrderItem::create(['order_id' => $order28->id, 'type' => 'pizza', 'pizza_size_id' => $broto->id, 'quantity' => 2, 'unit_price' => 40.00, 'subtotal' => 80.00]);
        OrderItem::create(['order_id' => $order28->id, 'type' => 'product', 'product_id' => $soda->id, 'quantity' => 2, 'unit_price' => 15.00, 'subtotal' => 30.00]);
        Payment::create(['order_id' => $order28->id, 'method' => 'pix_balcao', 'amount' => 290.00, 'paid_at' => '2026-11-28 21:00:00']);

        // Order created on 2026-11-27 (yesterday) with Pizza do Dia, paid on 2026-11-28
        $order27 = Order::create([
            'status' => Order::STATUS_COMPLETED,
            'type' => 'dine_in',
            'table_id' => $table1->id,
            'short_code' => 'DAY27',
            'total_amount' => 70.00,
            'paid_at' => '2026-11-28 18:30:00',
            'cash_register_id' => $this->register->id,
            'user_id' => $this->admin->id,
        ]);
        $order27->forceFill(['created_at' => '2026-11-27 22:00:00'])->save();
        OrderItem::create(['order_id' => $order27->id, 'type' => 'product', 'product_id' => $pizzaDia->id, 'quantity' => 1, 'unit_price' => 70.00, 'subtotal' => 70.00]);

        Expense::create([
            'description' => 'Gás cozinha',
            'amount' => 50.00,
            'category' => 'Operacional',
            'expense_date' => '2026-11-28',
        ]);

        $this->actingAs($this->admin)
            ->get('/reports?date=2026-11-28')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Reports/Index')
                ->where('selectedDate', '2026-11-28')
                ->where('selectedDay.pizzas_grande', 2)
                ->where('selectedDay.pizzas_broto', 2)
                ->where('selectedDay.pizzas_equivalent', 3)
                ->where('selectedDay.drinks_count', 2)
                ->where('selectedDay.orders_count', 1)
                ->where('selectedDay.revenue_net', 290)
                ->where('selectedDay.expenses', 50)
                ->where('selectedDay.net_profit', 240)
                ->where('selectedDay.previous_days_closed_here.count', 1)
                ->where('selectedDay.previous_days_closed_here.pizzas_equivalent', 1)
                ->where('selectedDay.previous_days_closed_here.revenue_net', 70)
            );

        $csvResp = $this->actingAs($this->admin)
            ->get('/reports/export?date=2026-11-28');

        $csvResp->assertOk();
        $content = $csvResp->streamedContent();
        $this->assertStringContainsString('28/11/2026', $content);
        $this->assertStringContainsString('#DAY28', $content);
    }
}

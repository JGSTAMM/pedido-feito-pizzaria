<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Order;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrdersKanbanShiftFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        StoreSetting::create([
            'store_name' => 'Pedido Feito',
            'is_open' => true,
        ]);

        $this->admin = User::factory()->create([
            'role' => 'admin',
        ]);
    }

    public function test_kanban_marks_prior_shift_finished_orders_outside_current_shift_when_new_register_is_open(): void
    {
        $oldRegister = CashRegister::create([
            'user_id' => $this->admin->id,
            'opening_balance' => 100.00,
            'opened_at' => now()->subDays(6),
            'closed_at' => now()->subDays(5),
            'status' => 'closed',
        ]);

        $oldCompleted = Order::create([
            'status' => Order::STATUS_COMPLETED,
            'type' => 'salon',
            'short_code' => 'OLD6D',
            'customer_name' => 'Mesa Antiga',
            'total_amount' => 95.00,
            'cash_register_id' => $oldRegister->id,
            'paid_at' => now()->subDays(6),
            'user_id' => $this->admin->id,
        ]);
        Order::withoutTimestamps(function () use ($oldCompleted) {
            $oldCompleted->forceFill(['updated_at' => now()->subDays(6)])->save();
        });

        $openRegister = CashRegister::create([
            'user_id' => $this->admin->id,
            'opening_balance' => 150.00,
            'opened_at' => now()->subMinutes(15),
            'status' => 'open',
        ]);

        $currentCompleted = Order::create([
            'status' => Order::STATUS_COMPLETED,
            'type' => 'pickup',
            'short_code' => 'CUR1T',
            'customer_name' => 'Cliente Turno Atual',
            'total_amount' => 68.00,
            'cash_register_id' => $openRegister->id,
            'paid_at' => now()->subMinutes(2),
            'user_id' => $this->admin->id,
        ]);

        $activePending = Order::create([
            'status' => Order::STATUS_PENDING,
            'type' => 'delivery',
            'short_code' => 'ACT99',
            'customer_name' => 'Pedido Ativo',
            'total_amount' => 54.00,
            'user_id' => $this->admin->id,
        ]);
        Order::withoutTimestamps(function () use ($activePending) {
            $activePending->forceFill(['updated_at' => now()->subHours(12)])->save();
        });

        $this->actingAs($this->admin)
            ->get('/orders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders/Index')
                ->has('orders.data', 3)
                ->where('orders.data.0.short_code', 'ACT99')
                ->where('orders.data.0.is_current_shift', true)
                ->where('orders.data.1.short_code', 'CUR1T')
                ->where('orders.data.1.is_current_shift', true)
                ->where('orders.data.2.short_code', 'OLD6D')
                ->where('orders.data.2.is_current_shift', false)
            );
    }

    public function test_kanban_resets_finished_orders_immediately_after_register_closes_today(): void
    {
        $closedToday = CashRegister::create([
            'user_id' => $this->admin->id,
            'opening_balance' => 100.00,
            'opened_at' => now()->subHours(4),
            'closed_at' => now()->subMinutes(5),
            'status' => 'closed',
        ]);

        Order::create([
            'status' => Order::STATUS_DELIVERED,
            'type' => 'delivery',
            'short_code' => 'CLSD1',
            'customer_name' => 'Turno Encerrado',
            'total_amount' => 82.00,
            'cash_register_id' => $closedToday->id,
            'paid_at' => now()->subMinutes(5),
            'user_id' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->get('/orders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders/Index')
                ->has('orders.data', 1)
                ->where('orders.data.0.short_code', 'CLSD1')
                ->where('orders.data.0.is_current_shift', false)
            );
    }

    public function test_kanban_keeps_todays_finished_orders_when_no_register_exists(): void
    {
        $todayOrder = Order::create([
            'status' => Order::STATUS_DELIVERED,
            'type' => 'pickup',
            'short_code' => 'TDY01',
            'customer_name' => 'Hoje Sem Caixa',
            'total_amount' => 45.00,
            'paid_at' => now()->subMinutes(10),
            'user_id' => $this->admin->id,
        ]);

        $yesterdayOrder = Order::create([
            'status' => Order::STATUS_COMPLETED,
            'type' => 'pickup',
            'short_code' => 'YST01',
            'customer_name' => 'Ontem Sem Caixa',
            'total_amount' => 40.00,
            'paid_at' => now()->subDay(),
            'user_id' => $this->admin->id,
        ]);
        Order::withoutTimestamps(function () use ($yesterdayOrder) {
            $yesterdayOrder->forceFill([
                'created_at' => now()->subDay(),
                'updated_at' => now()->subDay(),
            ])->save();
        });

        $this->actingAs($this->admin)
            ->get('/orders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders/Index')
                ->has('orders.data', 2)
                ->where('orders.data.0.short_code', 'TDY01')
                ->where('orders.data.0.is_current_shift', true)
                ->where('orders.data.1.short_code', 'YST01')
                ->where('orders.data.1.is_current_shift', false)
            );
    }
}

<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PizzaFlavor;
use App\Models\PizzaSize;
use App\Models\PrintJob;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\Table;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RepeatedPizzaFlavorTest extends TestCase
{
    use RefreshDatabase;

    private function bootFixture(): array
    {
        $plan = SaasPlan::firstOrCreate(
            ['slug' => 'pro-repeat'],
            ['name' => 'Pro Repeat', 'monthly_price' => 199.90, 'is_active' => true]
        );

        $tenant = SaasTenant::create([
            'saas_plan_id' => $plan->id,
            'restaurant_name' => 'Pizzaria Repete Sabor',
            'slug' => 'pizzaria-repete-sabor',
            'owner_name' => 'Dono Teste',
            'owner_email' => 'repete@example.com',
            'owner_phone' => '51999990001',
            'subscription_status' => 'active',
            'monthly_fee' => 199.90,
            'is_internal_hq' => false,
        ]);

        app(TenantContext::class)->set($tenant);

        $waiter = User::factory()->create([
            'role' => 'admin',
            'saas_tenant_id' => $tenant->id,
        ]);

        CashRegister::create([
            'saas_tenant_id' => $tenant->id,
            'user_id' => $waiter->id,
            'status' => 'open',
            'opening_balance' => 100.00,
            'opened_at' => now(),
        ]);

        StoreSetting::create([
            'saas_tenant_id' => $tenant->id,
            'store_name' => 'Pizzaria Repete Sabor',
            'is_open' => true,
            'opening_hours' => [
                'sunday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'monday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'tuesday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'wednesday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'thursday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'friday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'saturday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
            ],
        ]);

        $size = PizzaSize::create([
            'saas_tenant_id' => $tenant->id,
            'name' => 'Grande',
            'slices' => 12,
            'max_flavors' => 3,
            'is_special_broto_rule' => false,
        ]);

        $calabresa = PizzaFlavor::create([
            'saas_tenant_id' => $tenant->id,
            'name' => 'Calabresa',
            'base_price' => 75.00,
            'is_active_delivery' => true,
            'is_active_pos' => true,
            'show_on_digital_menu' => true,
        ]);

        $mussarela = PizzaFlavor::create([
            'saas_tenant_id' => $tenant->id,
            'name' => 'Mussarela',
            'base_price' => 80.00,
            'is_active_delivery' => true,
            'is_active_pos' => true,
            'show_on_digital_menu' => true,
        ]);

        $table = Table::create([
            'saas_tenant_id' => $tenant->id,
            'name' => 'Mesa 5',
            'status' => 'free',
        ]);

        return [$tenant, $waiter, $size, $calabresa, $mussarela, $table];
    }

    public function test_waiter_floor_add_items_persists_repeated_flavors_for_two_thirds_pizza(): void
    {
        [, $waiter, $size, $calabresa, $mussarela, $table] = $this->bootFixture();

        $res = $this->actingAs($waiter)->postJson("/floor/{$table->id}/add-items", [
            'items' => [
                [
                    'type' => 'pizza_custom',
                    'size_id' => $size->id,
                    'flavor_ids' => [$calabresa->id, $calabresa->id, $mussarela->id],
                    'quantity' => 1,
                    'price' => 80.00,
                ],
            ],
        ]);

        $res->assertStatus(302);

        $item = OrderItem::with('flavors')->firstOrFail();
        $this->assertEquals(80.00, (float) $item->unit_price);
        $this->assertCount(3, $item->flavors);
        $this->assertSame(['Calabresa', 'Calabresa', 'Mussarela'], $item->flavors->pluck('name')->all());

        $printJob = PrintJob::latest()->first();
        $this->assertNotNull($printJob);
        $this->assertSame(
            ['Calabresa', 'Calabresa', 'Mussarela'],
            $printJob->payload['items'][0]['flavor_names'] ?? null
        );
    }

    public function test_online_checkout_also_preserves_repeated_flavors_without_overwriting_pivot(): void
    {
        [$tenant, , $size, $calabresa, $mussarela] = $this->bootFixture();

        $res = $this->withHeader('X-Store-Slug', $tenant->slug)->postJson('/api/online-orders', [
            'customer_name' => 'João',
            'customer_phone' => '51999990022',
            'type' => 'pickup',
            'payment_method' => 'cash',
            'items' => [
                [
                    'type' => 'pizza',
                    'pizza_size_id' => $size->id,
                    'flavor_ids' => [$calabresa->id, $calabresa->id, $mussarela->id],
                    'quantity' => 1,
                ],
            ],
        ]);

        $res->assertStatus(201);

        $order = Order::with('items.flavors')->findOrFail($res->json('order_id'));
        $pizzaItem = $order->items->first();
        $this->assertNotNull($pizzaItem);
        $this->assertCount(3, $pizzaItem->flavors);
        $this->assertSame(['Calabresa', 'Calabresa', 'Mussarela'], $pizzaItem->flavors->pluck('name')->all());
    }
}

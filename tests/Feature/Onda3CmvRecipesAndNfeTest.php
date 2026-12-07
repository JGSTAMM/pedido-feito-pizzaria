<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\NfeImport;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PizzaFlavor;
use App\Models\PizzaSize;
use App\Models\Product;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\CmvRecipeService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class Onda3CmvRecipesAndNfeTest extends TestCase
{
    use RefreshDatabase;

    private SaasTenant $tenantA;

    private SaasTenant $tenantB;

    private User $adminA;

    private User $adminB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $plan = SaasPlan::create([
            'name' => 'Plano Único',
            'slug' => 'plano-unico',
            'monthly_price' => 120.00,
            'trial_days' => 15,
            'is_active' => true,
        ]);

        $this->tenantA = SaasTenant::create([
            'restaurant_name' => 'Pizzaria CMV Alpha',
            'slug' => 'cmv-alpha',
            'owner_name' => 'Ana',
            'owner_email' => 'ana@cmv.test',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120.00,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        $this->tenantB = SaasTenant::create([
            'restaurant_name' => 'Outro Beta',
            'slug' => 'cmv-beta',
            'owner_name' => 'Bruno',
            'owner_email' => 'bruno@cmv.test',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120.00,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        $this->adminA = User::factory()->create([
            'email' => 'ana@cmv.test',
            'role' => 'admin',
            'saas_tenant_id' => $this->tenantA->id,
            'is_active' => true,
        ]);

        $this->adminB = User::factory()->create([
            'email' => 'bruno@cmv.test',
            'role' => 'admin',
            'saas_tenant_id' => $this->tenantB->id,
            'is_active' => true,
        ]);

        StoreSetting::create([
            'saas_tenant_id' => $this->tenantA->id,
            'store_name' => 'Pizzaria CMV Alpha',
            'is_open' => true,
        ]);
    }

    public function test_purchased_prep_loss_prepared_cascade_and_unit_incompatibility_detection(): void
    {
        // Tomato: R$ 10.00/kg with 20% prep loss -> usable cost R$ 12.50/kg
        $this->actingAs($this->adminA)->postJson('/products/ingredients', [
            'name' => 'Tomate Italiano',
            'kind' => 'purchased',
            'unit' => 'kg',
            'unit_cost' => 10.00,
            'prep_loss_percent' => 20,
        ])->assertStatus(201);

        $tomato = Ingredient::withoutGlobalScopes()->where('saas_tenant_id', $this->tenantA->id)->firstOrFail();

        // Olive oil: R$ 40.00/l with 0% loss
        $this->actingAs($this->adminA)->postJson('/products/ingredients', [
            'name' => 'Azeite Extra Virgem',
            'kind' => 'purchased',
            'unit' => 'l',
            'unit_cost' => 40.00,
            'prep_loss_percent' => 0,
        ])->assertStatus(201);

        $oil = Ingredient::withoutGlobalScopes()->where('name', 'Azeite Extra Virgem')->firstOrFail();

        // Prepared Sauce: 2kg tomato (2 * 12.50 = R$ 25.00) + 250ml oil (0.25 * 40.00 = R$ 10.00) = R$ 35.00 yielding 2kg -> R$ 17.50/kg
        $prepRes = $this->actingAs($this->adminA)->postJson('/products/ingredients', [
            'name' => 'Molho da Casa',
            'kind' => 'prepared',
            'unit' => 'kg',
            'yield_quantity' => 2,
            'yield_unit' => 'kg',
            'sub_recipes' => [
                ['child_ingredient_id' => $tomato->id, 'quantity' => 2, 'unit' => 'kg'],
                ['child_ingredient_id' => $oil->id, 'quantity' => 250, 'unit' => 'ml'],
            ],
        ])->assertStatus(201);

        $sauce = Ingredient::withoutGlobalScopes()->findOrFail($prepRes->json('ingredient.id'));
        $this->assertSame(1750, $sauce->unit_cost_cents);

        // Cross-tenant isolation check
        $this->actingAs($this->adminB)
            ->deleteJson("/products/ingredients/{$sauce->id}")
            ->assertNotFound();

        $product = Product::create([
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Lasanha Bolonhesa',
            'category' => 'Massas',
            'price' => 50.00,
            'is_active_delivery' => true,
        ]);

        // Save valid recipe: 200g Molho da Casa (= 0.2 * 17.50 = R$ 3.50) + 50ml Azeite (= 0.05 * 40 = R$ 2.00) -> Total R$ 5.50
        $recipeRes = $this->actingAs($this->adminA)->postJson('/products/recipes', [
            'recipeable_type' => 'product',
            'recipeable_id' => $product->id,
            'items' => [
                ['ingredient_id' => $sauce->id, 'quantity' => 200, 'unit' => 'g'],
                ['ingredient_id' => $oil->id, 'quantity' => 50, 'unit' => 'ml'],
            ],
        ])->assertOk();

        $eval = $recipeRes->json('evaluation');
        $this->assertFalse($eval['has_unit_incompatibility']);
        $this->assertEquals(5.50, $eval['total_cost_brl']);
        $this->assertEquals(11.0, $eval['cmv_percent']);
        $this->assertEquals(44.50, $eval['margin_brl']);

        // Save incompatible recipe (ml used for kg ingredient) -> must flag error
        $badRes = $this->actingAs($this->adminA)->postJson('/products/recipes', [
            'recipeable_type' => 'product',
            'recipeable_id' => $product->id,
            'items' => [
                ['ingredient_id' => $sauce->id, 'quantity' => 100, 'unit' => 'ml'],
            ],
        ])->assertOk();

        $this->assertTrue($badRes->json('evaluation.has_unit_incompatibility'));
        $this->assertSame(1, $badRes->json('evaluation.incompatible_count'));
    }

    public function test_nfe_xml_import_updates_costs_cascades_prepared_and_blocks_xxe(): void
    {
        $cheese = Ingredient::create([
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Mussarela',
            'kind' => 'purchased',
            'unit' => 'kg',
            'unit_cost_cents' => 3000, // R$ 30/kg before NF-e
            'prep_loss_percent' => 0,
        ]);

        $mix = Ingredient::create([
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Mix Queijos',
            'kind' => 'prepared',
            'unit' => 'kg',
            'yield_quantity' => 1,
            'yield_unit' => 'kg',
        ]);
        $mix->subRecipes()->create([
            'saas_tenant_id' => $this->tenantA->id,
            'child_ingredient_id' => $cheese->id,
            'quantity' => 1,
            'unit' => 'kg',
        ]);

        // XXE security check
        $this->actingAs($this->adminA)->postJson('/products/nfe/preview', [
            'xml_content' => '<!DOCTYPE foo [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><NFe><infNFe/></NFe>',
        ])->assertStatus(422);

        $validXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<nfeProc xmlns="http://www.portalfiscal.inf.br/nfe">
  <NFe>
    <infNFe Id="NFe43261200012345000199550010000012341000012345">
      <ide><dhEmi>2026-12-07T10:15:00-03:00</dhEmi></ide>
      <emit><xNome>Laticínios Serra Ltda</xNome></emit>
      <det nItem="1">
        <prod>
          <cProd>789</cProd>
          <xProd>Queijo Mussarela Barra</xProd>
          <uCom>KG</uCom>
          <qCom>10.0000</qCom>
          <vUnCom>42.5000</vUnCom>
          <vProd>425.00</vProd>
        </prod>
      </det>
      <det nItem="2">
        <prod>
          <cProd>790</cProd>
          <xProd>Orégano Seco Pacote</xProd>
          <uCom>G</uCom>
          <qCom>500</qCom>
          <vUnCom>0.0800</vUnCom>
          <vProd>40.00</vProd>
        </prod>
      </det>
      <total><ICMSTot><vNF>465.00</vNF></ICMSTot></total>
    </infNFe>
  </NFe>
</nfeProc>
XML;

        $previewRes = $this->actingAs($this->adminA)->postJson('/products/nfe/preview', [
            'xml_content' => $validXml,
        ])->assertOk();

        $preview = $previewRes->json('preview');
        $this->assertSame('Laticínios Serra Ltda', $preview['supplier_name']);
        $this->assertCount(2, $preview['items']);
        $this->assertSame($cheese->id, $preview['items'][0]['ingredient_id']);

        // Apply mappings (match Mussarela + create Orégano)
        $applyRes = $this->actingAs($this->adminA)->postJson('/products/nfe/apply', [
            'access_key' => $preview['access_key'],
            'supplier_name' => $preview['supplier_name'],
            'issued_at' => $preview['issued_at'],
            'total_amount' => $preview['total_amount'],
            'mappings' => [
                [
                    'action' => 'match',
                    'ingredient_id' => $cheese->id,
                    'name' => 'Queijo Mussarela Barra',
                    'unit' => 'kg',
                    'unit_price' => 42.50,
                ],
                [
                    'action' => 'create',
                    'ingredient_id' => null,
                    'name' => 'Orégano Seco',
                    'unit' => 'g',
                    'unit_price' => 0.08,
                ],
            ],
        ])->assertOk();

        $this->assertSame(4250, $cheese->fresh()->unit_cost_cents);
        $this->assertSame(4250, $mix->fresh()->unit_cost_cents);
        $this->assertSame(2, $applyRes->json('nfe_import.items_matched'));
        $this->assertDatabaseHas('ingredients', [
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Orégano Seco',
        ]);
        $this->assertSame(1, NfeImport::withoutGlobalScopes()->where('saas_tenant_id', $this->tenantA->id)->count());
    }

    public function test_theoretical_consumption_and_ai_recipe_suggestion(): void
    {
        $flour = Ingredient::create([
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Farinha de Trigo',
            'kind' => 'purchased',
            'unit' => 'kg',
            'unit_cost_cents' => 600, // R$ 6/kg
            'prep_loss_percent' => 0,
        ]);

        $burger = Product::create([
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Pão de Farinha Artesanal',
            'description' => 'Feito com farinha de trigo selecionada',
            'category' => 'Padaria',
            'price' => 15.00,
        ]);

        $flavor = PizzaFlavor::create([
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Marguerita Clássica',
            'base_price' => 60.00,
        ]);

        $size = PizzaSize::create([
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Grande',
            'slices' => 8,
            'max_flavors' => 2,
        ]);

        app(TenantContext::class)->runForTenant($this->tenantA, function () use ($burger, $flavor, $flour): void {
            $burger->recipes()->create([
                'ingredient_id' => $flour->id,
                'quantity' => 500,
                'unit' => 'g',
            ]);
            $flavor->recipes()->create([
                'ingredient_id' => $flour->id,
                'quantity' => 400,
                'unit' => 'g',
            ]);
        });

        // 1 delivered order: 2x burger (1.0kg flour) + 1x half-and-half pizza with 1 mapped flavor (0.5 * 0.4kg = 0.2kg) -> 1.2kg total
        $order = Order::create([
            'saas_tenant_id' => $this->tenantA->id,
            'status' => Order::STATUS_COMPLETED,
            'type' => 'delivery',
            'customer_name' => 'João',
            'total_amount' => 90.00,
        ]);

        OrderItem::create([
            'saas_tenant_id' => $this->tenantA->id,
            'order_id' => $order->id,
            'product_id' => $burger->id,
            'quantity' => 2,
            'unit_price' => 15.00,
            'subtotal' => 30.00,
            'type' => 'product',
        ]);

        $pizzaItem = OrderItem::create([
            'saas_tenant_id' => $this->tenantA->id,
            'order_id' => $order->id,
            'pizza_size_id' => $size->id,
            'quantity' => 1,
            'unit_price' => 60.00,
            'subtotal' => 60.00,
            'type' => 'pizza_custom',
        ]);
        $pizzaItem->flavors()->attach($flavor->id, ['id' => Str::uuid()->toString(), 'fraction' => '1/2']);
        $pizzaItem->flavors()->attach(
            PizzaFlavor::create(['saas_tenant_id' => $this->tenantA->id, 'name' => 'Outro', 'base_price' => 60])->id,
            ['id' => Str::uuid()->toString(), 'fraction' => '1/2']
        );

        // Cancelled order must NOT count toward theoretical consumption
        $cancelled = Order::create([
            'saas_tenant_id' => $this->tenantA->id,
            'status' => Order::STATUS_CANCELLED,
            'type' => 'pickup',
            'customer_name' => 'Cancelado',
            'total_amount' => 30.00,
        ]);
        OrderItem::create([
            'saas_tenant_id' => $this->tenantA->id,
            'order_id' => $cancelled->id,
            'product_id' => $burger->id,
            'quantity' => 10,
            'unit_price' => 15.00,
            'subtotal' => 150.00,
            'type' => 'product',
        ]);

        $consRes = $this->actingAs($this->adminA)->getJson('/products/cmv/consumption?days=30')->assertOk();
        $items = $consRes->json('consumption.items');
        $this->assertCount(1, $items);
        $this->assertEquals(1.2, $items[0]['total_quantity']);
        $this->assertEquals(7.2, $consRes->json('consumption.total_estimated_cost_brl'));

        // AI suggestion endpoint (uses deterministic fallback when no external AI key is configured in tests)
        $aiRes = $this->actingAs($this->adminA)->postJson('/products/recipes/suggest-ai', [
            'recipeable_type' => 'product',
            'recipeable_id' => $burger->id,
        ])->assertOk();

        $this->assertTrue($aiRes->json('ok'));
        $this->assertSame($flour->id, $aiRes->json('items.0.ingredient_id'));
    }
}

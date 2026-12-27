<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\CashRegister;
use App\Models\Neighborhood;
use App\Models\Order;
use App\Models\OrderReview;
use App\Models\PizzaFlavor;
use App\Models\PizzaSize;
use App\Models\Product;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\OmnichannelAiService;
use App\Services\PaymentGatewayService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 120-scenario real-world WhatsApp stress test mirroring the production
 * Sr & Sra Lucchese Pizzaria catalog (49 flavors, 2 sizes, 16 products, Torres-RS neighborhoods).
 */
class Maya120ScenariosStressTest extends TestCase
{
    use RefreshDatabase;

    private SaasTenant $tenant;

    private StoreSetting $settings;

    private PizzaSize $broto;

    private PizzaSize $grande;

    /** @var array<string, PizzaFlavor> */
    private array $flavors = [];

    /** @var array<string, Product> */
    private array $products = [];

    /** @var array<string, Neighborhood> */
    private array $neighborhoods = [];

    private string $bridgeSecret = 'stress-120-secret';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        config([
            'services.ai.gemini_key' => null,
            'services.ai.openai_key' => null,
            'services.whatsapp_bridge.url' => 'http://127.0.0.1:3010',
            'services.whatsapp_bridge.secret' => $this->bridgeSecret,
            'app.url' => 'https://www.pedidofeito.tech',
        ]);

        $plan = SaasPlan::create([
            'name' => 'Plano Único',
            'slug' => 'plano-unico-'.uniqid(),
            'monthly_price' => 120,
            'trial_days' => 15,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->tenant = SaasTenant::create([
            'restaurant_name' => 'Sr & Sra Lucchese Pizzaria',
            'slug' => 'sresralucchese',
            'owner_name' => 'João Lucchese',
            'owner_email' => 'lucchese-stress@test.local',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        app(TenantContext::class)->set($this->tenant);

        $this->settings = StoreSetting::create([
            'store_name' => 'Sr & Sra Lucchese Pizzaria',
            'is_open' => true,
            'whatsapp_ai_enabled' => true,
            'whatsapp_ai_agent_name' => 'Bia',
            'whatsapp_order_updates_enabled' => true,
            'estimated_delivery_minutes' => 45,
            'high_demand_active' => false,
            'high_demand_extra_minutes' => 20,
            'review_enabled' => true,
            'review_ai_reply_policy' => 'all',
            'full_address' => 'Rua São Pedro, 517, Praia da Cal, Torres-RS',
            'opening_hours' => [
                'monday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
                'tuesday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
                'wednesday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
                'thursday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
                'friday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
                'saturday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
                'sunday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
            ],
        ]);

        $admin = User::factory()->create([
            'role' => 'admin',
            'saas_tenant_id' => $this->tenant->id,
        ]);

        CashRegister::create([
            'user_id' => $admin->id,
            'opening_balance' => 100.00,
            'opened_at' => now()->subHour(),
            'status' => 'open',
        ]);

        $this->broto = PizzaSize::create([
            'name' => 'Broto',
            'slices' => 6,
            'max_flavors' => 1,
            'is_special_broto_rule' => true,
        ]);

        $this->grande = PizzaSize::create([
            'name' => 'Grande',
            'slices' => 12,
            'max_flavors' => 3,
            'is_special_broto_rule' => false,
        ]);

        // Real 49-flavor catalog from Sr & Sra Lucchese Pizzaria
        $catalogFlavors = [
            'Mussarela' => 80, 'Bacon' => 85, 'Calabresa' => 85, 'Vegetariana' => 85,
            'Palmito' => 90, 'Alho' => 85, 'Marguerita' => 85, 'Milho' => 85,
            'Napolitana' => 85, 'Portuguesa' => 90, 'Atum' => 95, 'Champignon' => 90,
            'Lombo' => 90, 'Quatro Queijos' => 90, 'Cinco Queijos' => 90,
            'Quatro Queijos com Bacon' => 95, 'Salame' => 90, 'Tomate Seco' => 90,
            'Toscana' => 90, 'Brócolis' => 90, 'Frango com Catupiry' => 90,
            'Frango Especial' => 95, 'Putanesca' => 95, 'Strogonoff de Carne' => 95,
            'Strogonoff de Frango' => 95, 'Lombo com Abacaxi' => 95, 'Coração' => 120,
            'Pepperoni' => 100, 'Siciliana' => 90, 'Filé' => 125, 'Filé com Gorgonzola' => 125,
            'Filé com Cebola' => 125, 'Filé com Alho' => 125, 'Siri' => 130,
            'Camarão' => 130, 'Camarão ao 4 Queijos' => 135, 'Chocolate Preto' => 85,
            'Chocolate Branco' => 85, 'Chocolate Preto e Branco' => 85,
            'Chocolate Preto com Morango' => 90, 'Chocolate Branco com Morango' => 90,
            'Chocolate Preto com Paçoca' => 90, 'Chocolate Branco com Paçoca' => 90,
            'Chocolate Preto com Confete' => 90, 'Chocolate Branco com Confete' => 90,
            'Floresta Negra' => 90, 'Banana com Doce de Leite' => 90,
            'Chocolate Preto com Abacaxi' => 90, 'Chocolate Branco com Abacaxi' => 90,
        ];
        foreach ($catalogFlavors as $name => $price) {
            $this->flavors[$name] = PizzaFlavor::create([
                'name' => $name,
                'base_price' => $price,
                'is_active' => true,
                'is_active_delivery' => true,
                'show_on_digital_menu' => true,
            ]);
        }

        // Real products & borders
        $catalogProducts = [
            ['Borda Recheada - Cheddar', 'Extras', 30],
            ['Borda Recheada - Catupiry', 'Extras', 30],
            ['Borda Recheada - Chocolate com Avelã', 'Extras', 30],
            ['Pizza do Dia (Calabresa, Mussarela e Frango c/ Catupiry)', 'Promoções', 80],
            ['Água com/sem Gás', 'Bebidas', 5],
            ['Suco Lata', 'Bebidas', 8],
            ['Suco Integral', 'Bebidas', 8],
            ['Cerveja Lata', 'Bebidas', 10],
            ['Cerveja Long Neck', 'Bebidas', 15],
            ['Cerveja Latão', 'Bebidas', 15],
            ['Refrigerante 600ml', 'Bebidas', 8],
            ['Refrigerante 2 Litros', 'Bebidas', 20],
            ['Refrigerante Lata', 'Bebidas', 6],
        ];
        foreach ($catalogProducts as [$name, $cat, $price]) {
            $this->products[$name] = Product::create([
                'name' => $name,
                'category' => $cat,
                'price' => $price,
                'is_active_delivery' => true,
                'show_on_digital_menu' => true,
            ]);
        }

        // Real Torres-RS neighborhoods
        $nbs = [
            'Centro' => 12, 'Beira mar' => 12, 'Guarita' => 12, 'Itapeva' => 50,
            'Reserva das águas' => 25, 'Praia da cal' => 12, 'Dunas' => 12,
            'Faxinal' => 20, 'São Jorge' => 18, 'Centenário' => 18,
        ];
        foreach ($nbs as $name => $fee) {
            $this->neighborhoods[$name] = Neighborhood::create([
                'name' => $name,
                'city' => 'Torres',
                'delivery_fee' => $fee,
            ]);
        }
    }

    private function makeConv(string $name = 'Cliente Teste', string $phone = '5551999000001'): AiConversation
    {
        return AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => $name,
            'customer_phone' => $phone,
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);
    }

    private function postSignedBridgeWebhook(array $payload)
    {
        $raw = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $sig = hash_hmac('sha256', (string) $raw, $this->bridgeSecret);

        return $this->call(
            'POST',
            "/api/webhooks/omnichannel/{$this->tenant->slug}",
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_BRIDGE_SIGNATURE' => $sig,
                'HTTP_X_SKIP_EXTERNAL_DISPATCH' => '1',
            ],
            $raw
        );
    }

    private function assertHumanQuality(string $reply): void
    {
        $this->assertStringNotContainsString('**', $reply, 'Reply must use single * WhatsApp bold, never **markdown**');
        $this->assertStringNotContainsString('1 sabores', $reply, 'Reply must never have plural grammar error "1 sabores"');
        $this->assertLessThan(550, mb_strlen($reply), 'Reply should stay concise without huge walls of text');
    }

    // =========================================================================
    // CATEGORY 1 (10 scenarios): Slang, regional terms & typos
    // =========================================================================

    public static function cat01SlangAndTyposProvider(): array
    {
        return [
            '01_mozarela_grande' => ['quero uma grande de mozarela', 'Grande', ['Mussarela'], 80.0],
            '02_calabreza_grande' => ['me ve uma calabreza grande', 'Grande', ['Calabresa'], 85.0],
            '03_margerita_broto' => ['1 margerita broto', 'Broto', ['Marguerita'], 47.5],
            '04_broro_bacon' => ['uma broro de bacon', 'Broto', ['Bacon'], 47.5],
            '05_brotin_milho' => ['quero 1 brotin de milho', 'Broto', ['Milho'], 47.5],
            '06_meia_chocolate_preto' => ['uma meia chocolate preto', 'Broto', ['Chocolate Preto'], 47.5],
            '07_inteira_portugueza' => ['1 inteira portugueza', 'Grande', ['Portuguesa'], 90.0],
            '08_frango_catupiri' => ['1 grande de frango catupiri', 'Grande', ['Frango com Catupiry'], 90.0],
            '09_estrogonofe_carne' => ['1 grande estrogonofe de carne', 'Grande', ['Strogonoff de Carne'], 95.0],
            '10_file_gorgonzola_no_prep' => ['me vê uma grande de filé gorgonzola', 'Grande', ['Filé com Gorgonzola'], 125.0],
        ];
    }

    #[DataProvider('cat01SlangAndTyposProvider')]
    public function test_cat01_slang_and_typos(string $msg, string $expectedSize, array $expectedFlavors, float $expectedTotal): void
    {
        $conv = $this->makeConv('João Silva', '5551991000001');
        $res = app(OmnichannelAiService::class)->processIncomingMessage($conv, $msg);
        $conv->refresh();

        $this->assertCount(1, $conv->draft_cart['items']);
        $this->assertEquals($expectedSize, $conv->draft_cart['items'][0]['size_name']);
        $this->assertEqualsCanonicalizing($expectedFlavors, $conv->draft_cart['items'][0]['flavor_names']);
        $this->assertEquals($expectedTotal, (float) $conv->draft_cart['subtotal']);
        $this->assertHumanQuality((string) $res['bot_message']->content);
    }

    // =========================================================================
    // CATEGORY 2 (10 scenarios): Multi-flavors, commas, newlines & flavor caps
    // =========================================================================

    public static function cat02MultiFlavorsProvider(): array
    {
        return [
            '11_comma_three_flavors' => [['Grande', 'Camarão, 4 queijos e filé com gorgonzola'], 1, 'Grande', 3, 130.0],
            '12_newline_three_flavors' => [['Grande', "Camarão\n4 queijos\nfilé"], 1, 'Grande', 3, 130.0],
            '13_camarao_aos_4_queijos' => [['1 grande camarão aos 4 queijos'], 1, 'Grande', 1, 135.0],
            '14_three_flavors_colon' => [['1 grande com 3 sabores: milho, bacon e atum'], 1, 'Grande', 3, 95.0],
            '15_broto_caps_at_1_flavor' => [['1 broto de calabresa e milho'], 1, 'Broto', 1, 47.5],
            '16_grande_caps_at_3_flavors' => [['1 grande de mussarela, calabresa, bacon e palmito'], 1, 'Grande', 3, 90.0],
            '17_metade_4q_bacon_pepperoni' => [['1 grande metade 4 queijos com bacon metade pepperoni'], 1, 'Grande', 2, 100.0],
            '18_sabores_header_splits_2' => [["Sabores\nCalabresa\nPalmito", 'Grande'], 2, 'Grande', 1, 175.0],
            '19_file_e_gorgonzola' => [['1 grande filé e gorgonzola'], 1, 'Grande', 1, 125.0],
            '20_camarao_com_4_queijos' => [['1 grande camarão com 4 queijos'], 1, 'Grande', 1, 135.0],
        ];
    }

    #[DataProvider('cat02MultiFlavorsProvider')]
    public function test_cat02_multi_flavors(array $turns, int $expectedItemCount, string $expectedSize, int $expectedFirstFlavorCount, float $expectedSubtotal): void
    {
        $conv = $this->makeConv('Adriano Costa', '5551992000001');
        $service = app(OmnichannelAiService::class);
        $lastRes = null;
        foreach ($turns as $msg) {
            $lastRes = $service->processIncomingMessage($conv->fresh(), $msg);
        }
        $conv->refresh();

        $this->assertCount($expectedItemCount, $conv->draft_cart['items']);
        $this->assertEquals($expectedSize, $conv->draft_cart['items'][0]['size_name']);
        $this->assertCount($expectedFirstFlavorCount, $conv->draft_cart['items'][0]['flavor_ids']);
        $this->assertEquals($expectedSubtotal, (float) $conv->draft_cart['subtotal']);
        $this->assertHumanQuality((string) $lastRes['bot_message']->content);
    }

    // =========================================================================
    // CATEGORY 3 (10 scenarios): Multi-pizzas & ambiguous flavors
    // =========================================================================

    public static function cat03MultiPizzaAmbiguousProvider(): array
    {
        return [
            '21_grande_plus_broto_choc_morango_preto' => [['Quero 1 grande calabresa, 1 broto chocolate morango e 2 refri lata', 'Preto'], 3, 147.0],
            '22_two_grandes_inline' => [['1 grande frango catupiry e 1 grande lombo abacaxi'], 2, 185.0],
            '23_blank_line_salgada_meia_pacoca' => [["Uma filé gorgonzola, marguerita\n\nMeia chocolate paçoca", 'Branco'], 2, 175.0],
            '24_strogonoff_ambiguous_frango' => [['1 grande de strogonoff', 'Frango'], 1, 95.0],
            '25_chocolate_confete_numeric' => [['1 broto de chocolate com confete', '1'], 1, 50.0],
            '26_three_grandes_mussarela' => [['3 pizzas grandes de mussarela'], 1, 240.0],
            '27_banana_plus_meia_floresta' => [['1 grande banana com doce de leite e 1 meia floresta negra'], 2, 140.0],
            '28_two_brotos_different' => [['1 broto bacon e 1 broto alho'], 2, 95.0],
            '29_two_brotos_same' => [['2 brotos de milho'], 1, 95.0],
            '30_cinco_queijos_and_pepperoni' => [['1 grande 5 queijos e 1 grande pepperoni'], 2, 190.0],
        ];
    }

    #[DataProvider('cat03MultiPizzaAmbiguousProvider')]
    public function test_cat03_multi_pizza_and_ambiguous(array $turns, int $expectedItemCount, float $expectedSubtotal): void
    {
        $conv = $this->makeConv('Carla Souza', '5551993000001');
        $service = app(OmnichannelAiService::class);
        $lastRes = null;
        foreach ($turns as $msg) {
            $lastRes = $service->processIncomingMessage($conv->fresh(), $msg);
        }
        $conv->refresh();

        $this->assertCount($expectedItemCount, $conv->draft_cart['items']);
        $this->assertEmpty($conv->draft_cart['pending_flavor_choice'] ?? null);
        $this->assertEquals($expectedSubtotal, (float) $conv->draft_cart['subtotal']);
        $this->assertHumanQuality((string) $lastRes['bot_message']->content);
    }

    // =========================================================================
    // CATEGORY 4 (10 scenarios): Extra items forgotten MID-CHECKOUT
    // =========================================================================

    public static function cat04ExtraItemsMidCheckoutProvider(): array
    {
        return [
            '31_forgot_pizza_at_delivery_type' => [['1 grande calabresa', 'Esqueci, quero mais uma broto de milho'], 2, 132.5, 'delivery_type', null],
            '32_forgot_pizza_at_address' => [['1 grande calabresa', 'Entrega', 'Esqueci, bota mais uma broto de bacon'], 2, 132.5, 'address', null],
            '33_forgot_pizza_at_payment' => [['1 grande calabresa', 'Retirada', 'Esqueci, coloca mais uma broto de alho'], 2, 132.5, 'payment_method', null],
            '34_forgot_pizza_at_confirm' => [['1 grande calabresa', 'Retirada', 'PIX', 'Esqueci, bota mais uma broto de milho'], 2, 132.5, 'confirm_order', null],
            '35_forgot_same_pizza_sums_qty' => [['1 grande calabresa', 'Retirada', 'Esqueci, quero mais uma grande de calabresa'], 1, 170.0, 'payment_method', 2],
            '36_mais_uma_igual' => [['1 grande mussarela', 'Mais uma igual'], 1, 160.0, 'delivery_type', 2],
            '37_duplica_2_to_4' => [['2 pizzas grandes de mussarela', 'Duplica'], 1, 320.0, 'delivery_type', 4],
            '38_faz_duas_dessa' => [['1 broto de milho', 'Faz duas dessa'], 1, 95.0, 'delivery_type', 2],
            '39_forgot_pizza_no_size_mid_confirm' => [['1 grande calabresa', 'Retirada', 'PIX', 'Esqueci, quero mais uma de milho', 'Broto'], 2, 132.5, 'confirm_order', null],
            '40_forgot_coca_at_address' => [['1 grande calabresa', 'Entrega', 'Esqueci uma coca 2L'], 2, 105.0, 'address', null],
        ];
    }

    #[DataProvider('cat04ExtraItemsMidCheckoutProvider')]
    public function test_cat04_extra_items_mid_checkout(array $turns, int $expectedLines, float $expectedSubtotal, string $expectedAwaiting, ?int $expectedFirstQty): void
    {
        $conv = $this->makeConv('Lucas Dias', '5551994000001');
        $service = app(OmnichannelAiService::class);
        $lastRes = null;
        foreach ($turns as $msg) {
            $lastRes = $service->processIncomingMessage($conv->fresh(), $msg);
        }
        $conv->refresh();

        $this->assertCount($expectedLines, $conv->draft_cart['items']);
        $this->assertEquals($expectedSubtotal, (float) $conv->draft_cart['subtotal']);
        $this->assertEquals($expectedAwaiting, $conv->draft_cart['awaiting']);
        if ($expectedFirstQty !== null) {
            $this->assertEquals($expectedFirstQty, $conv->draft_cart['items'][0]['quantity']);
        }
        if ($expectedAwaiting === 'address') {
            $this->assertNull($conv->delivery_address);
        }
        $this->assertHumanQuality((string) $lastRes['bot_message']->content);
    }

    // =========================================================================
    // CATEGORY 5 (10 scenarios): Extra orders AFTER closing 1st order
    // =========================================================================

    public static function cat05ExtraOrdersPostCloseProvider(): array
    {
        return [
            '41_ali_posso_pedir_outra_pizza_do_dia' => [
                ['1 broto de milho', 'Retirada', '3', 'Sim'],
                ['Posso pedir outra?', 'Uma pizza do dia tamanho grande', 'Pagamento na retirada no crédito', 'Sim'],
                2, 80.0, 'pickup', 0.0,
            ],
            '42_repeat_delivery_sim_reuses_fee' => [
                ['1 grande calabresa', 'Entrega na Rua A, 100 Centro', 'Dinheiro', 'Sim'],
                ['Esqueci, quero mais uma broto de milho', 'Sim', 'Dinheiro', 'Sim'],
                2, 59.5, 'delivery', 12.0,
            ],
            '43_repeat_delivery_sim_pix_one_turn' => [
                ['1 grande calabresa', 'Entrega na Rua A, 100 Centro', 'Dinheiro', 'Sim'],
                ['Quero mais uma broto de calabresa', 'Sim, PIX', 'Sim'],
                2, 59.5, 'delivery', 12.0,
            ],
            '44_pickup_then_delivery_guarita' => [
                ['1 broto de milho', 'Retirada', '3', 'Sim'],
                ['Quero mais uma grande de calabresa', 'Entrega na Rua B, 50 Guarita', 'Dinheiro', 'Sim'],
                2, 97.0, 'delivery', 12.0,
            ],
            '45_delivery_then_pickup' => [
                ['1 grande calabresa', 'Entrega na Rua A, 100 Centro', 'Dinheiro', 'Sim'],
                ['Quero mais uma broto de milho', '2', '3', 'Sim'],
                2, 47.5, 'pickup', 0.0,
            ],
            '46_direct_extra_item_no_ask' => [
                ['1 broto de milho', 'Retirada', '3', 'Sim'],
                ['Esqueci, manda uma broto de chocolate preto', 'Sim', '3', 'Sim'],
                2, 47.5, 'pickup', 0.0,
            ],
            '47_three_consecutive_orders' => [
                ['1 broto de milho', 'Retirada', '3', 'Sim', '1 broto bacon', 'Sim', '3', 'Sim'],
                ['1 broto alho', 'Sim', '3', 'Sim'],
                3, 47.5, 'pickup', 0.0,
            ],
            '48_duplicate_confirmo_after_close' => [
                ['1 broto de milho', 'Retirada', '3', 'Sim'],
                ['Confirmo'],
                1, 47.5, 'pickup', 0.0,
            ],
            '49_duplicate_sim_after_close' => [
                ['1 broto de milho', 'Retirada', '3', 'Sim'],
                ['Sim'],
                1, 47.5, 'pickup', 0.0,
            ],
            '50_repeat_delivery_option_1_asks_new_address' => [
                ['1 grande calabresa', 'Entrega na Rua A, 100 Centro', 'Dinheiro', 'Sim'],
                ['Quero mais uma broto de milho', '1', 'Rua Nova, 99 Itapeva', 'Dinheiro', 'Sim'],
                2, 97.5, 'delivery', 50.0,
            ],
        ];
    }

    #[DataProvider('cat05ExtraOrdersPostCloseProvider')]
    public function test_cat05_extra_orders_post_close(
        array $firstFlow,
        array $secondFlow,
        int $expectedOrdersCount,
        float $expectedLastTotal,
        string $expectedLastType,
        float $expectedLastFee
    ): void {
        $conv = $this->makeConv('Aline Ramos', '5551995000001');
        $service = app(OmnichannelAiService::class);
        $lastRes = null;

        foreach (array_merge($firstFlow, $secondFlow) as $msg) {
            $lastRes = $service->processIncomingMessage($conv->fresh(), $msg);
        }

        $orders = Order::orderBy('created_at')->orderBy('id')->get();
        $this->assertCount($expectedOrdersCount, $orders);
        $lastOrder = $orders->last();
        $this->assertEquals($expectedLastTotal, (float) $lastOrder->total_amount);
        $this->assertEquals($expectedLastType, $lastOrder->type);
        $this->assertEquals($expectedLastFee, (float) $lastOrder->delivery_fee);
        $this->assertHumanQuality((string) $lastRes['bot_message']->content);
    }

    // =========================================================================
    // CATEGORY 6 (10 scenarios): Pizza do Dia, Borders & Beverages
    // =========================================================================

    public static function cat06PromoBordersBeveragesProvider(): array
    {
        return [
            '51_pizza_do_dia_grande' => [['Uma pizza do dia grande'], 1, 80.0, 'Pizza do Dia'],
            '52_two_pizza_do_dia_coca_2l' => [['2 pizzas do dia e 1 coca 2L'], 2, 180.0, 'Refrigerante 2 Litros'],
            '53_grande_with_borda_catupiry' => [['1 grande de calabresa com borda de catupiry'], 1, 115.0, 'Borda'],
            '54_borda_added_next_message' => [['1 grande de calabresa', 'com borda de cheddar'], 1, 115.0, 'Borda'],
            '55_borda_ignored_on_broto' => [['1 broto de calabresa com borda de catupiry'], 1, 47.5, 'Pizza Broto'],
            '56_pizza_plus_2_refri_lata' => [['1 grande milho e 2 refri lata'], 2, 97.0, 'Refrigerante Lata'],
            '57_generic_refri_choose_600ml' => [['um refri', '600ml'], 1, 8.0, 'Refrigerante 600ml'],
            '58_agua_sem_gas' => [['uma água sem gás'], 1, 5.0, 'Água'],
            '59_cerveja_long_neck' => [['1 cerveja long neck'], 1, 15.0, 'Cerveja Long Neck'],
            '60_cancel_pending_refri_keeps_pizza' => [['1 grande calabresa', 'um refri', 'deixa sem refri'], 1, 85.0, 'Calabresa'],
        ];
    }

    #[DataProvider('cat06PromoBordersBeveragesProvider')]
    public function test_cat06_promo_borders_and_beverages(array $turns, int $expectedLines, float $expectedSubtotal, string $expectedNameContains): void
    {
        $conv = $this->makeConv('Marina Lopes', '5551996000001');
        $service = app(OmnichannelAiService::class);
        $lastRes = null;
        foreach ($turns as $msg) {
            $lastRes = $service->processIncomingMessage($conv->fresh(), $msg);
        }
        $conv->refresh();

        $this->assertCount($expectedLines, $conv->draft_cart['items']);
        $this->assertEquals($expectedSubtotal, (float) $conv->draft_cart['subtotal']);
        $allNames = collect($conv->draft_cart['items'])->pluck('name')->implode(' | ');
        $this->assertStringContainsString($expectedNameContains, $allNames);
        $this->assertHumanQuality((string) $lastRes['bot_message']->content);
    }

    // =========================================================================
    // CATEGORY 7 (10 scenarios): Payment rules, abbreviations & no courier machine
    // =========================================================================

    public static function cat07PaymentRulesProvider(): array
    {
        return [
            '61_pickup_cartao_then_pgto_retirada' => [['1 broto milho', 'Retirada', 'Cartao', 'Pgto na retirada'], 'pickup', 'pay_on_pickup', 'confirm_order', 'Pagamento na Retirada'],
            '62_pickup_cartao_then_online' => [['1 broto milho', 'Retirada', 'Cartao', 'Online'], 'pickup', 'credit_card', 'confirm_order', 'Cartão Online'],
            '63_pagamento_retirada_credito' => [['1 broto milho', 'Pagamento na retirada no crédito'], 'pickup', 'pay_on_pickup', 'confirm_order', 'Pagamento na Retirada'],
            '64_debito_no_balcao' => [['1 broto milho', 'No débito no balcão'], 'pickup', 'pay_on_pickup', 'confirm_order', 'Pagamento na Retirada'],
            '65_dinheiro_troco_200' => [['1 grande calabresa', 'Entrega na Rua A, 10 Centro', 'Dinheiro troco pra 200'], 'delivery', 'cash', 'confirm_order', '200,00'],
            '66_pix_online_confirm' => [['1 grande calabresa', 'Retirada', 'PIX'], 'pickup', 'pix', 'confirm_order', 'PIX Online'],
            '67_cartao_entrega_blocked' => [['1 grande calabresa', 'Entrega na Rua A, 10 Centro', 'Cartão na entrega, traz maquininha'], 'delivery', 'pix', 'payment_method', 'não leva maquininha'],
            '68_pago_na_hora_delivery_stays_delivery' => [['1 grande calabresa', 'Entrega na Rua A, 10 Centro', 'Pago na hora'], 'delivery', 'pix', 'payment_method', 'Como prefere pagar'],
            '69_switch_pickup_to_delivery_clears_pay_on_pickup' => [['1 grande calabresa', 'Retirada', '3', 'Entrega na Rua A, 10 Centro'], 'delivery', 'pix', 'payment_method', 'Dinheiro na Entrega'],
            '70_switch_pix_to_retirada_before_confirm' => [['1 grande calabresa', 'Retirada', 'PIX', 'Na verdade pago na retirada'], 'pickup', 'pay_on_pickup', 'confirm_order', 'Pagamento na Retirada'],
        ];
    }

    #[DataProvider('cat07PaymentRulesProvider')]
    public function test_cat07_payment_rules(array $turns, string $expectedDeliveryType, string $expectedPayMethod, string $expectedAwaiting, string $expectedReplyContains): void
    {
        $conv = $this->makeConv('Paulo Mendes', '5551997000001');
        $service = app(OmnichannelAiService::class);
        $lastRes = null;
        foreach ($turns as $msg) {
            $lastRes = $service->processIncomingMessage($conv->fresh(), $msg);
        }
        $conv->refresh();

        $this->assertEquals($expectedDeliveryType, $conv->delivery_type);
        $this->assertEquals($expectedPayMethod, $conv->payment_method);
        $this->assertEquals($expectedAwaiting, $conv->draft_cart['awaiting']);
        $this->assertStringContainsString($expectedReplyContains, (string) $lastRes['bot_message']->content);
        $this->assertHumanQuality((string) $lastRes['bot_message']->content);
    }

    // =========================================================================
    // CATEGORY 8 (10 scenarios): Real Torres-RS addresses & beverage/street traps
    // =========================================================================

    public static function cat08TorresAddressesProvider(): array
    {
        return [
            '71_rua_agua_viva_no_agua' => [['1 grande calabresa', 'Entrega na Rua Água Viva, 120 Centro'], 'delivery', 12.0, 1, 'payment_method'],
            '72_reserva_das_aguas_no_agua' => [['1 grande calabresa', 'Entrega no Condomínio Reserva das Águas, casa 15'], 'delivery', 25.0, 1, 'payment_method'],
            '73_itapeva_50' => [['1 grande calabresa', 'Rua Edmundo Ferreira Porto, 2001 Itapeva'], 'delivery', 50.0, 1, 'payment_method'],
            '74_hotel_guarita' => [['1 grande calabresa', 'Entregar no Hotel Guarita'], 'delivery', 12.0, 1, 'payment_method'],
            '75_av_beira_mar' => [['1 grande calabresa', 'Av. Beira Mar, 400'], 'delivery', 12.0, 1, 'payment_method'],
            '76_praia_da_cal' => [['1 grande calabresa', 'Rua São Pedro, 517 Praia da Cal'], 'delivery', 12.0, 1, 'payment_method'],
            '77_plural_guaritas' => [['1 grande calabresa', 'Rua das Flores, 10 Guaritas'], 'delivery', 12.0, 1, 'payment_method'],
            '78_av_stella_maris_no_beer' => [['1 grande calabresa', 'Entrega na Av Stella Maris, 200 Centro'], 'delivery', 12.0, 1, 'payment_method'],
            '79_freeform_address' => [['1 grande calabresa', 'Entrega', 'Perto do posto central casa amarela 45'], 'delivery', 0.0, 1, 'payment_method'],
            '80_pickup_colloquial' => [['1 grande calabresa', 'Vou buscar aí no balcão'], 'pickup', 0.0, 1, 'payment_method'],
        ];
    }

    #[DataProvider('cat08TorresAddressesProvider')]
    public function test_cat08_torres_addresses(array $turns, string $expectedType, float $expectedFee, int $expectedItemCount, string $expectedAwaiting): void
    {
        $conv = $this->makeConv('Rafael Torres', '5551998000001');
        $service = app(OmnichannelAiService::class);
        $lastRes = null;
        foreach ($turns as $msg) {
            $lastRes = $service->processIncomingMessage($conv->fresh(), $msg);
        }
        $conv->refresh();

        $this->assertEquals($expectedType, $conv->delivery_type);
        $this->assertEquals($expectedFee, (float) $conv->delivery_fee);
        $this->assertCount($expectedItemCount, $conv->draft_cart['items']);
        $this->assertEquals($expectedAwaiting, $conv->draft_cart['awaiting']);
        $this->assertHumanQuality((string) $lastRes['bot_message']->content);
    }

    // =========================================================================
    // CATEGORY 9 (10 scenarios): Kitchen notes, removals, corrections & cancels
    // =========================================================================

    public static function cat09NotesRemovalsCancelsProvider(): array
    {
        return [
            '81_file_com_batata_palha' => [['1 grande de filé com batata palha por cima'], 1, 'palha', false],
            '82_marguerita_com_gorgonzola' => [['1 grande marguerita com gorgonzola'], 1, 'gorgonzola', false],
            '83_calabresa_sem_cebola' => [['1 grande calabresa sem cebola'], 1, 'sem cebola', false],
            '84_followup_bem_assada' => [['1 grande calabresa', 'bem assada por favor'], 1, 'bem assada', false],
            '85_negation_nao_pedi_toscana' => [['1 grande calabresa', 'Não pedi toscana'], 1, null, false],
            '86_remove_pizza_grande' => [['1 grande calabresa e 1 broto milho', 'Tira a pizza grande'], 1, null, false],
            '87_keep_only_broto' => [['1 grande calabresa e 1 broto milho', 'Somente a broto'], 1, null, false],
            '88_ok_duplica_at_confirm_no_close' => [['1 grande calabresa', 'Retirada', 'PIX', 'Ok, duplica'], 1, null, false],
            '89_ok_tira_grande_at_confirm_no_close' => [['1 grande calabresa e 1 broto milho', 'Retirada', 'PIX', 'Ok, tira a grande'], 1, null, false],
            '90_full_cancel_comecar_de_novo' => [['1 grande calabresa', 'Vamos começar de novo'], 0, null, false],
        ];
    }

    #[DataProvider('cat09NotesRemovalsCancelsProvider')]
    public function test_cat09_notes_removals_and_cancels(array $turns, int $expectedItemCount, ?string $expectedNoteContains, bool $expectOrderCreated): void
    {
        $conv = $this->makeConv('Joel Kras', '5551999000001');
        $service = app(OmnichannelAiService::class);
        $lastRes = null;
        foreach ($turns as $msg) {
            $lastRes = $service->processIncomingMessage($conv->fresh(), $msg);
        }
        $conv->refresh();

        $this->assertCount($expectedItemCount, $conv->draft_cart['items']);
        if ($expectedNoteContains !== null) {
            $this->assertStringContainsString($expectedNoteContains, mb_strtolower((string) ($conv->draft_cart['items'][0]['notes'] ?? '')));
        }
        $this->assertSame($expectOrderCreated, $lastRes['order_created'] !== null);
        $this->assertHumanQuality((string) $lastRes['bot_message']->content);
    }

    // =========================================================================
    // CATEGORY 10 (10 scenarios): Dynamic queue wait time, rodízio & post-order
    // =========================================================================

    public static function cat10WaitTimeRodizioProvider(): array
    {
        return [
            '91_wait_time_0_queue' => [0, false, false, ['Quanto tempo?'], '30 a 40 min', 'R$ 80,00'],
            '92_wait_time_5_queue' => [5, false, false, ['Quanto tempo?'], '40 a 50 min', 'R$ 80,00'],
            '93_wait_time_9_queue' => [9, false, false, ['Quanto tempo demora?'], '50 a 60 min', 'R$ 80,00'],
            '94_wait_time_12_queue' => [12, false, false, ['Qual o tempo de espera?'], '60 a 75 min', 'R$ 80,00'],
            '95_wait_time_high_demand' => [0, true, false, ['Quanto tempo?'], '50 a 60 min', 'R$ 80,00'],
            '96_wait_time_active_order' => [0, false, true, ['Quanto tempo?'], '30 a 40 min', 'R$ 80,00'],
            '97_order_plus_wait_time_keeps_item' => [0, false, false, ['Quero 1 grande de calabresa, quanto tempo demora?'], 'Calabresa', 'R$ 80,00'],
            '98_rodizio_question' => [0, false, false, ['Qual o valor do rodízio?'], 'à la carte', 'Broto (6 fatias'],
            '99_alacarte_question' => [0, false, false, ['Valor da lacarte?'], 'à la carte', 'Broto (6 fatias'],
            '100_post_order_thanks_short' => [0, false, true, ['Obrigado, fico no aguardo.'], 'Por nada', 'Boa noite'],
        ];
    }

    #[DataProvider('cat10WaitTimeRodizioProvider')]
    public function test_cat10_wait_time_rodizio_and_post_order(
        int $queueOrders,
        bool $highDemand,
        bool $seedActiveOrder,
        array $turns,
        string $mustContain,
        string $mustNotContain
    ): void {
        if ($highDemand) {
            $this->settings->update(['high_demand_active' => true, 'high_demand_extra_minutes' => 20]);
        }
        for ($i = 0; $i < $queueOrders; $i++) {
            Order::create([
                'status' => Order::STATUS_PREPARING,
                'type' => 'pickup',
                'customer_name' => "Fila {$i}",
                'customer_phone' => "55519888000{$i}",
                'total_amount' => 85.00,
                'short_code' => 'FL'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'source_channel' => 'pos',
            ]);
        }

        $conv = $this->makeConv('Arthur Silva', '5551999100001');
        if ($seedActiveOrder) {
            $ord = Order::create([
                'status' => Order::STATUS_PREPARING,
                'type' => 'pickup',
                'customer_name' => 'Arthur Silva',
                'customer_phone' => '5551999100001',
                'total_amount' => 85.00,
                'short_code' => 'ACT99',
                'source_channel' => 'whatsapp_ai',
            ]);
            $conv->update(['last_order_id' => $ord->id]);
        }

        $service = app(OmnichannelAiService::class);
        $lastRes = null;
        foreach ($turns as $msg) {
            $lastRes = $service->processIncomingMessage($conv->fresh(), $msg);
        }

        $reply = (string) $lastRes['bot_message']->content;
        $this->assertStringContainsString($mustContain, $reply);
        $this->assertStringNotContainsString($mustNotContain, $reply);
        $this->assertHumanQuality($reply);
    }

    // =========================================================================
    // CATEGORY 11 (10 scenarios): Profiles, closed store, stock, reviews & handoff
    // =========================================================================

    public static function cat11EdgeStatesProvider(): array
    {
        return [
            '101_emoji_profile_asks_real_name' => ['emoji_profile'],
            '102_store_closed_human_short' => ['store_closed'],
            '103_unavailable_flavor_blocked' => ['unavailable_flavor'],
            '104_flavor_out_before_confirm' => ['out_before_confirm'],
            '105_review_5_ninth_digit_closed' => ['review_9th_digit'],
            '106_review_does_not_hijack_pickup_2' => ['review_no_hijack'],
            '107_online_order_tracking_code' => ['online_tracking'],
            '108_complaint_triggers_takeover' => ['complaint_takeover'],
            '109_explicit_human_handoff' => ['explicit_handoff'],
            '110_expired_takeover_auto_resumes' => ['expired_takeover'],
        ];
    }

    #[DataProvider('cat11EdgeStatesProvider')]
    public function test_cat11_edge_states(string $scenario): void
    {
        $service = app(OmnichannelAiService::class);

        switch ($scenario) {
            case 'emoji_profile':
                $conv = $this->makeConv('Raafih 💋', '5551999110101');
                $service->processIncomingMessage($conv, '1 broto de milho');
                $service->processIncomingMessage($conv->fresh(), 'Retirada');
                $resPay = $service->processIncomingMessage($conv->fresh(), '3');
                $conv->refresh();
                $this->assertEquals('customer_name', $conv->draft_cart['awaiting']);
                $this->assertStringContainsString('nome', mb_strtolower((string) $resPay['bot_message']->content));
                $service->processIncomingMessage($conv->fresh(), 'Rafaela');
                $resOk = $service->processIncomingMessage($conv->fresh(), 'Sim');
                $this->assertNotNull($resOk['order_created']);
                $this->assertEquals('Rafaela', $resOk['order_created']->customer_name);
                break;

            case 'store_closed':
                $this->settings->update(['is_open' => false]);
                $conv = $this->makeConv('Nathália Agazzi', '5551999110102');
                $res = $service->processIncomingMessage($conv, 'Oi');
                $reply = (string) $res['bot_message']->content;
                $this->assertStringContainsString('fechados', mb_strtolower($reply));
                $this->assertStringNotContainsString('O caixa ainda está fechado', $reply);
                $this->assertHumanQuality($reply);
                break;

            case 'unavailable_flavor':
                $this->flavors['Camarão ao 4 Queijos']->update(['is_active_delivery' => false]);
                $conv = $this->makeConv('Bia', '5551999110103');
                $res = $service->processIncomingMessage($conv, '1 grande camarão aos 4 queijos');
                $conv->refresh();
                $this->assertEmpty($conv->draft_cart['items']);
                $this->assertStringContainsString('em falta', mb_strtolower((string) $res['bot_message']->content));
                break;

            case 'out_before_confirm':
                $conv = $this->makeConv('Bia', '5551999110104');
                $service->processIncomingMessage($conv, '1 grande camarão aos 4 queijos');
                $service->processIncomingMessage($conv->fresh(), 'Retirada');
                $service->processIncomingMessage($conv->fresh(), '3');
                $this->flavors['Camarão ao 4 Queijos']->update(['is_active_delivery' => false]);
                $res = $service->processIncomingMessage($conv->fresh(), 'Sim');
                $this->assertNull($res['order_created']);
                $this->assertStringContainsString('em falta', mb_strtolower((string) $res['bot_message']->content));
                break;

            case 'review_9th_digit':
                $this->settings->update(['is_open' => false]);
                $ord = Order::create([
                    'status' => Order::STATUS_DELIVERED, 'type' => 'pickup',
                    'customer_name' => 'Hainzenreder', 'customer_phone' => '5551980584528',
                    'total_amount' => 125, 'short_code' => 'KSD58', 'source_channel' => 'whatsapp_ai',
                ]);
                OrderReview::create([
                    'order_id' => $ord->id, 'customer_name' => 'Hainzenreder',
                    'customer_phone' => '5551980584528', 'source' => 'whatsapp', 'sent_at' => now()->subMinutes(15),
                ]);
                $conv = $this->makeConv('Hainzenreder 🍺', '555180584528');
                $res = $service->processIncomingMessage($conv, '5');
                $this->assertStringContainsString('5/5', (string) ($res['outbound_messages'][0] ?? ''));
                break;

            case 'review_no_hijack':
                $ord = Order::create([
                    'status' => Order::STATUS_DELIVERED, 'type' => 'pickup',
                    'customer_name' => 'Jorge', 'customer_phone' => '5551999110106',
                    'total_amount' => 85, 'short_code' => 'JRG01', 'source_channel' => 'whatsapp_ai',
                ]);
                OrderReview::create([
                    'order_id' => $ord->id, 'customer_name' => 'Jorge',
                    'customer_phone' => '5551999110106', 'source' => 'whatsapp', 'sent_at' => now()->subHours(2),
                ]);
                $conv = $this->makeConv('Jorge', '5551999110106');
                $service->processIncomingMessage($conv, '1 grande de calabresa');
                $service->processIncomingMessage($conv->fresh(), '2');
                $conv->refresh();
                $this->assertEquals('pickup', $conv->delivery_type);
                $this->assertNull(OrderReview::where('order_id', $ord->id)->value('answered_at'));
                break;

            case 'online_tracking':
                $ord = Order::create([
                    'status' => Order::STATUS_PREPARING, 'type' => 'pickup',
                    'customer_name' => 'Berenice Bassa', 'customer_phone' => '5551981870309',
                    'total_amount' => 90, 'short_code' => 'XWZEH', 'source_channel' => 'digital_menu',
                ]);
                $conv = $this->makeConv('Berenice Bassa', '5551981870309');
                $res = $service->processIncomingMessage($conv, 'Oi! Acabei de fazer o pedido #XWZEH pelo site');
                $this->assertStringContainsString('#XWZEH', (string) $res['bot_message']->content);
                $this->assertStringContainsString('/sresralucchese/pagar/'.$ord->id, (string) $res['bot_message']->content);
                break;

            case 'complaint_takeover':
                $conv = $this->makeConv('Juliana', '5551999110108');
                $res = $service->processIncomingMessage($conv, 'Meu pedido veio faltando refrigerante');
                $conv->refresh();
                $this->assertEquals('human_takeover', $conv->status);
                $this->assertFalse($conv->ai_enabled);
                $this->assertStringContainsString('atendente humano', (string) $res['bot_message']->content);
                break;

            case 'explicit_handoff':
                $conv = $this->makeConv('Marcos', '5551999110109');
                $res = $service->processIncomingMessage($conv, 'Quero falar com atendente');
                $conv->refresh();
                $this->assertEquals('human_takeover', $conv->status);
                $this->assertStringContainsString('atendente', (string) $res['bot_message']->content);
                break;

            case 'expired_takeover':
                $conv = $this->makeConv('Elena', '5551999110110');
                $conv->update([
                    'status' => 'human_takeover',
                    'ai_enabled' => false,
                    'draft_cart' => ['human_takeover_until' => now()->subMinutes(5)->toIso8601String()],
                ]);
                $res = $service->processIncomingMessage($conv, '1 broto de milho');
                $conv->refresh();
                $this->assertEquals('bot_attending', $conv->status);
                $this->assertCount(1, $conv->draft_cart['items']);
                $this->assertNotNull($res['bot_message']);
                break;
        }
    }

    // =========================================================================
    // CATEGORY 12 (10 scenarios): Bridge Gemini media & humanization audit
    // =========================================================================

    public static function cat12MediaAndHumanizationProvider(): array
    {
        return [
            '111_bridge_audio_pizza_plus_bev' => ['audio_pizza_bev'],
            '112_bridge_audio_extra_item' => ['audio_extra_item'],
            '113_bridge_image_pix_receipt_unpaid' => ['img_receipt_unpaid'],
            '114_bridge_image_old_order_not_receipt' => ['img_old_order'],
            '115_bridge_image_pizza_do_dia_print' => ['img_pizza_do_dia'],
            '116_bridge_media_fallback_no_key' => ['media_no_key'],
            '117_first_name_concise_greeting' => ['first_name_greeting'],
            '118_no_menu_link_spam_within_6h' => ['no_link_spam'],
            '119_singular_sabor_and_no_double_md' => ['singular_no_md'],
            '120_parenthesized_duplicate_prefix_safe' => ['dup_paren_prefix'],
        ];
    }

    #[DataProvider('cat12MediaAndHumanizationProvider')]
    public function test_cat12_media_and_humanization(string $scenario): void
    {
        $service = app(OmnichannelAiService::class);

        switch ($scenario) {
            case 'audio_pizza_bev':
                config(['services.ai.gemini_key' => 'test-key']);
                Http::fake([
                    'https://generativelanguage.googleapis.com/*' => Http::response([
                        'candidates' => [['content' => ['parts' => [['text' => 'Quero 1 pizza grande de calabresa e 1 coca 2L']]]]],
                    ], 200),
                ]);
                $res = $this->postSignedBridgeWebhook([
                    'source' => 'whatsapp_bridge', 'event' => 'inbound_message',
                    'phone' => '5551999120111', 'remote_jid' => '5551999120111@s.whatsapp.net',
                    'message_id' => 'm111', 'customer_name' => 'Tiago', 'message' => '',
                    'media_type' => 'audio', 'media_base64' => base64_encode('OGG'), 'media_mime_type' => 'audio/ogg',
                ]);
                $res->assertOk();
                $this->assertCount(2, $res->json('draft_cart.items'));
                break;

            case 'audio_extra_item':
                config(['services.ai.gemini_key' => 'test-key']);
                Http::fake([
                    'https://generativelanguage.googleapis.com/*' => Http::response([
                        'candidates' => [['content' => ['parts' => [['text' => 'Esqueci, bota mais uma broto de milho']]]]],
                    ], 200),
                ]);
                $this->postSignedBridgeWebhook([
                    'source' => 'whatsapp_bridge', 'event' => 'inbound_message',
                    'phone' => '5551999120112', 'remote_jid' => '5551999120112@s.whatsapp.net',
                    'message_id' => 'm112a', 'customer_name' => 'Tiago', 'message' => '1 grande de calabresa',
                ])->assertOk();
                $res = $this->postSignedBridgeWebhook([
                    'source' => 'whatsapp_bridge', 'event' => 'inbound_message',
                    'phone' => '5551999120112', 'remote_jid' => '5551999120112@s.whatsapp.net',
                    'message_id' => 'm112b', 'customer_name' => 'Tiago', 'message' => '',
                    'media_type' => 'audio', 'media_base64' => base64_encode('OGG'), 'media_mime_type' => 'audio/ogg',
                ]);
                $res->assertOk();
                $this->assertCount(2, $res->json('draft_cart.items'));
                break;

            case 'img_receipt_unpaid':
                config(['services.ai.gemini_key' => 'test-key']);
                Http::fake([
                    'https://generativelanguage.googleapis.com/*' => Http::response([
                        'candidates' => [['content' => ['parts' => [['text' => 'Comprovante PIX no valor de R$ 85,00']]]]],
                    ], 200),
                ]);
                $ord = Order::create([
                    'status' => Order::STATUS_AWAITING_PAYMENT, 'type' => 'pickup',
                    'customer_name' => 'Berenice', 'customer_phone' => '5551999120113',
                    'total_amount' => 85, 'short_code' => 'PIX13', 'source_channel' => 'whatsapp_ai',
                ]);
                AiConversation::create([
                    'channel' => 'whatsapp', 'customer_name' => 'Berenice',
                    'customer_phone' => '5551999120113', 'external_recipient_id' => '5551999120113@s.whatsapp.net',
                    'status' => 'order_closed', 'ai_enabled' => true, 'last_order_id' => $ord->id,
                    'draft_cart' => ['items' => []], 'last_message_at' => now(),
                ]);
                $res = $this->postSignedBridgeWebhook([
                    'source' => 'whatsapp_bridge', 'event' => 'inbound_message',
                    'phone' => '5551999120113', 'remote_jid' => '5551999120113@s.whatsapp.net',
                    'message_id' => 'm113', 'customer_name' => 'Berenice', 'message' => '',
                    'media_type' => 'image', 'media_base64' => base64_encode('JPG'), 'media_mime_type' => 'image/jpeg',
                ]);
                $res->assertOk();
                $this->assertStringContainsString('comprovante', mb_strtolower((string) $res->json('reply')));
                break;

            case 'img_old_order':
                config(['services.ai.gemini_key' => 'test-key']);
                Http::fake([
                    'https://generativelanguage.googleapis.com/*' => Http::response([
                        'candidates' => [['content' => ['parts' => [['text' => 'Comprovante PIX antigo']]]]],
                    ], 200),
                ]);
                $ord = Order::create([
                    'status' => Order::STATUS_DELIVERED, 'type' => 'pickup',
                    'customer_name' => 'Berenice', 'customer_phone' => '5551999120114',
                    'total_amount' => 85, 'short_code' => 'OLD14', 'source_channel' => 'whatsapp_ai',
                ]);
                $ord->forceFill(['created_at' => now()->subDays(2)])->save();
                AiConversation::create([
                    'channel' => 'whatsapp', 'customer_name' => 'Berenice',
                    'customer_phone' => '5551999120114', 'external_recipient_id' => '5551999120114@s.whatsapp.net',
                    'status' => 'order_closed', 'ai_enabled' => true, 'last_order_id' => $ord->id,
                    'draft_cart' => ['items' => []], 'last_message_at' => now()->subDays(2),
                ]);
                $res = $this->postSignedBridgeWebhook([
                    'source' => 'whatsapp_bridge', 'event' => 'inbound_message',
                    'phone' => '5551999120114', 'remote_jid' => '5551999120114@s.whatsapp.net',
                    'message_id' => 'm114', 'customer_name' => 'Berenice', 'message' => '',
                    'media_type' => 'image', 'media_base64' => base64_encode('JPG'), 'media_mime_type' => 'image/jpeg',
                ]);
                $res->assertOk();
                $this->assertStringNotContainsString('segue pra cozinha', mb_strtolower((string) $res->json('reply')));
                break;

            case 'img_pizza_do_dia':
                config(['services.ai.gemini_key' => 'test-key']);
                Http::fake([
                    'https://generativelanguage.googleapis.com/*' => Http::response([
                        'candidates' => [['content' => ['parts' => [['text' => 'Print do cardápio mostrando Pizza do Dia']]]]],
                    ], 200),
                ]);
                $res = $this->postSignedBridgeWebhook([
                    'source' => 'whatsapp_bridge', 'event' => 'inbound_message',
                    'phone' => '5551999120115', 'remote_jid' => '5551999120115@s.whatsapp.net',
                    'message_id' => 'm115', 'customer_name' => 'Ali', 'message' => '',
                    'media_type' => 'image', 'media_base64' => base64_encode('JPG'), 'media_mime_type' => 'image/jpeg',
                ]);
                $res->assertOk();
                $this->assertCount(1, $res->json('draft_cart.items'));
                $this->assertEquals(80.0, (float) $res->json('draft_cart.subtotal'));
                break;

            case 'media_no_key':
                $res = $this->postSignedBridgeWebhook([
                    'source' => 'whatsapp_bridge', 'event' => 'inbound_message',
                    'phone' => '5551999120116', 'remote_jid' => '5551999120116@s.whatsapp.net',
                    'message_id' => 'm116', 'customer_name' => 'Pedro', 'message' => '',
                    'media_type' => 'audio', 'media_base64' => base64_encode('OGG'), 'media_mime_type' => 'audio/ogg',
                ]);
                $res->assertOk();
                $this->assertLessThan(160, mb_strlen((string) $res->json('reply')));
                break;

            case 'first_name_greeting':
                $conv = $this->makeConv('Adriano Luis Costa', '5551999120117');
                $res = $service->processIncomingMessage($conv, 'Boa noite');
                $reply = (string) $res['bot_message']->content;
                $this->assertStringContainsString('Adriano', $reply);
                $this->assertStringNotContainsString('Adriano Luis Costa', $reply);
                $this->assertLessThan(200, mb_strlen($reply));
                break;

            case 'no_link_spam':
                $conv = $this->makeConv('Camila', '5551999120118');
                $r1 = (string) $service->processIncomingMessage($conv, 'Oi')['bot_message']->content;
                $r2 = (string) $service->processIncomingMessage($conv->fresh(), 'Oi')['bot_message']->content;
                $this->assertStringContainsString('https://www.pedidofeito.tech/sresralucchese', $r1);
                $this->assertStringNotContainsString('https://www.pedidofeito.tech/sresralucchese', $r2);
                break;

            case 'singular_no_md':
                $conv = $this->makeConv('Fernanda', '5551999120119');
                $reply = (string) $service->processIncomingMessage($conv, 'Queria uma pizza de milho')['bot_message']->content;
                $this->assertStringContainsString('1 sabor', $reply);
                $this->assertHumanQuality($reply);
                break;

            case 'dup_paren_prefix':
                $aguaCom = Product::create([
                    'name' => 'Água Mineral (Com Gás)', 'category' => 'Bebidas',
                    'price' => 6.00, 'is_active_delivery' => true, 'show_on_digital_menu' => true,
                ]);
                $aguaSem = Product::create([
                    'name' => 'Água Mineral (Sem Gás)', 'category' => 'Bebidas',
                    'price' => 5.00, 'is_active_delivery' => true, 'show_on_digital_menu' => true,
                ]);
                $conv = $this->makeConv('Diego', '5551999120120');
                $service->processIncomingMessage($conv, 'Quero 1 água mineral sem gás');
                $conv->refresh();
                $this->assertCount(1, $conv->draft_cart['items']);
                $this->assertEquals($aguaSem->id, $conv->draft_cart['items'][0]['product_id']);
                $this->assertNotEquals($aguaCom->id, $conv->draft_cart['items'][0]['product_id']);
                break;
        }
    }
}

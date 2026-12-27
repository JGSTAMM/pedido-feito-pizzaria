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
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 1,000-scenario messy real-world WhatsApp stress test modeled directly from the
 * 350 historical client messages of Sr & Sra Lucchese Pizzaria (typos, slang,
 * broken punctuation, multi-line pastes, forgotten extra items, repeat orders,
 * Torres-RS addresses, payment shorthand, kitchen notes, and queue wait times).
 */
class Maya1000MessyOrdersStressTest extends TestCase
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

    private OmnichannelAiService $service;

    private int $phoneSeq = 100000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        config([
            'services.ai.gemini_key' => null,
            'services.ai.openai_key' => null,
            'app.url' => 'https://www.pedidofeito.tech',
        ]);

        $plan = SaasPlan::create([
            'name' => 'Plano Único',
            'slug' => 'plano-1000-'.uniqid(),
            'monthly_price' => 120,
            'trial_days' => 15,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->tenant = SaasTenant::create([
            'restaurant_name' => 'Sr & Sra Lucchese Pizzaria',
            'slug' => 'sresralucchese',
            'owner_name' => 'João Lucchese',
            'owner_email' => 'stress1000@test.local',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        app(TenantContext::class)->set($this->tenant);

        $openAll = [
            'monday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
            'tuesday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
            'wednesday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
            'thursday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
            'friday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
            'saturday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
            'sunday' => ['open' => '00:00', 'close' => '23:59', 'closed' => false],
        ];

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
            'opening_hours' => $openAll,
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

        foreach ([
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
        ] as $name => $price) {
            $this->flavors[$name] = PizzaFlavor::create([
                'name' => $name,
                'base_price' => $price,
                'is_active' => true,
                'is_active_delivery' => true,
                'show_on_digital_menu' => true,
            ]);
        }

        foreach ([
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
        ] as [$name, $cat, $price]) {
            $this->products[$name] = Product::create([
                'name' => $name,
                'category' => $cat,
                'price' => $price,
                'is_active_delivery' => true,
                'show_on_digital_menu' => true,
            ]);
        }

        foreach ([
            'Centro' => 12, 'Beira mar' => 12, 'Guarita' => 12, 'Itapeva' => 50,
            'Reserva das águas' => 25, 'Praia da cal' => 12, 'Getúlio Vargas' => 12,
            'Dunas' => 12, 'Faxinal' => 20, 'São Jorge' => 18, 'Centenário' => 18,
            'Engenho Velho' => 15, 'Salinas 1' => 15, 'Vila São João' => 25,
        ] as $name => $fee) {
            $this->neighborhoods[$name] = Neighborhood::create([
                'name' => $name,
                'city' => 'Torres',
                'delivery_fee' => $fee,
            ]);
        }

        $this->service = app(OmnichannelAiService::class);
    }

    private function freshConv(?string $name = null): AiConversation
    {
        $this->phoneSeq++;
        $realNames = [
            'João Silva',
            'Maria Souza',
            'Carlos Mendes',
            'Ana Paula',
            'Rafael Costa',
            'Juliana Lopes',
            'Diego Martins',
            'Camila Rocha',
            'Bruno Alves',
            'Fernanda Lima',
        ];
        $resolvedName = $name ?? $realNames[$this->phoneSeq % count($realNames)];

        return AiConversation::create([
            'channel' => 'whatsapp',
            'customer_name' => $resolvedName,
            'customer_phone' => '555199'.$this->phoneSeq,
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);
    }

    /**
     * @param  array<int, string>  $failures
     */
    private function checkQuality(string $id, string $reply, array &$failures): void
    {
        if (str_contains($reply, '**')) {
            $failures[] = "{$id}: double markdown bold (**)";
        }
        if (str_contains($reply, '1 sabores')) {
            $failures[] = "{$id}: grammar error '1 sabores'";
        }
        if (mb_strlen($reply) > 580) {
            $failures[] = "{$id}: reply too long (".mb_strlen($reply).' chars)';
        }
    }

    /**
     * @param  array<int, string>  $failures
     */
    private function assertBatchClean(string $batchName, int $executed, array $failures): void
    {
        $this->assertEquals(100, $executed, "{$batchName} must execute exactly 100 scenarios");
        if ($failures !== []) {
            $preview = implode("\n", array_slice($failures, 0, 25));
            $this->fail("{$batchName}: ".count($failures)." / 100 failures:\n{$preview}");
        }
    }

    // =========================================================================
    // BATCH 1 (#0001 - #0100): 100 messy single-pizza orders across all 49 flavors
    // =========================================================================
    public function test_batch_01_100_messy_single_pizza_orders_all_49_flavors(): void
    {
        $failures = [];
        $executed = 0;

        $flavorNames = array_keys($this->flavors);
        $messyAliases = [
            'Mussarela' => ['mozarela', 'muçarela', 'mussarella', 'MUSSARELA'],
            'Calabresa' => ['calabreza', 'calabressa', 'CALABRESA'],
            'Marguerita' => ['margarita', 'margerita', 'margherita'],
            'Portuguesa' => ['portugueza', 'PORTUGUESA'],
            'Bacon' => ['beicon', 'bacon'],
            'Frango com Catupiry' => ['frango catupiri', 'frango catupiry', 'frango e catupiry'],
            'Strogonoff de Carne' => ['estrogonofe de carne', 'strogonof carne', 'strogonoff carne'],
            'Strogonoff de Frango' => ['estrogonofe frango', 'strogonoff frango'],
            'Filé com Gorgonzola' => ['filé gorgonzola', 'file gorgonzola', 'filé e gorgonzola'],
            'Camarão ao 4 Queijos' => ['camarao 4 queijos', 'camarão aos 4 queijos', 'camarão com 4 queijos'],
            'Quatro Queijos' => ['4 queijos', 'quatro queijos'],
            'Cinco Queijos' => ['5 queijos', 'cinco queijos'],
            'Quatro Queijos com Bacon' => ['4 queijos bacon', '4 queijos com bacon'],
            'Lombo com Abacaxi' => ['lombo abacaxi', 'lombo e abacaxi'],
        ];

        $intros = [
            'oi quero um pizza', 'qro 01 pizza', 'me ve uma', 'manda 1', 'boa noite queria',
            'pfv 1 pizza', 'tele pizza', 'gostaria de 01 pizza', 'quero', 'opa manda',
        ];
        $grandeWords = ['grande', 'GRANDE', 'inteira', '12 fatias', 'grande,'];
        $brotoWords = ['broto', 'broro', 'brotin', 'brotinho', 'meia', 'pequena', '6 fatias'];

        for ($i = 0; $i < 100; $i++) {
            $executed++;
            $id = sprintf('#%04d', $i + 1);
            $flavorName = $flavorNames[$i % count($flavorNames)];
            $basePrice = (float) $this->flavors[$flavorName]->base_price;
            $isBroto = ($i >= 49);
            $expectedSize = $isBroto ? 'Broto' : 'Grande';
            $expectedPrice = $isBroto ? round(($basePrice / 2) + 5.0, 2) : $basePrice;

            $spokenFlavor = isset($messyAliases[$flavorName])
                ? $messyAliases[$flavorName][$i % count($messyAliases[$flavorName])]
                : mb_strtolower($flavorName);

            $intro = $intros[$i % count($intros)];
            $sizeWord = $isBroto
                ? $brotoWords[$i % count($brotoWords)]
                : $grandeWords[$i % count($grandeWords)];

            // Mix word order & messy punctuation (like real WhatsApp logs)
            $msg = match ($i % 5) {
                0 => "{$intro} {$sizeWord} de {$spokenFlavor}",
                1 => "{$spokenFlavor},{$sizeWord}",
                2 => "01 {$sizeWord} {$spokenFlavor} pfv",
                3 => "{$sizeWord}\n{$spokenFlavor}",
                default => "{$intro} {$spokenFlavor} {$sizeWord}!!",
            };

            $conv = $this->freshConv();
            $res = $this->service->processIncomingMessage($conv, $msg);
            $conv->refresh();
            $items = $conv->draft_cart['items'] ?? [];
            $reply = (string) ($res['bot_message']?->content ?? '');

            if (count($items) !== 1) {
                $failures[] = "{$id} [{$msg}]: expected 1 item, got ".count($items)." (flavor={$flavorName})";
                continue;
            }
            if (($items[0]['size_name'] ?? '') !== $expectedSize) {
                $failures[] = "{$id} [{$msg}]: expected size {$expectedSize}, got ".($items[0]['size_name'] ?? 'null');
            }
            if (! in_array($flavorName, (array) ($items[0]['flavor_names'] ?? []), true)) {
                $failures[] = "{$id} [{$msg}]: expected flavor {$flavorName}, got ".implode('/', (array) ($items[0]['flavor_names'] ?? []));
            }
            if (abs((float) $items[0]['subtotal'] - $expectedPrice) > 0.01) {
                $failures[] = "{$id} [{$msg}]: expected R\${$expectedPrice}, got R\$".$items[0]['subtotal'];
            }
            $this->checkQuality($id, $reply, $failures);
        }

        $this->assertBatchClean('Batch 01 (Single messy pizzas)', $executed, $failures);
    }

    // =========================================================================
    // BATCH 2 (#0101 - #0200): 100 messy multi-flavor pizzas (2 & 3 flavors)
    // =========================================================================
    public function test_batch_02_100_messy_multi_flavor_pizzas(): void
    {
        $failures = [];
        $executed = 0;

        $combos = [
            [['Camarão', 'Quatro Queijos', 'Filé com Gorgonzola'], 'Camarão, 4 queijos e filé com gorgonzola', 130.0],
            [['Camarão', 'Quatro Queijos', 'Filé'], "Camarão\n4 queijos\nfilé", 130.0],
            [['Filé', 'Filé com Gorgonzola', 'Strogonoff de Carne'], 'Filé, Filé com Gorgonzola e Strogonoff de carne', 125.0],
            [['Calabresa', 'Milho', 'Bacon'], '1/2 calabresa, milho e bacon', 85.0],
            [['Mussarela', 'Marguerita', 'Portuguesa'], 'mozarela, margarita e portugueza', 90.0],
            [['Quatro Queijos com Bacon', 'Pepperoni'], 'metade 4 queijos com bacon metade pepperoni', 100.0],
            [['Filé com Gorgonzola', 'Quatro Queijos'], 'filé gorgonzola/ 4 queijos', 125.0],
            [['Milho', 'Bacon'], 'milho é bacon', 85.0],
            [['Lombo', 'Milho', 'Bacon'], '1/2 lombo canadense e 1/2 milho e bacon', 90.0],
            [['Frango com Catupiry', 'Palmito', 'Tomate Seco'], 'frango catupiri,palmito,tomate seco', 90.0],
            [['Atum', 'Coração'], 'atum / coração', 120.0],
            [['Siri', 'Camarão'], 'siri e camarao', 130.0],
            [['Chocolate Preto com Morango', 'Banana com Doce de Leite'], 'chocolate preto com morango e banana com doce de leite', 90.0],
            [['Calabresa', 'Toscana', 'Salame'], "calabreza\ntoscana\nsalame", 90.0],
            [['Brócolis', 'Champignon', 'Palmito'], 'brocolis, champignon e palmito', 90.0],
            [['Alho', 'Napolitana', 'Vegetariana'], 'alho/napolitana/vegetariana', 85.0],
            [['Cinco Queijos', 'Frango Especial'], '5 queijos e frango especial', 95.0],
            [['Putanesca', 'Siciliana'], 'putanesca, siciliana', 95.0],
            [['Filé com Cebola', 'Filé com Alho'], 'filé com cebola e filé com alho', 125.0],
            [['Chocolate Branco', 'Floresta Negra'], 'chocolate branco e floresta negra', 90.0],
        ];

        for ($i = 0; $i < 100; $i++) {
            $executed++;
            $id = sprintf('#%04d', 101 + $i);
            [$expectedFlavors, $phrase, $expectedPrice] = $combos[$i % count($combos)];

            $conv = $this->freshConv();
            $mode = $i % 5;

            if ($mode === 0) {
                // Size first, flavors on 2nd message (like Adriano!)
                $this->service->processIncomingMessage($conv, 'Grande');
                $res = $this->service->processIncomingMessage($conv->fresh(), $phrase);
            } elseif ($mode === 1) {
                // Flavors first, then Grande on 2nd message
                $this->service->processIncomingMessage($conv, $phrase);
                $res = $this->service->processIncomingMessage($conv->fresh(), 'Grande');
            } elseif ($mode === 2) {
                // Single message with Grande prefix
                $res = $this->service->processIncomingMessage($conv, "Quero 1 grande: {$phrase}");
            } elseif ($mode === 3) {
                // Single message with "inteira" + messy spacing
                $res = $this->service->processIncomingMessage($conv, "01 pizza inteira   {$phrase}");
            } else {
                // "Pizza grande, 3 sabores" then flavors on next message (real log CONV 01a26735!)
                $this->service->processIncomingMessage($conv, 'Pizza grande, '.count($expectedFlavors).' sabores');
                $res = $this->service->processIncomingMessage($conv->fresh(), $phrase);
            }

            $conv->refresh();
            $items = $conv->draft_cart['items'] ?? [];
            $reply = (string) ($res['bot_message']?->content ?? '');

            if (count($items) !== 1) {
                $failures[] = "{$id} (mode={$mode}, phrase={$phrase}): expected 1 pizza, got ".count($items);
                continue;
            }
            $gotFlavors = (array) ($items[0]['flavor_names'] ?? []);
            sort($gotFlavors);
            $expSorted = $expectedFlavors;
            sort($expSorted);
            if ($gotFlavors !== $expSorted) {
                $failures[] = "{$id} (mode={$mode}, phrase={$phrase}): expected [".implode(', ', $expSorted).'], got ['.implode(', ', $gotFlavors).']';
            }
            if (abs((float) $items[0]['subtotal'] - $expectedPrice) > 0.01) {
                $failures[] = "{$id}: expected R\${$expectedPrice}, got R\$".$items[0]['subtotal'];
            }
            $this->checkQuality($id, $reply, $failures);
        }

        $this->assertBatchClean('Batch 02 (Multi-flavor messy)', $executed, $failures);
    }

    // =========================================================================
    // BATCH 3 (#0201 - #0300): 100 multi-pizza & ambiguous flavor scenarios
    // =========================================================================
    public function test_batch_03_100_multi_pizza_and_ambiguous_flavors(): void
    {
        $failures = [];
        $executed = 0;

        $templates = [
            // 0: Salgada + blank line + Meia chocolate morango -> Preto
            fn (int $i) => [
                ["Uma filé gorgonzola, camarão 4 queijos, margarita\n\nMeia chocolate morango", $i % 2 === 0 ? 'Preto' : '2'],
                2, 185.0,
            ],
            // 1: 1 grande + 1 broto + 2 refri lata + ambiguous chocolate
            fn (int $i) => [
                ['Quero 1 grande calabresa, 1 broto chocolate morango e 2 refri lata', $i % 2 === 0 ? 'Preto' : 'Branco'],
                3, 147.0,
            ],
            // 2: Bullet-formatted real WhatsApp paste (CONV 01a26cfe!)
            fn () => [
                ["Boa noite! Gostaria de fazer um pedido:\n\n🍕 1 pizza grande – 2 sabores:\n* Filé com cebola caramelizada\n* Camarão\n\n🍫 1 pizza broto:\n* Chocolate preto com morango"],
                2, 180.0,
            ],
            // 3: 2 separate messages before size ("Uma salgada..." then "Outra salgada..." then "grande") — CONV 01a29088!
            fn () => [
                ['Uma salgada frango catupiry, filé com gorgonzola e palmito.', 'Outra salgada camarão, quatro queijos e marguerita', 'grande'],
                2, 255.0,
            ],
            // 4: Explicit "Sabores\n..." list of 3 pizzas + "Todas grande" — CONV 01a2906c!
            fn () => [
                ["Sabores\nCalabresa\nMargarita\n5 Queijos", 'Todas grande'],
                3, 260.0,
            ],
            // 5: Ambiguous Strogonoff -> Carne or Frango
            fn (int $i) => [
                ['Quero 1 grande de strogonoff', $i % 2 === 0 ? 'Carne' : 'Frango'],
                1, 95.0,
            ],
            // 6: Ambiguous Chocolate paçoca + grande calabresa
            fn (int $i) => [
                ['1 grande calabresa e 1 meia chocolate paçoca', $i % 2 === 0 ? 'Branco' : 'Preto'],
                2, 135.0,
            ],
            // 7: Ambiguous Chocolate confete numeric choice
            fn (int $i) => [
                ['1 broto de chocolate com confete', $i % 2 === 0 ? '1' : '2'],
                1, 50.0,
            ],
            // 8: 2 grandes inline + 1 broto inline
            fn () => [
                ['1 grande calabresa, 1 grande portuguesa e 1 broto milho'],
                3, 222.5,
            ],
            // 9: 3 pizzas grandes iguais
            fn () => [
                ['Quero 3 pizzas grandes de mussarela'],
                1, 240.0,
            ],
        ];

        for ($i = 0; $i < 100; $i++) {
            $executed++;
            $id = sprintf('#%04d', 201 + $i);
            [$turns, $expLines, $expSubtotal] = $templates[$i % count($templates)]($i);

            $conv = $this->freshConv();
            $lastRes = null;
            foreach ($turns as $msg) {
                $lastRes = $this->service->processIncomingMessage($conv->fresh(), $msg);
            }
            $conv->refresh();
            $items = $conv->draft_cart['items'] ?? [];
            $reply = (string) ($lastRes['bot_message']?->content ?? '');

            if (count($items) !== $expLines) {
                $failures[] = "{$id} (tpl=".($i % 10).'): expected '.$expLines.' lines, got '.count($items).' ['.implode(' | ', collect($items)->pluck('name')->all()).']';
            } elseif (abs((float) $conv->draft_cart['subtotal'] - $expSubtotal) > 0.01) {
                $failures[] = "{$id} (tpl=".($i % 10)."): expected R\${$expSubtotal}, got R\$".$conv->draft_cart['subtotal'];
            }
            $this->checkQuality($id, $reply, $failures);
        }

        $this->assertBatchClean('Batch 03 (Multi-pizza & ambiguous)', $executed, $failures);
    }

    // =========================================================================
    // BATCH 4 (#0301 - #0400): 100 "Esqueci e pedi outra" MID-CHECKOUT scenarios
    // =========================================================================
    public function test_batch_04_100_forgotten_extra_items_mid_checkout(): void
    {
        $failures = [];
        $executed = 0;

        $additivePhrases = [
            'Esqueci, quero mais uma broto de milho',
            'Ah esqueci! Bota mais uma broto de milho',
            'Coloca tbm uma broto de milho',
            'Faltou uma broto de milho',
            'Manda junto uma broto de milho',
            'Aproveita e inclui uma broto de milho',
            'Quero mais uma broto de milho tb',
            'Põe outra broto de milho aí',
            'E mais uma meia de milho',
            'Adiciona uma broto de milho pfv',
        ];

        for ($i = 0; $i < 100; $i++) {
            $executed++;
            $id = sprintf('#%04d', 301 + $i);
            $conv = $this->freshConv();
            $case = $i % 10;
            $phrase = $additivePhrases[$i % count($additivePhrases)];

            if ($case === 0) {
                // At delivery_type
                $this->service->processIncomingMessage($conv, '1 grande de calabresa');
                $res = $this->service->processIncomingMessage($conv->fresh(), $phrase);
                $conv->refresh();
                if (count($conv->draft_cart['items']) !== 2 || abs((float) $conv->draft_cart['subtotal'] - 132.5) > 0.01) {
                    $failures[] = "{$id}: failed at delivery_type ({$phrase})";
                }
            } elseif ($case === 1) {
                // At address (must NOT save extra item as delivery_address!)
                $this->service->processIncomingMessage($conv, '1 grande de calabresa');
                $this->service->processIncomingMessage($conv->fresh(), 'Entrega');
                $res = $this->service->processIncomingMessage($conv->fresh(), $phrase);
                $conv->refresh();
                if (count($conv->draft_cart['items']) !== 2 || $conv->delivery_address !== null || $conv->draft_cart['awaiting'] !== 'address') {
                    $failures[] = "{$id}: failed at address (addr={$conv->delivery_address}, await={$conv->draft_cart['awaiting']})";
                }
            } elseif ($case === 2) {
                // At payment_method (must preserve pickup!)
                $this->service->processIncomingMessage($conv, '1 grande de calabresa');
                $this->service->processIncomingMessage($conv->fresh(), 'Retirada');
                $res = $this->service->processIncomingMessage($conv->fresh(), $phrase);
                $conv->refresh();
                if (count($conv->draft_cart['items']) !== 2 || $conv->delivery_type !== 'pickup' || $conv->draft_cart['awaiting'] !== 'payment_method') {
                    $failures[] = "{$id}: failed at payment_method";
                }
            } elseif ($case === 3) {
                // At confirm_order (must preserve pickup + pix & NOT close order prematurely!)
                $this->service->processIncomingMessage($conv, '1 grande de calabresa');
                $this->service->processIncomingMessage($conv->fresh(), 'Retirada');
                $this->service->processIncomingMessage($conv->fresh(), 'PIX');
                $res = $this->service->processIncomingMessage($conv->fresh(), $phrase);
                $conv->refresh();
                if ($res['order_created'] !== null || count($conv->draft_cart['items']) !== 2 || $conv->draft_cart['awaiting'] !== 'confirm_order') {
                    $failures[] = "{$id}: failed at confirm_order";
                }
            } elseif ($case === 4) {
                // Same pizza forgotten -> MUST sum quantity to 2!
                $this->service->processIncomingMessage($conv, '1 grande de calabresa');
                $this->service->processIncomingMessage($conv->fresh(), 'Retirada');
                $res = $this->service->processIncomingMessage($conv->fresh(), 'Esqueci, quero mais uma grande de calabresa');
                $conv->refresh();
                if (count($conv->draft_cart['items']) !== 1 || $conv->draft_cart['items'][0]['quantity'] !== 2 || abs((float) $conv->draft_cart['subtotal'] - 170.0) > 0.01) {
                    $failures[] = "{$id}: same pizza did not sum qty (qty=".($conv->draft_cart['items'][0]['quantity'] ?? 0).')';
                }
            } elseif ($case === 5) {
                // "Mais uma igual" / "Outra dessa"
                $this->service->processIncomingMessage($conv, '1 grande de portuguesa');
                $res = $this->service->processIncomingMessage($conv->fresh(), $i % 2 === 0 ? 'Esqueci, quero mais uma igual' : 'Bota outra dessa');
                $conv->refresh();
                if ($conv->draft_cart['items'][0]['quantity'] !== 2 || abs((float) $conv->draft_cart['subtotal'] - 180.0) > 0.01) {
                    $failures[] = "{$id}: mais uma igual failed";
                }
            } elseif ($case === 6) {
                // Forgotten pizza WITHOUT size at confirm_order -> asks size -> "Broto" -> returns to confirm_order!
                $this->service->processIncomingMessage($conv, '1 grande de calabresa');
                $this->service->processIncomingMessage($conv->fresh(), 'Retirada');
                $this->service->processIncomingMessage($conv->fresh(), '3');
                $this->service->processIncomingMessage($conv->fresh(), 'Esqueci, quero mais uma de bacon');
                $res = $this->service->processIncomingMessage($conv->fresh(), 'Broto');
                $conv->refresh();
                if (count($conv->draft_cart['items']) !== 2 || $conv->draft_cart['awaiting'] !== 'confirm_order' || $conv->payment_method !== 'pay_on_pickup') {
                    $failures[] = "{$id}: extra pizza without size lost checkout state";
                }
            } elseif ($case === 7) {
                // Forgotten beverage at confirm_order
                $this->service->processIncomingMessage($conv, '1 grande de calabresa');
                $this->service->processIncomingMessage($conv->fresh(), 'Retirada');
                $this->service->processIncomingMessage($conv->fresh(), '3');
                $res = $this->service->processIncomingMessage($conv->fresh(), 'Esqueci, coloca 1 coca 2L');
                $conv->refresh();
                if (count($conv->draft_cart['items']) !== 2 || abs((float) $conv->draft_cart['total'] - 105.0) > 0.01 || $conv->draft_cart['awaiting'] !== 'confirm_order') {
                    $failures[] = "{$id}: extra coca at confirm_order failed";
                }
            } elseif ($case === 8) {
                // Forgotten overlapping flavor pizza ("Esqueci, quero uma grande de calabresa e bacon") must ADD not overwrite!
                $this->service->processIncomingMessage($conv, '1 grande de calabresa');
                $res = $this->service->processIncomingMessage($conv->fresh(), 'Esqueci, quero mais uma grande de calabresa e bacon');
                $conv->refresh();
                if (count($conv->draft_cart['items']) !== 2 || abs((float) $conv->draft_cart['subtotal'] - 170.0) > 0.01) {
                    $failures[] = "{$id}: overlapping extra pizza overwrote 1st pizza";
                }
            } else {
                // Forgotten ambiguous chocolate pizza mid-checkout -> resolves Preto -> keeps 1st pizza!
                $this->service->processIncomingMessage($conv, '1 grande de calabresa');
                $this->service->processIncomingMessage($conv->fresh(), 'Retirada');
                $this->service->processIncomingMessage($conv->fresh(), 'Esqueci, bota mais uma meia chocolate morango');
                $res = $this->service->processIncomingMessage($conv->fresh(), 'Preto');
                $conv->refresh();
                if (count($conv->draft_cart['items']) !== 2 || abs((float) $conv->draft_cart['subtotal'] - 135.0) > 0.01) {
                    $failures[] = "{$id}: extra ambiguous chocolate failed";
                }
            }

            $this->checkQuality($id, (string) ($res['bot_message']?->content ?? ''), $failures);
        }

        $this->assertBatchClean('Batch 04 (Forgotten extra items mid-checkout)', $executed, $failures);
    }

    // =========================================================================
    // BATCH 5 (#0401 - #0500): 100 post-close extra orders (2nd & 3rd orders)
    // =========================================================================
    public function test_batch_05_100_post_close_extra_orders(): void
    {
        $failures = [];
        $executed = 0;

        for ($i = 0; $i < 100; $i++) {
            $executed++;
            $id = sprintf('#%04d', 401 + $i);
            $conv = $this->freshConv();
            $beforeCount = Order::count();
            $case = $i % 10;

            if ($case === 0) {
                // Ali exact flow: Broto Milho -> "Posso pedir outra?" -> Pizza do Dia -> Pagamento na retirada no crédito -> Sim
                foreach (['1 broto de milho', 'Retirada', '3', 'Sim', 'Posso pedir outra?', 'Uma pizza do dia tamanho grande', 'Pagamento na retirada no crédito', 'Sim'] as $m) {
                    $res = $this->service->processIncomingMessage($conv->fresh(), $m);
                }
                if (Order::count() - $beforeCount !== 2) {
                    $failures[] = "{$id}: Ali post-close extra order failed";
                }
            } elseif ($case === 1) {
                // Delivery #1 -> Extra #2 reusing address & fee with "Sim"
                foreach (['1 grande calabresa', 'Entrega na Rua A, 10 Centro', 'Dinheiro', 'Sim', 'Esqueci, quero mais uma broto de milho', 'Sim', 'Dinheiro', 'Sim'] as $m) {
                    $res = $this->service->processIncomingMessage($conv->fresh(), $m);
                }
                $ord2 = Order::latest('id')->first();
                if (Order::count() - $beforeCount !== 2 || abs((float) $ord2->delivery_fee - 12.0) > 0.01 || abs((float) $ord2->total_amount - 59.5) > 0.01) {
                    $failures[] = "{$id}: delivery reuse fee failed (fee=".($ord2?->delivery_fee).', total='.($ord2?->total_amount).')';
                }
            } elseif ($case === 2) {
                // Delivery #1 -> Extra #2 one-turn "Sim, PIX"
                foreach (['1 grande calabresa', 'Entrega na Rua A, 10 Guarita', 'Dinheiro', 'Sim', 'Quero mais uma broto de bacon', 'Sim, PIX', 'Sim'] as $m) {
                    $res = $this->service->processIncomingMessage($conv->fresh(), $m);
                }
                $ord2 = Order::latest('id')->first();
                if (Order::count() - $beforeCount !== 2 || abs((float) $ord2->delivery_fee - 12.0) > 0.01) {
                    $failures[] = "{$id}: one-turn Sim, PIX failed";
                }
            } elseif ($case === 3) {
                // Pickup #1 -> Delivery #2
                foreach (['1 broto milho', 'Retirada', '3', 'Sim', 'Quero mais uma grande mussarela', 'Entrega na Rua B, 20 Itapeva', 'Dinheiro', 'Sim'] as $m) {
                    $res = $this->service->processIncomingMessage($conv->fresh(), $m);
                }
                $ord2 = Order::latest('id')->first();
                if (Order::count() - $beforeCount !== 2 || $ord2->type !== 'delivery' || abs((float) $ord2->delivery_fee - 50.0) > 0.01) {
                    $failures[] = "{$id}: pickup->delivery extra order failed";
                }
            } elseif ($case === 4) {
                // Delivery #1 -> Pickup #2
                foreach (['1 grande calabresa', 'Entrega na Rua A, 10 Centro', 'Dinheiro', 'Sim', 'Quero mais uma broto de alho', '2', '3', 'Sim'] as $m) {
                    $res = $this->service->processIncomingMessage($conv->fresh(), $m);
                }
                $ord2 = Order::latest('id')->first();
                if (Order::count() - $beforeCount !== 2 || $ord2->type !== 'pickup' || (float) $ord2->delivery_fee !== 0.0) {
                    $failures[] = "{$id}: delivery->pickup extra order failed";
                }
            } elseif ($case === 5) {
                // Delivery #1 -> "1" new address (must ask new address, never free R$0 delivery)
                foreach (['1 grande calabresa', 'Entrega na Rua A, 10 Centro', 'Dinheiro', 'Sim', 'Quero mais uma broto de milho', '1', 'Rua Nova, 99 Faxinal', 'Dinheiro', 'Sim'] as $m) {
                    $res = $this->service->processIncomingMessage($conv->fresh(), $m);
                }
                $ord2 = Order::latest('id')->first();
                if (Order::count() - $beforeCount !== 2 || abs((float) $ord2->delivery_fee - 20.0) > 0.01) {
                    $failures[] = "{$id}: new address option 1 failed (fee=".($ord2?->delivery_fee).')';
                }
            } elseif ($case === 6) {
                // 3 consecutive orders in same conversation!
                foreach (['1 broto milho', 'Retirada', '3', 'Sim', '1 broto bacon', 'Sim', '3', 'Sim', '1 broto alho', 'Sim', '3', 'Sim'] as $m) {
                    $res = $this->service->processIncomingMessage($conv->fresh(), $m);
                }
                if (Order::count() - $beforeCount !== 3) {
                    $failures[] = "{$id}: 3 consecutive orders failed (created=".(Order::count() - $beforeCount).')';
                }
            } elseif ($case === 7) {
                // Duplicate "Confirmo" 4s after closing -> must NOT create 2nd order nor say "não tenho itens"
                foreach (['1 broto milho', 'Retirada', '3', 'Sim', 'Confirmo'] as $m) {
                    $res = $this->service->processIncomingMessage($conv->fresh(), $m);
                }
                if (Order::count() - $beforeCount !== 1 || str_contains(mb_strtolower((string) $res['bot_message']->content), 'não tenho')) {
                    $failures[] = "{$id}: duplicate Confirmo handling failed";
                }
            } elseif ($case === 8) {
                // Direct extra beverage only after closing pizza order!
                foreach (['1 grande calabresa', 'Retirada', '3', 'Sim', 'Esqueci a bebida, bota 1 coca 2L', 'Sim', '3', 'Sim'] as $m) {
                    $res = $this->service->processIncomingMessage($conv->fresh(), $m);
                }
                $ord2 = Order::latest('id')->first();
                if (Order::count() - $beforeCount !== 2 || abs((float) $ord2->total_amount - 20.0) > 0.01) {
                    $failures[] = "{$id}: extra beverage-only 2nd order failed";
                }
            } else {
                // "Esqueci de pedir outra" -> then 2 pizzas in 2nd order!
                foreach (['1 broto milho', 'Retirada', '3', 'Sim', 'Esqueci de pedir outra', '1 grande calabresa e 1 broto bacon', 'Sim', '3', 'Sim'] as $m) {
                    $res = $this->service->processIncomingMessage($conv->fresh(), $m);
                }
                $ord2 = Order::latest('id')->first();
                if (Order::count() - $beforeCount !== 2 || abs((float) $ord2->total_amount - 132.5) > 0.01) {
                    $failures[] = "{$id}: 2-pizza extra order failed";
                }
            }

            $this->checkQuality($id, (string) ($res['bot_message']?->content ?? ''), $failures);
        }

        $this->assertBatchClean('Batch 05 (Post-close extra orders)', $executed, $failures);
    }

    // =========================================================================
    // BATCH 6 (#0501 - #0600): 100 promo, borders & beverage scenarios
    // =========================================================================
    public function test_batch_06_100_promo_borders_and_beverages(): void
    {
        $failures = [];
        $executed = 0;

        $scenarios = [
            [['Uma pizza do dia grande'], 1, 80.0],
            [['2 pizzas do dia'], 1, 160.0],
            [['Quero pedir 3 pizzas do dia'], 1, 240.0],
            [['2 pizzas do dia e 1 coca 2L'], 2, 180.0],
            [['1 grande calabresa com borda de catupiry'], 1, 115.0],
            [['1 grande mussarela', 'coloca borda de cheddar'], 1, 110.0],
            [['1 grande chocolate preto com borda de chocolate com avela'], 1, 115.0],
            [['1 broto de calabresa com borda de catupiry'], 1, 47.5],
            [['1 grande milho e 2 refri lata'], 2, 97.0],
            [['1 grande calabresa e 1 guaraná 2 litros'], 2, 105.0],
            [['1 grande bacon e 1 coca zero 600ml'], 2, 93.0],
            [['um refri', 'lata'], 1, 6.0],
            [['um refri', '600ml'], 1, 8.0],
            [['um refri', '2 litros'], 1, 20.0],
            [['uma água sem gás'], 1, 5.0],
            [['2 águas com gás'], 1, 10.0],
            [['1 cerveja long neck'], 1, 15.0],
            [['2 cervejas latão'], 1, 30.0],
            [['1 suco integral'], 1, 8.0],
            [['1 grande calabresa', 'um refri', 'deixa sem refri'], 1, 85.0],
        ];

        for ($i = 0; $i < 100; $i++) {
            $executed++;
            $id = sprintf('#%04d', 501 + $i);
            [$turns, $expLines, $expSub] = $scenarios[$i % count($scenarios)];

            $conv = $this->freshConv();
            $res = null;
            foreach ($turns as $msg) {
                $res = $this->service->processIncomingMessage($conv->fresh(), $msg);
            }
            $conv->refresh();
            $items = $conv->draft_cart['items'] ?? [];

            if (count($items) !== $expLines || abs((float) $conv->draft_cart['subtotal'] - $expSub) > 0.01) {
                $failures[] = "{$id} [".implode(' -> ', $turns)."]: expected {$expLines} lines R\${$expSub}, got ".count($items).' lines R$'.$conv->draft_cart['subtotal'];
            }
            $this->checkQuality($id, (string) ($res['bot_message']?->content ?? ''), $failures);
        }

        $this->assertBatchClean('Batch 06 (Promo, borders & beverages)', $executed, $failures);
    }

    // =========================================================================
    // BATCH 7 (#0601 - #0700): 100 messy payment scenarios
    // =========================================================================
    public function test_batch_07_100_messy_payments(): void
    {
        $failures = [];
        $executed = 0;

        $cases = [
            [['1 broto milho', 'Retirada', 'Cartao', 'Pgto na retirada'], 'pickup', 'pay_on_pickup', 'confirm_order'],
            [['1 broto milho', 'Retirada', 'Cartão', 'pagto no balcão'], 'pickup', 'pay_on_pickup', 'confirm_order'],
            [['1 broto milho', 'Retirada', 'Crédito', 'Cartão on-line'], 'pickup', 'credit_card', 'confirm_order'],
            [['1 broto milho', 'Retirada', 'Débito', 'pelo link'], 'pickup', 'credit_card', 'confirm_order'],
            [['1 broto milho', 'Pagamento na retirada no crédito'], 'pickup', 'pay_on_pickup', 'confirm_order'],
            [['1 broto milho', 'No débito na retirada'], 'pickup', 'pay_on_pickup', 'confirm_order'],
            [['1 broto milho', 'Vamos pegar aí', 'Pagamento na hora'], 'pickup', 'pay_on_pickup', 'confirm_order'],
            [['1 grande calabresa', 'Entrega na Rua A, 10 Centro', 'Pagar pix'], 'delivery', 'pix', 'confirm_order'],
            [['1 grande calabresa', 'Entrega na Rua A, 10 Centro', 'Dinheiro troco pra 150'], 'delivery', 'cash', 'confirm_order'],
            [['1 grande calabresa', 'Entrega na Rua A, 10 Centro', 'Cartão na entrega'], 'delivery', 'pix', 'payment_method'],
            [['1 grande calabresa', 'Entrega na Rua A, 10 Centro', 'Pode trazer maquininha?'], 'delivery', 'pix', 'payment_method'],
            [['1 grande calabresa', 'Entrega na Rua A, 10 Centro', 'Pago na hora'], 'delivery', 'pix', 'payment_method'],
            [['1 grande calabresa', 'Entrega na Rua A, 10 Centro', 'Cartão on-line'], 'delivery', 'credit_card', 'confirm_order'],
            [['1 grande calabresa', 'Entrega na Rua A, 10 Centro', '2'], 'delivery', 'credit_card', 'confirm_order'],
            [['1 grande calabresa', 'Entrega na Rua A, 10 Centro', '3'], 'delivery', 'cash', 'confirm_order'],
            [['1 grande calabresa', 'Retirada', '1'], 'pickup', 'pix', 'confirm_order'],
            [['1 grande calabresa', 'Retirada', '2'], 'pickup', 'credit_card', 'confirm_order'],
            [['1 grande calabresa', 'Retirada', '3'], 'pickup', 'pay_on_pickup', 'confirm_order'],
            [['1 grande calabresa', 'Retirada', '3', 'Entrega na Rua A, 10 Centro'], 'delivery', 'pix', 'payment_method'],
            [['1 grande calabresa', 'Retirada', 'PIX', 'Na verdade pago no balcão'], 'pickup', 'pay_on_pickup', 'confirm_order'],
        ];

        for ($i = 0; $i < 100; $i++) {
            $executed++;
            $id = sprintf('#%04d', 601 + $i);
            [$turns, $expDel, $expPay, $expAwait] = $cases[$i % count($cases)];

            $conv = $this->freshConv();
            $res = null;
            foreach ($turns as $msg) {
                $res = $this->service->processIncomingMessage($conv->fresh(), $msg);
            }
            $conv->refresh();

            if ($conv->delivery_type !== $expDel || $conv->payment_method !== $expPay || $conv->draft_cart['awaiting'] !== $expAwait) {
                $failures[] = "{$id} [".implode(' -> ', $turns)."]: expected ({$expDel},{$expPay},{$expAwait}), got ({$conv->delivery_type},{$conv->payment_method},{$conv->draft_cart['awaiting']})";
            }
            $this->checkQuality($id, (string) ($res['bot_message']?->content ?? ''), $failures);
        }

        $this->assertBatchClean('Batch 07 (Messy payments)', $executed, $failures);
    }

    // =========================================================================
    // BATCH 8 (#0701 - #0800): 100 Torres-RS real addresses & pickup expressions
    // =========================================================================
    public function test_batch_08_100_real_torres_addresses_and_pickups(): void
    {
        $failures = [];
        $executed = 0;

        $cases = [
            [['1 grande calabresa', 'Entrega na Rua Água Viva, 120 Centro'], 'delivery', 12.0, 1, 'payment_method'],
            [['1 grande calabresa', 'Entrega no Condomínio Reserva das Águas, casa 15'], 'delivery', 25.0, 1, 'payment_method'],
            [['1 grande calabresa', "Bairro Getúlio Vargas\nAv Cristóvão Colombo, 1420\nAtrás do campo do mar azul"], 'delivery', 12.0, 1, 'payment_method'],
            [['1 grande calabresa', 'Entregar no Guaritas Park hotel - Apto 105'], 'delivery', 12.0, 1, 'payment_method'],
            [['1 grande calabresa', 'Rua Edmundo Ferreira Porto, 2001, Itapeva'], 'delivery', 50.0, 1, 'payment_method'],
            [['1 grande calabresa', 'Rua São Pedro, 517 Praia da Cal'], 'delivery', 12.0, 1, 'payment_method'],
            [['1 grande calabresa', 'Av. Beira Mar, 400'], 'delivery', 12.0, 1, 'payment_method'],
            [['1 grande calabresa', 'Entrega na Av Stella Maris, 200 Centro'], 'delivery', 12.0, 1, 'payment_method'],
            [['1 grande calabresa', 'Rua das Flores, 55 São Jorge'], 'delivery', 18.0, 1, 'payment_method'],
            [['1 grande calabresa', 'Rua Principal, 88 Faxinal'], 'delivery', 20.0, 1, 'payment_method'],
            [['1 grande calabresa', 'Travessa Azul, 12 Centenário'], 'delivery', 18.0, 1, 'payment_method'],
            [['1 grande calabresa', 'Estrada Geral, 300 Vila São João'], 'delivery', 25.0, 1, 'payment_method'],
            [['1 grande calabresa', 'Entrega', 'Coronel João Fernandes 226 Centro'], 'delivery', 12.0, 1, 'payment_method'],
            [['1 grande calabresa', 'Entrega', 'Casa azul perto da praça 145'], 'delivery', 0.0, 1, 'payment_method'],
            [['1 grande calabresa', 'Eu retiro ai'], 'pickup', 0.0, 1, 'payment_method'],
            [['1 grande calabresa', 'Vou buscar aí no balcão'], 'pickup', 0.0, 1, 'payment_method'],
            [['1 grande calabresa', 'Buscamos na pizzaria'], 'pickup', 0.0, 1, 'payment_method'],
            [['1 grande calabresa', 'Vamos pegar aí'], 'pickup', 0.0, 1, 'payment_method'],
            [['1 grande calabresa', 'Psra retirada'], 'pickup', 0.0, 1, 'payment_method'],
            [['1 grande calabresa', '2'], 'pickup', 0.0, 1, 'payment_method'],
        ];

        for ($i = 0; $i < 100; $i++) {
            $executed++;
            $id = sprintf('#%04d', 701 + $i);
            [$turns, $expType, $expFee, $expItems, $expAwait] = $cases[$i % count($cases)];

            $conv = $this->freshConv();
            $res = null;
            foreach ($turns as $msg) {
                $res = $this->service->processIncomingMessage($conv->fresh(), $msg);
            }
            $conv->refresh();

            if ($conv->delivery_type !== $expType || abs((float) $conv->delivery_fee - $expFee) > 0.01 || count($conv->draft_cart['items']) !== $expItems || $conv->draft_cart['awaiting'] !== $expAwait) {
                $failures[] = "{$id} [".implode(' -> ', $turns)."]: expected ({$expType},R\${$expFee},{$expItems},{$expAwait}), got ({$conv->delivery_type},R\${$conv->delivery_fee},".count($conv->draft_cart['items']).",{$conv->draft_cart['awaiting']})";
            }
            $this->checkQuality($id, (string) ($res['bot_message']?->content ?? ''), $failures);
        }

        $this->assertBatchClean('Batch 08 (Torres addresses & pickups)', $executed, $failures);
    }

    // =========================================================================
    // BATCH 9 (#0801 - #0900): 100 kitchen notes, edits, negations & cancels
    // =========================================================================
    public function test_batch_09_100_notes_edits_negations_and_cancels(): void
    {
        $failures = [];
        $executed = 0;

        $cases = [
            [['1 grande de filé com batata palha por cima'], 1, 'palha', false],
            [['1 grande de filé mas com palha por cima'], 1, 'palha', false],
            [['1 grande marguerita com gorgonzola'], 1, 'gorgonzola', false],
            [['1 grande calabresa sem cebola'], 1, 'sem cebola', false],
            [['1 grande portuguesa tirar azeitona'], 1, 'tirar azeitona', false],
            [['1 grande calabresa', 'bem assada por favor'], 1, 'bem assada', false],
            [['1 grande calabresa', 'pouco sal'], 1, 'pouco sal', false],
            [['1 grande calabresa', 'Não pedi toscana'], 1, null, false],
            [['1 grande calabresa', 'Nunca pedi palmito'], 1, null, false],
            [['1 grande calabresa e 1 broto milho', 'Tira a pizza grande'], 1, null, false],
            [['1 grande calabresa e 1 broto milho', 'Não quero a pizza grande,somente a broro'], 1, null, false],
            [['1 grande calabresa e 1 broto milho', 'Eu quero somente a pizza broto'], 1, null, false],
            [['1 grande calabresa e 1 broto milho', 'Cancela a pizza grande'], 1, null, false],
            [['1 grande calabresa e 1 broto milho', 'Tira a de milho'], 1, null, false],
            [['1 grande calabresa', 'Retirada', 'PIX', 'Ok, duplica'], 1, null, false],
            [['1 grande calabresa e 1 broto milho', 'Retirada', 'PIX', 'Ok, tira a grande'], 1, null, false],
            [['1 grande calabresa', 'Cancela tudo'], 0, null, false],
            [['1 grande calabresa', 'Esquece, cancela tudo'], 0, null, false],
            [['1 grande calabresa', 'Zerar pedido'], 0, null, false],
            [['1 grande calabresa', 'Eu não quero o pedido antigo'], 0, null, false],
        ];

        for ($i = 0; $i < 100; $i++) {
            $executed++;
            $id = sprintf('#%04d', 801 + $i);
            [$turns, $expCount, $expNote, $expOrder] = $cases[$i % count($cases)];

            $conv = $this->freshConv();
            $res = null;
            foreach ($turns as $msg) {
                $res = $this->service->processIncomingMessage($conv->fresh(), $msg);
            }
            $conv->refresh();
            $items = $conv->draft_cart['items'] ?? [];

            if (count($items) !== $expCount || ($res['order_created'] !== null) !== $expOrder) {
                $failures[] = "{$id} [".implode(' -> ', $turns)."]: expected {$expCount} items, got ".count($items);
            } elseif ($expNote !== null && ! str_contains(mb_strtolower((string) ($items[0]['notes'] ?? '')), $expNote)) {
                $failures[] = "{$id}: expected note '{$expNote}', got '".($items[0]['notes'] ?? '')."'";
            }
            $this->checkQuality($id, (string) ($res['bot_message']?->content ?? ''), $failures);
        }

        $this->assertBatchClean('Batch 09 (Notes, edits, negations & cancels)', $executed, $failures);
    }

    // =========================================================================
    // BATCH 10 (#0901 - #1000): 100 wait-time, rodízio, stock, reviews & quality
    // =========================================================================
    public function test_batch_10_100_wait_time_rodizio_reviews_and_edge_cases(): void
    {
        $failures = [];
        $executed = 0;

        for ($i = 0; $i < 100; $i++) {
            $executed++;
            $id = sprintf('#%04d', 901 + $i);
            $case = $i % 10;

            if ($case === 0) {
                // Wait time question never returns R$ 80,00
                $conv = $this->freshConv();
                $msg = ['Quanto tempo?', 'Quanto tempo para retirada?', 'Demora muito?', 'Qual o tempo de espera?'][$i % 4];
                $res = $this->service->processIncomingMessage($conv, $msg);
                $reply = (string) $res['bot_message']->content;
                if (! str_contains($reply, 'min') || str_contains($reply, 'R$ 80,00')) {
                    $failures[] = "{$id} [{$msg}]: bad wait-time reply: {$reply}";
                }
            } elseif ($case === 1) {
                // Rodízio / à la carte
                $conv = $this->freshConv();
                $msg = ['Qual o valor do rodízio?', 'Tem rodízio?', 'Valor da lacarte?', 'Como funciona a la carte?'][$i % 4];
                $res = $this->service->processIncomingMessage($conv, $msg);
                $reply = mb_strtolower((string) $res['bot_message']->content);
                if (! str_contains($reply, 'à la carte')) {
                    $failures[] = "{$id} [{$msg}]: missing à la carte answer";
                }
            } elseif ($case === 2) {
                // Order + wait time in same message keeps item!
                $conv = $this->freshConv();
                $res = $this->service->processIncomingMessage($conv, 'Quero 1 grande de calabresa, quanto tempo demora?');
                $conv->refresh();
                $reply = (string) $res['bot_message']->content;
                if (count($conv->draft_cart['items']) !== 1) {
                    $failures[] = "{$id}: dropped pizza on combined wait-time message";
                }
            } elseif ($case === 3) {
                // Pure price quote without mutating cart
                $conv = $this->freshConv();
                $this->service->processIncomingMessage($conv, 'Calabresa');
                $res = $this->service->processIncomingMessage($conv->fresh(), $i % 2 === 0 ? 'Qual o valor da grande?' : 'Quanto??');
                $conv->refresh();
                $reply = (string) $res['bot_message']->content;
                if (! empty($conv->draft_cart['items']) || ! str_contains($reply, '85,00')) {
                    $failures[] = "{$id}: price quote mutated cart or wrong price";
                }
            } elseif ($case === 4) {
                // Pending review MUST NOT hijack "1 grande de calabresa" or "2 brotos de milho"!
                $conv = $this->freshConv();
                $ord = Order::create([
                    'status' => Order::STATUS_DELIVERED, 'type' => 'pickup',
                    'customer_name' => 'Cliente Rev', 'customer_phone' => $conv->customer_phone,
                    'total_amount' => 85, 'short_code' => 'R'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'source_channel' => 'whatsapp_ai',
                ]);
                OrderReview::create([
                    'order_id' => $ord->id, 'customer_name' => 'Cliente Rev',
                    'customer_phone' => $conv->customer_phone, 'source' => 'whatsapp', 'sent_at' => now()->subHour(),
                ]);
                $res = $this->service->processIncomingMessage($conv, $i % 2 === 0 ? '1 grande de calabresa' : '2 brotos de milho');
                $conv->refresh();
                $reply = (string) ($res['bot_message']?->content ?? '');
                if (count($conv->draft_cart['items']) !== 1 || OrderReview::where('order_id', $ord->id)->value('answered_at') !== null) {
                    $failures[] = "{$id}: OrderReview hijacked new pizza order!";
                }
            } elseif ($case === 5) {
                // Post-order passive thanks
                $conv = $this->freshConv();
                $ord = Order::create([
                    'status' => Order::STATUS_PREPARING, 'type' => 'pickup',
                    'customer_name' => 'Arthur', 'customer_phone' => $conv->customer_phone,
                    'total_amount' => 85, 'short_code' => 'T'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'source_channel' => 'whatsapp_ai',
                ]);
                $conv->update(['last_order_id' => $ord->id]);
                $msg = ['Obrigado, fico no aguardo.', 'Obrigada', 'Valeu', 'Ok'][$i % 4];
                $res = $this->service->processIncomingMessage($conv->fresh(), $msg);
                $reply = (string) $res['bot_message']->content;
                if (! str_contains($reply, 'Por nada') || mb_strlen($reply) > 120) {
                    $failures[] = "{$id} [{$msg}]: bad thanks reply ({$reply})";
                }
            } elseif ($case === 6) {
                // First name only + no menu link spam on 2nd greeting
                $conv = $this->freshConv('Mauricio-oeste Marine');
                $r1 = (string) $this->service->processIncomingMessage($conv, 'Oi')['bot_message']->content;
                $r2 = (string) $this->service->processIncomingMessage($conv->fresh(), 'Oi')['bot_message']->content;
                $reply = $r2;
                if (! str_contains($r1, 'Mauricio') || str_contains($r1, 'Marine') || str_contains($r2, 'https://')) {
                    $failures[] = "{$id}: name or menu link spam failed";
                }
            } elseif ($case === 7) {
                // Post-order complaint -> immediate human_takeover
                $conv = $this->freshConv();
                $msg = ['O refrigerante não veio com as pizzas', 'Diz que foi entregue mas não chegou', 'Veio faltando a borda'][$i % 3];
                $res = $this->service->processIncomingMessage($conv, $msg);
                $conv->refresh();
                $reply = (string) $res['bot_message']->content;
                if ($conv->status !== 'human_takeover') {
                    $failures[] = "{$id} [{$msg}]: complaint did not escalate to human_takeover";
                }
            } elseif ($case === 8) {
                // Suspicious profile name -> asks real name before confirm
                $conv = $this->freshConv(['~emyy', 'Raafih 💋', 'Hainzenreder 🍺🍺🍺', '123456'][$i % 4]);
                $this->service->processIncomingMessage($conv, '1 broto de milho');
                $this->service->processIncomingMessage($conv->fresh(), 'Retirada');
                $res = $this->service->processIncomingMessage($conv->fresh(), '3');
                $conv->refresh();
                $reply = (string) $res['bot_message']->content;
                if ($conv->draft_cart['awaiting'] !== 'customer_name') {
                    $failures[] = "{$id}: suspicious profile name not caught";
                }
            } else {
                // Flexible confirmation ("Sim retirar", "Sim, pode mandar", "Tudo certo")
                $conv = $this->freshConv();
                $this->service->processIncomingMessage($conv, '1 broto de milho');
                $this->service->processIncomingMessage($conv->fresh(), 'Retirada');
                $this->service->processIncomingMessage($conv->fresh(), '3');
                $confMsg = ['Sim retirar', 'Sim pode mandar', 'Tudo certo', 'Beleza pode fechar'][$i % 4];
                $res = $this->service->processIncomingMessage($conv->fresh(), $confMsg);
                $reply = (string) $res['bot_message']->content;
                if ($res['order_created'] === null) {
                    $failures[] = "{$id} [{$confMsg}]: flexible confirmation did not create order";
                }
            }

            $this->checkQuality($id, $reply, $failures);
        }

        $this->assertBatchClean('Batch 10 (Wait time, rodízio, reviews & quality)', $executed, $failures);
    }
}

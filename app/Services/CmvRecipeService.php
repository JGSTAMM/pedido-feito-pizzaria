<?php

namespace App\Services;

use App\Models\Ingredient;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PizzaFlavor;
use App\Models\Product;
use App\Models\ProductRecipe;

class CmvRecipeService
{
    /**
     * Unit conversion factors relative to each family's base unit.
     * Families are strictly isolated: mass (g/kg), volume (ml/l), count (un).
     */
    private const UNIT_FAMILIES = [
        'g' => ['family' => 'mass', 'factor' => 1.0],
        'kg' => ['family' => 'mass', 'factor' => 1000.0],
        'ml' => ['family' => 'volume', 'factor' => 1.0],
        'l' => ['family' => 'volume', 'factor' => 1000.0],
        'un' => ['family' => 'count', 'factor' => 1.0],
    ];

    public function normalizeUnit(?string $unit): string
    {
        $u = strtolower(trim((string) $unit));

        return match ($u) {
            'k', 'kg', 'quilo', 'quilos' => 'kg',
            'g', 'gr', 'grama', 'gramas' => 'g',
            'l', 'lt', 'litro', 'litros' => 'l',
            'ml', 'mililitro', 'mililitros' => 'ml',
            default => 'un',
        };
    }

    /**
     * Converts $quantity from $fromUnit to $toUnit.
     * Returns null when the two units belong to incompatible families (e.g., kg vs ml).
     */
    public function convertQuantity(float $quantity, string $fromUnit, string $toUnit): ?float
    {
        $from = self::UNIT_FAMILIES[$this->normalizeUnit($fromUnit)] ?? null;
        $to = self::UNIT_FAMILIES[$this->normalizeUnit($toUnit)] ?? null;

        if (! $from || ! $to || $from['family'] !== $to['family']) {
            return null;
        }

        if ($to['factor'] <= 0) {
            return null;
        }

        return ($quantity * $from['factor']) / $to['factor'];
    }

    /**
     * Computes usable effective unit cost (BRL) accounting for prep_loss_percent.
     * E.g. R$ 40/kg with 20% prep loss -> usable yield is 0.8 -> R$ 50/usable kg.
     */
    public function effectiveUnitCostBrl(Ingredient $ingredient): float
    {
        $rawCost = ((int) $ingredient->unit_cost_cents) / 100;
        $loss = max(0.0, min(95.0, (float) ($ingredient->prep_loss_percent ?? 0)));
        $yieldFactor = (100.0 - $loss) / 100.0;

        if ($yieldFactor <= 0) {
            return $rawCost;
        }

        return $rawCost / $yieldFactor;
    }

    /**
     * Recalculates unit_cost_cents for all 'prepared' ingredients in cascade order
     * from their sub-recipes (up to 5 dependency depth levels with cycle guard).
     */
    public function recalculatePreparedIngredients(): void
    {
        for ($pass = 0; $pass < 5; $pass++) {
            $prepared = Ingredient::where('kind', Ingredient::KIND_PREPARED)
                ->with(['subRecipes.child'])
                ->get();

            if ($prepared->isEmpty()) {
                return;
            }

            $changed = false;
            /** @var Ingredient $item */
            foreach ($prepared as $item) {
                if ($item->subRecipes->isEmpty()) {
                    continue;
                }

                $batchCostBrl = 0.0;
                foreach ($item->subRecipes as $sub) {
                    if (! $sub->child || (string) $sub->child->id === (string) $item->id) {
                        continue;
                    }
                    $converted = $this->convertQuantity(
                        (float) $sub->quantity,
                        (string) $sub->unit,
                        (string) $sub->child->unit
                    );
                    if ($converted === null) {
                        continue;
                    }
                    $batchCostBrl += $converted * $this->effectiveUnitCostBrl($sub->child);
                }

                $yieldQty = max(0.0001, (float) ($item->yield_quantity ?: 1));
                $yieldUnit = (string) ($item->yield_unit ?: $item->unit);
                $yieldInItemUnit = $this->convertQuantity($yieldQty, $yieldUnit, (string) $item->unit) ?? $yieldQty;
                if ($yieldInItemUnit <= 0) {
                    $yieldInItemUnit = 1.0;
                }

                $costPerUnitCents = (int) round(($batchCostBrl / $yieldInItemUnit) * 100);
                if ((int) $item->unit_cost_cents !== $costPerUnitCents) {
                    $item->update(['unit_cost_cents' => $costPerUnitCents]);
                    $changed = true;
                }
            }

            if (! $changed) {
                break;
            }
        }
    }

    public function resolveRecipeableClass(string $type): string
    {
        return match (strtolower(trim($type))) {
            'pizza_flavor', strtolower(PizzaFlavor::class) => PizzaFlavor::class,
            default => Product::class,
        };
    }

    /**
     * Evaluates full technical sheet cost, margin %, CMV %, and unit compatibility warnings.
     *
     * @return array<string, mixed>
     */
    public function evaluateRecipeCost(string $recipeableType, string $recipeableId, float $salePriceBrl): array
    {
        $class = $this->resolveRecipeableClass($recipeableType);
        $lines = ProductRecipe::with('ingredient')
            ->where('recipeable_type', $class)
            ->where('recipeable_id', $recipeableId)
            ->get();

        $totalCost = 0.0;
        $incompatibleCount = 0;
        $breakdown = [];

        foreach ($lines as $line) {
            $ing = $line->ingredient;
            if (! $ing) {
                continue;
            }

            $convertedQty = $this->convertQuantity((float) $line->quantity, (string) $line->unit, (string) $ing->unit);
            if ($convertedQty === null) {
                $incompatibleCount++;
                $breakdown[] = [
                    'id' => $line->id,
                    'ingredient_id' => $ing->id,
                    'ingredient_name' => $ing->name,
                    'ingredient_unit' => $ing->unit,
                    'quantity' => (float) $line->quantity,
                    'unit' => $line->unit,
                    'line_cost_brl' => 0.0,
                    'unit_incompatible' => true,
                    'error' => "Unidade '{$line->unit}' incompatível com insumo em '{$ing->unit}'.",
                ];

                continue;
            }

            $lineCost = $convertedQty * $this->effectiveUnitCostBrl($ing);
            $totalCost += $lineCost;

            $breakdown[] = [
                'id' => $line->id,
                'ingredient_id' => $ing->id,
                'ingredient_name' => $ing->name,
                'ingredient_unit' => $ing->unit,
                'quantity' => (float) $line->quantity,
                'unit' => $line->unit,
                'line_cost_brl' => round($lineCost, 4),
                'unit_incompatible' => false,
                'error' => null,
            ];
        }

        $totalRounded = round($totalCost, 2);
        $cmvPercent = $salePriceBrl > 0 ? round(($totalRounded / $salePriceBrl) * 100, 1) : 0.0;
        $marginBrl = round($salePriceBrl - $totalRounded, 2);
        $marginPercent = $salePriceBrl > 0 ? round(($marginBrl / $salePriceBrl) * 100, 1) : 0.0;

        return [
            'recipes_count' => count($breakdown),
            'total_cost_brl' => $totalRounded,
            'sale_price_brl' => round($salePriceBrl, 2),
            'cmv_percent' => $cmvPercent,
            'margin_brl' => $marginBrl,
            'margin_percent' => $marginPercent,
            'has_unit_incompatibility' => $incompatibleCount > 0,
            'incompatible_count' => $incompatibleCount,
            'items' => $breakdown,
        ];
    }

    /**
     * Returns CMV metrics across all Products and PizzaFlavors that have technical sheets.
     *
     * @return array<string, mixed>
     */
    public function getCatalogSummary(): array
    {
        $products = Product::whereNotIn('category', ['Arquivo', 'arquivo'])
            ->orderBy('name')
            ->get(['id', 'name', 'category', 'price', 'promotional_price']);

        $flavors = PizzaFlavor::orderBy('name')->get(['id', 'name', 'base_price']);

        $productMap = [];
        $flavorMap = [];
        $cmvSamples = [];
        $incompatibleItems = 0;

        foreach ($products as $p) {
            $salePrice = ($p->promotional_price !== null && (float) $p->promotional_price > 0 && (float) $p->promotional_price < (float) $p->price)
                ? (float) $p->promotional_price
                : (float) $p->price;
            $eval = $this->evaluateRecipeCost(Product::class, (string) $p->id, $salePrice);
            $productMap[(string) $p->id] = $eval;
            if ($eval['recipes_count'] > 0) {
                $cmvSamples[] = $eval['cmv_percent'];
                if ($eval['has_unit_incompatibility']) {
                    $incompatibleItems++;
                }
            }
        }

        foreach ($flavors as $f) {
            $eval = $this->evaluateRecipeCost(PizzaFlavor::class, (string) $f->id, (float) $f->base_price);
            $flavorMap[(string) $f->id] = $eval;
            if ($eval['recipes_count'] > 0) {
                $cmvSamples[] = $eval['cmv_percent'];
                if ($eval['has_unit_incompatibility']) {
                    $incompatibleItems++;
                }
            }
        }

        return [
            'products' => $productMap,
            'flavors' => $flavorMap,
            'configured_items_count' => count($cmvSamples),
            'average_cmv_percent' => count($cmvSamples) > 0 ? round(array_sum($cmvSamples) / count($cmvSamples), 1) : 0.0,
            'incompatible_items_count' => $incompatibleItems,
        ];
    }

    /**
     * Computes theoretical ingredient consumption over up to 31 days from non-cancelled orders.
     *
     * @return array<string, mixed>
     */
    public function getTheoreticalConsumption(int $days = 30): array
    {
        $clampedDays = max(1, min(31, $days));
        $startAt = now()->subDays($clampedDays);

        $orderItems = OrderItem::with(['flavors'])
            ->whereHas('order', function ($q) use ($startAt): void {
                $q->whereNotIn('status', [Order::STATUS_CANCELLED, Order::STATUS_REJECTED])
                    ->where('created_at', '>=', $startAt);
            })
            ->get();

        $allRecipes = ProductRecipe::with(['ingredient.subRecipes.child'])->get();
        $productRecipes = $allRecipes
            ->where('recipeable_type', Product::class)
            ->groupBy('recipeable_id');
        $flavorRecipes = $allRecipes
            ->where('recipeable_type', PizzaFlavor::class)
            ->groupBy('recipeable_id');

        $consumed = []; // [ingredient_id => ['ingredient' => Ingredient, 'quantity' => float, 'hits' => int]]
        $warnings = [];

        $accumulateIngredient = function (Ingredient $ing, float $qty, string $unit, int $depth = 0) use (&$accumulateIngredient, &$consumed, &$warnings): void {
            if ($qty <= 0 || $depth > 5) {
                return;
            }

            if ($ing->kind === Ingredient::KIND_PREPARED && $ing->subRecipes->isNotEmpty()) {
                $yieldQty = max(0.0001, (float) ($ing->yield_quantity ?: 1));
                $yieldUnit = (string) ($ing->yield_unit ?: $ing->unit);
                $reqInYieldUnit = $this->convertQuantity($qty, $unit, $yieldUnit);
                if ($reqInYieldUnit === null) {
                    $warnings[] = "Incompatibilidade ao explodir preparado '{$ing->name}' ({$unit} vs {$yieldUnit}).";

                    return;
                }
                $batches = $reqInYieldUnit / $yieldQty;
                foreach ($ing->subRecipes as $sub) {
                    if ($sub->child && (string) $sub->child->id !== (string) $ing->id) {
                        $accumulateIngredient($sub->child, (float) $sub->quantity * $batches, (string) $sub->unit, $depth + 1);
                    }
                }

                return;
            }

            $inCanonical = $this->convertQuantity($qty, $unit, (string) $ing->unit);
            if ($inCanonical === null) {
                $warnings[] = "Unidade '{$unit}' incompatível com insumo '{$ing->name}' ({$ing->unit}).";

                return;
            }

            $loss = max(0.0, min(95.0, (float) ($ing->prep_loss_percent ?? 0)));
            $grossQty = $inCanonical / ((100.0 - $loss) / 100.0);

            if (! isset($consumed[$ing->id])) {
                $consumed[$ing->id] = [
                    'ingredient' => $ing,
                    'quantity' => 0.0,
                    'hits' => 0,
                ];
            }

            $consumed[$ing->id]['quantity'] += $grossQty;
            $consumed[$ing->id]['hits']++;
        };

        foreach ($orderItems as $item) {
            $itemQty = max(1, (int) $item->quantity);

            if ($item->product_id && isset($productRecipes[$item->product_id])) {
                foreach ($productRecipes[$item->product_id] as $recipeLine) {
                    if ($recipeLine->ingredient) {
                        $accumulateIngredient($recipeLine->ingredient, (float) $recipeLine->quantity * $itemQty, (string) $recipeLine->unit);
                    }
                }
            }

            if ($item->flavors->isNotEmpty()) {
                $fraction = 1.0 / $item->flavors->count();
                foreach ($item->flavors as $flavor) {
                    if (isset($flavorRecipes[$flavor->id])) {
                        foreach ($flavorRecipes[$flavor->id] as $recipeLine) {
                            if ($recipeLine->ingredient) {
                                $accumulateIngredient(
                                    $recipeLine->ingredient,
                                    (float) $recipeLine->quantity * $itemQty * $fraction,
                                    (string) $recipeLine->unit
                                );
                            }
                        }
                    }
                }
            }
        }

        $rows = [];
        $totalTheoreticalCost = 0.0;

        foreach ($consumed as $entry) {
            /** @var Ingredient $ing */
            $ing = $entry['ingredient'];
            $qty = round($entry['quantity'], 3);
            $rawCost = ((int) $ing->unit_cost_cents) / 100;
            $estCost = round($qty * $rawCost, 2);
            $totalTheoreticalCost += $estCost;

            $rows[] = [
                'ingredient_id' => $ing->id,
                'name' => $ing->name,
                'unit' => $ing->unit,
                'total_quantity' => $qty,
                'unit_cost_brl' => round($rawCost, 4),
                'estimated_cost_brl' => $estCost,
                'orders_hits' => $entry['hits'],
            ];
        }

        usort($rows, fn (array $a, array $b) => $b['estimated_cost_brl'] <=> $a['estimated_cost_brl']);

        return [
            'days' => $clampedDays,
            'total_estimated_cost_brl' => round($totalTheoreticalCost, 2),
            'items' => $rows,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }
}

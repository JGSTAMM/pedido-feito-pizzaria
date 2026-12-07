<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\IngredientRecipe;
use App\Models\PizzaFlavor;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Services\CmvRecipeService;
use App\Services\NfeXmlImportService;
use App\Services\PlatformAiGateway;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CmvRecipeController extends Controller
{
    public function __construct(
        private readonly CmvRecipeService $cmvService,
        private readonly NfeXmlImportService $nfeService,
    ) {}

    public function storeIngredient(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $this->validateIngredient($request);

        $ingredient = DB::transaction(function () use ($validated): Ingredient {
            $kind = (string) $validated['kind'];
            $ingredient = Ingredient::create([
                'name' => trim((string) $validated['name']),
                'kind' => $kind,
                'unit' => (string) $validated['unit'],
                'unit_cost_cents' => $kind === Ingredient::KIND_PURCHASED
                    ? (int) round(((float) ($validated['unit_cost'] ?? 0)) * 100)
                    : 0,
                'prep_loss_percent' => (float) ($validated['prep_loss_percent'] ?? 0),
                'yield_quantity' => $kind === Ingredient::KIND_PREPARED
                    ? (float) ($validated['yield_quantity'] ?? 1)
                    : null,
                'yield_unit' => $kind === Ingredient::KIND_PREPARED
                    ? (string) ($validated['yield_unit'] ?? $validated['unit'])
                    : null,
                'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
            ]);

            if ($kind === Ingredient::KIND_PREPARED) {
                $this->syncIngredientSubRecipes($ingredient, $validated['sub_recipes'] ?? []);
            }

            $this->cmvService->recalculatePreparedIngredients();

            return $ingredient->fresh(['subRecipes.child']);
        });

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['ok' => true, 'ingredient' => $ingredient], 201);
        }

        return redirect()->back()->with('success', "Insumo '{$ingredient->name}' cadastrado com sucesso.");
    }

    public function updateIngredient(Request $request, Ingredient $ingredient): RedirectResponse|JsonResponse
    {
        $tenantId = app(TenantContext::class)->id();
        if ($tenantId !== null && (string) $ingredient->saas_tenant_id !== (string) $tenantId) {
            abort(404);
        }

        $validated = $this->validateIngredient($request);

        DB::transaction(function () use ($ingredient, $validated): void {
            $kind = (string) $validated['kind'];
            $ingredient->update([
                'name' => trim((string) $validated['name']),
                'kind' => $kind,
                'unit' => (string) $validated['unit'],
                'unit_cost_cents' => $kind === Ingredient::KIND_PURCHASED
                    ? (int) round(((float) ($validated['unit_cost'] ?? 0)) * 100)
                    : (int) $ingredient->unit_cost_cents,
                'prep_loss_percent' => (float) ($validated['prep_loss_percent'] ?? 0),
                'yield_quantity' => $kind === Ingredient::KIND_PREPARED
                    ? (float) ($validated['yield_quantity'] ?? 1)
                    : null,
                'yield_unit' => $kind === Ingredient::KIND_PREPARED
                    ? (string) ($validated['yield_unit'] ?? $validated['unit'])
                    : null,
                'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $ingredient->is_active,
            ]);

            if ($kind === Ingredient::KIND_PREPARED) {
                $this->syncIngredientSubRecipes($ingredient, $validated['sub_recipes'] ?? []);
            } else {
                $ingredient->subRecipes()->delete();
            }

            $this->cmvService->recalculatePreparedIngredients();
        });

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['ok' => true, 'ingredient' => $ingredient->fresh(['subRecipes.child'])]);
        }

        return redirect()->back()->with('success', "Insumo '{$ingredient->name}' atualizado.");
    }

    public function destroyIngredient(Request $request, Ingredient $ingredient): RedirectResponse|JsonResponse
    {
        $tenantId = app(TenantContext::class)->id();
        if ($tenantId !== null && (string) $ingredient->saas_tenant_id !== (string) $tenantId) {
            abort(404);
        }

        $ingredient->delete();
        $this->cmvService->recalculatePreparedIngredients();

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['ok' => true]);
        }

        return redirect()->back()->with('success', 'Insumo removido.');
    }

    public function saveRecipe(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'recipeable_type' => 'required|in:product,pizza_flavor',
            'recipeable_id' => 'required|uuid',
            'items' => 'nullable|array|max:60',
            'items.*.ingredient_id' => 'required|uuid',
            'items.*.quantity' => 'required|numeric|min:0.0001|max:99999',
            'items.*.unit' => 'required|in:kg,g,l,ml,un',
        ]);

        $class = $this->cmvService->resolveRecipeableClass($validated['recipeable_type']);
        $target = $class === PizzaFlavor::class
            ? PizzaFlavor::findOrFail($validated['recipeable_id'])
            : Product::findOrFail($validated['recipeable_id']);

        $validIngredientIds = Ingredient::whereIn(
            'id',
            collect($validated['items'] ?? [])->pluck('ingredient_id')->all()
        )->pluck('id')->all();

        DB::transaction(function () use ($class, $target, $validated, $validIngredientIds): void {
            ProductRecipe::where('recipeable_type', $class)
                ->where('recipeable_id', $target->id)
                ->delete();

            foreach (($validated['items'] ?? []) as $row) {
                if (! in_array($row['ingredient_id'], $validIngredientIds, true)) {
                    continue;
                }
                ProductRecipe::create([
                    'recipeable_type' => $class,
                    'recipeable_id' => $target->id,
                    'ingredient_id' => $row['ingredient_id'],
                    'quantity' => (float) $row['quantity'],
                    'unit' => (string) $row['unit'],
                ]);
            }
        });

        $salePrice = $target instanceof PizzaFlavor
            ? (float) $target->base_price
            : (float) (($target->promotional_price > 0 && $target->promotional_price < $target->price) ? $target->promotional_price : $target->price);

        $evaluation = $this->cmvService->evaluateRecipeCost($class, (string) $target->id, $salePrice);

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'ok' => true,
                'evaluation' => $evaluation,
            ]);
        }

        return redirect()->back()->with('success', 'Ficha técnica salva com sucesso!');
    }

    public function suggestWithAi(Request $request, PlatformAiGateway $aiGateway): JsonResponse
    {
        $validated = $request->validate([
            'recipeable_type' => 'required|in:product,pizza_flavor',
            'recipeable_id' => 'nullable|uuid',
            'name' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:1000',
        ]);

        $class = $this->cmvService->resolveRecipeableClass($validated['recipeable_type']);
        $targetName = trim((string) ($validated['name'] ?? ''));
        $targetDesc = trim((string) ($validated['description'] ?? ''));

        if (! empty($validated['recipeable_id'])) {
            $model = $class === PizzaFlavor::class
                ? PizzaFlavor::find($validated['recipeable_id'])
                : Product::find($validated['recipeable_id']);
            if ($model) {
                $targetName = $targetName !== '' ? $targetName : (string) $model->name;
                $targetDesc = $targetDesc !== ''
                    ? $targetDesc
                    : (string) ($model instanceof PizzaFlavor ? ($model->ingredients ?: $model->description) : $model->description);
            }
        }

        $ingredients = Ingredient::where('is_active', true)->orderBy('name')->get();
        if ($ingredients->isEmpty()) {
            return response()->json([
                'ok' => false,
                'error' => 'Cadastre ao menos 1 insumo na aba Insumos antes de pedir sugestão de ficha técnica.',
            ], 422);
        }

        $catalogSummary = $ingredients->map(fn (Ingredient $i) => "{$i->id} | {$i->name} | unit={$i->unit}")->implode("\n");
        $sysPrompt = 'Você é especialista em Ficha Técnica gastronômica. Responda SOMENTE JSON válido no formato {"items":[{"ingredient_id":"UUID","quantity":0.15,"unit":"kg|g|l|ml|un"}]}. Use exclusivamente ingredient_id existentes na lista.';
        $userPrompt = "Prato: {$targetName}\nDescrição/Ingredientes: {$targetDesc}\n\nInsumos disponíveis:\n{$catalogSummary}";

        $suggested = [];
        $source = 'heuristic';

        $aiRes = $aiGateway->simpleChat($sysPrompt, $userPrompt, maxTokens: 500);
        if (($aiRes['ok'] ?? false) && ! empty($aiRes['text'])) {
            $rawText = (string) $aiRes['text'];
            if (preg_match('/\{.*\}/s', $rawText, $m)) {
                $decoded = json_decode($m[0], true);
                $validMap = $ingredients->keyBy('id');
                foreach ((array) ($decoded['items'] ?? []) as $row) {
                    $ingId = (string) ($row['ingredient_id'] ?? '');
                    if (! isset($validMap[$ingId])) {
                        continue;
                    }
                    $qty = max(0.001, (float) ($row['quantity'] ?? 0));
                    $unit = in_array($row['unit'] ?? '', Ingredient::ALLOWED_UNITS, true)
                        ? (string) $row['unit']
                        : (string) $validMap[$ingId]->unit;
                    $suggested[] = [
                        'ingredient_id' => $ingId,
                        'ingredient_name' => $validMap[$ingId]->name,
                        'quantity' => $qty,
                        'unit' => $unit,
                    ];
                }
                if ($suggested !== []) {
                    $source = 'ai';
                }
            }
        }

        // Deterministic fallback: match ingredient names tokens inside item name + description
        if ($suggested === []) {
            $haystack = mb_strtolower("{$targetName} {$targetDesc}");
            foreach ($ingredients as $ing) {
                $ingName = mb_strtolower(trim((string) $ing->name));
                if ($ingName !== '' && (str_contains($haystack, $ingName) || collect(explode(' ', $ingName))->filter(fn ($w) => mb_strlen($w) >= 4)->contains(fn ($w) => str_contains($haystack, $w)))) {
                    $suggested[] = [
                        'ingredient_id' => $ing->id,
                        'ingredient_name' => $ing->name,
                        'quantity' => match ($ing->unit) {
                            'kg' => 0.15,
                            'l' => 0.1,
                            'g', 'ml' => 100,
                            default => 1,
                        },
                        'unit' => $ing->unit,
                    ];
                }
            }
            if ($suggested === [] && $ingredients->isNotEmpty()) {
                $first = $ingredients->first();
                $suggested[] = [
                    'ingredient_id' => $first->id,
                    'ingredient_name' => $first->name,
                    'quantity' => $first->unit === 'kg' ? 0.2 : 1,
                    'unit' => $first->unit,
                ];
            }
        }

        return response()->json([
            'ok' => true,
            'source' => $source,
            'items' => $suggested,
        ]);
    }

    public function previewNfeXml(Request $request): JsonResponse
    {
        $request->validate([
            'xml_file' => 'nullable|file|max:5120',
            'xml_content' => 'nullable|string',
        ]);

        $xmlString = $request->hasFile('xml_file')
            ? (string) file_get_contents($request->file('xml_file')->getRealPath())
            : (string) $request->input('xml_content', '');

        try {
            $parsed = $this->nfeService->parseXml($xmlString);

            return response()->json(['ok' => true, 'preview' => $parsed]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    public function applyNfeXml(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'access_key' => 'nullable|string|max:60',
            'supplier_name' => 'nullable|string|max:180',
            'issued_at' => 'nullable|string',
            'total_amount' => 'nullable|numeric|min:0',
            'mappings' => 'required|array|min:1|max:500',
            'mappings.*.action' => 'required|in:match,create,ignore',
            'mappings.*.ingredient_id' => 'nullable|uuid',
            'mappings.*.name' => 'nullable|string|max:180',
            'mappings.*.unit' => 'required|in:kg,g,l,ml,un',
            'mappings.*.unit_price' => 'required|numeric|min:0',
        ]);

        $importLog = $this->nfeService->applyImport(
            [
                'access_key' => $validated['access_key'] ?? null,
                'supplier_name' => $validated['supplier_name'] ?? null,
                'issued_at' => $validated['issued_at'] ?? null,
                'total_amount' => $validated['total_amount'] ?? 0,
            ],
            $validated['mappings'],
            $request->user()?->id ? (string) $request->user()->id : null
        );

        return response()->json([
            'ok' => true,
            'nfe_import' => $importLog,
        ]);
    }

    public function consumption(Request $request): JsonResponse
    {
        $days = (int) $request->query('days', 30);

        return response()->json([
            'ok' => true,
            'consumption' => $this->cmvService->getTheoreticalConsumption($days),
            'cmv_summary' => $this->cmvService->getCatalogSummary(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateIngredient(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:160',
            'kind' => 'required|in:purchased,prepared',
            'unit' => 'required|in:kg,g,l,ml,un',
            'unit_cost' => 'nullable|numeric|min:0|max:999999',
            'prep_loss_percent' => 'nullable|numeric|min:0|max:95',
            'yield_quantity' => 'nullable|numeric|min:0.001|max:999999',
            'yield_unit' => 'nullable|in:kg,g,l,ml,un',
            'is_active' => 'nullable|boolean',
            'sub_recipes' => 'nullable|array|max:50',
            'sub_recipes.*.child_ingredient_id' => 'required|uuid',
            'sub_recipes.*.quantity' => 'required|numeric|min:0.0001|max:99999',
            'sub_recipes.*.unit' => 'required|in:kg,g,l,ml,un',
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $subRecipes
     */
    private function syncIngredientSubRecipes(Ingredient $parent, array $subRecipes): void
    {
        $parent->subRecipes()->delete();

        $validChildIds = Ingredient::whereIn(
            'id',
            collect($subRecipes)->pluck('child_ingredient_id')->all()
        )->where('id', '!=', $parent->id)->pluck('id')->all();

        foreach ($subRecipes as $row) {
            if (! in_array($row['child_ingredient_id'], $validChildIds, true)) {
                continue;
            }
            IngredientRecipe::create([
                'parent_ingredient_id' => $parent->id,
                'child_ingredient_id' => $row['child_ingredient_id'],
                'quantity' => (float) $row['quantity'],
                'unit' => (string) $row['unit'],
            ]);
        }
    }
}

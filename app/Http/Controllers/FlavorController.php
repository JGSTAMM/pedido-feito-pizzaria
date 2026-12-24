<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\PizzaFlavor;
use App\Services\CmvRecipeService;
use Illuminate\Http\Request;
use Inertia\Inertia;

use Illuminate\Support\Facades\Storage;

class FlavorController extends Controller
{
    public function index(CmvRecipeService $cmvService)
    {
        $flavors = PizzaFlavor::orderBy('name')->get();
        $ingredients = Ingredient::orderBy('name')->get();
        $cmvSummary = $cmvService->getCatalogSummary();

        return Inertia::render('Flavors/Index', [
            'flavors' => $flavors,
            'ingredients' => $ingredients,
            'flavorCmvMap' => $cmvSummary['flavors'] ?? [],
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'base_price' => 'required|numeric|min:0',
            'is_active_delivery' => 'boolean',
            'is_active_pos' => 'boolean',
            'ingredients_json' => 'nullable|array',
            'ingredients_json.*.name' => 'required|string|max:255',
            'ingredients_json.*.is_available' => 'boolean',
            'image' => 'nullable|image|max:5120',
        ]);

        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('flavors', 'public');
            $validated['image'] = $path;
        }

        if (array_key_exists('ingredients_json', $validated)) {
            $summary = PizzaFlavor::formatIngredientsSummary($validated['ingredients_json']);
            if ($summary !== null) {
                $validated['ingredients'] = $summary;
                $validated['description'] = $summary;
            }
        }

        $validated['is_active'] = (bool) ($validated['is_active_delivery'] ?? true) || (bool) ($validated['is_active_pos'] ?? true);

        PizzaFlavor::create($validated);

        return redirect()->back()->with('success', 'Sabor criado com sucesso.');
    }

    public function update(Request $request, PizzaFlavor $flavor)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'base_price' => 'required|numeric|min:0',
            'is_active_delivery' => 'boolean',
            'is_active_pos' => 'boolean',
            'ingredients_json' => 'nullable|array',
            'ingredients_json.*.name' => 'required|string|max:255',
            'ingredients_json.*.is_available' => 'boolean',
            'image' => 'nullable|image|max:5120',
        ]);

        if ($request->hasFile('image')) {
            if ($flavor->image) {
                Storage::disk('public')->delete($flavor->image);
            }
            $path = $request->file('image')->store('flavors', 'public');
            $validated['image'] = $path;
        } elseif ($request->boolean('clear_image')) {
            if ($flavor->image) {
                Storage::disk('public')->delete($flavor->image);
            }
            $validated['image'] = null;
        } else {
            unset($validated['image']);
        }

        if (array_key_exists('ingredients_json', $validated)) {
            $summary = PizzaFlavor::formatIngredientsSummary($validated['ingredients_json']);
            if ($summary !== null) {
                $validated['ingredients'] = $summary;
                $validated['description'] = $summary;
            }
        }

        $nextDelivery = array_key_exists('is_active_delivery', $validated)
            ? (bool) $validated['is_active_delivery']
            : (bool) $flavor->is_active_delivery;
        $nextPos = array_key_exists('is_active_pos', $validated)
            ? (bool) $validated['is_active_pos']
            : (bool) $flavor->is_active_pos;
        $validated['is_active'] = $nextDelivery || $nextPos;

        $flavor->update($validated);

        return redirect()->back()->with('success', 'Sabor atualizado com sucesso.');
    }

    public function toggleStatus(PizzaFlavor $flavor)
    {
        $newStatus = ! ($flavor->is_active_delivery || $flavor->is_active_pos);
        $flavor->update([
            'is_active' => $newStatus,
            'is_active_delivery' => $newStatus,
            'is_active_pos' => $newStatus,
        ]);

        return redirect()->back()->with('success', 'Status do sabor alterado com sucesso.');
    }

    public function destroy(PizzaFlavor $flavor)
    {
        $flavor->delete();

        return redirect()->back()->with('success', 'Sabor excluído com sucesso.');
    }
}

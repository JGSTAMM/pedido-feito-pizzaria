<?php

namespace App\Http\Controllers;

use App\Models\CategoryStatus;
use App\Models\ComplementGroup;
use App\Models\Ingredient;
use App\Models\MenuBanner;
use App\Models\NfeImport;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Services\AvailabilityScheduleService;
use App\Services\BannerGeneratorService;
use App\Services\CmvRecipeService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class ProductController extends Controller
{
    public function index(AvailabilityScheduleService $scheduleService, CmvRecipeService $cmvService)
    {
        $products = Product::with('complementGroups:id,title')
            ->orderBy('category')
            ->orderBy('name')
            ->get()
            ->map(function (Product $p) use ($scheduleService) {
                $arr = $p->toArray();
                $arr['complement_group_ids'] = $p->complementGroups->pluck('id')->values()->all();
                $arr['schedule_summary'] = $scheduleService->formatScheduleSummary($p->availability_schedule);

                return $arr;
            });

        $categoryStatuses = CategoryStatus::pluck('is_active', 'category_name')->toArray();
        $complementGroups = ComplementGroup::with(['options', 'products:id,name'])
            ->orderBy('sort_order')
            ->orderBy('title')
            ->get();

        $settings = StoreSetting::current();
        $ingredients = Ingredient::with('subRecipes.child')->orderBy('kind')->orderBy('name')->get();
        $cmvSummary = $cmvService->getCatalogSummary();
        $theoreticalConsumption = $cmvService->getTheoreticalConsumption(30);
        $nfeImports = NfeImport::orderByDesc('created_at')->limit(10)->get();

        return Inertia::render('Products/Index', [
            'products' => $products,
            'categoryStatuses' => $categoryStatuses,
            'complementGroups' => $complementGroups,
            'categorySchedules' => is_array($settings?->category_schedules) ? $settings->category_schedules : [],
            'ingredients' => $ingredients,
            'cmvSummary' => $cmvSummary,
            'theoreticalConsumption' => $theoreticalConsumption,
            'nfeImports' => $nfeImports,
        ]);
    }

    public function store(Request $request, AvailabilityScheduleService $scheduleService)
    {
        $this->decodeJsonFields($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category' => 'required|string|max:255',
            'description' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'promotional_price' => 'nullable|numeric|min:0',
            'is_active_delivery' => 'boolean',
            'is_active_pos' => 'boolean',
            'allow_promotion' => 'nullable|boolean',
            'show_on_digital_menu' => 'boolean',
            'variations' => 'nullable|array',
            'variations.*.name' => 'required|string|max:255',
            'variations.*.price' => 'required|numeric|min:0',
            'availability_schedule' => 'nullable|array',
            'track_stock' => 'nullable|boolean',
            'stock_quantity' => 'nullable|integer|min:0|max:999999',
            'stock_alert_threshold' => 'nullable|integer|min:0|max:9999',
            'is_out_of_stock' => 'nullable|boolean',
            'pdv_code' => 'nullable|string|max:60',
            'complement_group_ids' => 'nullable|array',
            'complement_group_ids.*' => 'uuid',
            'image' => 'nullable|image|max:5120',
        ]);

        if ($request->hasFile('image')) {
            $validated['image'] = $request->file('image')->store('products', 'public');
        }

        $validated['availability_schedule'] = $scheduleService->normalizeSchedule($validated['availability_schedule'] ?? null) ?: null;
        $validated['track_stock'] = (bool) ($validated['track_stock'] ?? false);
        if ($validated['track_stock'] && isset($validated['stock_quantity'])) {
            $validated['is_out_of_stock'] = (int) $validated['stock_quantity'] <= 0;
        }

        $groupIds = $validated['complement_group_ids'] ?? [];
        unset($validated['complement_group_ids']);

        $product = Product::create($validated);
        $this->syncComplementGroups($product, $groupIds);

        return redirect()->back()->with('success', 'Produto criado com sucesso.');
    }

    public function update(Request $request, Product $product, AvailabilityScheduleService $scheduleService)
    {
        $this->decodeJsonFields($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category' => 'required|string|max:255',
            'description' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'promotional_price' => 'nullable|numeric|min:0',
            'is_active_delivery' => 'boolean',
            'is_active_pos' => 'boolean',
            'allow_promotion' => 'nullable|boolean',
            'show_on_digital_menu' => 'boolean',
            'variations' => 'nullable|array',
            'variations.*.name' => 'required|string|max:255',
            'variations.*.price' => 'required|numeric|min:0',
            'availability_schedule' => 'nullable|array',
            'track_stock' => 'nullable|boolean',
            'stock_quantity' => 'nullable|integer|min:0|max:999999',
            'stock_alert_threshold' => 'nullable|integer|min:0|max:9999',
            'is_out_of_stock' => 'nullable|boolean',
            'pdv_code' => 'nullable|string|max:60',
            'complement_group_ids' => 'nullable|array',
            'complement_group_ids.*' => 'uuid',
            'image' => 'nullable|image|max:5120',
        ]);

        if ($request->hasFile('image')) {
            if ($product->image) {
                Storage::disk('public')->delete($product->image);
            }
            $validated['image'] = $request->file('image')->store('products', 'public');
        } elseif ($request->boolean('clear_image')) {
            if ($product->image) {
                Storage::disk('public')->delete($product->image);
            }
            $validated['image'] = null;
        } else {
            unset($validated['image']);
        }

        if (! array_key_exists('promotional_price', $validated) || $validated['promotional_price'] === null || $validated['promotional_price'] === '') {
            $validated['promotional_price'] = null;
        }

        $validated['availability_schedule'] = $scheduleService->normalizeSchedule($validated['availability_schedule'] ?? null) ?: null;
        if (array_key_exists('track_stock', $validated)) {
            $validated['track_stock'] = (bool) $validated['track_stock'];
            if ($validated['track_stock'] && array_key_exists('stock_quantity', $validated) && $validated['stock_quantity'] !== null) {
                $validated['is_out_of_stock'] = (int) $validated['stock_quantity'] <= 0;
            } elseif (! $validated['track_stock'] && ! array_key_exists('is_out_of_stock', $validated)) {
                $validated['is_out_of_stock'] = false;
            }
        }

        $hasGroupIds = array_key_exists('complement_group_ids', $validated);
        $groupIds = $validated['complement_group_ids'] ?? [];
        unset($validated['complement_group_ids']);

        $product->update($validated);
        if ($hasGroupIds) {
            $this->syncComplementGroups($product, $groupIds);
        }

        return redirect()->back()->with('success', 'Produto atualizado com sucesso.');
    }

    public function updateStock(Request $request, Product $product)
    {
        $tenantId = app(TenantContext::class)->id();
        if ($tenantId !== null && (string) $product->saas_tenant_id !== (string) $tenantId) {
            abort(404);
        }

        $validated = $request->validate([
            'track_stock' => 'nullable|boolean',
            'stock_quantity' => 'nullable|integer|min:0|max:999999',
            'stock_alert_threshold' => 'nullable|integer|min:0|max:9999',
            'is_out_of_stock' => 'nullable|boolean',
        ]);

        $trackStock = array_key_exists('track_stock', $validated)
            ? (bool) $validated['track_stock']
            : (bool) $product->track_stock;

        $stockQty = array_key_exists('stock_quantity', $validated)
            ? ($validated['stock_quantity'] !== null ? (int) $validated['stock_quantity'] : null)
            : $product->stock_quantity;

        $isOutOfStock = array_key_exists('is_out_of_stock', $validated)
            ? (bool) $validated['is_out_of_stock']
            : ($trackStock && $stockQty !== null ? $stockQty <= 0 : (bool) $product->is_out_of_stock);

        if ($trackStock && $stockQty !== null) {
            $isOutOfStock = $stockQty <= 0 ? true : ($validated['is_out_of_stock'] ?? false);
        }

        $product->update([
            'track_stock' => $trackStock,
            'stock_quantity' => $stockQty,
            'stock_alert_threshold' => array_key_exists('stock_alert_threshold', $validated)
                ? (int) ($validated['stock_alert_threshold'] ?? 5)
                : (int) ($product->stock_alert_threshold ?? 5),
            'is_out_of_stock' => $isOutOfStock,
        ]);

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['success' => true, 'product' => $product->fresh()]);
        }

        return redirect()->back()->with('success', "Estoque de '{$product->name}' atualizado.");
    }

    public function updateCategorySchedules(Request $request, AvailabilityScheduleService $scheduleService)
    {
        $validated = $request->validate([
            'category' => 'required|string|max:255',
            'schedule' => 'nullable|array',
        ]);

        $settings = StoreSetting::current() ?? StoreSetting::create(['store_name' => 'Pedido Feito']);
        $map = is_array($settings->category_schedules) ? $settings->category_schedules : [];

        $normalized = $scheduleService->normalizeSchedule($validated['schedule'] ?? []);
        if ($normalized === []) {
            unset($map[$validated['category']]);
        } else {
            $map[$validated['category']] = $normalized;
        }

        $settings->update(['category_schedules' => $map]);

        return redirect()->back()->with('success', "Horário da categoria '{$validated['category']}' atualizado.");
    }

    public function toggleStatus(Product $product)
    {
        $newStatus = ! ($product->is_active_delivery || $product->is_active_pos);
        $product->update([
            'is_active_delivery' => $newStatus,
            'is_active_pos' => $newStatus,
        ]);

        return redirect()->back()->with('success', 'Status do produto alterado com sucesso.');
    }

    public function togglePromotion(Product $product)
    {
        $next = ! (bool) ($product->allow_promotion ?? true);
        $product->update(['allow_promotion' => $next]);

        return redirect()->back()->with(
            'success',
            $next ? "Produto '{$product->name}' liberado para divulgação automática." : "Produto '{$product->name}' ocultado das divulgações automáticas."
        );
    }

    public function toggleCategoryStatus(Request $request)
    {
        $validated = $request->validate([
            'category' => 'required|string|max:255',
            'is_active' => 'nullable|boolean',
        ]);

        $category = $validated['category'];
        $current = CategoryStatus::where('category_name', $category)->first();
        $newStatus = isset($validated['is_active']) ? (bool) $validated['is_active'] : ! ($current ? $current->is_active : true);

        CategoryStatus::updateOrCreate(
            ['category_name' => $category],
            ['is_active' => $newStatus]
        );

        Product::where('category', $category)->update([
            'is_active_delivery' => $newStatus,
            'is_active_pos' => $newStatus,
        ]);

        $statusLabel = $newStatus ? 'ativada' : 'pausada';

        return redirect()->back()->with('success', "Categoria '{$category}' {$statusLabel} com sucesso!");
    }

    public function removeCategoryDiscounts(Request $request)
    {
        $validated = $request->validate([
            'category' => 'required|string|max:255',
        ]);

        $category = $validated['category'];
        Product::where('category', $category)->update(['promotional_price' => null]);

        return redirect()->back()->with('success', "Todos os descontos da categoria '{$category}' foram removidos.");
    }

    public function destroy(Product $product)
    {
        $product->delete();

        return redirect()->back()->with('success', 'Produto excluído com sucesso.');
    }

    public function banners(Request $request)
    {
        $banners = MenuBanner::with('product')->orderBy('display_order')->orderByDesc('created_at')->get();
        $products = Product::where('is_active_delivery', true)->orderBy('name')->get();

        return Inertia::render('Products/Banners', [
            'banners' => $banners,
            'products' => $products,
        ]);
    }

    public function generateBanner(Request $request, BannerGeneratorService $generator)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'theme' => 'nullable|string|max:255',
            'studio_preset' => 'nullable|string|max:40',
            'badge_text' => 'nullable|string|max:40',
            'title' => 'nullable|string|max:120',
            'subtitle' => 'nullable|string|max:160',
            'image' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:5120',
        ]);

        $product = Product::findOrFail($request->input('product_id'));
        $theme = $request->input('theme') ?: 'Iluminação de estúdio gastronômica, contraste quente';
        $uploadedPath = $request->hasFile('image') ? $request->file('image')->getRealPath() : null;

        $banner = $generator->generateForProduct(
            product: $product,
            themePrompt: $theme,
            customImagePath: is_string($uploadedPath) ? $uploadedPath : null,
            studioPreset: $request->input('studio_preset') ?: null,
            customBadge: $request->input('badge_text') ?: null,
            customTitle: $request->input('title') ?: null,
            customSubtitle: $request->input('subtitle') ?: null,
        );

        // Enforce max 3 active banners by pausing newly created banner when cap already reached
        $activeCount = MenuBanner::where('is_active', true)->count();
        if ($activeCount > 3 && $banner->is_active) {
            $banner->update(['is_active' => false]);

            return redirect()->back()->with('success', "Banner criado para '{$product->name}' na biblioteca (desative 1 dos 3 ativos no topo para publicá-lo).");
        }

        return redirect()->back()->with('success', "Banner HD criado com sucesso para '{$product->name}'!");
    }

    public function regenerateBanner(MenuBanner $banner, Request $request, BannerGeneratorService $generator)
    {
        $request->validate([
            'theme' => 'nullable|string|max:255',
            'studio_preset' => 'nullable|string|max:40',
            'image' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:5120',
        ]);

        $uploadedPath = $request->hasFile('image') ? $request->file('image')->getRealPath() : null;

        $generator->regenerateBanner(
            banner: $banner,
            themePrompt: $request->input('theme') ?: null,
            customImagePath: is_string($uploadedPath) ? $uploadedPath : null,
            studioPreset: $request->input('studio_preset') ?: null,
        );

        return redirect()->back()->with('success', 'Banner atualizado com foto gastronômica em alta definição!');
    }

    public function toggleBanner(MenuBanner $banner, Request $request)
    {
        $field = $request->input('field', 'is_active');
        if ($field === 'is_ad_ready') {
            $banner->update(['is_ad_ready' => ! $banner->is_ad_ready]);
        } else {
            if (! $banner->is_active && MenuBanner::where('is_active', true)->count() >= 3) {
                return redirect()->back()->with('error', 'Limite máximo de 3 banners ativos no topo do cardápio atingido. Desative um banner antes de ativar este.');
            }
            $banner->update(['is_active' => ! $banner->is_active]);
        }

        return redirect()->back()->with('success', 'Status do banner atualizado!');
    }

    public function reorderBanners(Request $request)
    {
        $validated = $request->validate([
            'ordered_ids' => 'required|array|min:1',
            'ordered_ids.*' => 'uuid',
        ]);

        foreach (array_values($validated['ordered_ids']) as $idx => $bannerId) {
            MenuBanner::where('id', $bannerId)->update(['display_order' => $idx]);
        }

        return redirect()->back()->with('success', 'Ordem dos banners atualizada!');
    }

    public function destroyBanner(MenuBanner $banner)
    {
        $banner->delete();

        return redirect()->back()->with('success', 'Banner removido com sucesso.');
    }

    private function decodeJsonFields(Request $request): void
    {
        foreach (['variations', 'availability_schedule', 'complement_group_ids'] as $field) {
            $val = $request->input($field);
            if (is_string($val)) {
                $decoded = json_decode($val, true);
                if (is_array($decoded)) {
                    $request->merge([$field => $decoded]);
                } elseif ($val === '' || $val === 'null') {
                    $request->merge([$field => null]);
                }
            }
        }
    }

    /**
     * @param  array<int, string>  $groupIds
     */
    private function syncComplementGroups(Product $product, array $groupIds): void
    {
        $tenantId = app(TenantContext::class)->id();
        $validGroupIds = ComplementGroup::whereIn('id', $groupIds)->pluck('id')->all();

        $pivotSync = [];
        foreach (array_values($validGroupIds) as $idx => $gid) {
            $pivotSync[$gid] = [
                'saas_tenant_id' => $tenantId,
                'sort_order' => $idx,
            ];
        }

        $product->complementGroups()->sync($pivotSync);
    }
}

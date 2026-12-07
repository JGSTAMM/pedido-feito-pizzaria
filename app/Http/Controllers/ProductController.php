<?php

namespace App\Http\Controllers;

use App\Models\CategoryStatus;
use App\Models\MenuBanner;
use App\Models\Product;
use App\Services\BannerGeneratorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class ProductController extends Controller
{
    public function index()
    {
        $products = Product::orderBy('category')->orderBy('name')->get();
        $categoryStatuses = CategoryStatus::pluck('is_active', 'category_name')->toArray();

        return Inertia::render('Products/Index', [
            'products' => $products,
            'categoryStatuses' => $categoryStatuses,
        ]);
    }

    public function store(Request $request)
    {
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
            'image' => 'nullable|image|max:5120',
        ]);

        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('products', 'public');
            $validated['image'] = $path;
        }

        Product::create($validated);

        return redirect()->back()->with('success', 'Produto criado com sucesso.');
    }

    public function update(Request $request, Product $product)
    {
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
            'image' => 'nullable|image|max:5120',
        ]);

        if ($request->hasFile('image')) {
            if ($product->image) {
                Storage::disk('public')->delete($product->image);
            }
            $path = $request->file('image')->store('products', 'public');
            $validated['image'] = $path;
        } elseif ($request->boolean('clear_image')) {
            if ($product->image) {
                Storage::disk('public')->delete($product->image);
            }
            $validated['image'] = null;
        } else {
            unset($validated['image']);
        }

        // Allow setting promotional price to null if empty
        if (! array_key_exists('promotional_price', $validated) || $validated['promotional_price'] === null || $validated['promotional_price'] === '') {
            $validated['promotional_price'] = null;
        }

        $product->update($validated);

        return redirect()->back()->with('success', 'Produto atualizado com sucesso.');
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
        $banners = MenuBanner::with('product')->orderBy('display_order')->get();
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
        ]);

        $product = Product::findOrFail($request->input('product_id'));
        $theme = $request->input('theme') ?: 'Iluminação de estúdio gastronômica, contraste quente';

        $banner = $generator->generateForProduct($product, $theme);

        return redirect()->back()->with('success', "Banner criado com sucesso para o produto '{$product->name}'!");
    }

    public function toggleBanner(MenuBanner $banner, Request $request)
    {
        $field = $request->input('field', 'is_active');
        if ($field === 'is_ad_ready') {
            $banner->update(['is_ad_ready' => ! $banner->is_ad_ready]);
        } else {
            $banner->update(['is_active' => ! $banner->is_active]);
        }

        return redirect()->back()->with('success', 'Status do banner atualizado!');
    }

    public function destroyBanner(MenuBanner $banner)
    {
        $banner->delete();

        return redirect()->back()->with('success', 'Banner removido com sucesso.');
    }
}

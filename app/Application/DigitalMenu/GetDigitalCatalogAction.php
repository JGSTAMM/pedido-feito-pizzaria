<?php

namespace App\Application\DigitalMenu;

use App\Http\Resources\NeighborhoodResource;
use App\Http\Resources\PizzaFlavorResource;
use App\Http\Resources\PizzaSizeResource;
use App\Http\Resources\ProductResource;
use App\Models\MenuBanner;
use App\Models\Neighborhood;
use App\Models\PizzaFlavor;
use App\Models\PizzaSize;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\Table;
use App\Services\AvailabilityScheduleService;
use App\Services\StoreAvailabilityService;

class GetDigitalCatalogAction
{
    public function __construct(
        private readonly StoreAvailabilityService $storeAvailabilityService,
        private readonly AvailabilityScheduleService $availabilityScheduleService,
    ) {}

    public function execute(): array
    {
        $storeSetting = StoreSetting::first();
        $availability = $this->storeAvailabilityService->evaluate($storeSetting);

        $flavors = PizzaFlavor::query()
            ->where('is_active_delivery', true)
            ->where('show_on_digital_menu', true)
            ->orderBy('name')
            ->get();

        $products = Product::query()
            ->with([
                'complementGroups' => fn ($q) => $q
                    ->where('status', 'active')
                    ->with(['options' => fn ($oq) => $oq->where('is_active', true)]),
            ])
            ->where('is_active_delivery', true)
            ->where('show_on_digital_menu', true)
            ->where('is_out_of_stock', false)
            ->orderBy('category')
            ->orderBy('name')
            ->get()
            ->filter(fn (Product $product): bool => $this->availabilityScheduleService->isProductAvailableNow($product, $storeSetting))
            ->values();

        // Banners linked to a product inherit its stock & availability schedule automatically
        $banners = MenuBanner::with('product')
            ->where('is_active', true)
            ->orderBy('display_order')
            ->get()
            ->filter(function (MenuBanner $banner) use ($storeSetting): bool {
                if (! $banner->product) {
                    return true;
                }

                if (! $banner->product->is_active_delivery || ! $banner->product->show_on_digital_menu) {
                    return false;
                }

                return $this->availabilityScheduleService->isProductAvailableNow($banner->product, $storeSetting);
            })
            ->take(3)
            ->values();

        $tables = Table::query()
            ->withCount('activeOrders')
            ->orderBy('name')
            ->get()
            ->map(static function (Table $table) {
                $isFree = (int) $table->active_orders_count === 0;

                return [
                    'id' => $table->id,
                    'name' => $table->name,
                    'status' => $isFree ? 'free' : 'occupied',
                    'is_available_for_dine_in' => $isFree,
                ];
            });

        return [
            'storeSetting' => $storeSetting,
            'store_availability' => $availability,
            'banners' => $banners,
            'pizza_sizes' => PizzaSizeResource::collection(PizzaSize::all()),
            'pizza_flavors' => PizzaFlavorResource::collection($flavors),
            'products' => ProductResource::collection($products),
            'neighborhoods' => NeighborhoodResource::collection(
                Neighborhood::query()->orderBy('city')->orderBy('name')->get()
            ),
            'tables' => $tables,
        ];
    }
}

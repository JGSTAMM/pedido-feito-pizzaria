<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\Neighborhood;
use App\Models\PizzaFlavor;
use App\Models\PizzaSize;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Support\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class WhatsAppCatalogContextBuilder
{
    public function __construct(
        private readonly StoreAvailabilityService $availabilityService,
    ) {}

    public static function normalize(string $text): string
    {
        $ascii = Str::ascii(mb_strtolower(trim($text)));
        $clean = preg_replace('/[^a-z0-9\s\.\-\/]/', ' ', $ascii) ?? $ascii;
        $normalized = trim(preg_replace('/\s+/', ' ', $clean) ?? $clean);

        // Canonicalize common Brazilian Portuguese pizza/food spelling variants
        $spellingMap = [
            '/\b(mozarela|mozzarella|mozarella|mussarella|mucarela|musarela)\b/' => 'mussarela',
            '/\b(calabreza|calabressa)\b/' => 'calabresa',
            '/\b(portugueza)\b/' => 'portuguesa',
            '/\b(catupiri|catupiry)\b/' => 'catupiry',
            '/\b(estrogonofe|estrogonoff|strogonof|strogonofe)\b/' => 'strogonoff',
            '/\b(marguerita|margerita|margarita)\b/' => 'margherita',
            '/\b(beicon)\b/' => 'bacon',
            '/\b(broro|brotoo|brotin)\b/' => 'broto',
            '/\bon-line\b/' => 'online',
        ];

        return (string) preg_replace(array_keys($spellingMap), array_values($spellingMap), $normalized);
    }

    /**
     * Loads the active tenant's real operational catalog from database.
     *
     * @return array{
     *   settings: ?StoreSetting,
     *   availability: array<string, mixed>,
     *   sizes: Collection<int, PizzaSize>,
     *   flavors: Collection<int, PizzaFlavor>,
     *   unavailable_flavors: Collection<int, PizzaFlavor>,
     *   borders: Collection<int, Product>,
     *   products: Collection<int, Product>,
     *   neighborhoods: Collection<int, Neighborhood>,
     *   coupons: Collection<int, Coupon>,
     *   menu_url: string
     * }
     */
    public function load(): array
    {
        $settings = StoreSetting::first();
        $availability = $this->availabilityService->evaluate($settings);

        $sizes = PizzaSize::orderBy('slices')->orderBy('name')->get();
        $flavors = PizzaFlavor::where('is_active_delivery', true)
            ->orderByRaw('LENGTH(name) DESC')
            ->get();

        $unavailableFlavors = PizzaFlavor::where('is_active_delivery', false)
            ->where('show_on_digital_menu', true)
            ->orderByRaw('LENGTH(name) DESC')
            ->get();

        $borders = Product::where('is_active_delivery', true)
            ->where('category', 'Extras')
            ->orderByRaw('LENGTH(name) DESC')
            ->get();

        $products = Product::where('is_active_delivery', true)
            ->where(function ($q) {
                $q->whereNull('category')->orWhere('category', '!=', 'Extras');
            })
            ->orderByRaw('LENGTH(name) DESC')
            ->get();

        $neighborhoods = Neighborhood::orderByRaw('LENGTH(name) DESC')->get();
        $coupons = Coupon::where('is_active', true)->get();

        $baseUrl = rtrim((string) config('app.url', 'https://www.pedidofeito.tech'), '/');
        $slug = app(TenantContext::class)->tenant()?->slug;
        $menuUrl = $slug ? "{$baseUrl}/{$slug}" : "{$baseUrl}/menu";

        return [
            'settings' => $settings,
            'availability' => $availability,
            'sizes' => $sizes,
            'flavors' => $flavors,
            'unavailable_flavors' => $unavailableFlavors,
            'borders' => $borders,
            'products' => $products,
            'neighborhoods' => $neighborhoods,
            'coupons' => $coupons,
            'menu_url' => $menuUrl,
        ];
    }

    /**
     * Builds a compact structured catalog summary for external LLM prompts (Gemini / OpenAI).
     *
     * @param  array<string, mixed>  $catalog
     */
    public function formatLlmCatalogPrompt(array $catalog): string
    {
        $lines = [];

        /** @var Collection<int, PizzaSize> $sizes */
        $sizes = $catalog['sizes'];
        if ($sizes->isNotEmpty()) {
            $sizeList = $sizes->map(fn (PizzaSize $s) => "[id={$s->id}] {$s->name} ({$s->slices} fatias, até {$s->max_flavors} sabores)")->implode('; ');
            $lines[] = "Tamanhos de Pizza: {$sizeList}";
        }

        /** @var Collection<int, PizzaFlavor> $flavors */
        $flavors = $catalog['flavors'];
        if ($flavors->isNotEmpty()) {
            $flavorList = $flavors->take(45)->map(fn (PizzaFlavor $f) => "[id={$f->id}] {$f->name} (base R$ ".number_format((float) $f->base_price, 2, ',', '.').')')->implode('; ');
            $lines[] = "Sabores de Pizza DISPONÍVEIS: {$flavorList}";
        }

        /** @var Collection<int, PizzaFlavor> $unavailableFlavors */
        $unavailableFlavors = $catalog['unavailable_flavors'] ?? collect();
        if ($unavailableFlavors->isNotEmpty()) {
            $unavailableList = $unavailableFlavors->take(45)->pluck('name')->implode(', ');
            $lines[] = "Sabores de Pizza EM FALTA (INDISPONÍVEIS — NUNCA aceitar no pedido; avisar educadamente que está em falta): {$unavailableList}";
        }

        /** @var Collection<int, Product> $borders */
        $borders = $catalog['borders'];
        if ($borders->isNotEmpty()) {
            $borderList = $borders->take(15)->map(fn (Product $b) => "[id={$b->id}] {$b->name} (+R$ ".number_format((float) $b->price, 2, ',', '.').')')->implode('; ');
            $lines[] = "Bordas Recheadas: {$borderList}";
        }

        /** @var Collection<int, Product> $products */
        $products = $catalog['products'];
        if ($products->isNotEmpty()) {
            $prodList = $products->take(35)->map(function (Product $p) {
                $price = ($p->promotional_price !== null && (float) $p->promotional_price > 0)
                    ? (float) $p->promotional_price
                    : (float) $p->price;

                return "[id={$p->id}] {$p->name} (R$ ".number_format($price, 2, ',', '.').')';
            })->implode('; ');
            $lines[] = "Produtos/Bebidas: {$prodList}";
        }

        /** @var Collection<int, Neighborhood> $neighborhoods */
        $neighborhoods = $catalog['neighborhoods'];
        if ($neighborhoods->isNotEmpty()) {
            $nbList = $neighborhoods->take(30)->map(fn (Neighborhood $n) => "[id={$n->id}] {$n->name}: R$ ".number_format((float) $n->delivery_fee, 2, ',', '.'))->implode('; ');
            $lines[] = "Bairros e Taxas: {$nbList}";
        }

        $availability = is_array($catalog['availability'] ?? null) ? $catalog['availability'] : [];
        if ($availability !== []) {
            $nextOpening = $availability['next_opening']['natural_phrase'] ?? null;
            $preorderActive = (bool) ($availability['allow_preorder_when_closed'] ?? false);
            $lines[] = 'Pré-reserva com loja fechada: '.($preorderActive ? 'ATIVADA (aceita nome + celular + horário válido)' : 'DESATIVADA (não agendar pedido fechado)')
                .($nextOpening ? " | Próxima abertura: {$nextOpening}" : '');
        }

        return implode("\n", $lines);
    }
}

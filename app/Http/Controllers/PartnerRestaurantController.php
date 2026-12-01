<?php

namespace App\Http\Controllers;

use App\Models\PartnerRestaurant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class PartnerRestaurantController extends Controller
{
    public function store(Request $request)
    {
        abort_if(! (bool) (Auth::user()?->is_super_admin ?? false), 403, 'Acesso restrito ao Administrador Master.');

        $validated = $this->validatePartner($request);

        $logoUrl = null;
        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->store('partners', 'public');
            $logoUrl = '/storage/'.$path;
        }

        PartnerRestaurant::create([
            'name' => $validated['name'],
            'slug' => PartnerRestaurant::makeUniqueSlug($validated['name']),
            'initials' => strtoupper(trim($validated['initials'] ?? '')) ?: PartnerRestaurant::deriveInitials($validated['name']),
            'logo_url' => $logoUrl,
            'tile_bg_color' => ($validated['tile_bg_color'] ?? null) ?: '#6D28D9',
            'tile_text_color' => ($validated['tile_text_color'] ?? null) ?: '#FFFFFF',
            'segment' => $validated['segment'] ?? null,
            'city' => $validated['city'] ?? null,
            'menu_url' => $validated['menu_url'],
            'testimonial_quote' => $validated['testimonial_quote'] ?? null,
            'testimonial_author' => $validated['testimonial_author'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
        ]);

        return redirect()->back()->with('success', 'Restaurante parceiro adicionado ao carrossel!');
    }

    public function update(Request $request, PartnerRestaurant $partnerRestaurant)
    {
        abort_if(! (bool) (Auth::user()?->is_super_admin ?? false), 403, 'Acesso restrito ao Administrador Master.');

        $validated = $this->validatePartner($request);

        $logoUrl = $partnerRestaurant->logo_url;
        if ($request->hasFile('logo')) {
            $this->deleteLocalLogo($partnerRestaurant->logo_url);
            $path = $request->file('logo')->store('partners', 'public');
            $logoUrl = '/storage/'.$path;
        } elseif ($request->boolean('remove_logo')) {
            $this->deleteLocalLogo($partnerRestaurant->logo_url);
            $logoUrl = null;
        }

        $partnerRestaurant->update([
            'name' => $validated['name'],
            'slug' => PartnerRestaurant::makeUniqueSlug($validated['name'], $partnerRestaurant->id),
            'initials' => strtoupper(trim($validated['initials'] ?? '')) ?: PartnerRestaurant::deriveInitials($validated['name']),
            'logo_url' => $logoUrl,
            'tile_bg_color' => ($validated['tile_bg_color'] ?? null) ?: '#6D28D9',
            'tile_text_color' => ($validated['tile_text_color'] ?? null) ?: '#FFFFFF',
            'segment' => $validated['segment'] ?? null,
            'city' => $validated['city'] ?? null,
            'menu_url' => $validated['menu_url'],
            'testimonial_quote' => $validated['testimonial_quote'] ?? null,
            'testimonial_author' => $validated['testimonial_author'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $partnerRestaurant->is_active,
        ]);

        return redirect()->back()->with('success', 'Restaurante parceiro atualizado!');
    }

    public function toggle(PartnerRestaurant $partnerRestaurant)
    {
        abort_if(! (bool) (Auth::user()?->is_super_admin ?? false), 403, 'Acesso restrito ao Administrador Master.');

        $partnerRestaurant->update([
            'is_active' => ! $partnerRestaurant->is_active,
        ]);

        return redirect()->back()->with(
            'success',
            $partnerRestaurant->is_active
                ? "{$partnerRestaurant->name} exibido no carrossel público!"
                : "{$partnerRestaurant->name} ocultado do carrossel."
        );
    }

    public function destroy(PartnerRestaurant $partnerRestaurant)
    {
        abort_if(! (bool) (Auth::user()?->is_super_admin ?? false), 403, 'Acesso restrito ao Administrador Master.');

        $this->deleteLocalLogo($partnerRestaurant->logo_url);
        $partnerRestaurant->delete();

        return redirect()->back()->with('success', 'Restaurante parceiro removido!');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePartner(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'initials' => ['nullable', 'string', 'max:6'],
            'tile_bg_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'tile_text_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'segment' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            'menu_url' => [
                'required',
                'string',
                'max:500',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $url = trim((string) $value);
                    if (! str_starts_with($url, '/') && ! preg_match('/^https?:\/\//i', $url)) {
                        $fail('A URL do cardápio deve começar com / ou http(s)://');
                    }
                },
            ],
            'testimonial_quote' => ['nullable', 'string', 'max:600'],
            'testimonial_author' => ['nullable', 'string', 'max:120'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['nullable', 'boolean'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);
    }

    private function deleteLocalLogo(?string $logoUrl): void
    {
        if (! $logoUrl || ! str_starts_with($logoUrl, '/storage/partners/')) {
            return;
        }

        $relative = str_replace('/storage/', '', $logoUrl);
        Storage::disk('public')->delete($relative);
    }
}

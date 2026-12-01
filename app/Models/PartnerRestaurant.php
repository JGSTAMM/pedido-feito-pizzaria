<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class PartnerRestaurant extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'name',
        'slug',
        'initials',
        'logo_url',
        'tile_bg_color',
        'tile_text_color',
        'segment',
        'city',
        'menu_url',
        'testimonial_quote',
        'testimonial_author',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public static function makeUniqueSlug(string $name, ?string $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'parceiro';
        $slug = $base;
        $counter = 2;

        while (
            static::where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    public static function deriveInitials(string $name): string
    {
        $stopWords = ['da', 'de', 'do', 'das', 'dos', 'e', '&'];
        $words = preg_split('/\s+/u', trim($name)) ?: [];
        $letters = collect($words)
            ->reject(fn ($w) => in_array(mb_strtolower($w), $stopWords, true))
            ->filter(fn ($w) => mb_strlen($w) > 1 || count($words) <= 2)
            ->take(2)
            ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))
            ->implode('');

        return $letters !== '' ? $letters : mb_strtoupper(mb_substr(trim($name), 0, 2));
    }
}

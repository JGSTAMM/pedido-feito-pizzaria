<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ingredient extends Model
{
    use BelongsToTenant, HasFactory, HasUuids;

    public const KIND_PURCHASED = 'purchased';

    public const KIND_PREPARED = 'prepared';

    public const ALLOWED_UNITS = ['kg', 'g', 'l', 'ml', 'un'];

    protected $fillable = [
        'saas_tenant_id',
        'name',
        'kind',
        'unit',
        'unit_cost_cents',
        'prep_loss_percent',
        'yield_quantity',
        'yield_unit',
        'is_active',
    ];

    protected $casts = [
        'unit_cost_cents' => 'integer',
        'prep_loss_percent' => 'float',
        'yield_quantity' => 'float',
        'is_active' => 'boolean',
    ];

    protected $appends = ['unit_cost'];

    protected function unitCost(): Attribute
    {
        return Attribute::get(fn (): float => round(((int) $this->unit_cost_cents) / 100, 4));
    }

    public function subRecipes(): HasMany
    {
        return $this->hasMany(IngredientRecipe::class, 'parent_ingredient_id');
    }

    public function usedInRecipes(): HasMany
    {
        return $this->hasMany(IngredientRecipe::class, 'child_ingredient_id');
    }

    public function productRecipes(): HasMany
    {
        return $this->hasMany(ProductRecipe::class, 'ingredient_id');
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ComplementGroup extends Model
{
    use BelongsToTenant, HasFactory, HasUuids;

    public const TYPE_SINGLE = 'single';

    public const TYPE_MULTIPLE = 'multiple';

    public const TYPE_SUMMABLE = 'summable';

    protected $fillable = [
        'saas_tenant_id',
        'title',
        'selection_type',
        'min_qty',
        'max_qty',
        'status',
        'sort_order',
    ];

    protected $casts = [
        'min_qty' => 'integer',
        'max_qty' => 'integer',
        'sort_order' => 'integer',
    ];

    public function options(): HasMany
    {
        return $this->hasMany(ComplementOption::class, 'complement_group_id')
            ->orderBy('sort_order')
            ->orderBy('name');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'complement_group_product')
            ->withPivot(['sort_order', 'saas_tenant_id'])
            ->withTimestamps();
    }
}

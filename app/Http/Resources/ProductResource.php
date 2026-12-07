<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $groups = $this->relationLoaded('complementGroups')
            ? $this->complementGroups->map(fn ($group) => [
                'id' => $group->id,
                'title' => $group->title,
                'selection_type' => $group->selection_type,
                'min_qty' => (int) $group->min_qty,
                'max_qty' => (int) $group->max_qty,
                'options' => $group->relationLoaded('options')
                    ? $group->options->map(fn ($opt) => [
                        'id' => $opt->id,
                        'name' => $opt->name,
                        'description' => $opt->description,
                        'price' => (float) $opt->price,
                        'image_url' => $opt->image_url,
                        'pdv_code' => $opt->pdv_code,
                        'max_qty_per_option' => $opt->max_qty_per_option !== null ? (int) $opt->max_qty_per_option : null,
                    ])->values()->all()
                    : [],
            ])->values()->all()
            : [];

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'price' => $this->price,
            'promotional_price' => $this->promotional_price,
            'category' => $this->category,
            'image_url' => $this->image_url,
            'variations' => $this->variations,
            'track_stock' => (bool) ($this->track_stock ?? false),
            'stock_quantity' => $this->stock_quantity !== null ? (int) $this->stock_quantity : null,
            'is_out_of_stock' => (bool) ($this->is_out_of_stock ?? false),
            'availability_schedule' => $this->availability_schedule ?? [],
            'pdv_code' => $this->pdv_code,
            'complement_groups' => $groups,
        ];
    }
}

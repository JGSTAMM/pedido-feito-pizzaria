<?php

namespace App\Services;

use App\Models\ComplementGroup;
use App\Models\ComplementOption;
use App\Models\Product;

class ComplementSelectionService
{
    /**
     * Validates selected complements against active complement groups attached to $product,
     * computing canonical extra unit price and compact human summary.
     *
     * Supports both flat entries (`[['group_id' => ..., 'option_id' => ..., 'quantity' => 2]]`)
     * and nested group entries (`[['group_id' => ..., 'options' => [['option_id' => ..., 'quantity' => 2]]]]`).
     *
     * @param  array<int, mixed>  $rawSelections
     * @return array{extra_unit_price: float, summary: string, snapshots: array<int, array<string, mixed>>}
     */
    public function resolveAndValidateForProduct(Product $product, array $rawSelections): array
    {
        $groups = $product->complementGroups()
            ->where('status', 'active')
            ->with(['options' => fn ($q) => $q->where('is_active', true)])
            ->get();

        if ($groups->isEmpty()) {
            return [
                'extra_unit_price' => 0.0,
                'summary' => '',
                'snapshots' => [],
            ];
        }

        $requestedByGroupOption = $this->normalizeSelections($rawSelections);

        $extraUnitPrice = 0.0;
        $snapshots = [];
        $groupLines = [];

        /** @var ComplementGroup $group */
        foreach ($groups as $group) {
            $activeOptions = $group->options->keyBy('id');
            $groupRequests = $requestedByGroupOption[$group->id] ?? [];

            $groupQtySum = 0;
            $distinctSelected = 0;
            $optionLabels = [];

            foreach ($groupRequests as $optionId => $qty) {
                if ($qty <= 0) {
                    continue;
                }

                /** @var ComplementOption|null $option */
                $option = $activeOptions->get($optionId);
                if (! $option) {
                    throw new \InvalidArgumentException(
                        "O complemento selecionado no grupo '{$group->title}' não está mais disponível."
                    );
                }

                if ($group->selection_type !== ComplementGroup::TYPE_SUMMABLE && $qty > 1) {
                    $qty = 1;
                }

                if ($option->max_qty_per_option !== null && $option->max_qty_per_option > 0 && $qty > $option->max_qty_per_option) {
                    throw new \InvalidArgumentException(
                        "Quantidade máxima para '{$option->name}' em '{$group->title}' é {$option->max_qty_per_option}."
                    );
                }

                $groupQtySum += $qty;
                $distinctSelected++;

                $optionPrice = (float) $option->price;
                $lineTotal = round($optionPrice * $qty, 2);
                $extraUnitPrice = round($extraUnitPrice + $lineTotal, 2);

                $snapshots[] = [
                    'group_id' => $group->id,
                    'group_title' => $group->title,
                    'option_id' => $option->id,
                    'option_name' => $option->name,
                    'pdv_code' => $option->pdv_code,
                    'quantity' => $qty,
                    'unit_price' => $optionPrice,
                    'subtotal' => $lineTotal,
                ];

                $qtyPrefix = $qty > 1 ? "{$qty}x " : '+ ';
                $optionLabels[] = $optionPrice > 0
                    ? "{$qtyPrefix}{$option->name}"
                    : "{$qtyPrefix}{$option->name}";
            }

            if ($group->selection_type === ComplementGroup::TYPE_SINGLE && $distinctSelected > 1) {
                throw new \InvalidArgumentException(
                    "O grupo '{$group->title}' permite escolher apenas 1 opção."
                );
            }

            $minQty = max(0, (int) $group->min_qty);
            $maxQty = max(0, (int) $group->max_qty);

            if ($minQty > 0 && $groupQtySum < $minQty) {
                throw new \InvalidArgumentException(
                    "Selecione pelo menos {$minQty} opção(ões) obrigatória(s) em '{$group->title}' para '{$product->name}'."
                );
            }

            if ($maxQty > 0 && $groupQtySum > $maxQty) {
                throw new \InvalidArgumentException(
                    "O grupo '{$group->title}' aceita no máximo {$maxQty} seleção(ões) para '{$product->name}'."
                );
            }

            if ($optionLabels !== []) {
                $groupLines[] = "{$group->title}: ".implode(', ', $optionLabels);
            }
        }

        return [
            'extra_unit_price' => $extraUnitPrice,
            'summary' => implode(' | ', $groupLines),
            'snapshots' => $snapshots,
        ];
    }

    /**
     * @param  array<int, mixed>  $rawSelections
     * @return array<string, array<string, int>>
     */
    private function normalizeSelections(array $rawSelections): array
    {
        $map = [];

        foreach ($rawSelections as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            if (isset($entry['options']) && is_array($entry['options'])) {
                $groupId = (string) ($entry['group_id'] ?? '');
                if ($groupId === '') {
                    continue;
                }
                foreach ($entry['options'] as $opt) {
                    if (! is_array($opt)) {
                        continue;
                    }
                    $optId = (string) ($opt['option_id'] ?? $opt['id'] ?? '');
                    $qty = max(0, (int) ($opt['quantity'] ?? 1));
                    if ($optId !== '' && $qty > 0) {
                        $map[$groupId][$optId] = ($map[$groupId][$optId] ?? 0) + $qty;
                    }
                }
                continue;
            }

            $groupId = (string) ($entry['group_id'] ?? $entry['complement_group_id'] ?? '');
            $optId = (string) ($entry['option_id'] ?? $entry['complement_option_id'] ?? $entry['id'] ?? '');
            $qty = max(0, (int) ($entry['quantity'] ?? 1));
            if ($groupId !== '' && $optId !== '' && $qty > 0) {
                $map[$groupId][$optId] = ($map[$groupId][$optId] ?? 0) + $qty;
            }
        }

        return $map;
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\ComplementGroup;
use App\Models\ComplementOption;
use App\Models\Product;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ComplementGroupController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePayload($request);

        DB::transaction(function () use ($validated, $request): void {
            $group = ComplementGroup::create([
                'title' => $validated['title'],
                'selection_type' => $validated['selection_type'],
                'min_qty' => (int) ($validated['min_qty'] ?? 0),
                'max_qty' => (int) ($validated['max_qty'] ?? 1),
                'status' => $validated['status'] ?? 'active',
                'sort_order' => (int) ($validated['sort_order'] ?? 0),
            ]);

            $this->syncOptions($group, $validated['options'] ?? [], $request);
            $this->syncProducts($group, $validated['product_ids'] ?? []);
        });

        return redirect()->back()->with('success', "Grupo de complementos '{$validated['title']}' criado com sucesso.");
    }

    public function update(Request $request, ComplementGroup $complementGroup): RedirectResponse
    {
        $tenantId = app(TenantContext::class)->id();
        if ($tenantId !== null && (string) $complementGroup->saas_tenant_id !== (string) $tenantId) {
            abort(404);
        }

        $validated = $this->validatePayload($request);

        DB::transaction(function () use ($complementGroup, $validated, $request): void {
            $complementGroup->update([
                'title' => $validated['title'],
                'selection_type' => $validated['selection_type'],
                'min_qty' => (int) ($validated['min_qty'] ?? 0),
                'max_qty' => (int) ($validated['max_qty'] ?? 1),
                'status' => $validated['status'] ?? $complementGroup->status,
                'sort_order' => (int) ($validated['sort_order'] ?? $complementGroup->sort_order),
            ]);

            $this->syncOptions($complementGroup, $validated['options'] ?? [], $request);
            $this->syncProducts($complementGroup, $validated['product_ids'] ?? []);
        });

        return redirect()->back()->with('success', "Grupo de complementos '{$complementGroup->title}' atualizado.");
    }

    public function toggleStatus(Request $request, ComplementGroup $complementGroup): RedirectResponse
    {
        $tenantId = app(TenantContext::class)->id();
        if ($tenantId !== null && (string) $complementGroup->saas_tenant_id !== (string) $tenantId) {
            abort(404);
        }

        $nextStatus = $request->input('status');
        if (! in_array($nextStatus, ['active', 'inactive', 'out_of_stock'], true)) {
            $nextStatus = $complementGroup->status === 'active' ? 'inactive' : 'active';
        }

        $complementGroup->update(['status' => $nextStatus]);

        return redirect()->back()->with('success', "Status do grupo '{$complementGroup->title}' atualizado.");
    }

    public function destroy(ComplementGroup $complementGroup): RedirectResponse
    {
        $tenantId = app(TenantContext::class)->id();
        if ($tenantId !== null && (string) $complementGroup->saas_tenant_id !== (string) $tenantId) {
            abort(404);
        }

        $complementGroup->delete();

        return redirect()->back()->with('success', 'Grupo de complementos removido.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request): array
    {
        $validated = $request->validate([
            'title' => 'required|string|max:150',
            'selection_type' => 'required|in:single,multiple,summable',
            'min_qty' => 'required|integer|min:0|max:50',
            'max_qty' => 'required|integer|min:1|max:99',
            'status' => 'nullable|in:active,inactive,out_of_stock',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'product_ids' => 'nullable|array',
            'product_ids.*' => 'uuid',
            'options' => 'nullable|array',
            'options.*.id' => 'nullable|uuid',
            'options.*.name' => 'required|string|max:150',
            'options.*.description' => 'nullable|string|max:255',
            'options.*.price' => 'required|numeric|min:0|max:9999',
            'options.*.pdv_code' => 'nullable|string|max:60',
            'options.*.max_qty_per_option' => 'nullable|integer|min:1|max:50',
            'options.*.is_active' => 'nullable|boolean',
            'options.*.image_file' => 'nullable|image|max:3072',
        ]);

        if (($validated['selection_type'] ?? 'single') === 'single') {
            $validated['max_qty'] = 1;
            $validated['min_qty'] = min(1, (int) $validated['min_qty']);
        } elseif ((int) $validated['max_qty'] < (int) $validated['min_qty']) {
            $validated['max_qty'] = (int) $validated['min_qty'];
        }

        return $validated;
    }

    /**
     * @param  array<int, array<string, mixed>>  $options
     */
    private function syncOptions(ComplementGroup $group, array $options, Request $request): void
    {
        $existing = $group->options()->get()->keyBy('id');
        $keepIds = [];

        foreach (array_values($options) as $idx => $opt) {
            $optId = $opt['id'] ?? null;
            /** @var ComplementOption|null $model */
            $model = $optId ? $existing->get($optId) : null;

            $imagePath = $model?->image;
            if ($request->hasFile("options.{$idx}.image_file")) {
                if ($imagePath) {
                    Storage::disk('public')->delete($imagePath);
                }
                $imagePath = $request->file("options.{$idx}.image_file")->store('complements', 'public');
            }

            $payload = [
                'complement_group_id' => $group->id,
                'name' => trim((string) $opt['name']),
                'description' => isset($opt['description']) ? trim((string) $opt['description']) : null,
                'price' => (float) ($opt['price'] ?? 0),
                'image' => $imagePath,
                'pdv_code' => isset($opt['pdv_code']) && trim((string) $opt['pdv_code']) !== '' ? trim((string) $opt['pdv_code']) : null,
                'max_qty_per_option' => ! empty($opt['max_qty_per_option']) ? (int) $opt['max_qty_per_option'] : null,
                'is_active' => array_key_exists('is_active', $opt) ? (bool) $opt['is_active'] : true,
                'sort_order' => $idx,
            ];

            if ($model) {
                $model->update($payload);
                $keepIds[] = $model->id;
            } else {
                $created = ComplementOption::create($payload);
                $keepIds[] = $created->id;
            }
        }

        foreach ($existing as $id => $old) {
            if (! in_array($id, $keepIds, true)) {
                $old->delete();
            }
        }
    }

    /**
     * @param  array<int, string>  $productIds
     */
    private function syncProducts(ComplementGroup $group, array $productIds): void
    {
        $tenantId = app(TenantContext::class)->id();
        $validProductIds = Product::whereIn('id', $productIds)->pluck('id')->all();

        $pivotSync = [];
        foreach (array_values($validProductIds) as $idx => $pid) {
            $pivotSync[$pid] = [
                'saas_tenant_id' => $tenantId,
                'sort_order' => $idx,
            ];
        }

        $group->products()->sync($pivotSync);
    }
}

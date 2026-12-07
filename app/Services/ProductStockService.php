<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class ProductStockService
{
    /**
     * Atomically consumes tracked stock inside an existing DB transaction.
     * Automatically pauses product (`is_out_of_stock = true`) when stock hits 0.
     *
     * @throws \InvalidArgumentException when product is out of stock or stock is lower than $quantity
     */
    public function consume(Product $product, int $quantity): void
    {
        if ($quantity <= 0) {
            return;
        }

        /** @var Product|null $locked */
        $locked = Product::where('id', $product->id)->lockForUpdate()->first();
        if (! $locked) {
            return;
        }

        if ((bool) $locked->is_out_of_stock) {
            throw new \InvalidArgumentException("O item '{$locked->name}' está esgotado no momento.");
        }

        if (! (bool) $locked->track_stock) {
            return;
        }

        $available = max(0, (int) ($locked->stock_quantity ?? 0));
        if ($available < $quantity) {
            throw new \InvalidArgumentException(
                "Estoque insuficiente para '{$locked->name}' (disponível: {$available})."
            );
        }

        $nextQty = max(0, $available - $quantity);
        $locked->stock_quantity = $nextQty;
        if ($nextQty <= 0) {
            $locked->is_out_of_stock = true;
        }
        $locked->save();
    }

    /**
     * Restores tracked stock when an order is cancelled or deleted.
     */
    public function restoreForOrder(Order $order): void
    {
        $order->loadMissing('items');

        DB::transaction(function () use ($order): void {
            foreach ($order->items as $item) {
                if (! $item->product_id || (int) $item->quantity <= 0) {
                    continue;
                }

                /** @var Product|null $locked */
                $locked = Product::where('id', $item->product_id)->lockForUpdate()->first();
                if (! $locked || ! (bool) $locked->track_stock) {
                    continue;
                }

                $nextQty = max(0, (int) ($locked->stock_quantity ?? 0)) + (int) $item->quantity;
                $locked->stock_quantity = $nextQty;
                if ($nextQty > 0 && $locked->is_out_of_stock) {
                    $locked->is_out_of_stock = false;
                }
                $locked->save();
            }
        });
    }
}

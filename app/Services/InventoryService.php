<?php

namespace App\Services;

use App\Models\Inventory;
use App\Models\ProductVariantSize;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class InventoryService
{
    /**
     * Validate and deduct sold quantities from a store's inventory.
     *
     * @param array<int, array<string, mixed>> $items
     */
    public function deduct(int $storeId, array $items): void
    {
        $requiredBySize = $this->aggregateQtyBySize($items);

        foreach ($requiredBySize as $sizeId => $neededQty) {
            $inventory = DB::table('inventories')
                ->where('store_id', $storeId)
                ->where('product_variant_size_id', $sizeId)
                ->first();

            if (!$inventory) {
                throw new RuntimeException('Inventory record not found for product in store');
            }

            if ((int) $inventory->qty < $neededQty) {
                $label = $this->describeSize($sizeId);
                throw new RuntimeException("Not enough stock for product: {$label}");
            }
        }

        foreach ($items as $item) {
            DB::table('inventories')
                ->where('store_id', $storeId)
                ->where('product_variant_size_id', $item['product_variant_size_id'])
                ->decrement('qty', (int) $item['qty']);
        }
    }

    /**
     * Increment inventory for a given store and variant size.
     */
    public function increment(int $storeId, int $productVariantSizeId, int $qty): void
    {
        if ($qty <= 0) {
            return;
        }

        $inventory = Inventory::firstOrCreate([
            'store_id' => $storeId,
            'product_variant_size_id' => $productVariantSizeId,
        ], ['qty' => 0]);

        $inventory->qty += $qty;
        $inventory->save();
    }

    /**
     * Restore inventory for a collection of invoice/transfer items.
     */
    public function restoreItems(int $storeId, iterable $items): void
    {
        foreach ($items as $item) {
            $this->increment($storeId, (int) $item->product_variant_size_id, (int) $item->qty);
        }
    }

    /**
     * Validate and deduct outgoing transfer stock from the origin store without
     * immediately adding it to the destination store (2-step transfer confirmation).
     *
     * @param array<int, array<string, mixed>> $items
     */
    public function dispatchOut(int $fromStoreId, array $items): void
    {
        $requiredBySize = $this->aggregateQtyBySize($items);

        foreach ($requiredBySize as $sizeId => $neededQty) {
            $inv = Inventory::where('store_id', $fromStoreId)
                ->where('product_variant_size_id', $sizeId)
                ->first();

            $available = $inv ? (int) $inv->qty : 0;
            if (!$inv || $available < $neededQty) {
                $label = $this->describeSize($sizeId);
                throw new RuntimeException("Stok tidak mencukupi untuk {$label} (tersedia: {$available}, diminta: {$neededQty}).");
            }
        }

        foreach ($items as $item) {
            $qty = (int) $item['qty'];
            $sizeId = (int) $item['product_variant_size_id'];

            $invFrom = Inventory::where('store_id', $fromStoreId)
                ->where('product_variant_size_id', $sizeId)
                ->firstOrFail();

            $invFrom->qty -= $qty;
            $invFrom->save();
        }
    }

    /**
     * Transfer stock from origin store to destination store.
     * Strictly validates available origin stock for all items before mutating anything.
     *
     * @param array<int, array<string, mixed>> $items
     */
    public function transferOut(int $fromStoreId, int $toStoreId, array $items): void
    {
        $requiredBySize = $this->aggregateQtyBySize($items);

        foreach ($requiredBySize as $sizeId => $neededQty) {
            $inv = Inventory::where('store_id', $fromStoreId)
                ->where('product_variant_size_id', $sizeId)
                ->first();

            $available = $inv ? (int) $inv->qty : 0;
            if (!$inv || $available < $neededQty) {
                $label = $this->describeSize($sizeId);
                throw new RuntimeException("Stok tidak mencukupi untuk {$label} (tersedia: {$available}, diminta: {$neededQty}).");
            }
        }

        foreach ($items as $item) {
            $qty = (int) $item['qty'];
            $sizeId = (int) $item['product_variant_size_id'];

            $invFrom = Inventory::where('store_id', $fromStoreId)
                ->where('product_variant_size_id', $sizeId)
                ->firstOrFail();

            $invFrom->qty -= $qty;
            $invFrom->save();

            $this->increment($toStoreId, $sizeId, $qty);
        }
    }

    /**
     * Add incoming stock to a store.
     *
     * @param array<int, array<string, mixed>> $items
     */
    public function transferIn(int $storeId, array $items): void
    {
        foreach ($items as $item) {
            $this->increment($storeId, (int) $item['product_variant_size_id'], (int) $item['qty']);
        }
    }

    /**
     * Sum requested quantities per size ID so duplicate lines in the same request
     * cannot bypass stock checks.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, int>
     */
    private function aggregateQtyBySize(array $items): array
    {
        $totals = [];
        foreach ($items as $item) {
            $sizeId = (int) $item['product_variant_size_id'];
            $totals[$sizeId] = ($totals[$sizeId] ?? 0) + (int) $item['qty'];
        }

        return $totals;
    }

    private function describeSize(int $sizeId): string
    {
        $size = ProductVariantSize::with('variant.product')->find($sizeId);
        if (!$size) {
            return "ID #{$sizeId}";
        }

        $parts = array_filter([
            $size->variant?->product?->name,
            $size->variant?->name,
            $size->size,
        ]);

        return $parts ? implode(' - ', $parts) : "ID #{$sizeId}";
    }
}

<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockItem;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

/**
 * Stock initial et inventaire : fixe la quantité comptée de chaque produit dans un magasin
 * et trace l'écart (mouvement « Stock initial » ou « Ajustement d'inventaire »).
 * Utilisé par le site et par l'application mobile.
 */
class StockAdjustmentService
{
    /**
     * @param array<int|string, float|int|string> $quantities product_id => quantité comptée (unité de base)
     * @return int nombre de produits modifiés
     */
    public function apply(int $stockId, array $quantities, string $notes = '', ?int $userId = null): int
    {
        $notes = trim($notes);
        $count = 0;

        DB::transaction(function () use ($stockId, $quantities, $notes, $userId, &$count) {
            $productIds = Product::whereIn('id', array_keys($quantities))->pluck('id');

            foreach ($productIds as $prodId) {
                $newQty = round((float) $quantities[$prodId], 2);

                $item = StockItem::where('stock_id', $stockId)->where('product_id', $prodId)
                    ->lockForUpdate()->first()
                    ?? StockItem::create(['stock_id' => $stockId, 'product_id' => $prodId, 'quantity' => 0]);

                $diff = round($newQty - (float) $item->quantity, 2);
                if ($diff == 0.0) {
                    continue;
                }

                $isInitial = (float) $item->quantity == 0.0
                    && !StockMovement::where('stock_id', $stockId)->where('product_id', $prodId)->exists();

                $item->update(['quantity' => $newQty]);

                StockMovement::create([
                    'stock_id'      => $stockId,
                    'product_id'    => $prodId,
                    'type'          => $diff > 0 ? 'in' : 'out',
                    'quantity'      => abs($diff),
                    'origin_module' => 'adjustment',
                    'origin_type'   => $isInitial ? 'initial' : 'adjustment',
                    'user_id'       => $userId ?? auth()->id(),
                    'notes'         => $notes !== '' ? $notes : ($isInitial ? 'Stock initial' : 'Ajustement d\'inventaire'),
                ]);
                $count++;
            }
        });

        return $count;
    }
}

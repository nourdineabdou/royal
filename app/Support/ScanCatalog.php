<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductPackaging;
use Illuminate\Support\Collection;

/**
 * Catalogue envoyé aux écrans de scan (sorties, réceptions) : produits, unités,
 * emballages avec leur contenance et leur code-barres.
 */
class ScanCatalog
{
    public static function all(): Collection
    {
        return Product::with(['unit', 'productPackagings.packaging'])->orderBy('name')->get()
            ->map(fn (Product $p) => self::entry($p))->values();
    }

    public static function entry(Product $p): array
    {
        $p->loadMissing(['unit', 'productPackagings.packaging']);
        $levels = $p->packagingLevels();
        $levelOf = fn (ProductPackaging $pp) => $levels['outer']?->id === $pp->id ? 'outer' : ($levels['inner']?->id === $pp->id ? 'inner' : null);

        return [
            'id'         => $p->id,
            'name'       => $p->name,
            'brand'      => $p->brand,
            'ref'        => $p->reference,
            'unit'       => $p->unit->symbol ?? '',
            'unit_name'  => $p->unit->name ?? '',
            'bulk'       => (bool) $p->is_bulk,
            'summary'    => $p->packagingSummary(), // ex : « 1 carton = 12 bocaux × 400 g (4,8 kg) »
            'packagings' => $p->productPackagings
                ->sortByDesc(fn ($pp) => (float) $pp->quantity)
                ->map(fn (ProductPackaging $pp) => [
                    'id'           => $pp->id,
                    'packaging_id' => $pp->packaging_id,
                    'level'        => $levelOf($pp), // outer | inner | null
                    'name'         => $pp->packaging->name ?? 'Emballage',
                    'qty'          => (float) $pp->quantity,
                    'barcode'      => $pp->barcode,
                    'breakdown'    => $pp->breakdown($p->productPackagings), // ex : « 12 × Bouteille 1 L »
                ])->values(),
        ];
    }
}

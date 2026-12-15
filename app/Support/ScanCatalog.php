<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductPackaging;
use Illuminate\Support\Collection;

/**
 * Catalogue envoyé aux écrans de scan (sorties, réceptions, inventaire) : produits, unités,
 * emballages avec leur contenance, leur code-barres, leur niveau (carton / contenant) et leur variante (marque).
 */
class ScanCatalog
{
    public static function all(): Collection
    {
        return Product::with(['unit', 'variants', 'productPackagings.packaging'])->selectable()->orderBy('name')->get()
            ->map(fn (Product $p) => self::entry($p))->values();
    }

    public static function entry(Product $p): array
    {
        $p->loadMissing(['unit', 'variants', 'productPackagings.packaging']);

        // Pour chaque emballage : sa variante, son niveau et le contenant unitaire de sa variante
        $info = [];
        $variants = $p->variantLevels()->values();
        foreach ($variants as $k => $l) {
            foreach (['outer', 'inner'] as $lvl) {
                if ($l[$lvl]) {
                    $info[$l[$lvl]->id] = [
                        'variant' => $k,
                        'brand'   => $l['variant']?->brand,
                        'level'   => $lvl,
                        'inner'   => $l['inner'] ? ['name' => $l['inner']->packaging->name ?? 'unité', 'qty' => (float) $l['inner']->quantity] : null,
                    ];
                }
            }
        }

        return [
            'id'         => $p->id,
            'name'       => $p->name,
            'brand'      => $p->brand,
            'ref'        => $p->reference,
            'unit'       => $p->unit->symbol ?? '',
            'unit_name'  => $p->unit->name ?? '',
            'bulk'       => (bool) $p->is_bulk,
            'variants'   => $variants->count(),
            'summary'    => $p->packagingSummary(), // ex : « 1 carton = 12 bocaux × 400 g (4,8 kg) »
            'packagings' => $p->productPackagings
                ->sortBy(fn ($pp) => sprintf('%03d-%015.2f', $info[$pp->id]['variant'] ?? 999, 1e12 - (float) $pp->quantity))
                ->map(fn (ProductPackaging $pp) => [
                    'id'           => $pp->id,
                    'packaging_id' => $pp->packaging_id,
                    'variant'      => $info[$pp->id]['variant'] ?? null,
                    'brand'        => $info[$pp->id]['brand'] ?? null,
                    'level'        => $info[$pp->id]['level'] ?? null, // outer | inner | null
                    'inner'        => $info[$pp->id]['inner'] ?? null,  // contenant de la même variante
                    'name'         => $pp->packaging->name ?? 'Emballage',
                    'qty'          => (float) $pp->quantity,
                    'barcode'      => $pp->barcode,
                    'breakdown'    => $pp->breakdown($p->productPackagings), // ex : « 12 × Bouteille 1 L »
                ])->values(),
        ];
    }
}

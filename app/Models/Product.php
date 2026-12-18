<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = [
        'name',
        'brand',
        'reference',
        'barcode',
        'min_stock',
        'is_bulk',
        'is_consumable',
        'sale_price',
        'unit_id',
        'packaging_id',
        'product_category_id',
    ];

    protected $casts = [
        'is_bulk' => 'boolean',
        'is_consumable' => 'boolean',
        'sale_price' => 'decimal:2',
        'min_stock' => 'decimal:2',
        'is_active' => 'boolean',
        'validated_at' => 'datetime',
    ];

    /**
     * Produits proposés dans les listes de choix (commandes, demandes, recettes, POS, scans…) :
     * les actifs, plus ceux déjà présents dans le document qu'on modifie ($keep).
     * L'historique (mouvements, stock, anciens documents) garde tous les produits.
     */
    public function scopeSelectable($query, iterable $keep = [])
    {
        $keep = collect($keep)->filter()->values()->all();

        return $query->where(fn ($q) => $q->where('products.is_active', true)
            ->when($keep, fn ($w) => $w->orWhereIn('products.id', $keep)));
    }

    /**
     * Produit suivant à vérifier (actif, pas encore validé), par ordre alphabétique après celui-ci ;
     * à la fin de la liste on reprend au début. null s'il n'en reste aucun.
     */
    public function nextToReview(): ?self
    {
        return self::where('is_active', true)->whereNull('validated_at')->where('id', '!=', $this->id)
            ->orderByRaw('(name < ? OR (name = ? AND id < ?))', [$this->name, $this->name, $this->id])
            ->orderBy('name')->orderBy('id')->first(['id', 'name']);
    }

    public function validator()
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    /** Seuil par défaut quand le produit n'a pas le sien : 3 emballages d'achat (3 sacs, 3 cartons…). */
    public const DEFAULT_MIN_PACKS = 3;

    /**
     * Seuil appliqué, en unité de base : celui de la fiche produit (somme des seuils de ses
     * variantes, tenue à jour à l'enregistrement), sinon 3 × le plus grand emballage.
     */
    public function effectiveMinStock(): float
    {
        if ($this->min_stock !== null) {
            return (float) $this->min_stock;
        }

        return self::DEFAULT_MIN_PACKS * $this->defaultMinUnit();
    }

    public function usesDefaultMinStock(): bool
    {
        return $this->min_stock === null;
    }

    /** Texte du seuil par défaut, ex : « 3 × Sac de 25 kg » ou « 3 kg ». */
    public function defaultMinLabel(): string
    {
        $pack = $this->largestPackaging();
        if ($pack) {
            return self::DEFAULT_MIN_PACKS . ' × ' . ($pack->packaging->name ?? 'emballage');
        }

        return self::DEFAULT_MIN_PACKS . ' ' . \App\Support\Qty::displayUnit($this->unit->symbol ?? '')['label'];
    }

    /** Contenance d'un « emballage » pour le seuil par défaut (plus grand emballage, sinon 1 kg / 1 L / 1 pièce). */
    private function defaultMinUnit(): float
    {
        $pack = $this->largestPackaging();
        if ($pack && (float) $pack->quantity > 0) {
            return (float) $pack->quantity;
        }

        return (float) \App\Support\Qty::displayUnit($this->unit->symbol ?? '')['factor'];
    }

    private function largestPackaging()
    {
        return $this->mainPackaging();
    }

    /** Emballage principal d'achat : le plus grand dont la contenance est connue (sac, carton…). */
    public function mainPackaging(): ?ProductPackaging
    {
        return $this->productPackagings->filter(fn ($pp) => (float) $pp->quantity > 0)
            ->sortByDesc(fn ($pp) => (float) $pp->quantity)->first();
    }

    /** Quantité (unité de base) exprimée en emballage principal, ex : « 10 × Sac de 25 kg ». */
    public function inMainPackaging(float $base): ?string
    {
        $pack = $this->mainPackaging();
        if (!$pack || $base <= 0) {
            return null;
        }

        return \App\Support\Qty::num($base / (float) $pack->quantity) . ' × ' . ($pack->packaging->name ?? 'emballage');
    }

    /**
     * Décompose une quantité (unité de base) en emballages, du plus grand au plus petit,
     * le reste en vrac. Ex : 41 bouteilles → [3 × Carton de 12, 5 × Bouteille de 1 L].
     *
     * @return array<int, array{qty: float, label: string}>
     */
    public function stockBreakdown(float $base): array
    {
        $parts = [];
        if ($base <= 0) {
            return $parts;
        }
        $packs = $this->productPackagings->filter(fn ($pp) => (float) $pp->quantity > 0)
            ->sortByDesc(fn ($pp) => (float) $pp->quantity)->values();
        $rest = $base;
        foreach ($packs as $pp) {
            $size = (float) $pp->quantity;
            $n = floor(($rest + 1e-6) / $size);
            if ($n >= 1) {
                $parts[] = ['qty' => $n, 'label' => $pp->packaging->name ?? 'emballage'];
                $rest -= $n * $size;
            }
        }
        if ($rest > 1e-6) {
            $parts[] = ['qty' => null, 'label' => \App\Support\Qty::format($rest, $this->unit->symbol ?? '') . ' en vrac'];
        }

        return $parts;
    }

    /**
     * Emballage et quantité proposés pour commander $base (unité de base) :
     * l'emballage principal (sac, carton…) avec la quantité correspondante, sinon en vrac.
     *
     * @return array{packaging_id: ?int, quantity: float}
     */
    public function suggestOrderLine(float $base): array
    {
        $pick = $this->mainPackaging();

        if (!$pick) {
            return ['packaging_id' => null, 'quantity' => round($base, 2)];
        }

        // Arrondi vers le bas pour ne jamais dépasser le restant de la demande
        return ['packaging_id' => $pick->packaging_id, 'quantity' => floor($base / (float) $pick->quantity * 100) / 100];
    }

    /** Nom affiché avec la marque : « Olives noires entières (Cartier) ». */
    public function getDisplayNameAttribute(): string
    {
        return $this->brand ? $this->name . ' (' . $this->brand . ')' : $this->name;
    }

    public function variants()
    {
        return $this->hasMany(ProductVariant::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Les deux niveaux d'emballage de la 1re variante (ou de tous les emballages s'il n'y a pas de variante).
     *
     * @return array{outer: ?ProductPackaging, inner: ?ProductPackaging}
     */
    public function packagingLevels(): array
    {
        $first = $this->variants->first();

        return self::levelsOf($first ? $first->packagingsFrom($this->productPackagings, true) : $this->productPackagings);
    }

    /**
     * Variantes avec leurs deux niveaux d'emballage.
     *
     * @return \Illuminate\Support\Collection<int, array{variant: ?ProductVariant, outer: ?ProductPackaging, inner: ?ProductPackaging}>
     */
    public function variantLevels(): \Illuminate\Support\Collection
    {
        if ($this->variants->isEmpty()) {
            return collect([['variant' => null] + self::levelsOf($this->productPackagings)]);
        }

        return $this->variants->values()->map(fn (ProductVariant $v, $i) => ['variant' => $v] + self::levelsOf($v->packagingsFrom($this->productPackagings, $i === 0)));
    }

    /**
     * Extérieur (carton…) et unitaire (bocal…) parmi des emballages.
     * Fiches créées avant cette distinction : le plus grand est l'extérieur ; s'il n'y en a
     * qu'un, c'est un extérieur quand son nom commence par Carton, Caisse, Sac, Pack ou Fardeau.
     *
     * @return array{outer: ?ProductPackaging, inner: ?ProductPackaging}
     */
    public static function levelsOf(\Illuminate\Support\Collection $packagings): array
    {
        $list = $packagings->filter(fn ($pp) => (float) $pp->quantity > 0)
            ->sortByDesc(fn ($pp) => (float) $pp->quantity)->values();

        $outer = $list->firstWhere('level', 'outer');
        $inner = $list->firstWhere('level', 'inner');
        $rest = $list->filter(fn ($pp) => !in_array($pp->level, ['outer', 'inner'], true))->values();

        if (!$outer && !$inner && $rest->count() === 1) {
            $only = $rest->first();
            $looksOuter = preg_match('/^(carton|caisse|sac|pack|fardeau)\b/iu', $only->packaging->name ?? '');

            return $looksOuter ? ['outer' => $only, 'inner' => null] : ['outer' => null, 'inner' => $only];
        }
        if (!$outer && $rest->isNotEmpty() && (!$inner || (float) $rest->first()->quantity > (float) $inner->quantity)) {
            $outer = $rest->shift();
        }
        if (!$inner && $rest->isNotEmpty()) {
            $inner = $rest->last();
        }

        return ['outer' => $outer, 'inner' => $inner];
    }

    /**
     * « 1 carton = 12 bocaux × 400 g (4,8 kg) », ou null sans emballage.
     * Plusieurs variantes : « Cartier : 1 carton = … ; Delicia : 1 carton = … ».
     */
    public function packagingSummary(): ?string
    {
        $variants = $this->variantLevels();
        if ($variants->count() > 1) {
            return $variants->map(fn ($l) => trim(($l['variant']?->brand ?: 'Sans marque') . ' : ' . ($this->levelsSummary($l) ?? 'vrac')))->implode(' ; ');
        }

        return $this->levelsSummary($variants->first());
    }

    /**
     * Seuils saisis par variante, exprimés dans l'emballage de la variante (carton, sinon contenant).
     *
     * @return \Illuminate\Support\Collection<int, array{variant: ProductVariant, pack: ?ProductPackaging, min: float, label: string}>
     */
    public function variantMinimums(): \Illuminate\Support\Collection
    {
        $u = $this->unit->symbol ?? '';

        return $this->variantLevels()
            ->filter(fn ($l) => $l['variant'] && $l['variant']->min_stock !== null && (float) $l['variant']->min_stock > 0)
            ->map(function ($l) use ($u) {
                $min = (float) $l['variant']->min_stock;
                $pack = $l['outer'] ?? $l['inner'];
                if ($pack && (float) $pack->quantity > 0) {
                    $n = $min / (float) $pack->quantity;
                    $label = \App\Support\Qty::num($n) . ' ' . Packaging::plural($pack->packaging->name ?? 'emballage', $n);
                } else {
                    $label = \App\Support\Qty::format($min, $u);
                }

                return ['variant' => $l['variant'], 'pack' => $pack, 'min' => $min, 'label' => $label];
            })->values();
    }

    /** « Cartier : 3 cartons + Delicia : 2 cartons » quand le produit a plusieurs variantes. */
    public function minDetail(): ?string
    {
        if ($this->variants->count() < 2) {
            return null;
        }
        $mins = $this->variantMinimums();

        return $mins->isEmpty() ? null
            : $mins->map(fn ($m) => ($m['variant']->brand ?: 'Sans marque') . ' : ' . $m['label'])->implode(' + ');
    }

    /** @param array{outer: ?ProductPackaging, inner: ?ProductPackaging} $levels */
    public function levelsSummary(array $levels): ?string
    {
        ['outer' => $outer, 'inner' => $inner] = $levels;
        $u = $this->unit->symbol ?? '';

        if ($outer && $inner) {
            $n = (float) $outer->quantity / (float) $inner->quantity;

            return '1 ' . Packaging::plural($outer->packaging->name ?? 'carton', 1) . ' = '
                . \App\Support\Qty::num($n) . ' ' . Packaging::plural($inner->packaging->name ?? 'unité', $n)
                . ' × ' . \App\Support\Qty::format($inner->quantity, $u)
                . ' (' . \App\Support\Qty::format($outer->quantity, $u) . ')';
        }
        $one = $outer ?? $inner;

        return $one ? '1 ' . Packaging::plural($one->packaging->name ?? 'emballage', 1) . ' = ' . \App\Support\Qty::format($one->quantity, $u) : null;
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function productCategory()
    {
        return $this->belongsTo(ProductCategory::class);
    }

    public function packaging()
    {
        return $this->belongsTo(Packaging::class);
    }

    public function stockItems()
    {
        return $this->hasMany(StockItem::class);
    }

    public function recipesItems()
    {
        return $this->hasMany(RecipeItem::class);
    }

    public function productPackagings()
    {
        return $this->hasMany(ProductPackaging::class);
    }
}

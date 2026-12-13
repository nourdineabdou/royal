<?php

namespace App\Http\Controllers;

use App\Models\Packaging;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPackaging;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Support\Barcode;
use App\Support\Qty;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    /** Valeur du choix « Autre… » dans les listes de types d'emballage. */
    public const OTHER = '_other';

    public function index(Request $request)
    {
        $this->perm('products.view');
        $query = Product::with('unit', 'productPackagings.packaging');

        if ($request->search) {
            $query->where('name', 'like', '%' . $request->search . '%');
        }

        $productsWithUnbarcodedPackaging = (clone $query)
            ->whereHas('productPackagings', function ($packagings) {
                $packagings->where(function ($barcode) {
                    $barcode->whereNull('barcode')->orWhereRaw("TRIM(barcode) = ''");
                });
            })
            ->count();

        $products = $query->paginate(12);
        $units = Unit::all();
        $packagings = Packaging::all();

        return view('parameters.products.index', compact(
            'products',
            'units',
            'packagings',
            'productsWithUnbarcodedPackaging'
        ));
    }

    public function create()
    {
        $this->perm('products.create');

        return view('parameters.products.create', $this->formData(null));
    }

    public function store(Request $request)
    {
        $this->perm('products.create');
        $this->save($request, null);

        return redirect()->route('purchases.products.index')->with('success', 'Produit créé avec succès!');
    }

    public function edit(Product $product)
    {
        $this->perm('products.edit');
        $product->load('unit', 'productPackagings.packaging');

        return view('parameters.products.edit', $this->formData($product));
    }

    public function update(Request $request, Product $product)
    {
        $this->perm('products.edit');
        $this->save($request, $product);

        return redirect()->route('purchases.products.edit', $product)->with('success', 'Modifications enregistrées.');
    }

    /** Où un produit peut déjà servir : tant qu'il y figure, on ne le supprime pas (historique). */
    private const USED_IN = [
        'stock_movements'        => 'mouvements de stock',
        'purchase_request_items' => 'demandes d\'achat',
        'purchase_order_items'   => 'bons de commande',
        'goods_receipt_items'    => 'réceptions',
        'supplier_return_items'  => 'retours fournisseur',
        'kitchen_request_items'  => 'demandes des cuisines',
        'recipe_items'           => 'recettes',
        'wastes'                 => 'pertes',
        'event_stock_usages'     => 'événements',
    ];

    public function destroy(Product $product)
    {
        $this->perm('products.delete');

        $used = [];
        foreach (self::USED_IN as $table => $label) {
            if (\Illuminate\Support\Facades\Schema::hasTable($table) && DB::table($table)->where('product_id', $product->id)->exists()) {
                $used[] = $label;
            }
        }
        $inStock = (float) $product->stockItems()->sum('quantity');
        if ($inStock != 0) {
            array_unshift($used, 'stock (' . Qty::format($inStock, $product->unit->symbol ?? '') . ')');
        }
        if ($used) {
            return redirect()->route('purchases.products.index')->with('error',
                '« ' . $product->name . ' » ne peut pas être supprimé : il est utilisé dans ' . implode(', ', $used) . '. Modifiez-le plutôt.');
        }

        DB::transaction(function () use ($product) {
            $product->load('variants');
            foreach ($product->variants as $variant) {
                if ($variant->image) {
                    Storage::disk('public')->delete($variant->image);
                }
            }
            $product->stockItems()->delete();          // lignes à 0
            $product->productPackagings()->delete();
            $product->variants()->delete();
            $product->delete();
        });

        return redirect()->route('purchases.products.index')->with('success', 'Produit « ' . $product->name . ' » supprimé.');
    }

    public function show(Product $product)
    {
        $this->perm('products.view');
        $product->load('unit', 'productPackagings.packaging');
        return view('parameters.products.show', compact('product'));
    }

    // ─── Formulaire ──────────────────────────────────────────────────────────

    /** Données du formulaire : listes, et chaque variante avec ses deux niveaux d'emballage. */
    private function formData(?Product $product): array
    {
        $product?->loadMissing('unit', 'variants', 'productPackagings.packaging');
        $base = strtolower($product->unit->symbol ?? '');

        // Contenance affichée dans l'unité saisie (400 g, 1,5 L…)
        $shown = function (?ProductPackaging $pp) use ($base) {
            if (!$pp) {
                return [null, null];
            }
            // Fiches anciennes sans unité saisie : 1000 mL s'affiche « 1 L », 25000 g « 25 kg »
            $big = ['g' => 'kg', 'ml' => 'l'][$base] ?? null;
            $whole = (float) $pp->quantity >= 1000 && fmod((float) $pp->quantity, 1000) == 0;
            $unit = strtolower($pp->quantity_unit ?: ($big && $whole ? $big : $base));
            if (!in_array($unit, Qty::inputUnits($base), true)) {
                $unit = $base;
            }
            $factor = (($base === 'g' && $unit === 'kg') || ($base === 'ml' && $unit === 'l')) ? 1000 : 1;

            return [round((float) $pp->quantity / $factor, 3), $unit];
        };
        // « Carton · Delicia » s'affiche comme le type « Carton »
        $typeOf = fn (?ProductPackaging $pp) => $pp ? ($pp->packaging->type_id ?? $pp->packaging_id) : null;

        $displayFactor = Qty::displayUnit($base)['factor'];
        $variants = $product ? $product->variantLevels()->map(function ($l) use ($shown, $typeOf, $displayFactor) {
            [$innerQty, $innerUnit] = $shown($l['inner']);
            [$outerQty, $outerUnit] = $shown($l['outer']);
            $outer = $l['outer'];
            $inner = $l['inner'];

            return [
                'id'             => $l['variant']?->id,
                'brand'          => $l['variant']?->brand,
                'image_url'      => $l['variant']?->image_url,
                'outer_pp'       => $outer?->id,
                'outer_type'     => $typeOf($outer),
                'outer_count'    => $outer && $inner ? round((float) $outer->quantity / (float) $inner->quantity, 3) : null,
                'outer_quantity' => $outer && !$inner ? $outerQty : null,
                'outer_unit'     => $outerUnit,
                'outer_barcode'  => $outer?->barcode,
                'inner_pp'       => $inner?->id,
                'inner_type'     => $typeOf($inner),
                'inner_quantity' => $innerQty,
                'inner_unit'     => $innerUnit,
                'inner_barcode'  => $inner?->barcode,
                // Seuil saisi en cartons (sinon en contenants, sinon en kg / L / pièces)
                'min_count'      => $this->minCount($l['variant']?->min_stock, $outer ?? $inner, $displayFactor),
            ];
        })->values()->all() : [];

        if (!$variants) {
            $variants = [['id' => null, 'brand' => null, 'image_url' => null]];
        }

        return [
            'product'    => $product,
            'units'      => Unit::all(),
            'categories' => ProductCategory::orderBy('name')->get(),
            'outerTypes' => Packaging::choices('outer', array_column($variants, 'outer_type')),
            'innerTypes' => Packaging::choices('inner', array_column($variants, 'inner_type')),
            'variants'   => $variants,
        ];
    }

    private function save(Request $request, ?Product $product): Product
    {
        $baseUnit = Unit::find($request->input('unit_id'));
        $units = Qty::inputUnits($baseUnit?->symbol);
        $typeRule = ['nullable', function ($attr, $value, $fail) {
            if ($value !== self::OTHER && !Packaging::whereKey($value)->exists()) {
                $fail('Type d\'emballage inconnu.');
            }
        }];

        $data = $request->validate([
            'name'                         => ['required', 'string', 'max:255', Rule::unique('products', 'name')->ignore($product?->id)],
            'product_category_id'          => 'required|exists:product_categories,id',
            'unit_id'                      => 'required|exists:units,id',
            'is_consumable'                => 'boolean',
            'sale_price'                   => 'nullable|numeric|min:0',

            'variants'                     => 'required|array|min:1',
            'variants.*.id'                => 'nullable|integer',
            'variants.*.brand'             => 'nullable|string|max:100',
            'variants.*.image'             => 'nullable|image|max:4096',
            'variants.*.inner_pp'          => 'nullable|integer',
            'variants.*.inner_type'        => $typeRule,
            'variants.*.inner_other'       => 'nullable|string|max:100',
            'variants.*.inner_quantity'    => 'nullable|numeric|min:0.001',
            'variants.*.inner_unit'        => ['nullable', Rule::in($units)],
            'variants.*.inner_barcode'     => 'nullable|string|max:64',
            'variants.*.outer_pp'          => 'nullable|integer',
            'variants.*.outer_type'        => $typeRule,
            'variants.*.outer_other'       => 'nullable|string|max:100',
            'variants.*.outer_count'       => 'nullable|numeric|min:1',
            'variants.*.outer_quantity'    => 'nullable|numeric|min:0.001',
            'variants.*.outer_unit'        => ['nullable', Rule::in($units)],
            'variants.*.outer_barcode'     => 'nullable|string|max:64',
            'variants.*.min_count'         => 'nullable|numeric|min:0|max:99999999',
        ], [
            'product_category_id.required' => 'Choisissez une catégorie.',
            'variants.*.image.image'       => 'La photo doit être une image.',
            'variants.*.image.max'         => 'La photo est trop lourde (4 Mo maximum).',
            'variants.*.outer_count.min'   => 'Le conditionnement extérieur doit contenir au moins 1 contenant.',
            'variants.*.min_count.numeric' => 'Le seuil d\'alerte doit être un nombre.',
            'variants.*.min_count.min'     => 'Le seuil d\'alerte ne peut pas être négatif.',
        ]);

        // ── Contrôles par variante, avec des messages « Variante 2 : … » ──
        $variants = array_values($data['variants']);
        $files = array_values($request->file('variants') ?? []);
        $many = count($variants) > 1;
        $errors = [];
        $brands = [];
        $codes = [];
        $base = $baseUnit->symbol;
        $rows = [];

        foreach ($variants as $i => $v) {
            $label = $many ? 'Variante ' . ($i + 1) . ' : ' : '';
            $key = "variants.$i";
            $brand = trim((string) ($v['brand'] ?? ''));
            $hasInner = !empty($v['inner_type']);
            $hasOuter = !empty($v['outer_type']);

            if ($many && $brand === '') {
                $errors["$key.brand"] = $label . 'indiquez la marque.';
            } elseif ($brand !== '' && isset($brands[mb_strtolower($brand)])) {
                $errors["$key.brand"] = $label . "la marque « {$brand} » est déjà utilisée par une autre variante.";
            }
            $brands[mb_strtolower($brand)] = true;

            foreach (['inner', 'outer'] as $lvl) {
                if (($v[$lvl . '_type'] ?? null) === self::OTHER && trim((string) ($v[$lvl . '_other'] ?? '')) === '') {
                    $errors["$key.{$lvl}_other"] = $label . ($lvl === 'outer' ? 'écrivez le nom du conditionnement extérieur.' : 'écrivez le nom du contenant unitaire.');
                }
            }
            if ($hasInner && (empty($v['inner_quantity']) || empty($v['inner_unit']))) {
                $errors["$key.inner_quantity"] = $label . 'indiquez la contenance du contenant unitaire (ex : 400 g).';
            }
            if ($hasOuter && $hasInner && empty($v['outer_count'])) {
                $errors["$key.outer_count"] = $label . 'indiquez combien de contenants il y a dans le conditionnement extérieur (ex : 12).';
            }
            if ($hasOuter && !$hasInner && (empty($v['outer_quantity']) || empty($v['outer_unit']))) {
                $errors["$key.outer_quantity"] = $label . 'indiquez la contenance du conditionnement extérieur (ex : 25 kg).';
            }
            if ($hasOuter && $hasInner && $v['outer_type'] !== self::OTHER && $v['outer_type'] === $v['inner_type']) {
                $errors["$key.outer_type"] = $label . 'le conditionnement extérieur et le contenant unitaire doivent être différents.';
            }
            foreach (['outer' => $hasOuter, 'inner' => $hasInner] as $lvl => $on) {
                $code = $on ? Barcode::normalize($v[$lvl . '_barcode'] ?? '') : '';
                if ($code !== '') {
                    $codes["$key.{$lvl}_barcode"] = $code;
                }
            }

            if (isset($errors["$key.inner_quantity"]) || isset($errors["$key.outer_count"]) || isset($errors["$key.outer_quantity"])) {
                continue;
            }
            $innerBase = $hasInner ? Qty::toBase($v['inner_quantity'], $v['inner_unit'], $base) : null;
            $outerBase = !$hasOuter ? null
                : ($hasInner ? round((float) $v['outer_count'] * $innerBase, 2) : Qty::toBase($v['outer_quantity'], $v['outer_unit'], $base));
            // Seuil saisi dans l'emballage de la variante : carton, sinon contenant, sinon kg / L / pièces
            $per = $outerBase ?? $innerBase ?? Qty::displayUnit($base)['factor'];
            $min = isset($v['min_count']) && $v['min_count'] !== '' ? round((float) $v['min_count'] * $per, 2) : null;
            $rows[$i] = [
                'brand' => $brand,
                'min'   => $min,
                'inner' => $hasInner ? ['type' => $v['inner_type'], 'other' => $v['inner_other'] ?? null, 'pp' => $v['inner_pp'] ?? null,
                    'quantity' => $innerBase, 'unit' => strtolower($v['inner_unit']), 'barcode' => $codes["$key.inner_barcode"] ?? null] : null,
                'outer' => $hasOuter ? ['type' => $v['outer_type'], 'other' => $v['outer_other'] ?? null, 'pp' => $v['outer_pp'] ?? null,
                    'quantity' => $outerBase,
                    'unit' => strtolower($hasInner ? $v['inner_unit'] : $v['outer_unit']), 'barcode' => $codes["$key.outer_barcode"] ?? null] : null,
            ];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $this->checkBarcodes($product, $codes);

        $fields = [
            'name'                => $data['name'],
            'brand'               => $many ? null : ($rows[0]['brand'] ?: null),
            'product_category_id' => $data['product_category_id'],
            'unit_id'             => $data['unit_id'],
            'is_bulk'             => $product?->is_bulk ?? false,
            'is_consumable'       => $request->boolean('is_consumable'),
            'sale_price'          => $request->boolean('is_consumable') ? ($data['sale_price'] ?? null) : null,
            // Stock commun au produit : son seuil est la somme des seuils de ses variantes
            'min_stock'           => $this->sumMinimums($rows),
        ];

        return DB::transaction(function () use ($product, $fields, $variants, $files, $rows) {
            $product ??= new Product();
            $product->fill($fields)->save();
            $this->syncVariants($product, $variants, $files, $rows);

            return $product;
        });
    }

    /**
     * Enregistre les variantes et leurs emballages.
     *
     * Un emballage est repéré ailleurs (achats, réceptions, transferts) par produit + type :
     * deux variantes ne peuvent donc pas partager le type « Carton ». La 1re qui le prend garde
     * « Carton » ; les suivantes reçoivent « Carton · Delicia » (relié au type « Carton »).
     * Un emballage déjà enregistré garde le sien, pour ne pas casser les commandes en cours.
     */
    private function syncVariants(Product $product, array $variants, array $files, array $rows): void
    {
        $product->load('variants', 'productPackagings.packaging');
        $oldPps = $product->productPackagings->keyBy('id');

        // Libère d'abord les codes de ce produit : un code peut passer d'un emballage à l'autre
        // sans heurter l'index unique.
        ProductPackaging::where('product_id', $product->id)->update(['barcode' => null]);

        // 1) Les variantes
        $saved = [];
        foreach ($variants as $i => $v) {
            $variant = $product->variants->firstWhere('id', (int) ($v['id'] ?? 0)) ?? new ProductVariant(['product_id' => $product->id]);
            $variant->fill(['brand' => $rows[$i]['brand'] ?: null, 'position' => $i, 'min_stock' => $rows[$i]['min']]);
            $file = $files[$i]['image'] ?? null;
            if ($file) {
                if ($variant->image) {
                    Storage::disk('public')->delete($variant->image);
                }
                $variant->image = $file->store('variants', 'public');
            }
            $variant->save();
            $saved[$i] = $variant;
        }

        // 2) Les emballages : d'abord ceux qui gardent leur emballage actuel, puis les nouveaux
        $used = [];   // packaging_id déjà pris dans ce produit
        $plan = [];   // [variant index, level, row, ?ProductPackaging existant, ?Packaging]
        foreach ($rows as $i => $r) {
            foreach (['outer', 'inner'] as $lvl) {
                if (!$r[$lvl]) {
                    continue;
                }
                $type = $this->resolveType($r[$lvl]['type'], $r[$lvl]['other'], $lvl);
                $old = $r[$lvl]['pp'] ? $oldPps->get((int) $r[$lvl]['pp']) : null;
                $keep = $old && ($old->packaging_id === $type->id || $old->packaging?->type_id === $type->id)
                    && !isset($used[$old->packaging_id]);
                if ($keep) {
                    $used[$old->packaging_id] = true;
                }
                $plan[] = [$i, $lvl, $r[$lvl], $old, $type, $keep];
            }
        }

        $keepIds = [];
        foreach ($plan as [$i, $lvl, $row, $old, $type, $keep]) {
            if ($keep) {
                $packaging = $old->packaging;
            } elseif (!isset($used[$type->id])) {
                $packaging = $type;
            } else {
                $suffix = $rows[$i]['brand'] ?: 'Variante ' . ($i + 1);
                $packaging = Packaging::firstOrCreate(['name' => $type->name . ' · ' . $suffix], ['type_id' => $type->id]);
                if (isset($used[$packaging->id])) {
                    throw ValidationException::withMessages(["variants.$i.brand" => 'Variante ' . ($i + 1) . ' : deux variantes ont la même marque et le même emballage.']);
                }
            }
            $used[$packaging->id] = true;

            $pp = $old ?? new ProductPackaging(['product_id' => $product->id]);
            // Une autre ligne de ce produit avec cet emballage (ancienne, non reprise) : on la réutilise
            if (!$old) {
                $pp = ProductPackaging::where('product_id', $product->id)->where('packaging_id', $packaging->id)
                    ->whereNotIn('id', $keepIds)->first() ?? $pp;
            }
            $pp->fill([
                'variant_id'    => $saved[$i]->id,
                'packaging_id'  => $packaging->id,
                'level'         => $lvl,
                'quantity'      => $row['quantity'],
                'quantity_unit' => $row['unit'],
                'barcode'       => $row['barcode'] ?: null,
            ])->save();
            $keepIds[] = $pp->id;
        }

        ProductPackaging::where('product_id', $product->id)->whereNotIn('id', $keepIds ?: [0])->delete();
        $gone = $product->variants->whereNotIn('id', collect($saved)->pluck('id'));
        foreach ($gone as $variant) {
            if ($variant->image) {
                Storage::disk('public')->delete($variant->image);
            }
            $variant->delete();
        }

        $product->update(['packaging_id' => ProductPackaging::whereIn('id', $keepIds ?: [0])->orderByRaw("level = 'outer' desc")->value('packaging_id')]);
    }

    /** Type choisi dans la liste, ou écrit à la main (créé s'il n'existe pas encore). */
    private function resolveType(string $type, ?string $other, string $level): Packaging
    {
        if ($type !== self::OTHER) {
            return Packaging::findOrFail($type);
        }
        $name = mb_strtoupper(mb_substr(trim($other), 0, 1)) . mb_substr(trim($other), 1);
        $packaging = Packaging::firstOrCreate(['name' => $name], ['level' => $level]);
        if (!$packaging->level && !$packaging->type_id) {
            $packaging->update(['level' => $level]);
        }

        return $packaging;
    }

    /** Seuil du produit : somme des seuils saisis dans ses variantes (null si aucun). */
    private function sumMinimums(array $rows): ?float
    {
        $mins = array_filter(array_column($rows, 'min'), fn ($m) => $m !== null);

        return $mins ? round(array_sum($mins), 2) : null;
    }

    /** Seuil (unité de base) exprimé en nombre d'emballages de la variante, ou en kg / L / pièces. */
    private function minCount($min, ?ProductPackaging $pack, int $displayFactor): ?float
    {
        if ($min === null) {
            return null;
        }
        $per = $pack && (float) $pack->quantity > 0 ? (float) $pack->quantity : $displayFactor;

        return round((float) $min / $per, 3);
    }

    /**
     * Un code-barres ne peut désigner qu'un seul article : refuse les doublons dans le formulaire
     * et les codes déjà utilisés par un autre produit.
     *
     * @param array<string, string> $codes champ du formulaire => code normalisé
     */
    private function checkBarcodes(?Product $product, array $codes): void
    {
        $errors = [];
        $seen = [];
        foreach ($codes as $field => $code) {
            $key = ltrim($code, '0');
            if (isset($seen[$key])) {
                $errors[$field] = "Le code {$code} est saisi deux fois.";
                continue;
            }
            $seen[$key] = true;

            $found = Barcode::resolve($code);
            if ($found && $found['product']->id !== $product?->id) {
                $where = $found['packaging'] ? ($found['packaging']->packaging->name ?? 'conditionnement') : 'unité de base';
                $errors[$field] = "Le code {$code} est déjà utilisé par « {$found['product']->name} » ({$where}).";
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}

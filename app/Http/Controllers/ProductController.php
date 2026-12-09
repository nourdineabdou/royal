<?php

namespace App\Http\Controllers;

use App\Models\Packaging;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPackaging;
use App\Models\Unit;
use App\Support\Barcode;
use App\Support\Qty;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

    public function destroy(Product $product)
    {
        $this->perm('products.delete');
        $product->delete();
        return redirect()->route('purchases.products.index')->with('success', 'Produit supprimé avec succès!');
    }

    public function show(Product $product)
    {
        $this->perm('products.view');
        $product->load('unit', 'productPackagings.packaging');
        return view('parameters.products.show', compact('product'));
    }

    // ─── Formulaire ──────────────────────────────────────────────────────────

    /** Données du formulaire : listes, et les deux niveaux d'emballage tels qu'affichés. */
    private function formData(?Product $product): array
    {
        $levels = $product ? $product->packagingLevels() : ['outer' => null, 'inner' => null];
        $outer = $levels['outer'];
        $inner = $levels['inner'];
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
        [$innerQty, $innerUnit] = $shown($inner);
        [$outerQty, $outerUnit] = $shown($outer);

        return [
            'product'         => $product,
            'units'           => Unit::all(),
            'categories'      => ProductCategory::orderBy('name')->get(),
            'outerTypes'      => Packaging::choices('outer', [$outer?->packaging_id]),
            'innerTypes'      => Packaging::choices('inner', [$inner?->packaging_id]),
            'pack'            => [
                'outer_type'     => $outer?->packaging_id,
                'outer_count'    => $outer && $inner ? round((float) $outer->quantity / (float) $inner->quantity, 3) : null,
                'outer_quantity' => $outer && !$inner ? $outerQty : null,
                'outer_unit'     => $outerUnit,
                'outer_barcode'  => $outer?->barcode,
                'inner_type'     => $inner?->packaging_id,
                'inner_quantity' => $innerQty,
                'inner_unit'     => $innerUnit,
                'inner_barcode'  => $inner?->barcode,
            ],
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
            'name'                => ['required', 'string', 'max:255', Rule::unique('products', 'name')->ignore($product?->id)],
            'brand'               => 'nullable|string|max:100',
            'product_category_id' => 'required|exists:product_categories,id',
            'unit_id'             => 'required|exists:units,id',
            'is_consumable'       => 'boolean',
            'sale_price'          => 'nullable|numeric|min:0',
            'min_stock_display'   => 'nullable|numeric|min:0|max:99999999',

            'inner_type'          => $typeRule,
            'inner_other'         => 'nullable|required_if:inner_type,' . self::OTHER . '|string|max:100',
            'inner_quantity'      => 'nullable|required_with:inner_type|numeric|min:0.001',
            'inner_unit'          => ['nullable', 'required_with:inner_type', Rule::in($units)],
            'inner_barcode'       => 'nullable|string|max:64',

            'outer_type'          => $typeRule,
            'outer_other'         => 'nullable|required_if:outer_type,' . self::OTHER . '|string|max:100',
            'outer_count'         => 'nullable|numeric|min:1',
            'outer_quantity'      => 'nullable|numeric|min:0.001',
            'outer_unit'          => ['nullable', Rule::in($units)],
            'outer_barcode'       => 'nullable|string|max:64',
        ], [
            'product_category_id.required' => 'Choisissez une catégorie.',
            'inner_other.required_if'      => 'Écrivez le nom du contenant unitaire.',
            'outer_other.required_if'      => 'Écrivez le nom du conditionnement extérieur.',
            'inner_quantity.required_with' => 'Indiquez la contenance du contenant unitaire (ex : 400 g).',
            'outer_count.min'              => 'Le conditionnement extérieur doit contenir au moins 1 contenant.',
        ]);

        $hasInner = !empty($data['inner_type']);
        $hasOuter = !empty($data['outer_type']);

        // Le carton contient N contenants (si contenant unitaire), sinon une quantité en kg / L / pièces.
        if ($hasOuter && $hasInner && empty($data['outer_count'])) {
            throw ValidationException::withMessages(['outer_count' => 'Indiquez combien de contenants il y a dans le conditionnement extérieur (ex : 12).']);
        }
        if ($hasOuter && !$hasInner && (empty($data['outer_quantity']) || empty($data['outer_unit']))) {
            throw ValidationException::withMessages(['outer_quantity' => 'Indiquez la contenance du conditionnement extérieur (ex : 25 kg).']);
        }
        if ($hasOuter && $hasInner && $data['outer_type'] !== self::OTHER && $data['outer_type'] === $data['inner_type']) {
            throw ValidationException::withMessages(['outer_type' => 'Le conditionnement extérieur et le contenant unitaire doivent être différents.']);
        }

        $codes = array_filter([
            'outer_barcode' => $hasOuter ? Barcode::normalize($data['outer_barcode'] ?? '') : '',
            'inner_barcode' => $hasInner ? Barcode::normalize($data['inner_barcode'] ?? '') : '',
        ]);
        $this->checkBarcodes($product, $codes);

        $base = $baseUnit->symbol;
        $innerBase = $hasInner ? Qty::toBase($data['inner_quantity'], $data['inner_unit'], $base) : null;
        $outerBase = $hasOuter
            ? ($hasInner ? round((float) $data['outer_count'] * $innerBase, 2) : Qty::toBase($data['outer_quantity'], $data['outer_unit'], $base))
            : null;

        $fields = [
            'name'                => $data['name'],
            'brand'               => trim((string) ($data['brand'] ?? '')) ?: null,
            'product_category_id' => $data['product_category_id'],
            'unit_id'             => $data['unit_id'],
            'is_bulk'             => $product?->is_bulk ?? false,
            'is_consumable'       => $request->boolean('is_consumable'),
            'sale_price'          => $request->boolean('is_consumable') ? ($data['sale_price'] ?? null) : null,
            'min_stock'           => $this->minStockFromDisplay($data['min_stock_display'] ?? null, (int) $data['unit_id']),
        ];

        return DB::transaction(function () use ($product, $fields, $data, $hasInner, $hasOuter, $innerBase, $outerBase, $codes) {
            $product ??= new Product();
            $product->fill($fields)->save();

            $rows = [];
            if ($hasOuter) {
                $rows['outer'] = [
                    'packaging' => $this->resolveType($data['outer_type'], $data['outer_other'] ?? null, 'outer'),
                    'quantity'  => $outerBase,
                    'unit'      => $hasInner ? strtolower($data['inner_unit']) : strtolower($data['outer_unit']),
                    'barcode'   => $codes['outer_barcode'] ?? null,
                ];
            }
            if ($hasInner) {
                $rows['inner'] = [
                    'packaging' => $this->resolveType($data['inner_type'], $data['inner_other'] ?? null, 'inner'),
                    'quantity'  => $innerBase,
                    'unit'      => strtolower($data['inner_unit']),
                    'barcode'   => $codes['inner_barcode'] ?? null,
                ];
            }
            if (isset($rows['outer'], $rows['inner']) && $rows['outer']['packaging']->id === $rows['inner']['packaging']->id) {
                throw ValidationException::withMessages(['outer_type' => 'Le conditionnement extérieur et le contenant unitaire doivent être différents.']);
            }

            $this->syncPackagings($product, $rows);
            $product->update(['packaging_id' => ($rows['outer'] ?? $rows['inner'] ?? null)['packaging']->id ?? null]);

            return $product;
        });
    }

    /** Type choisi dans la liste, ou écrit à la main (créé s'il n'existe pas encore). */
    private function resolveType(string $type, ?string $other, string $level): Packaging
    {
        if ($type !== self::OTHER) {
            return Packaging::findOrFail($type);
        }
        $name = mb_strtoupper(mb_substr(trim($other), 0, 1)) . mb_substr(trim($other), 1);
        $packaging = Packaging::firstOrCreate(['name' => $name], ['level' => $level]);
        if (!$packaging->level) {
            $packaging->update(['level' => $level]);
        }

        return $packaging;
    }

    /** Seuil saisi en kg / L (produits en g / mL) ou dans l'unité du produit → unité de base. */
    private function minStockFromDisplay($value, int $unitId): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        $factor = Qty::displayUnit(Unit::find($unitId)?->symbol)['factor'];

        return round((float) $value * $factor, 2);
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

    /**
     * Remplace les emballages du produit par le conditionnement extérieur et le contenant unitaire.
     * Chaque contenance est enregistrée dans l'unité de base du produit (g, mL, pcs) : le carton
     * de 12 bocaux de 400 g vaut 4 800 g. La remarque d'un emballage conservé est gardée.
     *
     * @param array<string, array{packaging: Packaging, quantity: float, unit: string, barcode: ?string}> $rows
     */
    private function syncPackagings(Product $product, array $rows): void
    {
        // Libère d'abord les codes de ce produit : un code peut passer d'un niveau à l'autre
        // sans heurter l'index unique.
        ProductPackaging::where('product_id', $product->id)->update(['barcode' => null]);

        $keepIds = [];
        foreach ($rows as $level => $row) {
            ProductPackaging::updateOrCreate(
                ['product_id' => $product->id, 'packaging_id' => $row['packaging']->id],
                [
                    'level'         => $level,
                    'quantity'      => $row['quantity'],
                    'quantity_unit' => $row['unit'],
                    'barcode'       => $row['barcode'] ?: null,
                ]
            );
            $keepIds[] = $row['packaging']->id;
        }
        ProductPackaging::where('product_id', $product->id)->whereNotIn('packaging_id', $keepIds)->delete();
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Packaging;
use App\Models\Product;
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
        $units = Unit::all();
        $packagings = Packaging::all();
        return view('parameters.products.create', compact('units', 'packagings'));
    }

    public function store(Request $request)
    {
        $this->perm('products.create');
        $baseUnit = Unit::find($request->input('unit_id'));
        $validated = $request->validate([
            'name'                  => 'required|string|max:255|unique:products',
            'unit_id'               => 'required|exists:units,id',
            'is_bulk'               => 'boolean',
            'is_consumable'         => 'boolean',
            'sale_price'            => 'nullable|numeric|min:0',
            'packaging_id'          => 'nullable|array',
            'packaging_id.*'        => 'nullable|exists:packagings,id',
            'packaging_quantity'    => 'nullable|array',
            'packaging_quantity.*'  => 'nullable|numeric|min:0.01',
            'packaging_unit'        => 'nullable|array',
            'packaging_unit.*'      => ['nullable', 'string', Rule::in(Qty::inputUnits($baseUnit?->symbol))],
            'min_stock_display'     => 'nullable|numeric|min:0|max:99999999',
            'packaging_barcode'     => 'nullable|array',
            'packaging_barcode.*'   => 'nullable|string|max:64',
            'packaging_note'        => 'nullable|array',
            'packaging_note.*'      => 'nullable|string|max:255',
        ]);

        $validated['is_bulk'] = $request->boolean('is_bulk');
        $validated['is_consumable'] = $request->boolean('is_consumable');
        if (!$validated['is_consumable']) {
            $validated['sale_price'] = null;
        }

        $packagingIds = $validated['packaging_id'] ?? [];
        $packagingQuantities = $validated['packaging_quantity'] ?? [];
        $packagingUnits = $validated['packaging_unit'] ?? [];
        $packagingBarcodes = $validated['packaging_barcode'] ?? [];
        $packagingNotes = $validated['packaging_note'] ?? [];
        unset($validated['packaging_id'], $validated['packaging_quantity'], $validated['packaging_unit'], $validated['packaging_barcode'], $validated['packaging_note']);
        $validated['packaging_id'] = $packagingIds[0] ?? null;
        $validated['min_stock'] = $this->minStockFromDisplay($validated['min_stock_display'] ?? null, (int) $validated['unit_id']);
        unset($validated['min_stock_display']);

        $this->checkBarcodes(null, $packagingIds, $packagingBarcodes);

        $product = DB::transaction(function () use ($validated, $packagingIds, $packagingQuantities, $packagingUnits, $packagingBarcodes, $packagingNotes, $baseUnit) {
            $product = Product::create($validated);
            $this->syncPackagings($product, $packagingIds, $packagingQuantities, $packagingUnits, $packagingBarcodes, $packagingNotes, $baseUnit->symbol);
            return $product;
        });

        return redirect()->route('purchases.products.index')->with('success', 'Produit créé avec succès!');
    }

    public function edit(Product $product)
    {
        $this->perm('products.edit');
        $units = Unit::all();
        $packagings = Packaging::all();
        $product->load('productPackagings.packaging');
        return view('parameters.products.edit', compact('product', 'units', 'packagings'));
    }

    public function update(Request $request, Product $product)
    {
        $this->perm('products.edit');
        $baseUnit = Unit::find($request->input('unit_id'));
        $validated = $request->validate([
            'name'                  => 'required|string|max:255|unique:products,name,' . $product->id,
            'unit_id'               => 'required|exists:units,id',
            'is_bulk'               => 'boolean',
            'is_consumable'         => 'boolean',
            'sale_price'            => 'nullable|numeric|min:0',
            'packaging_id'          => 'nullable|array',
            'packaging_id.*'        => 'nullable|exists:packagings,id',
            'packaging_quantity'    => 'nullable|array',
            'packaging_quantity.*'  => 'nullable|numeric|min:0.01',
            'packaging_unit'        => 'nullable|array',
            'packaging_unit.*'      => ['nullable', 'string', Rule::in(Qty::inputUnits($baseUnit?->symbol))],
            'min_stock_display'     => 'nullable|numeric|min:0|max:99999999',
            'packaging_barcode'     => 'nullable|array',
            'packaging_barcode.*'   => 'nullable|string|max:64',
            'packaging_note'        => 'nullable|array',
            'packaging_note.*'      => 'nullable|string|max:255',
        ]);

        $validated['is_bulk'] = $request->boolean('is_bulk');
        $validated['is_consumable'] = $request->boolean('is_consumable');
        if (!$validated['is_consumable']) {
            $validated['sale_price'] = null;
        }

        $packagingIds = $validated['packaging_id'] ?? [];
        $packagingQuantities = $validated['packaging_quantity'] ?? [];
        $packagingUnits = $validated['packaging_unit'] ?? [];
        $packagingBarcodes = $validated['packaging_barcode'] ?? [];
        $packagingNotes = $validated['packaging_note'] ?? [];
        unset($validated['packaging_id'], $validated['packaging_quantity'], $validated['packaging_unit'], $validated['packaging_barcode'], $validated['packaging_note']);
        $validated['packaging_id'] = $packagingIds[0] ?? null;
        $validated['min_stock'] = $this->minStockFromDisplay($validated['min_stock_display'] ?? null, (int) $validated['unit_id']);
        unset($validated['min_stock_display']);

        $this->checkBarcodes($product, $packagingIds, $packagingBarcodes);

        DB::transaction(function () use ($product, $validated, $packagingIds, $packagingQuantities, $packagingUnits, $packagingBarcodes, $packagingNotes, $baseUnit) {
            $product->update($validated);
            $this->syncPackagings($product, $packagingIds, $packagingQuantities, $packagingUnits, $packagingBarcodes, $packagingNotes, $baseUnit->symbol);
        });

        return redirect()->route('purchases.products.index')->with('success', 'Produit mis à jour avec succès!');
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

    /** Seuil saisi en kg / L (produits en g / mL) ou dans l'unité du produit → unité de base. */
    private function minStockFromDisplay($value, int $unitId): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        $factor = \App\Support\Qty::displayUnit(Unit::find($unitId)?->symbol)['factor'];

        return round((float) $value * $factor, 2);
    }

    /**
     * Un code-barres ne peut désigner qu'un seul article : refuse les doublons dans le formulaire
     * et les codes déjà utilisés par un autre produit.
     */
    private function checkBarcodes(?Product $product, array $packagingIds, array $packagingBarcodes): void
    {
        $codes = [];
        foreach ($packagingBarcodes as $i => $code) {
            $code = Barcode::normalize($code ?? '');
            if ($code !== '' && !empty($packagingIds[$i])) {
                $codes["packaging_barcode.$i"] = $code;
            }
        }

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
     * Replace a product's packaging conversions with the given rows.
     * Each packaging is independent — its quantity always converts to the product's base unit_id
     * (kg/g/L/mL), never to another packaging. See the Odoo/SAP "flat packaging" pattern.
     */
    private function syncPackagings(Product $product, array $packagingIds, array $quantities, array $units, array $barcodes, array $notes, string $baseSymbol): void
    {
        // Libère d'abord les codes de ce produit : un code peut passer d'un conditionnement à l'autre
        // sans heurter l'index unique.
        ProductPackaging::where('product_id', $product->id)->update(['barcode' => null]);

        $keepIds = [];
        foreach ($packagingIds as $i => $pkgId) {
            $qty = $quantities[$i] ?? null;
            if (!$pkgId || $qty === null || $qty === '') {
                continue;
            }
            $quantityUnit = strtolower((string) ($units[$i] ?? $baseSymbol));
            $pp = ProductPackaging::updateOrCreate(
                ['product_id' => $product->id, 'packaging_id' => $pkgId],
                [
                    'quantity' => Qty::toBase($qty, $quantityUnit, $baseSymbol),
                    'quantity_unit' => $quantityUnit,
                    'barcode' => Barcode::normalize($barcodes[$i] ?? '') ?: null,
                    'note' => trim((string) ($notes[$i] ?? '')) ?: null,
                ]
            );
            $keepIds[] = $pp->packaging_id;
        }
        ProductPackaging::where('product_id', $product->id)->whereNotIn('packaging_id', $keepIds)->delete();
    }
}

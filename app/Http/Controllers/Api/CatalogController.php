<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Packaging;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPackaging;
use App\Models\Unit;
use App\Services\ProductCatalogService;
use App\Support\Qty;
use App\Support\ScanCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Catalogue des achats sur l'application mobile : produits (avec variantes et emballages),
 * unités, types d'emballage, et codes-barres des emballages.
 * La fiche produit est enregistrée comme sur le site (ProductCatalogService).
 */
class CatalogController extends Controller
{
    public function __construct(private ProductCatalogService $catalog)
    {
    }

    // ─── Produits ─────────────────────────────────────────────────────────────

    /** Liste : recherche, filtre « emballages sans code-barres ». */
    public function products(Request $request)
    {
        $this->perm('products.view');

        $base = Product::query();
        if ($q = trim((string) $request->query('search'))) {
            $base->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('brand', 'like', "%{$q}%")
                ->orWhereHas('productPackagings', fn ($pp) => $pp->where('barcode', 'like', "%{$q}%")));
        }
        $missing = fn ($query) => $query->whereHas('productPackagings', fn ($pp) => $pp->where(
            fn ($b) => $b->whereNull('barcode')->orWhereRaw("TRIM(barcode) = ''")
        ));

        $counts = [
            'all'     => (clone $base)->count(),
            'missing' => $missing(clone $base)->count(),
        ];
        $query = $request->query('filter') === 'missing' ? $missing(clone $base) : clone $base;
        $page = $query->with(['unit', 'productCategory', 'variants', 'productPackagings.packaging'])
            ->orderBy('name')->paginate(25);

        return response()->json([
            'data'      => collect($page->items())->map(fn (Product $p) => $this->listEntry($p))->values(),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
            'counts'    => $counts,
        ]);
    }

    /** Listes du formulaire d'un nouveau produit. */
    public function productForm()
    {
        abort_unless(auth()->user()->canAny(['products.create', 'products.edit']), 403, 'Action non autorisée.');

        return response()->json($this->formLists($this->catalog->formData(null)));
    }

    public function product(Product $product)
    {
        $this->perm('products.view');

        return response()->json($this->detail($product));
    }

    public function storeProduct(Request $request)
    {
        $this->perm('products.create');
        $product = $this->catalog->save($request, null);

        return response()->json(['message' => 'Produit « ' . $product->name . ' » créé.'] + $this->detail($product->fresh()), 201);
    }

    public function updateProduct(Request $request, Product $product)
    {
        $this->perm('products.edit');
        $product = $this->catalog->save($request, $product);

        return response()->json(['message' => 'Modifications enregistrées.'] + $this->detail($product->fresh()));
    }

    public function destroyProduct(Product $product)
    {
        $this->perm('products.delete');
        if ($blocker = $this->catalog->deleteBlocker($product)) {
            return response()->json(['message' => $blocker], 422);
        }
        $this->catalog->delete($product);

        return response()->json(['message' => 'Produit « ' . $product->name . ' » supprimé.']);
    }

    /** Nouvelle catégorie depuis le formulaire produit. */
    public function storeCategory(Request $request)
    {
        $this->perm('categories.create');
        $data = $request->validate([
            'name' => 'required|string|max:255|unique:product_categories,name',
        ], [
            'name.required' => 'Indiquez le nom de la catégorie.',
            'name.unique'   => 'Cette catégorie existe déjà.',
        ]);
        $c = ProductCategory::create(['name' => trim($data['name'])]);

        return response()->json(['message' => 'Catégorie créée.', 'category' => ['id' => $c->id, 'name' => $c->name]], 201);
    }

    /** Retire le code-barres d'un emballage de produit. */
    public function removeCode(ProductPackaging $productPackaging)
    {
        $this->perm('products.edit');
        $productPackaging->update(['barcode' => null]);
        $product = $productPackaging->product()->first();

        return response()->json([
            'message' => 'Code retiré.',
            'product' => ScanCatalog::entry($product),
        ]);
    }

    // ─── Unités ───────────────────────────────────────────────────────────────

    public function units(Request $request)
    {
        $this->perm('units.view');
        $q = trim((string) $request->query('search'));
        $units = Unit::withCount('products')
            ->when($q, fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('symbol', 'like', "%{$q}%")))
            ->orderBy('name')->get();

        return response()->json(['data' => $units->map(fn (Unit $u) => [
            'id' => $u->id, 'name' => $u->name, 'symbol' => $u->symbol, 'products' => $u->products_count,
        ])->values()]);
    }

    public function storeUnit(Request $request)
    {
        $this->perm('units.create');
        $u = Unit::create($this->unitData($request, null));

        return response()->json(['message' => 'Unité « ' . $u->name . ' » créée.', 'id' => $u->id], 201);
    }

    public function updateUnit(Request $request, Unit $unit)
    {
        $this->perm('units.edit');
        $unit->update($this->unitData($request, $unit));

        return response()->json(['message' => 'Unité mise à jour.']);
    }

    public function destroyUnit(Unit $unit)
    {
        $this->perm('units.delete');
        if ($n = $unit->products()->count()) {
            return response()->json(['message' => "Cette unité est utilisée par {$n} produit(s) : elle ne peut pas être supprimée."], 422);
        }
        $unit->delete();

        return response()->json(['message' => 'Unité supprimée.']);
    }

    private function unitData(Request $request, ?Unit $unit): array
    {
        return $request->validate([
            'name'   => ['required', 'string', 'max:255', Rule::unique('units', 'name')->ignore($unit?->id)],
            'symbol' => ['required', 'string', 'max:10', Rule::unique('units', 'symbol')->ignore($unit?->id)],
        ], [
            'name.required'   => 'Indiquez le nom de l\'unité (ex : Kilogramme).',
            'name.unique'     => 'Une unité porte déjà ce nom.',
            'symbol.required' => 'Indiquez le symbole (ex : g).',
            'symbol.max'      => 'Le symbole fait 10 caractères au plus.',
            'symbol.unique'   => 'Ce symbole est déjà utilisé.',
        ]);
    }

    // ─── Types d'emballage ────────────────────────────────────────────────────

    public function packagings(Request $request)
    {
        $this->perm('packagings.view');
        $q = trim((string) $request->query('search'));
        $list = Packaging::with('type')->withCount('productPackagings')
            ->when($q, fn ($w) => $w->where('name', 'like', "%{$q}%"))
            ->orderBy('name')->get();

        return response()->json(['data' => $list->map(fn (Packaging $p) => [
            'id'          => $p->id,
            'name'        => $p->name,
            'level'       => $p->level,
            'type'        => $p->type?->name, // « Carton · Delicia » → Carton
            'description' => $p->description,
            'image_url'   => $p->image_url,
            'products'    => $p->product_packagings_count,
        ])->values()]);
    }

    public function storePackaging(Request $request)
    {
        $this->perm('packagings.create');
        $p = Packaging::create($this->packagingData($request, null));

        return response()->json(['message' => 'Emballage « ' . $p->name . ' » créé.', 'id' => $p->id], 201);
    }

    public function updatePackaging(Request $request, Packaging $packaging)
    {
        $this->perm('packagings.edit');
        $packaging->update($this->packagingData($request, $packaging));

        return response()->json(['message' => 'Emballage mis à jour.']);
    }

    public function destroyPackaging(Packaging $packaging)
    {
        $this->perm('packagings.delete');
        if ($n = $packaging->productPackagings()->count()) {
            return response()->json(['message' => "Cet emballage est utilisé par {$n} produit(s) : il ne peut pas être supprimé."], 422);
        }
        if (Packaging::where('type_id', $packaging->id)->exists()) {
            return response()->json(['message' => 'Des emballages de variantes dépendent de ce type : il ne peut pas être supprimé.'], 422);
        }
        if ($packaging->image) {
            Storage::disk('public')->delete($packaging->image);
        }
        $packaging->delete();

        return response()->json(['message' => 'Emballage supprimé.']);
    }

    private function packagingData(Request $request, ?Packaging $packaging): array
    {
        $data = $request->validate([
            'name'        => ['required', 'string', 'max:255', Rule::unique('packagings', 'name')->ignore($packaging?->id)],
            'description' => 'nullable|string|max:1000',
            // outer : proposé comme conditionnement extérieur (carton…) ; inner : comme contenant (bocal…)
            'level'       => 'nullable|in:outer,inner',
        ], [
            'name.required' => 'Indiquez le nom de l\'emballage (ex : Carton).',
            'name.unique'   => 'Un emballage porte déjà ce nom.',
            'level.in'      => 'Choix de niveau invalide.',
        ]);
        $data['name'] = trim($data['name']);

        return $data;
    }

    // ─── Mise en forme ────────────────────────────────────────────────────────

    private function listEntry(Product $p): array
    {
        $entry = ScanCatalog::entry($p);
        $entry['category'] = $p->productCategory?->name;
        $entry['image_url'] = $p->variants->firstWhere('image')?->image_url;
        $entry['missing'] = collect($entry['packagings'])->filter(fn ($x) => trim((string) $x['barcode']) === '')->count();
        $entry['packagings'] = collect($entry['packagings'])->map(fn ($x) => $x + ['qty_label' => Qty::format($x['qty'], $entry['unit'])])->values();

        return $entry;
    }

    /** Fiche complète : liste, champs du formulaire, et ce qui empêche la suppression. */
    private function detail(Product $product): array
    {
        $form = $this->catalog->formData($product);
        $u = auth()->user();

        return [
            'product' => $this->listEntry($product) + [
                'product_category_id' => $product->product_category_id,
                'unit_id'             => $product->unit_id,
                'is_consumable'       => (bool) $product->is_consumable,
                'sale_price'          => $product->sale_price !== null ? (float) $product->sale_price : null,
                'min_detail'          => $product->minDetail(),
                'variants_form'       => $form['variants'],
            ],
            'delete_blocker' => $u->can('products.delete') ? $this->catalog->deleteBlocker($product) : null,
            'actions' => [
                'edit'   => $u->can('products.edit'),
                'delete' => $u->can('products.delete'),
            ],
        ] + $this->formLists($form);
    }

    private function formLists(array $form): array
    {
        $types = fn ($list) => collect($list)->map(fn (Packaging $p) => ['id' => $p->id, 'name' => $p->name])->values();

        return [
            'units'       => collect($form['units'])->map(fn (Unit $u) => [
                'id' => $u->id, 'name' => $u->name, 'symbol' => $u->symbol, 'inputs' => Qty::inputUnits($u->symbol),
            ])->values(),
            'categories'  => collect($form['categories'])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
            'outer_types' => $types($form['outerTypes']),
            'inner_types' => $types($form['innerTypes']),
            'other'       => ProductCatalogService::OTHER,
            'can_create_category' => auth()->user()->can('categories.create'),
        ];
    }
}

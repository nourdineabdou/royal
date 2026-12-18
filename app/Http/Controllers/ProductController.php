<?php

namespace App\Http\Controllers;

use App\Models\Packaging;
use App\Models\Product;
use App\Models\Unit;
use App\Services\ProductCatalogService;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    /** Valeur du choix « Autre… » dans les listes de types d'emballage. */
    public const OTHER = ProductCatalogService::OTHER;

    public function __construct(private ProductCatalogService $catalog)
    {
    }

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

        return view('parameters.products.create', $this->catalog->formData(null));
    }

    public function store(Request $request)
    {
        $this->perm('products.create');
        $this->catalog->save($request, null);

        return redirect()->route('purchases.products.index')->with('success', 'Produit créé avec succès!');
    }

    public function edit(Product $product)
    {
        $this->perm('products.edit');
        $product->load('unit', 'productPackagings.packaging');

        return view('parameters.products.edit', $this->catalog->formData($product) + ['nextProduct' => $product->nextToReview()]);
    }

    public function update(Request $request, Product $product)
    {
        $this->perm('products.edit');
        $product = $this->catalog->save($request, $product);

        // « Enregistrer et modifier le suivant »
        if ($next = Product::find($request->integer('next_product'))) {
            return redirect()->route('purchases.products.edit', $next)->with('success', '« ' . $product->name . ' » enregistré. Produit suivant : ' . $next->name . '.');
        }

        return redirect()->route('purchases.products.edit', $product)->with('success', 'Modifications enregistrées.');
    }

    public function destroy(Product $product)
    {
        $this->perm('products.delete');

        if ($blocker = $this->catalog->deleteBlocker($product)) {
            return redirect()->route('purchases.products.index')->with('error', $blocker);
        }
        $this->catalog->delete($product);

        return redirect()->route('purchases.products.index')->with('success', 'Produit « ' . $product->name . ' » supprimé.');
    }

    public function show(Product $product)
    {
        $this->perm('products.view');
        $product->load('unit', 'productPackagings.packaging');
        return view('parameters.products.show', compact('product'));
    }
}

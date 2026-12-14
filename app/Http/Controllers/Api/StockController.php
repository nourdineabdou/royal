<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Services\StockAdjustmentService;
use App\Services\StockAlertService;
use App\Support\Qty;
use App\Support\ScanCatalog;
use Illuminate\Http\Request;

/**
 * Module Stock de l'application mobile : magasins, contenu, mouvements, catalogue de scan,
 * stock initial et inventaire. Les sorties par scan et la recherche d'un code réutilisent
 * StockScanController (mêmes règles que le site).
 */
class StockController extends Controller
{
    private function canSee(): void
    {
        abort_unless(auth()->user()?->canAny(['stock.view', 'stock.products.adjust']), 403, 'Accès au stock non autorisé.');
    }

    private function ensureAdmin(): void
    {
        abort_unless(auth()->user()?->hasRole(['admin', 'super-admin']), 403, 'Seul un administrateur peut faire le stock initial ou l\'inventaire.');
    }

    /** Magasins, avec le nombre de produits et d'alertes. */
    public function index()
    {
        $this->canSee();
        $ref = app(StockAlertService::class)->referenceStock();
        $counts = StockItem::where('quantity', '>', 0)->selectRaw('stock_id, COUNT(*) n')->groupBy('stock_id')->pluck('n', 'stock_id');

        return response()->json([
            'reference_id' => $ref?->id,
            'alerts'       => auth()->user()->can('purchases.stock-ruptures.view') ? app(StockAlertService::class)->count() : null,
            'stocks'       => Stock::orderBy('name')->get()->map(fn (Stock $s) => [
                'id'       => $s->id,
                'name'     => $s->name,
                'location' => $s->location,
                'module'   => $s->module ? (Stock::MODULES[$s->module] ?? $s->module) : null,
                'products' => (int) ($counts[$s->id] ?? 0),
                'reference'=> $ref?->id === $s->id,
            ])->values(),
        ]);
    }

    /** Contenu d'un magasin : quantités lisibles (« 3 × Sac de 25 kg + 4 kg en vrac »). */
    public function items(Request $request, Stock $stock)
    {
        $this->canSee();
        $isRef = app(StockAlertService::class)->referenceStock()?->id === $stock->id;
        $q = trim((string) $request->query('q', ''));

        $items = StockItem::with(['product.unit', 'product.variants', 'product.productPackagings.packaging'])
            ->where('stock_id', $stock->id)
            ->where('quantity', '!=', 0)
            ->get()
            ->filter(fn ($i) => $i->product && ($q === '' || mb_stripos($i->product->name, $q) !== false))
            ->map(function (StockItem $i) use ($isRef) {
                $p = $i->product;
                $u = $p->unit->symbol ?? '';
                $qty = (float) $i->quantity;
                $min = $isRef ? $p->effectiveMinStock() : null;

                return [
                    'product_id' => $p->id,
                    'name'       => $p->name,
                    'unit'       => $u,
                    'qty'        => $qty,
                    'qty_label'  => Qty::format($qty, $u),
                    'breakdown'  => collect($p->stockBreakdown($qty))->map(fn ($b) => $b['qty'] !== null ? Qty::num($b['qty']) . ' × ' . $b['label'] : $b['label'])->implode(' + '),
                    'min_label'  => $min !== null ? Qty::format($min, $u) : null,
                    'low'        => $min !== null && $qty <= $min,
                ];
            })
            ->sortBy([['low', 'desc'], ['name', 'asc']])
            ->values();

        return response()->json(['stock' => ['id' => $stock->id, 'name' => $stock->name], 'items' => $items]);
    }

    /** Quantités actuelles (unité de base) par produit : pour le stock initial et l'inventaire. */
    public function levels(Stock $stock)
    {
        $this->canSee();

        return response()->json(
            StockItem::where('stock_id', $stock->id)->pluck('quantity', 'product_id')->map(fn ($q) => (float) $q)
        );
    }

    /** Derniers mouvements d'un magasin (30 par page). */
    public function movements(Request $request, Stock $stock)
    {
        abort_unless(auth()->user()?->canAny(['stock.movements.view', 'stock.movements.all']), 403);

        $page = StockMovement::with(['product.unit', 'user'])
            ->where('stock_id', $stock->id)
            ->when(in_array($request->query('type'), ['in', 'out'], true), fn ($q) => $q->where('type', $request->query('type')))
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', (int) $request->query('product_id')))
            ->latest()->paginate(30);

        return response()->json([
            'data' => collect($page->items())->map(fn (StockMovement $m) => [
                'id'        => $m->id,
                'date'      => $m->created_at?->toIso8601String(),
                'type'      => $m->type,
                'product'   => $m->product->name ?? '—',
                'qty_label' => Qty::format($m->quantity, $m->product->unit->symbol ?? ''),
                'origin'    => self::originLabel($m),
                'user'      => $m->user->name ?? null,
                'notes'     => $m->notes,
            ]),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ]);
    }

    /** Catalogue pour le scan et la recherche (produits, emballages, codes-barres). */
    public function catalog()
    {
        abort_unless(auth()->user()?->canAny(['stock.view', 'stock.products.adjust', 'purchases.orders.receipt', 'purchases.requests.create', 'products.view', 'kitchen.requests.create', 'kitchen.requests.prepare']), 403);

        return response()->json(ScanCatalog::all());
    }

    /** Stock initial ou inventaire : quantités comptées (unité de base). */
    public function adjust(Request $request, StockAdjustmentService $service)
    {
        $this->ensureAdmin();
        $data = $request->validate([
            'stock_id'     => 'required|exists:stocks,id',
            'quantities'   => 'required|array|min:1',
            'quantities.*' => 'required|numeric|min:0|max:99999999',
            'notes'        => 'nullable|string|max:500',
        ], [
            'quantities.required' => 'Aucune quantité saisie.',
            'quantities.*.min'    => 'Une quantité ne peut pas être négative.',
        ]);

        $count = $service->apply((int) $data['stock_id'], $data['quantities'], $data['notes'] ?? '');

        return response()->json([
            'count'   => $count,
            'message' => $count ? "{$count} produit(s) enregistré(s)." : 'Aucune différence avec le stock actuel : rien n\'a été modifié.',
        ]);
    }

    private static function originLabel(StockMovement $m): string
    {
        return match (true) {
            $m->origin_type === 'initial'      => 'Stock initial',
            $m->origin_module === 'adjustment' => 'Inventaire',
            $m->origin_module === 'scan'       => 'Sortie (scan)',
            $m->origin_module === 'manual'     => 'Sortie manuelle',
            default                            => ucfirst((string) ($m->origin_module ?: 'Mouvement')),
        };
    }
}

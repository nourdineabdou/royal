<?php

namespace App\Http\Controllers;

use App\Models\KitchenRequest;
use App\Models\KitchenRequestItem;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Support\Qty;
use App\Support\ScanCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sorties de stock vers les cuisines (procédure Complex Royal, workflow B) :
 *   1. la cuisine fait une demande (produits + quantités) ;
 *   2. le magasinier prépare les quantités réelles (elles sont réservées) ;
 *   2b. le responsable des achats approuve : il voit le stock, ce qui sort et ce qui reste,
 *       et peut corriger les quantités (ou renvoyer la sortie au magasinier) ;
 *   3. le cuisinier valide « je prends » → le stock diminue et un bon de sortie BS est créé.
 *   Une demande de cuisine n'est pas une sortie tant que le cuisinier n'a pas validé.
 */
class KitchenRequestController extends Controller
{
    // ═══ Côté cuisine ═══════════════════════════════════════════════════════

    public function index()
    {
        $this->anyPerm(['kitchen.requests.create', 'kitchen.requests.validate']);
        $user = auth()->user();

        // À confirmer : marchandise remise par le magasinier, en attente du cuisinier qui la prend
        // Chaque cuisinier ne voit que les sorties qui lui sont remises (l'admin voit tout)
        $toConfirm = $user->can('kitchen.requests.validate')
            ? KitchenRequest::with(['items.product.unit', 'requester', 'preparer', 'receiver'])->where('status', 'prepared')
                ->when(!$user->hasRole(['admin', 'super-admin']), fn ($q) => $q->where(fn ($w) => $w->whereNull('receiver_id')->orWhere('receiver_id', $user->id)))
                ->oldest('prepared_at')->get()
            : collect();

        // Mes demandes, et les sorties que le magasinier a saisies pour moi
        $isAdmin = $user->hasRole(['admin', 'super-admin']);
        $mineQuery = fn () => KitchenRequest::with(['items.product.unit', 'validator', 'approver', 'preparer', 'receiver', 'items.siteAllocations.site'])
            ->when(!$isAdmin, fn ($q) => $q->where(fn ($w) => $w->where('requested_by', $user->id)->orWhere('receiver_id', $user->id)));

        // En cours : pas encore chez moi (à approuver, chez le magasinier), ou remises à un autre cuisinier
        $inProgress = $mineQuery()->whereIn('status', ['to_approve', 'pending', 'prepared'])
            ->whereNotIn('id', $toConfirm->pluck('id'))
            ->latest()->get();
        $history = $mineQuery()->whereIn('status', ['validated', 'cancelled'])
            ->latest('updated_at')->limit(20)->get();

        return view('kitchen.index', compact('toConfirm', 'inProgress', 'history'));
    }

    public function create()
    {
        $this->perm('kitchen.requests.create');

        $catalog = ScanCatalog::all();
        $kitchens = KitchenRequest::knownKitchens();
        $lastKitchen = KitchenRequest::where('requested_by', auth()->id())->latest()->value('kitchen');

        return view('kitchen.create', compact('catalog', 'kitchens', 'lastKitchen'));
    }

    public function store(Request $request)
    {
        $this->perm('kitchen.requests.create');

        $data = $request->validate([
            'kitchen'            => 'required|string|max:100',
            'needed_on'          => 'nullable|date',
            'notes'              => 'nullable|string|max:500',
            'items'              => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.quantity'   => 'required|numeric|gt:0|max:99999999', // unité de base
        ], [
            'kitchen.required' => 'Indiquez la cuisine.',
            'items.required'   => 'Ajoutez au moins un produit.',
        ]);

        [$kr, $msg] = $this->service()->create($data, auth()->user());

        return redirect()->route('kitchen.requests.show', $kr)->with('success', $msg);
    }

    public function show(KitchenRequest $kitchenRequest)
    {
        $this->anyPerm(['kitchen.requests.create', 'kitchen.requests.validate', 'kitchen.requests.prepare', 'kitchen.requests.approve']);
        $kitchenRequest->load(['items.product.unit', 'items.siteAllocations.site', 'requester', 'preparer', 'approver', 'validator', 'receiver', 'stock']);

        return view('kitchen.show', [
            'kr'    => $kitchenRequest,
            'sites' => $kitchenRequest->status === 'prepared' ? $kitchenRequest->receivingSites(auth()->user()) : collect(),
        ]);
    }

    /** Le cuisinier prend la marchandise : c'est ici que le stock diminue. */
    public function take(Request $request, KitchenRequest $kitchenRequest)
    {
        $this->perm('kitchen.requests.validate');

        $request->validate([
            'sites'     => 'nullable|array',
            'sites.*'   => 'array',
            'sites.*.*' => 'nullable|numeric|min:0|max:99999999', // unité de base
        ]);
        $msg = $this->service()->take($kitchenRequest, (array) $request->input('sites', []), auth()->user());

        return redirect()->route('kitchen.requests.show', $kitchenRequest)->with('success', $msg);
    }

    /** Le cuisinier ne prend pas : quantités incorrectes, produit abîmé… la demande revient au magasinier. */
    public function contest(Request $request, KitchenRequest $kitchenRequest)
    {
        $this->perm('kitchen.requests.validate');
        $data = $request->validate(['contest_note' => 'required|string|max:500'], ['contest_note.required' => 'Expliquez ce qui ne va pas.']);
        $msg = $this->service()->contest($kitchenRequest, $data['contest_note'], auth()->user());

        return redirect()->route('kitchen.requests.index')->with('success', $msg);
    }

    /** Annulation : par la cuisine (demande pas encore préparée) ou par le magasinier (pas encore validée). */
    public function cancel(KitchenRequest $kitchenRequest)
    {
        $msg = $this->service()->cancel($kitchenRequest, auth()->user());

        return redirect()->route(auth()->user()->can('kitchen.requests.prepare') ? 'stock.kitchen-requests.index' : 'kitchen.requests.index')
            ->with('success', $msg);
    }

    /** Le magasinier initie la sortie (feuille manuscrite, cuisinier au comptoir) : elle part directement « à confirmer ». */
    public function createFromStore()
    {
        $this->perm('kitchen.requests.prepare');

        $stocks = Stock::orderBy('name')->get(['id', 'name', 'module']);
        $available = [];
        foreach ($stocks as $s) {
            $reserved = KitchenRequest::reservedQuantities($s->id);
            foreach (StockItem::where('stock_id', $s->id)->pluck('quantity', 'product_id') as $pid => $q) {
                $available[$s->id][$pid] = max(0, (float) $q - ($reserved[$pid] ?? 0));
            }
        }

        // Magasin proposé : celui qui contient le plus de produits en stock
        $defaultStock = collect($available)->map(fn ($p) => count(array_filter($p, fn ($q) => $q > 0)))->sortDesc()->keys()->first()
            ?? $stocks->first()?->id;

        return view('stock.kitchen-requests.create', [
            'cooks'          => KitchenRequest::cooks(),
            'packagingNames' => \App\Models\Packaging::orderBy('name')->pluck('name'),
            'canLink'        => (bool) auth()->user()?->can('products.edit'),
            'catalog'      => ScanCatalog::all(),
            'kitchens'     => KitchenRequest::knownKitchens(),
            'stocks'       => $stocks,
            'available'    => $available,
            'defaultStock' => $defaultStock,
        ]);
    }

    public function storeFromStore(Request $request)
    {
        $this->perm('kitchen.requests.prepare');

        $data = $request->validate([
            'kitchen'            => 'nullable|string|max:100', // déduite du cuisinier si absente,
            'stock_id'           => 'required|exists:stocks,id',
            'needed_on'          => 'nullable|date',
            'notes'              => 'nullable|string|max:500',
            'receiver_id'        => ['required', self::cookRule()],
            'items'              => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.quantity'   => 'required|numeric|gt:0|max:99999999', // unité de base
        ], [
            'receiver_id.required' => 'Choisissez le cuisinier qui reçoit la marchandise.',
            'receiver_id.exists'   => 'Choisissez un cuisinier de la liste.',
            'items.required'   => 'Ajoutez au moins un produit.',
        ]);

        [, $msg] = $this->service()->createFromStore($data, auth()->user());

        return redirect()->route('stock.kitchen-requests.index')->with('success', $msg);
    }

    public function printBs(KitchenRequest $kitchenRequest)
    {
        $this->anyPerm(['kitchen.requests.create', 'kitchen.requests.validate', 'kitchen.requests.prepare', 'kitchen.requests.approve']);
        abort_unless(in_array($kitchenRequest->status, ['prepared', 'validated']), 404);
        $kitchenRequest->load(['items.product.unit', 'items.siteAllocations.site', 'requester', 'preparer', 'approver', 'validator', 'receiver', 'stock']);

        return view('kitchen.print-bs', ['kr' => $kitchenRequest]);
    }

    // ═══ Côté magasin ═══════════════════════════════════════════════════════

    public function queue()
    {
        $this->perm('kitchen.requests.prepare');

        $base = KitchenRequest::with(['items.product.unit', 'requester', 'preparer', 'approver', 'validator', 'receiver', 'stock']);
        $pending   = (clone $base)->where('status', 'pending')->oldest()->get();
        $toApprove = (clone $base)->where('status', 'to_approve')->oldest('updated_at')->get();
        $prepared  = (clone $base)->where('status', 'prepared')->oldest('prepared_at')->get();
        $validated = (clone $base)->where('status', 'validated')->latest('validated_at')->limit(20)->get();

        return view('stock.kitchen-requests.index', compact('pending', 'toApprove', 'prepared', 'validated'));
    }

    public function prepare(KitchenRequest $kitchenRequest)
    {
        $this->perm('kitchen.requests.prepare');
        abort_unless($kitchenRequest->status === 'pending', 404);
        $kitchenRequest->load(['items.product.unit', 'requester']);

        $stocks = Stock::orderBy('name')->get(['id', 'name', 'module']);
        $productIds = $kitchenRequest->items->pluck('product_id');

        // Disponible = stock − déjà remis aux autres cuisines et pas encore validé
        $available = [];
        foreach ($stocks as $s) {
            $reserved = KitchenRequest::reservedQuantities($s->id, $kitchenRequest->id);
            $qty = StockItem::where('stock_id', $s->id)->whereIn('product_id', $productIds)->pluck('quantity', 'product_id');
            foreach ($productIds as $pid) {
                $available[$s->id][$pid] = max(0, (float) ($qty[$pid] ?? 0) - ($reserved[$pid] ?? 0));
            }
        }

        // Magasin proposé : celui qui couvre le mieux la demande
        $defaultStock = collect($stocks)->sortByDesc(function ($s) use ($kitchenRequest, $available) {
            return $kitchenRequest->items->filter(fn ($i) => ($available[$s->id][$i->product_id] ?? 0) >= (float) $i->requested_quantity)->count();
        })->first()?->id;

        $cooks = KitchenRequest::cooks();

        return view('stock.kitchen-requests.prepare', [
            'cooks'           => $cooks,
            'defaultReceiver' => $kitchenRequest->receiver_id
                ?? ($cooks->contains('id', $kitchenRequest->requested_by) ? $kitchenRequest->requested_by : null),
            'kr'           => $kitchenRequest,
            'stocks'       => $stocks,
            'available'    => $available,
            'defaultStock' => $defaultStock,
        ]);
    }

    public function storePrepare(Request $request, KitchenRequest $kitchenRequest)
    {
        $this->perm('kitchen.requests.prepare');

        $data = $request->validate([
            'stock_id'    => 'required|exists:stocks,id',
            'delivered'   => 'required|array',
            'delivered.*' => 'nullable|numeric|min:0|max:99999999', // unité de base
            'receiver_id' => ['required', self::cookRule()],
        ], [
            'receiver_id.required' => 'Choisissez le cuisinier qui reçoit la marchandise.',
            'receiver_id.exists'   => 'Choisissez un cuisinier de la liste.',
        ]);

        $msg = $this->service()->prepare($kitchenRequest, $data, auth()->user());

        return redirect()->route('stock.kitchen-requests.index')->with('success', $msg);
    }
    // ═══ Consommation par site ══════════════════════════════════════════════

    /** Ce que chaque site a reçu (sorties validées, réparties par le cuisinier), sur une période. */
    public function siteConsumption(Request $request)
    {
        $this->anyPerm(['stock.movements.all', 'kitchen.requests.approve']);

        $filters = $request->validate([
            'from'    => 'nullable|date',
            'to'      => 'nullable|date',
            'site_id' => 'nullable|integer|exists:sites,id',
        ]);
        $from = \Carbon\Carbon::parse($filters['from'] ?? now()->startOfMonth())->startOfDay();
        $to   = \Carbon\Carbon::parse($filters['to'] ?? now())->endOfDay();
        $siteId = $filters['site_id'] ?? null;

        $rows = \App\Models\KitchenRequestItemSite::query()
            ->join('kitchen_request_items as i', 'i.id', '=', 'kitchen_request_item_sites.kitchen_request_item_id')
            ->join('kitchen_requests as r', 'r.id', '=', 'i.kitchen_request_id')
            ->join('sites as s', 's.id', '=', 'kitchen_request_item_sites.site_id')
            ->join('products as p', 'p.id', '=', 'i.product_id')
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->where('r.status', 'validated')
            ->whereBetween('r.validated_at', [$from, $to])
            ->when($siteId, fn ($q) => $q->where('kitchen_request_item_sites.site_id', $siteId))
            ->groupBy('s.id', 's.name', 'p.id', 'p.name', 'u.symbol')
            ->orderBy('s.name')->orderBy('p.name')
            ->selectRaw('s.id as site_id, s.name as site_name, p.id as product_id, p.name as product_name, u.symbol as unit,
                         SUM(kitchen_request_item_sites.quantity) as qty, COUNT(DISTINCT r.id) as exits')
            ->get()
            ->groupBy('site_name');

        // Sorties validées sur la période sans site (cuisinier rattaché à aucun site)
        $unassigned = KitchenRequestItem::query()
            ->join('kitchen_requests as r', 'r.id', '=', 'kitchen_request_items.kitchen_request_id')
            ->where('r.status', 'validated')->whereBetween('r.validated_at', [$from, $to])
            ->where('kitchen_request_items.delivered_quantity', '>', 0)
            ->whereDoesntHave('siteAllocations')
            ->distinct()->count('r.id');

        return view('stock.site-consumption', [
            'rows'       => $rows,
            'unassigned' => $siteId ? 0 : $unassigned,
            'sites'      => \App\Models\Site::active()->orderBy('name')->get(['id', 'name']),
            'from'       => $from, 'to' => $to, 'siteId' => $siteId,
        ]);
    }

    // ═══ Côté responsable des achats : approbation des sorties ══════════════

    /** Sorties importantes à approuver (+ réglage du seuil pour la Direction). */
    public function approvals()
    {
        $this->anyPerm(['kitchen.requests.approve', 'kitchen.requests.threshold']);

        $toApprove = KitchenRequest::with(['items.product.unit', 'requester', 'preparer', 'receiver', 'stock'])
            ->where('status', 'to_approve')->oldest('updated_at')->get();
        $approved = KitchenRequest::with(['items.product.unit', 'approver', 'receiver', 'stock'])
            ->where('status', '!=', 'to_approve')
            ->whereNotNull('approved_at')->latest('approved_at')->limit(20)->get();
        $thresholdSetting = \App\Models\Setting::with('updater')->where('key', KitchenRequest::THRESHOLD_SETTING)->first();

        return view('stock.kitchen-requests.approvals', compact('toApprove', 'approved', 'thresholdSetting'));
    }

    /**
     * Change le seuil d'approbation (% du stock). Effet immédiat sur les nouvelles demandes et sorties ;
     * celles déjà en attente d'approbation restent à approuver.
     */
    public function updateThreshold(Request $request)
    {
        $this->perm('kitchen.requests.threshold');
        $data = $request->validate([
            'threshold' => 'required|numeric|min:1|max:100',
        ], [
            'threshold.required' => 'Indiquez le pourcentage.',
            'threshold.min'      => 'Le seuil doit être d\'au moins 1 %.',
            'threshold.max'      => 'Le seuil ne peut pas dépasser 100 %.',
        ]);

        \App\Models\Setting::set(KitchenRequest::THRESHOLD_SETTING, round((float) $data['threshold'], 2));

        return redirect()->route('stock.kitchen-requests.approvals')
            ->with('success', 'Seuil d\'approbation fixé à ' . KitchenRequest::thresholdLabel() . ' du stock.');
    }

    /** Pour chaque produit : en stock, ce qui sort, ce qui reste — quantités modifiables. */
    public function approveForm(KitchenRequest $kitchenRequest)
    {
        $this->perm('kitchen.requests.approve');
        abort_unless($kitchenRequest->status === 'to_approve', 404);
        $kitchenRequest->load(['items.product.unit', 'requester', 'preparer', 'receiver', 'stock']);

        return view('stock.kitchen-requests.approve', [
            'kr'    => $kitchenRequest,
            'lines' => $this->stockLines($kitchenRequest),
        ]);
    }

    public function approve(Request $request, KitchenRequest $kitchenRequest)
    {
        $this->perm('kitchen.requests.approve');

        $data = $request->validate([
            'qty'   => 'required|array',
            'qty.*' => 'nullable|numeric|min:0|max:99999999', // unité de base
        ]);
        $msg = $this->service()->approve($kitchenRequest, $data['qty'], auth()->user());

        return redirect()->route('stock.kitchen-requests.approvals')->with('success', $msg);
    }

    /**
     * Le responsable des achats refuse : une demande de la cuisine est annulée avec le motif ;
     * une sortie préparée revient au magasinier avec le motif.
     */
    public function reject(Request $request, KitchenRequest $kitchenRequest)
    {
        $this->perm('kitchen.requests.approve');
        $data = $request->validate(['contest_note' => 'required|string|max:500'], ['contest_note.required' => 'Indiquez le motif.']);
        $msg = $this->service()->reject($kitchenRequest, $data['contest_note']);

        return redirect()->route('stock.kitchen-requests.approvals')->with('success', $msg);
    }

    /**
     * En stock, déjà réservé par d'autres sorties, pour chaque ligne.
     * Sortie préparée : dans le magasin choisi. Demande pas encore préparée : tous magasins confondus.
     */
    private function stockLines(KitchenRequest $kr): array
    {
        $stockId = $kr->isPrepared() ? (int) $kr->stock_id : null;
        $reserved = KitchenRequest::reservedQuantities($stockId, $kr->id);
        $inStock = KitchenRequest::stockQuantities($stockId, $kr->items->pluck('product_id'));

        $lines = [];
        foreach ($kr->items as $item) {
            $lines[$item->id] = [
                'in_stock' => (float) ($inStock[$item->product_id] ?? 0),
                'reserved' => (float) ($reserved[$item->product_id] ?? 0),
            ];
        }

        return $lines;
    }

    private function service(): \App\Services\KitchenRequestService
    {
        return app(\App\Services\KitchenRequestService::class);
    }

    /** Le réceptionnaire doit être un utilisateur ayant le rôle cuisinier. */
    public static function cookRule()
    {
        return \Illuminate\Validation\Rule::exists('model_has_roles', 'model_id')
            ->where('model_type', \App\Models\User::class)
            ->where('role_id', \Spatie\Permission\Models\Role::where('name', 'cuisinier')->value('id'));
    }

    private function anyPerm(array $perms): void
    {
        abort_unless(auth()->user()?->canAny($perms), 403, 'Action non autorisée.');
    }
}

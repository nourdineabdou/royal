<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\KitchenRequestController;
use App\Models\KitchenRequest;
use App\Models\KitchenRequestItem;
use App\Models\Stock;
use App\Services\KitchenRequestService;
use App\Support\Qty;
use Illuminate\Http\Request;

/**
 * Sortie cuisine dans l'application mobile. Mêmes règles que le site (KitchenRequestService) :
 * le cuisinier demande puis confirme « je prends », le magasinier prépare (ou initie la sortie),
 * le responsable des achats approuve les sorties importantes.
 */
class KitchenController extends Controller
{
    private const ANY = ['kitchen.requests.create', 'kitchen.requests.validate', 'kitchen.requests.prepare', 'kitchen.requests.approve'];

    public function __construct(private KitchenRequestService $service) {}

    private function anyPerm(array $perms): void
    {
        abort_unless(auth()->user()?->canAny($perms), 403, 'Action non autorisée.');
    }

    /** Listes selon le rôle : à confirmer, mes demandes, file du magasin, à approuver. */
    public function overview()
    {
        $this->anyPerm(self::ANY);
        $user = auth()->user();
        $isAdmin = $user->hasRole(['admin', 'super-admin']);
        $with = ['items.product.unit', 'requester', 'preparer', 'receiver', 'stock'];
        $out = ['threshold' => KitchenRequest::thresholdLabel()];

        // Cuisinier : sorties remises à confirmer, et ses demandes
        if ($user->can('kitchen.requests.validate')) {
            $out['to_confirm'] = KitchenRequest::with($with)->where('status', 'prepared')
                ->when(!$isAdmin, fn ($q) => $q->where(fn ($w) => $w->whereNull('receiver_id')->orWhere('receiver_id', $user->id)))
                ->oldest('prepared_at')->get()->map(fn ($kr) => $this->summary($kr))->values();
        }
        if ($user->canAny(['kitchen.requests.create', 'kitchen.requests.validate'])) {
            $mine = fn () => KitchenRequest::with($with)
                ->when(!$isAdmin, fn ($q) => $q->where(fn ($w) => $w->where('requested_by', $user->id)->orWhere('receiver_id', $user->id)));
            $confirmIds = collect($out['to_confirm'] ?? [])->pluck('id');
            $out['mine'] = $mine()->whereIn('status', ['to_approve', 'pending', 'prepared'])->whereNotIn('id', $confirmIds)
                ->latest()->get()->map(fn ($kr) => $this->summary($kr))->values();
            $out['history'] = $mine()->whereIn('status', ['validated', 'cancelled'])->latest('updated_at')->limit(20)
                ->get()->map(fn ($kr) => $this->summary($kr))->values();
        }

        // Magasinier : à préparer, en attente, remises, dernières validées
        if ($user->can('kitchen.requests.prepare')) {
            $base = fn () => KitchenRequest::with($with);
            $out['store'] = [
                'pending'   => $base()->where('status', 'pending')->oldest()->get()->map(fn ($kr) => $this->summary($kr))->values(),
                'prepared'  => $base()->whereIn('status', ['prepared', 'to_approve'])->oldest('updated_at')->get()->map(fn ($kr) => $this->summary($kr))->values(),
                'validated' => $base()->where('status', 'validated')->latest('validated_at')->limit(20)->get()->map(fn ($kr) => $this->summary($kr))->values(),
            ];
        }

        // Responsable des achats : sorties importantes à approuver
        if ($user->can('kitchen.requests.approve')) {
            $out['to_approve'] = KitchenRequest::with($with)->where('status', 'to_approve')->oldest('updated_at')->get()
                ->map(fn ($kr) => $this->summary($kr))->values();
        }

        return response()->json($out);
    }

    /** Détail d'une demande + ce que l'utilisateur peut faire, avec les données utiles à chaque action. */
    public function show(KitchenRequest $kitchenRequest)
    {
        $this->anyPerm(self::ANY);
        $user = auth()->user();
        $kr = $kitchenRequest->load(['items.product.unit', 'items.siteAllocations.site', 'requester', 'preparer', 'approver', 'validator', 'receiver', 'stock']);

        $canTake = $kr->canBeTakenBy($user);
        $isStore = $user->can('kitchen.requests.prepare');
        $actions = [
            'take'    => $canTake,
            'contest' => $canTake,
            'prepare' => $isStore && $kr->status === 'pending',
            'approve' => $user->can('kitchen.requests.approve') && $kr->status === 'to_approve',
            'cancel'  => ($isStore && in_array($kr->status, ['pending', 'to_approve', 'prepared'], true))
                || (($kr->requested_by === $user->id || $user->hasRole(['admin', 'super-admin'])) && $kr->status === 'pending'),
        ];

        $data = $this->summary($kr) + [
            'notes'       => $kr->notes,
            'approver'    => $kr->approver?->name,
            'validator'   => $kr->validator?->name,
            'validated_at'=> $kr->validated_at?->toIso8601String(),
            'items'       => $kr->items->map(fn (KitchenRequestItem $i) => $this->item($i))->values(),
            'actions'     => $actions,
        ];

        // Confirmation : sites entre lesquels répartir (si le cuisinier en a plusieurs)
        if ($canTake) {
            $data['sites'] = $kr->receivingSites($user)->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values();
        }
        // Préparation : magasins avec le disponible, cuisiniers, choix proposés
        if ($actions['prepare']) {
            $stocks = Stock::orderBy('name')->get(['id', 'name']);
            $available = $this->service->available($stocks, $kr->items->pluck('product_id'), $kr->id);
            $default = $stocks->sortByDesc(fn ($s) => $kr->items->filter(fn ($i) => ($available[$s->id][$i->product_id] ?? 0) >= (float) $i->requested_quantity)->count())->first()?->id;
            $cooks = KitchenRequest::cooks();
            $data['prepare'] = [
                'stocks'           => $stocks->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values(),
                'available'        => $available,
                'default_stock'    => $default,
                'cooks'            => $cooks->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
                'default_receiver' => $kr->receiver_id ?? ($cooks->contains('id', $kr->requested_by) ? $kr->requested_by : null),
            ];
        }
        // Approbation : en stock, déjà réservé ailleurs (magasin choisi, ou tous magasins avant préparation)
        if ($actions['approve']) {
            $stockId = $kr->isPrepared() ? (int) $kr->stock_id : null;
            $reserved = KitchenRequest::reservedQuantities($stockId, $kr->id);
            $inStock = KitchenRequest::stockQuantities($stockId, $kr->items->pluck('product_id'));
            $data['approve'] = [
                'column' => $kr->isPrepared() ? 'delivered' : 'requested',
                'lines'  => $kr->items->mapWithKeys(fn ($i) => [$i->id => [
                    'in_stock' => (float) ($inStock[$i->product_id] ?? 0),
                    'reserved' => (float) ($reserved[$i->product_id] ?? 0),
                ]]),
            ];
        }

        return response()->json($data);
    }

    /** Données pour créer une demande (cuisine) ou une sortie (magasin). */
    public function formData()
    {
        $this->anyPerm(['kitchen.requests.create', 'kitchen.requests.prepare']);
        $user = auth()->user();
        $out = [
            'kitchens'     => KitchenRequest::knownKitchens(),
            'last_kitchen' => KitchenRequest::defaultKitchenFor($user),
        ];
        if ($user->can('kitchen.requests.prepare')) {
            $stocks = Stock::orderBy('name')->get(['id', 'name']);
            $available = $this->service->available($stocks);
            $out['stocks'] = $stocks->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values();
            $out['available'] = $available;
            $out['default_stock'] = collect($available)->map(fn ($p) => count(array_filter($p, fn ($q) => $q > 0)))->sortDesc()->keys()->first() ?? $stocks->first()?->id;
            $out['cooks'] = KitchenRequest::cooks()->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values();
        }

        return response()->json($out);
    }

    /** Demande de la cuisine. */
    public function store(Request $request)
    {
        $this->anyPerm(['kitchen.requests.create']);
        $data = $request->validate([
            'kitchen'            => 'required|string|max:100',
            'needed_on'          => 'nullable|date',
            'notes'              => 'nullable|string|max:500',
            'items'              => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.quantity'   => 'required|numeric|gt:0|max:99999999',
        ], [
            'kitchen.required' => 'Indiquez la cuisine.',
            'items.required'   => 'Ajoutez au moins un produit.',
        ]);
        [$kr, $msg] = $this->service->create($data, auth()->user());

        return response()->json(['id' => $kr->id, 'message' => $msg]);
    }

    /** Sortie initiée par le magasinier (cuisinier au comptoir). */
    public function storeFromStore(Request $request)
    {
        $this->anyPerm(['kitchen.requests.prepare']);
        $data = $request->validate([
            'kitchen'            => 'nullable|string|max:100',
            'stock_id'           => 'required|exists:stocks,id',
            'needed_on'          => 'nullable|date',
            'notes'              => 'nullable|string|max:500',
            'receiver_id'        => ['required', KitchenRequestController::cookRule()],
            'items'              => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.quantity'   => 'required|numeric|gt:0|max:99999999',
        ], [
            'receiver_id.required' => 'Choisissez le cuisinier qui reçoit la marchandise.',
            'receiver_id.exists'   => 'Choisissez un cuisinier de la liste.',
            'items.required'       => 'Ajoutez au moins un produit.',
        ]);
        [$kr, $msg] = $this->service->createFromStore($data, auth()->user());

        return response()->json(['id' => $kr->id, 'message' => $msg]);
    }

    public function take(Request $request, KitchenRequest $kitchenRequest)
    {
        $this->anyPerm(['kitchen.requests.validate']);
        $request->validate([
            'sites'     => 'nullable|array',
            'sites.*'   => 'array',
            'sites.*.*' => 'nullable|numeric|min:0|max:99999999',
        ]);

        return response()->json(['message' => $this->service->take($kitchenRequest, (array) $request->input('sites', []), auth()->user())]);
    }

    public function contest(Request $request, KitchenRequest $kitchenRequest)
    {
        $this->anyPerm(['kitchen.requests.validate']);
        $data = $request->validate(['note' => 'required|string|max:500'], ['note.required' => 'Expliquez ce qui ne va pas.']);

        return response()->json(['message' => $this->service->contest($kitchenRequest, $data['note'], auth()->user())]);
    }

    public function cancel(KitchenRequest $kitchenRequest)
    {
        return response()->json(['message' => $this->service->cancel($kitchenRequest, auth()->user())]);
    }

    public function prepare(Request $request, KitchenRequest $kitchenRequest)
    {
        $this->anyPerm(['kitchen.requests.prepare']);
        $data = $request->validate([
            'stock_id'    => 'required|exists:stocks,id',
            'delivered'   => 'required|array',
            'delivered.*' => 'nullable|numeric|min:0|max:99999999',
            'receiver_id' => ['required', KitchenRequestController::cookRule()],
        ], [
            'receiver_id.required' => 'Choisissez le cuisinier qui reçoit la marchandise.',
            'receiver_id.exists'   => 'Choisissez un cuisinier de la liste.',
        ]);

        return response()->json(['message' => $this->service->prepare($kitchenRequest, $data, auth()->user())]);
    }

    public function approve(Request $request, KitchenRequest $kitchenRequest)
    {
        $this->anyPerm(['kitchen.requests.approve']);
        $data = $request->validate([
            'qty'   => 'required|array',
            'qty.*' => 'nullable|numeric|min:0|max:99999999',
        ]);

        return response()->json(['message' => $this->service->approve($kitchenRequest, $data['qty'], auth()->user())]);
    }

    public function reject(Request $request, KitchenRequest $kitchenRequest)
    {
        $this->anyPerm(['kitchen.requests.approve']);
        $data = $request->validate(['note' => 'required|string|max:500'], ['note.required' => 'Indiquez le motif.']);

        return response()->json(['message' => $this->service->reject($kitchenRequest, $data['note'])]);
    }

    // ─── Format ──────────────────────────────────────────────────────────────

    private function summary(KitchenRequest $kr): array
    {
        return [
            'id'           => $kr->id,
            'reference'    => $kr->reference,
            'status'       => $kr->status,
            'status_label' => $kr->status_label,
            'prepared'     => $kr->isPrepared(),
            'approved'     => $kr->approved_at !== null, // par le responsable des achats
            'kitchen'      => $kr->kitchen,
            'needed_on'    => $kr->needed_on?->toDateString(),
            'created_at'   => $kr->created_at?->toIso8601String(),
            'requester'    => $kr->requester?->name,
            'preparer'     => $kr->preparer?->name,
            'receiver'     => $kr->receiver?->name,
            'stock'        => $kr->stock?->name,
            'summary'      => $kr->summary(),
            'lines'        => $kr->items->count(),
            'contest_note' => $kr->contest_note,
            'bs_number'    => $kr->bs_number,
        ];
    }

    private function item(KitchenRequestItem $i): array
    {
        $u = $i->product->unit->symbol ?? '';

        return [
            'id'              => $i->id,
            'product_id'      => $i->product_id,
            'name'            => $i->product->name ?? '—',
            'unit'            => $u,
            'requested'       => (float) $i->requested_quantity,
            'requested_label' => Qty::format($i->requested_quantity, $u),
            'delivered'       => $i->delivered_quantity !== null ? (float) $i->delivered_quantity : null,
            'delivered_label' => $i->delivered_quantity !== null ? Qty::format($i->delivered_quantity, $u) : null,
            'sites'           => $i->siteAllocations->map(fn ($a) => ['site' => $a->site->name ?? '—', 'label' => Qty::format($a->quantity, $u)])->values(),
        ];
    }
}

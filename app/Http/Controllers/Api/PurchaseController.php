<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Stock;
use App\Models\Supplier;
use App\Services\GoodsReceiptService;
use App\Services\StockAlertService;
use App\Support\Qty;
use Illuminate\Http\Request;

/**
 * Module Achats de l'application mobile : livraisons (réception par scan), bons de commande,
 * demandes d'achat (création, approbation, validation, refus) et ruptures.
 * Les règles sont celles du site : mêmes méthodes de modèle, même enregistrement des réceptions
 * (ReceptionController@store).
 */
class PurchaseController extends Controller
{
    // ─── Accueil ──────────────────────────────────────────────────────────────

    /** Ce qui attend une action, selon les droits de l'utilisateur. */
    public function overview()
    {
        $u = auth()->user();
        abort_unless($u->canAny(['purchases.dashboard', 'purchases.requests.view', 'purchases.orders.view', 'purchases.orders.receipt', 'products.view', 'units.view', 'packagings.view']), 403, 'Accès aux achats non autorisé.');

        $can = fn ($p) => $u->can($p);

        return response()->json([
            'to_receive'  => $can('purchases.orders.receipt') ? PurchaseOrder::whereIn('status', ['ordered', 'partial'])->count() : null,
            'to_confirm'  => $can('purchases.orders.view') ? PurchaseOrder::where('status', 'pending')->count() : null,
            'to_approve'  => $can('purchases.requests.approve') ? PurchaseRequest::where('status', 'pending')->count() : null,
            'to_validate' => $can('purchases.requests.validate') ? PurchaseRequest::where('status', 'to_validate')->count() : null,
            'to_order'    => $can('purchases.requests.view') ? PurchaseRequest::whereIn('status', ['approved', 'partially_ordered'])->count() : null,
            'ruptures'    => $can('purchases.stock-ruptures.view') ? app(StockAlertService::class)->count() : null,
            // Catalogue : produits, et ceux dont un emballage n'a pas encore de code-barres
            'products'      => $can('products.view') ? \App\Models\Product::where('is_active', true)->count() : null,
            'reviewed'      => $can('products.view') ? \App\Models\Product::where('is_active', true)->whereNotNull('validated_at')->count() : null,
            'missing_codes' => $can('products.view') ? \App\Models\Product::where('is_active', true)->whereHas('productPackagings', fn ($pp) => $pp->where(fn ($b) => $b->whereNull('barcode')->orWhereRaw("TRIM(barcode) = ''")))->count() : null,
        ]);
    }

    // ─── Livraisons (réceptions) ──────────────────────────────────────────────

    public function deliveries()
    {
        $this->perm('purchases.orders.receipt');

        $toReceive = PurchaseOrder::with(['supplier', 'purchaseRequest'])->withCount('items')
            ->whereIn('status', ['ordered', 'partial'])->latest()->get();
        $toConfirm = PurchaseOrder::with('supplier')->withCount('items')->where('status', 'pending')->latest()->get();
        $receipts = GoodsReceipt::with(['purchaseOrder.supplier', 'stock', 'receivedBy'])->withCount('items')
            ->latest('received_at')->latest('id')->limit(30)->get();

        return response()->json([
            'to_receive' => $toReceive->map(fn ($o) => $this->orderSummary($o))->values(),
            'to_confirm' => $toConfirm->map(fn ($o) => $this->orderSummary($o))->values(),
            'receipts'   => $receipts->map(fn (GoodsReceipt $r) => [
                'id'          => $r->id,
                'reference'   => $r->reference,
                'order_id'    => $r->purchase_order_id,
                'order'       => $r->purchaseOrder?->reference,
                'direct'      => (bool) $r->purchaseOrder?->is_direct,
                'supplier'    => $r->purchaseOrder?->supplier?->name,
                'stock'       => $r->stock?->name,
                'items_count' => $r->items_count,
                'by'          => $r->receivedBy?->name,
                'date'        => optional($r->received_at)->toIso8601String(),
                'bl'          => $r->supplier_delivery_note,
            ])->values(),
        ]);
    }

    /** Formulaire de réception : depuis un BC (?order=) ou réception directe. */
    public function receptionForm(Request $request, GoodsReceiptService $receipts)
    {
        $this->perm('purchases.orders.receipt');

        $order = null;
        if ($request->filled('order')) {
            $o = PurchaseOrder::with(['supplier', 'items.product.unit', 'items.packaging'])->findOrFail($request->integer('order'));
            abort_unless(in_array($o->status, ['ordered', 'partial']), 422, $o->status === 'pending'
                ? 'Confirmez d\'abord la commande avant de la réceptionner.'
                : 'Cette commande ne peut plus être réceptionnée.');

            $names = $o->items->mapWithKeys(fn ($i) => [$i->product_id => [$i->product->name ?? '?', $i->product->unit->symbol ?? '']]);
            $order = [
                'id'          => $o->id,
                'reference'   => $o->reference,
                'supplier_id' => $o->supplier_id,
                'supplier'    => $o->supplier?->name,
                'expected'    => $receipts->expected($o)->map(function ($e) use ($names) {
                    [$name, $u] = $names[$e['product_id']];
                    $remaining = max(0, $e['ordered'] - $e['received']);

                    return $e + [
                        'name'            => $name,
                        'unit'            => $u,
                        'remaining'       => round($remaining, 2),
                        'ordered_label'   => Qty::format($e['ordered'], $u),
                        'received_label'  => Qty::format($e['received'], $u),
                        'remaining_label' => Qty::format($remaining, $u),
                    ];
                })->values(),
            ];
        }

        return response()->json([
            'order'         => $order,
            'stocks'        => Stock::orderBy('name')->get(['id', 'name']),
            'default_stock' => app(StockAlertService::class)->referenceStock()?->id,
            'suppliers'     => Supplier::orderBy('name')->get(['id', 'name']),
        ]);
    }

    // ─── Bons de commande ─────────────────────────────────────────────────────

    public function orders(Request $request)
    {
        $this->perm('purchases.orders.view');
        $request->validate(['todo' => 'nullable|in:to_confirm,to_receive,to_check,to_pay,all']);

        $todo = [
            'to_confirm' => fn ($q) => $q->where('status', 'pending'),
            'to_receive' => fn ($q) => $q->whereIn('status', ['ordered', 'partial']),
            'to_check'   => fn ($q) => $q->whereIn('status', ['partial', 'received'])->whereNull('invoice_validated_at'),
            'to_pay'     => fn ($q) => $q->whereNotNull('invoice_validated_at')->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled'),
        ];
        $counts = collect($todo)->map(fn ($f) => $f(PurchaseOrder::query())->count());

        $query = PurchaseOrder::with(['supplier', 'purchaseRequest'])->withCount('items');
        if (isset($todo[$request->todo])) {
            $todo[$request->todo]($query);
        }
        $page = $query->latest()->latest('id')->paginate(20);

        return response()->json([
            'counts'    => $counts,
            'data'      => collect($page->items())->map(fn ($o) => $this->orderSummary($o))->values(),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ]);
    }

    public function showOrder(PurchaseOrder $order)
    {
        $this->perm('purchases.orders.view');
        $u = auth()->user();
        $order->load(['supplier', 'purchaseRequest', 'items.product.unit', 'items.product.productPackagings', 'items.packaging',
            'goodsReceipts.stock', 'goodsReceipts.receivedBy', 'goodsReceipts.items.product.unit']);

        $pending = $order->status === 'pending';

        return response()->json($this->orderSummary($order) + [
            'remaining_amount' => (float) $order->remaining_amount,
            'paid_amount'      => (float) $order->paid_amount,
            'invoice_validated'=> (bool) $order->invoice_validated_at,
            'missing_prices'   => $order->hasMissingPrices(),
            'lines' => $order->items->map(fn ($i) => [
                'id'             => $i->id,
                'product'        => $i->product->name ?? '?',
                'qty_label'      => $i->qtyLabel(),
                'base_label'     => $i->baseLabel(),
                'received_label' => $i->received_quantity > 0 ? $i->qtyLabel($i->received_quantity) : null,
                'done'           => $i->received_quantity >= (float) $i->quantity,
                'price'          => $i->price !== null ? (float) $i->price : null,
                'total'          => $i->total !== null ? (float) $i->total : null,
            ])->values(),
            'receipts' => $order->goodsReceipts->sortByDesc('received_at')->map(fn ($r) => [
                'id'        => $r->id,
                'reference' => $r->reference,
                'stock'     => $r->stock?->name,
                'by'        => $r->receivedBy?->name,
                'date'      => optional($r->received_at)->toIso8601String(),
                'bl'        => $r->supplier_delivery_note,
                'lines'     => $r->items->map(fn ($gi) => ($gi->product->name ?? '?') . ' : ' . Qty::format((float) $gi->quantity, $gi->product->unit->symbol ?? ''))->values(),
            ])->values(),
            'actions' => [
                'confirm' => $pending && $u->can('purchases.orders.confirm'),
                'cancel'  => $pending && $u->can('purchases.orders.cancel'),
                'receive' => in_array($order->status, ['ordered', 'partial']) && $u->can('purchases.orders.receipt'),
                // Contrôle de la facture (responsable des achats / comptabilité), même règle que le site
                'validate_invoice' => $order->invoiceBlocker() === null && $u->can('purchases.orders.validate-invoice'),
            ],
        ]);
    }

    public function confirmOrder(PurchaseOrder $order)
    {
        $this->perm('purchases.orders.confirm');

        return response()->json(['message' => $order->confirm()]);
    }

    public function cancelOrder(PurchaseOrder $order)
    {
        $this->perm('purchases.orders.cancel');

        return response()->json(['message' => $order->cancel()]);
    }

    // ─── Demandes d'achat ─────────────────────────────────────────────────────

    public function requests(Request $request)
    {
        $this->perm('purchases.requests.view');
        $data = $request->validate([
            'status' => 'nullable|in:' . implode(',', array_keys(PurchaseRequest::STATUSES)) . ',open',
            'q'      => 'nullable|string|max:50',
        ]);

        $counts = PurchaseRequest::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        $page = PurchaseRequest::query()
            ->when(($data['status'] ?? null) === 'open', fn ($q) => $q->whereIn('status', PurchaseRequest::OPEN))
            ->when(($data['status'] ?? 'open') !== 'open', fn ($q) => $q->where('status', $data['status']))
            ->when($data['q'] ?? null, fn ($q, $s) => $q->where('reference', 'like', '%' . trim($s) . '%'))
            ->with('requestedBy')->withCount(['items', 'orders'])
            ->latest()->latest('id')->paginate(20);

        return response()->json([
            'statuses'  => PurchaseRequest::STATUSES,
            'counts'    => $counts,
            'data'      => collect($page->items())->map(fn ($r) => $this->requestSummary($r))->values(),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ]);
    }

    public function showRequest(PurchaseRequest $purchaseRequest)
    {
        $this->perm('purchases.requests.view');
        $u = auth()->user();
        $pr = $purchaseRequest->load(['items.product.unit', 'requestedBy', 'orders.supplier', 'achatApprover', 'rhApprover', 'rejecter']);

        return response()->json($this->requestSummary($pr) + [
            'notes'            => $pr->notes,
            'auto'             => (bool) $pr->auto_generated,
            'next_step'        => in_array($pr->status, ['pending', 'to_validate', 'approved']) ? PurchaseRequest::nextStepText($pr->status) : null,
            'approved_by'      => $pr->achatApprover?->name,
            'approved_at'      => optional($pr->achat_approved_at)->toIso8601String(),
            'validated_by'     => $pr->rhApprover?->name,
            'validated_at'     => optional($pr->rh_approved_at)->toIso8601String(),
            'rejected_by'      => $pr->rejecter?->name,
            'rejection_reason' => $pr->rejection_reason,
            'items' => $pr->items->map(function ($i) {
                $p = $i->product;
                $u = $p->unit->symbol ?? '';

                return [
                    'product'       => $p->name ?? '?',
                    'qty_label'     => Qty::format((float) $i->quantity, $u),
                    'breakdown'     => $p ? collect($p->stockBreakdown((float) $i->quantity))->map(fn ($b) => $b['qty'] !== null ? Qty::num($b['qty']) . ' × ' . $b['label'] : $b['label'])->implode(' + ') : null,
                    'ordered_label' => (float) $i->ordered_quantity > 0 ? Qty::format((float) $i->ordered_quantity, $u) : null,
                    'notes'         => $i->notes,
                ];
            })->values(),
            'orders' => $pr->orders->map(fn ($o) => [
                'id' => $o->id, 'reference' => $o->reference, 'supplier' => $o->supplier?->name,
                'status' => $o->status, 'status_label' => PurchaseOrder::STATUS_LABELS[$o->status] ?? $o->status,
            ])->values(),
            'actions' => [
                'approve'  => $pr->status === 'pending' && $u->can('purchases.requests.approve'),
                'validate' => $pr->status === 'to_validate' && $u->can('purchases.requests.validate'),
                'reject'   => $pr->canBeRejectedBy($u),
            ],
        ]);
    }

    public function storeRequest(Request $request)
    {
        $this->perm('purchases.requests.create');
        $data = $request->validate([
            'notes'              => 'nullable|string|max:1000',
            'items'              => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity'   => 'required|numeric|min:0.01|max:99999999',
            'items.*.notes'      => 'nullable|string|max:255',
        ], ['items.required' => 'Ajoutez au moins un produit.']);

        $pr = PurchaseRequest::submit(auth()->user(), $data['items'], trim($data['notes'] ?? '') ?: null);

        return response()->json([
            'id'      => $pr->id,
            'message' => "Demande d'achat {$pr->reference} créée : " . PurchaseRequest::nextStepText($pr->status),
        ]);
    }

    public function approve(PurchaseRequest $purchaseRequest)
    {
        return response()->json(['message' => $purchaseRequest->approveBy(auth()->user())]);
    }

    public function validateRequest(PurchaseRequest $purchaseRequest)
    {
        return response()->json(['message' => $purchaseRequest->validateBy(auth()->user())]);
    }

    public function reject(Request $request, PurchaseRequest $purchaseRequest)
    {
        abort_unless($purchaseRequest->canBeRejectedBy(auth()->user()), 403, 'Vous ne pouvez pas refuser cette demande.');
        $data = $request->validate(['note' => 'required|string|max:1000'], ['note.required' => 'Indiquez le motif du refus.']);

        return response()->json(['message' => $purchaseRequest->rejectBy(auth()->user(), $data['note'])]);
    }

    // ─── Ruptures ─────────────────────────────────────────────────────────────

    /** Produits sous leur seuil dans le stock de référence, avec la quantité conseillée à commander. */
    public function ruptures(StockAlertService $alerts)
    {
        $this->perm('purchases.stock-ruptures.view');

        return response()->json([
            'reference' => $alerts->referenceStock()?->name,
            'alerts'    => $alerts->alerts()->map(function ($a) {
                $p = $a['product'];
                $u = $p->unit->symbol ?? '';

                return [
                    'product_id'      => $p->id,
                    'name'            => $p->name,
                    'level'           => $a['level'],
                    'total_label'     => Qty::format($a['total'], $u),
                    'min_label'       => $a['min_label'] ?? Qty::format($a['min'], $u),
                    'incoming_label'  => $a['incoming'] > 0 ? Qty::format($a['incoming'], $u) : null,
                    'needs_order'     => $a['needs_order'],
                    'suggested'       => $a['suggested'],
                    'suggested_label' => $a['suggested_label'],
                ];
            })->values(),
        ]);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function orderSummary(PurchaseOrder $o): array
    {
        return [
            'id'             => $o->id,
            'reference'      => $o->reference,
            'supplier'       => $o->supplier?->name,
            'status'         => $o->status,
            'status_label'   => PurchaseOrder::STATUS_LABELS[$o->status] ?? $o->status,
            'origin'         => PurchaseOrder::ORIGINS[$o->origin] ?? null,
            'request'        => $o->purchaseRequest?->reference,
            'request_id'     => $o->purchase_request_id,
            'items_count'    => $o->items_count ?? $o->items->count(),
            'total'          => (float) $o->total_amount,
            'payment_status' => $o->payment_status,
            'date'           => optional($o->created_at)->toIso8601String(),
        ];
    }

    private function requestSummary(PurchaseRequest $r): array
    {
        return [
            'id'           => $r->id,
            'reference'    => $r->reference,
            'status'       => $r->status,
            'status_label' => $r->status_label,
            'by'           => $r->requestedBy?->name,
            'items_count'  => $r->items_count ?? $r->items->count(),
            'orders_count' => $r->orders_count ?? $r->orders->count(),
            'date'         => optional($r->created_at)->toIso8601String(),
        ];
    }
}

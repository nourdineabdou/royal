<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CashRegister;
use App\Models\Expense;
use App\Models\ExpenseType;
use App\Models\PaymentType;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\AccountingEntryService;
use Illuminate\Http\Request;

/**
 * Module Comptabilité de l'application mobile : chiffres clés, factures fournisseurs (contrôle et paiement),
 * soldes fournisseurs, dépenses et sessions de caisse. Mêmes règles que le site (méthodes du modèle PurchaseOrder,
 * même écriture comptable pour les dépenses).
 */
class AccountingController extends Controller
{
    private const OPEN_PO = ['ordered', 'partial', 'received'];

    private function canSee(): void
    {
        abort_unless(auth()->user()?->canAny(['accounting.view', 'pos.accounting.view']), 403, 'Accès à la comptabilité non autorisé.');
    }

    private function canBooks(): void
    {
        abort_unless(auth()->user()?->can('accounting.view'), 403, 'Accès à la comptabilité non autorisé.');
    }

    // ─── Accueil ──────────────────────────────────────────────────────────────

    public function overview()
    {
        $this->canSee();
        $u = auth()->user();
        $books = $u->can('accounting.view');

        $toCheck = fn () => PurchaseOrder::whereIn('status', ['partial', 'received'])->whereNull('invoice_validated_at');
        $toPay = fn () => PurchaseOrder::whereNotNull('invoice_validated_at')->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled');

        return response()->json([
            'books'             => $books,
            'expenses_month'    => $books ? (float) Expense::whereMonth('payment_date', now()->month)->whereYear('payment_date', now()->year)->sum('amount') : null,
            'invoices_to_check' => $books ? $toCheck()->count() : null,
            'invoices_to_pay'   => $books ? $toPay()->count() : null,
            'amount_to_pay'     => $books ? (float) $toPay()->sum('remaining_amount') : null,
            'supplier_debt'     => $books ? (float) PurchaseOrder::whereIn('status', self::OPEN_PO)->sum('remaining_amount') : null,
            'registers_open'    => CashRegister::where('status', 'open')->count(),
            'registers_to_validate' => CashRegister::where('status', 'closed')->count(),
        ]);
    }

    // ─── Factures fournisseurs ────────────────────────────────────────────────

    public function invoices(Request $request)
    {
        $this->canBooks();
        $request->validate(['todo' => 'nullable|in:to_check,to_pay,paid,all']);

        $filters = [
            'to_check' => fn ($q) => $q->whereIn('status', ['partial', 'received'])->whereNull('invoice_validated_at'),
            'to_pay'   => fn ($q) => $q->whereNotNull('invoice_validated_at')->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled'),
            'paid'     => fn ($q) => $q->where('payment_status', 'paid')->where('status', '!=', 'cancelled'),
        ];
        $counts = collect($filters)->except('paid')->map(fn ($f) => $f(PurchaseOrder::query())->count());

        $query = PurchaseOrder::with('supplier')->whereIn('status', self::OPEN_PO);
        if (isset($filters[$request->todo])) {
            $filters[$request->todo]($query);
        }
        $page = $query->latest()->latest('id')->paginate(20);

        return response()->json([
            'counts'    => $counts,
            'data'      => collect($page->items())->map(fn ($o) => $this->invoiceSummary($o))->values(),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ]);
    }

    public function invoice(PurchaseOrder $order)
    {
        $this->canBooks();
        $u = auth()->user();
        $order->load(['supplier', 'items.product.unit', 'items.product.productPackagings', 'items.packaging', 'invoiceValidatedBy', 'supplierPayments.paymentType']);
        $blocker = $order->invoiceBlocker();

        return response()->json($this->invoiceSummary($order) + [
            'validated_by' => $order->invoiceValidatedBy?->name,
            'validated_at' => optional($order->invoice_validated_at)->toIso8601String(),
            'blocker'      => $order->invoice_validated_at ? null : $blocker,
            'lines'        => $order->items->map(fn ($i) => [
                'product'   => $i->product->name ?? '?',
                'qty_label' => $i->qtyLabel(),
                'received'  => $i->received_quantity > 0 ? $i->qtyLabel($i->received_quantity) : null,
                'price'     => $i->price !== null ? (float) $i->price : null,
                'total'     => $i->total !== null ? (float) $i->total : null,
            ])->values(),
            'payments' => $order->supplierPayments->sortByDesc('paid_at')->map(fn ($p) => [
                'id'     => $p->id,
                'amount' => (float) $p->amount,
                'type'   => $p->paymentType?->name,
                'date'   => optional($p->paid_at)->toIso8601String(),
            ])->values(),
            'payment_types' => PaymentType::orderBy('name')->get(['id', 'name']),
            'actions' => [
                'validate' => $blocker === null && $u->can('purchases.orders.validate-invoice'),
                'pay'      => (bool) $order->invoice_validated_at && (float) $order->remaining_amount > 0
                              && $order->status !== 'cancelled' && $u->can('purchases.orders.payment'),
            ],
        ]);
    }

    public function validateInvoice(PurchaseOrder $order)
    {
        $this->perm('purchases.orders.validate-invoice');

        return response()->json(['message' => $order->validateInvoiceBy(auth()->user())]);
    }

    public function pay(Request $request, PurchaseOrder $order)
    {
        $this->perm('purchases.orders.payment');
        abort_if($order->status === 'cancelled', 422, 'Cette commande est annulée.');
        $data = $request->validate([
            'amount'          => 'required|numeric|min:0.01|max:' . $order->remaining_amount,
            'payment_type_id' => 'required|exists:payment_types,id',
        ], [
            'amount.max'               => 'Le montant dépasse le reste à payer.',
            'amount.min'               => 'Le montant doit être supérieur à zéro.',
            'amount.required'          => 'Indiquez le montant.',
            'payment_type_id.required' => 'Choisissez le moyen de paiement.',
            'payment_type_id.exists'   => 'Ce moyen de paiement n\'existe plus.',
        ]);

        $order->pay((float) $data['amount'], (int) $data['payment_type_id']);
        $order->refresh();

        return response()->json([
            'message' => 'Paiement enregistré.' . ((float) $order->remaining_amount > 0 ? ' Reste à payer : ' . number_format((float) $order->remaining_amount, 0, ',', ' ') . ' MRU.' : ' Facture soldée.'),
        ]);
    }

    /** Ce que l'on doit à chaque fournisseur. */
    public function supplierBalances()
    {
        $this->canBooks();
        $scope = fn ($q) => $q->whereIn('status', self::OPEN_PO);

        $rows = Supplier::query()
            ->withCount(['purchaseOrders' => $scope])
            ->withSum(['purchaseOrders as invoiced_total' => $scope], 'total_amount')
            ->withSum(['purchaseOrders as paid_total' => $scope], 'paid_amount')
            ->withSum(['purchaseOrders as balance_due' => $scope], 'remaining_amount')
            ->having('purchase_orders_count', '>', 0)
            ->orderByDesc('balance_due')
            ->get();

        return response()->json([
            'total_due' => (float) $rows->sum('balance_due'),
            'suppliers' => $rows->map(fn ($s) => [
                'id'       => $s->id,
                'name'     => $s->name,
                'phone'    => $s->phone,
                'orders'   => (int) $s->purchase_orders_count,
                'invoiced' => (float) $s->invoiced_total,
                'paid'     => (float) $s->paid_total,
                'due'      => (float) $s->balance_due,
            ])->values(),
        ]);
    }

    // ─── Dépenses ─────────────────────────────────────────────────────────────

    public function expenses(Request $request)
    {
        $this->canBooks();
        $page = Expense::with(['expenseType', 'paymentType', 'creator'])
            ->when($request->expense_type_id, fn ($q, $v) => $q->where('expense_type_id', $v))
            ->orderByDesc('payment_date')->orderByDesc('id')
            ->paginate(30);

        return response()->json([
            'month_total'   => (float) Expense::whereMonth('payment_date', now()->month)->whereYear('payment_date', now()->year)->sum('amount'),
            'types'         => ExpenseType::where('is_active', true)->orderBy('name')->get(['id', 'name', 'is_fixed_amount', 'fixed_amount']),
            'payment_types' => PaymentType::orderBy('name')->get(['id', 'name']),
            'data'          => collect($page->items())->map(fn (Expense $e) => [
                'id'     => $e->id,
                'type'   => $e->expenseType?->name,
                'amount' => (float) $e->amount,
                'method' => $e->paymentType?->name,
                'date'   => optional($e->payment_date)->toDateString(),
                'notes'  => $e->notes,
                'by'     => $e->creator?->name,
            ])->values(),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ]);
    }

    /** Même enregistrement que le site : dépense payée + écriture comptable. */
    public function storeExpense(Request $request, AccountingEntryService $accounting)
    {
        $this->canBooks();
        $data = $request->validate([
            'expense_type_id' => 'required|exists:expense_types,id',
            'payment_type_id' => 'required|exists:payment_types,id',
            'amount'          => 'required|numeric|min:0.01|max:999999999',
            'payment_date'    => 'required|date|before_or_equal:today',
            'notes'           => 'nullable|string|max:500',
        ], [
            'expense_type_id.required'     => 'Choisissez le type de dépense.',
            'payment_type_id.required'     => 'Choisissez le moyen de paiement.',
            'payment_type_id.exists'       => 'Ce moyen de paiement n\'existe plus.',
            'expense_type_id.exists'       => 'Ce type de dépense n\'existe pas (créez-le sur le site).',
            'amount.required'              => 'Indiquez le montant.',
            'amount.min'                   => 'Le montant doit être supérieur à zéro.',
            'payment_date.before_or_equal' => 'La date ne peut pas être dans le futur.',
        ]);
        $data['created_by'] = auth()->id();

        $expense = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $accounting) {
            $e = Expense::create($data);
            $accounting->postExpense($e);

            return $e;
        });

        return response()->json(['id' => $expense->id, 'message' => 'Dépense enregistrée et payée.']);
    }

    // ─── Caisses ──────────────────────────────────────────────────────────────

    public function registers(Request $request)
    {
        $this->canSee();
        $request->validate(['status' => 'nullable|in:open,closed,validated']);

        $counts = CashRegister::selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');
        $page = CashRegister::with(['user', 'validator'])->withSum('payments', 'amount')
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('opened_at')->orderByDesc('id')
            ->paginate(30);

        return response()->json([
            'counts'    => $counts,
            'data'      => collect($page->items())->map(fn (CashRegister $r) => $this->registerSummary($r))->values(),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ]);
    }

    public function register(CashRegister $register)
    {
        $this->canSee();
        $register->load(['user', 'validator', 'payments.paymentType'])->loadSum('payments', 'amount');
        $byType = $register->payments->groupBy(fn ($p) => $p->paymentType?->name ?? 'Autre')
            ->map(fn ($g, $name) => ['name' => $name, 'count' => $g->count(), 'total' => (float) $g->sum('amount')])
            ->sortByDesc('total')->values();
        $system = (float) $register->payments->sum('amount');
        $expected = (float) $register->opening_balance + $system;

        return response()->json($this->registerSummary($register) + [
            'by_type'         => $byType,
            'expected'        => $expected,
            'difference'      => $register->closing_balance !== null ? round((float) $register->closing_balance - $expected, 2) : null,
            'declared_excess' => $register->declared_excess !== null ? (float) $register->declared_excess : null,
            'note'            => $register->accounting_note,
            'actions'         => [
                'validate' => $register->status === 'closed' && auth()->user()->can('pos.accounting.register.validate'),
            ],
        ]);
    }

    public function validateRegister(CashRegister $register)
    {
        $this->perm('pos.accounting.register.validate');
        abort_unless($register->status === 'closed', 422, $register->status === 'validated' ? 'Cette caisse est déjà validée.' : 'La caisse doit d\'abord être fermée.');
        $register->update(['status' => 'validated', 'validated_at' => now(), 'validated_by' => auth()->id()]);

        return response()->json(['message' => 'La caisse a été validée avec succès.']);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function invoiceSummary(PurchaseOrder $o): array
    {
        $state = match (true) {
            $o->payment_status === 'paid'                                 => 'paid',
            (bool) $o->invoice_validated_at                               => 'to_pay',
            in_array($o->status, ['partial', 'received'])                 => 'to_check',
            default                                                       => 'waiting',
        };

        return [
            'id'             => $o->id,
            'reference'      => $o->reference,
            'supplier'       => $o->supplier?->name,
            'status_label'   => PurchaseOrder::STATUS_LABELS[$o->status] ?? $o->status,
            'state'          => $state,
            'state_label'    => ['paid' => 'Payée', 'to_pay' => 'À payer', 'to_check' => 'À contrôler', 'waiting' => 'Pas encore reçue'][$state],
            'total'          => (float) $o->total_amount,
            'paid'           => (float) $o->paid_amount,
            'remaining'      => (float) $o->remaining_amount,
            'date'           => optional($o->created_at)->toIso8601String(),
        ];
    }

    private function registerSummary(CashRegister $r): array
    {
        return [
            'id'              => $r->id,
            'label'           => $r->label ?: ('Caisse ' . ($r->module ?? '') . ' #' . $r->id),
            'module'          => $r->module,
            'shift'           => ['morning' => 'Matin', 'evening' => 'Soir'][$r->shift] ?? $r->shift,
            'cashier'         => $r->user?->name,
            'status'          => $r->status,
            'status_label'    => ['open' => 'Ouverte', 'closed' => 'Fermée — à valider', 'validated' => 'Validée'][$r->status] ?? $r->status,
            'opened_at'       => optional($r->opened_at)->toIso8601String(),
            'closed_at'       => optional($r->closed_at)->toIso8601String(),
            'validated_by'    => $r->validator?->name,
            'opening_balance' => (float) $r->opening_balance,
            'closing_balance' => $r->closing_balance !== null ? (float) $r->closing_balance : null,
            'collected'       => (float) ($r->payments_sum_amount ?? 0),
        ];
    }
}

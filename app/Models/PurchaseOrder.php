<?php

namespace App\Models;

use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrder extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'supplier_id', 'purchase_request_id', 'event_id', 'is_direct', 'reference', 'total_amount', 'paid_amount',
        'remaining_amount', 'payment_status', 'status', 'invoice_validated_at', 'invoice_validated_by',
    ];

    protected $casts = [
        'total_amount'         => 'decimal:2',
        'paid_amount'          => 'decimal:2',
        'remaining_amount'     => 'decimal:2',
        'invoice_validated_at' => 'datetime',
        'is_direct'            => 'boolean',
    ];

    /** Origine du BC, pour filtrer les réceptions. */
    public const ORIGINS = [
        'request' => 'Sur demande d\'achat',
        'direct'  => 'Réception directe',
        'manual'  => 'BC sans demande d\'achat',
        'event'   => 'Événement',
    ];

    public function getOriginAttribute(): string
    {
        return match (true) {
            (bool) $this->purchase_request_id => 'request',
            (bool) $this->is_direct           => 'direct',
            (bool) $this->event_id            => 'event',
            default                            => 'manual',
        };
    }

    /** Filtre « origine » appliqué à une requête sur purchase_orders. */
    public function scopeOfOrigin($q, string $origin)
    {
        return match ($origin) {
            'request' => $q->whereNotNull('purchase_request_id'),
            'direct'  => $q->whereNull('purchase_request_id')->where('is_direct', true),
            'event'   => $q->whereNull('purchase_request_id')->where('is_direct', false)->whereNotNull('event_id'),
            'manual'  => $q->whereNull('purchase_request_id')->where('is_direct', false)->whereNull('event_id'),
            default   => $q,
        };
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function invoiceValidatedBy()
    {
        return $this->belongsTo(User::class, 'invoice_validated_by');
    }

    /** La demande d'achat d'origine, si ce BC en découle (voir PurchaseRequest). */
    public function purchaseRequest()
    {
        return $this->belongsTo(PurchaseRequest::class);
    }

    public function items()
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function goodsReceipts()
    {
        return $this->hasMany(GoodsReceipt::class);
    }

    public function supplierPayments()
    {
        return $this->hasMany(SupplierPayment::class);
    }

    /** Devis, facture, BL… joints au bon de commande (photo ou scan). */
    public function attachments()
    {
        return $this->hasMany(PurchaseOrderAttachment::class)->latest();
    }

    /** Vrai si au moins une ligne n'a pas encore de prix (BC créé avant de connaître les prix). */
    public function hasMissingPrices(): bool
    {
        return $this->items->contains(fn ($i) => $i->price === null);
    }

    public function supplierReturns()
    {
        return $this->hasMany(SupplierReturn::class);
    }

    public function isReceived()
    {
        return $this->status === 'received';
    }

    public const STATUS_LABELS = [
        'pending'   => 'En attente',
        'ordered'   => 'Envoyée',
        'partial'   => 'Reçue partiellement',
        'received'  => 'Reçue',
        'cancelled' => 'Annulée',
    ];

    /** Confirmation (envoi au fournisseur) — seulement tant que la commande est en attente. Site et application. */
    public function confirm(): string
    {
        abort_unless($this->status === 'pending', 422, 'Cette commande n\'est plus en attente de confirmation.');
        $this->update(['status' => 'ordered']);

        return 'Commande confirmée et envoyée au fournisseur.';
    }

    /** Pourquoi la facture ne peut pas encore être validée (null : elle peut l'être). */
    public function invoiceBlocker(): ?string
    {
        if (!in_array($this->status, ['received', 'partial'])) {
            return 'La commande doit être au moins partiellement reçue avant de valider la facture.';
        }
        // Sans prix, le montant à payer serait faux : le responsable achat doit d'abord les saisir
        $this->loadMissing('items');
        if ($this->hasMissingPrices()) {
            return 'Des prix manquent sur ce bon de commande : le responsable achat doit les saisir (devis ou facture) avant la validation de la facture.';
        }
        if ($this->invoice_validated_at) {
            return 'Cette facture est déjà validée.';
        }

        return null;
    }

    /** Contrôle comptable de la facture fournisseur (préalable au paiement). Site et application. */
    public function validateInvoiceBy(User $user): string
    {
        $blocker = $this->invoiceBlocker();
        abort_if($blocker !== null, 422, (string) $blocker);
        $this->update(['invoice_validated_at' => now(), 'invoice_validated_by' => $user->id]);

        return 'Facture validée — le paiement peut maintenant être enregistré.';
    }

    /**
     * Paiement fournisseur (montant déjà contrôlé ≤ reste à payer) : paiement, transaction, écriture comptable,
     * puis montants payé / restant et statut de paiement du BC. Site et application.
     */
    public function pay(float $amount, ?int $paymentTypeId): SupplierPayment
    {
        abort_unless((bool) $this->invoice_validated_at, 422, 'La facture doit d\'abord être validée par la comptabilité (contrôle comptable).');

        return \Illuminate\Support\Facades\DB::transaction(function () use ($amount, $paymentTypeId) {
            $payment = SupplierPayment::create([
                'purchase_order_id' => $this->id,
                'payment_type_id'   => $paymentTypeId,
                'amount'            => $amount,
                'paid_at'           => now(),
            ]);

            // ('purchase' — même famille que la réception ; la table transactions n'a pas de type 'supplier_payment')
            Transaction::create([
                'type'        => 'purchase',
                'amount'      => $amount,
                'reference'   => 'SUPP-PAY-' . $this->id,
                'date'        => now()->toDateString(),
                'module'      => 'purchase',
                'description' => 'Paiement fournisseur pour commande #' . $this->id,
            ]);

            app(\App\Services\AccountingEntryService::class)->postSupplierPayment($payment);

            $newPaid      = $this->paid_amount + $amount;
            $newRemaining = $this->total_amount - $newPaid;
            $this->update([
                'paid_amount'      => $newPaid,
                'remaining_amount' => max(0, $newRemaining),
                'payment_status'   => $newRemaining <= 0 ? 'paid' : 'partial',
            ]);

            return $payment;
        });
    }

    /** Annulation — seulement tant que la commande est en attente (rien n'a encore pu être reçu). */
    public function cancel(): string
    {
        abort_unless($this->status === 'pending', 422, 'Seule une commande en attente peut être annulée.');
        $this->update(['status' => 'cancelled']);

        return 'Commande annulée.';
    }
}

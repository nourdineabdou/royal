<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Advance extends Model
{
    public const STATUS_LABELS = [
        'pending'   => 'En attente d\'approbation',
        'approved'  => 'En remboursement',
        'deducted'  => 'Déduite',
        'completed' => 'Soldée',
        'cancelled' => 'Annulée',
    ];

    protected $fillable = [
        'employee_id', 'amount', 'repayment_percentage', 'remaining_balance', 'date', 'status',
        'cancelled_at', 'cancelled_by', 'cancel_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'repayment_percentage' => 'decimal:2',
        'remaining_balance' => 'decimal:2',
        'date' => 'date',
        'cancelled_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function deductions()
    {
        return $this->hasMany(AdvanceDeduction::class);
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** Montant à déduire ce mois-ci pour un salaire de base donné (plafonné au solde restant). */
    public function monthlyDeductionFor(float $baseSalary): float
    {
        $target = round($baseSalary * (float) $this->repayment_percentage / 100, 2);
        return min((float) $this->remaining_balance, max(0, $target));
    }
}

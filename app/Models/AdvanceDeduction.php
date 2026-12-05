<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Part d'une avance retenue sur une fiche de paie donnée. */
class AdvanceDeduction extends Model
{
    protected $fillable = ['advance_id', 'payroll_id', 'amount'];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function advance()
    {
        return $this->belongsTo(Advance::class);
    }

    public function payroll()
    {
        return $this->belongsTo(Payroll::class);
    }
}

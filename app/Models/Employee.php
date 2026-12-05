<?php

namespace App\Models;

use App\Traits\BelongsToCompany;
use App\Traits\BelongsToSite;
use Illuminate\Database\Eloquent\Model;

class Employee extends Model
{
    use BelongsToCompany, BelongsToSite;

    protected $fillable = [
        'company_id', 'site_id',
        'user_id', 'job_title_id', 'first_name', 'last_name',
        'phone', 'address', 'hire_date', 'salary_base', 'status',
    ];

    protected $casts = [
        'hire_date' => 'date',
        'salary_base' => 'decimal:2',
    ];

    public function jobTitle()
    {
        return $this->belongsTo(JobTitle::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function payrolls()
    {
        return $this->hasMany(Payroll::class);
    }

    public function leaves()
    {
        return $this->hasMany(Leave::class);
    }

    public function attendances()
    {
        return $this->hasMany(Attendance::class);
    }

    public function advances()
    {
        return $this->hasMany(Advance::class);
    }

    public function salaryAdjustments()
    {
        return $this->hasMany(SalaryAdjustment::class);
    }

    public function documents()
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    public function contracts()
    {
        return $this->hasMany(EmployeeContract::class);
    }

    public function currentContract()
    {
        return $this->hasOne(EmployeeContract::class)->where('status', 'active')->latestOfMany('start_date');
    }

    public function getFullNameAttribute()
    {
        return trim($this->first_name . ' ' . $this->last_name);
    }

    /**
     * Libellé distinctif pour les listes déroulantes : plusieurs employés portent le
     * même prénom (parfois sans nom de famille), on ajoute donc l'ID, le poste et le téléphone.
     */
    public function getSelectLabelAttribute(): string
    {
        $parts = [$this->full_name, '#' . $this->id];
        if ($this->relationLoaded('jobTitle') && $this->jobTitle) {
            $parts[] = $this->jobTitle->name;
        }
        if ($this->phone) {
            $parts[] = $this->phone;
        }

        return implode(' · ', $parts);
    }

    /**
     * Recherche souple : chaque mot saisi doit se retrouver dans le prénom, le nom
     * ou le téléphone, dans n'importe quel ordre (majuscules/accents ignorés par la
     * collation). « #12 » cherche l'employé n°12 ; le téléphone est comparé sans espaces.
     */
    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        $table = $this->getTable();
        foreach (preg_split('/\s+/u', $term) as $word) {
            $like   = '%' . addcslashes($word, '\\%_') . '%';
            $digits = preg_replace('/\D+/', '', $word);

            $query->where(function ($q) use ($table, $like, $word, $digits) {
                $q->where("$table.first_name", 'like', $like)
                  ->orWhere("$table.last_name", 'like', $like)
                  ->orWhere("$table.phone", 'like', $like);

                if (strlen($digits) >= 3) {
                    $q->orWhereRaw("REPLACE(REPLACE(REPLACE($table.phone, ' ', ''), '-', ''), '.', '') LIKE ?", ['%' . $digits . '%']);
                }
                if (preg_match('/^#(\d+)$/', $word, $m)) {
                    $q->orWhere("$table.id", (int) $m[1]);
                }
            });
        }

        return $query;
    }
}

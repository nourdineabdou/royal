<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use App\Models\Employee;
use App\Models\JobTitle;
use App\Models\Payroll;
use App\Models\Leave;
use App\Models\Attendance;
use App\Models\Advance;
use App\Models\SalaryAdjustment;
use App\Models\Site;
use Carbon\Carbon;
use App\Models\Company;
use App\Models\Transaction;

class HRController extends Controller
{
    public function dashboard()
    {
        $this->perm('hr.dashboard');
        $today = Carbon::today();
        $currentMonth = $today->month;
        $currentYear = $today->year;

        // Statistiques employés
        $totalEmployees   = Employee::count();
        $activeEmployees  = Employee::where('status', 'active')->count();
        $inactiveEmployees = Employee::where('status', 'inactive')->count();
        $totalJobTitles   = JobTitle::count();

        // Congés
        $pendingLeaves       = Leave::where('status', 'pending')->count();
        $approvedLeavesMonth = Leave::where('status', 'approved')
            ->whereMonth('start_date', $currentMonth)
            ->whereYear('start_date', $currentYear)
            ->count();
        $leavesToday = Leave::where('status', 'approved')
            ->where('start_date', '<=', $today)
            ->where('end_date', '>=', $today)
            ->count();

        // Paie du mois courant
        $payrollsPending    = Payroll::where('status', 'pending')
            ->where('month', $currentMonth)->where('year', $currentYear)->count();
        $payrollsPaid       = Payroll::where('status', 'paid')
            ->where('month', $currentMonth)->where('year', $currentYear)->count();
        $totalPayrollAmount = Payroll::where('month', $currentMonth)
            ->where('year', $currentYear)->sum('net_salary');
        $totalPaidAmount = Payroll::where('status', 'paid')->where('month', $currentMonth)
            ->where('year', $currentYear)->sum('amount_paid');

        // Présence aujourd'hui
        $presentToday = Attendance::where('date', $today)->where('status', 'present')->count();
        $absentToday  = Attendance::where('date', $today)->where('status', 'absent')->count();
        $lateToday    = Attendance::where('date', $today)->where('status', 'late')->count();

        // Avances
        $pendingAdvances       = Advance::where('status', 'pending')->count();
        $pendingAdvancesAmount = Advance::where('status', 'pending')->sum('amount');

        // Contrats (CDD/Stage/Prestation) dont la période est terminée mais toujours actifs en base
        $expiredContracts = \App\Models\EmployeeContract::with('employee.jobTitle')
            ->where('status', 'active')->whereNotNull('end_date')
            ->whereDate('end_date', '<', $today)
            ->orderBy('end_date')
            ->get();

        // Derniers employés
        $recentEmployees = Employee::with('jobTitle')->latest()->take(6)->get();

        // Dernières demandes de congé
        $recentLeaves = Leave::with('employee.jobTitle')->latest()->take(6)->get();

        // Employés par poste
        $employeesByJobTitle = JobTitle::withCount('employees')->get();

        // Paie des 6 derniers mois (graphique)
        $payrollChart = [];
        for ($i = 5; $i >= 0; $i--) {
            $date = Carbon::now()->subMonths($i);
            $payrollChart[] = [
                'label'  => $date->format('M Y'),
                'amount' => (float) Payroll::where('month', $date->month)
                                ->where('year', $date->year)->sum('net_salary'),
            ];
        }

        // Présence des 7 derniers jours (graphique)
        $attendanceChart = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = Carbon::today()->subDays($i);
            $attendanceChart[] = [
                'label'   => $d->format('D d/m'),
                'present' => Attendance::where('date', $d)->where('status', 'present')->count(),
                'absent'  => Attendance::where('date', $d)->where('status', 'absent')->count(),
                'late'    => Attendance::where('date', $d)->where('status', 'late')->count(),
            ];
        }

        return view('hr.dashboard', compact(
            'totalEmployees', 'activeEmployees', 'inactiveEmployees', 'totalJobTitles',
            'pendingLeaves', 'approvedLeavesMonth', 'leavesToday',
            'payrollsPending', 'payrollsPaid', 'totalPayrollAmount', 'totalPaidAmount',
            'presentToday', 'absentToday', 'lateToday',
            'pendingAdvances', 'pendingAdvancesAmount',
            'expiredContracts',
            'recentEmployees', 'recentLeaves',
            'employeesByJobTitle', 'payrollChart', 'attendanceChart'
        ));
    }

    /**
     * Gestion des contrats (CDI/CDD/Stage/Prestation) : période d'essai, date de fin,
     * avec alertes de renouvellement pour les contrats qui arrivent bientôt à échéance.
     */
    public function contracts(Request $request)
    {
        $this->perm('hr.employees.view');

        $status = $request->query('status');

        $contracts = \App\Models\EmployeeContract::with('employee.jobTitle')
            ->when($status === 'ending_soon', function ($q) {
                $q->where('status', 'active')->whereNotNull('end_date')
                  ->whereDate('end_date', '<=', now()->addDays(30))->whereDate('end_date', '>=', now());
            })
            ->when($status === 'expired', function ($q) {
                $q->where('status', 'active')->whereNotNull('end_date')->whereDate('end_date', '<', now());
            })
            ->when($status && !in_array($status, ['ending_soon', 'expired']), fn ($q) => $q->where('status', $status))
            ->latest('start_date')
            ->paginate(15)
            ->withQueryString();

        $endingSoonCount = \App\Models\EmployeeContract::where('status', 'active')->whereNotNull('end_date')
            ->whereDate('end_date', '<=', now()->addDays(30))->whereDate('end_date', '>=', now())->count();
        $expiredCount = \App\Models\EmployeeContract::where('status', 'active')->whereNotNull('end_date')
            ->whereDate('end_date', '<', now())->count();

        $employees = Employee::with('jobTitle')->orderBy('first_name')->orderBy('last_name')->orderBy('id')->get();

        return view('hr.contracts', compact('contracts', 'employees', 'status', 'endingSoonCount', 'expiredCount'));
    }

    public function storeContract(Request $request)
    {
        $this->perm('hr.employees.edit');
        $validated = $request->validate([
            'employee_id'       => 'required|exists:employees,id',
            'type'              => 'required|in:' . implode(',', array_keys(\App\Models\EmployeeContract::TYPES)),
            'start_date'        => 'required|date',
            'end_date'          => 'nullable|date|after:start_date',
            'trial_period_end'  => 'nullable|date|after_or_equal:start_date',
            'salary'            => 'nullable|numeric|min:0',
            'notes'             => 'nullable|string',
        ]);

        // Un employé ne peut avoir qu'un seul contrat actif à la fois : il faut
        // d'abord rompre le contrat en cours avant d'en créer un nouveau.
        $hasActiveContract = \App\Models\EmployeeContract::where('employee_id', $validated['employee_id'])
            ->where('status', 'active')->exists();
        if ($hasActiveContract) {
            return back()->withInput()->with('error', 'Cet employé a déjà un contrat actif. Rompez-le d\'abord avant d\'en créer un nouveau.');
        }

        \App\Models\EmployeeContract::create($validated + ['status' => 'active']);

        return back()->with('success', 'Contrat enregistré.');
    }

    public function terminateContract(\App\Models\EmployeeContract $contract)
    {
        $this->perm('hr.employees.edit');
        $contract->update(['status' => 'terminated']);

        return back()->with('success', 'Contrat marqué comme rompu.');
    }

    public function employees(Request $request)
    {
        $this->perm('hr.employees.view');

        $jobTitleId = $request->query('job_title_id');
        $status     = $request->query('status');
        // « q » : recherche unique (nom, prénom, téléphone, #ID) ; anciens liens « name »/« phone » acceptés.
        $search     = trim((string) $request->query('q', $request->query('name', $request->query('phone', ''))));

        $employees = Employee::with(['jobTitle', 'site', 'documents'])
            ->when($jobTitleId, fn ($q, $v) => $q->where('job_title_id', $v))
            ->when(in_array($status, ['active', 'inactive'], true), fn ($q) => $q->where('status', $status))
            ->search($search)
            ->orderBy('first_name')->orderBy('last_name')->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        $jobTitles = JobTitle::orderBy('name')->get();
        $sites = Site::orderBy('name')->get();

        return view('hr.employees', compact('employees', 'jobTitles', 'sites', 'jobTitleId', 'search', 'status'));
    }

    /**
     * Suivi documentaire : pièce d'identité, diplômes, contrat scanné par employé (optionnel).
     */
    public function storeEmployeeDocument(Request $request, Employee $employee)
    {
        $this->perm('hr.employees.edit');
        $validated = $request->validate([
            'type' => 'required|in:' . implode(',', array_keys(\App\Models\EmployeeDocument::TYPES)),
            'name' => 'required|string|max:255',
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        $path = $request->file('file')->store('employee-documents', 'local');

        \App\Models\EmployeeDocument::create([
            'employee_id' => $employee->id,
            'type'        => $validated['type'],
            'name'        => $validated['name'],
            'file_path'   => $path,
            'uploaded_by' => auth()->id(),
        ]);

        return back()->with('success', 'Document ajouté.');
    }

    public function showEmployeeDocument(\App\Models\EmployeeDocument $document)
    {
        $this->perm('hr.employees.view');

        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        if (! $disk->exists($document->file_path)) {
            $disk = \Illuminate\Support\Facades\Storage::disk('public');
        }

        abort_unless($disk->exists($document->file_path), 404);

        $response = response()->file($disk->path($document->file_path));
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    public function destroyEmployeeDocument(\App\Models\EmployeeDocument $document)
    {
        $this->perm('hr.employees.edit');
        \Illuminate\Support\Facades\Storage::disk('local')->delete($document->file_path);
        \Illuminate\Support\Facades\Storage::disk('public')->delete($document->file_path);
        $document->delete();

        return back()->with('success', 'Document supprimé.');
    }

    public function storeEmployee(Request $request)
    {
        $this->perm('hr.employees.create');
        $validated = $request->validate([
            'job_title_id' => 'required|exists:job_titles,id',
            'site_id'      => 'nullable|exists:sites,id',
            'first_name'   => 'required|string|max:100',
            'last_name'    => 'nullable|string|max:100',
            'phone'        => 'nullable|string|max:30',
            'address'      => 'nullable|string|max:255',
            'hire_date'    => 'required|date',
            'salary_base'  => 'nullable|numeric|min:0',
            'status'       => 'required|in:active,inactive',
        ]);
        $validated['last_name'] = $validated['last_name'] ?? '';
        $employee = Employee::create($validated);

        $message = 'Employé ajouté avec succès (#' . $employee->id . ').';
        $homonyms = Employee::where('id', '!=', $employee->id)
            ->where('first_name', $employee->first_name)
            ->where('last_name', $employee->last_name ?? '')
            ->pluck('id');
        if ($homonyms->isNotEmpty()) {
            $message .= ' Attention : même nom que l\'employé ' . $homonyms->map(fn ($id) => '#' . $id)->implode(', ')
                . ' — vérifiez qu\'il ne s\'agit pas d\'un doublon (les deux restent visibles, distingués par leur numéro).';
        }

        // Fiche de paie du mois en cours déjà générée pour les autres : on prévient.
        if (Payroll::where('month', now()->month)->where('year', now()->year)->exists()) {
            $message .= ' La paie de ce mois est déjà générée : utilisez « Générer les fiches manquantes » dans Paie pour l\'y ajouter.';
        }

        return redirect()->route('hr.employees')->with('success', $message);
    }

    public function updateEmployee(Request $request, Employee $employee)
    {
        $this->perm('hr.employees.edit');
        $validated = $request->validate([
            'job_title_id' => 'required|exists:job_titles,id',
            'site_id'      => 'nullable|exists:sites,id',
            'first_name'   => 'required|string|max:100',
            'last_name'    => 'nullable|string|max:100',
            'phone'        => 'nullable|string|max:30',
            'address'      => 'nullable|string|max:255',
            'hire_date'    => 'required|date',
            'salary_base'  => 'nullable|numeric|min:0',
            'status'       => 'required|in:active,inactive',
        ]);
        $validated['last_name'] = $validated['last_name'] ?? '';
        $employee->update($validated);

        $message = 'Employé modifié avec succès.';

        // Salaire modifié après la génération de la paie : on reporte le nouveau salaire
        // sur ses fiches NON payées (les fiches payées ne sont jamais modifiées).
        if ($employee->wasChanged(['salary_base', 'job_title_id'])) {
            $employee->load('jobTitle');
            $newBase = (float) ($employee->salary_base ?? $employee->jobTitle->base_salary ?? 0);

            $updated = 0;
            Payroll::where('employee_id', $employee->id)->where('status', 'pending')->get()
                ->each(function (Payroll $payroll) use ($newBase, &$updated) {
                    if (round((float) $payroll->base_salary, 2) === round($newBase, 2)) {
                        return;
                    }
                    $payroll->base_salary = $newBase;
                    $payroll->net_salary  = $payroll->computeNet();
                    $payroll->save();
                    $updated++;
                });

            if ($updated > 0) {
                $message .= " Nouveau salaire reporté sur $updated fiche(s) de paie non payée(s).";
            }
        }

        return redirect()->route('hr.employees')->with('success', $message);
    }

    public function toggleActiveEmployee(Employee $employee)
    {
        $this->perm('hr.employees.edit');
        $employee->update(['status' => $employee->status === 'active' ? 'inactive' : 'active']);
        return redirect()->route('hr.employees')->with('success', 'Employé ' . ($employee->status === 'active' ? 'réactivé' : 'désactivé') . '.');
    }

    public function leaves()
    {
        $this->perm('hr.leaves.view');
        $leaves = Leave::with('employee.jobTitle')->latest()->paginate(15);
        return view('hr.leaves', compact('leaves'));
    }

    public function storeLeave(Request $request)
    {
        $this->perm('hr.leaves.request');
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'type'        => 'required|in:annual,sick,unpaid',
            'start_date'  => 'required|date',
            'end_date'    => 'required|date|after_or_equal:start_date',
            'reason'      => 'nullable|string|max:255',
        ]);
        $validated['days']   = Carbon::parse($validated['start_date'])
                                    ->diffInDays(Carbon::parse($validated['end_date'])) + 1;
        $validated['status'] = 'pending';
        Leave::create($validated);
        return redirect()->route('hr.leaves')->with('success', 'Congé soumis avec succès.');
    }

    public function approveLeave(Leave $leave)
    {
        $this->perm('hr.leaves.approve');
        $leave->update(['status' => 'approved']);
        return redirect()->back()->with('success', 'Congé approuvé.');
    }

    public function rejectLeave(Leave $leave)
    {
        $this->perm('hr.leaves.reject');
        $leave->update(['status' => 'rejected']);
        return redirect()->back()->with('success', 'Congé rejeté.');
    }

    public function payroll(Request $request)
    {
        $this->perm('hr.payroll.view');
        $month      = $request->query('month', now()->month);
        $year       = $request->query('year', now()->year);
        $jobTitleId = $request->query('job_title_id');
        $search     = trim((string) $request->query('q', $request->query('name', $request->query('phone', ''))));

        $filtered = fn () => Payroll::where('payrolls.month', $month)->where('payrolls.year', $year)
            ->when($jobTitleId, fn ($q, $v) => $q->whereHas('employee', fn ($q2) => $q2->where('job_title_id', $v)))
            ->when($search !== '', fn ($q) => $q->whereHas('employee', fn ($q2) => $q2->search($search)));

        $payrolls = $filtered()->with('employee.jobTitle', 'paymentType')
            ->join('employees', 'employees.id', '=', 'payrolls.employee_id')
            ->orderBy('employees.first_name')->orderBy('employees.last_name')->orderBy('employees.id')
            ->select('payrolls.*')
            ->paginate(100)->withQueryString();

        // Fiches non payées dont le salaire de base ne correspond plus au salaire actuel de l'employé
        // (salaire saisi ou modifié après la génération de la paie).
        $outdatedPayrolls = $filtered()->where('payrolls.status', 'pending')->with('employee.jobTitle')->get()
            ->filter(fn ($p) => $p->employee && round((float) $p->base_salary, 2) !== round((float) ($p->employee->salary_base ?? $p->employee->jobTitle->base_salary ?? 0), 2));

        // Totaux calculés sur l'ensemble filtré (pas seulement la page affichée).
        // Masse salariale = net théorique dû ; « réellement versé » = montants saisis au paiement.
        $totalNet       = $filtered()->sum('net_salary');
        $totalPaid      = $filtered()->where('status', 'paid')->sum('amount_paid');
        $totalNetOfPaid = $filtered()->where('status', 'paid')->sum('net_salary');
        $paidCount      = $filtered()->where('status', 'paid')->count();
        $pendCount      = $filtered()->where('status', 'pending')->count();

        // Employés actifs sans fiche pour ce mois (ajoutés après la génération, par ex.).
        $missingEmployees = Employee::with('jobTitle')->where('status', 'active')
            ->whereDoesntHave('payrolls', fn ($q) => $q->where('month', $month)->where('year', $year))
            ->when($jobTitleId, fn ($q, $v) => $q->where('job_title_id', $v))
            ->search($search)
            ->orderBy('first_name')->orderBy('last_name')->orderBy('id')
            ->get();

        $jobTitles = JobTitle::orderBy('name')->get();
        $paymentTypes = \App\Models\PaymentType::orderBy('name')->get();
        $employees = Employee::with('jobTitle')->forCompany()->where('status', 'active')
            ->orderBy('first_name')->orderBy('last_name')->orderBy('id')->get();
        $period = Carbon::createFromDate((int) $year, (int) $month, 1);
        $adjustments = SalaryAdjustment::with('employee')
            ->whereBetween('date', [$period->copy()->startOfMonth()->toDateString(), $period->copy()->endOfMonth()->toDateString()])
            ->whereHas('employee', fn ($query) => $query->forCompany())
            ->latest('date')->latest('id')->limit(50)->get();

        return view('hr.payroll', compact(
            'payrolls', 'month', 'year', 'jobTitleId', 'search', 'jobTitles', 'paymentTypes', 'employees', 'adjustments',
            'totalNet', 'totalPaid', 'totalNetOfPaid', 'paidCount', 'pendCount', 'missingEmployees', 'outdatedPayrolls'
        ));
    }

    public function storeSalaryAdjustment(Request $request)
    {
        $this->perm('hr.payroll.generate');

        $validated = $request->validate([
            'employee_id' => 'required|integer',
            'type' => 'required|in:bonus,deduction',
            'amount' => 'required|numeric|min:0.01|max:99999999.99',
            'reason' => 'required|string|max:255',
            'date' => 'required|date_format:Y-m-d',
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer|between:2000,2100',
        ]);

        $date = Carbon::createFromFormat('Y-m-d', $validated['date']);
        if ($date->month !== (int) $validated['month'] || $date->year !== (int) $validated['year']) {
            throw ValidationException::withMessages([
                'date' => 'La date doit appartenir au mois de paie sélectionné.',
            ]);
        }

        $employee = Employee::forCompany()->where('status', 'active')->find($validated['employee_id']);
        if (!$employee) {
            throw ValidationException::withMessages([
                'employee_id' => 'Sélectionnez un employé actif de votre société.',
            ]);
        }

        $payrollExists = Payroll::where('employee_id', $employee->id)
            ->where('month', $validated['month'])
            ->where('year', $validated['year'])
            ->exists();
        if ($payrollExists) {
            throw ValidationException::withMessages([
                'employee_id' => 'La fiche de paie de cet employé existe déjà pour ce mois ; aucun ajustement ne peut y être ajouté.',
            ]);
        }

        $employee->salaryAdjustments()->create([
            'type' => $validated['type'],
            'amount' => $validated['amount'],
            'reason' => $validated['reason'],
            'date' => $validated['date'],
        ]);

        return redirect()->route('hr.payroll', [
            'month' => $validated['month'],
            'year' => $validated['year'],
        ])->with('success', 'Ajustement de paie enregistré.');
    }

    /**
     * Fiche de paie imprimable / téléchargeable (PDF via impression navigateur) pour un bulletin donné.
     */
    public function payslip(Payroll $payroll)
    {
        $this->perm('hr.payroll.view');
        $payroll->load('employee.jobTitle', 'paymentType');
        $company = config('app.company');

        // Avances de l'employé utiles pour cette fiche : uniquement les avances approuvées
        // (une avance en attente n'est pas opérationnelle, une avance annulée n'existe plus),
        // non soldées ou datées du mois de la fiche.
        $end = \Carbon\Carbon::createFromDate($payroll->year, $payroll->month, 1)->endOfMonth();
        $pendingAdvancesCount = Advance::where('employee_id', $payroll->employee_id)
            ->where('status', 'pending')->whereDate('date', '<=', $end)->count();
        $advances = Advance::where('employee_id', $payroll->employee_id)
            ->whereIn('status', ['approved', 'completed'])
            ->whereDate('date', '<=', $end)
            ->where(fn ($q) => $q->where('remaining_balance', '>', 0)
                ->orWhere(fn ($q) => $q->whereMonth('date', $payroll->month)->whereYear('date', $payroll->year)))
            ->orderBy('date')
            ->get();

        // Avance approuvée mais pas encore retenue sur cette fiche (fiche générée avant l'approbation)
        $canApply = $payroll->status === 'pending'
            && (float) $payroll->advance_deduction <= 0
            && $this->unappliedAdvances($payroll)->isNotEmpty()
            && auth()->user()?->can('hr.advances.approve');

        return view('hr.payslip', compact('payroll', 'company', 'advances', 'canApply', 'pendingAdvancesCount'));
    }

    public function generatePayroll(Request $request)
    {
        $this->perm('hr.payroll.generate');
        $period = $request->validate([
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer|between:2000,2100',
            // Facultatif : ne générer que la fiche d'un employé (ajouté après la génération du mois).
            'employee_id' => 'nullable|integer|exists:employees,id',
        ]);
        $month = (int) $period['month'];
        $year  = (int) $period['year'];

        $employees = Employee::with('jobTitle')->where('status', 'active')
            ->when($period['employee_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->get();

        $created = 0;
        foreach ($employees as $emp) {
            $created += \Illuminate\Support\Facades\DB::transaction(
                fn () => $this->generatePayrollFor($emp, $month, $year) ? 1 : 0
            );
        }

        $message = !empty($period['employee_id'])
            ? ($created ? 'Fiche de paie générée pour ' . $employees->first()?->full_name . '.' : 'Cet employé a déjà une fiche pour ce mois.')
            : "$created fiche(s) de paie générée(s).";

        return redirect()->route('hr.payroll', ['month' => $month, 'year' => $year])
            ->with('success', $message);
    }

    /** Crée la fiche d'un employé pour un mois (si absente). Retourne false si elle existe déjà. */
    private function generatePayrollFor(Employee $emp, int $month, int $year): bool
    {
        $exists = Payroll::where('employee_id', $emp->id)
            ->where('month', $month)->where('year', $year)->lockForUpdate()->exists();
        if ($exists) {
            return false;
        }

        $bonuses    = SalaryAdjustment::where('employee_id', $emp->id)
            ->where('type', 'bonus')
            ->whereMonth('date', $month)->whereYear('date', $year)->sum('amount');
        $deductions = SalaryAdjustment::where('employee_id', $emp->id)
            ->where('type', 'deduction')
            ->whereMonth('date', $month)->whereYear('date', $year)->sum('amount');

        $base = $emp->salary_base ?? $emp->jobTitle->base_salary ?? 0;

        $payroll = Payroll::create([
            'employee_id'       => $emp->id,
            'month'             => $month,
            'year'              => $year,
            'base_salary'       => $base,
            'bonus'             => $bonuses,
            'deduction'         => $deductions,
            'advance_deduction' => 0,
            'net_salary'        => max(0, $base + $bonuses - $deductions),
            'status'            => 'pending',
        ]);

        // Avances APPROUVÉES en cours de remboursement (jamais les avances en attente
        // ou annulées) : on retient ce mois-ci le pourcentage convenu du salaire,
        // plafonné au solde restant, jusqu'à ce que l'avance soit soldée.
        $end = Carbon::createFromDate($year, $month, 1)->endOfMonth();
        $activeAdvances = Advance::where('employee_id', $emp->id)
            ->where('status', 'approved')
            ->where('remaining_balance', '>', 0)
            ->whereDate('date', '<=', $end)
            ->orderBy('date')
            ->lockForUpdate()
            ->get();

        foreach ($activeAdvances as $adv) {
            $this->applyAdvanceToPayroll($adv, $payroll);
        }

        return true;
    }

    /**
     * Reporte le salaire actuel des employés sur les fiches NON payées du mois
     * (salaire saisi après la génération). Les fiches payées ne sont jamais modifiées.
     */
    public function syncPayrollSalaries(Request $request)
    {
        $this->perm('hr.payroll.generate');
        $period = $request->validate([
            'month' => 'required|integer|between:1,12',
            'year'  => 'required|integer|between:2000,2100',
        ]);

        $updated = 0;
        \Illuminate\Support\Facades\DB::transaction(function () use ($period, &$updated) {
            Payroll::with('employee.jobTitle')
                ->where('month', $period['month'])->where('year', $period['year'])
                ->where('status', 'pending')->lockForUpdate()->get()
                ->each(function (Payroll $payroll) use (&$updated) {
                    if (!$payroll->employee) {
                        return;
                    }
                    $base = (float) ($payroll->employee->salary_base ?? $payroll->employee->jobTitle->base_salary ?? 0);
                    if (round((float) $payroll->base_salary, 2) === round($base, 2)) {
                        return;
                    }
                    $payroll->base_salary = $base;
                    $payroll->net_salary  = $payroll->computeNet();
                    $payroll->save();
                    $updated++;
                });
        });

        return redirect()->route('hr.payroll', ['month' => $period['month'], 'year' => $period['year']])
            ->with('success', $updated > 0
                ? "Salaire mis à jour sur $updated fiche(s) non payée(s)."
                : 'Toutes les fiches non payées sont déjà à jour.');
    }

    public function markPayrollPaid(Request $request, Payroll $payroll)
    {
        $this->perm('hr.payroll.mark-paid');
        $validated = $request->validate([
            'payment_type_id' => 'required|exists:payment_types,id',
            'amount_paid'     => 'nullable|numeric|min:0|max:99999999.99',
        ]);

        // Fiche déjà payée (paiement à compléter) : le montant versé reste celui déjà enregistré.
        $amountPaid = $payroll->status === 'paid' && $payroll->amount_paid !== null
            ? (float) $payroll->amount_paid
            : (float) ($validated['amount_paid'] ?? $payroll->net_salary);

        $payroll->update([
            'status'           => 'paid',
            'paid_at'          => $payroll->paid_at ?? now(),
            'payment_type_id'  => $validated['payment_type_id'],
            'amount_paid'      => $amountPaid,
        ]);

        app(\App\Services\AccountingEntryService::class)->postPayrollPayment($payroll);

        $gap = round((float) $payroll->net_salary - $amountPaid, 2);
        $message = 'Paie marquée comme payée : ' . number_format($amountPaid, 0, ',', ' ') . ' MRU versés.';
        if ($gap > 0) {
            $message .= ' Reste dû au salarié : ' . number_format($gap, 0, ',', ' ') . ' MRU.';
        } elseif ($gap < 0) {
            $message .= ' Versé en plus du net : ' . number_format(-$gap, 0, ',', ' ') . ' MRU.';
        }

        return redirect()->back()->with('success', $message);
    }

    public function attendance()
    {
        $this->perm('hr.attendance.view');

        $date   = request('date', today()->toDateString());
        $siteId = request('site_id');

        $sites = Site::orderBy('name')->get();
        $attendances = Attendance::with(['employee.jobTitle', 'employee.site'])
            ->where('date', $date)
            ->when($siteId, function ($query, $siteId) {
                $query->whereHas('employee', function ($query) use ($siteId) {
                    $query->where('site_id', $siteId);
                });
            })
            ->paginate(20);

        $employees = Employee::with('jobTitle')->where('status', 'active')
            ->when($siteId, function ($query, $siteId) {
                $query->where('site_id', $siteId);
            })
            ->orderBy('first_name')
            ->get();

        $selfEmployee = auth()->user()->employee ?? null;
        $selfAttendance = null;
        if ($selfEmployee) {
            $selfAttendance = Attendance::where('employee_id', $selfEmployee->id)
                ->where('date', today())
                ->first();
        }

        return view('hr.attendance', compact('attendances', 'date', 'employees', 'sites', 'siteId', 'selfEmployee', 'selfAttendance'));
    }

    public function clock()
    {
        $selfEmployee = auth()->user()->employee;
        $canView = auth()->user()->can('hr.attendance.view');
        abort_if(!$canView && !$selfEmployee, 403, 'Votre compte n’est pas lié à un employé.');

        $todayAttendance = null;
        if ($selfEmployee) {
            $todayAttendance = Attendance::where('employee_id', $selfEmployee->id)
                ->where('date', today())
                ->first();
        }

        $records = $canView
            ? Attendance::with(['employee.jobTitle', 'employee.site'])->orderBy('date', 'desc')->paginate(20)
            : Attendance::where('employee_id', $selfEmployee->id)->orderBy('date', 'desc')->paginate(15);

        return view('hr.clock', compact('selfEmployee', 'todayAttendance', 'records', 'canView'));
    }

    public function storeAttendance(Request $request)
    {
        $this->perm('hr.attendance.record');
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'date'        => 'required|date',
            'check_in'    => 'nullable|date_format:H:i',
            'check_out'   => 'nullable|date_format:H:i',
            'shift'       => 'required|in:morning,evening',
            'status'      => 'required|in:present,absent,late',
        ]);
        Attendance::updateOrCreate(
            ['employee_id' => $validated['employee_id'], 'date' => $validated['date']],
            $validated
        );
        return redirect()->back()->with('success', 'Présence enregistrée.');
    }

    public function storeAttendanceClock(Request $request)
    {
        $employee = auth()->user()->employee;
        abort_if(!$employee, 403, 'Votre compte n’est pas lié à un employé.');

        $validated = $request->validate([
            'action' => 'required|in:check_in,check_out',
        ]);

        $attendance = Attendance::firstOrNew([
            'employee_id' => $employee->id,
            'date'        => today(),
        ]);

        $time = now()->format('H:i');
        if ($validated['action'] === 'check_in') {
            $attendance->check_in = $time;
            $attendance->shift = $attendance->shift ?: 'morning';
            $attendance->status = $time > '08:00' ? 'late' : 'present';
        } else {
            $attendance->check_out = $time;
            $attendance->shift = $attendance->shift ?: 'morning';
            if (!$attendance->check_in) {
                $attendance->check_in = $time;
                $attendance->status = 'present';
            } elseif ($attendance->status === 'absent') {
                $attendance->status = 'present';
            }
        }

        $attendance->save();

        return redirect()->route('hr.clock')->with('success', 'Pointage enregistré : ' . ($validated['action'] === 'check_in' ? 'Entrée' : 'Sortie') . ' à ' . $time . '.');
    }

    public function sites()
    {
        $this->perm('hr.employees.view');
        $company = $this->cssCompany();
        $sites = Site::where('company_id', $company->id)->orderBy('name')->paginate(15);
        return view('hr.sites', compact('sites'));
    }

    public function storeSite(Request $request)
    {
        $this->perm('hr.employees.edit');
        $company = $this->cssCompany();
        $validated = $request->validate([
            'name' => 'required|string|max:150',
        ]);
        Site::create($validated + [
            'company_id' => $company->id,
            'type' => 'restaurant',
            'status' => 'active',
        ]);
        return redirect()->route('hr.sites')->with('success', 'Emplacement ajouté.');
    }

    public function updateSite(Request $request, Site $site)
    {
        $this->perm('hr.employees.edit');
        abort_unless((int) $site->company_id === (int) $this->cssCompany()->id, 404);
        $validated = $request->validate([
            'name' => 'required|string|max:150',
        ]);
        $site->update($validated);
        return redirect()->route('hr.sites')->with('success', 'Emplacement modifié.');
    }

    public function toggleActiveSite(Site $site)
    {
        $this->perm('hr.employees.edit');
        abort_unless((int) $site->company_id === (int) $this->cssCompany()->id, 404);
        $site->update(['status' => $site->status === 'active' ? 'inactive' : 'active']);
        return redirect()->route('hr.sites')->with('success', 'Emplacement ' . ($site->status === 'active' ? 'réactivé' : 'désactivé') . '.');
    }

    private function cssCompany(): Company
    {
        return Company::where('name', 'Catering Solution & Service')->firstOrFail();
    }

    public function jobTitles()
    {
        $this->perm('hr.job-titles.view');
        $jobTitles = JobTitle::withCount('employees')->orderBy('name')->paginate(15);
        return view('hr.job-titles', compact('jobTitles'));
    }

    public function storeJobTitle(Request $request)
    {
        $this->perm('hr.job-titles.create');
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'description' => 'nullable|string|max:1000',
        ]);
        JobTitle::create($validated);
        return redirect()->route('hr.job-titles')->with('success', 'Poste ajouté.');
    }

    public function updateJobTitle(Request $request, JobTitle $jobTitle)
    {
        $this->perm('hr.job-titles.edit');
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'description' => 'nullable|string|max:1000',
        ]);
        $jobTitle->update($validated);
        return redirect()->route('hr.job-titles')->with('success', 'Poste modifié.');
    }

    public function toggleActiveJobTitle(JobTitle $jobTitle)
    {
        $this->perm('hr.job-titles.edit');
        $jobTitle->update(['status' => $jobTitle->status === 'active' ? 'inactive' : 'active']);
        return redirect()->route('hr.job-titles')->with('success', 'Poste ' . ($jobTitle->status === 'active' ? 'réactivé' : 'désactivé') . '.');
    }

    public function advances()
    {
        $this->perm('hr.advances.view');
        $search = trim((string) request('q', ''));
        // Par défaut, les avances annulées sont masquées.
        $status = request('status', 'active');

        $advances = Advance::with('employee.jobTitle', 'canceller')
            ->when($status === 'active', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->when(array_key_exists($status, Advance::STATUS_LABELS), fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->whereHas('employee', fn ($q2) => $q2->search($search)))
            ->latest('date')->latest('id')
            ->paginate(20)->withQueryString();

        $cancelledCount = Advance::where('status', 'cancelled')->count();
        $employees = Employee::with('jobTitle')->where('status', 'active')
            ->orderBy('first_name')->orderBy('last_name')->orderBy('id')->get();

        return view('hr.advances', compact('advances', 'employees', 'search', 'status', 'cancelledCount'));
    }

    public function storeAdvance(Request $request)
    {
        $this->perm('hr.advances.request');
        $validated = $request->validate([
            'employee_id'           => 'required|exists:employees,id',
            'amount'                => 'required|numeric|min:1',
            'repayment_percentage'  => 'required|numeric|min:1|max:100',
            'date'                  => 'required|date',
        ]);
        $validated['status'] = 'pending';
        $validated['remaining_balance'] = $validated['amount'];
        Advance::create($validated);

        // Pas d'écriture comptable ni de retenue tant que l'avance n'est pas approuvée.
        return redirect()->route('hr.advances')->with('success',
            'Avance enregistrée, en attente d\'approbation. Elle ne sera ni versée en comptabilité ni retenue sur la paie avant d\'être approuvée.');
    }

    public function approveAdvance(Advance $advance)
    {
        $this->perm('hr.advances.approve');
        if ($advance->status !== 'pending') {
            return redirect()->back()->with('error', 'Cette avance a déjà été traitée.');
        }

        $message = \Illuminate\Support\Facades\DB::transaction(function () use ($advance) {
            $advance->update(['status' => 'approved']);

            // L'avance devient opérationnelle : sortie de caisse + écriture de versement.
            Transaction::firstOrCreate(
                ['module' => 'hr', 'reference' => 'ADV-' . $advance->id],
                ['type' => 'expense', 'amount' => $advance->amount, 'date' => $advance->date]
            );
            app(\App\Services\AccountingEntryService::class)->postAdvanceGiven($advance);

            // Fiche déjà générée mais pas encore payée, du mois de l'avance ou d'un mois suivant :
            // on y applique tout de suite la retenue (la génération saute les fiches existantes).
            $period  = $advance->date->year * 12 + $advance->date->month;
            $payroll = Payroll::where('employee_id', $advance->employee_id)
                ->where('status', 'pending')
                ->whereRaw('(year * 12 + month) >= ?', [$period])
                ->orderBy('year')->orderBy('month')
                ->lockForUpdate()
                ->first();
            if (!$payroll) {
                return 'Avance approuvée. Elle sera retenue sur la prochaine fiche de paie générée.';
            }

            $monthly = $this->applyAdvanceToPayroll($advance, $payroll);
            if ($monthly <= 0) {
                return 'Avance approuvée.';
            }

            return 'Avance approuvée et retenue de ' . number_format($monthly, 0, ',', ' ')
                . ' appliquée sur la fiche de paie de ' . str_pad($payroll->month, 2, '0', STR_PAD_LEFT) . '/' . $payroll->year . '.';
        });

        return redirect()->back()->with('success', $message);
    }

    /**
     * Fiche de paie générée avant l'approbation d'une avance : bouton « Appliquer la retenue ».
     * Applique les avances approuvées non soldées, datées au plus tard du mois de la fiche.
     */
    public function applyPayrollAdvances(Payroll $payroll)
    {
        $this->perm('hr.advances.approve');
        if ($payroll->status !== 'pending') {
            return back()->with('error', 'Fiche déjà payée : la retenue se fera sur la prochaine fiche.');
        }
        if ((float) $payroll->advance_deduction > 0) {
            return back()->with('error', 'Une retenue d\'avance est déjà appliquée sur cette fiche.');
        }

        $total = \Illuminate\Support\Facades\DB::transaction(function () use ($payroll) {
            $payroll = Payroll::lockForUpdate()->find($payroll->id);
            $sum = 0;
            foreach ($this->unappliedAdvances($payroll) as $advance) {
                $sum += $this->applyAdvanceToPayroll($advance, $payroll);
            }
            return $sum;
        });

        return back()->with('success', $total > 0
            ? 'Retenue d\'avance de ' . number_format($total, 0, ',', ' ') . ' MRU appliquée sur la fiche.'
            : 'Aucune avance à retenir sur cette fiche.');
    }

    /** Avances approuvées non soldées, datées au plus tard du mois de la fiche. */
    private function unappliedAdvances(Payroll $payroll)
    {
        $end = \Carbon\Carbon::createFromDate($payroll->year, $payroll->month, 1)->endOfMonth();
        return Advance::where('employee_id', $payroll->employee_id)
            ->where('status', 'approved')
            ->where('remaining_balance', '>', 0)
            ->whereDate('date', '<=', $end)
            ->orderBy('date')
            ->get();
    }

    /** Retient la mensualité d'une avance sur une fiche (non payée) et recalcule le net. */
    private function applyAdvanceToPayroll(Advance $advance, Payroll $payroll): float
    {
        $monthly = $advance->monthlyDeductionFor((float) $payroll->base_salary);
        if ($monthly <= 0) {
            return 0;
        }

        $newRemaining = round((float) $advance->remaining_balance - $monthly, 2);
        $advance->update([
            'remaining_balance' => max(0, $newRemaining),
            'status'            => $newRemaining <= 0 ? 'completed' : 'approved',
        ]);

        $advanceDeduction = round((float) $payroll->advance_deduction + $monthly, 2);
        $payroll->update([
            'advance_deduction' => $advanceDeduction,
            'net_salary'        => $payroll->computeNet($advanceDeduction),
        ]);

        // Trace la retenue sur cette fiche précise : permet d'annuler l'avance plus tard.
        $advance->deductions()->create(['payroll_id' => $payroll->id, 'amount' => $monthly]);

        return $monthly;
    }


    /** Seul le super-admin peut annuler une avance déjà approuvée. */
    public static function canCancelApprovedAdvance(): bool
    {
        return (bool) auth()->user()?->hasRole('super-admin');
    }

    /**
     * Annulation d'une avance.
     *  - En attente : responsable RH (hr.advances.approve), motif facultatif.
     *  - Approuvée / soldée : super-admin uniquement, motif obligatoire.
     *    Les retenues posées sur des fiches NON payées sont restituées ; ce qui a déjà été
     *    retenu sur des fiches payées reste acquis (argent réellement prélevé). Le reste de
     *    l'avance est contre-passé en comptabilité et n'est plus retenu sur la paie.
     */
    public function cancelAdvance(Request $request, Advance $advance)
    {
        $this->perm('hr.advances.approve');

        $isApproved = in_array($advance->status, ['approved', 'completed'], true);
        if ($isApproved && !self::canCancelApprovedAdvance()) {
            return back()->with('error', 'Une avance approuvée ne peut être annulée que par le super-admin.');
        }

        $data = $request->validate([
            'cancel_reason' => ($isApproved ? 'required' : 'nullable') . '|string|max:255',
        ], ['cancel_reason.required' => 'Le motif est obligatoire pour annuler une avance approuvée.']);

        try {
            [$restored, $kept, $reversed] = \Illuminate\Support\Facades\DB::transaction(function () use ($advance, $data) {
                $advance = Advance::lockForUpdate()->findOrFail($advance->id);
                if (!in_array($advance->status, ['pending', 'approved', 'completed'], true)) {
                    throw new \DomainException('Cette avance est déjà annulée.');
                }

                $restored = 0.0;   // retenues rendues sur des fiches non payées
                $keptPaid = 0.0;   // retenues déjà prélevées sur des fiches payées (acquises)

                foreach ($advance->deductions()->get() as $deduction) {
                    $payroll = Payroll::lockForUpdate()->find($deduction->payroll_id);
                    if ($payroll && $payroll->status === 'paid') {
                        $keptPaid += (float) $deduction->amount;
                        continue;
                    }
                    if ($payroll) {
                        $advanceDeduction = max(0, round((float) $payroll->advance_deduction - (float) $deduction->amount, 2));
                        $payroll->update([
                            'advance_deduction' => $advanceDeduction,
                            'net_salary'        => $payroll->computeNet($advanceDeduction),
                        ]);
                        $restored += (float) $deduction->amount;
                    }
                    $deduction->delete();
                }

                // Retenues antérieures au suivi détaillé : considérées comme déjà prélevées.
                $tracked  = $restored + $keptPaid;
                $untraced = max(0, round((float) $advance->amount - (float) $advance->remaining_balance - $tracked, 2));
                $keptPaid = round($keptPaid + $untraced, 2);

                // Montant de l'avance qui n'est plus dû par le salarié → contre-passé.
                $reversed = max(0, round((float) $advance->amount - $keptPaid, 2));

                $advance->update([
                    'status'            => 'cancelled',
                    'remaining_balance' => 0,
                    'cancelled_at'      => now(),
                    'cancelled_by'      => auth()->id(),
                    'cancel_reason'     => $data['cancel_reason'] ?? null,
                ]);

                if ($keptPaid <= 0) {
                    // Rien n'a été prélevé : l'avance disparaît complètement.
                    Transaction::where('module', 'hr')->where('reference', 'ADV-' . $advance->id)->delete();
                } else {
                    // Une partie a déjà été remboursée : la sortie retenue se limite à cette partie.
                    Transaction::where('module', 'hr')->where('reference', 'ADV-' . $advance->id)
                        ->update(['amount' => $keptPaid]);
                }
                if ($reversed > 0) {
                    app(\App\Services\AccountingEntryService::class)->postAdvanceCancelled($advance, $reversed);
                }

                return [$restored, $keptPaid, $reversed];
            });
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $fmt = fn ($n) => number_format($n, 0, ',', ' ');
        $message = 'Avance annulée : elle n\'est plus retenue sur la paie ni comptabilisée.';
        if ($restored > 0) {
            $message .= ' Retenue de ' . $fmt($restored) . ' MRU rendue sur la fiche non payée.';
        }
        if ($kept > 0) {
            $message .= ' ' . $fmt($kept) . ' MRU déjà retenus sur des fiches payées restent acquis ; '
                . $fmt($reversed) . ' MRU annulés en comptabilité.';
        }

        return back()->with('success', $message);
    }
}

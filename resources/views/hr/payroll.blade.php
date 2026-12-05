@extends('layouts.hr')
@section('title', 'Paie')

@section('content')
<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Fiches de paie</h1>
        <p class="text-gray-500 text-sm mt-1">
            {{ \Carbon\Carbon::createFromDate($year, $month, 1)->translatedFormat('F Y') }}
        </p>
    </div>

    <div class="flex items-center gap-3">
        {{-- Generate payroll --}}
        @can('hr.payroll.generate')
        <form method="POST" action="{{ route('hr.payroll.generate') }}"
              onsubmit="return confirm('Générer les fiches de paie pour ce mois ?')">
            @csrf
            <input type="hidden" name="month" value="{{ $month }}">
            <input type="hidden" name="year" value="{{ $year }}">
            <button type="submit" class="bg-teal-600 hover:bg-teal-700 text-white px-4 py-2 rounded-lg text-sm font-medium flex items-center gap-2">
                <i class="fas fa-cogs"></i> Générer paie
            </button>
        </form>
        @endcan
    </div>
</div>

{{-- FILTRES --}}
<form method="GET" class="bg-white rounded-xl shadow p-4 mb-6 grid grid-cols-2 md:grid-cols-6 gap-4 items-end">
    <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Mois</label>
        <select name="month" class="w-full border rounded-lg px-3 py-2 text-sm focus:outline-none">
            @for($m=1;$m<=12;$m++)
            <option value="{{ $m }}" {{ $m==$month?'selected':'' }}>{{ \Carbon\Carbon::createFromDate(null,$m,1)->translatedFormat('F') }}</option>
            @endfor
        </select>
    </div>
    <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Année</label>
        <input name="year" type="number" value="{{ $year }}" class="w-full border rounded-lg px-3 py-2 text-sm">
    </div>
    <div class="md:col-span-2">
        <label class="block text-xs font-medium text-gray-600 mb-1">Rechercher un employé</label>
        <input type="search" name="q" value="{{ $search }}" placeholder="Nom, prénom, téléphone ou #N°"
               class="w-full border rounded-lg px-3 py-2 text-sm">
    </div>
    <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Poste</label>
        <select name="job_title_id" class="w-full border rounded-lg px-3 py-2 text-sm">
            <option value="">Tous les postes</option>
            @foreach($jobTitles as $jt)
                <option value="{{ $jt->id }}" {{ (string) $jobTitleId === (string) $jt->id ? 'selected' : '' }}>{{ $jt->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="flex gap-2">
        <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg text-sm font-medium">
            <i class="fas fa-search mr-1"></i> Afficher
        </button>
        @if($jobTitleId || $search !== '')
        <a href="{{ route('hr.payroll') }}?month={{ $month }}&year={{ $year }}" class="border rounded-lg px-4 py-2 text-sm text-gray-600 hover:bg-gray-50">
            Réinitialiser
        </a>
        @endif
    </div>
</form>

@if($errors->any())
<div class="mb-4 bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm" role="alert">
    <p class="font-semibold">Vérifiez les informations saisies :</p>
    <ul class="list-disc ml-5 mt-1">
        @foreach($errors->all() as $error)
        <li>{{ $error }}</li>
        @endforeach
    </ul>
</div>
@endif

{{-- Summary bar (calculé sur l'ensemble filtré, pas seulement la page affichée) --}}
@php $paidGap = round((float) $totalNetOfPaid - (float) $totalPaid, 2); @endphp
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-5">
    <div class="bg-indigo-50 rounded-xl p-4 border border-indigo-100">
        <p class="text-xs text-indigo-500 font-medium">Masse salariale nette (dû)</p>
        <p class="text-2xl font-bold text-indigo-700 mt-1">{{ number_format($totalNet,0,',',' ') }} MRU</p>
        <p class="text-[11px] text-indigo-400 mt-1">Somme des nets théoriques des fiches</p>
    </div>
    <div class="bg-emerald-50 rounded-xl p-4 border border-emerald-100">
        <p class="text-xs text-emerald-600 font-medium">Salaires réellement versés</p>
        <p class="text-2xl font-bold text-emerald-700 mt-1">{{ number_format($totalPaid,0,',',' ') }} MRU</p>
        <p class="text-[11px] mt-1 {{ $paidGap != 0 ? 'text-red-600 font-semibold' : 'text-emerald-500' }}">
            @if($paidGap > 0)
                {{ number_format($paidGap,0,',',' ') }} MRU de moins que le net des fiches payées
            @elseif($paidGap < 0)
                {{ number_format(-$paidGap,0,',',' ') }} MRU de plus que le net des fiches payées
            @else
                Conforme au net des fiches payées
            @endif
        </p>
    </div>
    <div class="bg-green-50 rounded-xl p-4 border border-green-100">
        <p class="text-xs text-green-600 font-medium">Fiches payées</p>
        <p class="text-2xl font-bold text-green-700 mt-1">{{ $paidCount }}</p>
    </div>
    <div class="bg-amber-50 rounded-xl p-4 border border-amber-100">
        <p class="text-xs text-amber-600 font-medium">En attente</p>
        <p class="text-2xl font-bold text-amber-700 mt-1">{{ $pendCount }}</p>
    </div>
</div>

{{-- Employés actifs sans fiche ce mois (ex. ajoutés après la génération de la paie) --}}
@if($missingEmployees->isNotEmpty())
<section class="bg-amber-50 border border-amber-200 rounded-xl p-5 mb-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="font-bold text-amber-800">
                <i class="fas fa-user-clock mr-1"></i>
                {{ $missingEmployees->count() }} employé(s) actif(s) sans fiche de paie pour {{ \Carbon\Carbon::createFromDate($year, $month, 1)->translatedFormat('F Y') }}
            </h2>
            <p class="text-sm text-amber-700 mt-1">Ils ont probablement été ajoutés après la génération de la paie. Générez leur fiche pour qu'ils apparaissent ci-dessous.</p>
        </div>
        @can('hr.payroll.generate')
        <form method="POST" action="{{ route('hr.payroll.generate') }}"
              onsubmit="return confirm('Générer les fiches manquantes pour ce mois ?')">
            @csrf
            <input type="hidden" name="month" value="{{ $month }}">
            <input type="hidden" name="year" value="{{ $year }}">
            <button type="submit" class="bg-amber-600 hover:bg-amber-700 text-white px-4 py-2 rounded-lg text-sm font-medium">
                <i class="fas fa-cogs mr-1"></i> Générer les fiches manquantes
            </button>
        </form>
        @endcan
    </div>
    <div class="mt-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-2">
        @foreach($missingEmployees as $me)
        <div class="bg-white rounded-lg border border-amber-100 px-3 py-2 flex items-center justify-between gap-2">
            <div class="min-w-0">
                <p class="font-medium text-gray-800 text-sm truncate">{{ $me->full_name }} <span class="text-xs text-gray-400">#{{ $me->id }}</span></p>
                <p class="text-xs text-gray-500 truncate">{{ $me->jobTitle->name ?? '—' }}{{ $me->phone ? ' · '.$me->phone : '' }}</p>
            </div>
            @can('hr.payroll.generate')
            <form method="POST" action="{{ route('hr.payroll.generate') }}">
                @csrf
                <input type="hidden" name="month" value="{{ $month }}">
                <input type="hidden" name="year" value="{{ $year }}">
                <input type="hidden" name="employee_id" value="{{ $me->id }}">
                <button type="submit" class="text-xs bg-amber-100 hover:bg-amber-200 text-amber-800 px-2 py-1 rounded-lg whitespace-nowrap">
                    Générer sa fiche
                </button>
            </form>
            @endcan
        </div>
        @endforeach
    </div>
</section>
@endif

{{-- Fiches non payées dont le salaire ne correspond plus au salaire actuel de l'employé --}}
@if($outdatedPayrolls->isNotEmpty())
<section class="bg-sky-50 border border-sky-200 rounded-xl p-5 mb-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="font-bold text-sky-800">
                <i class="fas fa-rotate mr-1"></i>
                {{ $outdatedPayrolls->count() }} fiche(s) non payée(s) avec un salaire différent du salaire actuel de l'employé
            </h2>
            <p class="text-sm text-sky-700 mt-1">Le salaire a été saisi ou modifié après la génération de la paie. Mettez à jour pour reprendre le salaire actuel.</p>
        </div>
        @can('hr.payroll.generate')
        <form method="POST" action="{{ route('hr.payroll.sync-salaries') }}"
              onsubmit="return confirm('Reprendre le salaire actuel des employés sur ces fiches non payées ?')">
            @csrf
            <input type="hidden" name="month" value="{{ $month }}">
            <input type="hidden" name="year" value="{{ $year }}">
            <button type="submit" class="bg-sky-600 hover:bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-medium">
                <i class="fas fa-rotate mr-1"></i> Mettre à jour les salaires
            </button>
        </form>
        @endcan
    </div>
    <div class="mt-3 flex flex-wrap gap-2 text-xs">
        @foreach($outdatedPayrolls as $op)
        <span class="bg-white border border-sky-100 rounded-lg px-2 py-1">
            {{ $op->employee->full_name }} #{{ $op->employee_id }} :
            <span class="line-through text-gray-400">{{ number_format($op->base_salary,0,',',' ') }}</span>
            → <strong>{{ number_format($op->employee->salary_base ?? $op->employee->jobTitle->base_salary ?? 0,0,',',' ') }}</strong>
        </span>
        @endforeach
    </div>
</section>
@endif

@can('hr.payroll.generate')
<section class="bg-white rounded-xl shadow p-5 mb-6">
    <h2 class="text-lg font-bold text-gray-800">Saisir un bonus ou une déduction</h2>
    <p class="text-sm text-gray-500 mt-1 mb-4">
        Les montants enregistrés pour {{ \Carbon\Carbon::createFromDate($year, $month, 1)->translatedFormat('F Y') }} seront repris à la génération de la paie.
        Calcul net : montant non négatif = salaire de base + bonus − déductions − remboursements d’avances.
    </p>
    <form method="POST" action="{{ route('hr.payroll.adjustments.store') }}" class="grid grid-cols-1 md:grid-cols-6 gap-3 items-end">
        @csrf
        <input type="hidden" name="month" value="{{ $month }}">
        <input type="hidden" name="year" value="{{ $year }}">
        <div class="md:col-span-2">
            <label for="adjustment_employee" class="block text-xs font-medium text-gray-600 mb-1">Employé *</label>
            <select id="adjustment_employee" name="employee_id" required class="w-full border rounded-lg px-3 py-2 text-sm">
                <option value="">Choisir un employé</option>
                @foreach($employees as $employee)
                <option value="{{ $employee->id }}" {{ old('employee_id') == $employee->id ? 'selected' : '' }}>{{ $employee->select_label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="adjustment_type" class="block text-xs font-medium text-gray-600 mb-1">Type *</label>
            <select id="adjustment_type" name="type" required class="w-full border rounded-lg px-3 py-2 text-sm">
                <option value="">Choisir</option>
                <option value="bonus" {{ old('type') === 'bonus' ? 'selected' : '' }}>Bonus</option>
                <option value="deduction" {{ old('type') === 'deduction' ? 'selected' : '' }}>Déduction</option>
            </select>
        </div>
        <div>
            <label for="adjustment_amount" class="block text-xs font-medium text-gray-600 mb-1">Montant (MRU) *</label>
            <input id="adjustment_amount" name="amount" type="number" min="0.01" max="99999999.99" step="0.01" required value="{{ old('amount') }}" class="w-full border rounded-lg px-3 py-2 text-sm">
        </div>
        <div>
            <label for="adjustment_date" class="block text-xs font-medium text-gray-600 mb-1">Date *</label>
            <input id="adjustment_date" name="date" type="date" required min="{{ \Carbon\Carbon::createFromDate($year, $month, 1)->startOfMonth()->toDateString() }}" max="{{ \Carbon\Carbon::createFromDate($year, $month, 1)->endOfMonth()->toDateString() }}" value="{{ old('date') }}" class="w-full border rounded-lg px-3 py-2 text-sm">
        </div>
        <div class="md:col-span-4">
            <label for="adjustment_reason" class="block text-xs font-medium text-gray-600 mb-1">Motif *</label>
            <input id="adjustment_reason" name="reason" type="text" maxlength="255" required value="{{ old('reason') }}" placeholder="Motif de l’ajustement" class="w-full border rounded-lg px-3 py-2 text-sm">
        </div>
        <div class="md:col-span-2 flex justify-end">
            <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg text-sm font-medium">
                <i class="fas fa-plus mr-1"></i> Enregistrer l’ajustement
            </button>
        </div>
    </form>
    @if($employees->isEmpty())
    <p class="mt-3 text-sm text-amber-700">Aucun employé actif disponible pour la saisie.</p>
    @endif
</section>
@endcan

<div class="bg-white rounded-xl shadow overflow-hidden">
    <div class="px-5 py-3 border-b flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-bold text-gray-800">
            {{ $payrolls->total() }} fiche(s) de paie
            @if($payrolls->lastPage() > 1)
            <span class="text-sm font-normal text-gray-500">— affichage {{ $payrolls->firstItem() }} à {{ $payrolls->lastItem() }}, page {{ $payrolls->currentPage() }}/{{ $payrolls->lastPage() }}</span>
            @endif
        </h2>
        <p class="text-xs text-gray-400">Triées par prénom. Utilisez « Rechercher » pour trouver un employé.</p>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-600 text-xs uppercase border-b">
                <tr>
                    <th class="px-4 py-3 text-left">Employé</th>
                    <th class="px-4 py-3 text-right">Salaire base</th>
                    <th class="px-4 py-3 text-right">Bonus</th>
                    <th class="px-4 py-3 text-right">Déductions</th>
                    <th class="px-4 py-3 text-right">Avances</th>
                    <th class="px-4 py-3 text-right">Net à payer</th>
                    <th class="px-4 py-3 text-right">Réellement versé</th>
                    <th class="px-4 py-3 text-center">Statut</th>
                    <th class="px-4 py-3 text-center">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($payrolls as $p)
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3">
                        <p class="font-medium text-gray-800">{{ $p->employee->full_name ?? '—' }} <span class="text-xs text-gray-400 font-normal">#{{ $p->employee_id }}</span></p>
                        <p class="text-xs text-gray-400">{{ $p->employee->jobTitle->name ?? '' }}{{ $p->employee?->phone ? ' · '.$p->employee->phone : '' }}</p>
                    </td>
                    <td class="px-4 py-3 text-right font-mono {{ (float) $p->base_salary <= 0 ? 'text-red-600 font-bold' : 'text-gray-700' }}">
                        {{ number_format($p->base_salary,0,',',' ') }}
                        @if((float) $p->base_salary <= 0)
                        <p class="text-[11px] font-sans font-normal">Salaire non renseigné</p>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-right text-green-600 font-mono">+{{ number_format($p->bonus,0,',',' ') }}</td>
                    <td class="px-4 py-3 text-right text-red-500 font-mono">-{{ number_format($p->deduction,0,',',' ') }}</td>
                    <td class="px-4 py-3 text-right text-orange-500 font-mono">-{{ number_format($p->advance_deduction,0,',',' ') }}</td>
                    <td class="px-4 py-3 text-right font-bold text-indigo-700 font-mono">{{ number_format($p->net_salary,0,',',' ') }} MRU</td>
                    <td class="px-4 py-3 text-right font-mono">
                        @if($p->status === 'paid' && $p->amount_paid !== null)
                            @php $gap = round((float) $p->net_salary - (float) $p->amount_paid, 2); @endphp
                            <span class="font-bold text-emerald-700">{{ number_format($p->amount_paid,0,',',' ') }} MRU</span>
                            @if($gap != 0)
                            <p class="text-xs {{ $gap > 0 ? 'text-red-600' : 'text-amber-600' }}">
                                {{ $gap > 0 ? 'Reste dû : ' : 'En plus : ' }}{{ number_format(abs($gap),0,',',' ') }}
                            </p>
                            @endif
                        @else
                            <span class="text-gray-300">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-center">
                        <span class="inline-block text-xs px-2 py-0.5 rounded-full font-medium
                            {{ $p->status === 'paid' ? 'bg-green-100 text-green-700' : 'bg-amber-100 text-amber-700' }}">
                            {{ $p->status === 'paid' ? 'Payé' : 'En attente' }}
                        </span>
                        @if($p->paid_at)
                        <p class="text-xs text-gray-400 mt-0.5">{{ $p->paid_at->format('d/m/Y') }}</p>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-center">
                        <div class="flex items-center justify-center gap-2 flex-wrap">
                            @if($p->status === 'pending')
                            @can('hr.payroll.mark-paid')
                            <button type="button" onclick='openPayModal({{ $p->id }}, @json($p->employee->full_name ?? ""), {{ (float) $p->net_salary }}, {{ $p->status === "paid" ? "true" : "false" }})'
                                    class="text-xs bg-green-500 hover:bg-green-600 text-white px-3 py-1 rounded-lg">
                                Marquer payé
                            </button>
                            @endcan
                            @elseif($p->paymentType)
                            <p class="text-xs text-gray-400 mt-0.5">{{ $p->paymentType->name }}</p>
                            @else
                            @can('hr.payroll.mark-paid')
                            <button type="button" onclick='openPayModal({{ $p->id }}, @json($p->employee->full_name ?? ""), {{ (float) $p->net_salary }}, {{ $p->status === "paid" ? "true" : "false" }})'
                                    class="text-xs bg-amber-100 hover:bg-amber-200 text-amber-700 px-3 py-1 rounded-lg" title="Mode de paiement non renseigné — absent de la comptabilité">
                                <i class="fas fa-triangle-exclamation mr-1"></i>Renseigner le paiement
                            </button>
                            @else
                            <span class="text-gray-300 text-xs">—</span>
                            @endcan
                            @endif
                            <a href="{{ route('hr.payroll.payslip', $p) }}" target="_blank" title="Fiche de paie"
                               class="text-xs bg-indigo-50 hover:bg-indigo-100 text-indigo-600 px-2 py-1 rounded-lg">
                                <i class="fas fa-file-pdf"></i>
                            </a>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="9" class="text-center py-10 text-gray-400">Aucune fiche de paie trouvée. Cliquez sur "Générer paie".</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="px-4 py-3 border-t">{{ $payrolls->links() }}</div>
</div>

<section class="bg-white rounded-xl shadow overflow-hidden mt-6">
    <div class="px-5 py-4 border-b">
        <h2 class="font-bold text-gray-800">Historique des ajustements — {{ \Carbon\Carbon::createFromDate($year, $month, 1)->translatedFormat('F Y') }}</h2>
        <p class="text-xs text-gray-500 mt-1">Les 50 ajustements les plus récents pour cette période.</p>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-600 text-xs uppercase border-b">
                <tr>
                    <th class="px-4 py-3 text-left">Date</th>
                    <th class="px-4 py-3 text-left">Employé</th>
                    <th class="px-4 py-3 text-left">Type</th>
                    <th class="px-4 py-3 text-left">Motif</th>
                    <th class="px-4 py-3 text-right">Montant</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($adjustments as $adjustment)
                <tr>
                    <td class="px-4 py-3">{{ $adjustment->date->format('d/m/Y') }}</td>
                    <td class="px-4 py-3">{{ $adjustment->employee->full_name ?? '—' }}</td>
                    <td class="px-4 py-3">
                        <span class="{{ $adjustment->type === 'bonus' ? 'text-green-700' : 'text-red-600' }}">
                            {{ $adjustment->type === 'bonus' ? 'Bonus' : 'Déduction' }}
                        </span>
                    </td>
                    <td class="px-4 py-3">{{ $adjustment->reason }}</td>
                    <td class="px-4 py-3 text-right font-mono {{ $adjustment->type === 'bonus' ? 'text-green-700' : 'text-red-600' }}">
                        {{ $adjustment->type === 'bonus' ? '+' : '−' }}{{ number_format($adjustment->amount, 2, ',', ' ') }} MRU
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center py-8 text-gray-400">Aucun ajustement pour cette période.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

{{-- MODAL PAIEMENT --}}
<div id="modalPay" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-sm">
        <div class="flex items-center justify-between px-6 py-4 border-b">
            <h3 class="font-bold text-gray-800">Marquer la paie comme payée</h3>
            <button type="button" onclick="document.getElementById('modalPay').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="payForm" method="POST" class="p-6 space-y-4">
            @csrf
            <p class="text-sm text-gray-600">
                Employé : <span id="payEmployeeName" class="font-medium text-gray-800"></span><br>
                Net à payer : <span id="payAmount" class="font-bold text-indigo-700"></span> MRU
            </p>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Mode de paiement *</label>
                <select name="payment_type_id" required class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-green-400">
                    <option value="">-- Choisir --</option>
                    @foreach($paymentTypes as $pt)
                    <option value="{{ $pt->id }}">{{ $pt->name }}</option>
                    @endforeach
                </select>
            </div>
            <div id="payAmountWrap">
                <label class="block text-xs font-medium text-gray-600 mb-1">Montant réellement versé (MRU) *</label>
                <input id="payAmountPaid" name="amount_paid" type="number" min="0" step="0.01" required
                       oninput="updatePayGap()"
                       class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-green-400">
                <p id="payGap" class="text-xs mt-1 text-gray-400">Par défaut : le net à payer. Modifiez si le salarié a reçu un autre montant.</p>
            </div>
            <div class="flex justify-end gap-3 pt-2">
                <button type="button" onclick="document.getElementById('modalPay').classList.add('hidden')"
                        class="px-4 py-2 text-sm border rounded-lg text-gray-600 hover:bg-gray-50">Annuler</button>
                <button type="submit" class="px-4 py-2 text-sm bg-green-600 hover:bg-green-700 text-white rounded-lg font-medium">Confirmer le paiement</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
let payNet = 0;
const fmtMru = n => Math.round(n).toLocaleString('fr-FR');
function openPayModal(payrollId, employeeName, net, alreadyPaid) {
    payNet = Number(net) || 0;
    document.getElementById('payForm').action = '/hr/payroll/' + payrollId + '/paid';
    document.getElementById('payEmployeeName').textContent = employeeName;
    document.getElementById('payAmount').textContent = fmtMru(payNet);
    // Fiche déjà payée (mode de paiement à compléter) : le montant versé est déjà connu.
    const wrap = document.getElementById('payAmountWrap'), input = document.getElementById('payAmountPaid');
    wrap.classList.toggle('hidden', !!alreadyPaid);
    input.disabled = !!alreadyPaid;
    input.value = payNet;
    updatePayGap();
    document.getElementById('modalPay').classList.remove('hidden');
}
function updatePayGap() {
    const paid = Number(document.getElementById('payAmountPaid').value) || 0;
    const gap = Math.round((payNet - paid) * 100) / 100, el = document.getElementById('payGap');
    if (gap > 0)      { el.textContent = 'Reste dû au salarié : ' + fmtMru(gap) + ' MRU'; el.className = 'text-xs mt-1 text-red-600 font-semibold'; }
    else if (gap < 0) { el.textContent = 'Versé en plus du net : ' + fmtMru(-gap) + ' MRU'; el.className = 'text-xs mt-1 text-amber-600 font-semibold'; }
    else              { el.textContent = 'Conforme au net à payer.'; el.className = 'text-xs mt-1 text-emerald-600'; }
}
</script>
@endpush
@endsection

@extends('layouts.hr')
@section('title', 'Avances sur salaire')

@section('content')
<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Avances sur salaire</h1>
        <p class="text-gray-500 text-sm mt-1">
            {{ $advances->total() }} avance(s) affichée(s)
            @if($status === 'active' && $cancelledCount > 0)
            · <a href="{{ route('hr.advances', ['status' => 'cancelled']) }}" class="text-violet-600 hover:underline">{{ $cancelledCount }} annulée(s) masquée(s)</a>
            @endif
        </p>
    </div>
    @can('hr.advances.request')
    <button onclick="document.getElementById('modalAdd').classList.remove('hidden')"
            class="bg-violet-600 hover:bg-violet-700 text-white px-4 py-2 rounded-lg text-sm font-medium flex items-center gap-2">
        <i class="fas fa-plus"></i> Nouvelle avance
    </button>
    @endcan
</div>

<div class="bg-violet-50 border border-violet-100 text-violet-800 rounded-xl px-4 py-3 text-sm mb-4">
    <i class="fas fa-circle-info mr-1"></i>
    Une avance n'est <strong>opérationnelle qu'après approbation</strong> : avant, elle n'est ni comptabilisée ni retenue sur la paie.
    Une avance en attente n'apparaît ni dans la paie ni sur les fiches imprimées ; elle peut être annulée.
    Une fois <strong>approuvée</strong>, seul le super-admin peut l'annuler, avec un motif.
</div>

{{-- FILTRES --}}
<form method="GET" class="bg-white rounded-xl shadow p-4 mb-6 grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
    <div class="md:col-span-2">
        <label class="block text-xs font-medium text-gray-600 mb-1">Rechercher un employé</label>
        <input type="search" name="q" value="{{ $search }}" placeholder="Nom, prénom, téléphone ou #N°"
               class="w-full border rounded-lg px-3 py-2 text-sm">
    </div>
    <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Statut</label>
        <select name="status" class="w-full border rounded-lg px-3 py-2 text-sm">
            <option value="active" {{ $status === 'active' ? 'selected' : '' }}>Toutes sauf annulées</option>
            <option value="all" {{ $status === 'all' ? 'selected' : '' }}>Toutes (y compris annulées)</option>
            @foreach(\App\Models\Advance::STATUS_LABELS as $key => $label)
                @continue($key === 'deducted')
                <option value="{{ $key }}" {{ $status === $key ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="flex gap-2">
        <button type="submit" class="bg-violet-600 hover:bg-violet-700 text-white px-4 py-2 rounded-lg text-sm font-medium">
            <i class="fas fa-search mr-1"></i> Rechercher
        </button>
        @if($search !== '' || $status !== 'active')
        <a href="{{ route('hr.advances') }}" class="border rounded-lg px-4 py-2 text-sm text-gray-600 hover:bg-gray-50">Réinitialiser</a>
        @endif
    </div>
</form>

<div class="bg-white rounded-xl shadow overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-600 text-xs uppercase border-b">
                <tr>
                    <th class="px-4 py-3 text-left">Employé</th>
                    <th class="px-4 py-3 text-right">Montant total</th>
                    <th class="px-4 py-3 text-right">Reste à rembourser</th>
                    <th class="px-4 py-3 text-center">% mensuel</th>
                    <th class="px-4 py-3 text-center">Date</th>
                    <th class="px-4 py-3 text-center">Statut</th>
                    <th class="px-4 py-3 text-center">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($advances as $adv)
                @php
                    $statusClass = [
                        'pending'   => 'bg-amber-100 text-amber-700',
                        'approved'  => 'bg-blue-100 text-blue-700',
                        'deducted'  => 'bg-gray-100 text-gray-500',
                        'completed' => 'bg-emerald-100 text-emerald-700',
                        'cancelled' => 'bg-red-100 text-red-600',
                    ][$adv->status] ?? '';
                    $statusLabel = \App\Models\Advance::STATUS_LABELS[$adv->status] ?? $adv->status;
                    $isCancelled = $adv->status === 'cancelled';
                @endphp
                <tr class="hover:bg-gray-50 {{ $isCancelled ? 'opacity-60' : '' }}">
                    <td class="px-4 py-3">
                        <p class="font-medium text-gray-800">
                            {{ $adv->employee->full_name ?? '—' }}
                            <span class="text-xs text-gray-400 font-normal">#{{ $adv->employee_id }}</span>
                        </p>
                        <p class="text-xs text-gray-400">{{ $adv->employee->jobTitle->name ?? '' }}{{ $adv->employee?->phone ? ' · '.$adv->employee->phone : '' }}</p>
                    </td>
                    <td class="px-4 py-3 text-right font-bold font-mono {{ $isCancelled ? 'line-through text-gray-400' : 'text-violet-700' }}">
                        {{ number_format($adv->amount,0,',',' ') }} MRU
                    </td>
                    <td class="px-4 py-3 text-right font-mono {{ $adv->remaining_balance > 0 ? 'text-red-600 font-bold' : 'text-gray-400' }}">
                        {{ $isCancelled ? '—' : number_format($adv->remaining_balance,0,',',' ').' MRU' }}
                    </td>
                    <td class="px-4 py-3 text-center text-gray-600">{{ rtrim(rtrim(number_format($adv->repayment_percentage,2),'0'),'.') }}%</td>
                    <td class="px-4 py-3 text-center text-gray-600">{{ $adv->date->format('d/m/Y') }}</td>
                    <td class="px-4 py-3 text-center">
                        <span class="inline-block text-xs px-2 py-0.5 rounded-full font-medium {{ $statusClass }}">{{ $statusLabel }}</span>
                        @if($isCancelled)
                        <p class="text-[11px] text-gray-400 mt-1">
                            le {{ $adv->cancelled_at?->format('d/m/Y') }}{{ $adv->canceller ? ' par '.$adv->canceller->name : '' }}
                            @if($adv->cancel_reason)<br><span class="italic">« {{ $adv->cancel_reason }} »</span>@endif
                        </p>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-center">
                        <div class="flex items-center justify-center gap-2">
                            @can('hr.advances.approve')
                                @if($adv->status === 'pending')
                                <form method="POST" action="{{ route('hr.advances.approve', $adv) }}" class="inline"
                                      onsubmit="return confirm('Approuver cette avance ? Elle sera comptabilisée et retenue sur la paie. Seul le super-admin pourra ensuite l\'annuler.')">
                                    @csrf
                                    <button type="submit" class="text-xs bg-blue-500 hover:bg-blue-600 text-white px-3 py-1 rounded-lg">Approuver</button>
                                </form>
                                @endif
                                @php
                                    $approvedAdv = in_array($adv->status, ['approved', 'completed'], true);
                                    $canCancel = $adv->status === 'pending'
                                        || ($approvedAdv && \App\Http\Controllers\HRController::canCancelApprovedAdvance());
                                @endphp
                                @if($canCancel)
                                <form method="POST" action="{{ route('hr.advances.cancel', $adv) }}" class="inline"
                                      onsubmit="return askCancelReason(this, {{ $approvedAdv ? 'true' : 'false' }})">
                                    @csrf
                                    <input type="hidden" name="cancel_reason">
                                    <button type="submit" class="text-xs bg-red-50 hover:bg-red-100 text-red-600 px-3 py-1 rounded-lg"
                                            title="{{ $approvedAdv ? 'Annulation réservée au super-admin' : '' }}">
                                        <i class="fas fa-ban mr-1"></i>Annuler
                                    </button>
                                </form>
                                @endif
                            @endcan
                            @if($isCancelled || in_array($adv->status, ['deducted'], true))
                            <span class="text-gray-300 text-xs">—</span>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="text-center py-10 text-gray-400">Aucune avance trouvée.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="px-4 py-3 border-t">{{ $advances->links() }}</div>
</div>

{{-- MODAL ADD --}}
<div id="modalAdd" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-md">
        <div class="flex items-center justify-between px-6 py-4 border-b">
            <h3 class="font-bold text-gray-800">Nouvelle avance</h3>
            <button onclick="document.getElementById('modalAdd').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('hr.advances.store') }}" class="p-6 space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Employé * <span class="text-gray-400 font-normal">(tapez un nom, un téléphone ou #N°)</span></label>
                <select name="employee_id" required class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-violet-400" style="width:100%">
                    <option value="">-- Choisir --</option>
                    @foreach($employees as $emp)
                    <option value="{{ $emp->id }}">{{ $emp->select_label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Montant total (MRU) *</label>
                <input name="amount" type="number" min="1" step="0.01" required
                       class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-violet-400">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Remboursement mensuel (% du salaire) *</label>
                <input name="repayment_percentage" type="number" min="1" max="100" step="0.01" value="20" required
                       class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-violet-400">
                <p class="text-xs text-gray-400 mt-1">Ce pourcentage du salaire sera déduit chaque mois jusqu'au remboursement complet, une fois l'avance approuvée.</p>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Date *</label>
                <input name="date" type="date" value="{{ today()->toDateString() }}" required
                       class="w-full border rounded-lg px-3 py-2 text-sm">
            </div>
            <div class="flex justify-end gap-3 pt-2">
                <button type="button" onclick="document.getElementById('modalAdd').classList.add('hidden')"
                        class="px-4 py-2 text-sm border rounded-lg text-gray-600 hover:bg-gray-50">Fermer</button>
                <button type="submit" class="px-4 py-2 text-sm bg-violet-600 hover:bg-violet-700 text-white rounded-lg font-medium">Enregistrer</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function askCancelReason(form, approved) {
    const question = approved
        ? "Annuler cette avance APPROUVÉE ?\n\nElle ne sera plus retenue sur la paie ni comptabilisée.\nCe qui a déjà été retenu sur des fiches payées reste acquis.\n\nMotif (obligatoire) :"
        : "Annuler cette avance en attente ?\n\nMotif (facultatif) :";
    let reason = prompt(question, '');
    if (reason === null) return false;
    reason = reason.trim();
    if (approved && reason === '') { alert('Le motif est obligatoire.'); return false; }
    form.querySelector('input[name=cancel_reason]').value = reason;
    return true;
}
</script>
@endpush
@endsection

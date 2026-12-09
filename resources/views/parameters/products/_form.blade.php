{{--
    Formulaire produit (création et modification), pensé d'abord pour le téléphone :
    grands champs, un bloc par emballage, bouton « Scanner » (caméra) à côté de chaque code-barres,
    bouton d'enregistrement toujours visible en bas de l'écran.
    Variables : $product (null en création), $units, $packagings, $action, $method, $title, $submitLabel.
--}}
@php
    $input = 'w-full px-4 py-3 border border-gray-300 rounded-xl bg-white text-base focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $label = 'block text-sm font-bold text-gray-800 mb-1.5';
    $help  = 'text-xs text-gray-500 mt-1.5 leading-relaxed';
    $scanBtn = 'bc-cam-btn shrink-0 inline-flex items-center justify-center gap-2 px-4 rounded-xl bg-slate-800 active:bg-slate-900 hover:bg-slate-900 text-white font-semibold';

    $oldIds = old('packaging_id');
    $rows = $oldIds !== null
        ? collect($oldIds)->map(fn ($id, $i) => ['packaging_id' => $id, 'quantity' => old('packaging_quantity')[$i] ?? null, 'unit' => old('packaging_unit')[$i] ?? null, 'barcode' => old('packaging_barcode')[$i] ?? null, 'note' => old('packaging_note')[$i] ?? null])
        : ($product ? $product->productPackagings->map(fn ($pp) => ['packaging_id' => $pp->packaging_id, 'quantity' => $pp->quantity, 'unit' => $pp->quantity_unit, 'barcode' => $pp->barcode, 'note' => $pp->note]) : collect());
    $currentUnit = $units->firstWhere('id', old('unit_id', $product->unit_id ?? null));
    $baseSymbol = $currentUnit->symbol ?? '';
    $defaultPackagingUnit = strtolower(\App\Support\Qty::displayUnit($baseSymbol)['label']);
    $packagingUnits = \App\Support\Qty::inputUnits($baseSymbol);
    $minValue = old('min_stock_display', $product && $product->min_stock !== null
        ? round($product->min_stock / \App\Support\Qty::displayUnit($product->unit->symbol ?? '')['factor'], 3) : '');
@endphp

<div class="max-w-2xl mx-auto -mx-1 sm:mx-auto pb-28 sm:pb-6">
    <div class="flex items-center gap-3 mb-4 sm:mb-6">
        <a href="{{ route('purchases.products.index') }}" class="w-10 h-10 shrink-0 rounded-xl bg-white shadow-sm flex items-center justify-center text-indigo-600" aria-label="Retour">
            <i class="fas fa-arrow-left"></i>
        </a>
        <h1 class="text-xl sm:text-3xl font-bold text-gray-800 leading-tight">{{ $title }}</h1>
    </div>

    @if($errors->any())
        <div class="mb-4 bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 text-sm space-y-1">
            @foreach($errors->all() as $e)<p><i class="fas fa-triangle-exclamation mr-1"></i>{{ $e }}</p>@endforeach
        </div>
    @endif

    <form action="{{ $action }}" method="POST" id="productForm" class="space-y-4">
        @csrf
        @if($method !== 'POST') @method($method) @endif

        {{-- ── Le produit ──────────────────────────────────────────────── --}}
        <section class="bg-white rounded-2xl shadow-sm p-4 sm:p-6 space-y-5">
            <div>
                <label for="name" class="{{ $label }}">Nom du produit <span class="text-red-500">*</span></label>
                <input type="text" id="name" name="name" required placeholder="Ex : Eau 0,5 L"
                       value="{{ old('name', $product->name ?? '') }}" class="{{ $input }} @error('name') border-red-500 @enderror">
            </div>

            <div>
                <label for="unit_id" class="{{ $label }}">Unité de stock <span class="text-red-500">*</span></label>
                <select id="unit_id" name="unit_id" required style="width:100%" class="{{ $input }} @error('unit_id') border-red-500 @enderror">
                    <option value="">— Choisir l'unité —</option>
                    @foreach($units as $unit)
                        <option value="{{ $unit->id }}" @selected(old('unit_id', $product->unit_id ?? null) == $unit->id)>{{ $unit->name }} ({{ $unit->symbol }})</option>
                    @endforeach
                </select>
                <p class="{{ $help }}">Unité de base du stock (g, mL, pièce…). Les emballages peuvent être saisis dans cette unité ou en kg/L.</p>
            </div>

            <div>
                <label for="min_stock_display" class="{{ $label }}">Seuil minimum <span class="font-normal text-gray-400">(alerte d'achat)</span></label>
                <div class="flex items-center gap-2">
                    <input type="number" step="any" min="0" id="min_stock_display" name="min_stock_display" inputmode="decimal"
                           value="{{ $minValue }}" placeholder="vide = {{ $product ? $product->defaultMinLabel() : '3 emballages' }}"
                           class="{{ $input }} @error('min_stock_display') border-red-500 @enderror">
                    <span id="min_stock_unit" class="text-base font-semibold text-gray-600 whitespace-nowrap"></span>
                </div>
                <p class="{{ $help }}">Comparé au Stock Catering. Vide = 3 emballages d'achat. En kg pour les produits en grammes, en L pour les produits en mL.</p>
            </div>
        </section>

        {{-- ── Emballages et leurs codes-barres ─────────────────────────── --}}
        <section class="bg-white rounded-2xl shadow-sm p-4 sm:p-6 space-y-3">
            <div>
                <h2 class="text-base sm:text-lg font-bold text-gray-800"><i class="fas fa-cube mr-1 text-indigo-500"></i> Emballages et codes-barres</h2>
                <p class="{{ $help }} !mt-1">La contenance de chaque emballage peut être saisie séparément en kg/g ou L/mL. Le stock reste calculé dans l'unité de base.</p>
            </div>

            <div id="packaging-rows" class="space-y-3">
                @foreach($rows as $row)
                    @include('parameters.products._packaging-row', ['row' => $row])
                @endforeach
            </div>
            <p id="no-packaging" class="{{ $rows->isEmpty() ? '' : 'hidden' }} text-sm text-gray-400 text-center border border-dashed border-gray-300 rounded-xl py-4">Aucun emballage.</p>

            <button type="button" id="add-packaging-row"
                    class="w-full py-3 rounded-xl border-2 border-dashed border-indigo-300 text-indigo-700 font-semibold bg-indigo-50/50 hover:bg-indigo-50">
                <i class="fas fa-plus mr-1"></i> Ajouter un emballage
            </button>
        </section>

        {{-- ── Vente au POS ─────────────────────────────────────────────── --}}
        <section class="bg-amber-50 border border-amber-200 rounded-2xl p-4 sm:p-6 space-y-3">
            <label class="flex items-center gap-3 text-base font-bold text-gray-800">
                <input type="checkbox" id="is_consumable" name="is_consumable" value="1" @checked(old('is_consumable', $product->is_consumable ?? false))
                       class="w-5 h-5 rounded border-gray-300 text-amber-600 focus:ring-amber-500">
                Vendable en POS catering
            </label>
            <div>
                <label for="sale_price" class="{{ $label }}">Prix de vente unitaire (MRU)</label>
                <input type="number" id="sale_price" name="sale_price" min="0" step="0.01" inputmode="decimal" placeholder="Ex : 150"
                       value="{{ old('sale_price', $product->sale_price ?? '') }}" class="{{ $input }} @error('sale_price') border-red-500 @enderror">
                <p class="{{ $help }}">Optionnel : une alerte s'affiche à la vente tant qu'il n'est pas renseigné.</p>
            </div>
        </section>

        {{-- ── Enregistrer : fixé en bas sur téléphone ──────────────────── --}}
        <div class="fixed sm:static bottom-0 inset-x-0 z-40 bg-white/95 sm:bg-transparent backdrop-blur sm:backdrop-blur-none border-t sm:border-0 border-gray-200 p-3 sm:p-0 flex gap-3"
             style="padding-bottom: max(.75rem, env(safe-area-inset-bottom))">
            <a href="{{ route('purchases.products.index') }}" class="px-5 py-3.5 rounded-xl bg-gray-200 text-gray-700 font-semibold text-center">Annuler</a>
            <button type="submit" class="flex-1 sm:flex-none sm:px-8 py-3.5 rounded-xl bg-green-600 hover:bg-green-700 text-white font-bold text-base">
                <i class="fas fa-save mr-2"></i>{{ $submitLabel }}
            </button>
        </div>
    </form>
</div>

<template id="packaging-row-template">
    @include('parameters.products._packaging-row', ['row' => ['packaging_id' => null, 'quantity' => null, 'unit' => $defaultPackagingUnit, 'barcode' => null, 'note' => null]])
</template>

<script>
(function () {
    const unitSel = document.getElementById('unit_id');
    const unitSymbol = () => {
        const m = (unitSel.options[unitSel.selectedIndex]?.text || '').match(/\(([^)]+)\)\s*$/);
        return m ? m[1].trim() : '';
    };
    // Unité du seuil (kg pour g, L pour mL) et options d'unité de contenance par emballage.
    function showUnits() {
        const sym = unitSymbol();
        const low = sym.toLowerCase();
        document.getElementById('min_stock_unit').textContent = ({ g: 'kg', ml: 'L' })[low] || sym;
        const options = low === 'g' ? ['kg', 'g'] : low === 'ml' ? ['l', 'ml'] : [low];
        document.querySelectorAll('.pkg-unit-select').forEach(select => {
            const selected = select.value;
            select.innerHTML = '';
            options.forEach(unit => select.add(new Option(unit === 'l' ? 'L' : unit, unit)));
            select.value = options.includes(selected) ? selected : options[0];
        });
        refreshContains();
    }
    unitSel.addEventListener('change', showUnits);
    if (window.jQuery) jQuery(unitSel).on('change', showUnits);

    const rows = document.getElementById('packaging-rows');

    // ── « Contient 12 × Paquet 400 g » : calcule la contenance d'un emballage à partir d'un autre ──
    let uidSeq = 0;
    const uid = r => r.dataset.uid || (r.dataset.uid = 'r' + (++uidSeq));
    const unitFactor = r => {
        const base = unitSymbol().toLowerCase(), input = r.querySelector('.pkg-unit-select').value;
        return (base === 'g' && input === 'kg') || (base === 'ml' && input === 'l') ? 1000 : 1;
    };
    const qtyOf = r => (parseFloat(r.querySelector('input[name="packaging_quantity[]"]').value) || 0) * unitFactor(r);
    const pkgName = r => { const s = r.querySelector('select[name="packaging_id[]"]'); return s.value ? (s.selectedOptions[0]?.text || '').trim() : ''; };
    const fmt = n => (Math.round(n * 1000) / 1000).toLocaleString('fr-FR', { maximumFractionDigits: 3 });
    // 4800 g → « 4,8 kg », 750 mL → « 750 mL », 12 pièces → « 12 pièce »
    function pretty(q) {
        const sym = unitSymbol(), low = sym.toLowerCase();
        if (low === 'g' && q >= 1000) return fmt(q / 1000) + ' kg';
        if (low === 'ml' && q >= 1000) return fmt(q / 1000) + ' L';
        return fmt(q) + ' ' + (sym || 'unités');
    }
    const allRows = () => [...rows.querySelectorAll('.packaging-row')];
    const byUid = id => allRows().find(r => r.dataset.uid === id);
    const setQty = (r, q) => { r.querySelector('input[name="packaging_quantity[]"]').value = Math.round(q / unitFactor(r) * 100) / 100; };

    // Remplit la liste « emballage contenu » avec les autres emballages déjà saisis
    function fillInnerOptions() {
        const list = allRows();
        list.forEach(uid);
        list.forEach(r => {
            const sel = r.querySelector('.pkg-inner');
            const current = sel.value;
            sel.innerHTML = '<option value="">— emballage contenu —</option>';
            list.forEach(o => {
                if (o === r || !pkgName(o) || qtyOf(o) <= 0) return;
                const opt = new Option(pkgName(o) + ' (' + pretty(qtyOf(o)) + ')', o.dataset.uid);
                opt.selected = o.dataset.uid === current;
                sel.add(opt);
            });
            if (window.jQuery && sel.classList.contains('select2-hidden-accessible')) jQuery(sel).trigger('change.select2');
        });
    }
    // Recalcule chaque emballage qui en contient un autre (plusieurs passes : Paquet → Carton → Palette)
    function computeContains() {
        for (let pass = 0; pass < 5; pass++) {
            allRows().forEach(r => {
                const n = parseFloat(r.querySelector('.pkg-count').value) || 0;
                const inner = byUid(r.querySelector('.pkg-inner').value);
                // (on ignore une boucle « A contient B, B contient A »)
                if (n > 0 && inner && inner !== r && inner.querySelector('.pkg-inner').value !== r.dataset.uid && qtyOf(inner) > 0) setQty(r, n * qtyOf(inner));
            });
        }
    }
    function showTotals() {
        allRows().forEach(r => {
            const q = qtyOf(r), name = pkgName(r);
            const n = parseFloat(r.querySelector('.pkg-count').value) || 0;
            const inner = byUid(r.querySelector('.pkg-inner').value);
            let txt = '';
            if (q > 0) {
                txt = '= ' + pretty(q) + (name ? ' par ' + name : '');
                if (n > 0 && inner) txt = n + ' × ' + pkgName(inner) + ' ' + txt;
            }
            r.querySelector('.pkg-total').textContent = txt;
        });
    }
    function refreshContains() {
        computeContains();
        fillInnerOptions();
        showTotals();
    }
    // À l'ouverture : retrouve « Carton = 12 × Paquet » à partir des contenances déjà enregistrées
    function guessContains() {
        const list = allRows();
        list.forEach(uid);
        list.forEach(r => {
            const q = qtyOf(r);
            if (q <= 0) return;
            const inner = list
                .filter(o => o !== r && qtyOf(o) > 0 && qtyOf(o) < q && Math.abs(q / qtyOf(o) - Math.round(q / qtyOf(o))) < 1e-6)
                .sort((a, b) => qtyOf(b) - qtyOf(a))[0];
            if (!inner) return;
            r.querySelector('.pkg-count').value = Math.round(q / qtyOf(inner));
            r.dataset.guessInner = inner.dataset.uid;
        });
        fillInnerOptions();
        list.forEach(r => {
            if (!r.dataset.guessInner) return;
            const sel = r.querySelector('.pkg-inner');
            sel.value = r.dataset.guessInner;
            if (window.jQuery && sel.classList.contains('select2-hidden-accessible')) jQuery(sel).trigger('change.select2');
            delete r.dataset.guessInner;
        });
    }
    // Contenance tapée à la main : on garde « Contient » seulement si le calcul tombe juste
    function syncContainsCount(r) {
        const inner = byUid(r.querySelector('.pkg-inner').value);
        if (!inner || qtyOf(inner) <= 0) return;
        const ratio = qtyOf(r) / qtyOf(inner);
        r.querySelector('.pkg-count').value = Math.abs(ratio - Math.round(ratio)) < 1e-6 && ratio >= 1 ? Math.round(ratio) : '';
    }
    rows.addEventListener('input', e => {
        if (!e.target.matches('input[name="packaging_quantity[]"]')) return;
        syncContainsCount(e.target.closest('.packaging-row'));
    }, true);
    rows.addEventListener('change', e => {
        if (!e.target.matches('.pkg-unit-select')) return;
        syncContainsCount(e.target.closest('.packaging-row'));
        refreshContains();
    });
    if (window.jQuery) jQuery(rows).on('change', 'select', () => renumber());

    function renumber() {
        const list = rows.querySelectorAll('.packaging-row');
        list.forEach((r, i) => r.querySelector('.pkg-num').textContent = i + 1);
        document.getElementById('no-packaging').classList.toggle('hidden', list.length > 0);
        list.forEach(r => {
            const code = r.querySelector('input[name="packaging_barcode[]"]').value.trim();
            r.querySelector('.pkg-code-state').innerHTML = code
                ? '<i class="fas fa-circle-check"></i> code enregistré'
                : '<i class="far fa-circle"></i> pas de code';
            r.querySelector('.pkg-code-state').className = 'pkg-code-state text-xs font-semibold ' + (code ? 'text-emerald-600' : 'text-gray-400');
        });
        showUnits();
    }
    document.getElementById('add-packaging-row').addEventListener('click', () => {
        rows.appendChild(document.getElementById('packaging-row-template').content.cloneNode(true));
        renumber();
        const added = rows.lastElementChild;
        added.scrollIntoView({ behavior: 'smooth', block: 'center' });
        added.querySelector('select').focus({ preventScroll: true });
    });
    rows.addEventListener('click', e => {
        const del = e.target.closest('.pkg-remove');
        if (!del) return;
        const row = del.closest('.packaging-row');
        const name = row.querySelector('select').selectedOptions[0]?.text || 'cet emballage';
        if (row.querySelector('select').value && !confirm('Retirer « ' + name + ' » ?')) return;
        row.remove();
        renumber();
    });
    rows.addEventListener('input', renumber);
    rows.addEventListener('change', renumber);

    // Douchettes : « Entrée » après le code ne doit pas envoyer le formulaire
    document.addEventListener('keydown', e => {
        if (e.key === 'Enter' && e.target.matches('input[name="packaging_barcode[]"]')) e.preventDefault();
    });

    const consumable = document.getElementById('is_consumable'), price = document.getElementById('sale_price');
    const syncPrice = () => { if (!consumable.checked) price.value = ''; };
    consumable.addEventListener('change', syncPrice);
    syncPrice();
    guessContains();
    renumber();
})();
</script>

{{-- Caméra pour les codes-barres (les boutons « Scanner » sont déjà dans le formulaire) --}}
@include('partials.barcode-camera', ['selector' => 'input[name="packaging_barcode[]"]'])

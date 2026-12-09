{{--
    Fiche produit (création et modification) : informations, puis deux blocs d'emballage
    — conditionnement extérieur (carton, caisse…) et contenant unitaire (bocal, bouteille…) —
    avec leur code-barres, et un calcul automatique « 1 carton = 12 bocaux × 400 g = 4,80 kg ».
    Chaque liste propose les types courants, et « Autre… » pour écrire un nouveau type.
    Variables : $product (null en création), $units, $categories, $outerTypes, $innerTypes, $pack,
                $action, $method, $title, $submitLabel.
--}}
@php
    use App\Http\Controllers\ProductController;
    $OTHER = ProductController::OTHER;
    $input = 'w-full px-4 py-3 border border-gray-300 rounded-xl bg-white text-base focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $label = 'block text-sm font-bold text-gray-800 mb-1.5';
    $help  = 'text-xs text-gray-500 mt-1.5 leading-relaxed';
    $scanBtn = 'bc-cam-btn shrink-0 inline-flex items-center justify-center gap-2 px-4 rounded-xl bg-slate-900 hover:bg-slate-800 active:bg-slate-950 text-white font-semibold';
    $p = fn ($k) => old($k, $pack[$k] ?? null);

    $currentUnit = $units->firstWhere('id', old('unit_id', $product->unit_id ?? null));
    $baseSymbol = $currentUnit->symbol ?? '';
    $unitChoices = \App\Support\Qty::inputUnits($baseSymbol);
    $defaultUnit = strtolower($baseSymbol);
    $minValue = old('min_stock_display', $product && $product->min_stock !== null
        ? round($product->min_stock / \App\Support\Qty::displayUnit($product->unit->symbol ?? '')['factor'], 3) : '');
    $unitLabel = fn ($u) => $u === 'l' ? 'L' : ($u === 'ml' ? 'mL' : $u);
@endphp

<div class="max-w-5xl mx-auto pb-28 sm:pb-6">
    <div class="flex items-center gap-3 mb-4 sm:mb-6">
        <a href="{{ route('purchases.products.index') }}" class="w-11 h-11 shrink-0 rounded-xl bg-white shadow-sm border border-gray-100 flex items-center justify-center text-indigo-600" aria-label="Retour">
            <i class="fas fa-arrow-left"></i>
        </a>
        <h1 class="text-xl sm:text-3xl font-extrabold text-slate-900 leading-tight">{{ $title }}</h1>
    </div>

    @if($errors->any())
        <div class="mb-4 bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 text-sm space-y-1">
            @foreach($errors->all() as $e)<p><i class="fas fa-triangle-exclamation mr-1"></i>{{ $e }}</p>@endforeach
        </div>
    @endif

    <form action="{{ $action }}" method="POST" id="productForm" class="space-y-4">
        @csrf
        @if($method !== 'POST') @method($method) @endif

        {{-- ── Informations du produit ─────────────────────────────────── --}}
        <section class="bg-white rounded-2xl shadow-sm border border-indigo-100 p-4 sm:p-6 space-y-4">
            <h2 class="text-lg font-bold text-slate-900"><i class="fas fa-clipboard-list mr-2 text-indigo-600"></i>Informations du produit</h2>

            <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                <div class="md:col-span-5">
                    <label for="name" class="{{ $label }}">Nom du produit <span class="text-red-500">*</span></label>
                    <input type="text" id="name" name="name" required placeholder="Ex : Olives noires entières"
                           value="{{ old('name', $product->name ?? '') }}" class="{{ $input }} @error('name') border-red-500 @enderror">
                </div>
                <div class="md:col-span-4">
                    <label for="product_category_id" class="{{ $label }}">Catégorie <span class="text-red-500">*</span></label>
                    <select id="product_category_id" name="product_category_id" required style="width:100%" class="{{ $input }}">
                        <option value="">— Choisir —</option>
                        @foreach($categories as $c)
                            <option value="{{ $c->id }}" @selected(old('product_category_id', $product->product_category_id ?? null) == $c->id)>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-3">
                    <label for="brand" class="{{ $label }}">Marque</label>
                    <input type="text" id="brand" name="brand" maxlength="100" placeholder="Ex : Cartier"
                           value="{{ old('brand', $product->brand ?? '') }}" class="{{ $input }}">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 md:items-center">
                <div>
                    <label for="unit_id" class="{{ $label }}">Unité de stock (unité de gestion) <span class="text-red-500">*</span></label>
                    <select id="unit_id" name="unit_id" required style="width:100%" class="{{ $input }} @error('unit_id') border-red-500 @enderror">
                        <option value="">— Choisir l'unité —</option>
                        @foreach($units as $unit)
                            <option value="{{ $unit->id }}" @selected(old('unit_id', $product->unit_id ?? null) == $unit->id)>{{ $unit->name }} ({{ $unit->symbol }})</option>
                        @endforeach
                    </select>
                </div>
                <p class="flex items-start gap-2 text-sm text-slate-600 md:pt-6">
                    <i class="fas fa-circle-info text-indigo-500 text-lg mt-0.5"></i>
                    <span>Le stock est compté dans cette unité. Les cartons et contenants ci-dessous sont convertis automatiquement.</span>
                </p>
            </div>
        </section>

        {{-- ── Conditionnements et codes-barres ───────────────────────── --}}
        <section class="bg-white rounded-2xl shadow-sm border border-indigo-100 p-4 sm:p-6 space-y-4">
            <h2 class="text-lg font-bold text-slate-900"><span class="inline-flex w-8 h-8 rounded-full bg-indigo-600 text-white items-center justify-center mr-2 text-sm"><i class="fas fa-cube"></i></span>Conditionnements et codes-barres</h2>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                @foreach(['outer' => ['Conditionnement extérieur', 'fa-box', 'Aucun', $outerTypes], 'inner' => ['Conditionnement unitaire (produit)', 'fa-jar', 'Aucun (vrac)', $innerTypes]] as $lvl => [$heading, $icon, $none, $types])
                    @php $type = (string) $p($lvl . '_type'); @endphp
                    <div class="packaging-row pkg-block rounded-xl border border-indigo-100 overflow-hidden" data-level="{{ $lvl }}">
                        <div class="flex items-center justify-between gap-2 bg-indigo-50/60 px-4 py-3 border-b border-indigo-100">
                            <h3 class="font-bold text-indigo-900 text-base"><i class="fas {{ $icon }} mr-2 text-indigo-600"></i>{{ $heading }}</h3>
                            <button type="button" class="pkg-remove inline-flex items-center gap-1.5 px-2 py-1 rounded-lg text-red-600 hover:bg-red-50 text-sm font-semibold">
                                <i class="fas fa-trash"></i> Retirer
                            </button>
                        </div>
                        <div class="p-4 space-y-4">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-1">{{ $lvl === 'outer' ? 'Type de conditionnement' : 'Type de contenant' }}</label>
                                    <select name="{{ $lvl }}_type" id="{{ $lvl }}_type" class="pkg-type {{ $input }}" style="width:100%">
                                        <option value="">{{ $none }}</option>
                                        <option value="{{ $OTHER }}" @selected($type === $OTHER)>✏️ Autre (écrire un nouveau type)…</option>
                                        @foreach($types as $t)
                                            <option value="{{ $t->id }}" @selected($type === (string) $t->id)>{{ $t->name }}</option>
                                        @endforeach
                                    </select>
                                    <button type="button" class="pkg-write mt-1.5 text-sm font-semibold text-indigo-600 hover:underline {{ $type === $OTHER ? 'hidden' : '' }}">
                                        <i class="fas fa-pen mr-1"></i>Type absent de la liste ? Écrire un autre type
                                    </button>
                                    <input type="text" name="{{ $lvl }}_other" id="{{ $lvl }}_other" maxlength="100" value="{{ old($lvl . '_other') }}"
                                           placeholder="{{ $lvl === 'outer' ? 'Ex : Palette, Plateau…' : 'Ex : Barquette, Brique, Tube…' }}"
                                           class="pkg-other {{ $type === $OTHER ? '' : 'hidden' }} mt-2 {{ $input }} @error($lvl . '_other') border-red-500 @enderror">
                                </div>
                                <div class="pkg-detail">
                                    <label class="block text-sm font-semibold text-gray-700 mb-1">Contenance <span class="text-red-500">*</span></label>
                                    @if($lvl === 'outer')
                                        {{-- Avec contenant unitaire : nombre de contenants ; sinon : quantité + unité --}}
                                        <div class="outer-by-count flex items-stretch border border-gray-300 rounded-xl bg-white overflow-hidden focus-within:ring-2 focus-within:ring-indigo-500 @error('outer_count') border-red-500 @enderror">
                                            <input type="number" step="any" min="1" name="outer_count" id="outer_count" inputmode="numeric" placeholder="12"
                                                   value="{{ $p('outer_count') }}" class="w-full min-w-0 px-3 py-3 text-base focus:outline-none">
                                            <span id="outer_count_suffix" class="flex items-center bg-gray-100 px-3 text-sm font-semibold text-gray-700 whitespace-nowrap border-l border-gray-200">unités</span>
                                        </div>
                                        <div class="outer-by-qty flex items-stretch border border-gray-300 rounded-xl bg-white overflow-hidden focus-within:ring-2 focus-within:ring-indigo-500 @error('outer_quantity') border-red-500 @enderror">
                                            <input type="number" step="any" min="0.001" name="outer_quantity" id="outer_quantity" inputmode="decimal" placeholder="25"
                                                   value="{{ $p('outer_quantity') }}" class="w-full min-w-0 px-3 py-3 text-base focus:outline-none">
                                            <select name="outer_unit" id="outer_unit" class="pkg-unit native-select bg-gray-100 px-3 text-sm font-semibold text-gray-700 focus:outline-none border-l border-gray-200">
                                                @foreach($unitChoices as $u)<option value="{{ $u }}" @selected(($p('outer_unit') ?: $defaultUnit) === $u)>{{ $unitLabel($u) }}</option>@endforeach
                                            </select>
                                        </div>
                                    @else
                                        <div class="flex items-stretch border border-gray-300 rounded-xl bg-white overflow-hidden focus-within:ring-2 focus-within:ring-indigo-500 @error('inner_quantity') border-red-500 @enderror">
                                            <input type="number" step="any" min="0.001" name="inner_quantity" id="inner_quantity" inputmode="decimal" placeholder="400"
                                                   value="{{ $p('inner_quantity') }}" class="w-full min-w-0 px-3 py-3 text-base focus:outline-none">
                                            <select name="inner_unit" id="inner_unit" class="pkg-unit native-select bg-gray-100 px-3 text-sm font-semibold text-gray-700 focus:outline-none border-l border-gray-200">
                                                @foreach($unitChoices as $u)<option value="{{ $u }}" @selected(($p('inner_unit') ?: $defaultUnit) === $u)>{{ $unitLabel($u) }}</option>@endforeach
                                            </select>
                                        </div>
                                    @endif
                                </div>
                            </div>

                            <div class="pkg-detail">
                                <div class="flex items-center justify-between mb-1">
                                    <label for="{{ $lvl }}_barcode" class="block text-sm font-semibold text-gray-700">Code-barres <span class="pkg-name-of font-normal text-gray-500"></span></label>
                                    <span class="pkg-code-state text-xs font-semibold"></span>
                                </div>
                                <div class="flex gap-2">
                                    <input type="text" name="{{ $lvl }}_barcode" id="{{ $lvl }}_barcode" data-bc-cam="1" inputmode="numeric" maxlength="64" autocomplete="off"
                                           placeholder="Scanner ou taper" value="{{ $p($lvl . '_barcode') }}"
                                           class="flex-1 min-w-0 px-3 py-3 border border-gray-300 rounded-xl bg-white font-mono text-base focus:outline-none focus:ring-2 focus:ring-indigo-500 @error($lvl . '_barcode') border-red-500 @enderror">
                                    <button type="button" title="Scanner avec la caméra" class="{{ $scanBtn }}">
                                        <i class="fas fa-camera"></i><span>Scanner</span>
                                    </button>
                                </div>
                            </div>

                            <p class="pkg-empty hidden text-sm text-gray-400 text-center border border-dashed border-gray-300 rounded-xl py-4">
                                {{ $lvl === 'outer' ? 'Pas de conditionnement extérieur : le produit est acheté à l\'unité.' : 'Pas de contenant : le produit est en vrac.' }}
                            </p>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Calcul automatique --}}
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 sm:p-5 flex flex-col md:flex-row md:items-center gap-4">
                <div class="flex-1 min-w-0">
                    <p class="font-bold text-slate-900 text-base"><i class="fas fa-calculator mr-2 text-emerald-600 text-xl align-middle"></i>Calcul automatique</p>
                    <p id="calcLine" class="mt-2 text-xl sm:text-2xl font-semibold text-slate-900"></p>
                </div>
                <div id="calcTotalBox" class="md:border-l md:border-emerald-200 md:pl-6 text-center">
                    <p id="calcTotalLabel" class="font-semibold text-slate-800">Contenance totale</p>
                    <p id="calcTotal" class="mt-1 inline-block rounded-xl bg-green-600 text-white text-3xl sm:text-4xl font-extrabold px-6 py-2"></p>
                </div>
            </div>
        </section>

        {{-- ── Seuil et vente ─────────────────────────────────────────── --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <section class="bg-white rounded-2xl shadow-sm border border-indigo-100 p-4 sm:p-6">
                <label for="min_stock_display" class="{{ $label }}">Seuil minimum <span class="font-normal text-gray-400">(alerte d'achat)</span></label>
                <div class="flex items-center gap-2">
                    <input type="number" step="any" min="0" id="min_stock_display" name="min_stock_display" inputmode="decimal"
                           value="{{ $minValue }}" placeholder="vide = {{ $product ? $product->defaultMinLabel() : '3 emballages' }}"
                           class="{{ $input }} @error('min_stock_display') border-red-500 @enderror">
                    <span id="min_stock_unit" class="text-base font-semibold text-gray-600 whitespace-nowrap"></span>
                </div>
                <p class="{{ $help }}">Vide = 3 conditionnements d'achat. En kg pour les produits en grammes, en L pour les produits en mL.</p>
            </section>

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
                </div>
            </section>
        </div>

        {{-- ── Enregistrer : fixé en bas sur téléphone ──────────────────── --}}
        <div class="fixed sm:static bottom-0 inset-x-0 z-40 bg-white/95 sm:bg-transparent backdrop-blur sm:backdrop-blur-none border-t sm:border-0 border-gray-200 p-3 sm:p-0 flex gap-3 sm:justify-end"
             style="padding-bottom: max(.75rem, env(safe-area-inset-bottom))">
            <a href="{{ route('purchases.products.index') }}" class="px-5 py-3.5 rounded-xl bg-gray-200 text-gray-700 font-semibold text-center">Annuler</a>
            <button type="submit" class="flex-1 sm:flex-none sm:px-10 py-3.5 rounded-xl bg-green-600 hover:bg-green-700 text-white font-bold text-base">
                <i class="fas fa-save mr-2"></i>{{ $submitLabel }}
            </button>
        </div>
    </form>
</div>

<script>
(function () {
    const OTHER = @json($OTHER);
    const $id = id => document.getElementById(id);
    const unitSel = $id('unit_id');
    const blocks = { outer: document.querySelector('.pkg-block[data-level="outer"]'), inner: document.querySelector('.pkg-block[data-level="inner"]') };
    const num = v => parseFloat(String(v || '').replace(',', '.')) || 0;

    const unitSymbol = () => {
        const m = (unitSel.options[unitSel.selectedIndex]?.text || '').match(/\(([^)]+)\)\s*$/);
        return m ? m[1].trim() : '';
    };
    const unitOptions = low => low === 'g' ? ['g', 'kg'] : low === 'ml' ? ['ml', 'l'] : low ? [low] : [];
    const unitLabel = u => u === 'l' ? 'L' : u === 'ml' ? 'mL' : u;
    const factor = sel => { const b = unitSymbol().toLowerCase(), u = sel.value; return (b === 'g' && u === 'kg') || (b === 'ml' && u === 'l') ? 1000 : 1; };

    // Pluriel simple : bocal → bocaux, boîte métallique → boîtes métalliques, seau → seaux
    function plural(name, n) {
        name = String(name || '').trim().split(/\s+(?:de|d'|\()\s*/)[0].toLowerCase();
        if (n < 2) return name;
        const words = name.split(' ');
        for (let i = 0; i < words.length; i++) {
            const w = words[i];
            if (['de', 'en', 'à'].includes(w) || /^[\d(]/.test(w)) break;
            words[i] = /[sxz]$/.test(w) ? w : /al$/.test(w) ? w.slice(0, -2) + 'aux' : /(eau|eu)$/.test(w) ? w + 'x' : w + 's';
        }
        return words.join(' ');
    }
    const fr = (n, d) => n.toLocaleString('fr-FR', { minimumFractionDigits: d, maximumFractionDigits: d === 0 ? 3 : d });
    // 4800 g → « 4,80 kg » ; 400 g → « 400 g » ; 12 pcs → « 12 pcs »
    function pretty(q) {
        const sym = unitSymbol(), low = sym.toLowerCase();
        if (low === 'g' && q >= 1000) return fr(q / 1000, 2) + ' kg';
        if (low === 'ml' && q >= 1000) return fr(q / 1000, 2) + ' L';
        return fr(q, 0) + ' ' + (sym || '');
    }

    const typeSel = lvl => $id(lvl + '_type');
    const typeName = lvl => {
        const s = typeSel(lvl);
        if (!s.value) return '';
        if (s.value === OTHER) return $id(lvl + '_other').value.trim();
        return (s.options[s.selectedIndex]?.text || '').trim();
    };
    const has = lvl => !!typeSel(lvl).value;

    // Listes d'unités (g/kg, mL/L…) selon l'unité de stock
    function fillUnits() {
        const opts = unitOptions(unitSymbol().toLowerCase());
        document.querySelectorAll('.pkg-unit').forEach(sel => {
            const cur = sel.value;
            sel.innerHTML = '';
            opts.forEach(u => sel.add(new Option(unitLabel(u), u)));
            if (opts.includes(cur)) sel.value = cur;
        });
        const low = unitSymbol().toLowerCase();
        $id('min_stock_unit').textContent = ({ g: 'kg', ml: 'L' })[low] || unitSymbol();
    }

    function refresh() {
        const hasOuter = has('outer'), hasInner = has('inner');
        Object.entries(blocks).forEach(([lvl, b]) => {
            const on = has(lvl);
            b.querySelectorAll('.pkg-detail').forEach(el => el.classList.toggle('hidden', !on));
            b.querySelector('.pkg-empty').classList.toggle('hidden', on);
            b.querySelector('.pkg-remove').classList.toggle('invisible', !on);
            b.querySelector('.pkg-other').classList.toggle('hidden', typeSel(lvl).value !== OTHER);
            b.querySelector('.pkg-write').classList.toggle('hidden', typeSel(lvl).value === OTHER);
            b.classList.toggle('bg-gray-50', !on);
            const code = $id(lvl + '_barcode').value.trim();
            const st = b.querySelector('.pkg-code-state');
            st.innerHTML = code ? '<i class="fas fa-circle-check"></i> Code enregistré' : '<i class="far fa-circle"></i> Pas de code';
            st.className = 'pkg-code-state text-xs font-semibold ' + (code ? 'text-emerald-600' : 'text-gray-400');
            const nm = typeName(lvl);
            b.querySelector('.pkg-name-of').textContent = nm ? '· ' + nm : '';
        });

        // Carton : nombre de contenants (si contenant unitaire) ou quantité directe
        blocks.outer.querySelector('.outer-by-count').classList.toggle('hidden', !hasInner);
        blocks.outer.querySelector('.outer-by-qty').classList.toggle('hidden', hasInner);
        const count = num($id('outer_count').value);
        $id('outer_count_suffix').textContent = hasInner ? plural(typeName('inner') || 'unité', Math.max(count, 2)) : '';

        // Calcul automatique
        const innerUnit = $id('inner_unit');
        const innerShown = num($id('inner_quantity').value);
        const innerBase = innerShown * factor(innerUnit);
        const innerTxt = innerShown ? fr(innerShown, 0) + ' ' + unitLabel(innerUnit.value) : '…';
        const outerName = typeName('outer'), innerName = typeName('inner');
        let line = '', total = '', totalLabel = 'Contenance totale';

        if (hasOuter && hasInner) {
            line = '1 ' + plural(outerName, 1) + ' = <strong>' + (count ? fr(count, 0) : '…') + ' ' + plural(innerName, Math.max(count, 2)) + '</strong> × <strong>' + innerTxt + '</strong>';
            total = count && innerBase ? pretty(count * innerBase) : '';
            totalLabel = 'Contenance totale par ' + plural(outerName, 1);
        } else if (hasOuter) {
            const q = num($id('outer_quantity').value), u = $id('outer_unit');
            line = '1 ' + plural(outerName, 1) + ' = <strong>' + (q ? fr(q, 0) + ' ' + unitLabel(u.value) : '…') + '</strong>';
            total = q ? pretty(q * factor(u)) : '';
            totalLabel = 'Contenance par ' + plural(outerName, 1);
        } else if (hasInner) {
            line = '1 ' + plural(innerName, 1) + ' = <strong>' + innerTxt + '</strong> <span class="block text-sm font-normal text-slate-500 mt-1">Pas de conditionnement extérieur : le stock se compte en ' + plural(innerName, 2) + '.</span>';
            total = innerBase ? pretty(innerBase) : '';
            totalLabel = 'Contenance par ' + plural(innerName, 1);
        } else {
            line = '<span class="text-base font-normal text-slate-600">Produit en vrac : le stock se compte directement en ' + (({ g: 'kg', ml: 'L' })[unitSymbol().toLowerCase()] || unitSymbol() || 'unités') + '.</span>';
        }
        $id('calcLine').innerHTML = line;
        $id('calcTotal').textContent = total;
        $id('calcTotalLabel').textContent = totalLabel;
        $id('calcTotalBox').classList.toggle('hidden', !total);
    }

    // Select2 sur les listes de types : écoute via jQuery ; listes d'unités laissées natives
    jQuery(function ($) {
        $('.native-select').each(function () { if ($(this).hasClass('select2-hidden-accessible')) $(this).select2('destroy'); });

        // Listes de types : on peut aussi taper un nom absent de la liste → « ➕ Créer « Barquette » »
        $('.pkg-type').each(function () {
            if ($(this).hasClass('select2-hidden-accessible')) $(this).select2('destroy');
            $(this).select2({
                width: '100%',
                tags: true,
                language: { noResults: () => 'Aucun type trouvé' },
                createTag: p => {
                    const t = $.trim(p.term);
                    if (!t) return null;
                    const exists = $(this).find('option').filter((i, o) => o.text.trim().toLowerCase() === t.toLowerCase()).length;
                    return exists ? null : { id: '__new__' + t, text: '➕ Créer « ' + t + ' »', newTag: true, name: t };
                },
                insertTag: (data, tag) => data.splice(1, 0, tag), // juste sous « Aucun »
            });
        }).on('select2:select', function (e) {
            const d = e.params.data;
            if (!d.newTag) return;
            $(this).find('option[value^="__new__"]').remove();
            $id(this.id.replace('_type', '_other')).value = d.name;
            $(this).val(OTHER).trigger('change');
        });

        $('.pkg-type').on('change', function () {
            refresh();
            const other = $id(this.id.replace('_type', '_other'));
            if (this.value === OTHER && !other.value) other.focus();
        });
        $('.pkg-write').on('click', function () {
            const sel = $(this).closest('.pkg-block').find('.pkg-type');
            sel.val(OTHER).trigger('change');
            $id(sel.attr('id').replace('_type', '_other')).focus();
        });
        $(unitSel).on('change', () => { fillUnits(); refresh(); });
    });
    document.querySelectorAll('.pkg-remove').forEach(btn => btn.addEventListener('click', () => {
        const lvl = btn.closest('.pkg-block').dataset.level;
        jQuery(typeSel(lvl)).val('').trigger('change');
    }));
    document.getElementById('productForm').addEventListener('input', refresh);
    document.getElementById('productForm').addEventListener('change', refresh);

    // Douchettes : « Entrée » après le code ne doit pas envoyer le formulaire
    document.addEventListener('keydown', e => {
        if (e.key === 'Enter' && e.target.matches('#outer_barcode, #inner_barcode')) e.preventDefault();
    });

    const consumable = $id('is_consumable'), price = $id('sale_price');
    consumable.addEventListener('change', () => { if (!consumable.checked) price.value = ''; });

    fillUnits();
    refresh();
})();
</script>

{{-- Caméra pour les codes-barres (les boutons « Scanner » sont déjà dans le formulaire) --}}
@include('partials.barcode-camera', ['selector' => '#outer_barcode, #inner_barcode'])

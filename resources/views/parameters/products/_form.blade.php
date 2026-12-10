{{--
    Fiche produit (création et modification).
    Un produit peut exister en plusieurs variantes par marque (Cartier, Delicia…) : chacune a son
    conditionnement extérieur (carton…), son contenant unitaire (bocal…) et leurs codes-barres.
    Le stock reste commun au produit, dans son unité de stock.
    Variables : $product (null en création), $units, $categories, $outerTypes, $innerTypes, $variants,
                $action, $method, $title, $submitLabel.
--}}
@php
    use App\Http\Controllers\ProductController;
    $OTHER = ProductController::OTHER;
    $input = 'w-full px-4 py-3 border border-gray-300 rounded-xl bg-white text-base focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $label = 'block text-sm font-bold text-gray-800 mb-1.5';
    $help  = 'text-xs text-gray-500 mt-1.5 leading-relaxed';

    $currentUnit = $units->firstWhere('id', old('unit_id', $product->unit_id ?? null));
    $baseSymbol = $currentUnit->symbol ?? '';
    $unitChoices = \App\Support\Qty::inputUnits($baseSymbol);
    $defaultUnit = strtolower($baseSymbol);
    $minValue = old('min_stock_display', $product && $product->min_stock !== null
        ? round($product->min_stock / \App\Support\Qty::displayUnit($product->unit->symbol ?? '')['factor'], 3) : '');

    // Après une erreur : on réaffiche ce qui a été saisi (sans les photos)
    $rows = old('variants') !== null ? array_values(old('variants')) : $variants;
    $manyOn = count($rows) > 1 || collect($rows)->contains(fn ($r) => filled($r['brand'] ?? null));
    $shared = compact('outerTypes', 'innerTypes', 'unitChoices', 'defaultUnit', 'OTHER');
@endphp

<div class="max-w-7xl mx-auto pb-28 sm:pb-6">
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

    <form action="{{ $action }}" method="POST" id="productForm" enctype="multipart/form-data" class="space-y-4">
        @csrf
        @if($method !== 'POST') @method($method) @endif

        {{-- ── Informations générales du produit ───────────────────────── --}}
        <section class="bg-white rounded-2xl shadow-sm border border-indigo-100 p-4 sm:p-6 space-y-4">
            <h2 class="text-lg font-bold text-slate-900"><i class="fas fa-clipboard-list mr-2 text-indigo-600"></i>Informations générales du produit</h2>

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
                <p class="md:col-span-3 flex items-start gap-2 text-sm text-slate-600 md:pt-7">
                    <i class="fas fa-circle-info text-indigo-500 text-lg mt-0.5"></i>
                    <span>Ce produit peut avoir plusieurs variantes (marques et conditionnements différents).</span>
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 md:items-end">
                <div class="md:col-span-5">
                    <label for="unit_id" class="{{ $label }}">Unité de stock (unité de gestion) <span class="text-red-500">*</span></label>
                    <select id="unit_id" name="unit_id" required style="width:100%" class="{{ $input }} @error('unit_id') border-red-500 @enderror">
                        <option value="">— Choisir l'unité —</option>
                        @foreach($units as $unit)
                            <option value="{{ $unit->id }}" @selected(old('unit_id', $product->unit_id ?? null) == $unit->id)>{{ $unit->name }} ({{ $unit->symbol }})</option>
                        @endforeach
                    </select>
                </div>
                <label class="md:col-span-7 flex items-center gap-3 cursor-pointer select-none md:pb-2">
                    <input type="checkbox" id="manyToggle" class="sr-only peer" @checked($manyOn)>
                    <span class="relative w-12 h-7 shrink-0 rounded-full bg-gray-300 peer-checked:bg-indigo-600 transition after:content-[''] after:absolute after:top-1 after:left-1 after:w-5 after:h-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
                    <span class="font-semibold text-slate-800">Gérer des variantes par marque</span>
                    <i class="fas fa-circle-info text-indigo-500" title="Activez pour enregistrer plusieurs marques du même produit, chacune avec son carton, son contenant et ses codes-barres. Le stock reste commun."></i>
                </label>
            </div>
        </section>

        {{-- ── Variantes par marque (conditionnements) ─────────────────── --}}
        <section class="bg-white rounded-2xl shadow-sm border border-indigo-100 p-3 sm:p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-bold text-slate-900"><span class="inline-flex w-9 h-9 rounded-xl bg-indigo-600 text-white items-center justify-center mr-2"><i class="fas fa-cube"></i></span><span id="variantsTitle">Variantes par marque (conditionnements)</span></h2>
                <button type="button" id="addVariant" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-700 hover:bg-indigo-800 text-white font-bold">
                    <i class="fas fa-plus"></i> Ajouter une variante
                </button>
            </div>

            <div id="variants" class="space-y-3">
                @foreach($rows as $i => $v)
                    @include('parameters.products._variant', ['i' => $i, 'v' => $v] + $shared)
                @endforeach
            </div>

            {{-- Résumé des variantes --}}
            <div id="summary" class="rounded-xl bg-indigo-50/70 border border-indigo-100 px-4 py-3 flex flex-wrap items-center gap-x-8 gap-y-2">
                <p class="font-bold text-slate-900 text-base"><i class="fas fa-cube text-indigo-600 mr-2"></i>Résumé des variantes</p>
                <p class="text-slate-700"><i class="fas fa-tag text-slate-500 mr-1.5"></i><strong id="sumVariants" class="text-xl text-slate-900"></strong></p>
                <p class="text-slate-700"><i class="fas fa-box text-slate-500 mr-1.5"></i><span id="sumUnits"></span></p>
                <p class="text-slate-700"><i class="fas fa-weight-hanging text-slate-500 mr-1.5"></i><span id="sumTotal"></span></p>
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
        <div class="fixed sm:static bottom-0 inset-x-0 z-40 bg-white/95 sm:bg-transparent backdrop-blur sm:backdrop-blur-none border-t sm:border-0 border-gray-200 p-3 sm:p-0 flex gap-3 sm:justify-between"
             style="padding-bottom: max(.75rem, env(safe-area-inset-bottom))">
            <a href="{{ route('purchases.products.index') }}" class="px-6 py-3.5 rounded-xl bg-white border border-gray-300 text-gray-700 font-semibold text-center">Annuler</a>
            <button type="submit" class="flex-1 sm:flex-none sm:px-10 py-3.5 rounded-xl bg-indigo-700 hover:bg-indigo-800 text-white font-bold text-base">
                <i class="fas fa-floppy-disk mr-2"></i>{{ $submitLabel }}
            </button>
        </div>
    </form>
</div>

<template id="variantTemplate">
    @include('parameters.products._variant', ['i' => '__I__', 'v' => []] + $shared)
</template>

<script>
(function () {
    const OTHER = @json($OTHER);
    const $id = id => document.getElementById(id);
    const list = $id('variants'), unitSel = $id('unit_id'), toggle = $id('manyToggle');
    const num = v => parseFloat(String(v || '').replace(',', '.')) || 0;
    const cards = () => [...list.querySelectorAll('.variant-card')];
    let seq = 1000;

    const unitSymbol = () => {
        const m = (unitSel.options[unitSel.selectedIndex]?.text || '').match(/\(([^)]+)\)\s*$/);
        return m ? m[1].trim() : '';
    };
    const unitOptions = low => low === 'g' ? ['g', 'kg'] : low === 'ml' ? ['ml', 'l'] : low ? [low] : [];
    const unitLabel = u => u === 'l' ? 'L' : u === 'ml' ? 'mL' : u;
    const factor = sel => { const b = unitSymbol().toLowerCase(), u = sel.value; return (b === 'g' && u === 'kg') || (b === 'ml' && u === 'l') ? 1000 : 1; };

    // Pluriel simple du nom court : bocal → bocaux, « Carton · Delicia » → cartons
    function plural(name, n) {
        name = String(name || '').trim().split(/\s+(?:de|d'|\(|·)\s*/)[0].toLowerCase();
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
    // 4800 g → « 4,80 kg » ; 400 g → « 400 g »
    function pretty(q) {
        const low = unitSymbol().toLowerCase();
        if (low === 'g' && q >= 1000) return fr(q / 1000, 2) + ' kg';
        if (low === 'ml' && q >= 1000) return fr(q / 1000, 2) + ' L';
        return fr(q, 0) + ' ' + unitSymbol();
    }

    const block = (card, lvl) => card.querySelector('.pkg-block[data-level="' + lvl + '"]');
    const typeSel = (card, lvl) => block(card, lvl).querySelector('.pkg-type');
    const typeName = (card, lvl) => {
        const s = typeSel(card, lvl);
        if (!s.value) return '';
        if (s.value === OTHER) return block(card, lvl).querySelector('.pkg-other').value.trim();
        return (s.options[s.selectedIndex]?.text || '').trim();
    };

    function fillUnits() {
        const opts = unitOptions(unitSymbol().toLowerCase());
        document.querySelectorAll('#variants .pkg-unit').forEach(sel => {
            const cur = sel.value;
            sel.innerHTML = '';
            opts.forEach(u => sel.add(new Option(unitLabel(u), u)));
            if (opts.includes(cur)) sel.value = cur;
        });
        const low = unitSymbol().toLowerCase();
        $id('min_stock_unit').textContent = ({ g: 'kg', ml: 'L' })[low] || unitSymbol();
    }

    // Calcule une variante ; renvoie { outerBase, innerCount } pour le résumé
    function refreshCard(card) {
        const hasOuter = !!typeSel(card, 'outer').value, hasInner = !!typeSel(card, 'inner').value;
        ['outer', 'inner'].forEach(lvl => {
            const b = block(card, lvl), on = !!typeSel(card, lvl).value, isOther = typeSel(card, lvl).value === OTHER;
            b.querySelectorAll('.pkg-detail').forEach(el => el.classList.toggle('hidden', !on));
            b.querySelector('.pkg-empty').classList.toggle('hidden', on);
            b.querySelector('.pkg-remove').classList.toggle('invisible', !on);
            b.querySelector('.pkg-other').classList.toggle('hidden', !isOther);
            b.querySelector('.pkg-write').classList.toggle('hidden', isOther);
            b.classList.toggle('bg-gray-50', !on);
            const code = b.querySelector('.pkg-barcode').value.trim(), st = b.querySelector('.pkg-code-state');
            st.innerHTML = code ? '<i class="fas fa-circle-check"></i> Code enregistré' : '<i class="far fa-circle"></i> Pas de code';
            st.className = 'pkg-code-state text-[11px] font-semibold ' + (code ? 'text-emerald-600' : 'text-gray-400');
        });

        const ob = block(card, 'outer');
        ob.querySelector('.outer-by-count').classList.toggle('hidden', !hasInner);
        ob.querySelector('.outer-by-qty').classList.toggle('hidden', hasInner);
        const count = num(ob.querySelector('.outer-count').value);
        ob.querySelector('.outer-count-suffix').textContent = hasInner ? plural(typeName(card, 'inner') || 'unité', Math.max(count, 2)) : '';

        const iu = card.querySelector('.inner-unit'), innerShown = num(card.querySelector('.inner-qty').value);
        const innerBase = innerShown * factor(iu);
        const innerTxt = innerShown ? fr(innerShown, 0) + ' ' + unitLabel(iu.value) : '…';
        const on = typeName(card, 'outer'), inn = typeName(card, 'inner');
        let line = '', total = 0, res = { outerBase: 0, innerCount: 0, outers: 0 };

        if (hasOuter && hasInner) {
            line = '1 ' + plural(on, 1) + ' = <strong>' + (count ? fr(count, 0) : '…') + '</strong> × <strong>' + innerTxt + '</strong>';
            total = count * innerBase;
            res = { outerBase: total, innerCount: count, outers: 1 };
        } else if (hasOuter) {
            const q = num(card.querySelector('.outer-qty').value), u = card.querySelector('.outer-unit');
            line = '1 ' + plural(on, 1) + ' = <strong>' + (q ? fr(q, 0) + ' ' + unitLabel(u.value) : '…') + '</strong>';
            total = q * factor(u);
            res = { outerBase: total, innerCount: 0, outers: 1 };
        } else if (hasInner) {
            line = '1 ' + plural(inn, 1) + ' = <strong>' + innerTxt + '</strong>';
            total = innerBase;
            res = { outerBase: total, innerCount: 1, outers: 0 };
        } else {
            line = '<span class="text-slate-500">En vrac</span>';
        }
        card.querySelector('.calc-line').innerHTML = line;
        const t = card.querySelector('.calc-total');
        t.textContent = total ? pretty(total) : '';
        t.classList.toggle('hidden', !total);
        res.innerName = inn;
        res.outerName = on;
        return res;
    }

    function refresh() {
        const all = cards(), many = toggle.checked;
        let totalBase = 0, inner = 0, outers = 0, innerNames = new Set(), outerNames = new Set();
        all.forEach((card, k) => {
            card.querySelector('.variant-num').textContent = k + 1;
            card.querySelector('.variant-badge').classList.toggle('hidden', !many);
            card.querySelector('.variant-remove').classList.toggle('invisible', all.length < 2);
            card.querySelector('.brand-star').classList.toggle('hidden', !many);
            const r = refreshCard(card);
            totalBase += r.outerBase; inner += r.innerCount; outers += r.outers;
            if (r.innerName) innerNames.add(plural(r.innerName, 2));
            if (r.outerName) outerNames.add(plural(r.outerName, 2));
        });
        $id('addVariant').classList.toggle('hidden', !many);
        $id('variantsTitle').textContent = many ? 'Variantes par marque (conditionnements)' : 'Conditionnements et codes-barres';
        $id('summary').classList.toggle('hidden', !many);
        const n = all.length;
        $id('sumVariants').innerHTML = n + ' <span class="text-base font-normal">variante' + (n > 1 ? 's' : '') + ' (marques)</span>';
        const iName = innerNames.size === 1 ? [...innerNames][0] : 'contenants';
        const oName = outerNames.size === 1 ? [...outerNames][0] : 'conditionnements';
        $id('sumUnits').innerHTML = inner ? '<strong class="text-xl text-slate-900">' + fr(inner, 0) + '</strong> ' + iName + (outers ? ' par ' + outers + ' ' + (outers > 1 ? oName : plural(oName, 1)) : '') : '—';
        $id('sumTotal').innerHTML = totalBase ? '<strong class="text-xl text-slate-900">' + pretty(totalBase) + '</strong> au total' : '—';
    }

    // ── Listes de types : select2 avec saisie libre (« ➕ Créer « Barquette » ») ──
    function initTypes(scope) {
        jQuery(scope).find('.native-select').each(function () { if (jQuery(this).hasClass('select2-hidden-accessible')) jQuery(this).select2('destroy'); });
        jQuery(scope).find('.pkg-type').each(function () {
            const $s = jQuery(this);
            if ($s.hasClass('select2-hidden-accessible')) $s.select2('destroy');
            $s.select2({
                width: '100%',
                tags: true,
                language: { noResults: () => 'Aucun type trouvé' },
                createTag: p => {
                    const t = jQuery.trim(p.term);
                    if (!t) return null;
                    const exists = $s.find('option').filter((i, o) => o.text.trim().toLowerCase() === t.toLowerCase()).length;
                    return exists ? null : { id: '__new__' + t, text: '➕ Créer « ' + t + ' »', newTag: true, name: t };
                },
                insertTag: (data, tag) => data.splice(1, 0, tag),
            });
            $s.off('.pkg').on('select2:select.pkg', function (e) {
                const d = e.params.data;
                if (!d.newTag) return;
                $s.find('option[value^="__new__"]').remove();
                this.closest('.pkg-block').querySelector('.pkg-other').value = d.name;
                $s.val(OTHER).trigger('change');
            }).on('change.pkg', function () {
                refresh();
                const other = this.closest('.pkg-block').querySelector('.pkg-other');
                if (this.value === OTHER && !other.value) other.focus();
            });
        });
    }

    function addVariant() {
        const html = $id('variantTemplate').innerHTML.replaceAll('__I__', String(++seq));
        const wrap = document.createElement('div');
        wrap.innerHTML = html.trim();
        const card = wrap.firstElementChild;
        list.appendChild(card);
        fillUnits();
        refresh();
        // Après l'initialisation automatique des listes par le gabarit (qui suit l'ajout au DOM)
        setTimeout(() => { initTypes(card); refresh(); }, 0);
        card.scrollIntoView({ behavior: 'smooth', block: 'center' });
        card.querySelector('.variant-brand').focus({ preventScroll: true });
    }

    jQuery(function () {
        initTypes(list);
        jQuery(unitSel).on('change', () => { fillUnits(); refresh(); });
    });

    $id('addVariant').addEventListener('click', addVariant);
    toggle.addEventListener('change', () => {
        if (!toggle.checked && cards().length > 1) {
            alert('Ce produit a plusieurs variantes : supprimez-en d\'abord pour n\'en garder qu\'une.');
            toggle.checked = true;
        }
        refresh();
    });

    list.addEventListener('click', e => {
        const card = e.target.closest('.variant-card');
        if (!card) return;
        if (e.target.closest('.variant-remove')) {
            const brand = card.querySelector('.variant-brand').value.trim();
            if (cards().length > 1 && confirm('Supprimer la variante' + (brand ? ' « ' + brand + ' »' : '') + ' ?')) { card.remove(); refresh(); }
            return;
        }
        const rm = e.target.closest('.pkg-remove');
        if (rm) { jQuery(rm.closest('.pkg-block').querySelector('.pkg-type')).val('').trigger('change'); return; }
        const wr = e.target.closest('.pkg-write');
        if (wr) {
            const b = wr.closest('.pkg-block');
            jQuery(b.querySelector('.pkg-type')).val(OTHER).trigger('change');
            b.querySelector('.pkg-other').focus();
        }
    });
    // Photo : aperçu immédiat
    list.addEventListener('change', e => {
        const input = e.target.closest('.variant-file');
        if (!input || !input.files[0]) return;
        const card = input.closest('.variant-card'), img = card.querySelector('.variant-img');
        img.src = URL.createObjectURL(input.files[0]);
        img.classList.remove('hidden');
        card.querySelector('.variant-noimg').classList.add('hidden');
    });
    $id('productForm').addEventListener('input', refresh);
    $id('productForm').addEventListener('change', refresh);

    // Douchettes : « Entrée » après le code ne doit pas envoyer le formulaire
    document.addEventListener('keydown', e => {
        if (e.key === 'Enter' && e.target.matches('.pkg-barcode')) e.preventDefault();
    });

    const consumable = $id('is_consumable'), price = $id('sale_price');
    consumable.addEventListener('change', () => { if (!consumable.checked) price.value = ''; });

    fillUnits();
    refresh();
})();
</script>

{{-- Caméra pour les codes-barres (les boutons sont déjà à côté de chaque champ) --}}
@include('partials.barcode-camera', ['selector' => '.pkg-barcode'])

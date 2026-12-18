{{--
    Fiche produit (création et modification), lisible sur téléphone, tablette et ordinateur.
    Un produit peut exister en plusieurs variantes par marque (Cartier, Delicia…) : chacune a son
    conditionnement extérieur (carton…), son contenant unitaire (bocal…) et leurs codes-barres.
    Le stock reste commun au produit, dans son unité de stock ; chaque variante a son seuil d'alerte,
    et le seuil du produit est leur somme.
    Variables : $product (null en création), $units, $categories, $outerTypes, $innerTypes, $variants,
                $action, $method, $title, $submitLabel.
--}}
@php
    use App\Http\Controllers\ProductController;
    $OTHER = ProductController::OTHER;
    $input = 'w-full px-3 py-2.5 border border-gray-300 rounded-xl bg-white text-base focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $label = 'block text-sm font-bold text-gray-800 mb-1';

    $currentUnit = $units->firstWhere('id', old('unit_id', $product->unit_id ?? null));
    $baseSymbol = $currentUnit->symbol ?? '';
    $unitChoices = \App\Support\Qty::inputUnits($baseSymbol);
    $defaultUnit = strtolower($baseSymbol);

    // Après une erreur : on réaffiche ce qui a été saisi (sans les photos)
    $rows = old('variants') !== null ? array_values(old('variants')) : $variants;
    $shared = compact('outerTypes', 'innerTypes', 'unitChoices', 'defaultUnit', 'OTHER');
    $heroImg = $variants[0]['image_url'] ?? null;
    // Informations générales : ouvertes en création ou en cas d'erreur, repliables ensuite
    $infoOpen = !$product || $errors->hasAny(['name', 'product_category_id', 'unit_id', 'sale_price']);
@endphp

<style>
    /* Les flèches des champs nombre prennent la place de la valeur : on les retire */
    .no-spin { -moz-appearance: textfield; appearance: textfield; }
    .no-spin::-webkit-inner-spin-button, .no-spin::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
</style>
<div class="max-w-7xl mx-auto pb-36 md:pb-6 space-y-3 sm:space-y-4">
    <div class="flex items-center gap-3">
        <a href="{{ route('purchases.products.index') }}" class="w-10 h-10 shrink-0 rounded-xl bg-white shadow-sm border border-gray-100 flex items-center justify-center text-indigo-600" aria-label="Retour">
            <i class="fas fa-arrow-left"></i>
        </a>
        <h1 class="text-xl sm:text-3xl font-extrabold text-slate-900 leading-tight">{{ $title }}</h1>
        @if($nextProduct ?? null)
            <a href="{{ route('purchases.products.edit', $nextProduct) }}" title="Passer au produit suivant sans enregistrer : {{ $nextProduct->name }}"
               class="ml-auto min-w-0 inline-flex items-center gap-2 px-3 sm:px-4 py-2.5 rounded-xl bg-white border border-gray-200 shadow-sm text-indigo-700 font-semibold text-sm hover:bg-indigo-50">
                <span class="hidden sm:inline truncate max-w-[16rem]">Passer au suivant : {{ $nextProduct->name }}</span><span class="sm:hidden">Suivant</span><i class="fas fa-arrow-right"></i>
            </a>
        @endif
    </div>

    @if($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 text-sm space-y-1">
            @foreach($errors->all() as $e)<p><i class="fas fa-triangle-exclamation mr-1"></i>{{ $e }}</p>@endforeach
        </div>
    @endif

    <form action="{{ $action }}" method="POST" id="productForm" enctype="multipart/form-data" class="space-y-3 sm:space-y-4">
        @csrf
        @if($method !== 'POST') @method($method) @endif

        {{-- ── Carte produit : photo, nom, catégorie, unité ─────────────── --}}
        <section class="bg-white rounded-2xl shadow-sm border border-slate-100 p-3 sm:p-5 flex items-center gap-3 sm:gap-6">
            <div class="w-20 h-20 sm:w-32 sm:h-28 shrink-0 rounded-xl bg-slate-50 flex items-center justify-center overflow-hidden">
                <img id="heroImg" src="{{ $heroImg }}" alt="" class="w-full h-full object-contain {{ $heroImg ? '' : 'hidden' }}">
                <i id="heroIcon" class="fas fa-jar text-4xl text-slate-300 {{ $heroImg ? 'hidden' : '' }}"></i>
            </div>
            <div class="min-w-0 flex-1 flex flex-col md:flex-row md:items-center gap-2 md:gap-6">
                <div class="min-w-0">
                    <h2 id="heroName" class="text-xl sm:text-3xl font-extrabold text-slate-900 leading-tight break-words">{{ $product->name ?? 'Nouveau produit' }}</h2>
                    <span class="inline-block mt-1.5 rounded-lg bg-slate-100 px-2.5 py-1 text-xs sm:text-sm text-slate-700">Catégorie : <strong id="heroCat" class="text-slate-900"></strong></span>
                </div>
                <p class="hidden sm:flex items-center gap-2 text-sm text-slate-700 whitespace-nowrap md:border-l md:border-slate-200 md:pl-6">
                    <i class="fas fa-cube text-slate-500"></i>Unité de stock : <strong id="heroUnit" class="text-slate-900"></strong>
                </p>
            </div>
        </section>

        {{-- ── Informations générales (repliable) ─────────────────────── --}}
        <section class="bg-white rounded-2xl shadow-sm border border-slate-100">
            <button type="button" id="infoToggle" class="w-full flex items-center justify-between gap-3 px-4 sm:px-5 py-3.5 text-left">
                <span class="text-base sm:text-lg font-bold text-slate-900"><i class="fas fa-clipboard-list mr-2 text-indigo-600"></i>Informations générales du produit</span>
                <i id="infoChevron" class="fas fa-chevron-down text-slate-500 transition-transform"></i>
            </button>
            <div id="infoBody" class="px-4 sm:px-5 pb-5 space-y-4 border-t border-slate-100 pt-4" data-open="{{ $infoOpen ? '1' : '' }}">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label for="name" class="{{ $label }}">Nom du produit <span class="text-red-500">*</span></label>
                        <input type="text" id="name" name="name" required placeholder="Ex : Olives noires entières"
                               value="{{ old('name', $product->name ?? '') }}" class="{{ $input }} @error('name') border-red-500 @enderror">
                    </div>
                    <div>
                        <label for="product_category_id" class="{{ $label }}">Catégorie <span class="text-red-500">*</span></label>
                        <select id="product_category_id" name="product_category_id" required style="width:100%" class="{{ $input }}">
                            <option value="">— Choisir —</option>
                            @foreach($categories as $c)
                                <option value="{{ $c->id }}" @selected(old('product_category_id', $product->product_category_id ?? null) == $c->id)>{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="unit_id" class="{{ $label }}">Unité de stock <span class="text-red-500">*</span></label>
                        <select id="unit_id" name="unit_id" required style="width:100%" class="{{ $input }} @error('unit_id') border-red-500 @enderror">
                            <option value="">— Choisir l'unité —</option>
                            @foreach($units as $unit)
                                <option value="{{ $unit->id }}" @selected(old('unit_id', $product->unit_id ?? null) == $unit->id)>{{ $unit->name }} ({{ $unit->symbol }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 md:items-end">
                    <label class="flex items-center gap-3 rounded-xl bg-amber-50 border border-amber-200 px-3 py-2.5 font-semibold text-gray-800 cursor-pointer">
                        <input type="checkbox" id="is_consumable" name="is_consumable" value="1" @checked(old('is_consumable', $product->is_consumable ?? false))
                               class="w-5 h-5 rounded border-gray-300 text-amber-600 focus:ring-amber-500">
                        Vendable en POS catering
                    </label>
                    <div>
                        <label for="sale_price" class="{{ $label }}">Prix de vente unitaire (MRU)</label>
                        <input type="number" id="sale_price" name="sale_price" min="0" step="0.01" inputmode="decimal" placeholder="Ex : 150"
                               value="{{ old('sale_price', $product->sale_price ?? '') }}" class="{{ $input }} @error('sale_price') border-red-500 @enderror">
                    </div>
                </div>
            </div>
        </section>

        {{-- ── Variantes par marque ───────────────────────────────────── --}}
        <section class="bg-indigo-50/40 rounded-2xl border border-indigo-100 p-2.5 sm:p-4 space-y-3">
            <div class="flex items-center justify-between gap-3 px-1">
                <h2 class="text-base sm:text-xl font-bold text-slate-900 flex items-center">
                    <span class="inline-flex w-8 h-8 sm:w-10 sm:h-10 rounded-full bg-indigo-600 text-white items-center justify-center mr-2 sm:mr-3"><i class="fas fa-cube"></i></span>
                    Variantes par marque&nbsp;<span id="variantCount"></span>
                </h2>
                <button type="button" id="addVariant" class="inline-flex items-center justify-center gap-2 w-10 h-10 sm:w-auto sm:h-auto sm:px-4 sm:py-2.5 rounded-xl bg-indigo-700 hover:bg-indigo-800 text-white font-bold" title="Ajouter une variante">
                    <i class="fas fa-plus"></i><span class="hidden sm:inline">Ajouter une variante</span>
                </button>
            </div>

            <div id="variants" class="space-y-3">
                @foreach($rows as $i => $v)
                    @include('parameters.products._variant', ['i' => $i, 'v' => $v] + $shared)
                @endforeach
            </div>

            {{-- Résumé des variantes --}}
            <div class="rounded-2xl bg-white border border-indigo-100 overflow-hidden">
                <button type="button" id="sumToggle" class="w-full md:hidden flex items-center justify-between px-4 py-2.5 font-bold text-slate-900">
                    <span><i class="fas fa-cube text-indigo-600 mr-2"></i>Résumé</span><i id="sumChevron" class="fas fa-chevron-up text-slate-500 transition-transform"></i>
                </button>
                <div id="sumBody" class="grid grid-cols-3 md:flex md:items-center md:divide-x divide-slate-200 border-t md:border-t-0 border-slate-100 md:px-2 md:py-3 text-center md:text-left">
                    <p class="hidden md:block md:pr-4 xl:pr-8 md:pl-3 font-bold text-slate-900 text-lg whitespace-nowrap"><i class="fas fa-cube text-indigo-600 mr-2"></i>Résumé des variantes</p>
                    <p class="py-2.5 md:px-4 xl:px-8 md:whitespace-nowrap text-slate-700"><i class="fas fa-tag text-slate-500 block md:inline text-lg md:text-base md:mr-2"></i><strong id="sumVariants" class="text-lg md:text-xl text-slate-900"></strong> <span id="sumVariantsLbl" class="text-sm"></span></p>
                    <p class="py-2.5 md:px-4 xl:px-8 md:whitespace-nowrap text-slate-700 border-x md:border-x-0 border-slate-100"><i class="fas fa-box text-slate-500 block md:inline text-lg md:text-base md:mr-2"></i><strong id="sumUnits" class="text-lg md:text-xl text-slate-900"></strong> <span id="sumUnitsLbl" class="text-sm"></span></p>
                    <p class="py-2.5 md:px-4 xl:px-8 md:whitespace-nowrap text-slate-700"><i class="fas fa-weight-hanging text-slate-500 block md:inline text-lg md:text-base md:mr-2"></i><strong id="sumTotal" class="text-lg md:text-xl text-slate-900"></strong> <span class="hidden md:inline text-sm">(total)</span></p>
                </div>
                {{-- Seuil du produit = somme des seuils des variantes --}}
                <p id="sumMin" class="border-t border-slate-100 bg-amber-50/60 px-4 py-2.5 text-sm text-slate-700"></p>
            </div>
        </section>

        {{-- ── Enregistrer : fixé en bas sur téléphone ──────────────────── --}}
        <div class="fixed md:static bottom-0 inset-x-0 z-40 bg-white/95 md:bg-transparent backdrop-blur md:backdrop-blur-none border-t md:border-0 border-gray-200 p-3 md:p-0 flex flex-col sm:flex-row gap-2 sm:gap-3"
             style="padding-bottom: max(.75rem, env(safe-area-inset-bottom))">
            <a href="{{ route('purchases.products.index') }}" class="hidden md:inline-block md:mr-auto px-8 py-3 rounded-xl bg-white border border-gray-300 text-gray-700 font-semibold text-center">Annuler</a>
            <button type="submit" class="flex-1 md:flex-none md:px-10 py-3.5 rounded-xl bg-indigo-700 hover:bg-indigo-800 text-white font-bold text-base">
                <i class="fas fa-floppy-disk mr-2"></i>{{ $submitLabel }}
            </button>
            @if($nextProduct ?? null)
                <button type="submit" name="next_product" value="{{ $nextProduct->id }}" title="Suivant : {{ $nextProduct->name }}"
                        class="flex-1 md:flex-none md:px-8 py-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-base">
                    Enregistrer et modifier le suivant<i class="fas fa-arrow-right ml-2"></i>
                </button>
            @endif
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
    const list = $id('variants'), unitSel = $id('unit_id'), catSel = $id('product_category_id');
    const num = v => parseFloat(String(v || '').replace(',', '.')) || 0;
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const cards = () => [...list.querySelectorAll('.variant-card')];
    const mobile = () => !window.matchMedia('(min-width: 768px)').matches;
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
    const cap = s => s ? s.charAt(0).toUpperCase() + s.slice(1) : s;
    const fr = (n, d) => n.toLocaleString('fr-FR', { minimumFractionDigits: d, maximumFractionDigits: d === 0 ? 3 : d });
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

    // ── Téléphone : variante en résumé, ouverte (champs) ou repliée ──
    const MOBILE_HIDE = 'max-md:hidden';
    function setMode(card, mode) { // 'summary' | 'open' | 'collapsed'
        card.dataset.mode = mode;
        card.querySelector('.v-summary').classList.toggle(MOBILE_HIDE, mode !== 'summary');
        card.querySelectorAll('.v-field').forEach(el => el.classList.toggle(MOBILE_HIDE, mode !== 'open'));
        card.querySelector('.v-calc').classList.toggle(MOBILE_HIDE, mode === 'collapsed');
        card.querySelector('.v-done').classList.toggle('hidden', mode !== 'open');
        card.querySelector('.v-chevron i').classList.toggle('-rotate-90', mode === 'collapsed');
    }

    function fillUnits() {
        const opts = unitOptions(unitSymbol().toLowerCase());
        document.querySelectorAll('#variants .pkg-unit').forEach(sel => {
            const cur = sel.value;
            sel.innerHTML = '';
            opts.forEach(u => sel.add(new Option(unitLabel(u), u)));
            if (opts.includes(cur)) sel.value = cur;
        });
    }

    function refreshCard(card) {
        const hasOuter = !!typeSel(card, 'outer').value, hasInner = !!typeSel(card, 'inner').value;
        ['outer', 'inner'].forEach(lvl => {
            const b = block(card, lvl), on = !!typeSel(card, lvl).value, isOther = typeSel(card, lvl).value === OTHER;
            b.querySelectorAll('.pkg-detail').forEach(el => el.classList.toggle('hidden', !on));
            b.querySelector('.pkg-empty').classList.toggle('hidden', on);
            b.querySelector('.pkg-remove').classList.toggle('invisible', !on);
            b.querySelector('.pkg-other').classList.toggle('hidden', !isOther);
            b.querySelector('.pkg-write').classList.toggle('hidden', isOther);
        });

        const ob = block(card, 'outer');
        ob.querySelector('.outer-by-count').classList.toggle('hidden', !hasInner);
        ob.querySelector('.outer-by-qty').classList.toggle('hidden', hasInner);
        const count = num(ob.querySelector('.outer-count').value);
        const on = typeName(card, 'outer'), inn = typeName(card, 'inner');
        ob.querySelector('.outer-count-suffix').textContent = hasInner ? plural(inn || 'unité', Math.max(count, 2)) : '';

        const iu = card.querySelector('.inner-unit'), innerShown = num(card.querySelector('.inner-qty').value);
        const innerBase = innerShown * factor(iu);
        const innerTxt = innerShown ? fr(innerShown, 0) + ' ' + unitLabel(iu.value) : '…';
        const oq = num(card.querySelector('.outer-qty').value), ou = card.querySelector('.outer-unit');
        const outerTxt = hasInner ? (count ? fr(count, 0) : '…') + ' ' + plural(inn, Math.max(count, 2)) : (oq ? fr(oq, 0) + ' ' + unitLabel(ou.value) : '…');
        let line = '', total = 0, res = { outerBase: 0, innerCount: 0, outers: 0, innerName: inn, outerName: on };

        if (hasOuter && hasInner) {
            line = '1 ' + plural(on, 1) + ' = <strong>' + (count ? fr(count, 0) : '…') + '</strong> × <strong>' + innerTxt + '</strong>';
            total = count * innerBase;
            Object.assign(res, { outerBase: total, innerCount: count, outers: 1 });
        } else if (hasOuter) {
            line = '1 ' + plural(on, 1) + ' = <strong>' + outerTxt + '</strong>';
            total = oq * factor(ou);
            Object.assign(res, { outerBase: total, outers: 1 });
        } else if (hasInner) {
            line = '1 ' + plural(inn, 1) + ' = <strong>' + innerTxt + '</strong>';
            total = innerBase;
            Object.assign(res, { outerBase: total, innerCount: 1 });
        } else {
            line = '<span class="text-slate-500">En vrac</span>';
        }
        card.querySelector('.calc-line').innerHTML = line;
        const t = card.querySelector('.calc-total');
        t.textContent = total ? pretty(total) : '';
        t.classList.toggle('hidden', !total);

        // Résumé lisible (téléphone)
        const code = lvl => block(card, lvl).querySelector('.pkg-barcode').value.trim();
        const sumLine = (sel, html) => { card.querySelector(sel).innerHTML = html; };
        sumLine('.v-sum-outer', hasOuter ? esc(cap(plural(on, 1))) + ' : <strong>' + esc(outerTxt) + '</strong>' : '<span class="text-slate-400">Pas de carton</span>');
        sumLine('.v-sum-inner', hasInner ? esc(cap(plural(inn, 1))) + ' : <strong>' + esc(innerTxt) + '</strong>' : '<span class="text-slate-400">En vrac</span>');
        sumLine('.v-sum-icode', 'Code produit : ' + (hasInner && code('inner') ? '<strong class="font-mono">' + esc(code('inner')) + '</strong>' : '<span class="text-slate-400">—</span>'));
        sumLine('.v-sum-ocode', 'Code carton : ' + (hasOuter && code('outer') ? '<strong class="font-mono">' + esc(code('outer')) + '</strong>' : '<span class="text-slate-400">—</span>'));

        // Seuil d'alerte : en cartons, sinon en contenants, sinon en kg / L / pièces
        const low = unitSymbol().toLowerCase(), big = { g: 'kg', ml: 'L' }[low];
        const packName = hasOuter ? on : hasInner ? inn : '';
        const per = packName ? total : (big ? 1000 : 1);
        const minIn = card.querySelector('.v-min'), filled = minIn.value.trim() !== '', mc = num(minIn.value);
        const minUnit = packName ? plural(packName, filled ? mc : 2) : (big || unitSymbol() || 'unités');
        card.querySelector('.v-min-unit').textContent = minUnit;
        res.min = filled && per ? mc * per : 0;
        res.minTxt = filled ? fr(mc, 0) + ' ' + minUnit : '';
        const help = card.querySelector('.v-min-help');
        if (!filled) help.innerHTML = '<span class="text-slate-500">Vide : pas de seuil pour cette marque.</span>';
        else if (!per) help.innerHTML = '<span class="text-amber-700">Indiquez d\'abord la contenance.</span>';
        else help.innerHTML = packName ? '= <strong>' + pretty(res.min) + '</strong>. Alerte quand il en reste moins.' : 'Alerte quand il en reste moins.';
        sumLine('.v-sum-min', 'Seuil : ' + (filled ? '<strong>' + esc(res.minTxt) + '</strong>' + (packName && per ? ' (' + pretty(res.min) + ')' : '') : '<span class="text-slate-400">—</span>'));
        return res;
    }

    function refresh() {
        const all = cards();
        let totalBase = 0, inner = 0, outers = 0, minTotal = 0;
        const minParts = [];
        const innerNames = new Set();
        all.forEach((card, k) => {
            card.querySelector('.variant-num').textContent = k + 1;
            card.querySelectorAll('.variant-remove').forEach(b => b.classList.toggle('invisible', all.length < 2));
            const brand = card.querySelector('.variant-brand');
            brand.placeholder = all.length > 1 ? 'Marque (obligatoire)' : 'Marque (facultatif)';
            const r = refreshCard(card);
            totalBase += r.outerBase; inner += r.innerCount; outers += r.outers;
            if (r.innerName) innerNames.add(plural(r.innerName, 2));
            minTotal += r.min;
            if (r.minTxt) minParts.push((brand.value.trim() || 'Variante ' + (k + 1)) + ' : ' + r.minTxt);
        });
        $id('sumMin').innerHTML = '<i class="fas fa-bell text-amber-600 mr-1.5"></i>' + (minParts.length
            ? 'Seuil d\'alerte du produit : <strong>' + pretty(minTotal) + '</strong>'
              + (all.length > 1 ? ' <span class="text-slate-500">(' + esc(minParts.join(' + ')) + ')</span>' : '')
              + '. L\'alerte d\'achat part quand le stock total passe sous ce seuil.'
            : 'Aucun seuil saisi : l\'alerte d\'achat part par défaut à 3 emballages d\'achat.');
        const n = all.length;
        $id('variantCount').textContent = '(' + n + ')';
        $id('sumVariants').textContent = n;
        $id('sumVariantsLbl').textContent = 'variante' + (n > 1 ? 's' : '') + (window.matchMedia('(min-width: 768px)').matches ? ' (marques)' : '');
        $id('sumUnits').textContent = inner ? fr(inner, 0) : '—';
        $id('sumUnitsLbl').textContent = inner ? (innerNames.size === 1 ? [...innerNames][0] : 'contenants') : '';
        $id('sumTotal').textContent = totalBase ? pretty(totalBase) : '—';

        // Carte produit
        $id('heroName').textContent = $id('name').value.trim() || 'Nouveau produit';
        $id('heroCat').textContent = catSel.value ? catSel.options[catSel.selectedIndex].text : '—';
        $id('heroUnit').textContent = unitSel.value ? unitSel.options[unitSel.selectedIndex].text : '—';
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
        setMode(card, 'open');
        fillUnits();
        refresh();
        // Après l'initialisation automatique des listes par le gabarit (qui suit l'ajout au DOM)
        setTimeout(() => { initTypes(card); refresh(); }, 0);
        card.scrollIntoView({ behavior: 'smooth', block: 'start' });
        card.querySelector('.variant-brand').focus({ preventScroll: true });
    }

    jQuery(function () {
        initTypes(list);
        jQuery(unitSel).on('change', () => { fillUnits(); refresh(); });
        jQuery(catSel).on('change', refresh);
    });

    $id('addVariant').addEventListener('click', addVariant);

    list.addEventListener('click', e => {
        const card = e.target.closest('.variant-card');
        if (!card) return;
        if (e.target.closest('.variant-remove')) {
            const brand = card.querySelector('.variant-brand').value.trim();
            if (cards().length > 1 && confirm('Supprimer la variante' + (brand ? ' « ' + brand + ' »' : '') + ' ?')) { card.remove(); refresh(); }
            return;
        }
        if (e.target.closest('.v-edit-btn')) { setMode(card, 'open'); return; }
        if (e.target.closest('.v-done')) { setMode(card, 'summary'); card.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); return; }
        if (e.target.closest('.v-chevron')) { setMode(card, card.dataset.mode === 'collapsed' ? 'summary' : 'collapsed'); return; }
        if (e.target.closest('.v-focus-btn')) { const b = card.querySelector('.variant-brand'); b.focus(); b.select(); return; }
        const rm = e.target.closest('.pkg-remove');
        if (rm) { jQuery(rm.closest('.pkg-block').querySelector('.pkg-type')).val('').trigger('change'); return; }
        const wr = e.target.closest('.pkg-write');
        if (wr) {
            const b = wr.closest('.pkg-block');
            jQuery(b.querySelector('.pkg-type')).val(OTHER).trigger('change');
            b.querySelector('.pkg-other').focus();
        }
    });
    // Photo : aperçu immédiat (et dans la carte produit pour la 1re variante)
    list.addEventListener('change', e => {
        const input = e.target.closest('.variant-file');
        if (!input || !input.files[0]) return;
        const card = input.closest('.variant-card'), img = card.querySelector('.variant-img'), url = URL.createObjectURL(input.files[0]);
        img.src = url;
        img.classList.remove('hidden');
        card.querySelector('.variant-noimg').classList.add('hidden');
        if (cards()[0] === card) { $id('heroImg').src = url; $id('heroImg').classList.remove('hidden'); $id('heroIcon').classList.add('hidden'); }
    });
    $id('productForm').addEventListener('input', refresh);
    $id('productForm').addEventListener('change', refresh);

    // Sections repliables
    const infoBody = $id('infoBody');
    const setInfo = open => { infoBody.classList.toggle('hidden', !open); $id('infoChevron').classList.toggle('rotate-180', open); };
    $id('infoToggle').addEventListener('click', () => setInfo(infoBody.classList.contains('hidden')));
    setInfo(infoBody.dataset.open === '1' || !mobile());
    $id('sumToggle').addEventListener('click', () => {
        const open = $id('sumBody').classList.toggle('max-md:hidden');
        $id('sumChevron').classList.toggle('rotate-180', open);
    });

    // Douchettes : « Entrée » après le code ne doit pas envoyer le formulaire
    document.addEventListener('keydown', e => {
        if (e.key === 'Enter' && e.target.matches('.pkg-barcode')) e.preventDefault();
    });

    const consumable = $id('is_consumable'), price = $id('sale_price');
    consumable.addEventListener('change', () => { if (!consumable.checked) price.value = ''; });

    // Téléphone : variantes enregistrées en résumé ; nouvelles ou en erreur ouvertes
    cards().forEach(card => setMode(card, card.classList.contains('v-open') ? 'open' : 'summary'));
    fillUnits();
    refresh();
})();
</script>

{{-- Caméra pour les codes-barres (les boutons sont déjà à côté de chaque champ) --}}
@include('partials.barcode-camera', ['selector' => '.pkg-barcode'])

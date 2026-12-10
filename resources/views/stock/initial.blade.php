@extends('layouts.stock')

@section('title', 'Stock initial')
@section('header', 'Stock initial')

@section('content')
@php use App\Support\Qty; @endphp
<div class="py-4 max-w-3xl mx-auto space-y-4 pb-40">

    @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl px-4 py-3 text-base"><i class="fa-solid fa-circle-check mr-1"></i>{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="bg-amber-50 border border-amber-200 text-amber-800 rounded-xl px-4 py-3 text-base">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 text-base">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
    @endif

    <details class="bg-white rounded-xl border border-slate-100 px-4 py-3 text-sm text-slate-600">
        <summary class="cursor-pointer font-semibold text-slate-700"><i class="fa-solid fa-circle-info text-emerald-600 mr-1"></i>Comment ça marche ?</summary>
        <ol class="list-decimal ml-5 mt-2 space-y-1 leading-relaxed">
            <li><strong>Scannez</strong> le code-barres du produit ou de son emballage (carton, sac…), ou cherchez-le par son nom.</li>
            <li>Indiquez <strong>combien de cartons et combien de contenants</strong> (bocaux, bouteilles…) vous avez comptés : le total se calcule tout seul. Puis <strong>Ajouter à l'inventaire</strong>.</li>
            <li><strong>Enregistrer</strong> : la quantité saisie <strong>devient</strong> le stock du produit dans le magasin.</li>
        </ol>
    </details>

    {{-- Magasin (Stock Catering / Economat par défaut) --}}
    @if($stocks->count() > 1)
    <form method="GET" action="{{ route('stock.initial') }}" class="bg-white rounded-xl border border-slate-100 shadow-sm p-4">
        <label class="block text-sm font-bold text-slate-700 mb-1.5">Magasin</label>
        <select name="stock_id" id="stockSelect" style="width:100%" onchange="this.form.submit()">
            @foreach($stocks as $s)<option value="{{ $s->id }}" @selected($s->id === $stock->id)>{{ $s->name }}</option>@endforeach
        </select>
    </form>
    @endif

    {{-- ── 1. Scanner ─────────────────────────────────────────────────── --}}
    <section class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 space-y-3">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-base font-bold text-slate-800"><i class="fa-solid fa-barcode mr-1 text-slate-500"></i>Scanner un produit</h2>
            <span class="text-xs text-slate-500 truncate">Magasin : <strong class="text-slate-700">{{ $stock->name }}</strong></span>
        </div>
        <div class="flex gap-2">
            <input type="text" id="scanCode" data-bc-cam="1" data-bc-label="Stock initial : produit ou emballage"
                   inputmode="numeric" autocomplete="off" maxlength="64" placeholder="Code-barres"
                   class="flex-1 min-w-0 px-4 py-3.5 border border-slate-300 rounded-xl bg-white font-mono text-base focus:outline-none focus:ring-2 focus:ring-emerald-400">
            <button type="button" class="bc-cam-btn shrink-0 inline-flex items-center justify-center gap-2 px-5 rounded-xl bg-slate-800 hover:bg-slate-900 active:bg-slate-900 text-white text-base font-bold" title="Scanner avec la caméra">
                <i class="fa-solid fa-camera"></i><span>Scanner</span>
            </button>
        </div>
        <p id="scanMsg" class="hidden text-sm rounded-xl px-3 py-2.5"></p>
        <label class="flex items-start gap-3 text-sm text-slate-600 bg-slate-50 rounded-xl px-3 py-2.5 cursor-pointer">
            <input type="checkbox" id="countMode" class="mt-0.5 w-5 h-5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
            <span><strong class="text-slate-800">Compter en scannant</strong> : chaque scan ajoute directement 1 à la liste (pratique pour compter carton par carton).</span>
        </label>
    </section>

    {{-- ── 2. Produit choisi : emballage + quantité ───────────────────── --}}
    <section class="bg-white rounded-2xl border border-emerald-200 shadow-sm p-4 space-y-4">
        <div>
            <label for="prod" class="block text-sm font-bold text-slate-700 mb-1.5"><i class="fa-solid fa-magnifying-glass text-emerald-600 mr-1"></i>Ou chercher par nom</label>
            <select id="prod" style="width:100%">
                <option value="">— Rechercher un produit —</option>
                @foreach($catalog as $p)<option value="{{ $p['id'] }}">{{ $p['name'] }}{{ $p['brand'] ? ' (' . $p['brand'] . ')' : '' }}{{ $p['ref'] ? ' · ' . $p['ref'] : '' }}</option>@endforeach
            </select>
        </div>

        <div id="picked" class="hidden space-y-4">
            {{-- Fiche du produit : unité de stock et conditionnements --}}
            <div class="rounded-xl bg-emerald-50 border border-emerald-100 p-4 flex items-center gap-4">
                <div class="w-14 h-14 shrink-0 rounded-xl bg-white shadow-sm flex items-center justify-center text-2xl text-emerald-700"><i class="fa-solid fa-jar"></i></div>
                <div class="min-w-0">
                    <p id="pickedName" class="text-lg sm:text-xl font-bold text-slate-900 leading-tight"></p>
                    <p id="pickedUnit" class="text-sm text-slate-700 mt-1"></p>
                    <p id="pickedSummary" class="text-sm text-slate-700"></p>
                    <p id="cur" class="text-sm text-slate-500 mt-0.5"></p>
                </div>
            </div>

            {{-- Saisie du stock compté : une ligne par conditionnement --}}
            <div>
                <h3 class="text-base font-bold text-slate-900 mb-2"><i class="fa-solid fa-cubes text-indigo-600 mr-1"></i>Saisie du stock compté</h3>
                <div id="packs" class="space-y-2"></div>
            </div>

            <div class="rounded-xl bg-indigo-50 border border-indigo-100 px-4 py-3 flex flex-wrap items-center justify-between gap-2">
                <p class="font-bold text-slate-900 text-base"><i class="fa-solid fa-calculator text-indigo-600 mr-2 text-lg"></i>Total inventorié</p>
                <p id="total" class="text-xl sm:text-2xl font-extrabold text-emerald-700">—</p>
            </div>

            <div class="flex gap-2">
                <button type="button" id="clearBtn" class="px-5 py-3.5 rounded-xl bg-slate-100 border border-slate-200 text-slate-600 font-semibold">Annuler</button>
                <button type="button" id="addBtn" disabled class="flex-1 py-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:bg-slate-300 text-white text-base font-bold">
                    <i class="fa-solid fa-plus mr-1"></i> Ajouter à l'inventaire
                </button>
            </div>
        </div>
    </section>

    {{-- ── 3. Liste à enregistrer ─────────────────────────────────────── --}}
    <form method="POST" action="{{ route('stock.adjustments.store') }}" id="saveForm" class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4">
        @csrf
        <input type="hidden" name="stock_id" value="{{ $stock->id }}">
        <input type="hidden" name="back" value="initial">
        <div id="hidden"></div>
        <h3 class="font-bold text-slate-800 text-base mb-2">À enregistrer dans « {{ $stock->name }} » <span id="countTitle" class="text-emerald-700"></span></h3>
        <div id="lines" class="space-y-3"></div>
        <p id="empty" class="text-center text-sm text-slate-400 py-6 border border-dashed border-slate-200 rounded-xl">Aucun produit pour l'instant. Scannez ou cherchez un produit.</p>

        <div class="fixed bottom-0 left-0 right-0 md:left-64 z-30 bg-white/95 backdrop-blur border-t border-slate-200 p-3 shadow-[0_-4px_12px_rgba(0,0,0,0.06)]"
             style="padding-bottom: max(.75rem, env(safe-area-inset-bottom))">
            <div class="max-w-3xl mx-auto flex flex-col sm:flex-row gap-2 sm:items-center">
                <input type="text" name="notes" maxlength="500" value="Stock initial" aria-label="Note"
                       class="flex-1 px-3 py-2.5 rounded-xl border border-slate-300 text-base focus:outline-none focus:ring-2 focus:ring-emerald-400">
                <button id="saveBtn" disabled class="px-5 py-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:bg-slate-300 text-white text-base font-bold">
                    <i class="fa-solid fa-floppy-disk mr-1"></i> Enregistrer <span id="count"></span>
                </button>
            </div>
        </div>
    </form>

    {{-- Dernières saisies --}}
    @if($recent->isNotEmpty())
    <section class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4">
        <h3 class="font-bold text-slate-700 text-base mb-2"><i class="fa-solid fa-clock-rotate-left text-slate-400 mr-1"></i>Dernières saisies</h3>
        <div class="divide-y divide-slate-100">
            @foreach($recent as $m)
                @php $u = $m->product->unit->symbol ?? ''; @endphp
                <div class="py-2.5 flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-semibold text-slate-800">{{ $m->product->name ?? '—' }}</p>
                        <p class="text-xs text-slate-500">{{ $m->notes }} · {{ $m->user->name ?? '—' }} · {{ $m->created_at->format('d/m/Y H:i') }}</p>
                    </div>
                    <strong class="shrink-0 text-base {{ $m->type === 'in' ? 'text-emerald-700' : 'text-red-600' }}">{{ $m->type === 'in' ? '+' : '−' }}{{ Qty::format($m->quantity, $u) }}</strong>
                </div>
            @endforeach
        </div>
    </section>
    @endif
</div>

@include('partials.barcode-camera', ['selector' => '#scanCode'])
@endsection

@push('scripts')
<script>
(function () {
    'use strict';
    const CATALOG = new Map(@json($catalog).map(p => [String(p.id), p]));
    const CURRENT = @json($current, JSON_FORCE_OBJECT);
    const nf = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 3 });
    const disp = u => ({ g: ['kg', 1000], ml: ['L', 1000] })[(u || '').toLowerCase()] || [u || 'unité', 1];
    const friendly = (q, u) => { const d = disp(u); return (d[1] > 1 && Math.abs(q) >= d[1]) ? nf.format(q / d[1]) + ' ' + d[0] : nf.format(q) + ' ' + (u || ''); };
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const norm = c => String(c || '').replace(/\s+/g, '');
    const num = v => parseFloat(String(v).replace(',', '.')) || 0;
    const $id = id => document.getElementById(id);
    const prod = $id('prod'), scan = $id('scanCode');
    const fr2 = n => n.toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    // Poids / volume lisible : 24000 g → « 24,00 kg », 400 g → « 400 g »
    const weight = (q, u) => { const d = disp(u); return (d[1] > 1 && Math.abs(q) >= d[1]) ? fr2(q / d[1]) + ' ' + d[0] : nf.format(q) + ' ' + (u || ''); };
    // Pluriel simple : bocal → bocaux, boîte métallique → boîtes métalliques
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

    // Index des codes-barres des emballages : code -> { pid, pack }.
    const CODES = new Map();
    CATALOG.forEach(p => {
        p.packagings.forEach(pp => { if (pp.barcode) CODES.set(norm(pp.barcode), { pid: String(p.id), pack: String(pp.id) }); });
    });

    // Contenant unitaire de la ligne (celui de la même variante / marque)
    const short = name => String(name || '').split(' · ')[0];

    // Lignes de comptage : pour chaque marque, son carton puis son contenant ; puis le vrac.
    function choices(p) {
        const d = disp(p.unit);
        const list = p.packagings.map(pp => {
            const inner = pp.inner && pp.level !== 'inner' ? pp.inner : null;
            const n = inner ? pp.qty / inner.qty : 0;
            return {
                id: String(pp.id), name: p.variants > 1 ? short(pp.name) : pp.name, f: pp.qty, level: pp.level,
                brand: pp.brand, variant: pp.variant,
                unitInner: pp.inner, // pour « 60 bocaux »
                icon: pp.level === 'outer' || n ? 'fa-box' : 'fa-jar',
                hint: n ? nf.format(n) + ' ' + plural(inner.name, n) + ' × ' + friendly(inner.qty, p.unit) : friendly(pp.qty, p.unit),
            };
        });
        list.push({ id: 'v', name: 'En vrac', f: d[1], hint: 'en ' + d[0], bulk: true, icon: 'fa-scale-balanced', variant: 'v' });
        return list;
    }

    let cur = null;          // produit choisi
    let counts = new Map();  // ligne (emballage) -> nombre compté
    let lines = new Map();   // "pid|pack" -> { pid, pack, name, f, n, bulk }

    const current = pid => CURRENT[pid] || 0;

    // « 60 bocaux » (si la ligne a un contenant unitaire) + poids
    function equals(c, base) {
        if (c.unitInner && !c.bulk) {
            const k = Math.round(base / c.unitInner.qty * 1000) / 1000;
            return { main: nf.format(k) + ' ' + plural(c.unitInner.name, k || 2), sub: weight(base, cur.unit), k, inner: plural(c.unitInner.name, 2) };
        }
        return { main: weight(base, cur.unit), sub: '' };
    }

    function rowHtml(c) {
        return '<div class="pack-row rounded-xl border border-slate-200 p-3 flex flex-wrap items-center gap-3" data-pack="' + c.id + '">' +
              '<div class="flex items-center gap-3 flex-1 min-w-[12rem]">' +
                '<span class="w-12 h-12 shrink-0 rounded-xl flex items-center justify-center text-2xl ' + (c.icon === 'fa-box' ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-600') + '"><i class="fa-solid ' + c.icon + '"></i></span>' +
                '<div class="min-w-0"><p class="font-bold text-slate-900 text-base leading-tight">' + esc(c.name) + '</p>' +
                '<p class="text-sm text-slate-500">(' + esc(c.hint) + ')</p></div>' +
              '</div>' +
              '<div class="flex items-center gap-2 ml-auto">' +
                '<button type="button" data-d="-1" class="w-11 h-11 rounded-xl bg-slate-100 active:bg-slate-200 text-2xl font-bold text-slate-700" aria-label="Moins">−</button>' +
                '<input type="number" inputmode="decimal" min="0" step="any" placeholder="0" class="pack-n w-20 sm:w-24 text-center font-bold text-xl border border-slate-300 rounded-xl py-2 focus:outline-none focus:ring-2 focus:ring-emerald-400">' +
                '<button type="button" data-d="1" class="w-11 h-11 rounded-xl bg-slate-100 active:bg-slate-200 text-2xl font-bold text-slate-700" aria-label="Plus">+</button>' +
                '<span class="text-xl font-bold text-slate-400 px-1">=</span>' +
                '<div class="pack-eq w-28 sm:w-32 rounded-xl px-2 py-1.5 text-center"></div>' +
              '</div>' +
            '</div>';
    }

    function pick(pid, keepCounts) {
        const next = CATALOG.get(String(pid)) || null;
        if (!keepCounts || !cur || !next || cur.id !== next.id) counts = new Map();
        cur = next;
        $id('picked').classList.toggle('hidden', !cur);
        if (!cur) return refresh();
        if (prod.value !== String(cur.id)) jQuery(prod).val(String(cur.id)).trigger('change.select2');
        $id('pickedName').textContent = cur.name + (cur.brand ? ' (' + cur.brand + ')' : '');
        $id('pickedUnit').innerHTML = 'Unité de stock : <strong>' + esc((cur.unit_name || cur.unit) + (cur.unit_name ? ' (' + cur.unit + ')' : '')) + '</strong>';
        $id('pickedSummary').innerHTML = cur.summary
            ? 'Conditionnements : <strong>' + cur.summary.split(' ; ').map(esc).join('</strong><br><strong>') + '</strong>'
            : 'Aucun conditionnement : comptez en vrac.';
        $id('cur').innerHTML = 'Stock actuel : <strong>' + esc(friendly(current(cur.id), cur.unit)) + '</strong>';
        // Plusieurs marques : un titre par marque au-dessus de ses lignes
        let html = '', lastVariant = null;
        choices(cur).forEach(c => {
            if (cur.variants > 1 && c.variant !== lastVariant) {
                html += '<p class="pt-1 text-sm font-bold text-indigo-800"><i class="fa-solid fa-tag mr-1"></i>' + (c.bulk ? 'Reste ouvert' : esc(c.brand || 'Sans marque')) + '</p>';
                lastVariant = c.variant;
            }
            html += rowHtml(c);
        });
        $id('packs').innerHTML = html;
        $id('packs').querySelectorAll('.pack-row').forEach(r => { const n = counts.get(r.dataset.pack); if (n) r.querySelector('.pack-n').value = n; });
        refresh();
    }

    function refresh() {
        if (!cur) { $id('addBtn').disabled = true; return; }
        const list = choices(cur);
        let base = 0, plain = 0;              // plain : poids compté sans contenant (vrac, sac…)
        const units = new Map();               // « bocaux » -> nombre
        $id('packs').querySelectorAll('.pack-row').forEach(r => {
            const c = list.find(x => x.id === r.dataset.pack), n = counts.get(c.id) || 0, b = n * c.f;
            base += b;
            const eq = equals(c, b);
            if (n > 0) { if (eq.inner) units.set(eq.inner, (units.get(eq.inner) || 0) + eq.k); else plain += b; }
            r.classList.toggle('bg-emerald-50', n > 0); r.classList.toggle('border-emerald-300', n > 0);
            const box = r.querySelector('.pack-eq');
            box.className = 'pack-eq w-28 sm:w-32 rounded-xl px-2 py-1.5 text-center ' + (n > 0 ? 'bg-emerald-100' : 'bg-slate-50');
            box.innerHTML = '<p class="font-bold leading-tight ' + (n > 0 ? 'text-emerald-800' : 'text-slate-400') + '">' + esc(eq.main) + '</p>' +
                (eq.sub ? '<p class="text-xs ' + (n > 0 ? 'text-emerald-700' : 'text-slate-400') + '">' + esc(eq.sub) + '</p>' : '');
        });
        base = Math.round(base * 100) / 100;
        // « 63 bocaux = 25,20 kg » quand tout est compté en un seul type de contenant
        $id('total').textContent = base <= 0 ? '—'
            : units.size === 1 && plain === 0 ? nf.format([...units.values()][0]) + ' ' + [...units.keys()][0] + ' = ' + weight(base, cur.unit)
            : weight(base, cur.unit);
        $id('addBtn').disabled = base <= 0;
    }

    function setCount(pack, n) {
        n = Math.max(0, Math.round(n * 1000) / 1000);
        if (n > 0) counts.set(pack, n); else counts.delete(pack);
        const input = $id('packs').querySelector('.pack-row[data-pack="' + pack + '"] .pack-n');
        if (input && num(input.value) !== n) input.value = n || '';
        refresh();
    }

    function message(text, kind) {
        const m = $id('scanMsg');
        m.innerHTML = text;
        m.className = 'text-sm rounded-xl px-3 py-2.5 ' + ({ ok: 'bg-emerald-50 text-emerald-800 border border-emerald-200', err: 'bg-red-50 text-red-700 border border-red-200' }[kind]);
    }

    function addLine(pid, pack, n) {
        const p = CATALOG.get(String(pid)), c = choices(p).find(x => x.id === pack);
        if (!p || !c || n <= 0) return;
        const key = p.id + '|' + c.id;
        const l = lines.get(key) || { pid: String(p.id), pack: c.id, name: c.brand && p.variants > 1 ? c.name + ' · ' + c.brand : c.name, f: c.f, n: 0, bulk: !!c.bulk };
        l.n = Math.round((l.n + n) * 1000) / 1000;
        lines.set(key, l);
        render(key);
    }

    // ── Scan (douchette, clavier ou caméra) ──────────────────────────────
    function onScan() {
        const code = norm(scan.value);
        if (!code) return;
        scan.value = '';
        const hit = CODES.get(code);
        if (!hit) {
            message('<i class="fa-solid fa-triangle-exclamation mr-1"></i>Code <strong>' + esc(code) + '</strong> inconnu : il n\'est mis sur aucun produit. Cherchez le produit par son nom, et ajoutez ce code sur sa fiche produit.', 'err');
            return;
        }
        const p = CATALOG.get(hit.pid), c = choices(p).find(x => x.id === hit.pack);
        if ($id('countMode').checked) {
            addLine(hit.pid, hit.pack, 1);
            const l = lines.get(p.id + '|' + c.id);
            message('<i class="fa-solid fa-circle-check mr-1"></i><strong>' + esc(p.name) + '</strong> · ' + esc(c.name) + ' : <strong>' + nf.format(l.n) + '</strong> compté(s)', 'ok');
            return;
        }
        // Chaque scan ajoute 1 sur la ligne de l'emballage scanné (carton ou bocal)
        pick(hit.pid, true);
        setCount(hit.pack, (counts.get(hit.pack) || 0) + 1);
        message('<i class="fa-solid fa-circle-check mr-1"></i><strong>' + esc(p.name) + '</strong> · ' + esc(c.name) + ' +1. Corrigez les nombres si besoin, puis « Ajouter à l\'inventaire ».', 'ok');
        $id('picked').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    scan.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); onScan(); } });
    scan.addEventListener('change', onScan); // caméra : le champ est rempli puis « change »

    // ── Choix manuel ─────────────────────────────────────────────────────
    jQuery(prod).on('change', function () {
        if (cur && String(cur.id) === this.value) return;
        pick(this.value);
        if (cur) setTimeout(() => $id('packs').querySelector('.pack-n')?.focus(), 50);
    });
    $id('packs').addEventListener('click', e => {
        const b = e.target.closest('button[data-d]');
        if (!b) return;
        const pack = b.closest('.pack-row').dataset.pack;
        setCount(pack, (counts.get(pack) || 0) + (+b.dataset.d));
    });
    $id('packs').addEventListener('input', e => {
        const i = e.target.closest('.pack-n');
        if (!i) return;
        const n = Math.max(0, num(i.value));
        if (n > 0) counts.set(i.closest('.pack-row').dataset.pack, n); else counts.delete(i.closest('.pack-row').dataset.pack);
        refresh();
    });
    $id('packs').addEventListener('keydown', e => {
        if (e.key === 'Enter' && e.target.closest('.pack-n')) { e.preventDefault(); if (!$id('addBtn').disabled) $id('addBtn').click(); }
    });

    function reset() {
        cur = null; counts = new Map();
        jQuery(prod).val('').trigger('change.select2');
        $id('picked').classList.add('hidden');
    }
    $id('clearBtn').addEventListener('click', reset);
    $id('addBtn').addEventListener('click', () => {
        if (!cur || !counts.size) return;
        counts.forEach((n, pack) => addLine(cur.id, pack, n));
        message('<i class="fa-solid fa-circle-check mr-1"></i><strong>' + esc(cur.name) + '</strong> ajouté à l\'inventaire. Scannez le produit suivant.', 'ok');
        reset();
        if (window.matchMedia('(min-width: 768px)').matches) scan.focus();
        else $id('scanMsg').scrollIntoView({ behavior: 'smooth', block: 'center' });
    });

    // ── Liste (un bloc par produit, ses emballages s'additionnent) ────────
    function render(flashKey) {
        const byPid = new Map();
        lines.forEach((l, key) => { const g = byPid.get(l.pid) || []; g.push([key, l]); byPid.set(l.pid, g); });
        $id('lines').innerHTML = [...byPid.entries()].map(([pid, parts]) => {
            const p = CATALOG.get(pid), was = current(pid);
            const total = Math.round(parts.reduce((s, [, l]) => s + l.n * l.f, 0) * 100) / 100, delta = total - was;
            return '<div class="rounded-xl border border-slate-200 p-3' + (parts.some(([k]) => k === flashKey) ? ' bc-flash' : '') + '">' +
                '<p class="font-bold text-slate-800 text-base leading-tight">' + esc(p.name) + '</p>' +
                '<div class="mt-2 space-y-2">' + parts.map(([key, l]) =>
                    '<div class="flex flex-wrap items-center gap-2">' +
                    '<span class="w-full sm:w-auto sm:flex-1 min-w-0 text-sm font-semibold text-slate-600">' + esc(l.name) + (l.bulk ? ' (' + disp(p.unit)[0] + ')' : '') + '</span>' +
                    '<div class="flex items-center gap-2 ml-auto">' +
                    '<button type="button" data-k="' + esc(key) + '" data-d="-1" class="w-10 h-10 rounded-lg bg-slate-100 active:bg-slate-200 text-xl font-bold text-slate-700">−</button>' +
                    '<input type="number" inputmode="decimal" min="0" step="any" data-k="' + esc(key) + '" value="' + l.n + '" class="line-n w-20 text-center font-bold text-lg border border-slate-300 rounded-lg py-1.5">' +
                    '<button type="button" data-k="' + esc(key) + '" data-d="1" class="w-10 h-10 rounded-lg bg-slate-100 active:bg-slate-200 text-xl font-bold text-slate-700">+</button>' +
                    '<button type="button" data-k="' + esc(key) + '" data-del="1" class="w-10 h-10 rounded-lg text-red-500 hover:bg-red-50" title="Retirer"><i class="fa-solid fa-trash"></i></button>' +
                    '</div></div>').join('') + '</div>' +
                '<div class="mt-2 pt-2 border-t border-dashed border-slate-200 flex flex-wrap items-baseline justify-between gap-x-3 text-sm">' +
                '<span class="text-slate-500">' + esc(friendly(was, p.unit)) + ' → <strong class="text-emerald-700 text-base">' + esc(friendly(total, p.unit)) + '</strong></span>' +
                (was > 0 && delta !== 0 ? '<span class="text-xs font-semibold ' + (delta < 0 ? 'text-red-600' : 'text-amber-700') + '">remplace le stock (' + (delta > 0 ? '+' : '−') + esc(friendly(Math.abs(delta), p.unit)) + ')</span>' : '') +
                '</div></div>';
        }).join('');
        $id('hidden').innerHTML = [...byPid.entries()].map(([pid, parts]) =>
            '<input type="hidden" name="quantities[' + pid + ']" value="' + (Math.round(parts.reduce((s, [, l]) => s + l.n * l.f, 0) * 100) / 100) + '">').join('');
        const n = byPid.size;
        $id('empty').classList.toggle('hidden', n > 0);
        $id('saveBtn').disabled = n === 0;
        $id('count').textContent = n ? '(' + n + ')' : '';
        $id('countTitle').textContent = n ? '· ' + n + ' produit' + (n > 1 ? 's' : '') : '';
    }
    $id('lines').addEventListener('click', e => {
        const b = e.target.closest('button[data-k]');
        if (!b) return;
        const l = lines.get(b.dataset.k);
        if (!l) return;
        if (b.dataset.del) { if (confirm('Retirer « ' + CATALOG.get(l.pid).name + ' · ' + l.name + ' » ?')) lines.delete(b.dataset.k); }
        else { l.n = Math.max(0, Math.round((l.n + (+b.dataset.d)) * 1000) / 1000); if (l.n === 0) lines.delete(b.dataset.k); }
        render();
    });
    $id('lines').addEventListener('change', e => {
        const i = e.target.closest('.line-n');
        if (!i) return;
        const l = lines.get(i.dataset.k), n = num(i.value);
        if (l) { if (n > 0) l.n = n; else lines.delete(i.dataset.k); }
        render();
    });
    $id('saveForm').addEventListener('submit', e => {
        if (!lines.size) { e.preventDefault(); return; }
        $id('saveBtn').disabled = true;
    });
    window.addEventListener('beforeunload', e => { if (lines.size && !$id('saveBtn').disabled) { e.preventDefault(); e.returnValue = ''; } });

    if (window.matchMedia('(min-width: 768px)').matches) scan.focus();
    render();
})();
</script>
@endpush

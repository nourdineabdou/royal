{{--
    Une variante par marque : photo + marque, conditionnement extérieur, contenant unitaire,
    codes-barres et calcul automatique.
    Variables : $i (index ou « __I__ » pour le modèle), $v (données), $outerTypes, $innerTypes, $unitChoices, $defaultUnit, $OTHER.
--}}
@php
    $f = fn ($k) => $v[$k] ?? null;
    $nm = fn ($k) => "variants[$i][$k]";
    $err = fn ($k) => $errors->has("variants.$i.$k") ? 'border-red-500' : 'border-gray-300';
    $field = 'w-full px-3 py-2.5 border rounded-lg bg-white text-base focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $unitLabel = fn ($u) => $u === 'l' ? 'L' : ($u === 'ml' ? 'mL' : $u);
    $scanBtn = 'bc-cam-btn shrink-0 inline-flex items-center justify-center w-11 rounded-lg bg-slate-900 hover:bg-slate-800 text-white';
@endphp
<div class="variant-card rounded-xl border border-slate-200 bg-white p-3 sm:p-4" data-i="{{ $i }}">
    <input type="hidden" name="{{ $nm('id') }}" value="{{ $f('id') }}">
    <input type="hidden" name="{{ $nm('outer_pp') }}" value="{{ $f('outer_pp') }}">
    <input type="hidden" name="{{ $nm('inner_pp') }}" value="{{ $f('inner_pp') }}">

    <div class="grid grid-cols-1 xl:grid-cols-[13rem_1fr_1fr_13rem_auto] gap-3 items-stretch">

        {{-- Marque + photo --}}
        <div class="variant-head flex xl:flex-col gap-3">
            <span class="variant-badge self-start inline-block rounded-lg bg-indigo-100 text-indigo-800 text-sm font-bold px-3 py-1">Variante <span class="variant-num"></span></span>
            <div class="flex gap-3 items-start flex-1">
                <label class="variant-photo relative shrink-0 w-20 h-24 rounded-lg border-2 border-dashed border-slate-300 bg-slate-50 flex items-center justify-center cursor-pointer overflow-hidden hover:border-indigo-400" title="Ajouter une photo">
                    <img src="{{ $f('image_url') }}" alt="" class="variant-img absolute inset-0 w-full h-full object-contain bg-white {{ $f('image_url') ? '' : 'hidden' }}">
                    <span class="variant-noimg text-center text-xs text-slate-400 {{ $f('image_url') ? 'hidden' : '' }}"><i class="fas fa-camera text-xl block mb-1"></i>Photo</span>
                    <input type="file" name="{{ $nm('image') }}" accept="image/*" class="variant-file hidden">
                </label>
                <div class="flex-1 min-w-0">
                    <label class="block text-sm font-bold text-gray-800 mb-1">Marque <span class="brand-star text-red-500">*</span></label>
                    <input type="text" name="{{ $nm('brand') }}" maxlength="100" placeholder="Ex : Cartier" value="{{ $f('brand') }}"
                           class="variant-brand {{ $field }} {{ $err('brand') }}">
                </div>
            </div>
        </div>

        {{-- Extérieur puis unitaire --}}
        @foreach(['outer' => ['Conditionnement extérieur (carton/pack)', 'fa-box', 'Aucun', $outerTypes, 'Type'], 'inner' => ['Conditionnement unitaire (produit)', 'fa-jar', 'Aucun (vrac)', $innerTypes, 'Type de contenant']] as $lvl => [$heading, $icon, $none, $types, $typeLabel])
            @php $type = (string) $f($lvl . '_type'); @endphp
            <div class="pkg-block rounded-lg border border-indigo-100 overflow-hidden" data-level="{{ $lvl }}">
                <div class="flex items-center justify-between gap-2 bg-indigo-50/70 px-3 py-2 border-b border-indigo-100">
                    <h4 class="font-bold text-indigo-900 text-sm"><i class="fas {{ $icon }} mr-1.5 text-indigo-600"></i>{{ $heading }}</h4>
                    <button type="button" class="pkg-remove text-red-600 hover:bg-red-50 rounded px-1.5 py-0.5 text-xs font-semibold" title="Retirer"><i class="fas fa-trash"></i></button>
                </div>
                <div class="p-3 space-y-2.5">
                    <div class="grid grid-cols-2 gap-2">
                        <div class="min-w-0">
                            <label class="block text-xs font-semibold text-gray-600 mb-1">{{ $typeLabel }}</label>
                            <select name="{{ $nm($lvl . '_type') }}" data-lvl="{{ $lvl }}" class="pkg-type {{ $field }} {{ $err($lvl . '_type') }}" style="width:100%">
                                <option value="">{{ $none }}</option>
                                <option value="{{ $OTHER }}" @selected($type === $OTHER)>✏️ Autre (écrire un nouveau type)…</option>
                                @foreach($types as $t)
                                    <option value="{{ $t->id }}" @selected($type === (string) $t->id)>{{ $t->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="pkg-detail min-w-0">
                            <label class="block text-xs font-semibold text-gray-600 mb-1">Contenance <span class="text-red-500">*</span></label>
                            @if($lvl === 'outer')
                                <div class="outer-by-count flex items-stretch border {{ $err('outer_count') }} rounded-lg bg-white overflow-hidden focus-within:ring-2 focus-within:ring-indigo-500">
                                    <input type="number" step="any" min="1" name="{{ $nm('outer_count') }}" inputmode="numeric" placeholder="12"
                                           value="{{ $f('outer_count') }}" class="outer-count w-full min-w-0 px-2.5 py-2.5 text-base focus:outline-none">
                                    <span class="outer-count-suffix flex items-center bg-gray-100 px-2 text-xs font-semibold text-gray-700 whitespace-nowrap border-l border-gray-200">unités</span>
                                </div>
                                <div class="outer-by-qty flex items-stretch border {{ $err('outer_quantity') }} rounded-lg bg-white overflow-hidden focus-within:ring-2 focus-within:ring-indigo-500">
                                    <input type="number" step="any" min="0.001" name="{{ $nm('outer_quantity') }}" inputmode="decimal" placeholder="25"
                                           value="{{ $f('outer_quantity') }}" class="outer-qty w-full min-w-0 px-2.5 py-2.5 text-base focus:outline-none">
                                    <select name="{{ $nm('outer_unit') }}" class="pkg-unit outer-unit native-select bg-gray-100 px-2 text-sm font-semibold text-gray-700 focus:outline-none border-l border-gray-200">
                                        @foreach($unitChoices as $u)<option value="{{ $u }}" @selected(($f('outer_unit') ?: $defaultUnit) === $u)>{{ $unitLabel($u) }}</option>@endforeach
                                    </select>
                                </div>
                            @else
                                <div class="flex items-stretch border {{ $err('inner_quantity') }} rounded-lg bg-white overflow-hidden focus-within:ring-2 focus-within:ring-indigo-500">
                                    <input type="number" step="any" min="0.001" name="{{ $nm('inner_quantity') }}" inputmode="decimal" placeholder="400"
                                           value="{{ $f('inner_quantity') }}" class="inner-qty w-full min-w-0 px-2.5 py-2.5 text-base focus:outline-none">
                                    <select name="{{ $nm('inner_unit') }}" class="pkg-unit inner-unit native-select bg-gray-100 px-2 text-sm font-semibold text-gray-700 focus:outline-none border-l border-gray-200">
                                        @foreach($unitChoices as $u)<option value="{{ $u }}" @selected(($f('inner_unit') ?: $defaultUnit) === $u)>{{ $unitLabel($u) }}</option>@endforeach
                                    </select>
                                </div>
                            @endif
                        </div>
                    </div>
                    <input type="text" name="{{ $nm($lvl . '_other') }}" maxlength="100" value="{{ $f($lvl . '_other') }}"
                           placeholder="Nouveau type : {{ $lvl === 'outer' ? 'Palette, Plateau…' : 'Barquette, Brique, Tube…' }}"
                           class="pkg-other {{ $type === $OTHER ? '' : 'hidden' }} {{ $field }} {{ $err($lvl . '_other') }}">
                    <button type="button" class="pkg-write text-xs font-semibold text-indigo-600 hover:underline {{ $type === $OTHER ? 'hidden' : '' }}">
                        <i class="fas fa-pen mr-1"></i>Type absent ? Écrire un autre type
                    </button>

                    <div class="pkg-detail">
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-xs font-semibold text-gray-600">Code-barres {{ $lvl === 'outer' ? 'du carton' : 'du produit' }}</label>
                            <span class="pkg-code-state text-[11px] font-semibold"></span>
                        </div>
                        <div class="flex gap-2">
                            <input type="text" name="{{ $nm($lvl . '_barcode') }}" data-bc-cam="1" inputmode="numeric" maxlength="64" autocomplete="off"
                                   placeholder="Scanner ou taper" value="{{ $f($lvl . '_barcode') }}"
                                   class="pkg-barcode flex-1 min-w-0 px-3 py-2.5 border {{ $err($lvl . '_barcode') }} rounded-lg bg-white font-mono text-base focus:outline-none focus:ring-2 focus:ring-indigo-500">
                            <button type="button" title="Scanner avec la caméra" class="{{ $scanBtn }}"><i class="fas fa-camera"></i></button>
                        </div>
                    </div>
                    <p class="pkg-empty hidden text-xs text-gray-400 text-center border border-dashed border-gray-300 rounded-lg py-3">
                        {{ $lvl === 'outer' ? 'Pas de carton : acheté à l\'unité.' : 'Pas de contenant : produit en vrac.' }}
                    </p>
                </div>
            </div>
        @endforeach

        {{-- Calcul automatique --}}
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 flex flex-col items-center justify-center text-center gap-2">
            <p class="font-bold text-slate-900 text-sm"><i class="fas fa-calculator mr-1.5 text-emerald-600"></i>Calcul automatique</p>
            <p class="calc-line text-sm sm:text-base text-slate-900"></p>
            <p class="calc-total hidden rounded-lg bg-green-600 text-white text-2xl font-extrabold px-4 py-1.5"></p>
        </div>

        {{-- Retirer la variante --}}
        <div class="flex xl:flex-col items-center justify-end xl:justify-center gap-2">
            <button type="button" class="variant-remove w-10 h-10 rounded-lg border border-red-200 text-red-600 hover:bg-red-50" title="Supprimer cette variante">
                <i class="fas fa-trash"></i>
            </button>
        </div>
    </div>
</div>

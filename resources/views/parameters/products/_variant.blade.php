{{--
    Une variante par marque.
    Téléphone : en-tête (photo, marque, « Variante n »), résumé lisible, crayon pour ouvrir les champs.
    Tablette / ordinateur : une ligne — marque | carton | contenant | calcul | actions — champs toujours visibles,
    (très grand écran ; sinon carton et contenant côte à côte, pour que les valeurs restent lisibles),
    puis le seuil d'alerte de la variante (saisi en cartons, sinon en contenants, sinon en kg / L / pièces).
    Variables : $i (index ou « __I__ » pour le modèle), $v (données), $outerTypes, $innerTypes, $unitChoices, $defaultUnit, $OTHER.
--}}
@php
    $f = fn ($k) => $v[$k] ?? null;
    $nm = fn ($k) => "variants[$i][$k]";
    $hasErr = $errors->has("variants.$i.*");
    $err = fn ($k) => $errors->has("variants.$i.$k") ? 'border-red-500 ring-1 ring-red-300' : 'border-gray-300';
    $ctl = 'w-full min-w-0 px-2.5 py-2 border rounded-lg bg-white text-sm sm:text-base focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $unitLabel = fn ($u) => $u === 'l' ? 'L' : ($u === 'ml' ? 'mL' : $u);
    $isNew = $i === '__I__' || !$f('id');
@endphp
<div class="variant-card rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden {{ ($isNew || $hasErr) ? 'v-open' : '' }}" data-i="{{ $i }}">
    <input type="hidden" name="{{ $nm('id') }}" value="{{ $f('id') }}">
    <input type="hidden" name="{{ $nm('outer_pp') }}" value="{{ $f('outer_pp') }}">
    <input type="hidden" name="{{ $nm('inner_pp') }}" value="{{ $f('inner_pp') }}">

    <div class="grid grid-cols-1 lg:grid-cols-2 2xl:grid-cols-[11rem_minmax(0,1fr)_minmax(0,1fr)_13rem_3rem] gap-3 p-3 sm:p-4 items-stretch">

        {{-- ── Marque : photo, nom, badge (en-tête sur téléphone) ── --}}
        <div class="lg:col-span-2 2xl:col-span-1 flex 2xl:flex-col 2xl:justify-center items-center 2xl:items-start gap-3">
            <label class="relative shrink-0 w-14 h-16 sm:w-16 sm:h-20 2xl:w-24 2xl:h-28 rounded-xl border-2 border-dashed border-slate-200 bg-slate-50 flex items-center justify-center cursor-pointer overflow-hidden hover:border-indigo-400" title="Photo de la variante">
                <img src="{{ $f('image_url') }}" alt="" class="variant-img absolute inset-0 w-full h-full object-contain bg-white {{ $f('image_url') ? '' : 'hidden' }}">
                <span class="variant-noimg text-center text-[11px] text-slate-400 leading-tight {{ $f('image_url') ? 'hidden' : '' }}"><i class="fas fa-camera text-lg block mb-0.5"></i>Photo</span>
                <input type="file" name="{{ $nm('image') }}" accept="image/*" class="variant-file hidden">
            </label>
            <div class="flex-1 min-w-0 w-full">
                <input type="text" name="{{ $nm('brand') }}" maxlength="100" placeholder="Marque…" value="{{ $f('brand') }}" aria-label="Marque"
                       class="variant-brand w-full bg-transparent border border-transparent hover:border-gray-300 focus:border-indigo-400 focus:bg-white rounded-lg px-1.5 -mx-1.5 py-0.5 text-lg sm:text-xl font-bold text-slate-900 placeholder:text-slate-400 placeholder:font-semibold focus:outline-none {{ $errors->has("variants.$i.brand") ? '!border-red-500' : '' }}">
                <span class="variant-badge inline-block mt-1 rounded-md bg-emerald-100 text-emerald-800 text-xs font-bold px-2 py-0.5">Variante <span class="variant-num"></span></span>
            </div>
            <div class="hidden md:flex 2xl:hidden items-center gap-2 shrink-0">
                <button type="button" class="v-focus-btn w-10 h-10 rounded-lg border border-indigo-200 text-indigo-600 hover:bg-indigo-50" title="Modifier la marque"><i class="fas fa-pen"></i></button>
                <button type="button" class="variant-remove w-10 h-10 rounded-lg border border-red-200 text-red-600 hover:bg-red-50" title="Supprimer cette variante"><i class="fas fa-trash"></i></button>
            </div>
            <button type="button" class="v-chevron md:hidden w-9 h-9 shrink-0 rounded-lg text-slate-500 hover:bg-slate-100" aria-label="Afficher / masquer">
                <i class="fas fa-chevron-down transition-transform"></i>
            </button>
        </div>

        {{-- ── Téléphone : résumé lisible + crayon / poubelle ── --}}
        <div class="v-summary md:hidden">
            <div class="flex gap-2">
                <dl class="flex-1 min-w-0 divide-y divide-slate-100 text-sm text-slate-700 border border-slate-100 rounded-xl">
                    <div class="flex items-center gap-2 px-2.5 py-1.5"><i class="fas fa-box w-4 text-slate-500"></i><span class="v-sum-outer truncate"></span></div>
                    <div class="flex items-center gap-2 px-2.5 py-1.5"><i class="fas fa-jar w-4 text-slate-500"></i><span class="v-sum-inner truncate"></span></div>
                    <div class="flex items-center gap-2 px-2.5 py-1.5"><i class="fas fa-barcode w-4 text-slate-500"></i><span class="v-sum-icode truncate"></span></div>
                    <div class="flex items-center gap-2 px-2.5 py-1.5"><i class="fas fa-barcode w-4 text-slate-500"></i><span class="v-sum-ocode truncate"></span></div>
                    <div class="flex items-center gap-2 px-2.5 py-1.5 bg-amber-50/60"><i class="fas fa-bell w-4 text-amber-600"></i><span class="v-sum-min truncate"></span></div>
                </dl>
                <div class="flex flex-col gap-2">
                    <button type="button" class="v-edit-btn w-10 h-10 rounded-lg border border-indigo-200 text-indigo-600 hover:bg-indigo-50" title="Modifier"><i class="fas fa-pen"></i></button>
                    <button type="button" class="variant-remove w-10 h-10 rounded-lg border border-red-200 text-red-600 hover:bg-red-50" title="Supprimer cette variante"><i class="fas fa-trash"></i></button>
                </div>
            </div>
        </div>

        {{-- ── Carton puis contenant (champs) ── --}}
        @foreach(['outer' => ['Conditionnement extérieur', 'fa-box', 'Aucun', $outerTypes, 'Code-barres carton'], 'inner' => ['Conditionnement unitaire', 'fa-jar', 'Aucun (vrac)', $innerTypes, 'Code-barres produit']] as $lvl => [$heading, $icon, $none, $types, $codeLabel])
            @php $type = (string) $f($lvl . '_type'); @endphp
            <div class="v-field max-md:hidden pkg-block rounded-xl border border-indigo-100 bg-white overflow-hidden" data-level="{{ $lvl }}">
                <div class="flex items-center justify-between gap-2 bg-indigo-50/80 px-3 py-1.5 border-b border-indigo-100">
                    <h4 class="font-bold text-indigo-800 text-sm truncate"><i class="fas {{ $icon }} mr-1.5"></i>{{ $heading }}</h4>
                    <button type="button" class="pkg-remove text-red-500 hover:text-red-700 text-xs px-1" title="Retirer"><i class="fas fa-xmark"></i></button>
                </div>
                <div class="p-2.5 space-y-2">
                    <div class="space-y-1.5">
                        <label class="block text-xs font-semibold text-slate-600">Type :</label>
                        <select name="{{ $nm($lvl . '_type') }}" data-lvl="{{ $lvl }}" class="pkg-type {{ $ctl }} {{ $err($lvl . '_type') }}" style="width:100%">
                            <option value="">{{ $none }}</option>
                            <option value="{{ $OTHER }}" @selected($type === $OTHER)>✏️ Autre (écrire un nouveau type)…</option>
                            @foreach($types as $t)
                                <option value="{{ $t->id }}" @selected($type === (string) $t->id)>{{ $t->name }}</option>
                            @endforeach
                        </select>

                        <div>
                            <input type="text" name="{{ $nm($lvl . '_other') }}" maxlength="100" value="{{ $f($lvl . '_other') }}"
                                   placeholder="Nouveau type : {{ $lvl === 'outer' ? 'Palette, Plateau…' : 'Barquette, Brique…' }}"
                                   class="pkg-other {{ $type === $OTHER ? '' : 'hidden' }} {{ $ctl }} {{ $err($lvl . '_other') }}">
                            <button type="button" class="pkg-write whitespace-nowrap text-[11px] font-semibold text-indigo-600 hover:underline {{ $type === $OTHER ? 'hidden' : '' }}">
                                <i class="fas fa-pen mr-0.5"></i>Écrire un autre type
                            </button>
                        </div>

                        <label class="pkg-detail block text-xs font-semibold text-slate-600">Contenance :</label>
                        <div class="pkg-detail min-w-0">
                            @if($lvl === 'outer')
                                <div class="outer-by-count flex items-stretch border {{ $err('outer_count') }} rounded-lg bg-white overflow-hidden focus-within:ring-2 focus-within:ring-indigo-500">
                                    <input type="number" step="any" min="1" name="{{ $nm('outer_count') }}" inputmode="numeric" placeholder="12"
                                           value="{{ $f('outer_count') }}" class="outer-count no-spin flex-1 w-0 min-w-[5.5rem] px-2.5 py-2 text-sm sm:text-base focus:outline-none">
                                    <span class="outer-count-suffix min-w-0 max-w-[55%] truncate self-stretch leading-10 bg-slate-50 px-2 text-xs font-semibold text-slate-600 border-l border-gray-200">unités</span>
                                </div>
                                <div class="outer-by-qty flex items-stretch border {{ $err('outer_quantity') }} rounded-lg bg-white overflow-hidden focus-within:ring-2 focus-within:ring-indigo-500">
                                    <input type="number" step="any" min="0.001" name="{{ $nm('outer_quantity') }}" inputmode="decimal" placeholder="25"
                                           value="{{ $f('outer_quantity') }}" class="outer-qty no-spin flex-1 w-0 min-w-[5.5rem] px-2.5 py-2 text-sm sm:text-base focus:outline-none">
                                    <select name="{{ $nm('outer_unit') }}" class="pkg-unit outer-unit native-select bg-slate-50 px-2 text-sm font-semibold text-slate-700 focus:outline-none border-l border-gray-200">
                                        @foreach($unitChoices as $u)<option value="{{ $u }}" @selected(($f('outer_unit') ?: $defaultUnit) === $u)>{{ $unitLabel($u) }}</option>@endforeach
                                    </select>
                                </div>
                            @else
                                <div class="flex items-stretch border {{ $err('inner_quantity') }} rounded-lg bg-white overflow-hidden focus-within:ring-2 focus-within:ring-indigo-500">
                                    <input type="number" step="any" min="0.001" name="{{ $nm('inner_quantity') }}" inputmode="decimal" placeholder="400"
                                           value="{{ $f('inner_quantity') }}" class="inner-qty no-spin flex-1 w-0 min-w-[5.5rem] px-2.5 py-2 text-sm sm:text-base focus:outline-none">
                                    <select name="{{ $nm('inner_unit') }}" class="pkg-unit inner-unit native-select bg-slate-50 px-2 text-sm font-semibold text-slate-700 focus:outline-none border-l border-gray-200">
                                        @foreach($unitChoices as $u)<option value="{{ $u }}" @selected(($f('inner_unit') ?: $defaultUnit) === $u)>{{ $unitLabel($u) }}</option>@endforeach
                                    </select>
                                </div>
                            @endif
                        </div>
                    </div>

                    <div class="pkg-detail">
                        <p class="text-[11px] font-semibold text-slate-600 mb-1">{{ $codeLabel }}</p>
                        <div class="flex items-stretch gap-1.5">
                            <span class="hidden sm:flex items-center px-1 text-slate-700"><i class="fas fa-barcode text-lg"></i></span>
                            <input type="text" name="{{ $nm($lvl . '_barcode') }}" data-bc-cam="1" inputmode="numeric" maxlength="64" autocomplete="off"
                                   placeholder="Scanner ou taper" value="{{ $f($lvl . '_barcode') }}"
                                   class="pkg-barcode flex-1 min-w-0 px-2.5 py-2 border {{ $err($lvl . '_barcode') }} rounded-lg bg-white font-mono text-sm sm:text-base focus:outline-none focus:ring-2 focus:ring-indigo-500">
                            <button type="button" title="Scanner avec la caméra" class="bc-cam-btn shrink-0 inline-flex items-center justify-center w-10 rounded-lg bg-slate-900 hover:bg-slate-800 text-white"><i class="fas fa-camera"></i></button>
                        </div>
                    </div>
                    <p class="pkg-empty hidden text-xs text-slate-400 text-center border border-dashed border-slate-200 rounded-lg py-3">
                        {{ $lvl === 'outer' ? 'Pas de carton : acheté à l\'unité.' : 'Pas de contenant : produit en vrac.' }}
                    </p>
                </div>
            </div>
        @endforeach

        {{-- ── Calcul automatique (barre sur téléphone, bloc sur ordinateur) ── --}}
        <div class="v-calc lg:col-span-2 2xl:col-span-1 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2.5 flex md:flex-col items-center justify-between md:justify-center gap-2 md:text-center">
            <p class="hidden md:block font-bold text-slate-900 text-sm"><i class="fas fa-calculator mr-1.5 text-emerald-600"></i>Calcul automatique</p>
            <p class="text-sm sm:text-base text-slate-900 min-w-0"><i class="fas fa-calculator mr-1.5 text-emerald-600 md:hidden"></i><span class="calc-line"></span></p>
            <p class="calc-total shrink-0 rounded-lg bg-green-600 text-white text-xl md:text-2xl font-extrabold px-3 md:px-5 py-1 md:py-1.5"></p>
        </div>

        {{-- ── Actions (tablette / ordinateur) ── --}}
        <div class="hidden 2xl:flex 2xl:flex-col items-center justify-center gap-2">
            <button type="button" class="v-focus-btn w-10 h-10 rounded-lg border border-indigo-200 text-indigo-600 hover:bg-indigo-50" title="Modifier la marque"><i class="fas fa-pen"></i></button>
            <button type="button" class="variant-remove w-10 h-10 rounded-lg border border-red-200 text-red-600 hover:bg-red-50" title="Supprimer cette variante"><i class="fas fa-trash"></i></button>
        </div>

        {{-- ── Seuil d'alerte de cette variante ── --}}
        <div class="v-field max-md:hidden lg:col-span-2 2xl:col-span-5 rounded-xl border border-amber-200 bg-amber-50/70 px-3 py-2.5 flex flex-wrap items-center gap-x-4 gap-y-2">
            <label for="min-{{ $i }}" class="text-sm font-bold text-slate-800 whitespace-nowrap">
                <i class="fas fa-bell text-amber-600 mr-1.5"></i>Seuil d'alerte <span class="font-normal text-slate-500">(achat)</span>
            </label>
            <div class="flex items-stretch border {{ $err('min_count') }} rounded-lg bg-white overflow-hidden focus-within:ring-2 focus-within:ring-indigo-500 w-full sm:w-56">
                <input type="number" step="any" min="0" id="min-{{ $i }}" name="{{ $nm('min_count') }}" inputmode="decimal" placeholder="Ex : 3"
                       value="{{ $f('min_count') }}" class="v-min no-spin flex-1 w-0 min-w-[5.5rem] px-2.5 py-2 text-sm sm:text-base focus:outline-none">
                <span class="v-min-unit min-w-0 max-w-[55%] truncate self-stretch leading-10 bg-slate-50 px-2.5 text-sm font-semibold text-slate-600 border-l border-gray-200"></span>
            </div>
            <p class="v-min-help text-sm text-slate-600 min-w-0"></p>
        </div>

        {{-- Téléphone, en modification : refermer --}}
        <button type="button" class="v-done hidden md:!hidden w-full py-2.5 rounded-lg bg-slate-100 text-slate-700 font-semibold">
            <i class="fas fa-check mr-1"></i> Terminer cette variante
        </button>
    </div>
</div>

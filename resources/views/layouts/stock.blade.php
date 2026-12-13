<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stock — @yield('title', 'Module Stock')</title>
    <link rel="stylesheet" href="{{ asset('css/tailwind.css') }}?v={{ @filemtime(public_path('css/tailwind.css')) }}">
    <script src="https://cdn.tailwindcss.com" async></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"/>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <style>
        .select2-container--default .select2-selection--single {
            height: 42px; border: 1px solid #d1d5db; border-radius: 0.5rem;
            display: flex; align-items: center; padding: 0 0.5rem;
        }
        .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: normal; padding-left: 0.25rem; color: #111827;
        }
        .select2-container--default .select2-selection--single .select2-selection__arrow { height: 40px; }
        .select2-container--default.select2-container--focus .select2-selection--single,
        .select2-container--default.select2-container--open .select2-selection--single {
            border-color: #6366f1; box-shadow: 0 0 0 2px rgba(99,102,241,0.3);
        }
    </style>
    <script>
        (function ($) {
            function initSelect2(scope) {
                $(scope || document).find('select:not(.select2-hidden-accessible)').each(function () {
                    $(this).select2({ width: 'resolve' });
                });
            }
            $(function () { initSelect2(); });
            // Select2 + jQuery 3.6 : le curseur ne va pas tout seul dans la recherche à l'ouverture
            $(document).on('select2:open', function () {
                setTimeout(function () { var s = document.querySelector('.select2-container--open .select2-search__field'); if (s) s.focus(); }, 0);
            });
            if (window.MutationObserver) {
                new MutationObserver(function (mutations) {
                    mutations.forEach(function (m) {
                        m.addedNodes.forEach(function (node) {
                            if (node.nodeType !== 1) return;
                            if (node.matches && node.matches('select')) initSelect2(node.parentNode || document);
                            else if (node.querySelectorAll) initSelect2(node);
                        });
                    });
                }).observe(document.documentElement, { childList: true, subtree: true });
            }
        })(jQuery);
    </script>
    <style>
        body { font-family: 'Segoe UI', system-ui, sans-serif; }
        .sidebar-link {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem 1rem;
            border-radius: 0.75rem;
            font-size: 0.875rem;
            font-weight: 500;
            transition: all 150ms;
            text-decoration: none;
            color: #d1fae5;
        }
        .sidebar-link:hover { background: rgba(255,255,255,0.2); color: #ffffff; }
        .sidebar-link.active { background: #ffffff; color: #059669; box-shadow: 0 1px 3px rgba(0,0,0,0.15); }
        .sidebar-link.active i { color: #10b981; }
        .sidebar-link i { width: 1rem; text-align: center; flex-shrink: 0; }
        ::-webkit-scrollbar { width: 5px; height: 5px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
    </style>
    @stack('head')
</head>
<body class="bg-slate-100 min-h-screen">

<div class="flex min-h-screen">

    {{-- ── SIDEBAR ──────────────────────────────────────────────────────── --}}
    <aside class="hidden md:flex flex-col w-64 bg-gradient-to-b from-emerald-700 to-teal-500 text-white shadow-xl shrink-0">

        <div class="px-5 py-6 border-b border-white/20">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 bg-white/20 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-boxes-stacked text-white text-base"></i>
                </div>
                <div>
                    <p class="font-bold text-sm leading-tight">Module Stock</p>
                    <p class="text-xs text-emerald-200">Inventaire & Mouvements</p>
                </div>
            </div>
        </div>

        <nav class="flex-1 px-3 py-4 space-y-1 overflow-y-auto">
            <a href="{{ route('stock.index') }}"
               class="sidebar-link {{ request()->routeIs('stock.index') ? 'active' : '' }}">
                <i class="fa-solid fa-warehouse"></i> Tous les stocks
            </a>
            @can('stock.movements.all')
            <a href="{{ route('stock.all-movements') }}"
               class="sidebar-link {{ request()->routeIs('stock.all-movements') ? 'active' : '' }}">
                <i class="fa-solid fa-arrows-rotate"></i> Tous les mouvements
            </a>
            @endcan
            @can('stock.transfer')
            <a href="{{ route('stock.transfer') }}"
               class="sidebar-link {{ request()->routeIs('stock.transfer') ? 'active' : '' }}">
                <i class="fa-solid fa-right-left"></i> Transfert de stock
            </a>
            @endcan
            @canany(['stock.movements.all', 'kitchen.requests.approve'])
            <a href="{{ route('stock.site-consumption') }}"
               class="sidebar-link {{ request()->routeIs('stock.site-consumption') ? 'active' : '' }}">
                <i class="fa-solid fa-location-dot"></i> Consommation par site
            </a>
            @endcanany
            @can('kitchen.requests.approve')
            <a href="{{ route('stock.kitchen-requests.approvals') }}"
               class="sidebar-link {{ request()->routeIs('stock.kitchen-requests.approvals', 'stock.kitchen-requests.approve') ? 'active' : '' }}">
                <i class="fa-solid fa-stamp"></i> Sorties à approuver
                @php $__toApproveKr = \App\Models\KitchenRequest::where('status', 'to_approve')->count(); @endphp
                @if($__toApproveKr)<span class="ml-auto bg-white text-violet-700 text-[11px] font-bold px-2 py-0.5 rounded-full">{{ $__toApproveKr }}</span>@endif
            </a>
            @endcan
            @can('stock.products.adjust')
            @can('kitchen.requests.prepare')
            <a href="{{ route('stock.kitchen-requests.index') }}"
               class="sidebar-link {{ request()->routeIs('stock.kitchen-requests.*') ? 'active' : '' }}">
                <i class="fa-solid fa-utensils"></i> Demandes des cuisines
                @php $__pendingKr = \App\Models\KitchenRequest::where('status', 'pending')->count(); @endphp
                @if($__pendingKr)<span class="ml-auto bg-white text-emerald-700 text-[11px] font-bold px-2 py-0.5 rounded-full">{{ $__pendingKr }}</span>@endif
            </a>
            @endcan
            <a href="{{ route('stock.scan') }}"
               class="sidebar-link {{ request()->routeIs('stock.scan') ? 'active' : '' }}">
                <i class="fa-solid fa-barcode"></i> Scanner une sortie
            </a>
            @endcan
            @can('purchases.requests.create')
            <a href="{{ route('purchases.requests.auto') }}" class="sidebar-link">
                <i class="fa-solid fa-wand-magic-sparkles"></i> Demande d'achat auto
                @php $__autoDa = \App\Models\PurchaseRequest::where('auto_generated', true)->where('status', 'draft')->withCount('items')->latest('id')->first(); @endphp
                @if($__autoDa && $__autoDa->items_count)<span class="ml-auto bg-white text-red-600 text-[11px] font-bold px-2 py-0.5 rounded-full">{{ $__autoDa->items_count }}</span>@endif
            </a>
            @endcan
            @can('purchases.stock-ruptures.view')
            <a href="{{ route('purchases.stock-ruptures') }}" class="sidebar-link">
                <i class="fa-solid fa-triangle-exclamation"></i> Ruptures de stock
            </a>
            @endcan
            @can('purchases.orders.receipt')
            <a href="{{ route('purchases.deliveries') }}" class="sidebar-link">
                <i class="fa-solid fa-truck-ramp-box"></i> Réceptions (BL) @php $__pendingBl = \App\Models\PurchaseOrder::whereIn('status', ['ordered', 'partial'])->count(); @endphp
                @if($__pendingBl)<span class="ml-auto bg-white text-emerald-700 text-[11px] font-bold px-2 py-0.5 rounded-full">{{ $__pendingBl }}</span>@endif
            </a>
            @endcan
            @if(auth()->user()?->hasRole(['admin', 'super-admin']))
            <a href="{{ route('stock.initial') }}"
               class="sidebar-link {{ request()->routeIs('stock.initial') ? 'active' : '' }}">
                <i class="fa-solid fa-boxes-packing"></i> Stock initial
            </a>
            <a href="{{ route('stock.adjustments') }}"
               class="sidebar-link {{ request()->routeIs('stock.adjustments') ? 'active' : '' }}">
                <i class="fa-solid fa-sliders"></i> Ajustement (inventaire)
            </a>
            @endif
            <div class="pt-3 pb-1 px-2">
                <p class="text-xs font-semibold text-emerald-200 uppercase tracking-widest">Navigation</p>
            </div>
            <a href="{{ route('purchases.guide') }}" class="sidebar-link">
                <i class="fa-solid fa-book-open"></i> Guide d'utilisation
            </a>
            <a href="{{ url('/dashboard-modern') }}" class="sidebar-link">
                <i class="fa-solid fa-gauge-high"></i> Dashboard
            </a>
            @can('purchases.dashboard')
            <a href="{{ url('/modules/purchases') }}" class="sidebar-link">
                <i class="fa-solid fa-cart-shopping"></i> Achats
            </a>
            @endcan
        </nav>

        <div class="p-4 border-t border-white/20 text-xs text-emerald-200 flex items-center gap-2">
            <i class="fa-solid fa-user-circle text-base"></i>
            {{ auth()->user()->name ?? '—' }}
        </div>
    </aside>

    {{-- ── MAIN ─────────────────────────────────────────────────────────── --}}
    <div class="flex-1 flex flex-col overflow-hidden">

        {{-- Top bar --}}
        <header class="bg-white border-b border-slate-200 px-4 md:px-6 py-3 flex flex-wrap items-center justify-between gap-2 shadow-sm">
            <div class="flex items-center gap-3 min-w-0">
                <i class="fa-solid fa-boxes-stacked text-emerald-600 text-xl"></i>
                <span class="font-semibold text-slate-800 truncate">@yield('header', 'Gestion des Stocks')</span>
            </div>
            <div class="flex flex-wrap items-center gap-2 md:gap-3">
                @yield('header-actions')
                <a href="{{ route('password.edit') }}" class="text-xs text-slate-500 hover:text-emerald-700 flex items-center gap-1" title="Mon compte"><i class="fa-solid fa-circle-user"></i> <span class="hidden sm:inline">Mon compte</span></a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="text-xs text-slate-500 hover:text-red-600 flex items-center gap-1" title="Déconnexion">
                        <i class="fa-solid fa-right-from-bracket"></i> <span class="hidden sm:inline">Déconnexion</span>
                    </button>
                </form>
            </div>
        </header>

        {{-- Navigation mobile / tablette (la barre latérale est masquée sous md) --}}
        <nav class="md:hidden bg-emerald-700 text-white flex gap-1 overflow-x-auto px-2 py-2 text-xs font-medium whitespace-nowrap">
            @php
                $mobileLinks = [
                    ['stock.index', 'fa-warehouse', 'Stocks'],
                    ['stock.all-movements', 'fa-arrows-rotate', 'Mouvements'],
                    ['stock.transfer', 'fa-right-left', 'Transfert'],
                ];
                $guideLink = ['purchases.guide', 'fa-book-open', 'Guide'];
                if (auth()->user()?->can('stock.products.adjust')) {
                    array_splice($mobileLinks, 1, 0, [['stock.scan', 'fa-barcode', 'Sortie']]);
                }
                if (auth()->user()?->can('kitchen.requests.prepare')) {
                    array_splice($mobileLinks, 1, 0, [['stock.kitchen-requests.index', 'fa-utensils', 'Cuisines']]);
                }
                if (auth()->user()?->hasRole(['admin', 'super-admin'])) {
                    $mobileLinks[] = ['stock.adjustments', 'fa-sliders', 'Ajustement'];
                }
                $mobileLinks[] = $guideLink;
            @endphp
            @foreach($mobileLinks as [$r, $icon, $label])
                @continue($r === 'stock.all-movements' && !auth()->user()?->can('stock.movements.all'))
                @continue($r === 'stock.transfer' && !auth()->user()?->can('stock.transfer'))
                <a href="{{ route($r) }}"
                   class="flex items-center gap-1.5 px-3 py-2 rounded-lg {{ request()->routeIs($r) ? 'bg-white text-emerald-700' : 'hover:bg-white/20' }}">
                    <i class="fa-solid {{ $icon }}"></i> {{ $label }}
                </a>
            @endforeach
        </nav>

        {{-- Flash messages --}}
        <div class="px-4 md:px-6 pt-3">
            @if(session('success'))
                <div class="flex items-center gap-2 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-lg px-4 py-2 text-sm mb-3">
                    <i class="fa-solid fa-circle-check text-emerald-500"></i> {{ session('success') }}
                </div>
            @endif
            @if(session('error'))
                <div class="flex items-center gap-2 bg-red-50 border border-red-200 text-red-700 rounded-lg px-4 py-2 text-sm mb-3">
                    <i class="fa-solid fa-triangle-exclamation text-red-500"></i> {{ session('error') }}
                </div>
            @endif
        </div>

        <main class="flex-1 overflow-y-auto px-4 md:px-6 pb-8">
            @yield('content')
        </main>
    </div>
</div>

@stack('scripts')
</body>
</html>

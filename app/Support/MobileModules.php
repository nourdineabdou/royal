<?php

namespace App\Support;

use App\Models\User;

/**
 * Modules affichés sur l'accueil de l'application mobile.
 * Seuls Stock, Achats, Comptabilité et Sortie cuisine sont disponibles sur mobile ;
 * les autres sont affichés grisés (« Bientôt »).
 */
class MobileModules
{
    /** clé => [titre, icône (Ionicons), couleur, permissions (une suffit), disponible sur mobile] */
    public const ALL = [
        'stock'      => ['Stock',          'cube',             '#059669', ['stock.view', 'stock.products.adjust'], true],
        'purchases'  => ['Achats',         'cart',             '#ea580c', ['purchases.dashboard', 'purchases.requests.view', 'purchases.orders.view', 'purchases.orders.receipt', 'products.view', 'units.view', 'packagings.view'], true],
        'accounting' => ['Comptabilité',   'calculator',       '#2563eb', ['accounting.view', 'pos.accounting.view'], true],
        'kitchen'    => ['Sortie cuisine', 'restaurant',       '#dc2626', ['kitchen.requests.create', 'kitchen.requests.validate', 'kitchen.requests.prepare', 'kitchen.requests.approve'], true],
        'pos'        => ['Restaurant',     'fast-food',        '#64748b', ['pos.view'], false],
        'catering'   => ['Catering',       'briefcase',        '#64748b', ['catering.dashboard'], false],
        'events'     => ['Événements',     'calendar',         '#64748b', ['events.dashboard'], false],
        'residence'  => ['Résidence',      'bed',              '#64748b', ['residence.dashboard'], false],
        'hr'         => ['RH',             'people',           '#64748b', ['hr.dashboard'], false],
        'production' => ['Production',     'flame',            '#64748b', ['production.waste.view'], false],
    ];

    public static function for(User $user): array
    {
        $out = [];
        foreach (self::ALL as $key => [$title, $icon, $color, $perms, $mobile]) {
            $out[] = [
                'key'     => $key,
                'title'   => $title,
                'icon'    => $icon,
                'color'   => $color,
                'mobile'  => $mobile,                       // false : grisé « Bientôt »
                'allowed' => $user->canAny($perms),         // false : cadenas « Pas d'accès »
            ];
        }

        return $out;
    }

    /** Droits utiles à l'application pour afficher ou masquer des actions. */
    public static function abilities(User $user): array
    {
        $perms = [
            'stock.view', 'stock.movements.view', 'stock.movements.all', 'stock.transfer', 'stock.products.adjust',
            'products.view', 'products.create', 'products.edit', 'products.delete', 'categories.create',
            'units.view', 'units.create', 'units.edit', 'units.delete',
            'packagings.view', 'packagings.create', 'packagings.edit', 'packagings.delete',
            'purchases.dashboard', 'purchases.requests.view', 'purchases.requests.create', 'purchases.requests.approve',
            'purchases.requests.validate', 'purchases.orders.view', 'purchases.orders.create', 'purchases.orders.confirm', 'purchases.orders.cancel',
            'purchases.orders.receipt', 'purchases.stock-ruptures.view', 'purchases.suppliers.view',
            'accounting.view', 'pos.accounting.view', 'purchases.orders.validate-invoice', 'purchases.orders.payment', 'pos.accounting.register.validate',
            'kitchen.requests.create', 'kitchen.requests.validate', 'kitchen.requests.prepare', 'kitchen.requests.approve',
        ];
        $out = [];
        foreach ($perms as $p) {
            $out[$p] = $user->can($p);
        }
        $out['admin'] = $user->hasRole(['admin', 'super-admin']); // stock initial et inventaire

        return $out;
    }
}

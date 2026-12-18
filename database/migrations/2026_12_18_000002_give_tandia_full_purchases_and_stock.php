<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Tandia a la totalité des achats et du stock, y compris le paiement des fournisseurs et l'inventaire.
 * Droits donnés à son compte (pas au rôle) : un autre responsable des achats ne les reçoit pas d'office.
 * Le stock initial, l'inventaire et la création de magasins passent par « stock.inventory »
 * (jusqu'ici réservés aux administrateurs, qui les gardent par leur rôle). Aucun autre compte ne change.
 */
return new class extends Migration
{
    private const EMAIL = 'tandia@complexroyal.com';

    private function permissions(): array
    {
        return Permission::where('guard_name', 'web')
            ->where(fn ($q) => $q->where('name', 'like', 'purchases.%')->orWhere('name', 'like', 'stock.%')
                ->orWhere('name', 'like', 'products.%')->orWhere('name', 'like', 'packagings.%')->orWhere('name', 'like', 'units.%')
                // Sorties vers les cuisines : préparer, approuver, régler le seuil (valider la réception reste au chef)
                ->orWhereIn('name', ['kitchen.requests.prepare', 'kitchen.requests.approve', 'kitchen.requests.threshold']))
            ->pluck('name')->all();
    }

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('stock.inventory', 'web');
        User::where('email', self::EMAIL)->first()?->givePermissionTo($this->permissions());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        User::where('email', self::EMAIL)->first()?->revokePermissionTo($this->permissions());
        Permission::where('name', 'stock.inventory')->where('guard_name', 'web')->first()?->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

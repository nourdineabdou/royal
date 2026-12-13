<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Le responsable des achats gère tout le catalogue (produits, unités, emballages : créer,
 * modifier, supprimer) et consulte le stock. Fait par migration pour que l'hébergeur
 * le reçoive avec « php artisan migrate », sans relancer de seeder.
 */
return new class extends Migration
{
    private array $perms = [
        'products.view', 'products.create', 'products.edit', 'products.delete',
        'units.view', 'units.create', 'units.edit', 'units.delete',
        'packagings.view', 'packagings.create', 'packagings.edit', 'packagings.delete',
        'stock.view', 'stock.movements.view', 'stock.movements.all',
    ];

    public function up(): void
    {
        $role = Role::where('name', 'responsable-achat')->where('guard_name', 'web')->first();
        if (!$role) {
            return;
        }
        foreach ($this->perms as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $role->givePermissionTo($this->perms);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $role = Role::where('name', 'responsable-achat')->where('guard_name', 'web')->first();
        if ($role) {
            $role->revokePermissionTo(['products.delete', 'units.edit', 'units.delete', 'packagings.delete']);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }
};

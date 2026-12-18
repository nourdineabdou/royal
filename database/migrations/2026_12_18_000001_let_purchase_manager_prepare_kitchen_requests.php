<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Une demande de cuisine peut être préparée par le magasinier OU par le responsable des achats.
 * Dans les deux cas, c'est le chef de cuisine qui valide la réception (le stock ne baisse qu'à ce moment).
 */
return new class extends Migration
{
    public function up(): void
    {
        $role = Role::where('name', 'responsable-achat')->where('guard_name', 'web')->first();
        if ($role) {
            $role->givePermissionTo(Permission::findOrCreate('kitchen.requests.prepare', 'web'));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $role = Role::where('name', 'responsable-achat')->where('guard_name', 'web')->first();
        if ($role && Permission::where('name', 'kitchen.requests.prepare')->exists()) {
            $role->revokePermissionTo('kitchen.requests.prepare');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

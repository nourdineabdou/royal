<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Chefs de cuisine des sites clients, chacun rattaché à son site :
 *
 *     php artisan db:seed --class=ChefsCuisineSeeder --force
 *
 * Mot de passe provisoire « password » : chacun doit le changer à sa première connexion.
 * Relançable sans risque : un chef qui a déjà choisi son mot de passe le garde.
 */
class ChefsCuisineSeeder extends Seeder
{
    /** [nom, nom d'utilisateur, noms possibles du site (le premier est créé si aucun n'existe)] */
    private const CHEFS = [
        ['Awa',     'awa',         ['BEA', 'PERSONNEL BEA']],
        ['Aida',    'aida',        ['BNM', 'PERSONNEL BNM']],
        ['Mohamed', 'mohamed.bmi', ['BMI', 'PERSONNEL BMI']], // « mohamed » est déjà pris par un administrateur
        ['Adama',   'adama',       ['KENZ', 'PERSONNEL KENZ']],
        ['Said',    'said',        ['TCN', 'PERSONNEL TCN', 'PERSONNEL PORT']], // TCN = le port dans les fiches RH
    ];

    public function run(): void
    {
        $rows = DB::transaction(function () {
            $role = Role::firstOrCreate(['name' => 'cuisinier', 'guard_name' => 'web']);
            $rows = [];

            foreach (self::CHEFS as [$name, $username, $siteNames]) {
                $site = Site::active()->whereIn('name', $siteNames)->orderBy('id')->first()
                    ?? Site::create([
                        'company_id' => Company::where('name', 'Catering Solution & Service')->firstOrFail()->id,
                        'name' => $siteNames[0], 'type' => 'catering', 'status' => 'active',
                    ]);

                $email = "{$username}@complexroyal.com";
                $user = User::where('email', $email)->first();
                if (!$user) {
                    $user = User::create([
                        'name' => $name, 'username' => User::uniqueUsernameFrom($username), 'email' => $email,
                        'password' => 'password', 'must_change_password' => true,
                    ]);
                } elseif ($user->must_change_password) {
                    $user->update(['password' => 'password']); // pas encore changé par le chef
                }
                $user->assignRole($role);
                // Sites choisis ensuite par l'administrateur : conservés
                if (!$user->sites()->exists()) {
                    $user->sites()->attach($site->id);
                }

                $rows[] = [$user->name, $user->username, $user->sites()->pluck('name')->join(', '), $user->must_change_password ? 'password' : '(choisi par le chef)'];
            }

            return $rows;
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->command?->table(['Chef', 'Nom d\'utilisateur', 'Site', 'Mot de passe provisoire'], $rows);
    }
}

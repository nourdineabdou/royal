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
 * Relançable sans risque : un compte existant garde son mot de passe.
 * Le mot de passe provisoire (au hasard) est affiché une seule fois, à la création ;
 * chacun le change à sa première connexion.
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
                $password = null;
                if (!$user) {
                    $password = $this->provisionalPassword();
                    $user = User::create([
                        'name' => $name, 'username' => User::uniqueUsernameFrom($username), 'email' => $email,
                        'password' => $password, 'must_change_password' => true,
                    ]);
                }
                $user->assignRole($role);
                // Sites choisis ensuite par l'administrateur : conservés
                if (!$user->sites()->exists()) {
                    $user->sites()->attach($site->id);
                }

                $rows[] = [$user->name, $user->username, $user->sites()->pluck('name')->join(', '), $password ?? '(inchangé)'];
            }

            return $rows;
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->command?->table(['Chef', 'Nom d\'utilisateur', 'Site', 'Mot de passe provisoire'], $rows);
    }

    /** 10 caractères faciles à dicter : sans 0/o, 1/l/i. */
    private function provisionalPassword(): string
    {
        $chars = 'abcdefghjkmnpqrstuvwxyz23456789';

        return implode('', array_map(fn () => $chars[random_int(0, strlen($chars) - 1)], range(1, 10)));
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Deux niveaux d'emballage par produit :
 *  - extérieur (carton, caisse, sac…) : contient N contenants unitaires ;
 *  - unitaire (bocal, bouteille, sachet…) : contient X g / mL / pièces.
 * Les types proposés dans les listes déroulantes sont créés ici ; les autres
 * sont ajoutés à la volée quand l'utilisateur écrit un nouveau nom.
 */
return new class extends Migration
{
    private const OUTER = ['Carton', 'Boîte', 'Caisse', 'Sac', 'Pack', 'Fardeau'];
    private const INNER = ['Bocal', 'Pot', 'Bouteille', 'Sachet', 'Canette', 'Boîte métallique', 'Bidon', 'Seau'];

    public function up(): void
    {
        Schema::table('packagings', function (Blueprint $table) {
            $table->string('level', 10)->nullable()->after('name'); // outer | inner
        });
        Schema::table('product_packagings', function (Blueprint $table) {
            $table->string('level', 10)->nullable()->after('packaging_id'); // outer | inner
        });
        Schema::table('products', function (Blueprint $table) {
            $table->string('brand')->nullable()->after('name');
        });

        $now = now();
        foreach (['outer' => self::OUTER, 'inner' => self::INNER] as $level => $names) {
            foreach ($names as $name) {
                $id = DB::table('packagings')->where('name', $name)->value('id');
                if ($id) {
                    DB::table('packagings')->where('id', $id)->update(['level' => $level]);
                } else {
                    DB::table('packagings')->insert(['name' => $name, 'level' => $level, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('brand'));
        Schema::table('product_packagings', fn (Blueprint $table) => $table->dropColumn('level'));
        Schema::table('packagings', fn (Blueprint $table) => $table->dropColumn('level'));
    }
};

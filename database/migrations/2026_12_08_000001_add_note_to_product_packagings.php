<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Remarque libre sur chaque emballage d'un produit (ex : « carton fournisseur X, 2 rangées »). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_packagings', function (Blueprint $table) {
            $table->string('note', 255)->nullable()->after('barcode');
        });
    }

    public function down(): void
    {
        Schema::table('product_packagings', function (Blueprint $table) {
            $table->dropColumn('note');
        });
    }
};

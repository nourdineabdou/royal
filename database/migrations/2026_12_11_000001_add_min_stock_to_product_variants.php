<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seuil d'alerte par variante (marque), en unité de base du produit.
 * Le stock reste commun au produit : son seuil (products.min_stock) devient la somme
 * des seuils de ses variantes. Le seuil actuel du produit passe à sa variante n° 1.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->decimal('min_stock', 12, 2)->nullable()->after('position');
        });

        foreach (DB::table('products')->whereNotNull('min_stock')->get(['id', 'min_stock']) as $p) {
            $first = DB::table('product_variants')->where('product_id', $p->id)->orderBy('position')->orderBy('id')->value('id');
            if ($first) {
                DB::table('product_variants')->where('id', $first)->update(['min_stock' => $p->min_stock]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropColumn('min_stock');
        });
    }
};

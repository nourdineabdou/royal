<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Variantes par marque : un produit (Olives noires entières) peut exister en plusieurs
 * marques (Cartier, Delicia…), chacune avec son carton, son contenant et ses codes-barres.
 * Le stock reste commun au produit, dans son unité de base.
 *
 * Pour que les achats, réceptions et transferts (qui repèrent un emballage par produit + type)
 * restent sans ambiguïté, une 2e variante qui utilise aussi « Carton » reçoit son propre
 * emballage « Carton · Delicia », relié au type « Carton » par packagings.type_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('brand', 100)->nullable();
            $table->string('image')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::table('product_packagings', function (Blueprint $table) {
            $table->foreignId('variant_id')->nullable()->after('product_id')
                ->constrained('product_variants')->cascadeOnDelete();
        });

        Schema::table('packagings', function (Blueprint $table) {
            $table->foreignId('type_id')->nullable()->after('level')
                ->constrained('packagings')->nullOnDelete(); // « Carton · Delicia » → « Carton »
        });

        // Chaque produit existant devient sa variante n° 1 (avec sa marque s'il en avait une).
        $now = now();
        foreach (DB::table('products')->get(['id', 'brand']) as $p) {
            $variantId = DB::table('product_variants')->insertGetId([
                'product_id' => $p->id, 'brand' => $p->brand, 'position' => 0,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('product_packagings')->where('product_id', $p->id)->update(['variant_id' => $variantId]);
        }
    }

    public function down(): void
    {
        Schema::table('packagings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('type_id');
        });
        Schema::table('product_packagings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('variant_id');
        });
        Schema::dropIfExists('product_variants');
    }
};

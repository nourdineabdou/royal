<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revue du catalogue : un produit peut être désactivé (doublon, plus utilisé) au lieu d'être supprimé,
 * et validé une fois son nom et ses emballages vérifiés.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('is_consumable');
            $table->timestamp('validated_at')->nullable()->after('is_active');
            $table->foreignId('validated_by')->nullable()->after('validated_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('validated_by');
            $table->dropColumn(['is_active', 'validated_at']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RH :
 *  - avances annulables (statut « cancelled » + traçabilité de l'annulation) ;
 *  - détail des retenues d'avance par fiche de paie (pour pouvoir annuler proprement) ;
 *  - montant réellement versé sur chaque fiche de paie (≠ net théorique).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE advances MODIFY status ENUM('pending','approved','deducted','completed','cancelled') NOT NULL");

        Schema::table('advances', function (Blueprint $table) {
            $table->timestamp('cancelled_at')->nullable()->after('status');
            $table->foreignId('cancelled_by')->nullable()->after('cancelled_at')->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable()->after('cancelled_by');
        });

        Schema::create('advance_deductions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advance_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->timestamps();
        });

        Schema::table('payrolls', function (Blueprint $table) {
            $table->decimal('amount_paid', 10, 2)->nullable()->after('net_salary');
        });

        // Fiches déjà payées : on considère que le net a été versé.
        DB::table('payrolls')->where('status', 'paid')->update(['amount_paid' => DB::raw('net_salary')]);
    }

    public function down(): void
    {
        Schema::table('payrolls', function (Blueprint $table) {
            $table->dropColumn('amount_paid');
        });

        Schema::dropIfExists('advance_deductions');

        Schema::table('advances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['cancelled_at', 'cancel_reason']);
        });

        DB::table('advances')->where('status', 'cancelled')->update(['status' => 'completed']);
        DB::statement("ALTER TABLE advances MODIFY status ENUM('pending','approved','deducted','completed') NOT NULL");
    }
};

<?php

namespace App\Console\Commands;

use App\Models\GoodsReceipt;
use App\Models\JournalEntry;
use App\Models\SupplierPayment;
use App\Models\SupplierReturn;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Démarrage en réel : efface les données de test des achats et du stock.
 *
 *     php artisan royal:reset-test-data            (affiche ce qui sera effacé, puis demande de taper EFFACER)
 *     php artisan royal:reset-test-data --confirmer=EFFACER   (sans question)
 *
 * Efface : demandes d'achat (+ devis), bons de commande, réceptions / BL, paiements et retours fournisseurs,
 * pièces jointes, écritures comptables de ces achats, demandes de sortie cuisine, historique des mouvements
 * de stock ; remet toutes les quantités en stock à 0.
 * Garde : produits, emballages, codes-barres, fournisseurs, magasins, utilisateurs, sites, RH, POS, etc.
 * Ensuite : saisir le vrai stock avec Stock › Stock initial.
 */
class ResetTestData extends Command
{
    protected $signature = 'royal:reset-test-data {--confirmer= : Taper EFFACER ici pour ne pas avoir de question}';
    protected $description = 'Efface les achats, BL, demandes d\'achat, sorties cuisine et mouvements de test, et remet le stock à 0';

    /** Tables vidées entièrement (la numérotation repart à 1), dans l'ordre enfants → parents. */
    private const TABLES = [
        'supplier_quote_items'       => 'Lignes de devis fournisseurs',
        'supplier_quotes'            => 'Devis fournisseurs',
        'purchase_request_items'     => 'Lignes de demandes d\'achat',
        'purchase_requests'          => 'Demandes d\'achat',
        'purchase_order_attachments' => 'Pièces jointes des commandes',
        'supplier_return_items'      => 'Lignes de retours fournisseurs',
        'supplier_returns'           => 'Retours fournisseurs',
        'supplier_payments'          => 'Paiements fournisseurs',
        'goods_receipt_items'        => 'Lignes de réceptions (BL)',
        'goods_receipts'             => 'Réceptions (BL)',
        'purchase_order_items'       => 'Lignes de bons de commande',
        'purchase_orders'            => 'Bons de commande / achats',
        'kitchen_request_item_sites' => 'Répartitions des sorties par site',
        'kitchen_request_items'      => 'Lignes de demandes de sortie',
        'kitchen_requests'           => 'Demandes de sortie cuisine',
        'stock_movements'            => 'Mouvements de stock (historique)',
    ];

    private const JOURNAL_SOURCES = [GoodsReceipt::class, SupplierReturn::class, SupplierPayment::class];

    public function handle(): int
    {
        $db = DB::connection()->getDatabaseName();
        $this->warn("Base de données : {$db}");
        $this->line('Voici ce qui va être effacé :');

        $rows = [];
        foreach (self::TABLES as $table => $label) {
            $rows[] = [$label, Schema::hasTable($table) ? DB::table($table)->count() : '—'];
        }
        $journal = JournalEntry::whereIn('source_type', self::JOURNAL_SOURCES)->count();
        $tx      = Schema::hasColumn('transactions', 'module') ? DB::table('transactions')->where('module', 'purchase')->count() : 0;
        $stock   = DB::table('stock_items')->where('quantity', '!=', 0)->count();
        $rows[] = ['Écritures comptables des achats (réceptions, retours, paiements)', $journal];
        $rows[] = ['Transactions « achat » (paiements fournisseurs)', $tx];
        $rows[] = ['Produits avec une quantité en stock → remise à 0', $stock];
        $this->table(['Données', 'Nombre'], $rows);

        $this->line('Conservé : produits, emballages, codes-barres, fournisseurs, magasins, utilisateurs, sites, RH, POS.');
        $this->newLine();
        $this->error(' ATTENTION : suppression définitive. Faites une sauvegarde de la base avant (cPanel › Sauvegarde, ou mysqldump). ');

        $answer = strtoupper(trim(preg_replace('/[^\p{L}]/u', '', (string) ($this->option('confirmer') ?? $this->ask('Pour confirmer, tapez EFFACER')))));
        if ($answer !== 'EFFACER') {
            $this->info('Annulé : rien n\'a été effacé.');
            return self::FAILURE;
        }

        // 1. Écritures comptables liées aux achats (les lignes suivent en cascade)
        DB::transaction(function () {
            JournalEntry::whereIn('source_type', self::JOURNAL_SOURCES)->delete();
            if (Schema::hasColumn('transactions', 'module')) {
                DB::table('transactions')->where('module', 'purchase')->delete();
            }
            DB::table('stock_items')->update(['quantity' => 0]);
        });

        // 2. Tables vidées (numérotation remise à 1)
        Schema::disableForeignKeyConstraints();
        try {
            foreach (array_keys(self::TABLES) as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->truncate();
                }
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        // 3. Fichiers joints (devis, factures, BL scannés)
        Storage::disk('local')->deleteDirectory('purchase-orders');

        $this->info('Terminé. Saisissez maintenant le vrai stock : Stock › Stock initial.');
        return self::SUCCESS;
    }
}

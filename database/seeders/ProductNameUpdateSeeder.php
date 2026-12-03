<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Renomme uniquement les produits déjà présents.
 *
 * Exécution en production :
 * php artisan db:seed --class=ProductNameUpdateSeeder --force
 */
class ProductNameUpdateSeeder extends Seeder
{
    public function run(): void
    {
        $updates = [
            'CR-002' => ['Riz Basmati KG', ['Riz Basmati']],
            'CR-014' => ['Quaker boite', ['Quaker']],
            'CR-015' => ['Sel boites', ['Sel Le Melt (nom à vérifier)']],
            'CR-042' => ['cube Maggi', ['Maggi']],
            'CR-053' => ['Thé', ['Thé 2020']],
            'CR-054' => ['Champignons (conserve)', ['Champignons en conserve']],
            'CR-058' => ['Thon mini (petit format)', ['Mini thon (petit format)']],
            'CR-060' => ['EQUAL – édulcorant sans calories (boîte)', ['Equal (nom à vérifier)']],
            'CR-062' => ['Tiges à brochettes', ['Tiges à brochettes en bois']],
            'CR-063' => ["Fleur d'oranger", ['Fleur d’oranger']],
            'CR-064' => ['Feuilles / papier de cuisson', ['Papier cuisson (feuilles 38 × 42 cm)']],
            'CR-065' => ['Nutella', ['Nutella chocolat (pot 750 g)']],
            'CR-066' => ['Confiture', ['Confiture (pot 500 g)']],
            'CR-067' => ["Madar (produit d'entretien)", ['Madar liquide (850 g)']],
            'CR-070' => ['Nettoyant pour sols Glow', ['Glow (boisson ou produit liquide)']],
            'CR-072' => ['Frites surgelées', ['Frites surgelées (Damaco)']],
            'CR-073' => ['Produit en sac — nom illisible', ['Produit en sac (nom à vérifier)']],
            'CR-075' => ['Cuisses de poulet', ['Cuisses de poulet (CaseFarms USA, 10 kg)']],
            'CR-076' => ['Viande avec os kg', ['Viande avec os']],
            'CR-077' => ['Viande sans os (beafteck)', ['Viande sans os']],
            'CR-080' => ['lait Raïb', ['Raïb / rayeb']],
            'CR-083' => ['Beurre Président', ['Beurre Président (200 g)']],
            'CR-084' => ['Jus de goyave / guava', ['Jus de goyave (YESSI, 1 L)']],
            'CR-085' => ["Jus d'orange", ['Jus d’orange (Juper, 1 L)']],
            'CR-088' => ['Œufs', ['Œufs frais (cartons de plateaux)']],
            'CR-091' => ['Fromage Gouda', ['Fromage gouda']],
            'CR-092' => ['Crème liquide', ['Crème liquide de cuisine (1 L)']],
            'CR-093' => ['Blanc de poulet carton', ['Filet de poulet (Lezita, 1 kg)']],
            'CR-094' => ['Jumbo (bouillon / tablettes)', ['Bouillon Jumbo (tablettes)']],
        ];

        $renamed = 0;
        $notFound = [];
        $ambiguous = [];
        $conflicts = [];

        DB::transaction(function () use ($updates, &$renamed, &$notFound, &$ambiguous, &$conflicts): void {
            foreach ($updates as $reference => [$newName, $oldNames]) {
                $product = Product::where('reference', $reference)->first();

                if ($product === null) {
                    $matches = Product::whereIn('name', $oldNames)->get();
                    if ($matches->count() > 1) {
                        $ambiguous[] = $reference . ': ' . implode(' / ', $oldNames);
                        continue;
                    }

                    $product = $matches->first();
                }

                if ($product === null) {
                    $notFound[] = $reference . ': ' . implode(' / ', $oldNames);
                    continue;
                }

                if ($product->name === $newName) {
                    continue;
                }

                if (Product::where('name', $newName)->where('id', '!=', $product->id)->exists()) {
                    $conflicts[] = $reference . ': ' . $newName;
                    continue;
                }

                $product->name = $newName;
                $product->save();
                $renamed++;
            }
        });

        $this->command?->info("Renommages effectués : {$renamed}. Aucun produit n'a été ajouté.");
        foreach (['Introuvables' => $notFound, 'Ambigus (ignorés)' => $ambiguous, 'Nom déjà utilisé (ignoré)' => $conflicts] as $label => $items) {
            if ($items !== []) {
                $this->command?->warn($label . ' : ' . implode('; ', $items));
            }
        }
    }
}

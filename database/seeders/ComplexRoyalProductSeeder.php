<?php

namespace Database\Seeders;

use App\Models\Packaging;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPackaging;
use App\Models\Unit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ComplexRoyalProductSeeder extends Seeder
{
    public function run(): void
    {
        $products = [
            ['CR-001', 'Riz cassé', 'Céréales & féculents', 'g', 'Sac de 25 kg', 25000],
            ['CR-002', 'Riz Basmati KG', 'Céréales & féculents', 'g', 'Carton de 5 kg', 5000],
            ['CR-003', 'Sac emporté', 'Emballages & jetables', 'pcs', 'Carton de 300 pcs', 300],
            ['CR-004', 'Derwile (sachets)', 'Pâtes & céréales', 'mL', 'Carton de 20 L', 20000],
            ['CR-005', 'Pâtes macaroni', 'Pâtes & céréales', 'g', 'Carton de 12 paquets de 500 g', 6000, 'Paquet de 500 g', 500],
            ['CR-006', 'Zyt Zytoune (huile olive)', 'Huiles & condiments', 'mL', 'Carton de 20 L', 20000],
            ['CR-007', 'Derwile (huile)', 'Huiles & condiments', 'mL', 'Carton de 15 L', 15000],
            ['CR-008', 'Tomate concentrée', 'Conserves & sauces', 'g', 'Carton de 6 boîtes de 2 kg', 12000, 'Boîte de 2 kg', 2000],
            ['CR-009', 'Spaghetti', 'Pâtes & céréales', 'g', 'Carton de 20 paquets de 500 g', 10000, 'Paquet de 500 g', 500],
            ['CR-010', 'Mayonnaise Rosa', 'Conserves & sauces', 'g', 'Carton de 6 boîtes de 1 kg', 6000, 'Boîte de 1 kg', 1000],
            ['CR-011', 'Thon', 'Conserves & sauces', 'g', 'Carton de 12 boîtes de 1 kg', 12000, 'Boîte de 1 kg', 1000],
            ['CR-012', 'Cornichon', 'Conserves & sauces', 'g', 'Carton de 72 boîtes de 300 g', 21600, 'Boîte de 300 g', 300],
            ['CR-013', 'Nesquik', 'Boissons & petit déjeuner', 'g', 'Carton de 12 boîtes de 390 g', 4680, 'Boîte de 390 g', 390],
            ['CR-014', 'Quaker boite', 'Boissons & petit déjeuner', 'g', 'Carton de 24 boîtes de 500 g', 12000, 'Boîte de 500 g', 500],
            ['CR-015', 'Sel boites', 'Épices & assaisonnements', 'g', 'Carton de 12 boîtes de 500 g', 6000, 'Boîte de 500 g', 500],
            ['CR-016', 'Kapi moutarde', 'Conserves & sauces', 'mL', 'Carton de 6 boîtes de 1 L', 6000, 'Boîte de 1 L', 1000],
            ['CR-017', 'Farine', 'Céréales & féculents', 'g', 'Sac de 5 kg', 5000],
            ['CR-018', 'Sucre', 'Sucre & pâtisserie', 'g', 'Sac de 5 kg', 5000],
            ['CR-019', 'Ketchup (catsup)', 'Conserves & sauces', 'g', 'Bouteille de 650 g', 650],
            ['CR-020', 'Golerella (nom à vérifier)', 'Conserves & sauces', 'g', 'Boîte de 160 g', 160],
            ['CR-021', 'Paidemi (nom à vérifier)', 'Épices & assaisonnements', 'pcs', 'Carton de 2 sachets', null],
            ['CR-022', 'Pain tacos 30 cm', 'Boulangerie & tortillas', 'pcs', 'Carton de 8 sachets', null],
            ['CR-023', 'Pain tacos 25 cm', 'Boulangerie & tortillas', 'pcs', 'Carton de 8 sachets', null],
            ['CR-024', 'Pain tacos 20 cm', 'Boulangerie & tortillas', 'pcs', 'Carton de 8 sachets', null],
            ['CR-025', 'Bicarbonate', 'Épices & assaisonnements', 'g', 'Carton de 100 boîtes de 90 g', 9000, 'Boîte de 90 g', 90],
            ['CR-026', 'Sucre vanilline', 'Sucre & pâtisserie', 'pcs', 'Paquet de 100 sachets', null],
            ['CR-027', 'Sucre bûchettes', 'Sucre & pâtisserie', 'g', 'Sachet de 5 kg', 5000],
            ['CR-028', 'Papier essuie-tout', 'Emballages & jetables', 'pcs', 'Carton de 8 rouleaux', 8, 'Rouleau', 1],
            ['CR-029', 'Barquette jetable', 'Emballages & jetables', 'pcs', 'Carton de 140 sachets', null],
            ['CR-030', 'Emporté soupe', 'Emballages & jetables', 'pcs', 'Carton de 1000 pcs', 1000],
            ['CR-031', 'Chimousse (nom à vérifier)', 'Emballages & jetables', 'pcs', 'Carton de 30 sachets', null],
            ['CR-032', 'Petite cuillère jetable', 'Emballages & jetables', 'pcs', 'Carton de 40 paquets de 50 pcs', 2000, 'Paquet de 50 pcs', 50],
            ['CR-033', 'Papier aluminium foil', 'Emballages & jetables', 'pcs', 'Carton de 6 paquets', null],
            ['CR-034', 'Papier cling film', 'Emballages & jetables', 'pcs', 'Carton de 6 paquets', null],
            ['CR-035', 'Javel', 'Entretien & hygiène', 'mL', 'Carton de 12 bouteilles de 1 L', 12000, 'Bouteille de 1 L', 1000],
            ['CR-036', 'Madame (produit à vérifier)', 'Entretien & hygiène', 'mL', 'Carton de 12 bouteilles de 1 L', 12000, 'Bouteille de 1 L', 1000],
            ['CR-037', 'Oumo Clean', 'Entretien & hygiène', 'pcs', 'Carton de 156 sachets', null],
            ['CR-038', 'Vinaigre d’alcool', 'Huiles & condiments', 'mL', 'Carton de 12 bouteilles de 1 L', 12000, 'Bouteille de 1 L', 1000],
            ['CR-039', 'Ananas (conserve)', 'Conserves & sauces', 'g', 'Carton de 24 boîtes de 340 g', 8160, 'Boîte de 340 g', 340],
            ['CR-040', 'Sauce Biggy', 'Conserves & sauces', 'g', 'Bouteille de 950 g', 950],
            ['CR-041', 'Gants', 'Emballages & jetables', 'pcs', 'Carton de 24 paquets', null],
            ['CR-042', 'cube Maggi', 'Épices & assaisonnements', 'pcs', 'Paquet', null],
            ['CR-043', 'Boîte de lait', 'Boissons & petit déjeuner', 'g', 'Boîte de 1 kg', 1000],
            ['CR-044', 'Mayonnaise Goya', 'Conserves & sauces', 'g', 'Boîte de 500 g', 500],
            ['CR-045', 'Haricots blancs', 'Conserves & sauces', 'g', 'Carton de 12 boîtes de 400 g', 4800, 'Boîte de 400 g', 400],
            ['CR-046', 'Macédoine', 'Conserves & sauces', 'g', 'Carton de 12 boîtes de 400 g', 4800, 'Boîte de 400 g', 400],
            ['CR-047', 'Petits pois', 'Conserves & sauces', 'g', 'Carton de 12 boîtes de 400 g', 4800, 'Boîte de 400 g', 400],
            ['CR-048', 'Maïs', 'Conserves & sauces', 'g', 'Carton de 12 boîtes de 400 g', 4800, 'Boîte de 400 g', 400],
            ['CR-049', 'Olives vertes', 'Conserves & sauces', 'pcs', 'Carton de 12 bouteilles', null],
            ['CR-050', 'Olives noires', 'Conserves & sauces', 'pcs', 'Carton de 12 bouteilles', null],
            ['CR-051', 'Essence banane', 'Arômes & pâtisserie', 'mL', 'Paquet de 12 bouteilles de 30 mL', 360, 'Bouteille de 30 mL', 30],
            ['CR-052', 'Essence coco', 'Arômes & pâtisserie', 'mL', 'Paquet de 12 bouteilles de 30 mL', 360, 'Bouteille de 30 mL', 30],
            ['CR-053', 'Thé', 'Boissons & petit déjeuner', 'g', 'Carton de 200 paquets de 25 g', 5000, 'Paquet de 25 g', 25],
            ['CR-054', 'Champignons (conserve)', 'Conserves & sauces', 'g', 'Boîte (contenance à vérifier)', null],
            ['CR-055', 'ADJA (assaisonnement liquide)', 'Épices & assaisonnements', 'mL', 'Carton de 12 bouteilles de 1 L', 12000, 'Bouteille de 1 L', 1000],
            ['CR-056', 'Mayonnaise Cheffin', 'Conserves & sauces', 'g', 'Carton de 4 sacs de 5 kg', 20000, 'Sac de 5 kg', 5000],
            ['CR-057', 'Tayba (produit à identifier)', 'Autres / à identifier', 'g', 'Sac de 5 kg', 5000],
            ['CR-058', 'Thon mini (petit format)', 'Conserves & sauces', 'pcs', 'Carton (contenu à vérifier)', null],
            ['CR-059', 'Café (dosettes / sachets)', 'Boissons & petit déjeuner', 'g', 'Carton (contenu à vérifier)', null],
            ['CR-060', 'EQUAL – édulcorant sans calories (boîte)', 'Autres / à identifier', 'pcs', 'Carton de 1000 sachets', 1000],
            ['CR-061', 'Lait (désignation incomplète)', 'Boissons & petit déjeuner', 'pcs', 'Pièce (contenu à vérifier)', null],
            ['CR-062', 'Tiges à brochettes', 'Emballages & jetables', 'pcs', 'Paquet (contenu à vérifier)', null],
            ['CR-063', 'Fleur d\'oranger', 'Arômes & pâtisserie', 'mL', 'Flacon de 100 mL', 100],
            ['CR-064', 'Feuilles / papier de cuisson', 'Emballages & jetables', 'pcs', 'Tube (contenu à vérifier)', null],
            ['CR-065', 'Nutella', 'Conserves & sauces', 'g', 'Carton (contenu à vérifier)', null, 'Pot de 750 g', 750],
            ['CR-066', 'Confiture', 'Conserves & sauces', 'g', 'Carton (contenu à vérifier)', null, 'Pot de 500 g', 500],
            ['CR-067', 'Madar (produit d\'entretien)', 'Entretien & hygiène', 'g', 'Bouteille de 850 g', 850],
            ['CR-068', 'Savon liquide mains', 'Entretien & hygiène', 'mL', 'Carton de 12 bouteilles de 400 mL', 4800, 'Bouteille de 400 mL', 400],
            ['CR-069', 'OVI (produit à identifier)', 'Entretien & hygiène', 'g', 'Carton (contenu à vérifier)', null, 'Bouteille de 300 g', 300],
            ['CR-070', 'Nettoyant pour sols Glow', 'Autres / à identifier', 'mL', 'Bouteille de 1,5 L', 1500],
            ['CR-071', 'Petit lait (boisson)', 'Boissons & petit déjeuner', 'mL', 'Carton de 24 pièces de 200 mL', 4800, 'Pièce de 200 mL', 200],
            ['CR-072', 'Frites surgelées', 'Surgelés', 'g', 'Carton de 4 sachets de 2,5 kg', 10000, 'Sachet de 2,5 kg', 2500],
            ['CR-073', 'Produit en sac — nom illisible', 'Autres / à identifier', 'g', 'Sac de 25 kg', 25000],
            ['CR-074', 'Pommes de terre', 'Fruits & légumes frais', 'g', 'Sac de 25 kg', 25000],
            ['CR-075', 'Cuisses de poulet', 'Viandes & volailles', 'g', 'Carton de 10 kg', 10000],
            ['CR-076', 'Viande avec os kg', 'Viandes & volailles', 'g', 'Kilogramme', 1000],
            ['CR-077', 'Viande sans os (beafteck)', 'Viandes & volailles', 'g', 'Kilogramme', 1000],
            ['CR-078', 'Pommes (fruit)', 'Fruits & légumes frais', 'pcs', 'Pièce', 1],
            ['CR-079', 'Yaourts', 'Produits laitiers & œufs', 'pcs', 'Pièce', 1],
            ['CR-080', 'lait Raïb', 'Produits laitiers & œufs', 'pcs', 'Pièce', 1],
            ['CR-081', 'Beurre (marque non précisée)', 'Produits laitiers & œufs', 'pcs', 'Carton (contenu à vérifier)', null],
            ['CR-082', 'Fromage cheddar', 'Produits laitiers & œufs', 'pcs', 'Carton de 36 pièces', 36, 'Pièce', 1],
            ['CR-083', 'Beurre Président', 'Produits laitiers & œufs', 'pcs', 'Carton (contenu à vérifier)', null, 'Pièce de 200 g', 1],
            ['CR-084', 'Jus de goyave / guava', 'Boissons & petit déjeuner', 'mL', 'Carton de 12 bouteilles de 1 L', 12000, 'Bouteille de 1 L', 1000],
            ['CR-085', 'Jus d\'orange', 'Boissons & petit déjeuner', 'mL', 'Carton (nombre de bouteilles à vérifier)', null, 'Bouteille de 1 L', 1000],
            ['CR-086', 'Eau embouteillée', 'Boissons & petit déjeuner', 'mL', 'Carton (contenance à vérifier)', null],
            ['CR-087', 'Insecticide en bombe ORO', 'Boissons & petit déjeuner', 'mL', 'Carton de 12 bouteilles de 750 mL', 9000, 'Bouteille de 750 mL', 750],
            ['CR-088', 'Œufs', 'Produits laitiers & œufs', 'pcs', 'Carton (contenu à vérifier)', null],
            ['CR-089', 'Carottes', 'Fruits & légumes frais', 'g', 'Kilogramme', 1000],
            ['CR-090', 'Poivrons assortis (rouges / jaunes / verts)', 'Fruits & légumes frais', 'g', 'Kilogramme', 1000],
            ['CR-091', 'Fromage Gouda', 'Produits laitiers & œufs', 'g', 'Carton (poids à vérifier)', null],
            ['CR-092', 'Crème liquide', 'Produits laitiers & œufs', 'mL', 'Carton de 12 briques de 1 L', 12000, 'Brique de 1 L', 1000],
            ['CR-093', 'Blanc de poulet carton', 'Viandes & volailles', 'g', 'Carton de 12 pièces de 1 kg', 12000, 'Pièce de 1 kg', 1000],
            ['CR-094', 'Jumbo (bouillon / tablettes)', 'Épices & assaisonnements', 'pcs', 'Tablette (conditionnement à vérifier)', null],
            ['CR-095', 'Fourchettes jetables', 'Emballages & jetables', 'pcs', 'Paquet de 50 pièces', 50, 'Pièce', 1],
        ];

        // Codes-barres exportés de l'hébergeur, associés à la référence CR et à la quantité emballée.
        $productBarcodes = [
            'CR-007' => '130676000098',
            'CR-021' => '8410087413471',
            'CR-022' => '5901549802702',
            'CR-023' => '5901549802436',
            'CR-024' => '5901549802016',
            'CR-025' => '6043000030473',
            'CR-026' => '6043000030541',
            'CR-027' => '3220033941195',
            'CR-028' => '8005495469440',
            'CR-029' => '17466434',
            'CR-032' => '6971124000297',
            'CR-033' => '5056141860138',
            'CR-034' => '5056141860077',
            'CR-035' => '6211455675451',
            'CR-036' => '6210290115764',
            'CR-037' => '8998866610988',
            'CR-038' => '6044000017419',
            'CR-039' => '8859556701754',
            'CR-040' => '5425021580204',
            'CR-041' => '6902860346851',
            'CR-042' => '8410300342465',
            'CR-043' => '6111242101180',
            'CR-044' => '5410832564963',
            'CR-045' => '3464130001486',
            'CR-046' => '3464130002063',
            'CR-047' => '3464130001400',
            'CR-048' => '3464130002124',
            'CR-049' => '5412535000151',
            'CR-050' => '6111245661179',
            'CR-051' => '6043000021075',
            'CR-052' => '6043000021082',
            'CR-054' => '8436007954183',
            'CR-056' => '8682084236623',
            'CR-058' => '8412604984433',
            'CR-059' => '6181002002415',
            'CR-060' => '300258901198',
            'CR-061' => '8716200348089',
            'CR-062' => '6949284600121',
            'CR-064' => '8413080029700',
            'CR-083' => '3155250340141',
            'CR-086' => '6046000051646',
        ];

        $packagingBarcodes = [
            'CR-005' => ['6000.00' => '6111251460476'],
            'CR-008' => ['12000.00' => '6972973760066'],
            'CR-009' => ['10000.00' => '8690946350936'],
            'CR-011' => ['1000.00' => '5600395032379'],
            'CR-012' => ['21600.00' => '8436007954749'],
            'CR-013' => ['4680.00' => '7613039490266'],
            'CR-014' => ['500.00' => '5000108478119'],
            'CR-015' => ['500.00' => '005601330037'],
            'CR-016' => ['1000.00' => '6044000170428'],
            'CR-017' => ['5000.00' => '6111246930038'],
            'CR-019' => ['650.00' => '8691573099670'],
            'CR-020' => ['160.00' => '9581133172006'],
            'CR-053' => ['25.00' => '6972369930301'],
            'CR-063' => ['100.00' => '6043000031067'],
            'CR-065' => ['750.00' => '80176800'],
            'CR-066' => ['500.00' => '6111021013208'],
            'CR-068' => ['4800.00' => '6111259731387'],
            'CR-069' => ['300.00' => '6111259733855'],
            'CR-070' => ['1500.00' => '6780201379610'],
            'CR-071' => ['4800.00' => '6223001877356'],
            'CR-082' => ['1.00' => '3228020490336'],
            'CR-085' => ['1000.00' => '6111251751888'],
            'CR-087' => ['9000.00' => '8410498010238'],
        ];

        /*
         * Produits « consommables » = vendus tels quels au POS catering (is_consumable + sale_price).
         * Tout le catalogue ci-dessus est de la matière première, du jetable ou de l'entretien :
         * rien n'est vendu directement au client, donc aucun produit n'est consommable par défaut.
         * Pour en rendre un vendable, ajoutez sa référence et son prix de vente (MRU, par unité de base).
         * Exemple : 'CR-053' => 10.00,
         */
        $consumables = [
        ];

        $legacyNames = [
            'CR-002' => ['Riz Basmati'],
            'CR-014' => ['Quaker'],
            'CR-015' => ['Sel Le Melt (nom à vérifier)'],
            'CR-042' => ['Maggi'],
            'CR-053' => ['Thé 2020'],
            'CR-054' => ['Champignons en conserve'],
            'CR-058' => ['Mini thon (petit format)'],
            'CR-060' => ['Equal (nom à vérifier)'],
            'CR-062' => ['Tiges à brochettes en bois'],
            'CR-063' => ['Fleur d’oranger'],
            'CR-064' => ['Papier cuisson (feuilles 38 × 42 cm)'],
            'CR-065' => ['Nutella chocolat (pot 750 g)'],
            'CR-066' => ['Confiture (pot 500 g)'],
            'CR-067' => ['Madar liquide (850 g)'],
            'CR-070' => ['Glow (boisson ou produit liquide)'],
            'CR-072' => ['Frites surgelées (Damaco)'],
            'CR-073' => ['Produit en sac (nom à vérifier)'],
            'CR-075' => ['Cuisses de poulet (CaseFarms USA, 10 kg)'],
            'CR-076' => ['Viande avec os'],
            'CR-077' => ['Viande sans os'],
            'CR-080' => ['Raïb / rayeb'],
            'CR-083' => ['Beurre Président (200 g)'],
            'CR-084' => ['Jus de goyave (YESSI, 1 L)'],
            'CR-085' => ['Jus d’orange (Juper, 1 L)'],
            'CR-087' => ['ORO (boisson)'],
            'CR-088' => ['Œufs frais (cartons de plateaux)'],
            'CR-091' => ['Fromage gouda'],
            'CR-092' => ['Crème liquide de cuisine (1 L)'],
            'CR-093' => ['Filet de poulet (Lezita, 1 kg)'],
            'CR-094' => ['Bouillon Jumbo (tablettes)'],
        ];

        $createdProductCount = 0;
        $existingProductCount = 0;

        DB::transaction(function () use ($products, $consumables, $legacyNames, $productBarcodes, $packagingBarcodes, &$createdProductCount, &$existingProductCount): void {
            $units = [
                'g' => ['name' => 'Gramme', 'symbol' => 'g'],
                'mL' => ['name' => 'Millilitre', 'symbol' => 'mL'],
                'pcs' => ['name' => 'Pièce', 'symbol' => 'pcs'],
            ];

            $unitIds = [];
            foreach ($units as $symbol => $unit) {
                $unitIds[$symbol] = Unit::firstOrCreate(
                    ['symbol' => $symbol],
                    ['name' => $unit['name']]
                )->id;
            }

            foreach ($products as $row) {
                [$reference, $name, $categoryName, $unitSymbol, $mainPackagingName, $mainQuantity] = $row;
                $unitId = $unitIds[$unitSymbol];

                $product = Product::where('reference', $reference)->first();
                if ($product === null) {
                    $product = Product::where('name', $name)->first();
                }
                if ($product === null && isset($legacyNames[$reference])) {
                    $product = Product::whereIn('name', $legacyNames[$reference])->first();
                }

                if ($product === null) {
                    $category = ProductCategory::firstOrCreate(['name' => $categoryName]);
                    $mainPackaging = Packaging::firstOrCreate(['name' => $mainPackagingName]);

                    $product = new Product;
                    $product->fill([
                        'name' => $name,
                        'reference' => $reference,
                        'barcode' => $productBarcodes[$reference] ?? null,
                        'unit_id' => $unitId,
                        'product_category_id' => $category->id,
                        'packaging_id' => $mainPackaging->id,
                        'is_bulk' => false,
                        'is_consumable' => array_key_exists($reference, $consumables),
                        'sale_price' => $consumables[$reference] ?? null,
                    ]);
                    $product->save();
                    $createdProductCount++;
                } else {
                    $existingProductCount++;
                    if ($product->name !== $name) {
                        $product->name = $name;
                    }
                    if ($product->barcode === null && isset($productBarcodes[$reference])) {
                        $product->barcode = $productBarcodes[$reference];
                    }
                    if ($product->isDirty()) {
                        $product->save();
                    }
                    $mainPackaging = Packaging::firstOrCreate(['name' => $mainPackagingName]);
                }

                $mainBarcodeKey = $mainQuantity === null ? null : number_format((float) $mainQuantity, 2, '.', '');
                $this->saveProductPackaging(
                    $product->id,
                    $mainPackaging->id,
                    $mainQuantity,
                    $packagingBarcodes[$reference][$mainBarcodeKey] ?? null
                );

                if (isset($row[6], $row[7])) {
                    $innerPackaging = Packaging::firstOrCreate(['name' => $row[6]]);
                    $innerBarcodeKey = number_format((float) $row[7], 2, '.', '');
                    $this->saveProductPackaging(
                        $product->id,
                        $innerPackaging->id,
                        $row[7],
                        $packagingBarcodes[$reference][$innerBarcodeKey] ?? null
                    );
                }
            }
        });

        $this->command?->info(
            'Catalogue Complex Royal : '.$createdProductCount.' produits ajoutés, '
            .$existingProductCount.' déjà présents conservés.'
        );
    }

    private function saveProductPackaging(int $productId, int $packagingId, ?int $quantity, ?string $barcode = null): void
    {
        if ($quantity === null || $quantity <= 0) {
            return;
        }

        $productPackaging = ProductPackaging::firstOrCreate(
            ['product_id' => $productId, 'packaging_id' => $packagingId],
            ['quantity' => $quantity]
        );

        if ($productPackaging->barcode === null && $barcode !== null) {
            $productPackaging->barcode = $barcode;
            $productPackaging->save();
        }
    }
}

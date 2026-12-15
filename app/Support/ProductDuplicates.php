<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Str;

/**
 * Produits actifs dont les noms se ressemblent : même nom aux accents, au pluriel et à l'ordre
 * des mots près (« Tomates concentrées » / « tomate concentree »), ou à une ou deux lettres près
 * (« Tomatte » / « Tomate »). Sert à repérer les doublons à désactiver.
 */
class ProductDuplicates
{
    /** @return array<int, int[]> id du produit => ids des produits qui lui ressemblent */
    public static function map(): array
    {
        $keys = Product::where('is_active', true)->pluck('name', 'id')
            ->map(fn ($n) => self::key((string) $n))->filter()->all();

        $map = [];
        $ids = array_keys($keys);
        $n = count($ids);
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                if (self::similar($keys[$ids[$i]], $keys[$ids[$j]])) {
                    $map[$ids[$i]][] = $ids[$j];
                    $map[$ids[$j]][] = $ids[$i];
                }
            }
        }

        return $map;
    }

    /** « Tomates concentrées (Delicia) » → « concentree delicia tomate » */
    public static function key(string $name): string
    {
        $s = Str::lower(Str::ascii($name));
        $words = preg_split('/[^a-z0-9]+/', $s, -1, PREG_SPLIT_NO_EMPTY);
        $words = array_map(fn ($w) => strlen($w) > 3 ? preg_replace('/[sx]$/', '', $w) : $w, $words);
        $words = array_values(array_filter($words, fn ($w) => !in_array($w, ['de', 'du', 'la', 'le', 'les', 'en', 'a', 'au'], true)));
        sort($words);

        return implode(' ', $words);
    }

    private static function similar(string $a, string $b): bool
    {
        if ($a === $b) {
            return true;
        }
        // « Pain 20 cm » / « Pain 25 cm » : tailles différentes, pas un doublon
        preg_match_all('/\d+/', $a, $na);
        preg_match_all('/\d+/', $b, $nb);
        if ($na[0] !== $nb[0]) {
            return false;
        }
        $min = min(strlen($a), strlen($b));
        if ($min < 5 || abs(strlen($a) - strlen($b)) > 2) {
            return false;
        }

        return levenshtein($a, $b) <= ($min >= 10 ? 2 : 1);
    }
}

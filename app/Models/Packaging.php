<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Packaging extends Model
{
    protected $fillable = ['name', 'level', 'type_id', 'image', 'description'];

    /** Listes proposées sur la fiche produit, dans cet ordre (les noms écrits à la main suivent). */
    public const OUTER_TYPES = ['Carton', 'Boîte', 'Caisse', 'Sac', 'Pack', 'Fardeau'];
    public const INNER_TYPES = ['Bocal', 'Pot', 'Bouteille', 'Sachet', 'Canette', 'Boîte métallique', 'Bidon', 'Seau'];

    /**
     * Types proposés pour un niveau (outer | inner) : la liste standard, puis les types
     * ajoutés à la main pour ce niveau, puis $keepIds (emballages déjà utilisés par le produit).
     */
    public static function choices(string $level, array $keepIds = []): \Illuminate\Support\Collection
    {
        $standard = $level === 'outer' ? self::OUTER_TYPES : self::INNER_TYPES;
        $all = static::where('level', $level)->orWhereIn('id', array_values(array_filter($keepIds)))->get();

        return $all->sortBy(function (self $p) use ($standard) {
            $i = array_search($p->name, $standard, true);

            return $i === false ? '1' . mb_strtolower($p->name) : '0' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);
        })->values();
    }

    /** Nom court, sans la contenance : « Carton de 12 bouteilles de 1 L » → « Carton ». */
    public static function shortName(string $name): string
    {
        return trim(preg_split('/\s+(?:de|d\'|\(|·)\s*/u', trim($name))[0]) ?: trim($name);
    }

    /** Pluriel simple du nom court : Bocal → bocaux, Boîte métallique → boîtes métalliques. */
    public static function plural(string $name, float $n = 2): string
    {
        $name = mb_strtolower(self::shortName($name));
        if ($n < 2) {
            return $name;
        }
        $words = explode(' ', $name);
        foreach ($words as $i => $w) {
            if (in_array($w, ['de', 'en', 'à'], true) || preg_match('/^[\d(]/u', $w)) {
                break;
            }
            $words[$i] = match (true) {
                (bool) preg_match('/[sxz]$/u', $w) => $w,
                (bool) preg_match('/al$/u', $w) => mb_substr($w, 0, -2) . 'aux',
                (bool) preg_match('/(eau|eu)$/u', $w) => $w . 'x',
                default => $w . 's',
            };
        }

        return implode(' ', $words);
    }

    /** Type générique d'un emballage de variante : « Carton · Delicia » → « Carton ». */
    public function type()
    {
        return $this->belongsTo(self::class, 'type_id');
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function productPackagings()
    {
        return $this->hasMany(ProductPackaging::class);
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? asset('storage/' . $this->image) : null;
    }
}

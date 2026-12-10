<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Variante d'un produit par marque (Cartier, Delicia…) : son conditionnement extérieur,
 * son contenant unitaire et leurs codes-barres. Le stock est commun au produit.
 */
class ProductVariant extends Model
{
    protected $fillable = ['product_id', 'brand', 'image', 'position'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function packagings()
    {
        return $this->hasMany(ProductPackaging::class, 'variant_id');
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? asset('storage/' . $this->image) : null;
    }

    /**
     * Emballages de cette variante, pris dans ceux déjà chargés du produit.
     * Les emballages sans variante (ajoutés par un autre écran) vont avec la 1re variante.
     */
    public function packagingsFrom(Collection $productPackagings, bool $isFirst): Collection
    {
        return $productPackagings->filter(fn ($pp) => $pp->variant_id === $this->id || ($isFirst && $pp->variant_id === null))->values();
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Jeton de l'application mobile (seule son empreinte est enregistrée). */
class ApiToken extends Model
{
    protected $fillable = ['user_id', 'name', 'token', 'last_used_at', 'expires_at'];

    protected $casts = ['last_used_at' => 'datetime', 'expires_at' => 'datetime'];

    /** Durée de validité : la connexion reste ouverte 60 jours sans utilisation. */
    public const IDLE_DAYS = 60;

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Crée un jeton et renvoie sa valeur en clair (montrée une seule fois). */
    public static function issue(User $user, ?string $device): string
    {
        $plain = Str::random(64);
        self::create([
            'user_id'    => $user->id,
            'name'       => $device ? mb_substr($device, 0, 100) : null,
            'token'      => hash('sha256', $plain),
            'expires_at' => now()->addDays(self::IDLE_DAYS),
        ]);

        return $plain;
    }

    public static function findValid(?string $plain): ?self
    {
        if (!$plain) {
            return null;
        }
        $token = self::with('user')->where('token', hash('sha256', $plain))->first();
        if (!$token || !$token->user || ($token->expires_at && $token->expires_at->isPast())) {
            return null;
        }

        return $token;
    }
}

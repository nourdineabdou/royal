<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Application mobile : « Authorization: Bearer <jeton> ».
 * L'utilisateur est ensuite connecté pour la requête, donc les permissions (can, hasRole)
 * et auth()->id() marchent comme sur le site.
 */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = ApiToken::findValid($request->bearerToken());
        if (!$token) {
            return response()->json(['message' => 'Session expirée, reconnectez-vous.'], 401);
        }

        // Prolonge la session ; écrit au plus une fois par heure
        if (!$token->last_used_at || $token->last_used_at->lt(now()->subHour())) {
            $token->forceFill(['last_used_at' => now(), 'expires_at' => now()->addDays(ApiToken::IDLE_DAYS)])->save();
        }

        Auth::setUser($token->user);
        $request->attributes->set('api_token', $token);
        $request->setUserResolver(fn () => $token->user);

        return $next($request);
    }
}

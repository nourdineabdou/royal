<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\User;
use App\Support\MobileModules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Connexion de l'application mobile (mêmes identifiants que le site). */
class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'login'    => 'required|string|max:255',
            'password' => 'required|string',
            'device'   => 'nullable|string|max:100',
        ], [
            'login.required'    => 'Tapez votre nom d\'utilisateur ou votre e-mail.',
            'password.required' => 'Tapez votre mot de passe.',
        ]);

        $user = User::findForLogin($data['login']);
        if (!$user || !Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['login' => 'Identifiant ou mot de passe incorrect.']);
        }

        return response()->json([
            'token' => ApiToken::issue($user, $data['device'] ?? null),
            'user'  => $this->profile($user),
        ]);
    }

    public function me(Request $request)
    {
        return response()->json(['user' => $this->profile($request->user())]);
    }

    public function logout(Request $request)
    {
        $request->attributes->get('api_token')?->delete();

        return response()->json(['message' => 'Déconnecté.']);
    }

    /** Changement du mot de passe (obligatoire après un mot de passe provisoire). */
    public function password(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'current_password' => 'required|string',
            'password'         => 'required|string|min:6|confirmed',
        ], [
            'password.min'       => 'Le mot de passe doit faire au moins 6 caractères.',
            'password.confirmed' => 'Les deux mots de passe ne sont pas identiques.',
        ]);
        if (!Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Mot de passe actuel incorrect.']);
        }
        $user->forceFill(['password' => Hash::make($data['password']), 'must_change_password' => false])->save();

        return response()->json(['message' => 'Mot de passe changé.', 'user' => $this->profile($user->fresh())]);
    }

    private function profile(User $user): array
    {
        return [
            'id'                   => $user->id,
            'name'                 => $user->name,
            'username'             => $user->username,
            'email'                => $user->email,
            'roles'                => $user->getRoleNames()->values(),
            'must_change_password' => (bool) $user->must_change_password,
            'modules'              => MobileModules::for($user),
            'can'                  => MobileModules::abilities($user),
        ];
    }
}

<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\TokenService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authentification par JWT d'accès :
 * cookie HttpOnly `access_token` (navigateur) ou header `Authorization: Bearer` (clients API/tests).
 * Attache au request : `user`, `organization_id`, `role` — base du multi-tenancy.
 */
class AuthenticateJwt
{
    public function __construct(private readonly TokenService $tokens) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->cookies->get('access_token');

        $authorization = $request->header('Authorization');
        if ($token === null && $authorization !== null && str_starts_with($authorization, 'Bearer ')) {
            $token = substr($authorization, 7);
        }

        if ($token === null || $token === '') {
            return response()->json(['message' => 'Non authentifié.'], 401);
        }

        try {
            $claims = $this->tokens->decodeAccessToken($token);
        } catch (\Throwable) {
            return response()->json(['message' => 'Session invalide ou expirée.'], 401);
        }

        $user = User::find((int) $claims->sub);
        if ($user === null || ! $user->is_active) {
            return response()->json(['message' => 'Compte utilisateur inactif ou introuvable.'], 401);
        }

        // Cohérence tenant : le JWT et l'utilisateur doivent désigner la même organisation.
        if ((int) ($claims->org ?? 0) !== (int) ($user->organization_id ?? 0)) {
            return response()->json(['message' => 'Session incohérente pour cette organisation.'], 401);
        }

        $request->attributes->set('user', $user);
        $request->attributes->set('organization_id', $user->organization_id);
        $request->attributes->set('role', $user->role);
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}

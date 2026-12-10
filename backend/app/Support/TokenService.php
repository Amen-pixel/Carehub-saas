<?php

namespace App\Support;

use App\Models\RefreshToken;
use App\Models\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

/**
 * Émission et rotation des tokens d'authentification.
 *
 * - Access token : JWT HS256 de courte durée (15 min par défaut),
 *   envoyé au navigateur dans un cookie HttpOnly.
 * - Refresh token : valeur opaque aléatoire ; seul son SHA-256 est stocké
 *   en base. À chaque usage, il est révoqué et remplacé (rotation).
 *   Si un ancien refresh token révoqué est réutilisé, on considère qu'il
 *   a pu être volé : **toutes** les sessions de l'utilisateur sont révoquées.
 */
class TokenService
{
    /**
     * Crée une paire access + refresh pour un utilisateur.
     *
     * @return array{access: string, refresh: string, refresh_model: RefreshToken}
     */
    public function issue(User $user, ?Request $request = null): array
    {
        $refreshPlain = bin2hex(random_bytes(32));

        $model = RefreshToken::create([
            'user_id' => $user->id,
            'organization_id' => $user->organization_id,
            'token_hash' => hash('sha256', $refreshPlain),
            'expires_at' => now()->addDays((int) config('jwt.refresh_ttl_days', 30)),
            'user_agent' => $request?->userAgent(),
            'ip_address' => $request?->ip(),
        ]);

        return [
            'access' => $this->makeAccessToken($user),
            'refresh' => $refreshPlain,
            'refresh_model' => $model,
        ];
    }

    /**
     * Valide un refresh token présenté, le révoque et en émet un nouveau.
     *
     * @return array{access: string, refresh: string, refresh_model: RefreshToken, user: User}
     *
     * @throws InvalidArgumentException token inconnu ou expiré
     * @throws RuntimeException         réutilisation détectée (vol suspecté)
     */
    public function rotate(string $refreshPlain, ?Request $request = null): array
    {
        $model = RefreshToken::where('token_hash', hash('sha256', $refreshPlain))->first();

        if ($model === null) {
            throw new InvalidArgumentException('Refresh token invalide.');
        }

        if ($model->isRevoked()) {
            // Réutilisation d'un token déjà remplacé : possible vol.
            RefreshToken::where('user_id', $model->user_id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
            throw new RuntimeException('Réutilisation de refresh token détectée : toutes les sessions ont été révoquées.');
        }

        if ($model->isExpired()) {
            throw new InvalidArgumentException('Refresh token expiré.');
        }

        $user = $model->user;
        if ($user === null || ! $user->is_active) {
            throw new InvalidArgumentException('Compte utilisateur inactif ou introuvable.');
        }

        $issued = $this->issue($user, $request);
        $model->update([
            'revoked_at' => now(),
            'replaced_by_token_id' => $issued['refresh_model']->id,
        ]);

        return [
            ...$issued,
            'user' => $user,
        ];
    }

    /**
     * Révoque le refresh token présenté (déconnexion).
     */
    public function revoke(string $refreshPlain): void
    {
        RefreshToken::where('token_hash', hash('sha256', $refreshPlain))
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    /**
     * Décode et vérifie un JWT d'accès.
     *
     * @throws InvalidArgumentException si le token est invalide/expiré
     */
    public function decodeAccessToken(string $token): object
    {
        $secret = (string) config('jwt.secret');

        if ($secret === '') {
            throw new InvalidArgumentException('JWT_SECRET non configuré.');
        }

        $decoded = JWT::decode($token, new Key($secret, (string) config('jwt.algo', 'HS256')));

        if (($decoded->type ?? null) !== 'access') {
            throw new InvalidArgumentException('Type de token invalide.');
        }

        return $decoded;
    }

    private function makeAccessToken(User $user): string
    {
        $secret = (string) config('jwt.secret');

        if ($secret === '') {
            throw new RuntimeException('JWT_SECRET non configuré.');
        }

        $now = time();
        $ttlMinutes = (int) config('jwt.access_ttl_minutes', 15);

        $payload = [
            'iss' => 'carehub',
            'sub' => (string) $user->id,
            'org' => $user->organization_id,
            'role' => $user->role,
            'type' => 'access',
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + $ttlMinutes * 60,
            'jti' => (string) \Illuminate\Support\Str::uuid(),
        ];

        return JWT::encode($payload, $secret, (string) config('jwt.algo', 'HS256'));
    }
}

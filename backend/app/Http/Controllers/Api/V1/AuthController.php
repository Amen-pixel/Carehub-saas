<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\User;
use App\Support\Roles;
use App\Support\TokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

class AuthController extends Controller
{
    public function __construct(private readonly TokenService $tokens) {}

    /**
     * Inscription : crée une organisation (tenant) et son administrateur.
     */
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'organization_name' => ['required', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $email = Str::lower(trim($data['email']));

        $result = DB::transaction(function () use ($data, $email, $request) {
            $slug = $this->uniqueSlug(Str::slug($data['organization_name']) ?: 'organisation');

            $organization = Organization::create([
                'name' => $data['organization_name'],
                'slug' => $slug,
                'type' => 'clinic',
            ]);

            $existing = User::where('organization_id', $organization->id)
                ->where('email', $email)
                ->exists();
            if ($existing) {
                abort(422, 'Un compte avec cet email existe déjà dans cette organisation.');
            }

            $user = User::create([
                'organization_id' => $organization->id,
                'name' => $data['name'],
                'email' => $email,
                'password' => Hash::make($data['password']),
                'role' => Roles::ADMIN,
                'is_active' => true,
            ]);

            return [$organization, $user];
        });

        [$organization, $user] = $result;
        $tokens = $this->tokens->issue($user, $request);

        return $this->authResponse($user, $organization, $tokens, 201);
    }

    /**
     * Connexion email + mot de passe.
     * Si le même email existe dans plusieurs organisations, `organization_slug`
     * est requis pour lever l'ambiguïté.
     */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'organization_slug' => ['nullable', 'string'],
        ]);

        $email = Str::lower(trim($data['email']));

        $query = User::where('email', $email)->with('organization');
        if (! empty($data['organization_slug'])) {
            $query->whereHas('organization', fn ($q) => $q->where('slug', $data['organization_slug']));
        }
        $candidates = $query->get();

        if ($candidates->count() > 1) {
            return response()->json([
                'message' => 'Cet email existe dans plusieurs organisations : précisez organization_slug.',
                'organizations' => $candidates->map(fn (User $u) => $u->organization?->slug)->values(),
            ], 422);
        }

        $user = $candidates->first();
        if ($user === null || ! $user->is_active || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Identifiants invalides.'], 401);
        }

        $tokens = $this->tokens->issue($user, $request);

        return $this->authResponse($user, $user->organization, $tokens);
    }

    /**
     * Rotation du refresh token (cookie HttpOnly).
     */
    public function refresh(Request $request): JsonResponse
    {
        $refresh = $request->cookies->get('refresh_token');
        if ($refresh === null || $refresh === '') {
            return response()->json(['message' => 'Refresh token absent.'], 401);
        }

        try {
            $rotated = $this->tokens->rotate($refresh, $request);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 401);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 401)
                ->withCookie($this->clearAccessCookie())
                ->withCookie($this->clearRefreshCookie());
        }

        $user = $rotated['user'];

        return $this->authResponse($user, $user->organization, $rotated);
    }

    /**
     * Déconnexion : révoque le refresh token et efface les cookies.
     */
    public function logout(Request $request): JsonResponse
    {
        $refresh = $request->cookies->get('refresh_token');
        if ($refresh !== null && $refresh !== '') {
            $this->tokens->revoke($refresh);
        }

        return response()->json(['message' => 'Déconnecté.'])
            ->withCookie($this->clearAccessCookie())
            ->withCookie($this->clearRefreshCookie());
    }

    /**
     * Utilisateur courant (route protégée par le middleware jwt).
     */
    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('user');

        return response()->json([
            'user' => $this->userPayload($user),
            'organization' => $user->organization ? $this->organizationPayload($user->organization) : null,
            'permissions' => Roles::permissionsFor($user->role),
        ]);
    }

    private function authResponse(User $user, ?Organization $organization, array $tokens, int $status = 200): JsonResponse
    {
        return response()->json([
            'user' => $this->userPayload($user),
            'organization' => $organization ? $this->organizationPayload($organization) : null,
            'permissions' => Roles::permissionsFor($user->role),
        ], $status)
            ->withCookie($this->accessCookie($tokens['access']))
            ->withCookie($this->refreshCookie($tokens['refresh']));
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'role_label' => Roles::label($user->role),
            'organization_id' => $user->organization_id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function organizationPayload(Organization $organization): array
    {
        return [
            'id' => $organization->id,
            'name' => $organization->name,
            'slug' => $organization->slug,
            'type' => $organization->type,
            'city' => $organization->city,
        ];
    }

    private function accessCookie(string $token): Cookie
    {
        return cookie(
            'access_token',
            $token,
            (int) config('jwt.access_ttl_minutes', 15),
            '/',
            null,
            (bool) config('jwt.cookie_secure', false),
            true,
            false,
            (string) config('jwt.cookie_same_site', 'Lax')
        );
    }

    private function refreshCookie(string $token): Cookie
    {
        return cookie(
            'refresh_token',
            $token,
            (int) config('jwt.refresh_ttl_days', 30) * 24 * 60,
            '/api/v1/auth',
            null,
            (bool) config('jwt.cookie_secure', false),
            true,
            false,
            (string) config('jwt.cookie_same_site', 'Lax')
        );
    }

    private function clearAccessCookie(): Cookie
    {
        return cookie('access_token', '', -1, '/', null, (bool) config('jwt.cookie_secure', false), true, false, (string) config('jwt.cookie_same_site', 'Lax'));
    }

    private function clearRefreshCookie(): Cookie
    {
        return cookie('refresh_token', '', -1, '/api/v1/auth', null, (bool) config('jwt.cookie_secure', false), true, false, (string) config('jwt.cookie_same_site', 'Lax'));
    }

    private function uniqueSlug(string $base): string
    {
        $slug = $base;
        $suffix = 2;
        while (Organization::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}

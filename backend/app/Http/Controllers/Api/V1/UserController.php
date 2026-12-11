<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Gestion des membres de l'équipe d'une organisation.
 *
 * - Lecture (index) : permission `users.view`, uniquement les membres
 *   de l'organisation du demandeur (isolation multi-tenant).
 * - Création/modification : permission `users.manage` (admin de la clinique).
 *   L'email est unique par organisation ; la réactivation passe par la
 *   désactivation (<code>is_active</code>) plutôt que la suppression, pour
 *   préserver l'historique (rendez-vous créés, paiements initiés…).
 */
class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if ($forbidden = $this->forbidUnless($request, 'users.view')) {
            return $forbidden;
        }

        $organizationId = $request->attributes->get('organization_id');

        $query = User::query()->orderBy('name');
        if ($organizationId !== null) {
            $query->where('organization_id', $organizationId);
        }

        return response()->json([
            'data' => $query->get()->map(fn (User $u) => $this->payload($u))->all(),
        ]);
    }

    /**
     * Ajoute un membre à l'équipe de l'organisation du demandeur.
     */
    public function store(Request $request): JsonResponse
    {
        if ($forbidden = $this->forbidUnless($request, 'users.manage')) {
            return $forbidden;
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in($this->assignableRoles($request))],
        ]);

        $organizationId = $request->attributes->get('organization_id');
        $email = Str::lower(trim($data['email']));

        $exists = User::where('organization_id', $organizationId)
            ->where('email', $email)
            ->exists();
        if ($exists) {
            return response()->json([
                'message' => 'Un membre avec cet email existe déjà dans votre organisation.',
            ], 422);
        }

        $user = User::create([
            'organization_id' => $organizationId,
            'name' => $data['name'],
            'email' => $email,
            'password' => Hash::make($data['password']),
            'role' => $data['role'],
            'is_active' => true,
        ]);

        return response()->json(['data' => $this->payload($user)], 201);
    }

    /**
     * Modifie un membre : nom, rôle et/ou activation.
     * On ne peut ni se désactiver soi-même, ni modifier un super-admin
     * depuis l'espace d'une clinique.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        if ($forbidden = $this->forbidUnless($request, 'users.manage')) {
            return $forbidden;
        }

        $actor = $request->attributes->get('user');
        $organizationId = $request->attributes->get('organization_id');

        $target = User::where('organization_id', $organizationId)->find($id);
        abort_if($target === null, 404, 'Membre introuvable dans votre organisation.');

        if ($target->isPlatformAdmin() && ! $actor->isPlatformAdmin()) {
            return response()->json(['message' => 'Un super-admin plateforme ne peut pas être modifié ici.'], 403);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'role' => ['sometimes', Rule::in($this->assignableRoles($request))],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['is_active']) && $data['is_active'] === false && (int) $actor->id === (int) $target->id) {
            return response()->json(['message' => 'Vous ne pouvez pas désactiver votre propre compte.'], 422);
        }

        $target->update($data);

        return response()->json(['data' => $this->payload($target->fresh())]);
    }

    /**
     * Praticiens de l'organisation (pour les formulaires de rendez-vous).
     * Visible avec la permission `appointments.view` (plus large que `users.view`).
     */
    public function practitioners(Request $request): JsonResponse
    {
        if (! Roles::can((string) $request->attributes->get('role'), 'appointments.view')) {
            return response()->json(['message' => 'Permissions insuffisantes pour cette action.'], 403);
        }

        $organizationId = $request->attributes->get('organization_id');

        $practitioners = User::where('organization_id', $organizationId)
            ->where('role', Roles::PRACTITIONER)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role,
            ]);

        return response()->json(['data' => $practitioners]);
    }

    /**
     * Rôles attribuables via l'API : un admin de clinique ne peut pas créer
     * un autre admin (réservé aux super-admins de la plateforme).
     *
     * @return list<string>
     */
    private function assignableRoles(Request $request): array
    {
        $roles = [Roles::MANAGER, Roles::SECRETARY, Roles::PRACTITIONER];

        if (($request->attributes->get('role')) === Roles::PLATFORM_ADMIN) {
            $roles[] = Roles::ADMIN;
        }

        return $roles;
    }

    private function forbidUnless(Request $request, string $permission): ?JsonResponse
    {
        if (! Roles::can((string) $request->attributes->get('role'), $permission)) {
            return response()->json(['message' => 'Permissions insuffisantes pour cette action.'], 403);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'role_label' => Roles::label($user->role),
            'organization_id' => $user->organization_id,
            'is_active' => $user->is_active,
        ];
    }
}

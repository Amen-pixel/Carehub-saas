<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoints utilisateurs — démonstration de l'isolation multi-tenant et du RBAC (phase A).
 * La liste n'affiche que les utilisateurs de l'organisation du demandeur,
 * et seulement si son rôle possède la permission `users.view`.
 */
class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $role = (string) $request->attributes->get('role');
        $organizationId = $request->attributes->get('organization_id');

        if (! Roles::can($role, 'users.view')) {
            return response()->json(['message' => 'Permissions insuffisantes pour cette action.'], 403);
        }

        $query = User::query()->orderBy('name');
        if ($organizationId !== null) {
            $query->where('organization_id', $organizationId);
        }

        $users = $query->get()->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'role' => $u->role,
            'role_label' => Roles::label($u->role),
            'organization_id' => $u->organization_id,
            'is_active' => $u->is_active,
        ]);

        return response()->json(['data' => $users]);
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
}

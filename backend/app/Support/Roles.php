<?php

namespace App\Support;

/**
 * Rôles (RBAC) et matrice de permissions.
 *
 * - platform_admin : administrateur de la plateforme (toutes organisations)
 * - admin          : administrateur d'une organisation (tous droits métier)
 * - manager        : direction / responsable d'établissement
 * - secretary      : accueil (patients, rendez-vous)
 * - practitioner   : praticien (ses rendez-vous, phase B)
 */
class Roles
{
    public const PLATFORM_ADMIN = 'platform_admin';
    public const ADMIN = 'admin';
    public const MANAGER = 'manager';
    public const SECRETARY = 'secretary';
    public const PRACTITIONER = 'practitioner';

    /** @var array<string, list<string>> */
    public const PERMISSIONS = [
        self::PLATFORM_ADMIN => ['*'],
        self::ADMIN => [
            'users.view', 'users.manage',
            'patients.view', 'patients.manage',
            'appointments.view', 'appointments.manage',
            'invoices.view', 'invoices.manage',
            'payments.manage',
            'settings.manage',
        ],
        self::MANAGER => [
            'users.view',
            'patients.view', 'patients.manage',
            'appointments.view', 'appointments.manage',
            'invoices.view', 'invoices.manage',
            'payments.manage',
        ],
        self::SECRETARY => [
            'patients.view', 'patients.manage',
            'appointments.view', 'appointments.manage',
            'invoices.view', 'invoices.manage',
            'payments.manage',
        ],
        self::PRACTITIONER => [
            'appointments.view',
            'patients.view',
        ],
    ];

    /** Libellés affichés dans l'interface (français). */
    public const LABELS = [
        self::PLATFORM_ADMIN => 'Super-admin plateforme',
        self::ADMIN => 'Administrateur',
        self::MANAGER => 'Manager',
        self::SECRETARY => 'Secrétaire',
        self::PRACTITIONER => 'Praticien',
    ];

    public static function label(string $role): string
    {
        return self::LABELS[$role] ?? $role;
    }

    public static function can(string $role, string $permission): bool
    {
        $permissions = self::PERMISSIONS[$role] ?? [];

        return in_array('*', $permissions, true) || in_array($permission, $permissions, true);
    }

    /** @return list<string> */
    public static function permissionsFor(string $role): array
    {
        return self::PERMISSIONS[$role] ?? [];
    }
}

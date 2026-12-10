<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Compte de démonstration (une organisation, 4 rôles).
     * Mot de passe commun de démo : Demo1234! — à désactiver hors démonstration
     * locale (CAREHUB_SEED_DEMO=false en production).
     */
    public function run(): void
    {
        $organization = Organization::firstOrCreate(
            ['slug' => 'clinique-demo'],
            [
                'name' => 'Clinique Demo Cotonou',
                'type' => 'clinic',
                'city' => 'Cotonou',
                'email' => 'contact@clinique-demo.example',
            ]
        );

        $users = [
            ['Admin Demo', 'admin@carehub.demo', Roles::ADMIN],
            ['Mariam Manager', 'manager@carehub.demo', Roles::MANAGER],
            ['Sandra Secrétaire', 'secretary@carehub.demo', Roles::SECRETARY],
            ['Dr Paul Praticien', 'practitioner@carehub.demo', Roles::PRACTITIONER],
        ];

        foreach ($users as [$name, $email, $role]) {
            User::updateOrCreate(
                ['organization_id' => $organization->id, 'email' => $email],
                [
                    'name' => $name,
                    'password' => Hash::make('Demo1234!'),
                    'role' => $role,
                    'is_active' => true,
                ]
            );
        }
    }
}

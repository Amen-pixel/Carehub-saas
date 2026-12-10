<?php

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use App\Support\AppointmentStatus;
use App\Support\Roles;
use Carbon\Carbon;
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

        $practitioner = null;
        foreach ($users as [$name, $email, $role]) {
            $user = User::updateOrCreate(
                ['organization_id' => $organization->id, 'email' => $email],
                [
                    'name' => $name,
                    'password' => Hash::make('Demo1234!'),
                    'role' => $role,
                    'is_active' => true,
                ]
            );
            if ($role === Roles::PRACTITIONER) {
                $practitioner = $user;
            }
        }

        // --- Phase B : patients et rendez-vous de démonstration ---
        $patientsData = [
            ['Aïcha', 'Bello', '+229 97 00 00 01', '1998-04-12'],
            ['Jean-Marc', 'Dossou', '+229 97 00 00 02', '1985-11-30'],
            ['Fatou', 'Ndiaye', '+229 97 00 00 03', '2007-01-25'],
            ['Kossi', 'Agossou', '+229 97 00 00 04', '1979-06-08'],
        ];

        $patients = [];
        foreach ($patientsData as [$first, $last, $phone, $birth]) {
            $patients[] = Patient::firstOrCreate(
                ['organization_id' => $organization->id, 'phone' => $phone],
                [
                    'first_name' => $first,
                    'last_name' => $last,
                    'birth_date' => $birth,
                    'gender' => $first === 'Fatou' ? 'F' : 'M',
                    'address' => 'Cotonou',
                ]
            );
        }

        if ($practitioner !== null) {
            $appointmentsData = [
                // [index patient, décalage jours, heure, statut, motif]
                [0, -1, '10:00', AppointmentStatus::COMPLETED, 'Consultation de suivi'],
                [0, 0, '09:00', AppointmentStatus::CONFIRMED, 'Consultation générale'],
                [1, 1, '11:00', AppointmentStatus::SCHEDULED, 'Première consultation'],
                [2, 2, '15:00', AppointmentStatus::SCHEDULED, 'Contrôle'],
            ];

            foreach ($appointmentsData as [$patientIndex, $offset, $time, $status, $reason]) {
                $startsAt = Carbon::today()->addDays($offset)->setTimeFromTimeString($time);
                Appointment::firstOrCreate(
                    [
                        'organization_id' => $organization->id,
                        'patient_id' => $patients[$patientIndex]->id,
                        'practitioner_id' => $practitioner->id,
                        'starts_at' => $startsAt,
                    ],
                    [
                        'ends_at' => $startsAt->copy()->addMinutes(30),
                        'status' => $status,
                        'reason' => $reason,
                    ]
                );
            }
        }
    }
}

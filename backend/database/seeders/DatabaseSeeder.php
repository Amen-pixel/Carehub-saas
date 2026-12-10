<?php

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Payment;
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

        // --- Phase C : factures de démonstration (une payée, deux impayées) ---
        if (! Invoice::where('organization_id', $organization->id)->exists()) {
            $year = Carbon::now()->year;
            $completedAppointment = Appointment::where('organization_id', $organization->id)
                ->where('patient_id', $patients[0]->id)
                ->where('status', AppointmentStatus::COMPLETED)
                ->first();

            $makeInvoice = function (Patient $patient, array $items, string $status, ?Appointment $appointment = null) use ($organization, $year) {
                static $sequence = 0;
                $sequence++;
                $total = array_sum(array_map(fn ($i) => $i[1] * $i[2], $items));

                $invoice = Invoice::create([
                    'organization_id' => $organization->id,
                    'patient_id' => $patient->id,
                    'appointment_id' => $appointment?->id,
                    'number' => sprintf('INV-%d-%04d', $year, $sequence),
                    'issued_at' => Carbon::today()->toDateString(),
                    'due_date' => Carbon::today()->addDays(7)->toDateString(),
                    'total_amount_xof' => $total,
                    'status' => $status,
                ]);
                foreach ($items as [$description, $quantity, $unitPrice]) {
                    $invoice->items()->create([
                        'description' => $description,
                        'quantity' => $quantity,
                        'unit_amount_xof' => $unitPrice,
                    ]);
                }

                return $invoice;
            };

            $paidInvoice = $makeInvoice($patients[0], [
                ['Consultation de suivi', 1, 15000],
                ['Analyses sanguines', 1, 10000],
            ], 'paid', $completedAppointment);

            Payment::create([
                'organization_id' => $organization->id,
                'invoice_id' => $paidInvoice->id,
                'amount_xof' => 25000,
                'provider' => 'mock',
                'provider_transaction_id' => 'mock_seed_paid_invoice',
                'channel' => 'mtn',
                'phone_number' => $patients[0]->phone,
                'status' => Payment::STATUS_SUCCESSFUL,
                'paid_at' => now(),
            ]);

            $makeInvoice($patients[1], [
                ['Première consultation', 1, 20000],
            ], 'issued');

            $makeInvoice($patients[2], [
                ['Consultation de contrôle', 1, 15000],
            ], 'issued');
        }
    }
}

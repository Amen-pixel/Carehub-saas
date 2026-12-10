<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use App\Support\AppointmentStatus;
use App\Support\Roles;
use App\Support\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PatientsAppointmentsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;
    private Organization $orgB;
    private User $adminA;
    private User $secretaryA;
    private User $practitionerA;
    private Patient $patientA;
    private Patient $patientB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->disableCookieEncryption();
        config(['jwt.secret' => 'test-secret-at-least-32-characters-long']);
        config(['jwt.cookie_secure' => false]);

        $this->orgA = Organization::create(['name' => 'Clinique A', 'slug' => 'clinique-a']);
        $this->orgB = Organization::create(['name' => 'Clinique B', 'slug' => 'clinique-b']);

        $this->adminA = $this->makeUser($this->orgA, 'admin-a@test.bj', Roles::ADMIN);
        $this->secretaryA = $this->makeUser($this->orgA, 'secretaire-a@test.bj', Roles::SECRETARY);
        $this->practitionerA = $this->makeUser($this->orgA, 'docteur-a@test.bj', Roles::PRACTITIONER);
        $this->makeUser($this->orgB, 'admin-b@test.bj', Roles::ADMIN);

        $this->patientA = $this->makePatient($this->orgA, 'Awa', 'Diop');
        $this->patientB = $this->makePatient($this->orgB, 'Moussa', 'Ba');
    }

    private function makeUser(Organization $org, string $email, string $role): User
    {
        return User::create([
            'organization_id' => $org->id,
            'name' => ucfirst(strtok($email, '@')).' '.$role,
            'email' => $email,
            'password' => Hash::make('password123'),
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function makePatient(Organization $org, string $first, string $last): Patient
    {
        return Patient::create([
            'organization_id' => $org->id,
            'first_name' => $first,
            'last_name' => $last,
            'phone' => '+229 97 00 00 '.random_int(10, 99),
        ]);
    }

    /** @return array<string, string> */
    private function cookiesFor(User $user): array
    {
        return ['access_token' => app(TokenService::class)->issue($user)['access']];
    }

    private function patientPayload(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Sira',
            'last_name' => 'Kane',
            'phone' => '+229 96 11 22 33',
            'birth_date' => '2001-05-17',
        ], $overrides);
    }

    public function test_secretary_can_create_and_admin_can_list_patients(): void
    {
        $this->withCookies($this->cookiesFor($this->secretaryA))->withCredentials()
            ->postJson('/api/v1/patients', $this->patientPayload())
            ->assertCreated()
            ->assertJsonPath('data.full_name', 'Sira Kane');

        $this->withCookies($this->cookiesFor($this->adminA))->withCredentials()
            ->getJson('/api/v1/patients')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_practitioner_cannot_create_patient_rbac(): void
    {
        $this->withCookies($this->cookiesFor($this->practitionerA))->withCredentials()
            ->postJson('/api/v1/patients', $this->patientPayload())
            ->assertForbidden();
    }

    public function test_cross_tenant_patient_is_not_found(): void
    {
        $this->withCookies($this->cookiesFor($this->adminA))->withCredentials()
            ->getJson('/api/v1/patients/'.$this->patientB->id)
            ->assertNotFound();

        $this->withCookies($this->cookiesFor($this->adminA))->withCredentials()
            ->deleteJson('/api/v1/patients/'.$this->patientB->id)
            ->assertNotFound();
    }

    public function test_appointment_creation_overlap_and_tenant_validation(): void
    {
        $payload = [
            'patient_id' => $this->patientA->id,
            'practitioner_id' => $this->practitionerA->id,
            'starts_at' => '2026-12-20 09:00:00',
            'ends_at' => '2026-12-20 09:30:00',
            'reason' => 'Consultation',
        ];

        $this->withCookies($this->cookiesFor($this->secretaryA))->withCredentials()
            ->postJson('/api/v1/appointments', $payload)
            ->assertCreated()
            ->assertJsonPath('data.status', AppointmentStatus::SCHEDULED);

        // Même praticien, même créneau qui se chevauche → 422.
        $this->withCookies($this->cookiesFor($this->secretaryA))->withCredentials()
            ->postJson('/api/v1/appointments', array_merge($payload, [
                'starts_at' => '2026-12-20 09:15:00',
                'ends_at' => '2026-12-20 09:45:00',
            ]))
            ->assertUnprocessable();

        // Patient d'une autre organisation → 422.
        $this->withCookies($this->cookiesFor($this->secretaryA))->withCredentials()
            ->postJson('/api/v1/appointments', array_merge($payload, [
                'patient_id' => $this->patientB->id,
                'starts_at' => '2026-12-21 09:00:00',
                'ends_at' => '2026-12-21 09:30:00',
            ]))
            ->assertUnprocessable();
    }

    public function test_status_transitions_and_cancellation(): void
    {
        $appointment = Appointment::create([
            'organization_id' => $this->orgA->id,
            'patient_id' => $this->patientA->id,
            'practitioner_id' => $this->practitionerA->id,
            'created_by' => $this->secretaryA->id,
            'starts_at' => '2026-12-22 10:00:00',
            'ends_at' => '2026-12-22 10:30:00',
            'status' => AppointmentStatus::SCHEDULED,
            'reason' => 'Suivi',
        ]);

        // scheduled → confirmed → completed : OK
        $this->withCookies($this->cookiesFor($this->secretaryA))->withCredentials()
            ->patchJson('/api/v1/appointments/'.$appointment->id, ['status' => AppointmentStatus::CONFIRMED])
            ->assertOk()
            ->assertJsonPath('data.status', AppointmentStatus::CONFIRMED);

        $this->withCookies($this->cookiesFor($this->secretaryA))->withCredentials()
            ->patchJson('/api/v1/appointments/'.$appointment->id, ['status' => AppointmentStatus::COMPLETED])
            ->assertOk();

        // completed est terminal : retour en arrière interdit.
        $this->withCookies($this->cookiesFor($this->secretaryA))->withCredentials()
            ->patchJson('/api/v1/appointments/'.$appointment->id, ['status' => AppointmentStatus::CONFIRMED])
            ->assertUnprocessable();

        // Supprimer un rendez-vous l'annule (historique conservé).
        $other = Appointment::create([
            'organization_id' => $this->orgA->id,
            'patient_id' => $this->patientA->id,
            'practitioner_id' => $this->practitionerA->id,
            'created_by' => $this->secretaryA->id,
            'starts_at' => '2026-12-23 10:00:00',
            'ends_at' => '2026-12-23 10:30:00',
            'status' => AppointmentStatus::SCHEDULED,
        ]);

        $this->withCookies($this->cookiesFor($this->secretaryA))->withCredentials()
            ->deleteJson('/api/v1/appointments/'.$other->id)
            ->assertOk()
            ->assertJsonPath('data.status', AppointmentStatus::CANCELLED);

        $this->assertDatabaseHas('appointments', ['id' => $other->id, 'status' => AppointmentStatus::CANCELLED]);
    }

    public function test_dashboard_stats_are_tenant_scoped(): void
    {
        $this->withCookies($this->cookiesFor($this->adminA))->withCredentials()
            ->getJson('/api/v1/dashboard/stats')
            ->assertOk()
            ->assertJsonPath('data.patients_total', 1)
            ->assertJsonPath('data.practitioners_total', 1);
    }
}

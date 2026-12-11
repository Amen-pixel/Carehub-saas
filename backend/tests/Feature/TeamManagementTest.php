<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Support\Roles;
use App\Support\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TeamManagementTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;
    private Organization $orgB;
    private User $adminA;
    private User $secretaryA;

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

    /** @return array<string, string> */
    private function cookiesFor(User $user): array
    {
        return ['access_token' => app(TokenService::class)->issue($user)['access']];
    }

    public function test_admin_can_add_member_to_own_organization(): void
    {
        $this->withCookies($this->cookiesFor($this->adminA))->withCredentials()
            ->postJson('/api/v1/users', [
                'name' => 'Nouveau Secrétaire',
                'email' => 'nouveau@test.bj',
                'password' => 'password123',
                'role' => Roles::SECRETARY,
            ])
            ->assertCreated()
            ->assertJsonPath('data.email', 'nouveau@test.bj')
            ->assertJsonPath('data.role', Roles::SECRETARY)
            ->assertJsonPath('data.organization_id', $this->orgA->id);

        // Le nouveau membre peut immédiatement se connecter.
        $this->postJson('/api/v1/auth/login', [
            'email' => 'nouveau@test.bj',
            'password' => 'password123',
        ])->assertOk();
    }

    public function test_duplicate_email_in_same_organization_is_rejected_but_allowed_elsewhere(): void
    {
        $payload = [
            'name' => 'Doublon',
            'email' => 'secretaire-a@test.bj',
            'password' => 'password123',
            'role' => Roles::PRACTITIONER,
        ];

        $this->withCookies($this->cookiesFor($this->adminA))->withCredentials()
            ->postJson('/api/v1/users', $payload)
            ->assertUnprocessable();

        // Le même email dans une AUTRE organisation est accepté.
        $adminB = $this->makeUser($this->orgB, 'admin-b@test.bj', Roles::ADMIN);
        $this->withCookies($this->cookiesFor($adminB))->withCredentials()
            ->postJson('/api/v1/users', $payload)
            ->assertCreated();
    }

    public function test_secretary_cannot_add_member_and_admin_role_is_reserved(): void
    {
        $this->withCookies($this->cookiesFor($this->secretaryA))->withCredentials()
            ->postJson('/api/v1/users', [
                'name' => 'Intrus',
                'email' => 'intrus@test.bj',
                'password' => 'password123',
                'role' => Roles::SECRETARY,
            ])
            ->assertForbidden();

        // Un admin de clinique ne peut pas créer un autre admin.
        $this->withCookies($this->cookiesFor($this->adminA))->withCredentials()
            ->postJson('/api/v1/users', [
                'name' => 'Futur Admin',
                'email' => 'futur-admin@test.bj',
                'password' => 'password123',
                'role' => Roles::ADMIN,
            ])
            ->assertUnprocessable();
    }

    public function test_admin_can_deactivate_member_but_not_himself(): void
    {
        $member = $this->makeUser($this->orgA, 'membre@test.bj', Roles::PRACTITIONER);

        $this->withCookies($this->cookiesFor($this->adminA))->withCredentials()
            ->patchJson("/api/v1/users/{$member->id}", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        // Un compte désactivé ne peut plus se connecter.
        $this->postJson('/api/v1/auth/login', [
            'email' => 'membre@test.bj',
            'password' => 'password123',
        ])->assertUnauthorized();

        // Auto-désactivation refusée.
        $this->withCookies($this->cookiesFor($this->adminA))->withCredentials()
            ->patchJson("/api/v1/users/{$this->adminA->id}", ['is_active' => false])
            ->assertUnprocessable();
    }

    public function test_cross_tenant_member_update_is_not_found(): void
    {
        $memberB = $this->makeUser($this->orgB, 'membre-b@test.bj', Roles::SECRETARY);

        $this->withCookies($this->cookiesFor($this->adminA))->withCredentials()
            ->patchJson("/api/v1/users/{$memberB->id}", ['is_active' => false])
            ->assertNotFound();
    }
}

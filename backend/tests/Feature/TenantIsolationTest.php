<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Support\Roles;
use App\Support\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->disableCookieEncryption();
        config(['jwt.secret' => 'test-secret-at-least-32-characters-long']);
        config(['jwt.cookie_secure' => false]);
    }

    private function makeUser(Organization $organization, string $email, string $role): User
    {
        return User::create([
            'organization_id' => $organization->id,
            'name' => ucfirst(strtok($email, '@')).' ('.$role.')',
            'email' => $email,
            'password' => Hash::make('password123'),
            'role' => $role,
            'is_active' => true,
        ]);
    }

    /** @return array<string, string> */
    private function authCookiesFor(User $user): array
    {
        $tokens = app(TokenService::class)->issue($user);

        return ['access_token' => $tokens['access']];
    }

    public function test_admin_only_sees_users_of_own_organization(): void
    {
        $orgA = Organization::create(['name' => 'Clinique A', 'slug' => 'clinique-a']);
        $orgB = Organization::create(['name' => 'Clinique B', 'slug' => 'clinique-b']);

        $adminA = $this->makeUser($orgA, 'admin-a@test.bj', Roles::ADMIN);
        $this->makeUser($orgA, 'secretaire-a@test.bj', Roles::SECRETARY);
        $this->makeUser($orgB, 'admin-b@test.bj', Roles::ADMIN);
        $this->makeUser($orgB, 'secretaire-b@test.bj', Roles::SECRETARY);

        $response = $this->withCookies($this->authCookiesFor($adminA))->withCredentials()
            ->getJson('/api/v1/users')
            ->assertOk();

        $emails = collect($response->json('data'))->pluck('email')->all();
        sort($emails);
        $this->assertSame(['admin-a@test.bj', 'secretaire-a@test.bj'], $emails);
    }

    public function test_secretary_cannot_list_users_rbac(): void
    {
        $org = Organization::create(['name' => 'Clinique A', 'slug' => 'clinique-a']);
        $secretary = $this->makeUser($org, 'secretaire@test.bj', Roles::SECRETARY);

        $this->withCookies($this->authCookiesFor($secretary))->withCredentials()
            ->getJson('/api/v1/users')
            ->assertForbidden();
    }

    public function test_same_email_in_two_organizations_requires_slug_at_login(): void
    {
        $orgA = Organization::create(['name' => 'Clinique A', 'slug' => 'clinique-a']);
        $orgB = Organization::create(['name' => 'Clinique B', 'slug' => 'clinique-b']);
        $this->makeUser($orgA, 'commun@test.bj', Roles::ADMIN);
        $this->makeUser($orgB, 'commun@test.bj', Roles::ADMIN);

        // Ambigu sans slug.
        $this->postJson('/api/v1/auth/login', [
            'email' => 'commun@test.bj',
            'password' => 'password123',
        ])->assertUnprocessable();

        // Avec slug : connexion dans la bonne organisation.
        $this->postJson('/api/v1/auth/login', [
            'email' => 'commun@test.bj',
            'password' => 'password123',
            'organization_slug' => 'clinique-b',
        ])->assertOk()->assertJsonPath('organization.slug', 'clinique-b');
    }
}

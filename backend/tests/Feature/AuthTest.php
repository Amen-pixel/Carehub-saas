<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\RefreshToken;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // L'API ne passe pas par EncryptCookies : cookies envoyés en clair (avec withCredentials).
        $this->disableCookieEncryption();
        config(['jwt.secret' => 'test-secret-at-least-32-characters-long']);
        config(['jwt.cookie_secure' => false]);
    }

    private function registerPayload(array $overrides = []): array
    {
        return array_merge([
            'organization_name' => 'Clinique Test',
            'name' => 'Alice Admin',
            'email' => 'alice@clinique.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ], $overrides);
    }

    /** @return array<string, string> */
    private function cookiesOf(TestResponse $response): array
    {
        $cookies = [];
        foreach ($response->headers->getCookies() as $cookie) {
            $cookies[$cookie->getName()] = $cookie->getValue();
        }

        return $cookies;
    }

    public function test_register_creates_organization_admin_and_auth_cookies(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->registerPayload());

        $response->assertCreated()
            ->assertJsonPath('user.role', Roles::ADMIN)
            ->assertJsonPath('organization.slug', 'clinique-test')
            ->assertCookie('access_token')
            ->assertCookie('refresh_token');

        $this->assertDatabaseHas('organizations', ['slug' => 'clinique-test']);
        $this->assertDatabaseHas('users', [
            'email' => 'alice@clinique.test',
            'role' => Roles::ADMIN,
        ]);
        // Le mot de passe n'est jamais stocké en clair.
        $this->assertNotSame('password123', User::first()->password);
        // Seul le SHA-256 du refresh token est stocké en base.
        $this->assertSame(64, strlen(RefreshToken::first()->token_hash));
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_me_returns_current_user_with_access_cookie(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->registerPayload());
        $cookies = $this->cookiesOf($response);

        $this->withCookies($cookies)->withCredentials()
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'alice@clinique.test')
            ->assertJsonPath('organization.slug', 'clinique-test');
    }

    public function test_login_wrong_password_is_rejected(): void
    {
        $organization = Organization::create(['name' => 'C', 'slug' => 'c1']);
        User::create([
            'organization_id' => $organization->id,
            'name' => 'Bob',
            'email' => 'bob@test.bj',
            'password' => Hash::make('correct-horse'),
            'role' => Roles::SECRETARY,
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'bob@test.bj',
            'password' => 'wrong-password',
        ])->assertUnauthorized();
    }

    public function test_refresh_rotates_and_reuse_revokes_all_sessions(): void
    {
        $register = $this->postJson('/api/v1/auth/register', $this->registerPayload())->assertCreated();
        $firstRefresh = $this->cookiesOf($register)['refresh_token'];
        $userId = User::first()->id;

        // Premier refresh : rotation (ancien révoqué, nouveau émis).
        $refreshed = $this->withCookies(['refresh_token' => $firstRefresh])->withCredentials()
            ->postJson('/api/v1/auth/refresh')
            ->assertOk()
            ->assertCookie('access_token')
            ->assertCookie('refresh_token');
        $secondRefresh = $this->cookiesOf($refreshed)['refresh_token'];

        $this->assertNotSame($firstRefresh, $secondRefresh);
        $old = RefreshToken::where('token_hash', hash('sha256', $firstRefresh))->first();
        $this->assertNotNull($old->revoked_at);
        $this->assertNotNull($old->replaced_by_token_id);

        // Réutilisation de l'ancien token = vol suspecté : tout est révoqué.
        $this->withCookies(['refresh_token' => $firstRefresh])->withCredentials()
            ->postJson('/api/v1/auth/refresh')
            ->assertUnauthorized();

        $this->assertSame(
            0,
            RefreshToken::where('user_id', $userId)->whereNull('revoked_at')->count()
        );
    }

    public function test_logout_revokes_refresh_token(): void
    {
        $register = $this->postJson('/api/v1/auth/register', $this->registerPayload())->assertCreated();
        $cookies = $this->cookiesOf($register);

        $this->withCookies($cookies)->withCredentials()
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $token = RefreshToken::first();
        $this->assertNotNull($token->revoked_at);
    }
}

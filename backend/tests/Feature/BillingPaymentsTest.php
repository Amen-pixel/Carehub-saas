<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BillingPaymentsTest extends TestCase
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
        return ['access_token' => app(\App\Support\TokenService::class)->issue($user)['access']];
    }

    private function makeInvoice(int $total = 30000): Invoice
    {
        $invoice = Invoice::create([
            'organization_id' => $this->orgA->id,
            'patient_id' => $this->patientA->id,
            'created_by' => $this->secretaryA->id,
            'number' => 'INV-2026-0001',
            'issued_at' => now()->toDateString(),
            'total_amount_xof' => $total,
            'status' => 'issued',
        ]);
        $invoice->items()->create([
            'description' => 'Consultation',
            'quantity' => 1,
            'unit_amount_xof' => $total,
        ]);

        return $invoice;
    }

    public function test_invoice_creation_computes_total_and_validates_tenant(): void
    {
        $payload = [
            'patient_id' => $this->patientA->id,
            'items' => [
                ['description' => 'Consultation', 'quantity' => 1, 'unit_amount_xof' => 15000],
                ['description' => 'Analyses', 'quantity' => 2, 'unit_amount_xof' => 5000],
            ],
        ];

        $this->withCookies($this->cookiesFor($this->secretaryA))->withCredentials()
            ->postJson('/api/v1/invoices', $payload)
            ->assertCreated()
            ->assertJsonPath('data.total_amount_xof', 25000)
            ->assertJsonPath('data.status', 'issued');

        // Patient d'une autre organisation → 422.
        $this->withCookies($this->cookiesFor($this->secretaryA))->withCredentials()
            ->postJson('/api/v1/invoices', array_merge($payload, ['patient_id' => $this->patientB->id]))
            ->assertUnprocessable();

        // Le praticien ne peut pas créer de facture (RBAC).
        $this->withCookies($this->cookiesFor($this->practitionerA))->withCredentials()
            ->postJson('/api/v1/invoices', $payload)
            ->assertForbidden();
    }

    public function test_mock_partial_then_full_payment(): void
    {
        $invoice = $this->makeInvoice(30000);

        $this->withCookies($this->cookiesFor($this->secretaryA))->withCredentials()
            ->postJson("/api/v1/invoices/{$invoice->id}/payments", [
                'amount_xof' => 10000,
                'provider' => 'mock',
                'channel' => 'mtn',
                'simulate_outcome' => 'success',
            ])
            ->assertCreated()
            ->assertJsonPath('invoice_status', 'partially_paid')
            ->assertJsonPath('remaining_xof', 20000);

        // Surpaiement refusé.
        $this->withCookies($this->cookiesFor($this->secretaryA))->withCredentials()
            ->postJson("/api/v1/invoices/{$invoice->id}/payments", [
                'amount_xof' => 20001,
                'provider' => 'mock',
            ])
            ->assertUnprocessable();

        $this->withCookies($this->cookiesFor($this->secretaryA))->withCredentials()
            ->postJson("/api/v1/invoices/{$invoice->id}/payments", [
                'amount_xof' => 20000,
                'provider' => 'mock',
                'simulate_outcome' => 'success',
            ])
            ->assertCreated()
            ->assertJsonPath('invoice_status', 'paid')
            ->assertJsonPath('remaining_xof', 0);

        // Facture déjà payée.
        $this->withCookies($this->cookiesFor($this->secretaryA))->withCredentials()
            ->postJson("/api/v1/invoices/{$invoice->id}/payments", [
                'amount_xof' => 1000,
                'provider' => 'mock',
            ])
            ->assertUnprocessable();
    }

    public function test_fedapay_initiation_creates_pending_payment(): void
    {
        config(['payments.fedapay.secret_key' => 'sk_sandbox_test']);
        Http::fake([
            'sandbox-api.fedapay.com/v1/transactions/*/token' => Http::response([
                'token' => 'tok_999',
                'url' => 'https://checkout.fedapay.com/pay/999',
            ], 200),
            'sandbox-api.fedapay.com/*' => Http::response([
                // Forme imbriquée volontaire : le parseur doit retrouver l'id partout.
                'data' => ['attributes' => ['id' => 999, 'status' => 'pending']],
            ], 201),
        ]);

        $invoice = $this->makeInvoice(15000);

        $this->withCookies($this->cookiesFor($this->adminA))->withCredentials()
            ->postJson("/api/v1/invoices/{$invoice->id}/payments", [
                'amount_xof' => 15000,
                'provider' => 'fedapay',
                'phone_number' => '66 00 00 01',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.provider_transaction_id', '999')
            ->assertJsonPath('data.provider_payment_url', 'https://checkout.fedapay.com/pay/999');

        // Le numéro est envoyé à FedaPay sous forme d'objet {number, country} normalisé.
        Http::assertSent(function ($request) {
            return $request->url() === 'https://sandbox-api.fedapay.com/v1/transactions'
                && ($request['customer']['phone_number'] ?? null) === [
                    'number' => '+22966000001',
                    'country' => 'bj',
                ]
                && str_contains((string) ($request['callback_url'] ?? ''), 'invoice=');
        });

        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id,
            'provider' => 'fedapay',
            'status' => 'pending',
        ]);
    }

    public function test_fedapay_webhook_signature_and_idempotency(): void
    {
        config(['payments.fedapay.webhook_secret' => 'whsec_test']);
        $invoice = $this->makeInvoice(15000);
        $payment = Payment::create([
            'organization_id' => $this->orgA->id,
            'invoice_id' => $invoice->id,
            'amount_xof' => 15000,
            'provider' => 'fedapay',
            'provider_transaction_id' => '999',
            'status' => 'pending',
        ]);

        $payload = [
            'event' => 'transaction.approved',
            'data' => ['id' => 999, 'amount' => 15000, 'status' => 'approved'],
        ];
        $raw = json_encode($payload);
        $signature = hash_hmac('sha256', $raw, 'whsec_test');

        // Mauvaise signature → 401, rien ne change.
        $this->call('POST', '/api/v1/webhooks/fedapay', [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_FEDAPAY_SIGNATURE' => 'wrong'], $raw)
            ->assertUnauthorized();
        $this->assertSame('pending', $payment->fresh()->status);

        // Bonne signature → paiement validé, facture payée.
        $this->call('POST', '/api/v1/webhooks/fedapay', [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_FEDAPAY_SIGNATURE' => $signature], $raw)
            ->assertOk()
            ->assertJsonPath('payment_status', 'successful');
        $this->assertSame('paid', $invoice->fresh()->status);

        // Rejeu du même événement → idempotent, aucun double crédit.
        $this->call('POST', '/api/v1/webhooks/fedapay', [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_FEDAPAY_SIGNATURE' => $signature], $raw)
            ->assertOk()
            ->assertJsonPath('duplicate', true);

        $this->assertSame(
            15000,
            (int) Payment::where('invoice_id', $invoice->id)->where('status', 'successful')->sum('amount_xof')
        );
    }

    public function test_kkiapay_server_verification_confirms_payment(): void
    {
        config(['payments.kkiapay.secret_key' => 'kkia_secret_test']);
        Http::fake([
            'sandbox.kkiapay.me/*' => Http::response(['status' => 'SUCCESS'], 200),
        ]);

        $invoice = $this->makeInvoice(20000);
        $payment = Payment::create([
            'organization_id' => $this->orgA->id,
            'invoice_id' => $invoice->id,
            'amount_xof' => 20000,
            'provider' => 'kkiapay',
            'provider_transaction_id' => 'kkia_reference_locale',
            'status' => 'pending',
        ]);

        $this->withCookies($this->cookiesFor($this->adminA))->withCredentials()
            ->postJson("/api/v1/payments/{$payment->id}/confirm-kkiapay", [
                'transaction_id' => 'kkia_real_tx_123',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'successful');

        $this->assertSame('paid', $invoice->fresh()->status);
    }

    public function test_invoice_pdf_is_tenant_scoped_and_generated(): void
    {
        $invoice = $this->makeInvoice(15000);

        $response = $this->withCookies($this->cookiesFor($this->adminA))->withCredentials()
            ->get("/api/v1/invoices/{$invoice->id}/pdf");

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());

        $adminB = $this->makeUser($this->orgB, 'admin-b2@test.bj', Roles::ADMIN);
        $this->withCookies($this->cookiesFor($adminB))->withCredentials()
            ->get("/api/v1/invoices/{$invoice->id}/pdf")
            ->assertNotFound();
    }

    public function test_paid_invoice_cannot_be_cancelled(): void
    {
        $invoice = $this->makeInvoice(10000);
        Payment::create([
            'organization_id' => $this->orgA->id,
            'invoice_id' => $invoice->id,
            'amount_xof' => 10000,
            'provider' => 'mock',
            'provider_transaction_id' => 'mock_test_cancel',
            'status' => 'successful',
            'paid_at' => now(),
        ]);
        $invoice->recomputeStatus();
        $invoice->save();

        $this->withCookies($this->cookiesFor($this->adminA))->withCredentials()
            ->deleteJson("/api/v1/invoices/{$invoice->id}")
            ->assertUnprocessable();
    }
}

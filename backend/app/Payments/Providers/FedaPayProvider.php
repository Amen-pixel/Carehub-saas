<?php

namespace App\Payments\Providers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Payments\PaymentProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Adaptateur FedaPay (API v1).
 *
 * - Création de transaction : POST {base}/v1/transactions (Bearer secret key),
 *   la réponse contient la référence et l'URL de la page de paiement hébergée.
 * - Webhook : en-tête `X-FedaPay-Signature` = HMAC-SHA256 du corps brut avec
 *   le secret webhook. Toute autre signature est rejetée.
 *
 * À valider avec des clés sandbox FedaPay avant tout passage en production.
 */
class FedaPayProvider implements PaymentProvider
{
    public function name(): string
    {
        return 'fedapay';
    }

    public function initiate(Payment $payment, Invoice $invoice, array $context = []): array
    {
        $secret = (string) config('payments.fedapay.secret_key');
        if ($secret === '') {
            throw new RuntimeException('FEDAPAY_SECRET_KEY non configuré.');
        }

        $baseUrl = rtrim((string) config('payments.fedapay.base_url'), '/');
        $patient = $invoice->patient;

        $response = Http::withToken($secret)
            ->withHeaders(['X-FedaPay-Schema' => (string) config('payments.fedapay.environment', 'sandbox')])
            ->acceptJson()
            ->post("{$baseUrl}/v1/transactions", [
                'amount' => (int) $payment->amount_xof,
                'currency' => ['iso' => 'XOF'],
                'description' => "CareHub — Facture {$invoice->number}",
                'callback_url' => config('payments.frontend_return_url'),
                'customer' => [
                    'email' => $patient?->email ?: 'patient@carehub.demo',
                    'firstname' => $patient?->first_name ?? 'Patient',
                    'lastname' => $patient?->last_name ?? 'CareHub',
                    'phone_number' => $payment->phone_number ?: $patient?->phone,
                ],
                'metadata' => [
                    'invoice_id' => $invoice->id,
                    'payment_id' => $payment->id,
                    'organization_id' => $invoice->organization_id,
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('FedaPay a refusé la transaction : '.$response->body());
        }

        $data = $response->json('data') ?? $response->json() ?? [];
        $transactionId = $data['id'] ?? $data['transaction']['id'] ?? null;
        if ($transactionId === null) {
            throw new RuntimeException('Réponse FedaPay inattendue (référence absente).');
        }

        return [
            'provider_transaction_id' => (string) $transactionId,
            'payment_url' => $data['url'] ?? $data['payment_url'] ?? $data['transaction']['url'] ?? null,
            'status' => Payment::STATUS_PENDING,
            'raw' => is_array($data) ? $data : [],
        ];
    }

    public function verifySignature(Request $request): bool
    {
        $secret = (string) config('payments.fedapay.webhook_secret');
        if ($secret === '') {
            return false;
        }

        $signature = (string) $request->header('X-FedaPay-Signature', '');
        if ($signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($expected, $signature);
    }

    public function parseWebhook(array $payload): array
    {
        $data = $payload['data'] ?? $payload;
        $transactionId = $data['id'] ?? $data['transaction_id'] ?? null;
        $rawStatus = strtolower((string) ($payload['event'] ?? $payload['type'] ?? $data['status'] ?? ''));

        $status = match (true) {
            str_contains($rawStatus, 'approved'), str_contains($rawStatus, 'success'),
            str_contains($rawStatus, 'paid') => Payment::STATUS_SUCCESSFUL,
            str_contains($rawStatus, 'declined'), str_contains($rawStatus, 'failed') => Payment::STATUS_FAILED,
            str_contains($rawStatus, 'cancel') => Payment::STATUS_CANCELLED,
            default => Payment::STATUS_PENDING,
        };

        return [
            'event_key' => (string) ($payload['event_id'] ?? (($transactionId ?? 'fedapay').'|'.$status)),
            'provider_transaction_id' => $transactionId !== null ? (string) $transactionId : null,
            'status' => $status,
            'amount_xof' => isset($data['amount']) ? (int) $data['amount'] : null,
        ];
    }
}

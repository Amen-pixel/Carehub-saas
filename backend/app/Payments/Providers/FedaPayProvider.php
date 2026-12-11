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
        $environment = (string) config('payments.fedapay.environment', 'sandbox');

        $callbackUrl = config('payments.frontend_return_url')
            .'?invoice='.$invoice->id.'&payment='.$payment->id;

        // Étape 1 : création de la transaction.
        // NB : phone_number est un OBJET {number, country} dans l'API FedaPay —
        // lui envoyer une chaîne provoque un 500 côté sandbox (vérifié en démo).
        $response = Http::withToken($secret)
            ->withHeaders(['X-FedaPay-Schema' => $environment])
            ->acceptJson()
            ->post("{$baseUrl}/v1/transactions", [
                'amount' => (int) $payment->amount_xof,
                'currency' => ['iso' => 'XOF'],
                'description' => "CareHub — Facture {$invoice->number}",
                'callback_url' => $callbackUrl,
                'customer' => [
                    'email' => $patient?->email ?: 'patient@carehub.demo',
                    'firstname' => $patient?->first_name ?? 'Patient',
                    'lastname' => $patient?->last_name ?? 'CareHub',
                    'phone_number' => [
                        'number' => $this->normalizePhone($payment->phone_number ?: $patient?->phone),
                        'country' => 'bj',
                    ],
                ],
                'merchant_reference' => "carehub-invoice-{$invoice->id}-payment-{$payment->id}",
                'custom_metadata' => [
                    'invoice_id' => (string) $invoice->id,
                    'payment_id' => (string) $payment->id,
                    'organization_id' => (string) $invoice->organization_id,
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('FedaPay a refusé la transaction : '.$response->body());
        }

        $data = $response->json() ?? [];
        $transactionId = is_array($data) ? $this->extractTransactionId($data) : null;
        if ($transactionId === null) {
            throw new RuntimeException(
                'Réponse FedaPay inattendue (référence absente) : '
                .mb_substr((string) $response->body(), 0, 300)
            );
        }

        // Étape 2 : génération du token + URL de la page de paiement hébergée.
        $tokenResponse = Http::withToken($secret)
            ->withHeaders(['X-FedaPay-Schema' => $environment])
            ->acceptJson()
            ->post("{$baseUrl}/v1/transactions/{$transactionId}/token");

        if (! $tokenResponse->successful()) {
            throw new RuntimeException('FedaPay a refusé la génération du lien de paiement : '.$tokenResponse->body());
        }

        $tokenData = $tokenResponse->json() ?? [];
        $paymentUrl = is_array($tokenData) ? $this->extractPaymentUrl($tokenData) : null;

        return [
            'provider_transaction_id' => (string) $transactionId,
            'payment_url' => $paymentUrl !== null ? (string) $paymentUrl : null,
            'status' => Payment::STATUS_PENDING,
            'raw' => [
                'transaction' => is_array($data) ? $data : [],
                'token' => is_array($tokenData) ? $tokenData : [],
            ],
        ];
    }

    /**
     * Cherche l'identifiant de transaction dans les différentes formes de
     * réponse possibles (plate, enveloppe « data », imbriquée, liste…),
     * en ignorant les sous-arbres « customer » (leur id n'est pas celui de la transaction).
     */
    private function extractTransactionId(array $payload): ?string
    {
        $direct = $payload['id'] ?? $payload['transaction_id'] ?? null;
        if (is_int($direct) || (is_string($direct) && is_numeric($direct))) {
            return (string) $direct;
        }

        foreach ($payload as $key => $value) {
            if ($key === 'customer' || ! is_array($value)) {
                continue;
            }
            $found = $this->extractTransactionId($value);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /** Cherche la première valeur « url » non vide dans une réponse (token, data…). */
    private function extractPaymentUrl(array $payload): ?string
    {
        if (isset($payload['url']) && is_string($payload['url']) && $payload['url'] !== '') {
            return $payload['url'];
        }
        foreach ($payload as $value) {
            if (is_array($value)) {
                $found = $this->extractPaymentUrl($value);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * Normalise un numéro béninois vers le format international attendu par FedaPay :
     * « +229 01 95 31 71 89 » (saisie locale) → « +2290195317189 » ;
     * « 66000001 » (numéro de test sandbox) → « +22966000001 » ;
     * « 01 95 31 71 89 » (national avec préfixe) → « +229195317189 » (tronc « 0 » retiré).
     */
    private function normalizePhone(?string $raw): string
    {
        $raw = trim((string) $raw);
        $hasPlus = str_starts_with($raw, '+');
        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if ($digits === '') {
            return '+22900000000';
        }
        if ($hasPlus) {
            return '+'.$digits;
        }
        if (str_starts_with($digits, '229') && strlen($digits) > 8) {
            return '+'.$digits;
        }
        if (str_starts_with($digits, '0')) {
            return '+229'.substr($digits, 1);
        }

        return '+229'.$digits;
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

<?php

namespace App\Payments\Providers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Payments\PaymentProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Adaptateur KKiaPay.
 *
 * KKiaPay fonctionne principalement via son widget (clé publique) côté client,
 * puis une **vérification serveur** de la transaction avant de valider le
 * paiement. Cet adaptateur implémente cette vérification et le traitement
 * des webhooks. À valider avec des clés sandbox KKiaPay.
 */
class KKiaPayProvider implements PaymentProvider
{
    public function name(): string
    {
        return 'kkiapay';
    }

    public function initiate(Payment $payment, Invoice $invoice, array $context = []): array
    {
        $publicKey = (string) config('payments.kkiapay.public_key');
        if ($publicKey === '') {
            throw new RuntimeException('KKIAPAY_PUBLIC_KEY non configuré.');
        }

        $reference = 'kkia_'.$payment->id.'_'.uniqid();

        return [
            'provider_transaction_id' => $reference,
            'payment_url' => null,
            'status' => Payment::STATUS_PENDING,
            'raw' => [
                'widget' => [
                    'public_key' => $publicKey,
                    'amount' => (int) $payment->amount_xof,
                    'sandbox' => (bool) config('payments.kkiapay.sandbox', true),
                    'reference' => $reference,
                ],
            ],
        ];
    }

    /**
     * Vérification serveur d'une transaction KKiaPay (après callback widget).
     *
     * @return array{status: string, raw: array}
     */
    public function verifyTransaction(string $transactionId): array
    {
        $secret = (string) config('payments.kkiapay.secret_key');
        if ($secret === '') {
            throw new RuntimeException('KKIAPAY_SECRET_KEY non configuré.');
        }

        $baseUrl = rtrim((string) config('payments.kkiapay.base_url'), '/');

        $response = Http::withToken($secret)
            ->withHeaders(['X-API-KEY' => $secret])
            ->acceptJson()
            ->post("{$baseUrl}/api/v1/transactions/verify", [
                'transactionId' => $transactionId,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('KKiaPay a refusé la vérification : '.$response->body());
        }

        $body = $response->json() ?? [];
        $rawStatus = strtoupper((string) ($body['status'] ?? $body['data']['status'] ?? ''));

        return [
            'status' => match ($rawStatus) {
                'SUCCESS', 'SUCCEEDED', 'PAID' => Payment::STATUS_SUCCESSFUL,
                'FAILED', 'DECLINED' => Payment::STATUS_FAILED,
                'CANCELLED', 'CANCELED' => Payment::STATUS_CANCELLED,
                default => Payment::STATUS_PENDING,
            },
            'raw' => is_array($body) ? $body : [],
        ];
    }

    public function verifySignature(Request $request): bool
    {
        // 1) Signature HMAC si un secret webhook dédié est configuré.
        $webhookSecret = (string) config('payments.kkiapay.webhook_secret');
        $signature = (string) $request->header('X-KKiaPay-Signature', '');
        if ($webhookSecret !== '' && $signature !== '') {
            return hash_equals(hash_hmac('sha256', $request->getContent(), $webhookSecret), $signature);
        }

        // 2) Sinon, clé API transmise dans l'en-tête (comparaison à temps constant).
        $secret = (string) config('payments.kkiapay.secret_key');
        $provided = (string) ($request->header('X-API-KEY') ?: $request->header('Authorization', ''));

        return $secret !== '' && $provided !== '' && hash_equals($secret, ltrim($provided, 'Bearer '));
    }

    public function parseWebhook(array $payload): array
    {
        $transactionId = $payload['transactionId'] ?? $payload['transaction_id'] ?? $payload['id'] ?? null;
        $rawStatus = strtoupper((string) ($payload['status'] ?? ''));

        $status = match ($rawStatus) {
            'SUCCESS', 'SUCCEEDED', 'PAID' => Payment::STATUS_SUCCESSFUL,
            'FAILED', 'DECLINED' => Payment::STATUS_FAILED,
            'CANCELLED', 'CANCELED' => Payment::STATUS_CANCELLED,
            default => Payment::STATUS_PENDING,
        };

        return [
            'event_key' => (string) ($payload['event_id'] ?? (($transactionId ?? 'kkiapay').'|'.$status)),
            'provider_transaction_id' => $transactionId !== null ? (string) $transactionId : null,
            'status' => $status,
            'amount_xof' => isset($payload['amount']) ? (int) $payload['amount'] : null,
        ];
    }
}

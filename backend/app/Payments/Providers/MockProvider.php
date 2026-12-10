<?php

namespace App\Payments\Providers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Payments\PaymentProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Prestataire de démonstration : simule un paiement Mobile Money
 * (succès ou échec) sans aucun réseau. Utilisé par défaut en local/démo.
 * Son webhook est refusé en production (voir WebhookController).
 */
class MockProvider implements PaymentProvider
{
    public function name(): string
    {
        return 'mock';
    }

    public function initiate(Payment $payment, Invoice $invoice, array $context = []): array
    {
        $outcome = $context['simulate_outcome'] ?? 'success';
        $reference = 'mock_'.Str::uuid();

        return [
            'provider_transaction_id' => $reference,
            'payment_url' => null,
            'status' => $outcome === 'failure' ? Payment::STATUS_FAILED : Payment::STATUS_SUCCESSFUL,
            'raw' => [
                'provider' => 'mock',
                'simulate_outcome' => $outcome,
                'reference' => $reference,
            ],
        ];
    }

    public function verifySignature(Request $request): bool
    {
        // En démo locale uniquement : pas de signature à vérifier.
        return true;
    }

    public function parseWebhook(array $payload): array
    {
        $reference = $payload['reference'] ?? $payload['provider_transaction_id'] ?? null;
        $status = strtolower((string) ($payload['status'] ?? ''));

        return [
            'event_key' => ($reference ? (string) $reference : 'mock').'|'.$status,
            'provider_transaction_id' => $reference !== null ? (string) $reference : null,
            'status' => match ($status) {
                'successful', 'success', 'paid', 'approved' => Payment::STATUS_SUCCESSFUL,
                'cancelled', 'canceled' => Payment::STATUS_CANCELLED,
                'failed', 'failure', 'declined' => Payment::STATUS_FAILED,
                default => Payment::STATUS_PENDING,
            },
            'amount_xof' => isset($payload['amount_xof']) ? (int) $payload['amount_xof'] : null,
        ];
    }
}

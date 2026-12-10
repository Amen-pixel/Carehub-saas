<?php

namespace App\Payments;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * Contrat commun aux prestataires de paiement (Mobile Money, carte…).
 *
 * - initiate() crée la transaction chez le prestataire et renvoie sa référence.
 * - verifySignature() authentifie les webhooks (jamais de validation sur parole).
 * - parseWebhook() normalise les événements vers nos statuts internes :
 *   successful | failed | cancelled | pending.
 */
interface PaymentProvider
{
    public function name(): string;

    /**
     * @param  array<string, mixed>  $context  options libres (ex. simulate_outcome en mode mock)
     * @return array{provider_transaction_id: string, payment_url: ?string, status: string, raw: array}
     */
    public function initiate(Payment $payment, Invoice $invoice, array $context = []): array;

    public function verifySignature(Request $request): bool;

    /**
     * @return array{event_key: string, provider_transaction_id: ?string, status: string, amount_xof: ?int}
     */
    public function parseWebhook(array $payload): array;
}

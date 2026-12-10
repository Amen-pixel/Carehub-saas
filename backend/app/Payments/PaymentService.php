<?php

namespace App\Payments;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Payments\Providers\FedaPayProvider;
use App\Payments\Providers\KKiaPayProvider;
use App\Payments\Providers\MockProvider;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Orchestration des paiements : création, application des résultats
 * (webhooks/vérifications) et recalcul du statut des factures.
 * Les webhooks sont **idempotents** : un même événement ne crédite jamais
 * deux fois une facture.
 */
class PaymentService
{
    public static function provider(string $name): PaymentProvider
    {
        return match ($name) {
            'mock' => new MockProvider(),
            'fedapay' => new FedaPayProvider(),
            'kkiapay' => new KKiaPayProvider(),
            default => throw new DomainException("Prestataire de paiement inconnu : {$name}"),
        };
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function initiate(
        Invoice $invoice,
        int $amountXof,
        string $providerName,
        ?string $channel,
        ?string $phoneNumber,
        ?int $initiatedBy,
        array $context = [],
    ): Payment {
        $provider = self::provider($providerName);

        $payment = Payment::create([
            'organization_id' => $invoice->organization_id,
            'invoice_id' => $invoice->id,
            'initiated_by' => $initiatedBy,
            'amount_xof' => $amountXof,
            'provider' => $providerName,
            'channel' => $channel,
            'phone_number' => $phoneNumber,
            'status' => Payment::STATUS_PENDING,
        ]);

        $result = $provider->initiate($payment, $invoice, $context);

        $payment->update([
            'provider_transaction_id' => $result['provider_transaction_id'],
            'provider_payment_url' => $result['payment_url'],
            'raw_payload' => $result['raw'],
        ]);

        // Le prestataire mock répond immédiatement : on applique le résultat.
        if ($result['status'] !== Payment::STATUS_PENDING) {
            $this->applyStatus($payment, $result['status'], $result['raw']);
        }

        return $payment->fresh();
    }

    /**
     * Vérification serveur KKiaPay après callback du widget.
     */
    public function confirmKkiapay(Payment $payment, string $transactionId): Payment
    {
        if ($payment->status === Payment::STATUS_SUCCESSFUL) {
            return $payment;
        }

        $provider = new KKiaPayProvider();
        $result = $provider->verifyTransaction($transactionId);

        $payment->update(['provider_transaction_id' => $transactionId]);
        $this->applyStatus($payment, $result['status'], $result['raw']);

        return $payment->fresh();
    }

    /**
     * Applique un événement webhook normalisé (idempotent).
     *
     * @param  array{event_key: string, provider_transaction_id: ?string, status: string, amount_xof: ?int}  $parsed
     * @param  array<string, mixed>  $payload
     * @return array{payment: ?Payment, duplicate: bool, already_processed: bool, unknown: bool}
     */
    public function applyWebhook(string $providerName, array $parsed, array $payload): array
    {
        $existingEvent = PaymentEvent::where('provider', $providerName)
            ->where('event_key', $parsed['event_key'])
            ->first();

        if ($existingEvent !== null) {
            return [
                'payment' => $existingEvent->payment,
                'duplicate' => true,
                'already_processed' => true,
                'unknown' => false,
            ];
        }

        $payment = $parsed['provider_transaction_id'] !== null
            ? Payment::where('provider', $providerName)
                ->where('provider_transaction_id', $parsed['provider_transaction_id'])
                ->first()
            : null;

        // Montant incohérent : on journalise l'événement mais on ne crédite rien.
        if ($payment !== null
            && $parsed['amount_xof'] !== null
            && $parsed['amount_xof'] !== (int) $payment->amount_xof) {
            PaymentEvent::create([
                'provider' => $providerName,
                'event_key' => $parsed['event_key'],
                'payment_id' => $payment->id,
                'payload' => $payload,
                'signature_valid' => true,
                'processed_at' => null,
            ]);
            throw new DomainException('Montant du webhook incohérent avec le paiement attendu.');
        }

        $event = PaymentEvent::create([
            'provider' => $providerName,
            'event_key' => $parsed['event_key'],
            'payment_id' => $payment?->id,
            'payload' => $payload,
            'signature_valid' => true,
            'processed_at' => null,
        ]);

        if ($payment === null) {
            return ['payment' => null, 'duplicate' => false, 'already_processed' => false, 'unknown' => true];
        }

        $alreadyProcessed = in_array($payment->status, [
            Payment::STATUS_SUCCESSFUL,
            Payment::STATUS_FAILED,
            Payment::STATUS_CANCELLED,
        ], true) || $parsed['status'] === Payment::STATUS_PENDING;

        if (! $alreadyProcessed) {
            $this->applyStatus($payment, $parsed['status'], $payload);
        }

        $event->update(['processed_at' => now()]);

        return [
            'payment' => $payment->fresh(),
            'duplicate' => false,
            'already_processed' => $alreadyProcessed,
            'unknown' => false,
        ];
    }

    private function applyStatus(Payment $payment, string $status, array $rawPayload): void
    {
        DB::transaction(function () use ($payment, $status, $rawPayload) {
            $payment->update([
                'status' => $status,
                'paid_at' => $status === Payment::STATUS_SUCCESSFUL ? now() : $payment->paid_at,
                'raw_payload' => array_merge((array) $payment->raw_payload, ['last_result' => $rawPayload]),
            ]);

            $invoice = $payment->invoice;
            if ($invoice !== null) {
                $invoice->recomputeStatus();
                $invoice->save();
            }
        });
    }
}

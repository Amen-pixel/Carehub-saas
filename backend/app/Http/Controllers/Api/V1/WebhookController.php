<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PaymentEvent;
use App\Payments\PaymentService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Webhooks prestataires (publics, sans JWT) :
 * - signature vérifiée avant tout traitement,
 * - événement journalisé dans payment_events,
 * - traitement idempotent (un rejeu ne re-crédite jamais la facture).
 */
class WebhookController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function handle(Request $request, string $providerName): JsonResponse
    {
        if (! in_array($providerName, ['mock', 'fedapay', 'kkiapay'], true)) {
            return response()->json(['message' => 'Prestataire inconnu.'], 404);
        }

        // Le webhook de démo est désactivé en production.
        if ($providerName === 'mock'
            && app()->environment('production')
            && ! config('payments.mock.allow_webhook_in_production', false)) {
            return response()->json(['message' => 'Webhook mock indisponible en production.'], 404);
        }

        $provider = PaymentService::provider($providerName);
        $payload = $request->json()->all();

        if (! $provider->verifySignature($request)) {
            PaymentEvent::firstOrCreate(
                [
                    'provider' => $providerName,
                    'event_key' => 'invalid-signature-'.sha1($request->getContent()),
                ],
                [
                    'payload' => $payload,
                    'signature_valid' => false,
                    'processed_at' => null,
                ]
            );

            return response()->json(['message' => 'Signature webhook invalide.'], 401);
        }

        $parsed = $provider->parseWebhook($payload);

        try {
            $result = $this->payments->applyWebhook($providerName, $parsed, $payload);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        if ($result['unknown']) {
            return response()->json(['message' => 'Transaction inconnue.'], 404);
        }

        return response()->json([
            'received' => true,
            'duplicate' => $result['duplicate'],
            'already_processed' => $result['already_processed'],
            'payment_status' => $result['payment']?->status,
        ]);
    }
}

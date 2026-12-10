<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Payments\PaymentService;
use App\Support\Roles;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    /**
     * Historique des paiements d'une facture.
     */
    public function index(Request $request, int $invoiceId): JsonResponse
    {
        if ($forbidden = $this->forbidUnless($request, 'invoices.view')) {
            return $forbidden;
        }

        $invoice = $this->findInvoiceScoped($request, $invoiceId);

        return response()->json([
            'data' => $invoice->payments->map(fn (Payment $p) => $this->payload($p))->all(),
        ]);
    }

    /**
     * Initie un paiement (Mobile Money via prestataire, ou démo simulée).
     */
    public function store(Request $request, int $invoiceId): JsonResponse
    {
        if ($forbidden = $this->forbidUnless($request, 'payments.manage')) {
            return $forbidden;
        }

        $data = $request->validate([
            'amount_xof' => ['required', 'integer', 'min:1'],
            'provider' => ['nullable', Rule::in(['mock', 'fedapay', 'kkiapay'])],
            'channel' => ['nullable', 'string', 'max:50'],
            'phone_number' => ['nullable', 'string', 'max:30'],
            'simulate_outcome' => ['nullable', Rule::in(['success', 'failure'])],
        ]);

        $invoice = $this->findInvoiceScoped($request, $invoiceId);

        if ($invoice->status === 'cancelled') {
            return response()->json(['message' => 'Cette facture est annulée.'], 422);
        }
        if ($invoice->status === 'paid') {
            return response()->json(['message' => 'Cette facture est déjà payée.'], 422);
        }
        if ((int) $data['amount_xof'] > $invoice->remainingXof()) {
            return response()->json(['message' => 'Le montant dépasse le reste à payer de la facture.'], 422);
        }

        try {
            $payment = $this->payments->initiate(
                $invoice,
                (int) $data['amount_xof'],
                $data['provider'] ?? (string) config('payments.default', 'mock'),
                $data['channel'] ?? 'mobile_money',
                $data['phone_number'] ?? null,
                $request->attributes->get('user')?->id,
                ['simulate_outcome' => $data['simulate_outcome'] ?? 'success'],
            );
        } catch (DomainException | \RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $invoice->refresh();

        return response()->json([
            'data' => $this->payload($payment),
            'widget' => $payment->provider === 'kkiapay' ? ($payment->raw_payload['widget'] ?? null) : null,
            'invoice_status' => $invoice->status,
            'remaining_xof' => $invoice->remainingXof(),
        ], 201);
    }

    /**
     * Confirmation serveur d'un paiement KKiaPay (après callback du widget).
     */
    public function confirmKkiapay(Request $request, int $paymentId): JsonResponse
    {
        if ($forbidden = $this->forbidUnless($request, 'payments.manage')) {
            return $forbidden;
        }

        $data = $request->validate([
            'transaction_id' => ['required', 'string', 'max:255'],
        ]);

        $payment = Payment::where('organization_id', $request->attributes->get('organization_id'))
            ->where('provider', 'kkiapay')
            ->find($paymentId);
        abort_if($payment === null, 404, 'Paiement KKiaPay introuvable dans votre organisation.');

        try {
            $payment = $this->payments->confirmKkiapay($payment, $data['transaction_id']);
        } catch (DomainException | \RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $this->payload($payment)]);
    }

    private function findInvoiceScoped(Request $request, int $invoiceId): Invoice
    {
        $invoice = Invoice::where('organization_id', $request->attributes->get('organization_id'))
            ->with(['patient', 'items', 'payments'])
            ->find($invoiceId);

        abort_if($invoice === null, 404, 'Facture introuvable dans votre organisation.');

        return $invoice;
    }

    private function forbidUnless(Request $request, string $permission): ?JsonResponse
    {
        if (! Roles::can((string) $request->attributes->get('role'), $permission)) {
            return response()->json(['message' => 'Permissions insuffisantes pour cette action.'], 403);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'invoice_id' => $payment->invoice_id,
            'amount_xof' => (int) $payment->amount_xof,
            'provider' => $payment->provider,
            'provider_transaction_id' => $payment->provider_transaction_id,
            'provider_payment_url' => $payment->provider_payment_url,
            'channel' => $payment->channel,
            'phone_number' => $payment->phone_number,
            'status' => $payment->status,
            'paid_at' => $payment->paid_at?->toIso8601String(),
        ];
    }
}

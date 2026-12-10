<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Patient;
use App\Support\Roles;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InvoiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if ($forbidden = $this->forbidUnless($request, 'invoices.view')) {
            return $forbidden;
        }

        $query = Invoice::query()
            ->where('organization_id', $request->attributes->get('organization_id'))
            ->with(['patient', 'items', 'payments'])
            ->orderByDesc('issued_at')
            ->orderByDesc('id');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($patientId = $request->query('patient_id')) {
            $query->where('patient_id', (int) $patientId);
        }
        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('number', 'like', "%{$search}%")
                    ->orWhereHas('patient', fn ($p) => $p
                        ->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%"));
            });
        }

        $invoices = $query->get()->map(fn (Invoice $i) => $this->payload($i));

        return response()->json(['data' => $invoices]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($forbidden = $this->forbidUnless($request, 'invoices.view')) {
            return $forbidden;
        }

        return response()->json(['data' => $this->payload($this->findScoped($request, $id))] );
    }

    public function store(Request $request): JsonResponse
    {
        if ($forbidden = $this->forbidUnless($request, 'invoices.manage')) {
            return $forbidden;
        }

        $data = $request->validate([
            'patient_id' => ['required', 'integer'],
            'appointment_id' => ['nullable', 'integer'],
            'issued_at' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:issued_at'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_amount_xof' => ['required', 'integer', 'min:0'],
        ]);

        $organizationId = $request->attributes->get('organization_id');

        $patient = Patient::where('organization_id', $organizationId)->find((int) $data['patient_id']);
        abort_if($patient === null, 422, 'Patient introuvable dans votre organisation.');

        $appointment = null;
        if (! empty($data['appointment_id'])) {
            $appointment = Appointment::where('organization_id', $organizationId)
                ->find((int) $data['appointment_id']);
            abort_if($appointment === null, 422, 'Rendez-vous introuvable dans votre organisation.');
            abort_if(
                (int) $appointment->patient_id !== (int) $patient->id,
                422,
                'Ce rendez-vous ne concerne pas ce patient.'
            );
        }

        $total = 0;
        foreach ($data['items'] as $item) {
            $total += (int) round((float) $item['quantity'] * (int) $item['unit_amount_xof']);
        }
        abort_if($total <= 0, 422, 'Le total de la facture doit être supérieur à 0.');

        $invoice = DB::transaction(function () use ($request, $data, $organizationId, $patient, $appointment, $total) {
            $issuedAt = Carbon::parse($data['issued_at'] ?? now()->toDateString());
            $number = $this->nextNumber($organizationId, (int) $issuedAt->year);

            $invoice = Invoice::create([
                'organization_id' => $organizationId,
                'patient_id' => $patient->id,
                'appointment_id' => $appointment?->id,
                'created_by' => $request->attributes->get('user')?->id,
                'number' => $number,
                'issued_at' => $issuedAt->toDateString(),
                'due_date' => $data['due_date'] ?? null,
                'total_amount_xof' => $total,
                'status' => 'issued',
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['items'] as $item) {
                $invoice->items()->create([
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit_amount_xof' => $item['unit_amount_xof'],
                ]);
            }

            return $invoice;
        });

        return response()->json([
            'data' => $this->payload($invoice->fresh(['patient', 'items', 'payments'])),
        ], 201);
    }

    /**
     * Annulation (pas de suppression) si aucun paiement réussi.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($forbidden = $this->forbidUnless($request, 'invoices.manage')) {
            return $forbidden;
        }

        $invoice = $this->findScoped($request, $id);

        if ($invoice->status === 'cancelled') {
            return response()->json(['message' => 'Cette facture est déjà annulée.'], 422);
        }
        if ($invoice->amountPaidXof() > 0) {
            return response()->json(['message' => 'Une facture avec des paiements ne peut pas être annulée. Remboursez d’abord.'], 422);
        }

        $invoice->update(['status' => 'cancelled']);

        return response()->json(['data' => $this->payload($invoice->fresh(['patient', 'items', 'payments']))]);
    }

    /**
     * Reçu PDF de la facture (tenant-scopé).
     */
    public function pdf(Request $request, int $id)
    {
        if ($forbidden = $this->forbidUnless($request, 'invoices.view')) {
            return $forbidden;
        }

        $invoice = $this->findScoped($request, $id);
        $organization = $invoice->organization;

        $pdf = Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'organization' => $organization,
        ]);

        return $pdf->download("facture-{$invoice->number}.pdf");
    }

    private function nextNumber(int $organizationId, int $year): string
    {
        $prefix = "INV-{$year}-";
        $sequence = 1;

        while (Invoice::where('organization_id', $organizationId)
            ->where('number', $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT))
            ->exists()) {
            $sequence++;
        }

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    private function findScoped(Request $request, int $id): Invoice
    {
        $invoice = Invoice::where('organization_id', $request->attributes->get('organization_id'))
            ->with(['patient', 'items', 'payments', 'organization'])
            ->find($id);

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
    private function payload(Invoice $invoice): array
    {
        $paid = $invoice->payments
            ->where('status', 'successful')
            ->sum(fn ($p) => (int) $p->amount_xof);

        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'issued_at' => $invoice->issued_at?->format('Y-m-d'),
            'due_date' => $invoice->due_date?->format('Y-m-d'),
            'status' => $invoice->status,
            'total_amount_xof' => (int) $invoice->total_amount_xof,
            'amount_paid_xof' => (int) $paid,
            'remaining_xof' => max(0, (int) $invoice->total_amount_xof - (int) $paid),
            'notes' => $invoice->notes,
            'patient' => $invoice->patient ? [
                'id' => $invoice->patient->id,
                'full_name' => $invoice->patient->fullName(),
                'phone' => $invoice->patient->phone,
            ] : null,
            'items' => $invoice->items->map(fn ($item) => [
                'id' => $item->id,
                'description' => $item->description,
                'quantity' => (float) $item->quantity,
                'unit_amount_xof' => (int) $item->unit_amount_xof,
                'line_total_xof' => $item->lineTotalXof(),
            ])->all(),
            'payments' => $invoice->payments->map(fn ($payment) => [
                'id' => $payment->id,
                'amount_xof' => (int) $payment->amount_xof,
                'provider' => $payment->provider,
                'channel' => $payment->channel,
                'status' => $payment->status,
                'paid_at' => $payment->paid_at?->toIso8601String(),
            ])->all(),
        ];
    }
}

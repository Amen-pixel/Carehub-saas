<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use App\Support\AppointmentStatus;
use App\Support\Roles;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AppointmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if ($forbidden = $this->forbidUnless($request, 'appointments.view')) {
            return $forbidden;
        }

        $query = Appointment::query()
            ->where('organization_id', $request->attributes->get('organization_id'))
            ->with(['patient', 'practitioner'])
            ->orderBy('starts_at');

        if ($date = $request->query('date')) {
            $day = Carbon::parse($date);
            $query->whereBetween('starts_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()]);
        }
        if ($from = $request->query('from')) {
            $query->where('starts_at', '>=', Carbon::parse($from));
        }
        if ($to = $request->query('to')) {
            $query->where('starts_at', '<=', Carbon::parse($to));
        }
        if ($practitionerId = $request->query('practitioner_id')) {
            $query->where('practitioner_id', (int) $practitionerId);
        }
        if ($patientId = $request->query('patient_id')) {
            $query->where('patient_id', (int) $patientId);
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $appointments = $query->get()->map(fn (Appointment $a) => $this->payload($a));

        return response()->json(['data' => $appointments]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($forbidden = $this->forbidUnless($request, 'appointments.view')) {
            return $forbidden;
        }

        return response()->json(['data' => $this->payload($this->findScoped($request, $id))]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($forbidden = $this->forbidUnless($request, 'appointments.manage')) {
            return $forbidden;
        }

        $data = $request->validate([
            'patient_id' => ['required', 'integer'],
            'practitioner_id' => ['required', 'integer'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'status' => ['nullable', Rule::in([AppointmentStatus::SCHEDULED, AppointmentStatus::CONFIRMED])],
            'reason' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $organizationId = $request->attributes->get('organization_id');
        $patient = $this->findPatientOr422($organizationId, (int) $data['patient_id']);
        $practitioner = $this->findPractitionerOr422($organizationId, (int) $data['practitioner_id']);

        $startsAt = Carbon::parse($data['starts_at']);
        $endsAt = isset($data['ends_at']) ? Carbon::parse($data['ends_at']) : $startsAt->copy()->addMinutes(30);

        if ($this->hasOverlap($organizationId, $practitioner->id, $patient->id, $startsAt, $endsAt)) {
            return response()->json([
                'message' => 'Conflit d’horaire : le praticien ou le patient a déjà un rendez-vous sur ce créneau.',
            ], 422);
        }

        $appointment = Appointment::create([
            'organization_id' => $organizationId,
            'patient_id' => $patient->id,
            'practitioner_id' => $practitioner->id,
            'created_by' => $request->attributes->get('user')?->id,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'status' => $data['status'] ?? AppointmentStatus::SCHEDULED,
            'reason' => $data['reason'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        return response()->json(['data' => $this->payload($appointment->fresh(['patient', 'practitioner']))], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if ($forbidden = $this->forbidUnless($request, 'appointments.manage')) {
            return $forbidden;
        }

        $appointment = $this->findScoped($request, $id);
        $organizationId = $request->attributes->get('organization_id');

        $data = $request->validate([
            'patient_id' => ['sometimes', 'integer'],
            'practitioner_id' => ['sometimes', 'integer'],
            'starts_at' => ['sometimes', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after:starts_at'],
            'status' => ['sometimes', Rule::in(AppointmentStatus::all())],
            'reason' => ['sometimes', 'nullable', 'string', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        if ($appointment->isTerminal()
            && array_intersect(array_keys($data), ['patient_id', 'practitioner_id', 'starts_at', 'ends_at'])) {
            return response()->json([
                'message' => 'Un rendez-vous terminé ou annulé ne peut pas être modifié.',
            ], 422);
        }

        if (isset($data['status']) && $data['status'] !== $appointment->status
            && ! AppointmentStatus::canTransition($appointment->status, $data['status'])) {
            return response()->json([
                'message' => sprintf(
                    'Transition interdite : « %s » → « %s ».',
                    AppointmentStatus::label($appointment->status),
                    AppointmentStatus::label($data['status'])
                ),
            ], 422);
        }

        $patientId = isset($data['patient_id'])
            ? $this->findPatientOr422($organizationId, (int) $data['patient_id'])->id
            : $appointment->patient_id;
        $practitionerId = isset($data['practitioner_id'])
            ? $this->findPractitionerOr422($organizationId, (int) $data['practitioner_id'])->id
            : $appointment->practitioner_id;

        $startsAt = isset($data['starts_at']) ? Carbon::parse($data['starts_at']) : $appointment->starts_at;
        $endsAt = array_key_exists('ends_at', $data) && $data['ends_at'] !== null
            ? Carbon::parse($data['ends_at'])
            : (isset($data['starts_at']) ? $startsAt->copy()->addMinutes(30) : $appointment->ends_at);

        if ($endsAt->lessThanOrEqualTo($startsAt)) {
            return response()->json(['message' => 'La fin doit être postérieure au début.'], 422);
        }

        if ($this->hasOverlap($organizationId, $practitionerId, $patientId, $startsAt, $endsAt, $appointment->id)) {
            return response()->json([
                'message' => 'Conflit d’horaire : le praticien ou le patient a déjà un rendez-vous sur ce créneau.',
            ], 422);
        }

        $appointment->update([
            'patient_id' => $patientId,
            'practitioner_id' => $practitionerId,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'status' => $data['status'] ?? $appointment->status,
            'reason' => $data['reason'] ?? $appointment->reason,
            'notes' => $data['notes'] ?? $appointment->notes,
        ]);

        return response()->json(['data' => $this->payload($appointment->fresh(['patient', 'practitioner']))]);
    }

    /**
     * Supprimer = annuler (on conserve l'historique médical).
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($forbidden = $this->forbidUnless($request, 'appointments.manage')) {
            return $forbidden;
        }

        $appointment = $this->findScoped($request, $id);

        if ($appointment->status === AppointmentStatus::CANCELLED) {
            return response()->json(['message' => 'Ce rendez-vous est déjà annulé.'], 422);
        }
        if ($appointment->status === AppointmentStatus::COMPLETED) {
            return response()->json(['message' => 'Un rendez-vous terminé ne peut pas être annulé.'], 422);
        }

        $appointment->update(['status' => AppointmentStatus::CANCELLED]);

        return response()->json(['data' => $this->payload($appointment->fresh(['patient', 'practitioner']))]);
    }

    private function findScoped(Request $request, int $id): Appointment
    {
        $appointment = Appointment::where('organization_id', $request->attributes->get('organization_id'))
            ->with(['patient', 'practitioner'])
            ->find($id);

        abort_if($appointment === null, 404, 'Rendez-vous introuvable dans votre organisation.');

        return $appointment;
    }

    private function findPatientOr422(int $organizationId, int $patientId): Patient
    {
        $patient = Patient::where('organization_id', $organizationId)->find($patientId);
        abort_if($patient === null, 422, 'Patient introuvable dans votre organisation.');

        return $patient;
    }

    private function findPractitionerOr422(int $organizationId, int $userId): User
    {
        $user = User::where('organization_id', $organizationId)
            ->where('role', Roles::PRACTITIONER)
            ->where('is_active', true)
            ->find($userId);
        abort_if($user === null, 422, 'Praticien introuvable dans votre organisation.');

        return $user;
    }

    private function hasOverlap(int $organizationId, int $practitionerId, int $patientId, Carbon $startsAt, Carbon $endsAt, ?int $excludeId = null): bool
    {
        return Appointment::where('organization_id', $organizationId)
            ->where('status', '!=', AppointmentStatus::CANCELLED)
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->when($excludeId !== null, fn ($q) => $q->where('id', '!=', $excludeId))
            ->where(fn ($q) => $q->where('practitioner_id', $practitionerId)->orWhere('patient_id', $patientId))
            ->exists();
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
    private function payload(Appointment $appointment): array
    {
        return [
            'id' => $appointment->id,
            'starts_at' => $appointment->starts_at?->toIso8601String(),
            'ends_at' => $appointment->ends_at?->toIso8601String(),
            'status' => $appointment->status,
            'status_label' => AppointmentStatus::label($appointment->status),
            'reason' => $appointment->reason,
            'notes' => $appointment->notes,
            'patient' => $appointment->patient ? [
                'id' => $appointment->patient->id,
                'full_name' => $appointment->patient->fullName(),
                'phone' => $appointment->patient->phone,
            ] : null,
            'practitioner' => $appointment->practitioner ? [
                'id' => $appointment->practitioner->id,
                'name' => $appointment->practitioner->name,
            ] : null,
        ];
    }
}

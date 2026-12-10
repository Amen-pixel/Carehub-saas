<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Support\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PatientController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if ($forbidden = $this->forbidUnless($request, 'patients.view')) {
            return $forbidden;
        }

        $query = Patient::query()
            ->where('organization_id', $request->attributes->get('organization_id'))
            ->orderBy('last_name')
            ->orderBy('first_name');

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $patients = $query->paginate($perPage);

        return response()->json([
            'data' => collect($patients->items())->map(fn (Patient $p) => $this->payload($p))->all(),
            'meta' => [
                'current_page' => $patients->currentPage(),
                'last_page' => $patients->lastPage(),
                'per_page' => $patients->perPage(),
                'total' => $patients->total(),
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($forbidden = $this->forbidUnless($request, 'patients.view')) {
            return $forbidden;
        }

        return response()->json(['data' => $this->payload($this->findScoped($request, $id))]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($forbidden = $this->forbidUnless($request, 'patients.manage')) {
            return $forbidden;
        }

        $data = $request->validate($this->rules($request));
        $data['organization_id'] = $request->attributes->get('organization_id');

        $patient = Patient::create($data);

        return response()->json(['data' => $this->payload($patient)], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if ($forbidden = $this->forbidUnless($request, 'patients.manage')) {
            return $forbidden;
        }

        $patient = $this->findScoped($request, $id);
        $patient->update($request->validate($this->rules($request, partial: true)));

        return response()->json(['data' => $this->payload($patient->fresh())]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($forbidden = $this->forbidUnless($request, 'patients.manage')) {
            return $forbidden;
        }

        $patient = $this->findScoped($request, $id);

        if ($patient->appointments()->exists()) {
            return response()->json([
                'message' => 'Ce patient a des rendez-vous associés : suppression refusée pour conserver l’historique.',
            ], 422);
        }

        $patient->delete();

        return response()->json(['message' => 'Patient supprimé.']);
    }

    private function findScoped(Request $request, int $id): Patient
    {
        $patient = Patient::where('organization_id', $request->attributes->get('organization_id'))
            ->find($id);

        abort_if($patient === null, 404, 'Patient introuvable dans votre organisation.');

        return $patient;
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'first_name' => [$required, 'string', 'max:100'],
            'last_name' => [$required, 'string', 'max:100'],
            'phone' => [$required, 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'birth_date' => ['nullable', 'date', 'before_or_equal:today'],
            'gender' => ['nullable', Rule::in(['F', 'M', 'Autre'])],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    private function forbidUnless(Request $request, string $permission): ?JsonResponse
    {
        $role = (string) $request->attributes->get('role');
        if (! Roles::can($role, $permission)) {
            return response()->json(['message' => 'Permissions insuffisantes pour cette action.'], 403);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Patient $patient): array
    {
        return [
            'id' => $patient->id,
            'first_name' => $patient->first_name,
            'last_name' => $patient->last_name,
            'full_name' => $patient->fullName(),
            'phone' => $patient->phone,
            'email' => $patient->email,
            'birth_date' => $patient->birth_date?->format('Y-m-d'),
            'gender' => $patient->gender,
            'address' => $patient->address,
            'notes' => $patient->notes,
            'organization_id' => $patient->organization_id,
        ];
    }
}

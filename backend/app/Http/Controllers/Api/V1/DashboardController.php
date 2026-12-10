<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\User;
use App\Support\AppointmentStatus;
use App\Support\Roles;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Statistiques du tableau de bord, toujours scopées à l'organisation du demandeur.
 */
class DashboardController extends Controller
{
    public function stats(Request $request): JsonResponse
    {
        if (! Roles::can((string) $request->attributes->get('role'), 'appointments.view')) {
            return response()->json(['message' => 'Permissions insuffisantes pour cette action.'], 403);
        }

        $organizationId = $request->attributes->get('organization_id');
        $today = Carbon::today();

        return response()->json([
            'data' => [
                'patients_total' => Patient::where('organization_id', $organizationId)->count(),
                'appointments_today' => Appointment::where('organization_id', $organizationId)
                    ->whereBetween('starts_at', [$today->copy()->startOfDay(), $today->copy()->endOfDay()])
                    ->where('status', '!=', AppointmentStatus::CANCELLED)
                    ->count(),
                'upcoming_appointments' => Appointment::where('organization_id', $organizationId)
                    ->where('starts_at', '>=', Carbon::now())
                    ->whereIn('status', [AppointmentStatus::SCHEDULED, AppointmentStatus::CONFIRMED])
                    ->count(),
                'practitioners_total' => User::where('organization_id', $organizationId)
                    ->where('role', Roles::PRACTITIONER)
                    ->count(),
                'invoices_total' => Invoice::where('organization_id', $organizationId)
                    ->where('status', '!=', 'cancelled')
                    ->count(),
                'outstanding_xof' => (int) Invoice::where('organization_id', $organizationId)
                    ->whereIn('status', ['issued', 'partially_paid'])
                    ->sum('total_amount_xof')
                    - (int) Payment::where('organization_id', $organizationId)
                        ->where('status', Payment::STATUS_SUCCESSFUL)
                        ->whereHas('invoice', fn ($q) => $q->whereIn('status', ['issued', 'partially_paid']))
                        ->sum('amount_xof'),
            ],
        ]);
    }
}

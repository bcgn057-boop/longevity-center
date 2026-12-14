<?php

namespace App\Http\Controllers;

use App\Assessments\BodyMapPresenter;
use App\Dashboard\DashboardData;
use App\Enums\AppointmentStatus;
use App\Enums\AuditEvent;
use App\Enums\Sex;
use App\Http\Resources\AppointmentResource;
use App\Labs\CalculatorInputs;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\User;
use App\Prescriptions\PrescriptionPresenter;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The home dashboard: summary counts and shortcuts for the user's role.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $patient = $user->can('access-patient-portal') && ! $user->can('viewAny', Patient::class) ? $user->patient : null;
        $patient = $patient instanceof Patient ? $patient : null;

        return Inertia::render('Dashboard', [
            'greeting' => $user->name,
            'role' => $user->role?->slug->label(),
            'today' => now((string) config('clinic.timezone'))->toDateString(),
            // Cards a patient can open in place, with their details loaded
            // the first time one is opened.
            'inlinePanels' => $patient ? ['protocol', 'appointments'] : [],
            'protocolDetails' => $patient ? Inertia::optional(fn () => $this->protocolDetails($patient)) : null,
            'appointmentDetails' => $patient ? Inertia::optional(fn () => $this->appointmentDetails($patient, $request)) : null,
            // The patient's own measurements and scores, loaded once the page is up.
            'bodyMap' => $patient ? Inertia::optional(fn () => $this->bodyMap($patient)) : null,
            // Results of the clinical calculators from the patient's released lab reports.
            'calculatorInputs' => $patient ? Inertia::optional(fn () => $this->calculatorInputs($patient)) : null,
            'calculatorSex' => match ($patient?->sex) {
                Sex::Female => 'women',
                Sex::Male => 'men',
                default => null,
            },
            ...DashboardData::for($user),
        ]);
    }

    /**
     * The patient's own measurements and scores, read-only.
     *
     * @return array<int, array<string, mixed>>
     */
    private function bodyMap(Patient $patient): array
    {
        $assessments = $patient->assessments()->get();

        app(AuditLogger::class)->record(AuditEvent::AssessmentsViewed, auditable: $patient, metadata: ['context' => 'dashboard_body_map', 'results' => $assessments->count()]);

        return BodyMapPresenter::metrics($assessments, $patient);
    }

    /**
     * The newest released lab values the calculators use, read-only.
     *
     * @return array<string, array{value: string, unit: string, date: string, iso: string}>
     */
    private function calculatorInputs(Patient $patient): array
    {
        $inputs = CalculatorInputs::for($patient, releasedOnly: true);

        app(AuditLogger::class)->record(AuditEvent::LabReportListed, auditable: $patient, metadata: ['context' => 'dashboard_calculators', 'results' => count($inputs)]);

        return $inputs;
    }

    /**
     * The patient's protocol items for today, with whether each is ticked.
     *
     * @return array<int, array<string, mixed>>
     */
    private function protocolDetails(Patient $patient): array
    {
        $days = PrescriptionPresenter::trackedDays();
        $today = Prescription::today();

        $prescriptions = $patient->prescriptions()
            ->inEffect()
            ->with(['currentItems.adherences' => fn ($query) => $query->whereDate('scheduled_date', '>=', $days[0])])
            ->orderBy('starts_on')
            ->orderBy('id')
            ->get();

        app(AuditLogger::class)->record(AuditEvent::PrescriptionListed, auditable: $patient, metadata: [
            'context' => 'self',
            'results' => $prescriptions->count(),
        ]);

        $items = [];

        foreach (PrescriptionPresenter::forPatient($prescriptions) as $prescription) {
            foreach ($prescription['items'] as $item) {
                $day = collect($item['days'])->firstWhere('date', $today);

                if ($day && $day['scheduled']) {
                    $items[] = [
                        'id' => $item['id'],
                        'protocol' => $prescription['title'],
                        'name' => $item['name'],
                        'dosage' => $item['dosage'],
                        'instructions' => $item['instructions'],
                        'frequency_label' => $item['frequency_label'],
                        'date' => $today,
                        'taken' => $day['taken'],
                        'notes' => $day['notes'],
                    ];
                }
            }
        }

        return $items;
    }

    /**
     * The patient's upcoming scheduled appointments.
     *
     * @return array<int, array<string, mixed>>
     */
    private function appointmentDetails(Patient $patient, Request $request): array
    {
        $upcoming = $patient->appointments()
            ->with(['patient', 'doctor:id,name', 'canceller:id,name'])
            ->where('status', AppointmentStatus::Scheduled)
            ->where('start_time', '>=', now()->utc()->format('Y-m-d H:i:s'))
            ->orderBy('start_time')
            ->get();

        app(AuditLogger::class)->record(AuditEvent::AppointmentListed, auditable: $patient, metadata: [
            'context' => 'self',
            'results' => $upcoming->count(),
        ]);

        return $upcoming
            ->map(fn (Appointment $appointment) => (new AppointmentResource($appointment))->resolve($request))
            ->all();
    }
}

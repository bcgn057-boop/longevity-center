<?php

namespace App\Http\Controllers;

use App\Assessments\AssessmentPresenter;
use App\Enums\AuditEvent;
use App\Enums\AssessmentKind;
use App\Http\Requests\Assessments\RecordMyMeasurementsRequest;
use App\Models\FunctionalAssessment;
use App\Models\Patient;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A patient's own measurements: the self-measured fields of the functional
 * assessment, which they can record, and the full history. The scores are
 * recorded by their clinician.
 */
class MyAssessmentController extends Controller
{
    public function index(Request $request, AuditLogger $audit): Response
    {
        $patient = $request->user()?->patient;

        if (! $patient instanceof Patient) {
            return Inertia::render('assessments/Mine', ['linked' => false, 'form' => AssessmentPresenter::patientForm(), 'latest' => [], 'history' => []]);
        }

        $assessments = $patient->assessments()->get();

        $audit->record(AuditEvent::AssessmentsViewed, auditable: $patient, metadata: ['context' => 'self', 'results' => $assessments->count()]);

        return Inertia::render('assessments/Mine', [
            'linked' => true,
            'form' => AssessmentPresenter::patientForm(),
            'latest' => AssessmentPresenter::latest($assessments),
            'history' => AssessmentPresenter::history($assessments, showRecorder: false),
        ]);
    }

    public function store(RecordMyMeasurementsRequest $request): RedirectResponse
    {
        $patient = $request->user()?->patient;
        abort_unless($patient instanceof Patient, 404);

        $assessment = new FunctionalAssessment([
            'kind' => AssessmentKind::Functional,
            'measured_on' => now((string) config('clinic.timezone'))->toDateString(),
            'measurements' => $request->measurements(),
            'notes' => filled($request->validated('notes')) ? trim((string) $request->validated('notes')) : null,
        ]);
        $assessment->patient_id = $patient->id;
        $assessment->recorded_by = $request->user()->id;
        $assessment->recorded_via = FunctionalAssessment::VIA_PORTAL;
        $assessment->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Measurements saved.')]);

        return to_route('my-measurements.index');
    }
}

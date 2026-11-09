<?php

namespace App\Http\Controllers;

use App\Assessments\AssessmentPresenter;
use App\Enums\AuditEvent;
use App\Models\Patient;
use App\Services\AuditLogger;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Clinicians reviewing a patient's measurement history. Entries are recorded
 * from the functional assessment and scoring section of the intake form.
 * Authorized on the route; reads audited here.
 */
class AssessmentController extends Controller
{
    public function show(Patient $patient, AuditLogger $audit): Response
    {
        $assessments = $patient->assessments()->with('recorder:id,name')->get();

        $audit->record(AuditEvent::AssessmentsViewed, auditable: $patient, metadata: ['results' => $assessments->count()]);

        return Inertia::render('assessments/Patient', [
            'patient' => ['id' => $patient->id, 'full_name' => $patient->full_name, 'medical_record_number' => $patient->medical_record_number],
            'latest' => AssessmentPresenter::latest($assessments),
            'history' => AssessmentPresenter::history($assessments, showRecorder: true),
        ]);
    }
}

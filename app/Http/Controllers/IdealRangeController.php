<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use App\Enums\AuditEvent;
use App\Models\Patient;
use App\Models\PatientIdealRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Lets a clinician replace the calculated ideal range of one body-map
 * measurement for one patient, or clear it to go back to the calculated one.
 * Authorized on the route.
 */
class IdealRangeController extends Controller
{
    private const METRICS = ['bmi', 'weight_kg', 'waist_cm', 'systolic_bp', 'diastolic_bp', 'grip_left_kg', 'grip_right_kg', 'chair_stand_reps', 'walk_6min_m'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function update(Request $request, Patient $patient, string $metric): RedirectResponse
    {
        abort_unless(in_array($metric, self::METRICS, true), 404);

        $data = $request->validate([
            // "<120", "≥27" or "58–76"; empty restores the calculated range.
            'range' => ['nullable', 'string', 'max:40', Rule::when($request->filled('range'), ['regex:/^\s*[<>≤≥]?\s*\d+(\.\d+)?(\s*[–-]\s*\d+(\.\d+)?)?\s*$/u'])],
        ], ['range.regex' => __('Use a number, a limit such as <120 or ≥27, or a range such as 58–76.')]);

        $range = isset($data['range']) ? preg_replace('/\s+/', '', str_replace(['<=', '>=', '-'], ['≤', '≥', '–'], $data['range'])) : '';

        if ($range === '') {
            $patient->idealRanges()->where('metric', $metric)->delete();
        } else {
            $patient->idealRanges()->updateOrCreate(['metric' => $metric], ['range' => $range, 'updated_by' => $request->user()->id]);
        }

        $this->audit->record(AuditEvent::AssessmentIdealSet, auditable: $patient, metadata: ['metric' => $metric, 'range' => $range === '' ? null : $range]);

        Inertia::flash('toast', ['type' => 'success', 'message' => $range === '' ? __('Ideal range reset.') : __('Ideal range saved.')]);

        return to_route('patients.show', ['patient' => $patient, 'tab' => 'body-map']);
    }
}

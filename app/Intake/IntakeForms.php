<?php

namespace App\Intake;

use App\Enums\AssessmentKind;
use App\Enums\IntakeStatus;
use App\Models\FunctionalAssessment;
use App\Models\Patient;
use App\Models\PatientIntakeForm;
use App\Models\User;
use App\Reminders\ReminderDispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * The intake workflow: a clinician sends the form (or starts it at the
 * clinic) or the patient starts it themselves, the patient answers and
 * submits it, and the clinician adds the scoring. Functional measurements
 * and scores also go into the patient's measurement history.
 */
class IntakeForms
{
    public function __construct(private readonly ReminderDispatcher $dispatcher, private readonly ContactSync $contacts) {}

    /**
     * Send the patient a fresh link to their open form, creating one if
     * needed. Any earlier link stops working.
     */
    public function send(Patient $patient, User $doctor): PatientIntakeForm
    {
        if ($patient->user_id === null) {
            throw ValidationException::withMessages(['intake' => 'The patient needs a portal account to fill the form in themselves. Link one first, or fill it in at the clinic.']);
        }

        $token = Str::random(48);

        $form = DB::transaction(function () use ($patient, $doctor, $token) {
            $form = $this->openForm($patient, $doctor);
            $form->forceFill([
                'status' => IntakeStatus::SentToPatient,
                'doctor_id' => $doctor->id,
                'token_hash' => hash('sha256', $token),
                'token_expires_at' => now()->addDays(PatientIntakeForm::LINK_DAYS),
                'sent_at' => now(),
            ])->save();

            return $form;
        });

        $this->dispatcher->announceIntakeForm($form, $token);

        return $form;
    }

    /**
     * The patient's open form for filling in at the clinic.
     */
    public function start(Patient $patient, User $doctor): PatientIntakeForm
    {
        return $this->openForm($patient, $doctor);
    }

    /**
     * A form the patient opens themselves, with no emailed link. They can
     * save and submit it from the portal like one a clinician sent.
     */
    public function startForSelf(Patient $patient): PatientIntakeForm
    {
        $form = $patient->intakeForms()->open()->first();

        if ($form instanceof PatientIntakeForm) {
            return $form;
        }

        $form = new PatientIntakeForm;
        $form->patient_id = $patient->id;
        $form->status = IntakeStatus::SentToPatient;
        $form->save();
        $this->contacts->toIntake($patient);

        return $form->refresh();
    }

    /**
     * Save answers to the patient sections given. Unknown fields are dropped.
     *
     * @param  array<string, mixed>  $answers
     */
    public function saveAnswers(PatientIntakeForm $form, array $answers): void
    {
        if ($form->isCompleted()) {
            throw new LogicException('A completed form cannot be changed.');
        }

        $changes = [];

        foreach (IntakeSchema::PATIENT_SECTIONS as $section) {
            if (array_key_exists($section, $answers)) {
                $changes[$section] = IntakeSchema::clean($section, $answers[$section]) ?: null;
            }
        }

        $this->assertBloodPressure($changes['functional'] ?? null);

        $form->forceFill($changes)->save();

        if (array_key_exists('demographics', $changes)) {
            $this->contacts->toPatient($form->patient, $changes['demographics']);
        }
    }

    /**
     * Mark the form complete. The emailed link stops working.
     */
    public function complete(PatientIntakeForm $form, User $by): void
    {
        if ($form->isCompleted()) {
            return;
        }

        $form->forceFill([
            'status' => IntakeStatus::Completed,
            'submitted_at' => now(),
            'submitted_by' => $by->id,
            'token_hash' => null,
            'token_expires_at' => null,
        ])->save();

        $this->recordHistory($form, $by->id === $form->patient->user_id ? FunctionalAssessment::VIA_PORTAL : FunctionalAssessment::VIA_CLINIC, $by);
    }

    /**
     * Save the clinician's functional assessment (corrections to what the
     * patient entered, or measurements taken at the clinic) and scoring, and
     * add the measurements to the patient's measurement history.
     *
     * @param  array<string, mixed>  $functional
     * @param  array<string, mixed>  $scoring
     */
    public function saveClinical(PatientIntakeForm $form, array $functional, array $scoring, User $by): void
    {
        $functional = IntakeSchema::clean('functional', $functional);
        $scoring = IntakeSchema::clean(IntakeSchema::CLINICAL_SECTION, $scoring);
        $this->assertBloodPressure($functional);

        DB::transaction(function () use ($form, $functional, $scoring, $by) {
            $form->forceFill([
                'functional' => $functional ?: null,
                IntakeSchema::CLINICAL_SECTION => $scoring ?: null,
            ])->save();

            $this->recordHistory($form, FunctionalAssessment::VIA_CLINIC, $by);
        });
    }

    /**
     * Add the form's measurements and scores to the measurement history.
     */
    private function recordHistory(PatientIntakeForm $form, string $via, User $by): void
    {
        $values = [...($form->functional ?? []), ...($form->clinical ?? [])];
        // A patient's own submission holds only what they can measure; the
        // scores are the clinic's and are recorded when the clinician saves.
        $allowed = $via === FunctionalAssessment::VIA_PORTAL ? AssessmentKind::patientFields() : AssessmentKind::Functional->fields();
        $measurements = array_intersect_key($values, $allowed);

        if ($measurements === []) {
            return;
        }

        $assessment = new FunctionalAssessment([
            'kind' => AssessmentKind::Functional,
            'measured_on' => now((string) config('clinic.timezone'))->toDateString(),
            'measurements' => $measurements,
            'notes' => $via === FunctionalAssessment::VIA_PORTAL ? null : ($values['score_notes'] ?? null),
        ]);
        $assessment->patient_id = $form->patient_id;
        $assessment->recorded_by = $by->id;
        $assessment->recorded_via = $via;
        $assessment->save();
    }

    /**
     * Blood pressure is a pair, with the systolic higher.
     *
     * @param  array<int|string, mixed>|null  $functional
     */
    private function assertBloodPressure(?array $functional): void
    {
        $systolic = $functional['systolic_bp'] ?? null;
        $diastolic = $functional['diastolic_bp'] ?? null;

        if (filled($systolic) !== filled($diastolic) || (filled($systolic) && (float) $systolic <= (float) $diastolic)) {
            throw ValidationException::withMessages(['functional.systolic_bp' => 'Enter both blood pressure numbers, with the systolic higher.']);
        }
    }

    private function openForm(Patient $patient, User $doctor): PatientIntakeForm
    {
        $form = $patient->intakeForms()->open()->first();

        if ($form instanceof PatientIntakeForm) {
            return $form;
        }

        $form = new PatientIntakeForm;
        $form->patient_id = $patient->id;
        $form->doctor_id = $doctor->id;
        $form->save();
        $this->contacts->toIntake($patient);

        return $form->refresh();
    }
}

<?php

use App\Enums\AssessmentKind;
use App\Enums\AuditEvent;
use App\Enums\UserRole;
use App\Exceptions\MedicalRecordRetentionException;
use App\Models\AuditLog;
use App\Models\FunctionalAssessment;
use App\Models\Patient;
use App\Models\PatientIntakeForm;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-10-16 10:00:00', 'UTC'));
    $this->account = userWithRole(UserRole::Patient);
    $this->patient = Patient::factory()->withAccount($this->account)->create();
    $this->doctor = userWithRole(UserRole::Doctor);
});

describe('the standalone measurement pages', function () {
    test('are gone: measurements live in the Intake & Assessment tab', function () {
        $this->actingAs($this->account)->get('/my-measurements')->assertNotFound();
        $this->actingAs($this->doctor)->get("/patients/{$this->patient->id}/assessments")->assertNotFound();
    });
});

describe('clinicians', function () {
    test('see the history with who recorded it, in the Intake & Assessment tab', function (UserRole $role) {
        $clinician = userWithRole($role);
        FunctionalAssessment::factory()->for($this->patient)->functional()->create(['recorded_by' => $clinician->id]);

        $this->actingAs($clinician)
            ->get(route('patients.show', ['patient' => $this->patient, 'tab' => 'intake']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('intake.history.0.recorded_by', $clinician->name)
                ->where('intake.history.0.values.0.group', 'Body measurements'));
    })->with(['doctor' => UserRole::Doctor, 'practitioner' => UserRole::Practitioner]);

    test('an entry saved before the forms were merged shows as a single history entry with its time', function () {
        $at = now()->subDay();
        FunctionalAssessment::factory()->for($this->patient)->create(['created_at' => $at, 'recorded_by' => $this->doctor->id, 'recorded_via' => 'clinic']);
        FunctionalAssessment::factory()->for($this->patient)->atCenter()->create(['created_at' => $at, 'recorded_by' => $this->doctor->id]);

        $this->actingAs($this->doctor)
            ->get(route('patients.show', ['patient' => $this->patient, 'tab' => 'intake']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('intake.history', 1)
                ->where('intake.history.0.kind_label', 'Functional assessment and scoring')
                ->where('intake.history.0.recorded_at', $at->copy()->setTimezone(config('clinic.timezone'))->format('j M Y, H:i'))
                ->where('intake.history.0.bmi', 23.8)
                ->where('intake.history.0.values', fn ($values) => collect($values)->pluck('label')->contains('Grip strength, left hand')
                    && collect($values)->pluck('label')->contains('Height')));
    });

    test('everyone else gets no assessment data', function (UserRole $role) {
        $this->actingAs(userWithRole($role))
            ->get(route('patients.show', ['patient' => $this->patient, 'tab' => 'intake']))
            ->assertInertia(fn (Assert $page) => $page->where('intake', null)->where('can.viewAssessments', false));
    })->with([
        'clinic admin' => UserRole::ClinicAdmin,
        'super admin' => UserRole::SuperAdmin,
    ]);

    test('recording through the assessment is audited by field name, never by value', function () {
        $form = PatientIntakeForm::factory()->for($this->patient)->completed()->create();

        $this->actingAs($this->doctor)->put(route('intake-forms.clinical', $form), [
            'functional' => ['chair_stand_reps' => '14', 'walk_6min_m' => '520'],
            'clinical' => ['score_notes' => 'Knee pain on the walk'],
        ]);

        expect(auditEntries(AuditEvent::AssessmentRecorded)->sole()->metadata)->toBe([
            'patient_id' => $this->patient->id,
            'kind' => 'functional',
            'via' => 'clinic',
            'fields' => ['chair_stand_reps', 'walk_6min_m'],
        ])
            ->and(json_encode(AuditLog::query()->toBase()->get()))->not->toContain('520')->not->toContain('Knee');
    });
});

describe('records', function () {
    test('entries are never changed or deleted', function () {
        $entry = FunctionalAssessment::factory()->for($this->patient)->create();

        expect(fn () => $entry->update(['notes' => 'x']))->toThrow(LogicException::class)
            ->and(fn () => $entry->delete())->toThrow(MedicalRecordRetentionException::class);
    });

    test('an entry can only hold measurements of its own kind', function () {
        FunctionalAssessment::factory()->for($this->patient)->create(['kind' => AssessmentKind::AtHome, 'measurements' => ['grip_left_kg' => 30]]);
    })->throws(InvalidArgumentException::class);
});

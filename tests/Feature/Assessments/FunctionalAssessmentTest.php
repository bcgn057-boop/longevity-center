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

describe('patients', function () {
    test('see their functional assessment history, read-only and without who recorded it', function () {
        FunctionalAssessment::factory()->for($this->patient)->create(['measured_on' => '2026-10-10']);
        FunctionalAssessment::factory()->for($this->patient)->functional()->create(['measured_on' => '2026-10-12', 'recorded_by' => $this->doctor->id]);

        $this->actingAs($this->account)
            ->get(route('my-measurements.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('assessments/Mine')
                ->missing('forms')
                ->has('history', 2)
                ->where('history.0.kind', 'functional')
                ->where('history.0.recorded_by', null)
                ->where('latest', fn ($latest) => collect($latest)->pluck('field')->contains('grip_left_kg') && collect($latest)->pluck('field')->contains('bmi')));

        expect(auditEntries(AuditEvent::AssessmentsViewed)->sole()->metadata)->toBe(['context' => 'self', 'results' => 2]);
    });

    test('record their own measurements, grip strength included, stored encrypted', function () {
        $this->actingAs($this->account)
            ->post(route('my-measurements.store'), ['height_cm' => '172.4', 'weight_kg' => '70', 'grip_left_kg' => '28.5', 'grip_right_kg' => '31', 'notes' => 'After a run'])
            ->assertRedirect(route('my-measurements.index'))
            ->assertSessionHasNoErrors();

        $entry = FunctionalAssessment::sole();

        expect($entry)
            ->kind->toBe(AssessmentKind::Functional)
            ->recorded_via->toBe('portal')
            ->and($entry->measurements)->toEqual(['height_cm' => 172.4, 'weight_kg' => 70, 'grip_left_kg' => 28.5, 'grip_right_kg' => 31.0])
            ->and(DB::table('functional_assessments')->value('measurements'))->not->toContain('172')
            ->and(DB::table('functional_assessments')->value('notes'))->not->toContain('run');
    });

    test('cannot enter scores, and implausible or empty entries are rejected', function (array $input, string $field) {
        $this->actingAs($this->account)->post(route('my-measurements.store'), $input)->assertSessionHasErrors($field);

        expect(FunctionalAssessment::count())->toBe(0);
    })->with([
        'nothing entered' => [['notes' => 'x'], 'measurements'],
        'height in metres' => [['height_cm' => '1.72'], 'height_cm'],
        'only one blood pressure number' => [['systolic_bp' => '120'], 'systolic_bp'],
        'blood pressure upside down' => [['systolic_bp' => '80', 'diastolic_bp' => '120'], 'systolic_bp'],
    ]);

    test('a score sent anyway is ignored', function () {
        $this->actingAs($this->account)->post(route('my-measurements.store'), ['weight_kg' => '70', 'risk_score' => '5']);

        expect(FunctionalAssessment::sole()->measurements)->toEqual(['weight_kg' => 70]);
    });

    test('one save from before the forms were merged shows as a single history entry with its time', function () {
        $at = now()->subDay();
        FunctionalAssessment::factory()->for($this->patient)->create(['created_at' => $at, 'recorded_by' => $this->doctor->id, 'recorded_via' => 'clinic']);
        FunctionalAssessment::factory()->for($this->patient)->atCenter()->create(['created_at' => $at, 'recorded_by' => $this->doctor->id]);

        $this->actingAs($this->doctor)
            ->get(route('patients.assessments.show', $this->patient))
            ->assertInertia(fn (Assert $page) => $page
                ->has('history', 1)
                ->where('history.0.kind_label', 'Functional assessment and scoring')
                ->where('history.0.recorded_at', $at->copy()->setTimezone(config('clinic.timezone'))->format('j M Y, H:i'))
                ->where('history.0.bmi', 23.8)
                ->where('history.0.values', fn ($values) => collect($values)->pluck('label')->contains('Grip strength, left hand')
                    && collect($values)->pluck('label')->contains('Height')));
    });

    test('an unlinked account sees a notice', function () {
        $this->actingAs(userWithRole(UserRole::Patient));

        $this->get(route('my-measurements.index'))->assertInertia(fn (Assert $page) => $page->where('linked', false));
    });
});

describe('clinicians', function () {
    test('see the history with who recorded it', function (UserRole $role) {
        $clinician = userWithRole($role);
        FunctionalAssessment::factory()->for($this->patient)->functional()->create(['recorded_by' => $clinician->id]);

        $this->actingAs($clinician)
            ->get(route('patients.assessments.show', $this->patient))
            ->assertInertia(fn (Assert $page) => $page
                ->component('assessments/Patient')
                ->missing('forms')
                ->where('history.0.recorded_by', $clinician->name)
                ->where('history.0.values.0.group', 'Body measurements'));
    })->with(['doctor' => UserRole::Doctor, 'practitioner' => UserRole::Practitioner]);

    test('everyone else is refused the clinical page', function (UserRole $role) {
        $this->actingAs(userWithRole($role));

        $this->get(route('patients.assessments.show', $this->patient))->assertForbidden();
    })->with([
        'lab staff' => UserRole::LabStaff,
        'clinic admin' => UserRole::ClinicAdmin,
        'super admin' => UserRole::SuperAdmin,
        'compliance officer' => UserRole::ComplianceOfficer,
    ]);

    test('recording through the assessment is audited by field name, never by value', function () {
        $form = PatientIntakeForm::factory()->for($this->patient)->completed()->create();

        $this->actingAs($this->doctor)->put(route('intake-forms.clinical', $form), ['clinical' => [
            'grip_left_kg' => '31.5', 'grip_right_kg' => '34', 'score_notes' => 'Knee pain on the walk',
        ]]);

        expect(auditEntries(AuditEvent::AssessmentRecorded)->sole()->metadata)->toBe([
            'patient_id' => $this->patient->id,
            'kind' => 'functional',
            'via' => 'clinic',
            'fields' => ['grip_left_kg', 'grip_right_kg'],
        ])
            ->and(json_encode(AuditLog::query()->toBase()->get()))->not->toContain('31.5')->not->toContain('Knee');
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

    test('the patient record links clinicians to measurements', function () {
        $this->actingAs($this->doctor)
            ->get(route('patients.show', $this->patient))
            ->assertInertia(fn (Assert $page) => $page->where('can.viewAssessments', true));
    });
});

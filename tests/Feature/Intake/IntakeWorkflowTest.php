<?php

use App\Enums\AssessmentKind;
use App\Enums\AuditEvent;
use App\Enums\IntakeStatus;
use App\Enums\UserRole;
use App\Exceptions\MedicalRecordRetentionException;
use App\Http\Middleware\HandleInertiaRequests;
use App\Intake\IntakeSchema;
use App\Models\AuditLog;
use App\Models\FunctionalAssessment;
use App\Models\Patient;
use App\Models\PatientIntakeForm;
use App\Notifications\IntakeFormRequestedNotification;
use App\Reminders\NotificationPresenter;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-10-22 10:00:00', 'UTC'));
    Notification::fake();
    $this->account = userWithRole(UserRole::Patient);
    $this->patient = Patient::factory()->withAccount($this->account)->create();
    $this->doctor = userWithRole(UserRole::Doctor);
});

/**
 * Send the form as the doctor and return the token from the emailed link.
 */
function sendIntake(): string
{
    test()->actingAs(test()->doctor)->post(route('patients.intake.send', test()->patient))->assertSessionHasNoErrors();

    $token = null;
    Notification::assertSentTo(test()->patient, IntakeFormRequestedNotification::class, function ($notification) use (&$token) {
        $token = $notification->token;

        return true;
    });

    return (string) $token;
}

/**
 * @return array<string, mixed>
 */
function intakeAnswers(): array
{
    return [
        'demographics' => ['occupation' => 'Teacher', 'primary_physician' => 'Dr Hopper', 'emergency_name' => 'Sam Lovelace', 'secret' => 'dropped'],
        'conditions' => [
            'high_blood_pressure' => ['present' => true, 'age_at_diagnosis' => '48', 'medications' => 'Amlodipine'],
            'cancer' => ['present' => false],
            'other' => 'Migraine',
        ],
        'medications' => [
            ['category' => 'supplement', 'name' => 'Vitamin D3', 'dose' => '2000 IU', 'frequency' => 'Daily'],
            [],
        ],
        'substances' => ['alcohol' => ['present' => true, 'frequency' => 'Weekends']],
        'lifestyle' => ['sleep_duration' => '7_9', 'activity_level' => '150_plus', 'stress' => 'moderate', 'diet_fibre' => 'low'],
        'family_history' => ['alzheimers_parkinsons' => ['present' => true, 'relatives' => 'Mother']],
        'womens_health' => ['menopausal_status' => 'peri', 'children' => '0', 'hysterectomy' => 'ovaries_removed'],
        'functional' => ['height_cm' => '170', 'weight_kg' => '72.25', 'waist_cm' => '85', 'systolic_bp' => '124', 'diastolic_bp' => '80', 'chair_stand_reps' => '14'],
    ];
}

describe('sending', function () {
    test('a doctor sends the form, which emails a link whose token is stored only as a hash', function () {
        $token = sendIntake();
        $form = PatientIntakeForm::sole();

        expect($form->status)->toBe(IntakeStatus::SentToPatient)
            ->and($form->doctor_id)->toBe($this->doctor->id)
            ->and($form->token_hash)->toBe(hash('sha256', $token))
            ->and($form->token_expires_at->toDateString())->toBe('2026-11-05')
            ->and(strlen($token))->toBe(48)
            ->and(json_encode(DB::table('patient_intake_forms')->get()))->not->toContain($token)
            ->and(auditEntries(AuditEvent::IntakeSent)->sole()->user_id)->toBe($this->doctor->id);
    });

    test('a patient without a portal account cannot be sent the form', function () {
        $patient = Patient::factory()->create();

        $this->actingAs($this->doctor)->post(route('patients.intake.send', $patient))->assertSessionHasErrors('intake');
        expect(PatientIntakeForm::count())->toBe(0);
    });

    test('resending gives a new link and the old one stops working', function () {
        $old = sendIntake();
        Notification::fake();
        // The delivery log ignores a repeat within the same moment.
        $this->travel(1)->minutes();
        $new = sendIntake();

        expect(PatientIntakeForm::count())->toBe(1)
            ->and($new)->not->toBe($old);

        $this->actingAs($this->account)->get(route('intake.open', $old))->assertRedirect(route('my-intake.index'));
        $this->get(route('intake.open', $new))->assertRedirect(route('my-intake.show', PatientIntakeForm::sole()));
    });

    test('only doctors and practitioners send, start or fill in forms', function ($role) {
        $form = PatientIntakeForm::factory()->for($this->patient)->create();
        $this->actingAs(userWithRole($role));

        $this->post(route('patients.intake.send', $this->patient))->assertForbidden();
        $this->post(route('patients.intake.start', $this->patient))->assertForbidden();
        $this->get(route('intake-forms.edit', $form))->assertForbidden();
        $this->put(route('intake-forms.clinical', $form), ['clinical' => ['risk_score' => 10]])->assertForbidden();
    })->with([
        'clinic admin' => UserRole::ClinicAdmin,
        'super admin' => UserRole::SuperAdmin,
        'lab staff' => UserRole::LabStaff,
        'compliance officer' => UserRole::ComplianceOfficer,
        'patient' => UserRole::Patient,
    ]);
});

describe('the patient', function () {
    test('must sign in before the link opens', function () {
        $token = sendIntake();
        auth()->logout();

        $this->get(route('intake.open', $token))->assertRedirect(route('login'));
    });

    test('a link opened by someone else, or out of date, opens nothing', function () {
        $token = sendIntake();

        $this->actingAs(userWithRole(UserRole::Patient))->get(route('intake.open', $token))->assertRedirect(route('my-intake.index'));

        $this->travel(15)->days();
        $this->actingAs($this->account)->get(route('intake.open', $token))->assertRedirect(route('my-intake.index'));
    });

    test('saves progress, with answers cleaned and encrypted', function () {
        sendIntake();
        $form = PatientIntakeForm::sole();

        $this->actingAs($this->account)->put(route('my-intake.update', $form->id), intakeAnswers())->assertSessionHasNoErrors();

        $form->refresh();

        expect($form->status)->toBe(IntakeStatus::SentToPatient)
            ->and($form->demographics)->toBe(['occupation' => 'Teacher', 'primary_physician' => 'Dr Hopper', 'emergency_name' => 'Sam Lovelace'])
            ->and($form->conditions)->toBe(['high_blood_pressure' => ['present' => true, 'age_at_diagnosis' => 48, 'medications' => 'Amlodipine'], 'other' => 'Migraine'])
            ->and($form->medications)->toBe([['category' => 'supplement', 'name' => 'Vitamin D3', 'dose' => '2000 IU', 'frequency' => 'Daily']])
            ->and($form->substances)->toBe(['alcohol' => ['present' => true, 'frequency' => 'Weekends']])
            ->and($form->lifestyle)->toBe(['activity_level' => '150_plus', 'sleep_duration' => '7_9', 'stress' => 'moderate', 'diet_fibre' => 'low'])
            ->and($form->womens_health)->toBe(['menopausal_status' => 'peri', 'children' => 0, 'hysterectomy' => 'ovaries_removed'])
            ->and($form->functional)->toEqual(['height_cm' => 170, 'weight_kg' => 72.3, 'waist_cm' => 85, 'systolic_bp' => 124, 'diastolic_bp' => 80, 'chair_stand_reps' => 14])
            ->and(json_encode(DB::table('patient_intake_forms')->get()))->not->toContain('Amlodipine')->not->toContain('Teacher');
    });

    test('submits the form, after which it is read-only and the link is spent', function () {
        $token = sendIntake();
        $form = PatientIntakeForm::sole();
        $this->actingAs($this->account);

        $this->post(route('my-intake.submit', $form->id), intakeAnswers())->assertRedirect(route('my-intake.show', $form->id));

        expect($form->fresh())
            ->status->toBe(IntakeStatus::Completed)
            ->submitted_by->toBe($this->account->id)
            ->token_hash->toBeNull();

        $entry = FunctionalAssessment::sole();
        expect($entry->recorded_via)->toBe('portal')
            ->and($entry->measurements)->toEqual(['height_cm' => 170, 'weight_kg' => 72.3, 'waist_cm' => 85, 'systolic_bp' => 124, 'diastolic_bp' => 80, 'chair_stand_reps' => 14]);

        $this->put(route('my-intake.update', $form->id), intakeAnswers())->assertStatus(409);
        $this->get(route('intake.open', $token))->assertRedirect(route('my-intake.index'));
        $this->get(route('my-intake.show', $form->id))
            ->assertInertia(fn (Assert $page) => $page->component('intake/Fill')->where('editable', false)->where('form.answers.lifestyle.stress', 'moderate'));
    });

    test('starts their own intake & assessment without waiting to be sent one, and only one at a time', function () {
        $this->actingAs($this->account)->post(route('my-intake.start'))
            ->assertRedirect(route('my-intake.show', PatientIntakeForm::sole()));
        $this->post(route('my-intake.start'));

        $form = PatientIntakeForm::sole();
        expect($form->status)->toBe(IntakeStatus::SentToPatient)->and($form->token_hash)->toBeNull();

        $this->put(route('my-intake.update', $form->id), intakeAnswers())->assertSessionHasNoErrors();
        expect($form->fresh()->lifestyle)->toMatchArray(['stress' => 'moderate']);
    });

    test('an account that is not linked to a patient cannot start one', function () {
        $this->actingAs(userWithRole(UserRole::Patient))->post(route('my-intake.start'))->assertNotFound();
    });

    test('a score entered by the clinic before submitting is not copied into the patient\'s own entry', function () {
        sendIntake();
        $form = PatientIntakeForm::sole();
        $this->actingAs($this->doctor)->put(route('intake-forms.clinical', $form), ['clinical' => ['risk_score' => '30']]);
        $this->actingAs($this->account)->post(route('my-intake.submit', $form->id), intakeAnswers())->assertSessionHasNoErrors();

        expect(FunctionalAssessment::where('recorded_via', 'portal')->sole()->measurements)->not->toHaveKey('risk_score');
    });

    test('invalid answers are rejected', function (array $answers, string $field) {
        sendIntake();

        $this->actingAs($this->account)
            ->put(route('my-intake.update', PatientIntakeForm::sole()->id), $answers)
            ->assertSessionHasErrors($field);
    })->with([
        'unknown choice' => [['lifestyle' => ['stress' => 'extreme']], 'lifestyle.stress'],
        'unknown sleep band' => [['lifestyle' => ['sleep_duration' => '30']], 'lifestyle.sleep_duration'],
        'impossible height' => [['functional' => ['height_cm' => '10']], 'functional.height_cm'],
        'only one blood pressure number' => [['functional' => ['systolic_bp' => '120']], 'functional.systolic_bp'],
        'blood pressure upside down' => [['functional' => ['systolic_bp' => '80', 'diastolic_bp' => '120']], 'functional.systolic_bp'],
        'impossible age' => [['conditions' => ['cancer' => ['age_at_diagnosis' => '200']]], 'conditions.cancer.age_at_diagnosis'],
    ]);

    test('cannot see or change another patient\'s form', function () {
        $other = PatientIntakeForm::factory()->for(Patient::factory()->withAccount())->create(['status' => IntakeStatus::SentToPatient]);
        $this->actingAs($this->account);

        $this->get(route('my-intake.show', $other->id))->assertNotFound();
        $this->put(route('my-intake.update', $other->id), intakeAnswers())->assertNotFound();
        $this->post(route('my-intake.submit', $other->id), intakeAnswers())->assertNotFound();
    });

    test('lists their questionnaires and is told in the inbox', function () {
        sendIntake();

        $this->actingAs($this->account)
            ->get(route('my-intake.index'))
            ->assertInertia(fn (Assert $page) => $page->component('intake/Mine')->where('forms.0.status', 'sent_to_patient'));

        $notification = new DatabaseNotification([
            'id' => (string) Str::uuid(),
            'type' => 'intake.requested',
            'data' => ['intake_form_id' => PatientIntakeForm::sole()->id],
        ]);

        expect(app(NotificationPresenter::class)->present($notification, $this->account)['url'])
            ->toBe(route('my-intake.show', PatientIntakeForm::sole()));
    });
});

describe('the clinic', function () {
    test('fills the form in with the patient and completes it', function () {
        $this->actingAs($this->doctor)->post(route('patients.intake.start', $this->patient))
            ->assertRedirect(route('patients.show', ['patient' => $this->patient, 'tab' => 'intake']));

        $form = PatientIntakeForm::sole();
        expect($form->status)->toBe(IntakeStatus::Draft);

        $this->get(route('intake-forms.edit', $form))->assertInertia(fn (Assert $page) => $page->where('mode', 'clinician')->where('editable', true));
        $this->post(route('intake-forms.complete', $form), intakeAnswers())->assertRedirect(route('patients.show', ['patient' => $this->patient, 'tab' => 'intake']));

        expect($form->fresh()->status)->toBe(IntakeStatus::Completed)
            ->and($form->fresh()->submitted_by)->toBe($this->doctor->id);
    });

    test('records the functional assessment and scoring, which also go into the measurement history', function () {
        $form = PatientIntakeForm::factory()->for($this->patient)->completed()->create([
            'family_history' => ['cancer' => ['present' => true, 'relatives' => 'Grandmother']],
        ]);

        $this->actingAs($this->doctor)
            ->put(route('intake-forms.clinical', $form), [
                'functional' => [
                    'height_cm' => '170', 'weight_kg' => '72.25', 'waist_cm' => '85',
                    'systolic_bp' => '124', 'diastolic_bp' => '80', 'chair_stand_reps' => '14', 'walk_6min_m' => '520',
                ],
                'clinical' => [
                    'hba1c' => '5.4', 'dhea_cortisol_ratio' => '0.05', 'brain_fog' => 'mild', 'lp_a_apob' => '30 / 80',
                    'metabolic_score' => '62', 'risk_score' => '30', 'score_notes' => 'Borderline metabolic',
                ],
            ])
            ->assertSessionHasNoErrors();

        $assessments = FunctionalAssessment::orderBy('id')->get();
        $fresh = $form->fresh();

        expect($fresh->functional)->toMatchArray(['height_cm' => 170.0, 'chair_stand_reps' => 14])
            ->and($fresh->clinical)->toMatchArray(['hba1c' => 5.4, 'dhea_cortisol_ratio' => 0.05, 'brain_fog' => 'mild', 'metabolic_score' => 62, 'score_notes' => 'Borderline metabolic'])
            ->and(IntakeSchema::derived($fresh->functional, $fresh->family_history, $fresh->conditions))
            ->toBe(['bmi' => 25.0, 'waist_to_height' => 0.5, 'family_history' => true, 'personal_history' => true])
            ->and($assessments->pluck('kind')->all())->toBe([AssessmentKind::Functional])
            ->and($assessments->pluck('recorded_via')->unique()->all())->toBe(['clinic'])
            ->and($assessments[0]->measurements)->toMatchArray(['walk_6min_m' => 520, 'metabolic_score' => 62, 'risk_score' => 30])
            ->and($assessments[0]->notes)->toBe('Borderline metabolic');
    });

    test('blood pressure must be a pair with the systolic higher', function () {
        $form = PatientIntakeForm::factory()->for($this->patient)->create();

        $this->actingAs($this->doctor)
            ->put(route('intake-forms.clinical', $form), ['functional' => ['systolic_bp' => '80', 'diastolic_bp' => '90']])
            ->assertSessionHasErrors('functional.systolic_bp');

        expect(FunctionalAssessment::count())->toBe(0);
    });

    test('lets a patient see their own goals and progress, but not change them', function () {
        $goal = $this->patient->trackedGoals()->create(['title' => 'Sleep better', 'started_on' => '2026-10-22']);
        $goal->forceFill(['progress' => 30])->save();
        $goal->checkins()->create(['progress' => 30, 'note' => 'Earlier nights']);
        $other = Patient::factory()->create();
        $other->trackedGoals()->create(['title' => 'Private', 'started_on' => '2026-10-22']);

        $this->actingAs($this->account)->get(route('my-goals.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('goals/Mine')
                ->where('linked', true)
                ->has('goals', 1)
                ->where('goals.0.title', 'Sleep better')
                ->where('goals.0.progress', 30)
                ->where('goals.0.checkins.0.note', 'Earlier nights'));

        // No way to write from the patient side, and staff have no portal.
        expect(Route::has('my-goals.store'))->toBeFalse()
            ->and(Route::has('my-goals.update'))->toBeFalse()
            ->and(Route::has('my-goals.checkin'))->toBeFalse();
        $this->post(route('patients.goals.store', $this->patient), ['title' => 'x'])->assertForbidden();
        $this->actingAs($this->doctor)->get(route('my-goals.index'))->assertForbidden();
    });

    test('feeds the body map with each measurement\'s latest value, status and history', function () {
        FunctionalAssessment::factory()->for($this->patient)->functional()->create([
            'measured_on' => '2026-09-01',
            'measurements' => ['height_cm' => 170.0, 'weight_kg' => 80.0, 'systolic_bp' => 135, 'diastolic_bp' => 88, 'waist_cm' => 100.0, 'grip_left_kg' => 22.0, 'metabolic_score' => 60],
        ]);
        FunctionalAssessment::factory()->for($this->patient)->functional()->create([
            'measured_on' => '2026-10-20',
            'measurements' => ['height_cm' => 170.0, 'weight_kg' => 75.0, 'systolic_bp' => 118, 'diastolic_bp' => 76, 'metabolic_score' => 72],
        ]);

        $this->actingAs($this->doctor)
            ->get(route('patients.show', ['patient' => $this->patient, 'tab' => 'body-map']))
            ->assertInertia(function (Assert $page) {
                $metrics = collect($page->toArray()['props']['bodyMap'])->keyBy('key');

                expect($metrics['weight_kg']['value'])->toEqual(75)
                    ->and($metrics['weight_kg']['series'])->toHaveCount(2)
                    ->and($metrics['weight_kg']['series'][0])->toEqual(['date' => '2026-09-01', 'value' => 80])
                    ->and($metrics['systolic_bp']['status']['text'])->toBe('Normal')
                    ->and($metrics['diastolic_bp']['status']['text'])->toBe('Normal')
                    ->and($metrics['bmi']['value'])->toEqual(26)
                    ->and($metrics['bmi']['status']['text'])->toBe('Overweight')
                    ->and($metrics['waist_cm']['status']['text'])->toBe('Increased risk')
                    ->and($metrics['grip_left_kg']['series'])->toHaveCount(1)
                    ->and($metrics['metabolic_score']['group'])->toBe('Scores')
                    ->and($metrics['metabolic_score']['series'])->toHaveCount(2)
                    ->and($metrics['metabolic_score']['value'])->toEqual(72);
            });

        expect(AuditLog::query()->where('event', AuditEvent::AssessmentsViewed)->exists())->toBeTrue();

        $this->actingAs(userWithRole(UserRole::ClinicAdmin))
            ->get(route('patients.show', ['patient' => $this->patient, 'tab' => 'body-map']))
            ->assertInertia(fn (Assert $page) => $page->where('bodyMap', null));
    });

    test('sets, tracks and achieves a goal, visible only to doctors and practitioners', function () {
        $this->actingAs($this->doctor)
            ->post(route('patients.goals.store', $this->patient), [
                'title' => 'Lose weight',
                'notes' => 'Aim for steady loss',
                'target_date' => '2027-01-31',
            ])
            ->assertRedirect(route('patients.show', ['patient' => $this->patient, 'tab' => 'goals']));

        $goal = $this->patient->trackedGoals()->firstOrFail();

        expect($goal->title)->toBe('Lose weight')
            ->and($goal->started_on->toDateString())->toBe('2026-10-22')
            ->and($goal->target_date->toDateString())->toBe('2027-01-31')
            ->and($goal->progress)->toBe(0)
            ->and(json_encode(DB::table('patient_goals')->get()))->not->toContain('steady loss')
            ->and(json_encode(AuditLog::query()->toBase()->get()))->not->toContain('steady loss');

        $this->post(route('patients.goals.checkin', [$this->patient, $goal]), ['progress' => 40, 'note' => 'Down 2 kg'])
            ->assertSessionHasNoErrors();

        expect($goal->fresh()->progress)->toBe(40)
            ->and(json_encode(DB::table('patient_goal_checkins')->get()))->not->toContain('Down 2 kg');

        $this->get(route('patients.show', ['patient' => $this->patient, 'tab' => 'goals']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('goals.0.title', 'Lose weight')
                ->where('goals.0.progress', 40)
                ->where('goals.0.registered_on', '2026-10-22')
                ->where('goals.0.checkins.0.note', 'Down 2 kg'));

        $this->post(route('patients.goals.checkin', [$this->patient, $goal]), ['progress' => 100])->assertSessionHasNoErrors();

        expect($goal->fresh())
            ->status->value->toBe('achieved')
            ->achieved_on->toDateString()->toBe('2026-10-22');

        $this->put(route('patients.goals.update', [$this->patient, $goal]), [
            'title' => 'Lose weight', 'status' => 'active', 'progress' => 80, 'target_date' => '2026-01-01',
        ])->assertSessionHasErrors('target_date');

        $this->actingAs(userWithRole(UserRole::ClinicAdmin))
            ->get(route('patients.show', $this->patient))
            ->assertInertia(fn (Assert $page) => $page->where('goals', null));

        $this->post(route('patients.goals.store', $this->patient), ['title' => 'x'])->assertForbidden();
        $this->actingAs($this->account)->post(route('patients.goals.store', $this->patient), ['title' => 'x'])->assertForbidden();
    });
});

describe('the patient workspace', function () {
    test('shows the tabs the user can use, with the intake tab loaded only when it opens', function () {
        PatientIntakeForm::factory()->for($this->patient)->completed()->create();
        $this->actingAs($this->doctor);

        $this->get(route('patients.show', $this->patient))
            ->assertInertia(fn (Assert $page) => $page
                ->where('tab', 'overview')
                ->missing('intake')
                ->where('can.manageIntake', true));

        $this->get(route('patients.show', ['patient' => $this->patient, 'tab' => 'intake']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('tab', 'intake')
                ->where('intake.intake.current.status', 'completed')
                ->where('intake.intake.current.answers.lifestyle.stress', 'moderate')
                ->has('intake.intake.schema.clinical')
                ->where('intake.intake.hasPortalAccount', true));
    });

    test('opening the intake tab is audited on its own, without recording another record view', function () {
        PatientIntakeForm::factory()->for($this->patient)->completed()->create();
        $this->actingAs($this->doctor);

        $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Component' => 'patients/Show',
            'X-Inertia-Partial-Data' => 'intake',
        ])->get(route('patients.show', ['patient' => $this->patient, 'tab' => 'intake']))
            ->assertOk()
            ->assertJsonPath('props.intake.intake.current.status', 'completed')
            ->assertJsonMissingPath('props.patient');

        expect(auditEntries(AuditEvent::PatientViewed))->toHaveCount(0)
            ->and(auditEntries(AuditEvent::IntakeViewed))->toHaveCount(1)
            ->and(auditEntries(AuditEvent::AssessmentsViewed))->toHaveCount(1);
    });

    test('non-clinical staff get no intake tab', function () {
        $this->actingAs(userWithRole(UserRole::ClinicAdmin))
            ->get(route('patients.show', ['patient' => $this->patient, 'tab' => 'intake']))
            ->assertInertia(fn (Assert $page) => $page->where('intake', null)->where('can.manageIntake', false));
    });

    test('the audit log never holds an answer', function () {
        sendIntake();
        $form = PatientIntakeForm::sole();
        $this->actingAs($this->account)->post(route('my-intake.submit', $form->id), intakeAnswers());
        $this->actingAs($this->doctor)->put(route('intake-forms.clinical', $form), ['clinical' => ['risk_score' => '30', 'score_notes' => 'Borderline metabolic']]);

        expect(auditEntries(AuditEvent::IntakeAnswered)->first()->metadata['sections'])->toContain('conditions', 'lifestyle')
            ->and(json_encode(AuditLog::query()->toBase()->get()))
            ->not->toContain('Amlodipine')->not->toContain('Borderline')->not->toContain('Teacher');
    });
});

test('intake forms are never deleted', function () {
    PatientIntakeForm::factory()->create()->delete();
})->throws(MedicalRecordRetentionException::class);

test('the assessments tab loads the same data as the intake tab', function () {
    PatientIntakeForm::factory()->for($this->patient)->completed()->create();

    $this->actingAs($this->doctor)
        ->get(route('patients.show', ['patient' => $this->patient, 'tab' => 'assessment']))
        ->assertInertia(fn (Assert $page) => $page->where('tab', 'assessment')->where('intake.intake.current.status', 'completed'));
});

describe('shared contact details', function () {
    test('the intake form and the patient record stay in step', function () {
        $this->patient->emergencyContacts()->delete();
        sendIntake();
        $form = PatientIntakeForm::sole();

        $answers = intakeAnswers();
        $answers['demographics'] = ['phone' => '+919876543210', 'emergency_name' => 'Sam Lovelace', 'emergency_relationship' => 'spouse', 'emergency_phone' => '+919848483295'];
        $this->actingAs($this->account)->put(route('my-intake.update', $form->id), $answers)->assertSessionHasNoErrors();

        $contact = $this->patient->refresh()->emergencyContacts()->sole();
        expect($this->patient->phone)->toBe('+919876543210')
            ->and([$contact->name, $contact->relationship, $contact->phone])->toBe(['Sam Lovelace', 'spouse', '+919848483295']);

        $this->actingAs($this->doctor)->put(route('patients.update', $this->patient), [
            'first_name' => $this->patient->first_name, 'last_name' => $this->patient->last_name,
            'sex' => $this->patient->sex->value, 'date_of_birth' => (string) $this->patient->date_of_birth,
            'phone' => '+919000000001',
            'emergency_contacts' => [['name' => 'Ann Lovelace', 'relationship' => 'parent', 'phone' => '+919000000002']],
        ])->assertSessionHasNoErrors();

        expect($form->refresh()->demographics)->toMatchArray([
            'phone' => '+919000000001', 'emergency_name' => 'Ann Lovelace',
            'emergency_relationship' => 'parent', 'emergency_phone' => '+919000000002',
        ]);
    });
});

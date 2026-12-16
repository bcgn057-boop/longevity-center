<?php

use App\Assessments\BodyMapPresenter;
use App\Enums\Sex;
use App\Models\FunctionalAssessment;
use App\Models\Patient;

/**
 * @param  array<string, int|float>  $measurements
 * @return array<string, array<string, mixed>>
 */
function bodyMapFor(Patient $patient, array $measurements): array
{
    FunctionalAssessment::factory()->for($patient)->functional()->create(['measured_on' => '2026-12-01', 'measurements' => $measurements]);

    return collect(BodyMapPresenter::metrics($patient->assessments()->get(), $patient))->keyBy('key')->all();
}

test('grip strength is read against the low-strength cut-offs for the patient\'s sex', function () {
    $man = Patient::factory()->create(['sex' => Sex::Male, 'date_of_birth' => '1980-01-01']);
    $woman = Patient::factory()->create(['sex' => Sex::Female, 'date_of_birth' => '1980-01-01']);

    expect(bodyMapFor($man, ['grip_left_kg' => 26, 'grip_right_kg' => 30])['grip_left_kg']['status'])->toMatchArray(['tone' => 'bad'])
        ->and(bodyMapFor($man, ['grip_left_kg' => 26, 'grip_right_kg' => 30])['grip_right_kg']['status'])->toMatchArray(['tone' => 'good']);

    // 20 kg is low for a man but normal for a woman.
    expect(bodyMapFor($woman, ['grip_left_kg' => 20])['grip_left_kg']['status'])->toMatchArray(['tone' => 'good']);
});

test('the chair stand is read against age norms from 60, and not before', function () {
    $young = Patient::factory()->create(['sex' => Sex::Male, 'date_of_birth' => '1990-01-01']);
    $older = Patient::factory()->create(['sex' => Sex::Male, 'date_of_birth' => '1960-01-01']);

    expect(bodyMapFor($young, ['chair_stand_reps' => 5])['chair_stand_reps']['status'])->toBeNull()
        // 66 years old: fewer than 12 stands is below average for a man.
        ->and(bodyMapFor($older, ['chair_stand_reps' => 10])['chair_stand_reps']['status'])->toMatchArray(['tone' => 'warn'])
        ->and(bodyMapFor(Patient::factory()->create(['sex' => Sex::Male, 'date_of_birth' => '1960-01-01']), ['chair_stand_reps' => 14])['chair_stand_reps']['status'])->toMatchArray(['tone' => 'good']);
});

test('the 6-minute walk is read against the predicted distance for the patient', function () {
    // Man, 50, 175 cm, 80 kg: predicted 7.57*175 - 5.02*50 - 1.76*80 - 309 = 625 m; lower limit 472 m.
    $man = fn () => Patient::factory()->create(['sex' => Sex::Male, 'date_of_birth' => '1976-06-01']);
    $base = ['height_cm' => 175, 'weight_kg' => 80];

    expect(bodyMapFor($man(), [...$base, 'walk_6min_m' => 560])['walk_6min_m']['status'])->toMatchArray(['tone' => 'good'])
        ->and(bodyMapFor($man(), [...$base, 'walk_6min_m' => 400])['walk_6min_m']['status'])->toMatchArray(['tone' => 'warn']);
});

test('without a recorded sex of female or male there is no status to give', function () {
    $patient = Patient::factory()->create(['sex' => Sex::Unknown, 'date_of_birth' => '1980-01-01']);

    expect(bodyMapFor($patient, ['grip_left_kg' => 5])['grip_left_kg']['status'])->toBeNull();
});

test('each measurement carries the range worth aiming for, from the patient\'s own height, sex and age', function () {
    // Man, 50 (born mid-1976), 190 cm, 85 kg.
    $man = Patient::factory()->create(['sex' => Sex::Male, 'date_of_birth' => '1976-06-01']);
    $metrics = bodyMapFor($man, ['height_cm' => 190, 'weight_kg' => 85, 'waist_cm' => 100, 'systolic_bp' => 130, 'diastolic_bp' => 85, 'grip_left_kg' => 30, 'walk_6min_m' => 500]);

    expect($metrics['bmi']['ideal'])->toBe('18.5–24.9')
        // 18.5 and 24.9 times 1.9 squared.
        ->and($metrics['weight_kg']['ideal'])->toBe('67–90')
        ->and($metrics['waist_cm']['ideal'])->toBe('<95')
        ->and($metrics['systolic_bp']['ideal'])->toBe('<120')
        ->and($metrics['diastolic_bp']['ideal'])->toBe('<80')
        ->and($metrics['grip_left_kg']['ideal'])->toBe('≥27')
        // 7.57*190 - 5.02*50 - 1.76*85 - 309 - 153 = 575.7.
        ->and($metrics['walk_6min_m']['ideal'])->toBe('≥576')
        ->and($metrics['height_cm']['ideal'])->toBeNull();
});

test('a clinician can replace an ideal range for one patient and clear it again', function () {
    $patient = Patient::factory()->create(['sex' => Sex::Male, 'date_of_birth' => '1980-01-01']);
    $other = Patient::factory()->create(['sex' => Sex::Male, 'date_of_birth' => '1980-01-01']);
    $doctor = userWithRole(App\Enums\UserRole::Doctor);
    $measure = ['systolic_bp' => 125, 'diastolic_bp' => 82];
    bodyMapFor($patient, $measure);
    bodyMapFor($other, $measure);

    $this->actingAs($doctor)->put("/patients/{$patient->id}/ideal-ranges/systolic_bp", ['range' => '<130'])->assertRedirect();

    $ideal = fn (Patient $p) => collect(BodyMapPresenter::metrics($p->assessments()->get(), $p))->keyBy('key')['systolic_bp'];

    expect($ideal($patient)['ideal'])->toBe('<130')
        ->and($ideal($patient)['ideal_custom'])->toBeTrue()
        ->and($ideal($other)['ideal'])->toBe('<120');

    $this->actingAs($doctor)->put("/patients/{$patient->id}/ideal-ranges/systolic_bp", ['range' => ''])->assertRedirect();

    expect($ideal($patient)['ideal'])->toBe('<120')->and($ideal($patient)['ideal_custom'])->toBeFalse();
});

test('an ideal range must look like a number, a limit or a range, and only clinicians can set one', function () {
    $patient = Patient::factory()->create();
    $doctor = userWithRole(App\Enums\UserRole::Doctor);

    $this->actingAs($doctor)->put("/patients/{$patient->id}/ideal-ranges/bmi", ['range' => 'low'])->assertSessionHasErrors('range');
    $this->actingAs($doctor)->put("/patients/{$patient->id}/ideal-ranges/height_cm", ['range' => '170'])->assertNotFound();
    $this->actingAs(userWithRole(App\Enums\UserRole::Patient))->put("/patients/{$patient->id}/ideal-ranges/bmi", ['range' => '<25'])->assertForbidden();
});

test('every reading in the history carries its own status, and measurements link to the protocol items that bear on them', function () {
    $patient = Patient::factory()->create(['sex' => Sex::Male, 'date_of_birth' => '1980-01-01']);
    FunctionalAssessment::factory()->for($patient)->functional()->create(['measured_on' => '2026-11-01', 'measurements' => ['systolic_bp' => 150, 'height_cm' => 180]]);
    FunctionalAssessment::factory()->for($patient)->functional()->create(['measured_on' => '2026-12-01', 'measurements' => ['systolic_bp' => 115, 'height_cm' => 180]]);

    $rx = App\Models\Prescription::factory()->for($patient)->create(['starts_on' => '2026-01-01', 'ends_on' => null]);
    App\Models\ProtocolItem::factory()->for($rx)->create(['type' => App\Enums\ProtocolItemType::Exercise, 'name' => 'Zone 2 walking', 'dosage' => null]);

    $map = collect(BodyMapPresenter::metrics($patient->assessments()->get(), $patient))->keyBy('key');

    expect(collect($map['systolic_bp']['series'])->pluck('status.tone')->all())->toBe(['bad', 'good'])
        ->and($map['systolic_bp']['status']['tone'])->toBe('good')
        ->and($map['systolic_bp']['focus'][0]['items'])->toBe(['Zone 2 walking'])
        ->and($map['height_cm']['focus'])->toBe([]);

    FunctionalAssessment::factory()->for($patient)->functional()->create(['measured_on' => '2026-12-02', 'measurements' => ['grip_left_kg' => 30]]);
    $map = collect(BodyMapPresenter::metrics($patient->assessments()->get(), $patient))->keyBy('key');

    expect($map['grip_left_kg']['focus'][0])->toMatchArray(['type' => 'exercise', 'label' => 'Exercise plan', 'items' => ['Zone 2 walking']]);
});

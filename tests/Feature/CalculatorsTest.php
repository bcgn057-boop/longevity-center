<?php

use App\Enums\UserRole;
use App\Models\Biomarker;
use App\Models\LabReport;
use App\Models\LabResult;
use App\Models\Patient;

test('only doctors and practitioners open the calculators page', function () {
    $this->actingAs(userWithRole(UserRole::Doctor))->get(route('calculators.index'))->assertOk();
    $this->actingAs(userWithRole(UserRole::Practitioner))->get(route('calculators.index'))->assertOk();
    $this->actingAs(userWithRole(UserRole::Patient))->get(route('calculators.index'))->assertForbidden();
    $this->actingAs(userWithRole(UserRole::LabStaff))->get(route('calculators.index'))->assertForbidden();
});

test('the patient calculators tab starts from the newest current lab values', function () {
    $doctor = userWithRole(UserRole::Doctor);
    $patient = Patient::factory()->create();
    $glucose = Biomarker::factory()->create(['code' => 'glucose_fasting']);
    $old = LabReport::factory()->for($patient)->create(['collected_at' => '2026-01-10']);
    $new = LabReport::factory()->for($patient)->create(['collected_at' => '2026-06-10']);
    LabResult::factory()->create(['lab_report_id' => $old->id, 'biomarker_id' => $glucose->id, 'value' => '99', 'unit' => 'mg/dL']);
    LabResult::factory()->create(['lab_report_id' => $new->id, 'biomarker_id' => $glucose->id, 'value' => '88.0', 'unit' => 'mg/dL']);

    $inputs = $this->actingAs($doctor)->get(route('patients.show', [$patient, 'tab' => 'calculators']))
        ->assertOk()->viewData('page')['props']['calculatorInputs'];

    expect($inputs['glucose_fasting'])->toMatchArray(['value' => '88', 'unit' => 'mg/dL', 'date' => '10 Jun 2026']);
});

test('whole-number lab values keep their trailing zeros in the calculator inputs', function () {
    $doctor = userWithRole(UserRole::Doctor);
    $patient = Patient::factory()->create();
    $hdl = Biomarker::factory()->create(['code' => 'hdl_c']);
    $tc = Biomarker::factory()->create(['code' => 'total_cholesterol']);
    $report = LabReport::factory()->for($patient)->create(['collected_at' => '2026-06-10']);
    LabResult::factory()->create(['lab_report_id' => $report->id, 'biomarker_id' => $hdl->id, 'value' => '80', 'unit' => 'mg/dL']);
    LabResult::factory()->create(['lab_report_id' => $report->id, 'biomarker_id' => $tc->id, 'value' => '200', 'unit' => 'mg/dL']);

    $inputs = $this->actingAs($doctor)->get(route('patients.show', [$patient, 'tab' => 'calculators']))
        ->assertOk()->viewData('page')['props']['calculatorInputs'];

    expect($inputs['hdl_c']['value'])->toBe('80')
        ->and($inputs['total_cholesterol']['value'])->toBe('200');
});

test('every lab-fed calculator field gets its value, unit and the right biomarker', function () {
    $this->seed(Database\Seeders\BiomarkerSeeder::class);

    // The fields wired to a lab biomarker, read from the calculators themselves.
    preg_match_all("/units: \[(.*?)\][^}]*?code: '(\w+)'/", file_get_contents(base_path('resources/js/lib/calculators.ts')), $matches, PREG_SET_ORDER);
    expect($matches)->not->toBeEmpty();

    $doctor = userWithRole(UserRole::Doctor);
    $patient = Patient::factory()->create();
    $report = LabReport::factory()->for($patient)->create(['collected_at' => '2026-06-10']);
    $expected = [];

    foreach ($matches as [, $unitList, $code]) {
        preg_match_all("/u\('([^']+)'/", $unitList, $labels);
        $biomarker = Biomarker::where('code', $code)->firstOrFail();

        // Every unit a lab can report must be one the calculator field understands.
        expect($labels[1])->toContain(...$biomarker->units);

        if (isset($expected[$code])) {
            continue;
        }

        // Round numbers on purpose: they are the ones that lose zeros.
        LabResult::factory()->create(['lab_report_id' => $report->id, 'biomarker_id' => $biomarker->id, 'value' => '100', 'unit' => $biomarker->units[0]]);
        $expected[$code] = $biomarker->units[0];
    }

    $inputs = $this->actingAs($doctor)->get(route('patients.show', [$patient, 'tab' => 'calculators']))
        ->assertOk()->viewData('page')['props']['calculatorInputs'];

    foreach ($expected as $code => $unit) {
        expect($inputs[$code])->toMatchArray(['value' => '100', 'unit' => $unit, 'iso' => '2026-06-10']);
    }
});

test('a result given as a limit is left out instead of being sent as text', function () {
    $doctor = userWithRole(UserRole::Doctor);
    $patient = Patient::factory()->create();
    $insulin = Biomarker::factory()->create(['code' => 'insulin_fasting', 'units' => ['µIU/mL']]);
    $old = LabReport::factory()->for($patient)->create(['collected_at' => '2026-01-10']);
    $new = LabReport::factory()->for($patient)->create(['collected_at' => '2026-06-10']);
    LabResult::factory()->create(['lab_report_id' => $old->id, 'biomarker_id' => $insulin->id, 'value' => '9', 'unit' => 'µIU/mL']);
    LabResult::factory()->create(['lab_report_id' => $new->id, 'biomarker_id' => $insulin->id, 'value' => '<2', 'unit' => 'µIU/mL']);

    $inputs = $this->actingAs($doctor)->get(route('patients.show', [$patient, 'tab' => 'calculators']))
        ->assertOk()->viewData('page')['props']['calculatorInputs'];

    expect($inputs)->not->toHaveKey('insulin_fasting');
});

test('a patient\'s dashboard gets calculator values only from their own released reports', function () {
    $account = userWithRole(UserRole::Patient);
    $patient = Patient::factory()->withAccount($account)->create(['sex' => App\Enums\Sex::Female]);
    $other = Patient::factory()->create();
    $hdl = Biomarker::factory()->create(['code' => 'hdl_c']);
    $glucose = Biomarker::factory()->create(['code' => 'glucose_fasting']);

    $released = LabReport::factory()->for($patient)->create(['collected_at' => '2026-05-10']);
    $pending = LabReport::factory()->for($patient)->create(['collected_at' => '2026-06-10']);
    $others = LabReport::factory()->for($other)->create(['collected_at' => '2026-06-11']);
    LabResult::factory()->create(['lab_report_id' => $released->id, 'biomarker_id' => $hdl->id, 'value' => '60', 'unit' => 'mg/dL']);
    // Newer, but not released yet: the patient must not see it.
    LabResult::factory()->create(['lab_report_id' => $pending->id, 'biomarker_id' => $hdl->id, 'value' => '40', 'unit' => 'mg/dL']);
    LabResult::factory()->create(['lab_report_id' => $pending->id, 'biomarker_id' => $glucose->id, 'value' => '95', 'unit' => 'mg/dL']);
    LabResult::factory()->create(['lab_report_id' => $others->id, 'biomarker_id' => $glucose->id, 'value' => '111', 'unit' => 'mg/dL']);

    // Results can only be added before release, so release once they are in.
    $doctor = userWithRole(UserRole::Doctor);
    $released->release($doctor);
    $others->release($doctor);

    $this->actingAs($account)->get(route('dashboard'))
        ->assertInertia(fn ($inertia) => $inertia->where('calculatorSex', 'women'));

    // Staff get nothing here: they use the patient record.
    $this->actingAs($doctor)->get(route('dashboard'))
        ->assertInertia(fn ($inertia) => $inertia->where('calculatorInputs', null)->where('calculatorSex', null));

    // The values load in a second request, once the page is up.
    $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'Dashboard',
        'X-Inertia-Partial-Data' => 'calculatorInputs',
    ])->actingAs($account)->get(route('dashboard'))
        ->assertOk()
        ->assertJsonPath('props.calculatorInputs.hdl_c.value', '60')
        ->assertJsonMissingPath('props.calculatorInputs.glucose_fasting');
});

test('every lab value a calculator reads is a biomarker the clinic can order and record', function () {
    preg_match_all("/code: '([a-z0-9_]+)'/", file_get_contents(base_path('resources/js/lib/calculators.ts')), $matches);
    $codes = array_values(array_unique($matches[1]));
    sort($codes);

    $this->seed(Database\Seeders\BiomarkerSeeder::class);

    expect($codes)->not->toBeEmpty()
        ->and(App\Models\Biomarker::whereIn('code', $codes)->orderBy('code')->pluck('code')->all())->toBe($codes)
        ->and(array_diff($codes, App\Labs\CalculatorInputs::CODES))->toBe([]);
});

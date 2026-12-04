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

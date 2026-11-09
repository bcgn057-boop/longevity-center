<?php

namespace App\Http\Requests\Assessments;

use App\Enums\AssessmentKind;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A patient's own measurements: the self-measured fields of the functional
 * assessment, each in its plausible range. Scores are clinician-only.
 */
class RecordMyMeasurementsRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = ['notes' => ['nullable', 'string', 'max:1000']];

        foreach (AssessmentKind::patientFields() as $field => $spec) {
            $rules[$field] = ['nullable', 'numeric', "between:{$spec['min']},{$spec['max']}"];
        }

        return $rules;
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->measurements() === []) {
                $validator->errors()->add('measurements', 'Enter at least one measurement.');
            }

            $systolic = $this->input('systolic_bp');
            $diastolic = $this->input('diastolic_bp');

            if (filled($systolic) !== filled($diastolic)) {
                $validator->errors()->add('systolic_bp', 'Enter both blood pressure numbers, or neither.');
            } elseif (filled($systolic) && (float) $systolic <= (float) $diastolic) {
                $validator->errors()->add('systolic_bp', 'The systolic (top) number must be higher than the diastolic.');
            }
        }];
    }

    /**
     * The values entered, as numbers.
     *
     * @return array<string, int|float>
     */
    public function measurements(): array
    {
        $values = [];

        foreach (AssessmentKind::patientFields() as $field => $spec) {
            if (filled($this->input($field))) {
                $number = (float) $this->input($field);
                $values[$field] = $spec['step'] >= 1 ? (int) round($number) : round($number, 1);
            }
        }

        return $values;
    }
}

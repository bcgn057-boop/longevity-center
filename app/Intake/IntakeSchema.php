<?php

namespace App\Intake;

use LogicException;

/**
 * The patient intake questionnaire, defined once. The same definition gives
 * the validation rules, cleans submitted answers down to known fields and
 * types, and is sent to the page that renders the form and the summary.
 *
 * Sections come in three shapes:
 * - "fields": a list of single questions;
 * - "checklist": the same columns asked for each item (e.g. each condition);
 * - "rows": a repeatable table (e.g. medications), up to max_rows.
 *
 * Patients answer the patient sections, including the functional assessment
 * they can measure themselves. The clinical section (lab-based scoring) is
 * clinician-only.
 */
final class IntakeSchema
{
    /**
     * How an emergency contact is related to the patient. Shared by the
     * intake form and the patient record so the two always agree.
     *
     * @var array<int, array{value: string, label: string}>
     */
    public const RELATIONSHIPS = [
        ['value' => 'spouse', 'label' => 'Spouse / partner'],
        ['value' => 'parent', 'label' => 'Parent'],
        ['value' => 'child', 'label' => 'Son / daughter'],
        ['value' => 'sibling', 'label' => 'Brother / sister'],
        ['value' => 'relative', 'label' => 'Other relative'],
        ['value' => 'friend', 'label' => 'Friend'],
        ['value' => 'guardian', 'label' => 'Guardian'],
        ['value' => 'other', 'label' => 'Other'],
    ];

    /**
     * Sections the patient fills in, in order.
     *
     * @var array<int, string>
     */
    public const PATIENT_SECTIONS = [
        'demographics', 'conditions', 'surgeries', 'medications', 'substances', 'lifestyle', 'family_history', 'vaccinations', 'womens_health', 'functional',
    ];

    public const CLINICAL_SECTION = 'clinical';

    private const YES_NO_UNSURE = [['value' => 'yes', 'label' => 'Yes'], ['value' => 'no', 'label' => 'No'], ['value' => 'unsure', 'label' => 'Not sure']];

    private const NONE_TO_SEVERE = [['value' => 'none', 'label' => 'None'], ['value' => 'mild', 'label' => 'Mild'], ['value' => 'moderate', 'label' => 'Moderate'], ['value' => 'severe', 'label' => 'Severe']];

    private const HIGH_MODERATE_LOW = [['value' => 'high', 'label' => 'High'], ['value' => 'moderate', 'label' => 'Moderate'], ['value' => 'low', 'label' => 'Low']];

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function sections(): array
    {
        return [
            'demographics' => [
                'title' => 'About you and your emergency contact',
                'shape' => 'fields',
                'fields' => [
                    self::field('occupation', 'Occupation', 'text'),
                    self::field('ethnicity', 'Ethnicity (optional)', 'text'),
                    self::field('phone', 'Phone', 'phone'),
                    self::field('address', 'Address', 'textarea'),
                    self::field('primary_physician', 'Primary treating physician', 'text'),
                    self::field('emergency_name', 'Emergency contact name', 'text'),
                    self::field('emergency_relationship', 'Relationship to you', 'select', options: self::RELATIONSHIPS),
                    self::field('emergency_phone', 'Emergency contact phone', 'phone'),
                ],
            ],
            'conditions' => [
                'title' => 'Diagnosed conditions',
                'description' => 'Tick any condition a doctor has diagnosed.',
                'shape' => 'checklist',
                'items' => self::items([
                    'high_blood_pressure' => 'High blood pressure',
                    'high_cholesterol' => 'High cholesterol',
                    'diabetes' => 'Pre-diabetes or diabetes',
                    'heart_disease_stroke' => 'Heart disease or stroke',
                    'kidney_disease' => 'Kidney disease',
                    'liver_disease' => 'Liver disease',
                    'cancer' => 'Cancer',
                    'sleep_apnoea' => 'Sleep apnoea',
                    'depression_anxiety' => 'Depression or anxiety',
                    'autoimmune' => 'Autoimmune condition',
                ]),
                'columns' => [
                    self::field('present', 'Diagnosed', 'boolean'),
                    self::field('age_at_diagnosis', 'Age at diagnosis', 'number', min: 0, max: 120),
                    self::field('years', 'Years with it', 'number', min: 0, max: 120),
                    self::field('medications', 'Medications for it', 'text'),
                ],
                'extra' => [self::field('other', 'Other conditions', 'textarea')],
            ],
            'surgeries' => [
                'title' => 'Surgical history',
                'shape' => 'checklist',
                'items' => self::items([
                    'tonsillectomy' => 'Tonsillectomy',
                    'appendicectomy' => 'Appendicectomy',
                    'splenectomy' => 'Splenectomy',
                    'cancer_surgery' => 'Cancer surgery',
                    'other' => 'Other surgery',
                ]),
                'columns' => [
                    self::field('present', 'Had it', 'boolean'),
                    self::field('age', 'Age at the time', 'number', min: 0, max: 120),
                    self::field('procedure', 'Procedure details', 'text'),
                ],
            ],
            'medications' => [
                'title' => 'Medications, supplements, hormones and other substances',
                'description' => 'One row each. Include anything you take regularly.',
                'shape' => 'rows',
                'max_rows' => 40,
                'columns' => [
                    self::field('category', 'Type', 'select', options: [
                        ['value' => 'medication', 'label' => 'Medication'],
                        ['value' => 'supplement', 'label' => 'Supplement'],
                        ['value' => 'hormone', 'label' => 'Hormone'],
                        ['value' => 'other', 'label' => 'Other substance'],
                    ]),
                    self::field('name', 'Name', 'text'),
                    self::field('dose', 'Dose', 'text'),
                    self::field('frequency', 'How often', 'text'),
                    self::field('duration', 'For how long', 'text'),
                ],
            ],
            'substances' => [
                'title' => 'Smoking, alcohol and other substances',
                'shape' => 'checklist',
                'items' => self::items([
                    'smoking' => 'Smoking / nicotine use',
                    'alcohol' => 'Alcohol',
                    'substances' => 'Other substances',
                ]),
                'columns' => [
                    self::field('present', 'Yes', 'boolean'),
                    self::field('duration', 'For how long', 'text'),
                    self::field('frequency', 'How often', 'text'),
                ],
            ],
            'lifestyle' => [
                'title' => 'Lifestyle and habits',
                'shape' => 'fields',
                'fields' => [
                    self::field('activity_level', 'Weekly physical activity', 'select', options: [
                        ['value' => 'under_60', 'label' => 'Under 60 minutes of moderate activity'],
                        ['value' => '60_149', 'label' => '60–149 minutes of moderate activity'],
                        ['value' => '150_plus', 'label' => '150+ minutes of moderate activity'],
                        ['value' => 'vigorous', 'label' => 'Primarily vigorous exercise'],
                    ]),
                    self::field('activity_type', 'What kind of exercise', 'text'),
                    self::field('sleep_duration', 'Usual sleep per night', 'select', options: [
                        ['value' => 'under_6', 'label' => 'Less than 6 hours'],
                        ['value' => '6_7', 'label' => '6–7 hours'],
                        ['value' => '7_9', 'label' => '7–9 hours'],
                        ['value' => 'over_9', 'label' => 'More than 9 hours'],
                    ]),
                    self::field('stress', 'Stress over the past month', 'select', options: [
                        ['value' => 'low', 'label' => 'Low'], ['value' => 'moderate', 'label' => 'Moderate'], ['value' => 'high', 'label' => 'High'],
                    ]),
                    self::field('diet_pattern', 'Diet pattern', 'select', options: [
                        ['value' => 'plant', 'label' => 'Mostly plant-based'], ['value' => 'mixed', 'label' => 'Plant and meat'], ['value' => 'meat', 'label' => 'Mostly meat'],
                    ]),
                    self::field('diet_carbs', 'Carbohydrates in your diet', 'select', options: self::HIGH_MODERATE_LOW),
                    self::field('diet_protein', 'Protein in your diet', 'select', options: self::HIGH_MODERATE_LOW),
                    self::field('diet_fibre', 'Fibre in your diet', 'select', options: self::HIGH_MODERATE_LOW),
                ],
            ],
            'family_history' => [
                'title' => 'Family history',
                'description' => 'Parents, brothers, sisters or children diagnosed with:',
                'shape' => 'checklist',
                'items' => self::items([
                    'high_blood_pressure' => 'High blood pressure',
                    'high_cholesterol' => 'High cholesterol',
                    'diabetes' => 'Diabetes',
                    'vascular_disease' => 'Vascular disease',
                    'kidney_liver_disease' => 'Kidney or liver disease',
                    'cancer' => 'Cancer',
                    'alzheimers_parkinsons' => 'Alzheimer\'s or Parkinson\'s',
                    'autoimmune' => 'Autoimmune condition',
                    'premature_death' => 'Premature death',
                    'premature_heart_attack' => 'Premature heart attack',
                ]),
                'columns' => [
                    self::field('present', 'Yes', 'boolean'),
                    self::field('relatives', 'Who', 'text'),
                ],
            ],
            'vaccinations' => [
                'title' => 'Vaccinations',
                'shape' => 'fields',
                'fields' => [
                    self::field('covid', 'Vaccinated against Covid-19', 'select', options: self::YES_NO_UNSURE),
                    self::field('covid_doses', 'Number of Covid-19 doses', 'number', min: 0, max: 10),
                    self::field('covid_last_dose', 'Last Covid-19 dose (month and year)', 'text'),
                    self::field('others', 'Other vaccinations', 'textarea'),
                ],
            ],
            'womens_health' => [
                'title' => 'Women\'s health',
                'description' => 'If this does not apply to you, leave it blank.',
                'shape' => 'fields',
                'fields' => [
                    self::field('menopausal_status', 'Menopausal status', 'select', options: [
                        ['value' => 'pre', 'label' => 'Pre-menopausal'], ['value' => 'peri', 'label' => 'Peri-menopausal'],
                        ['value' => 'post', 'label' => 'Post-menopausal'], ['value' => 'unsure', 'label' => 'Not sure'],
                    ]),
                    self::field('pregnancy', 'Pregnant or breastfeeding', 'select', options: [
                        ['value' => 'no', 'label' => 'Neither'], ['value' => 'pregnant', 'label' => 'Pregnant'], ['value' => 'breastfeeding', 'label' => 'Breastfeeding'],
                    ]),
                    self::field('children', 'Number of children', 'number', min: 0, max: 20),
                    self::field('hysterectomy', 'Hysterectomy', 'select', options: [
                        ['value' => 'yes', 'label' => 'Hysterectomy'], ['value' => 'ovaries_removed', 'label' => 'Hysterectomy with ovaries removed'],
                    ]),
                    self::field('cycle', 'Menstrual cycle', 'select', options: [
                        ['value' => 'regular', 'label' => 'Regular'], ['value' => 'irregular', 'label' => 'Irregular'], ['value' => 'none', 'label' => 'No cycle'],
                    ]),
                    self::field('flow', 'Flow', 'select', options: [
                        ['value' => 'light', 'label' => 'Light'], ['value' => 'moderate', 'label' => 'Moderate'], ['value' => 'heavy', 'label' => 'Heavy'],
                    ]),
                ],
            ],
            'functional' => [
                'title' => 'Functional assessment',
                'description' => 'Measure what you can. Your clinician will fill in or correct the rest at your assessment.',
                'shape' => 'fields',
                'fields' => [
                    self::field('height_cm', 'Height (cm)', 'number', min: 50, max: 250, step: 0.1),
                    self::field('weight_kg', 'Weight (kg)', 'number', min: 2, max: 400, step: 0.1),
                    self::field('waist_cm', 'Waist circumference (cm)', 'number', min: 30, max: 250, step: 0.1),
                    self::field('systolic_bp', 'Blood pressure, systolic (mmHg)', 'number', min: 60, max: 260),
                    self::field('diastolic_bp', 'Blood pressure, diastolic (mmHg)', 'number', min: 30, max: 160),
                    self::field('chair_stand_reps', '30-second chair stand (repetitions)', 'number', min: 0, max: 60),
                    self::field('walk_6min_m', '6-minute walk distance (m)', 'number', min: 0, max: 1000),
                ],
            ],
            self::CLINICAL_SECTION => [
                'title' => 'Scoring',
                'description' => 'Clinician only. BMI, waist-to-height ratio and blood pressure come from the functional assessment; family and personal history come from the questionnaire.',
                'shape' => 'fields',
                'fields' => [
                    self::field('hba1c', 'HbA1c (%)', 'number', min: 3, max: 20, step: 0.1),
                    self::field('fasting_insulin', 'Fasting insulin (µIU/mL)', 'number', min: 0, max: 300, step: 0.1),
                    self::field('fasting_glucose', 'Fasting blood sugar (mg/dL)', 'number', min: 20, max: 600),
                    self::field('metabolic_score', 'Metabolic score', 'number', min: 0, max: 100),
                    self::field('brain_fog', 'Bloating or brain fog', 'select', options: self::NONE_TO_SEVERE),
                    self::field('hscrp', 'hs-CRP (mg/L)', 'number', min: 0, max: 100, step: 0.1),
                    self::field('homocysteine', 'Homocysteine (µmol/L)', 'number', min: 0, max: 200, step: 0.1),
                    self::field('uric_acid', 'Uric acid (mg/dL)', 'number', min: 0, max: 20, step: 0.1),
                    self::field('inflammatory_score', 'Inflammatory score', 'number', min: 0, max: 100),
                    self::field('tiredness', 'Tiredness or lethargy', 'select', options: self::NONE_TO_SEVERE),
                    self::field('lactate_pyruvate_ratio', 'Lactate to pyruvate ratio', 'number', min: 0, max: 500, step: 0.1),
                    self::field('dhea_cortisol_ratio', 'DHEA to cortisol ratio', 'number', min: 0, max: 100, step: 0.01),
                    self::field('recovery_score', 'Recovery score', 'number', min: 0, max: 100),
                    self::field('constipation', 'Constipation', 'select', options: self::NONE_TO_SEVERE),
                    self::field('ggt', 'GGT (U/L)', 'number', min: 0, max: 3000),
                    self::field('liver_gut_score', 'Liver-gut axis score', 'number', min: 0, max: 100),
                    self::field('lp_a_apob', 'Lp(a) / ApoB', 'text'),
                    self::field('risk_score', 'Risk score', 'number', min: 0, max: 100),
                    self::field('score_notes', 'Scoring notes', 'textarea'),
                ],
            ],
        ];
    }

    /**
     * The patient sections only, for the patient's form.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function patientSections(): array
    {
        return array_intersect_key(self::sections(), array_flip(self::PATIENT_SECTIONS));
    }

    /**
     * Validation rules for the given sections, keyed as submitted:
     * section.field, section.item.column or section.*.column.
     *
     * @param  array<int, string>  $sections
     * @return array<string, array<int, mixed>>
     */
    public static function rules(array $sections): array
    {
        $all = self::sections();
        $rules = [];

        foreach ($sections as $key) {
            $section = $all[$key];
            $rules[$key] = ['nullable', 'array'];

            match ($section['shape']) {
                'fields' => array_map(function (array $field) use (&$rules, $key) {
                    $rules["{$key}.{$field['key']}"] = self::fieldRules($field);
                }, $section['fields']),
                'checklist' => (function () use (&$rules, $key, $section) {
                    foreach ($section['items'] as $item) {
                        foreach ($section['columns'] as $column) {
                            $rules["{$key}.{$item['key']}.{$column['key']}"] = self::fieldRules($column);
                        }
                    }

                    foreach ($section['extra'] ?? [] as $field) {
                        $rules["{$key}.{$field['key']}"] = self::fieldRules($field);
                    }
                })(),
                'rows' => (function () use (&$rules, $key, $section) {
                    $rules[$key] = ['nullable', 'array', 'list', 'max:'.$section['max_rows']];

                    foreach ($section['columns'] as $column) {
                        $rules["{$key}.*.{$column['key']}"] = self::fieldRules($column);
                    }
                })(),
                default => throw new LogicException("Unknown section shape for [{$key}]."),
            };
        }

        return $rules;
    }

    /**
     * An answer reduced to known fields and types, with blanks dropped, so
     * only what the schema allows is ever stored.
     *
     * @param  mixed  $answer
     * @return array<string, mixed>|array<int, array<string, mixed>>
     */
    public static function clean(string $key, $answer): array
    {
        $section = self::sections()[$key];
        $answer = is_array($answer) ? $answer : [];

        return match ($section['shape']) {
            'fields' => self::cleanFields($section['fields'], $answer),
            'checklist' => array_filter([
                ...array_filter(array_combine(
                    array_column($section['items'], 'key'),
                    array_map(fn (array $item) => self::cleanFields($section['columns'], (array) ($answer[$item['key']] ?? [])), $section['items']),
                )),
                ...self::cleanFields($section['extra'] ?? [], $answer),
            ]),
            'rows' => array_values(array_filter(array_map(
                fn ($row) => self::cleanFields($section['columns'], is_array($row) ? $row : []),
                array_slice(array_values($answer), 0, $section['max_rows']),
            ))),
            default => throw new LogicException("Unknown section shape for [{$key}]."),
        };
    }

    /**
     * Body mass index and waist-to-height ratio, when measured, and whether
     * the family or personal history has one or more conditions ticked.
     *
     * @param  array<string, mixed>|null  $functional
     * @param  array<string, mixed>|null  $familyHistory
     * @param  array<string, mixed>|null  $conditions
     * @return array{bmi: float|null, waist_to_height: float|null, family_history: bool, personal_history: bool}
     */
    public static function derived(?array $functional, ?array $familyHistory = null, ?array $conditions = null): array
    {
        $height = (float) ($functional['height_cm'] ?? 0);
        $weight = (float) ($functional['weight_kg'] ?? 0);
        $waist = (float) ($functional['waist_cm'] ?? 0);
        $anyPresent = fn (?array $answer) => collect($answer ?? [])->contains(fn ($item) => is_array($item) && ($item['present'] ?? false));

        return [
            'bmi' => $height > 0 && $weight > 0 ? round($weight / (($height / 100) ** 2), 1) : null,
            'waist_to_height' => $height > 0 && $waist > 0 ? round($waist / $height, 2) : null,
            'family_history' => $anyPresent($familyHistory),
            'personal_history' => $anyPresent($conditions),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    private static function cleanFields(array $fields, array $answer): array
    {
        $clean = [];

        foreach ($fields as $field) {
            $value = $answer[$field['key']] ?? null;

            if ($value === null || $value === '' || $value === false || $value === 'false' || $value === '0' && $field['type'] === 'boolean') {
                continue;
            }

            $clean[$field['key']] = match ($field['type']) {
                'boolean' => true,
                'number' => ($field['step'] ?? 1) < 1 ? round((float) $value, ($field['step'] ?? 1) < 0.1 ? 2 : 1) : (int) round((float) $value),
                default => trim((string) $value),
            };
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<int, mixed>
     */
    private static function fieldRules(array $field): array
    {
        return match ($field['type']) {
            'boolean' => ['nullable', 'boolean'],
            'number' => ['nullable', 'numeric', "between:{$field['min']},{$field['max']}"],
            'select' => ['nullable', 'in:'.implode(',', array_column($field['options'], 'value'))],
            'textarea' => ['nullable', 'string', 'max:2000'],
            'phone' => ['nullable', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:255'],
            default => ['nullable', 'string', 'max:255'],
        };
    }

    /**
     * @param  array<int, array{value: string, label: string}>  $options
     * @return array<string, mixed>
     */
    private static function field(string $key, string $label, string $type, int|float $min = 0, int|float $max = 0, int|float $step = 1, array $options = []): array
    {
        return array_filter([
            'key' => $key,
            'label' => $label,
            'type' => $type,
            'min' => $type === 'number' ? $min : null,
            'max' => $type === 'number' ? $max : null,
            'step' => $type === 'number' ? $step : null,
            'options' => $options ?: null,
        ], fn ($value) => $value !== null);
    }

    /**
     * @param  array<string, string>  $items
     * @return array<int, array{key: string, label: string}>
     */
    private static function items(array $items): array
    {
        return array_map(fn (string $key, string $label) => ['key' => $key, 'label' => $label], array_keys($items), $items);
    }
}

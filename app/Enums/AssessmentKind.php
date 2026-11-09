<?php

namespace App\Enums;

/**
 * The kinds of assessment entry. New entries are all Functional: one
 * clinician-recorded set of measurements, functional tests and scores from
 * the functional assessment and scoring section. AtHome and AtCenter only
 * label entries recorded before those were merged, and stay readable.
 */
enum AssessmentKind: string
{
    case Functional = 'functional';
    case AtHome = 'at_home';
    case AtCenter = 'at_center';

    public function label(): string
    {
        return match ($this) {
            self::Functional => 'Functional assessment and scoring',
            self::AtHome => 'Functional assessment and scoring',
            self::AtCenter => 'Functional assessment and scoring',
        };
    }

    /**
     * The values recorded, with their units and accepted ranges.
     *
     * @return array<string, array{label: string, group: string, unit: string, min: int|float, max: int|float, step: int|float}>
     */
    public function fields(): array
    {
        return match ($this) {
            self::Functional => [
                'height_cm' => ['group' => 'Body measurements', 'label' => 'Height', 'unit' => 'cm', 'min' => 50, 'max' => 250, 'step' => 0.1],
                'weight_kg' => ['group' => 'Body measurements', 'label' => 'Weight', 'unit' => 'kg', 'min' => 2, 'max' => 400, 'step' => 0.1],
                'waist_cm' => ['group' => 'Body measurements', 'label' => 'Waist circumference', 'unit' => 'cm', 'min' => 30, 'max' => 250, 'step' => 0.1],
                'systolic_bp' => ['group' => 'Body measurements', 'label' => 'Blood pressure, systolic', 'unit' => 'mmHg', 'min' => 60, 'max' => 260, 'step' => 1],
                'diastolic_bp' => ['group' => 'Body measurements', 'label' => 'Blood pressure, diastolic', 'unit' => 'mmHg', 'min' => 30, 'max' => 160, 'step' => 1],
                'grip_left_kg' => ['group' => 'Strength and mobility', 'label' => 'Grip strength, left hand', 'unit' => 'kg', 'min' => 0, 'max' => 100, 'step' => 0.1],
                'grip_right_kg' => ['group' => 'Strength and mobility', 'label' => 'Grip strength, right hand', 'unit' => 'kg', 'min' => 0, 'max' => 100, 'step' => 0.1],
                'chair_stand_reps' => ['group' => 'Strength and mobility', 'label' => '30-second chair stand', 'unit' => 'repetitions', 'min' => 0, 'max' => 60, 'step' => 1],
                'walk_6min_m' => ['group' => 'Strength and mobility', 'label' => '6-minute walk distance', 'unit' => 'm', 'min' => 0, 'max' => 1000, 'step' => 1],
                'metabolic_score' => ['group' => 'Scores', 'label' => 'Metabolic score', 'unit' => '/100', 'min' => 0, 'max' => 100, 'step' => 1],
                'inflammatory_score' => ['group' => 'Scores', 'label' => 'Inflammatory score', 'unit' => '/100', 'min' => 0, 'max' => 100, 'step' => 1],
                'recovery_score' => ['group' => 'Scores', 'label' => 'Recovery score', 'unit' => '/100', 'min' => 0, 'max' => 100, 'step' => 1],
                'liver_gut_score' => ['group' => 'Scores', 'label' => 'Liver-gut axis score', 'unit' => '/100', 'min' => 0, 'max' => 100, 'step' => 1],
                'risk_score' => ['group' => 'Scores', 'label' => 'Risk score', 'unit' => '/100', 'min' => 0, 'max' => 100, 'step' => 1],
            ],
            self::AtHome => [
                'height_cm' => ['group' => 'Body measurements', 'label' => 'Height', 'unit' => 'cm', 'min' => 50, 'max' => 250, 'step' => 0.1],
                'weight_kg' => ['group' => 'Body measurements', 'label' => 'Weight', 'unit' => 'kg', 'min' => 2, 'max' => 400, 'step' => 0.1],
                'waist_cm' => ['group' => 'Body measurements', 'label' => 'Waist circumference', 'unit' => 'cm', 'min' => 30, 'max' => 250, 'step' => 0.1],
                'systolic_bp' => ['group' => 'Body measurements', 'label' => 'Blood pressure, systolic', 'unit' => 'mmHg', 'min' => 60, 'max' => 260, 'step' => 1],
                'diastolic_bp' => ['group' => 'Body measurements', 'label' => 'Blood pressure, diastolic', 'unit' => 'mmHg', 'min' => 30, 'max' => 160, 'step' => 1],
            ],
            self::AtCenter => [
                'grip_left_kg' => ['group' => 'Strength and mobility', 'label' => 'Grip strength, left hand', 'unit' => 'kg', 'min' => 0, 'max' => 100, 'step' => 0.1],
                'grip_right_kg' => ['group' => 'Strength and mobility', 'label' => 'Grip strength, right hand', 'unit' => 'kg', 'min' => 0, 'max' => 100, 'step' => 0.1],
                'chair_stand_reps' => ['group' => 'Strength and mobility', 'label' => '30-second chair stand', 'unit' => 'repetitions', 'min' => 0, 'max' => 60, 'step' => 1],
                'walk_6min_m' => ['group' => 'Strength and mobility', 'label' => '6-minute walk distance', 'unit' => 'm', 'min' => 0, 'max' => 1000, 'step' => 1],
            ],
        };
    }

    /**
     * The fields a patient can enter themselves: the self-measured ones. The
     * scores follow the clinic's scoring protocol, so only clinicians enter them.
     *
     * @return array<string, array{label: string, group: string, unit: string, min: int|float, max: int|float, step: int|float}>
     */
    public static function patientFields(): array
    {
        return array_filter(self::Functional->fields(), fn (array $spec) => $spec['group'] !== 'Scores');
    }
}

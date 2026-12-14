<?php

namespace App\Enums;

/**
 * The kind of intervention a protocol item asks the patient to follow.
 *
 * Sleep and Other are no longer offered for new items, but older protocols
 * still hold them, so they stay readable.
 */
enum ProtocolItemType: string
{
    case Nutrition = 'nutrition';
    case SampleDietPlan = 'sample_diet_plan';
    case Exercise = 'exercise';
    case Supplement = 'supplement';
    case Medication = 'medication';
    case Therapy = 'therapy';
    case Sleep = 'sleep';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Nutrition => 'Nutrition',
            self::SampleDietPlan => 'Sample diet plan',
            self::Exercise => 'Exercise plan',
            self::Supplement => 'Supplements',
            self::Medication => 'Medications',
            self::Therapy => 'Therapies',
            self::Sleep => 'Sleep',
            self::Other => 'Other',
        };
    }

    /**
     * The types a protocol can be built from, in the order they are offered.
     *
     * @return array<int, self>
     */
    public static function selectable(): array
    {
        return [self::Nutrition, self::SampleDietPlan, self::Exercise, self::Supplement, self::Medication, self::Therapy];
    }
}

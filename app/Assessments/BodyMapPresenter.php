<?php

namespace App\Assessments;

use App\Enums\AssessmentKind;
use App\Enums\ProtocolItemType;
use App\Enums\Sex;
use App\Models\FunctionalAssessment;
use App\Models\Patient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The body measurements, the strength and mobility tests and the five scores as a series of
 * dated values each, for the body map: the latest value, a clinical status
 * where there is a standard one, and the history to draw a trend from.
 */
final class BodyMapPresenter
{
    private const GROUPS = ['Body measurements', 'Strength and mobility', 'Scores'];

    /**
     * Grip strength, the chair stand and the 6-minute walk are read against
     * published norms, which depend on the patient's sex and age, so the
     * patient is needed to give them a status.
     *
     * @param  Collection<int, FunctionalAssessment>  $assessments
     * @return array<int, array<string, mixed>>
     */
    public static function metrics(Collection $assessments, ?Patient $patient = null): array
    {
        // Oldest first; two entries on one day keep the later one.
        $ordered = $assessments->sortBy(fn (FunctionalAssessment $a) => [$a->measured_on->getTimestamp(), $a->id])->values();

        $metrics = [];

        foreach (AssessmentKind::Functional->fields() as $field => $spec) {
            if (! in_array($spec['group'], self::GROUPS, true)) {
                continue;
            }

            $series = self::series($ordered, fn (FunctionalAssessment $a) => $a->measurements[$field] ?? null);

            if ($series !== []) {
                $metrics[] = self::metric($field, $spec['label'], $spec['unit'], $spec['group'], $series);
            }

            if ($field === 'diastolic_bp') {
                $bmi = self::series($ordered, fn (FunctionalAssessment $a) => $a->bmi());

                if ($bmi !== []) {
                    $metrics[] = self::metric('bmi', 'Body mass index', 'kg/m²', 'Body measurements', $bmi);
                }
            }
        }

        $height = $ordered->reverse()->first(fn (FunctionalAssessment $a) => isset($a->measurements['height_cm']))?->measurements['height_cm'];

        $weight = $ordered->reverse()->first(fn (FunctionalAssessment $a) => isset($a->measurements['weight_kg']))?->measurements['weight_kg'];
        $sex = $patient?->sex;
        $born = $patient?->date_of_birth ? Carbon::parse($patient->date_of_birth) : null;

        // Waist against height is the standard reading for waist circumference.
        $custom = $patient ? $patient->idealRanges()->pluck('range', 'metric')->all() : [];
        $protocol = $patient ? self::protocolItems($patient) : [];

        return array_map(function (array $metric) use ($height, $weight, $sex, $born, $custom, $protocol) {
            $ageOn = fn (string $date): ?int => $born === null ? null : (int) $born->diffInYears(Carbon::parse($date));
            $age = $ageOn($metric['date']);

            // Each reading in the history carries its own status, so the body
            // map can be replayed as it stood on any past date.
            $metric['series'] = array_map(
                fn (array $point) => $point + ['status' => self::statusAt($metric['key'], $point['value'], $sex, $ageOn($point['date']), $height, $weight)],
                $metric['series'],
            );
            $metric['status'] = $metric['series'][array_key_last($metric['series'])]['status'];
            $metric['ideal'] = $custom[$metric['key']] ?? self::ideal($metric['key'], $sex, $age, $height, $weight);
            $metric['ideal_custom'] = isset($custom[$metric['key']]);
            $metric['focus'] = self::focus($metric['key'], $protocol);

            return $metric;
        }, $metrics);
    }

    /**
     * A reading's status: the published range for it, else the norm for the
     * patient's sex and age, and waist against height.
     *
     * @return array{text: string, tone: string}|null
     */
    private static function statusAt(string $key, int|float $value, ?Sex $sex, ?int $age, int|float|null $height, int|float|null $weight): ?array
    {
        if ($key === 'waist_cm' && $height) {
            $ratio = $value / $height;

            return match (true) {
                $ratio < 0.5 => ['text' => 'Optimal', 'tone' => 'good'],
                $ratio < 0.6 => ['text' => 'Increased risk', 'tone' => 'warn'],
                default => ['text' => 'High risk', 'tone' => 'bad'],
            };
        }

        return self::status($key, $value) ?? self::functionalStatus($key, $value, $sex, $age, $height, $weight);
    }

    /**
     * The items of the patient's protocols in effect, by type, for linking to
     * the measurements they are meant to move.
     *
     * @return array<string, array<int, string>>
     */
    private static function protocolItems(Patient $patient): array
    {
        $byType = [];

        foreach ($patient->prescriptions()->inEffect()->with('currentItems')->get() as $prescription) {
            foreach ($prescription->currentItems as $item) {
                $byType[$item->type->value][] = trim($item->name.($item->dosage ? ' · '.$item->dosage : ''));
            }
        }

        return $byType;
    }

    /**
     * The protocol items that bear on a measurement, grouped by type.
     *
     * @param  array<string, array<int, string>>  $protocol
     * @return array<int, array{type: string, label: string, items: array<int, string>}>
     */
    private static function focus(string $key, array $protocol): array
    {
        $types = match ($key) {
            'weight_kg', 'bmi', 'waist_cm' => ['nutrition', 'sample_diet_plan', 'exercise', 'medication'],
            'systolic_bp', 'diastolic_bp' => ['medication', 'nutrition', 'exercise', 'supplement'],
            'grip_left_kg', 'grip_right_kg', 'chair_stand_reps', 'walk_6min_m' => ['exercise', 'nutrition', 'supplement'],
            'metabolic_score', 'liver_gut_score' => ['nutrition', 'exercise', 'supplement', 'medication'],
            'inflammatory_score' => ['nutrition', 'supplement', 'therapy'],
            'recovery_score' => ['exercise', 'therapy', 'supplement'],
            default => [],
        };

        $groups = [];

        foreach ($types as $type) {
            if (! empty($protocol[$type])) {
                $groups[] = ['type' => $type, 'label' => ProtocolItemType::from($type)->label(), 'items' => $protocol[$type]];
            }
        }

        return $groups;
    }

    /**
     * @param  Collection<int, FunctionalAssessment>  $ordered
     * @param  callable(FunctionalAssessment): (int|float|null)  $pick
     * @return array<int, array{date: string, value: int|float}>
     */
    private static function series(Collection $ordered, callable $pick): array
    {
        $byDay = [];

        foreach ($ordered as $assessment) {
            $value = $pick($assessment);

            if ($value !== null) {
                $byDay[$assessment->measured_on->toDateString()] = $value + 0;
            }
        }

        return array_map(fn (string $date, int|float $value) => ['date' => $date, 'value' => $value], array_keys($byDay), $byDay);
    }

    /**
     * @param  array<int, array{date: string, value: int|float}>  $series
     * @return array<string, mixed>
     */
    private static function metric(string $key, string $label, string $unit, string $group, array $series): array
    {
        $last = $series[array_key_last($series)];

        return [
            'key' => $key,
            'label' => $label,
            'unit' => $unit,
            'group' => $group,
            'value' => $last['value'],
            'date' => $last['date'],
            'status' => self::status($key, $last['value']),
            'series' => $series,
        ];
    }

    /**
     * The range worth aiming for, as short text ("<120", "≥27", "58–76"), or
     * null where there is no target (height) or too little is known to give
     * one. It uses the same limits as the statuses, so a reading is in its
     * ideal range exactly when its status is good.
     */
    private static function ideal(string $key, ?Sex $sex, ?int $age, int|float|null $height, int|float|null $weight): ?string
    {
        $known = in_array($sex, [Sex::Female, Sex::Male], true);
        $male = $sex === Sex::Male;

        return match ($key) {
            'bmi' => '18.5–24.9',
            // The weights that give a body mass index of 18.5 to 24.9 at this height.
            'weight_kg' => $height ? round(18.5 * ($height / 100) ** 2).'–'.round(24.9 * ($height / 100) ** 2) : null,
            // Waist under half of height.
            'waist_cm' => $height ? '<'.round($height * 0.5) : null,
            'systolic_bp' => '<120',
            'diastolic_bp' => '<80',
            // The "optimal" band of the four health scores.
            'metabolic_score', 'inflammatory_score', 'recovery_score', 'liver_gut_score' => '≥70',
            'grip_left_kg', 'grip_right_kg' => $known ? '≥'.($male ? 27 : 16) : null,
            'chair_stand_reps' => $known && $age !== null ? self::chairStandTarget($age, $male) : null,
            'walk_6min_m' => $known && $age !== null && $height && $weight
                ? '≥'.round(($male
                    ? 7.57 * $height - 5.02 * $age - 1.76 * $weight - 309 - 153
                    : 2.11 * $height - 2.29 * $weight - 5.78 * $age + 667 - 139))
                : null,
            default => null,
        };
    }

    private static function chairStandTarget(int $age, bool $male): ?string
    {
        foreach ([[90, 7, 4], [85, 8, 8], [80, 10, 9], [75, 11, 10], [70, 12, 10], [65, 12, 11], [60, 14, 12]] as [$from, $men, $women]) {
            if ($age >= $from) {
                return '≥'.($male ? $men : $women);
            }
        }

        return null;
    }

    /**
     * Strength and mobility tests against published norms. Without the sex
     * (female or male) and age they depend on, there is no status.
     *
     * - Grip strength: EWGSOP2 (2019) cut-offs for low strength, under 27 kg
     *   for men and 16 kg for women.
     * - 30-second chair stand: CDC STEADI "below average" scores, ages 60 and over.
     * - 6-minute walk: Enright and Sherrill (1998) predicted distance, with
     *   the lower limit of normal 153 m (men) or 139 m (women) below it.
     *
     * @return array{text: string, tone: string}|null
     */
    private static function functionalStatus(string $key, int|float $value, ?Sex $sex, ?int $age, int|float|null $height, int|float|null $weight): ?array
    {
        if (! in_array($sex, [Sex::Female, Sex::Male], true) || $age === null) {
            return null;
        }

        $male = $sex === Sex::Male;

        switch ($key) {
            case 'grip_left_kg':
            case 'grip_right_kg':
                return $value < ($male ? 27 : 16)
                    ? ['text' => 'Low strength', 'tone' => 'bad']
                    : ['text' => 'Normal strength', 'tone' => 'good'];

            case 'chair_stand_reps':
                // Below-average cut-offs by age band: [from age, men, women].
                $bands = [[90, 7, 4], [85, 8, 8], [80, 10, 9], [75, 11, 10], [70, 12, 10], [65, 12, 11], [60, 14, 12]];

                foreach ($bands as [$from, $men, $women]) {
                    if ($age >= $from) {
                        return $value < ($male ? $men : $women)
                            ? ['text' => 'Below average', 'tone' => 'warn']
                            : ['text' => 'Average or better', 'tone' => 'good'];
                    }
                }

                return null;

            case 'walk_6min_m':
                if (! $height || ! $weight) {
                    return null;
                }

                $predicted = $male
                    ? 7.57 * $height - 5.02 * $age - 1.76 * $weight - 309
                    : 2.11 * $height - 2.29 * $weight - 5.78 * $age + 667;

                return $value >= $predicted - ($male ? 153 : 139)
                    ? ['text' => 'Within expected range', 'tone' => 'good']
                    : ['text' => 'Below expected', 'tone' => 'warn'];

            default:
                return null;
        }
    }

    /**
     * A reading against a published range, where one applies.
     *
     * @return array{text: string, tone: string}|null
     */
    private static function status(string $key, int|float $value): ?array
    {
        return match ($key) {
            'bmi' => match (true) {
                $value < 18.5 => ['text' => 'Underweight', 'tone' => 'warn'],
                $value < 25 => ['text' => 'Normal range', 'tone' => 'good'],
                $value < 30 => ['text' => 'Overweight', 'tone' => 'warn'],
                default => ['text' => 'Obese range', 'tone' => 'bad'],
            },
            'systolic_bp' => match (true) {
                $value < 120 => ['text' => 'Normal', 'tone' => 'good'],
                $value < 130 => ['text' => 'Elevated', 'tone' => 'warn'],
                $value < 140 => ['text' => 'High, stage 1', 'tone' => 'warn'],
                default => ['text' => 'High, stage 2', 'tone' => 'bad'],
            },
            'diastolic_bp' => match (true) {
                $value < 80 => ['text' => 'Normal', 'tone' => 'good'],
                $value < 90 => ['text' => 'High, stage 1', 'tone' => 'warn'],
                default => ['text' => 'High, stage 2', 'tone' => 'bad'],
            },
            default => null,
        };
    }
}

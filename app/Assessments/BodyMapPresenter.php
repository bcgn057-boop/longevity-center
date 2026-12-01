<?php

namespace App\Assessments;

use App\Enums\AssessmentKind;
use App\Models\FunctionalAssessment;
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
     * @param  Collection<int, FunctionalAssessment>  $assessments
     * @return array<int, array<string, mixed>>
     */
    public static function metrics(Collection $assessments): array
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

        // Waist against height is the standard reading for waist circumference.
        return array_map(function (array $metric) use ($height) {
            if ($metric['key'] === 'waist_cm' && $height) {
                $ratio = $metric['value'] / $height;
                $metric['status'] = match (true) {
                    $ratio < 0.5 => ['text' => 'Optimal', 'tone' => 'good'],
                    $ratio < 0.6 => ['text' => 'Increased risk', 'tone' => 'warn'],
                    default => ['text' => 'High risk', 'tone' => 'bad'],
                };
            }

            return $metric;
        }, $metrics);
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

<?php

namespace App\Assessments;

use App\Enums\AssessmentKind;
use App\Models\FunctionalAssessment;
use Illuminate\Support\Collection;

/**
 * Assessments for the clinician's page and the patient's portal: the latest
 * value of each measurement, and the history.
 */
final class AssessmentPresenter
{
    /**
     * The most recent value of every measurement, with its date.
     *
     * @param  Collection<int, FunctionalAssessment>  $assessments  newest first
     * @return array<int, array<string, mixed>>
     */
    public static function latest(Collection $assessments): array
    {
        $latest = [];

        foreach (AssessmentKind::cases() as $kind) {
            foreach ($kind->fields() as $field => $spec) {
                // The same field can come from an earlier kind too: newest wins.
                if (in_array($field, array_column($latest, 'field'), true)) {
                    continue;
                }

                $entry = $assessments->first(fn (FunctionalAssessment $a) => isset($a->measurements[$field]));

                if ($entry !== null) {
                    $latest[] = [
                        'field' => $field,
                        'label' => $spec['label'],
                        'unit' => $spec['unit'],
                        'group' => $spec['group'],
                        'value' => $entry->measurements[$field],
                        'date' => $entry->measured_on->format('j M Y'),
                    ];
                }
            }
        }

        $withBmi = $assessments->first(fn (FunctionalAssessment $a) => $a->bmi() !== null);

        if ($withBmi !== null) {
            $latest[] = ['field' => 'bmi', 'label' => 'Body mass index', 'unit' => 'kg/m²', 'group' => 'Body measurements', 'value' => $withBmi->bmi(), 'date' => $withBmi->measured_on->format('j M Y')];
        }

        return $latest;
    }

    /**
     * The history, one row per time the assessment was saved. Entries from
     * before the forms were merged were stored as two rows per save; those
     * are shown together as one.
     *
     * @param  Collection<int, FunctionalAssessment>  $assessments  newest first, with recorder loaded
     * @return array<int, array<string, mixed>>
     */
    public static function history(Collection $assessments, bool $showRecorder): array
    {
        $order = array_flip(array_keys(AssessmentKind::Functional->fields()));
        $rows = [];

        foreach ($assessments as $assessment) {
            $saved = $assessment->created_at?->copy()->setTimezone((string) config('clinic.timezone')) ?? $assessment->measured_on;
            $legacy = $assessment->kind !== AssessmentKind::Functional;
            $key = $legacy ? "legacy|{$assessment->recorded_via}|{$assessment->recorded_by}|{$saved->format('Y-m-d H:i')}" : "id|{$assessment->id}";

            $values = array_map(
                fn (string $field, array $spec) => isset($assessment->measurements[$field])
                    ? ['field' => $field, 'group' => $spec['group'], 'label' => $spec['label'], 'unit' => $spec['unit'], 'value' => $assessment->measurements[$field]]
                    : null,
                array_keys($assessment->kind->fields()),
                $assessment->kind->fields(),
            );

            $rows[$key] ??= [
                'id' => $assessment->id,
                'kind' => $assessment->kind->value,
                'kind_label' => AssessmentKind::Functional->label(),
                'recorded_at' => $saved->format('j M Y, H:i'),
                'year' => $saved->format('Y'),
                'values' => [],
                'bmi' => null,
                'notes' => null,
                'via' => $assessment->recorded_via,
                'recorded_by' => $showRecorder ? $assessment->recorder?->name : null,
            ];

            $rows[$key]['values'] = [...$rows[$key]['values'], ...array_filter($values)];
            $rows[$key]['notes'] ??= $assessment->notes;
        }

        return array_values(array_map(function (array $row) use ($order) {
            usort($row['values'], fn (array $a, array $b) => $order[$a['field']] <=> $order[$b['field']]);
            $row['values'] = array_map(fn (array $value) => array_diff_key($value, ['field' => 1]), $row['values']);

            $measured = array_column($row['values'], 'value', 'label');
            $height = $measured['Height'] ?? null;
            $weight = $measured['Weight'] ?? null;
            $row['bmi'] = $height && $weight ? round($weight / (($height / 100) ** 2), 1) : null;

            return $row;
        }, $rows));
    }

    /**
     * What the patient can fill in, grouped for the form.
     *
     * @return array<int, array{group: string, fields: array<int, array<string, mixed>>}>
     */
    public static function patientForm(): array
    {
        $groups = [];

        foreach (AssessmentKind::patientFields() as $field => $spec) {
            $groups[$spec['group']][] = ['field' => $field, ...$spec];
        }

        return array_map(fn (string $group, array $fields) => ['group' => $group, 'fields' => $fields], array_keys($groups), $groups);
    }
}

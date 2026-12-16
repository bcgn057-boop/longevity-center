<?php

namespace App\Labs;

use App\Enums\LabReportStatus;
use App\Models\LabResult;
use App\Models\Patient;

/**
 * The newest lab value of each marker the clinical calculators use, for one
 * patient. Doctors see every report; a patient sees only reports the clinic
 * has released.
 */
final class CalculatorInputs
{
    /**
     * @var array<int, string>
     */
    public const CODES = ['insulin_fasting', 'glucose_fasting', 'triglycerides', 'total_cholesterol', 'hdl_c', 'testosterone_total', 'shbg', 'albumin', 'cortisol_am', 'iron_serum', 'uibc', 'tibc', 'neutrophils_abs', 'lymphocytes_abs', 'monocytes_abs', 'dhea_unconjugated'];

    /**
     * @return array<string, array{value: string, unit: string, date: string, iso: string}>
     */
    public static function for(Patient $patient, bool $releasedOnly = false): array
    {
        $results = LabResult::query()->current()
            ->whereHas('report', function ($query) use ($patient, $releasedOnly) {
                $query->where('patient_id', $patient->id);

                if ($releasedOnly) {
                    $query->where('status', LabReportStatus::Released);
                }
            })
            ->whereHas('biomarker', fn ($query) => $query->whereIn('code', self::CODES))
            ->with(['biomarker:id,code', 'report:id,collected_at'])
            ->get()
            ->sortByDesc(fn (LabResult $result) => $result->report->collected_at);

        $inputs = [];

        foreach ($results as $result) {
            $code = $result->biomarker->code;

            // Only the newest result of each marker counts. If that one is
            // a limit such as "<5", leave the marker out rather than fall
            // back to an older result or put a non-number in a number field.
            if (array_key_exists($code, $inputs)) {
                continue;
            }

            $value = $result->labValue();

            $inputs[$code] = $value->comparator === null ? [
                'value' => self::tidy($value->number),
                'unit' => $result->unit,
                'date' => $result->report->collected_at->format('j M Y'),
                'iso' => $result->report->collected_at->toDateString(),
            ] : null;
        }

        return array_filter($inputs);
    }

    /**
     * A stored value without needless decimals: 80.0000 becomes 80, but 80
     * stays 80 (zeros are only dropped after a decimal point).
     */
    private static function tidy(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }
}

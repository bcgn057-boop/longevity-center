export type LatestMeasurement = {
    field: string;
    label: string;
    group: string;
    unit: string;
    value: number;
    date: string;
};

export type AssessmentEntry = {
    id: number;
    kind: 'functional' | 'at_home' | 'at_center';
    kind_label: string;
    // When the assessment was saved, in the clinic's timezone.
    recorded_at: string;
    year: string;
    values: { group: string; label: string; unit: string; value: number }[];
    bmi: number | null;
    notes: string | null;
    via: 'portal' | 'clinic';
    // Only shown to clinicians.
    recorded_by: string | null;
};

export type MeasurementFormGroup = {
    group: string;
    fields: {
        field: string;
        label: string;
        unit: string;
        min: number;
        max: number;
        step: number;
    }[];
};

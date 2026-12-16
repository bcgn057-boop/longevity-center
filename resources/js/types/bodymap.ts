export type BodyMetric = {
    key: string;
    label: string;
    unit: string;
    group: 'Body measurements' | 'Strength and mobility' | 'Scores';
    value: number;
    // Y-m-d of the latest reading.
    date: string;
    status: { text: string; tone: 'good' | 'warn' | 'bad' } | null;
    // The range worth aiming for, short ("<120", "≥27", "58–76"); null when there is no target.
    ideal: string | null;
    // True where a clinician set this range, rather than it being calculated.
    ideal_custom?: boolean;
    // Oldest first, each with the status that reading had.
    series: { date: string; value: number; status: { text: string; tone: 'good' | 'warn' | 'bad' } | null }[];
    // The protocol items in effect that bear on this measurement, by type.
    focus?: { type: string; label: string; items: string[] }[];
};

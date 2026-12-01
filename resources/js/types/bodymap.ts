export type BodyMetric = {
    key: string;
    label: string;
    unit: string;
    group: 'Body measurements' | 'Strength and mobility' | 'Scores';
    value: number;
    // Y-m-d of the latest reading.
    date: string;
    status: { text: string; tone: 'good' | 'warn' | 'bad' } | null;
    // Oldest first.
    series: { date: string; value: number }[];
};

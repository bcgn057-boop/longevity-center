export type DashboardCard = {
    key: string;
    label: string;
    value: number | string;
    detail: string;
    // Null when the user cannot open the page behind the figure.
    href: string | null;
};

export type DashboardSection = {
    title: string;
    cards: DashboardCard[];
    charts?: DashboardChart[];
    empty?: string;
};

export type DashboardAction = {
    key: string;
    label: string;
    description: string;
    href: string;
    // A file download (an export), not a page.
    download: boolean;
};

export type DashboardChart = {
    key: string;
    title: string;
    unit: string;
    total: number;
    // One point per day, oldest first, ending today (clinic timezone).
    points: { date: string; value: number }[];
};

export type OverviewVisit = {
    id: number;
    type: string;
    status: string;
    status_label: string;
    date_label: string;
    start: string;
    end: string;
};

// The staff home: banner line, yearly trends, profile figures, optional schedule.
export type DashboardOverview = {
    kind: 'clinician' | 'lab' | 'staff' | 'patient';
    year: number;
    summary: string;
    cta: { label: string; href: string };
    // Null for patients.
    spark: { icon: string; label: string; value: number; caption: string; points: { date: string; value: number }[] | null } | null;
    stats: { label: string; value: number }[];
    // Twelve counts each, January to December.
    charts: { title: string; caption: string; kind: 'bar' | 'line'; values: number[] }[];
    schedule: {
        title: string;
        week: { date: string; weekday: string; day: number; count: number }[];
        next: OverviewVisit | null;
        today: OverviewVisit[];
    } | null;
    feature: { icon: string; title: string; text: string; button: string; href: string };
};

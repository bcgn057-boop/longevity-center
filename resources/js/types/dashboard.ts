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

// A clinician's home: yearly trends, their own week, next visit, today's list.
export type DashboardOverview = {
    year: number;
    stats: { patients: number; visits: number; upcoming: number };
    // Twelve counts, January to December.
    monthly: { new_patients: number[]; appointments: number[] };
    week: { date: string; weekday: string; day: number; count: number }[];
    next: OverviewVisit | null;
    today: OverviewVisit[];
};

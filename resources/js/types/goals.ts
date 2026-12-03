export type GoalStatus = 'active' | 'achieved' | 'paused' | 'dropped';

export type GoalCheckin = {
    id: number;
    progress: number;
    note: string | null;
    on: string | null;
    by: string | null;
};

export type Goal = {
    id: number;
    title: string;
    notes: string | null;
    status: GoalStatus;
    status_label: string;
    progress: number;
    created_by: string | null;
    registered_on: string | null;
    started_on: string;
    target_date: string | null;
    achieved_on: string | null;
    checkins: GoalCheckin[];
};

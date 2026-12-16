export type Option = { value: string; label: string };

export type PrescriptionOptions = {
    types: Option[];
    frequencies: Option[];
    // The therapies a "Therapies" item can be named after.
    therapies: string[];
};

// Shown as "completed" once an active prescription's end date has passed.
export type PrescriptionStatus = 'active' | 'completed' | 'discontinued';

type ItemDetails = {
    id: number;
    type: string;
    type_label: string;
    name: string;
    dosage: string | null;
    instructions: string | null;
    frequency: string;
    frequency_label: string;
    // Ticked off by the patient each day.
    daily: boolean;
};

export type StaffProtocolItem = ItemDetails & {
    current: boolean;
    supersedes_id: number | null;
    adjustment_reason: string | null;
    created_at: string | null;
    discontinued_at: string | null;
    // Days ticked as taken out of days scheduled, over the last 30 days.
    adherence: { taken: number; scheduled: number; weekly: { score: number | null; checked: number; due: number } };
};

export type StaffPrescription = {
    id: number;
    title: string;
    notes: string | null;
    status: PrescriptionStatus;
    status_label: string;
    starts_on: string;
    ends_on: string | null;
    prescriber: string | null;
    created_at: string | null;
    discontinued_at: string | null;
    discontinued_reason: string | null;
    // The protocol in weeks, with what the patient reported for each.
    weekly: Pick<PatientPrescription, 'weeks' | 'total_weeks' | 'current_week' | 'checked_count'>;
    // Every version, oldest first; adjustments point back via supersedes_id.
    items: StaffProtocolItem[];
};

export type AdherenceDay = {
    date: string;
    // Whether the item was part of the protocol that day.
    scheduled: boolean;
    taken: boolean;
    notes: string | null;
};

export type PatientProtocolItem = ItemDetails & {
    days: AdherenceDay[];
};

export type PatientPrescription = {
    id: number;
    title: string;
    starts_on: string;
    ends_on: string | null;
    weeks: ProtocolWeek[];
    total_weeks: number;
    current_week: number;
    // The week to show first: the oldest one waiting for its check-in, else this week.
    default_week: number;
    checked_count: number;
    items: PatientProtocolItem[];
};

export type WeekState = 'checked_in' | 'ready' | 'in_progress' | 'missed' | 'upcoming';

export type ProtocolWeek = {
    number: number;
    start: string;
    end: string;
    state: WeekState;
    // Whether the check-in can be given or changed today.
    open: boolean;
    checked_in_on: string | null;
    ratings: Record<string, 'full' | 'partial' | 'none'> | null;
};

export type ProtocolItemRow = {
    type: string;
    name: string;
    dosage: string;
    instructions: string;
    frequency: string;
};

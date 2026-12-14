import { Circle, Cross, Leaf, Moon, PersonStanding, Pill, Syringe, Utensils } from '@lucide/vue';
import type { Component } from 'vue';
import type { ProtocolItemRow } from '@/types';

/**
 * How each type's group heading looks: its own colour and icon, so the
 * groups can be told apart at a glance.
 */
export type TypeStyle = { icon: Component; row: string; text: string; border: string };

const typeStyles: Record<string, TypeStyle> = {
    exercise: { icon: PersonStanding, row: 'bg-orange-50 dark:bg-orange-950/30', text: 'text-orange-700 dark:text-orange-300', border: 'border-l-orange-400' },
    nutrition: { icon: Leaf, row: 'bg-emerald-50 dark:bg-emerald-950/30', text: 'text-emerald-700 dark:text-emerald-300', border: 'border-l-emerald-400' },
    sample_diet_plan: { icon: Utensils, row: 'bg-amber-50 dark:bg-amber-950/30', text: 'text-amber-700 dark:text-amber-300', border: 'border-l-amber-400' },
    supplement: { icon: Pill, row: 'bg-purple-50 dark:bg-purple-950/30', text: 'text-purple-700 dark:text-purple-300', border: 'border-l-purple-400' },
    medication: { icon: Syringe, row: 'bg-rose-50 dark:bg-rose-950/30', text: 'text-rose-700 dark:text-rose-300', border: 'border-l-rose-400' },
    therapy: { icon: Cross, row: 'bg-sky-50 dark:bg-sky-950/30', text: 'text-sky-700 dark:text-sky-300', border: 'border-l-sky-400' },
    sleep: { icon: Moon, row: 'bg-indigo-50 dark:bg-indigo-950/30', text: 'text-indigo-700 dark:text-indigo-300', border: 'border-l-indigo-400' },
};

const otherStyle: TypeStyle = { icon: Circle, row: 'bg-slate-50 dark:bg-slate-900/40', text: 'text-slate-700 dark:text-slate-300', border: 'border-l-slate-400' };

export function styleFor(type: string): TypeStyle {
    return typeStyles[type] ?? otherStyle;
}

// The order protocol items are grouped in: the categories offered when
// building a protocol, then older ones that are no longer offered.
const typeOrder = ['nutrition', 'sample_diet_plan', 'exercise', 'supplement', 'medication', 'therapy', 'sleep', 'other'];

/**
 * Items grouped by type, in the clinic's order. Items keep their own order
 * inside a group, and a type with no items is left out.
 */
export function groupByType<T extends { type: string; type_label: string }>(
    items: T[],
): { type: string; label: string; items: T[] }[] {
    const rank = (type: string): number => {
        const index = typeOrder.indexOf(type);

        return index === -1 ? typeOrder.length : index;
    };

    const groups = new Map<string, { type: string; label: string; items: T[] }>();

    for (const item of items) {
        const group = groups.get(item.type) ?? { type: item.type, label: item.type_label, items: [] };
        group.items.push(item);
        groups.set(item.type, group);
    }

    return [...groups.values()].sort((a, b) => rank(a.type) - rank(b.type));
}

/**
 * What each type of item asks for. Only the fields that make sense for the
 * type are shown: no dose on an exercise or diet plan, and a sample diet plan
 * is reference material, so it has no schedule.
 */
export type TypeFields = {
    name: { label: string; placeholder: string };
    // The dose field's label, or null when this type has no dose.
    dose: { label: string; placeholder: string } | null;
    // Whether the clinician sets how often. Without it, the item is not scheduled.
    frequency: boolean;
    instructions: { label: string; placeholder: string; rows: number };
};

const generic: TypeFields = {
    name: { label: 'Name', placeholder: 'e.g. Vitamin D3' },
    dose: { label: 'Dose or amount', placeholder: 'e.g. 2000 IU' },
    frequency: true,
    instructions: { label: 'Instructions for the patient', placeholder: 'e.g. Take with breakfast', rows: 4 },
};

export const typeFields: Record<string, TypeFields> = {
    nutrition: {
        name: { label: 'Focus', placeholder: 'e.g. High-protein vegetarian diet' },
        dose: null,
        frequency: true,
        instructions: { label: 'Guidance for the patient', placeholder: 'What to eat more of, what to cut back on, meal timing', rows: 5 },
    },
    sample_diet_plan: {
        name: { label: 'Plan name', placeholder: 'e.g. Sample vegetarian day' },
        dose: null,
        frequency: false,
        instructions: { label: 'The plan', placeholder: 'Breakfast, lunch, snacks and dinner, with portions and timing', rows: 9 },
    },
    exercise: {
        name: { label: 'Exercise', placeholder: 'e.g. Zone 2 cardio' },
        dose: null,
        frequency: true,
        instructions: { label: 'Instructions for the patient', placeholder: 'Duration, intensity, sets and reps, and anything to watch for', rows: 5 },
    },
    supplement: {
        name: { label: 'Supplement', placeholder: 'e.g. Vitamin D3' },
        dose: { label: 'Dose', placeholder: 'e.g. 2000 IU' },
        frequency: true,
        instructions: { label: 'Instructions for the patient', placeholder: 'e.g. Take with breakfast', rows: 4 },
    },
    medication: {
        name: { label: 'Medication', placeholder: 'e.g. Metformin' },
        dose: { label: 'Dose', placeholder: 'e.g. 500 mg' },
        frequency: true,
        instructions: { label: 'Instructions for the patient', placeholder: 'e.g. After dinner', rows: 4 },
    },
    therapy: {
        name: { label: 'Therapy', placeholder: '' },
        dose: { label: 'Duration or sessions', placeholder: 'e.g. 60 minutes, 10 sessions' },
        frequency: true,
        instructions: { label: 'Instructions for the patient', placeholder: 'Preparation, what to expect, aftercare', rows: 4 },
    },
};

export function fieldsFor(type: string): TypeFields {
    return typeFields[type] ?? generic;
}

export function emptyItemRow(): ProtocolItemRow {
    return {
        type: 'supplement',
        name: '',
        dosage: '',
        instructions: '',
        frequency: 'daily',
    };
}

/**
 * A Y-m-d calendar day, shown without shifting it through the browser's
 * timezone.
 */
export function formatDay(
    date: string,
    options: Intl.DateTimeFormatOptions = {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    },
): string {
    const [year, month, day] = date.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1, day)).toLocaleDateString(
        undefined,
        { ...options, timeZone: 'UTC' },
    );
}

export function formatDateTime(iso: string | null): string {
    return iso
        ? new Date(iso).toLocaleString(undefined, {
              dateStyle: 'medium',
              timeStyle: 'short',
          })
        : '—';
}

export const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-2 text-sm shadow-xs dark:bg-input/30';

export const textareaClass =
    'w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30';

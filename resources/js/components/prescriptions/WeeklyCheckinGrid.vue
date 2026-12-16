<script setup lang="ts">
import { Check } from '@lucide/vue';
import { computed } from 'vue';
import { groupByType, styleFor } from '@/lib/prescriptions';
import type { StaffPrescription } from '@/types';

// What the patient reported in their weekly check-ins: one row per type of
// item, one column per week, and the share of the protocol followed each week.
const props = defineProps<{ prescription: StaffPrescription }>();

const rows = computed(() =>
    groupByType(props.prescription.items.filter((item) => item.current && item.type !== 'sample_diet_plan')).map(({ type, label }) => ({ type, label })),
);

const weeks = computed(() => props.prescription.weekly.weeks);
const SCORE = { full: 100, partial: 50, none: 0 } as const;

// Fully followed counts 100%, partly 50%, not followed 0, averaged over the types.
function completion(week: (typeof weeks.value)[number]): number | null {
    if (!week.ratings || rows.value.length === 0) {
        return null;
    }

    const scores = rows.value.map((row) => SCORE[week.ratings?.[row.type] as keyof typeof SCORE]).filter((score) => score !== undefined);

    return scores.length === 0 ? null : Math.round(scores.reduce((sum, score) => sum + score, 0) / scores.length);
}

// Weeks whose last day has come, so a check-in was possible.
const due = computed(() => weeks.value.filter((week) => week.state !== 'upcoming' && week.state !== 'in_progress').length);
const average = computed(() => {
    const done = weeks.value.map(completion).filter((value): value is number => value !== null);

    return done.length === 0 ? null : Math.round(done.reduce((sum, value) => sum + value, 0) / done.length);
});

const cell: Record<string, string> = {
    full: 'bg-[#0f9d6b] text-white',
    partial: 'bg-[#f59e0b] text-white',
    none: 'bg-[#e11d48] text-white',
};

function cellClass(week: (typeof weeks.value)[number], type: string): string {
    const rating = week.ratings?.[type];

    if (rating) {
        return cell[rating];
    }

    return {
        ready: 'border border-[#f5c518] bg-white',
        in_progress: 'border border-dashed border-muted-foreground/50 bg-white',
        missed: 'border border-dashed border-muted-foreground/40 bg-muted/60',
        upcoming: 'bg-muted/50',
        checked_in: 'bg-muted/50',
    }[week.state];
}

const label = (rating: string | undefined): string => ({ full: 'Fully followed', partial: 'Partly followed', none: 'Not followed' })[rating ?? ''] ?? '';

const legend = [
    { text: 'Fully', cls: 'bg-[#0f9d6b]' },
    { text: 'Partly', cls: 'bg-[#f59e0b]' },
    { text: 'Not followed', cls: 'bg-[#e11d48]' },
    { text: 'Waiting', cls: 'border border-[#f5c518] bg-white' },
    { text: 'In progress', cls: 'border border-dashed border-muted-foreground/50 bg-white' },
    { text: 'Missed', cls: 'border border-dashed border-muted-foreground/40 bg-muted/60' },
];
</script>

<template>
    <section v-if="rows.length > 0" class="space-y-3 rounded-lg border p-4" aria-label="Weekly check-ins">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h3 class="text-sm font-semibold">Weekly check-ins</h3>
            <p class="text-xs text-muted-foreground">
                {{ prescription.weekly.checked_count }} of {{ due }} weeks checked in
                <template v-if="average !== null"> · average completion {{ average }}%</template>
            </p>
        </div>

        <div class="overflow-x-auto">
            <table class="text-xs">
                <thead>
                    <tr>
                        <th scope="col" class="pr-4 text-left font-normal text-muted-foreground">Week</th>
                        <th v-for="week in weeks" :key="week.number" scope="col" class="w-7 px-0.5 text-center font-normal text-muted-foreground" :class="week.number === prescription.weekly.current_week && 'font-semibold text-foreground'">
                            {{ week.number }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.type">
                        <th scope="row" class="pr-4 text-left font-normal whitespace-nowrap">
                            <span class="flex items-center gap-1.5">
                                <component :is="styleFor(row.type).icon" class="size-3.5" :class="styleFor(row.type).text" aria-hidden="true" />
                                {{ row.label }}
                            </span>
                        </th>
                        <td v-for="week in weeks" :key="week.number" class="px-0.5 py-[3px]">
                            <span
                                class="flex size-6 items-center justify-center rounded"
                                :class="cellClass(week, row.type)"
                                :title="`Week ${week.number}: ${label(week.ratings?.[row.type]) || week.state.replace('_', ' ')}`"
                            >
                                <Check v-if="week.ratings?.[row.type] === 'full'" class="size-3.5" aria-hidden="true" />
                                <span v-else-if="week.ratings?.[row.type]" class="text-[10px] font-bold" aria-hidden="true">{{ week.ratings[row.type] === 'partial' ? '~' : '×' }}</span>
                                <span v-if="week.ratings?.[row.type]" class="sr-only">{{ label(week.ratings[row.type]) }}</span>
                            </span>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row" class="pt-1.5 pr-4 text-left font-semibold">Completion</th>
                        <td v-for="week in weeks" :key="week.number" class="px-0.5 pt-1.5 text-center text-[10px] font-semibold tabular-nums">
                            {{ completion(week) !== null ? `${completion(week)}%` : '' }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <ul class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-muted-foreground">
            <li v-for="item in legend" :key="item.text" class="flex items-center gap-1.5"><span class="size-2.5 rounded-full" :class="item.cls" /> {{ item.text }}</li>
            <li>Completion: fully counts 100%, partly 50%, averaged over the types.</li>
        </ul>
    </section>
</template>

<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { formatDay, groupByType, styleFor } from '@/lib/prescriptions';
import type { PatientPrescription, ProtocolWeek, WeekState } from '@/types';

// A protocol laid out in weeks. Each week is checked in once, on its last
// day or in the 7 days after, by rating how well each type of item was followed.
const props = defineProps<{
    prescription: PatientPrescription;
    readOnly?: boolean;
    // Show the protocol by type already open.
    openByType?: boolean;
    // Props to refresh after saving; the whole page when left out.
    reloadOnly?: string[];
}>();

const selected = ref(props.prescription.default_week);
const week = computed<ProtocolWeek>(() => props.prescription.weeks.find((w) => w.number === selected.value) ?? props.prescription.weeks[0]);

// Sample diet plans are reference material, so there is nothing to rate.
const groups = computed(() => groupByType(props.prescription.items));
const rated = computed(() => groups.value.filter((group) => group.type !== 'sample_diet_plan'));

const choices = [
    { value: 'full', label: 'Fully followed', on: 'bg-[#0f9d6b] text-white border-[#0f9d6b]' },
    { value: 'partial', label: 'Partly followed', on: 'bg-[#e8a020] text-white border-[#e8a020]' },
    { value: 'none', label: 'Not followed', on: 'bg-[#e0483e] text-white border-[#e0483e]' },
] as const;

const draft = reactive<Record<string, string>>({});

watch(
    week,
    (current) => {
        for (const key of Object.keys(draft)) {
            delete draft[key];
        }

        Object.assign(draft, current.ratings ?? {});
    },
    { immediate: true },
);

const complete = computed(() => rated.value.length > 0 && rated.value.every((group) => draft[group.type]));
const saving = ref(false);
const error = ref<string | null>(null);

function submit(): void {
    if (props.readOnly || !week.value.open || !complete.value || saving.value) {
        return;
    }

    saving.value = true;
    error.value = null;

    router.put(
        `/my-protocols/${props.prescription.id}/weeks/${week.value.number}/checkin`,
        { ratings: { ...draft } },
        {
            preserveScroll: true,
            preserveState: true,
            only: props.reloadOnly,
            onError: (bag) => (error.value = Object.values(bag)[0] ?? 'Could not save.'),
            onFinish: () => (saving.value = false),
        },
    );
}

const box: Record<WeekState, string> = {
    checked_in: 'border-[#8a4a2b] bg-gradient-to-br from-[#d98862] to-[#8a4a2b] text-white',
    ready: 'border-[#d98862] bg-white text-[#8a4a2b]',
    in_progress: 'border-dashed border-[#d98862]/60 bg-white text-[#8a4a2b]',
    missed: 'border-dashed border-[#e0483e]/60 bg-white text-[#e0483e]',
    upcoming: 'border-transparent bg-muted text-muted-foreground',
};

const legend = [
    { state: 'checked_in', label: 'Checked in' },
    { state: 'ready', label: 'Ready for your check-in' },
    { state: 'in_progress', label: 'This week, in progress' },
    { state: 'missed', label: 'No check-in given' },
    { state: 'upcoming', label: 'Not started yet' },
] as const;

const short = { weekday: 'short', day: 'numeric', month: 'short' } as const;
const range = (w: ProtocolWeek): string => `${formatDay(w.start, short)} – ${formatDay(w.end, short)}`;
const sub = (item: { name: string; dosage: string | null; frequency_label: string; type: string }): string =>
    [item.name, item.dosage, item.type === 'sample_diet_plan' ? null : item.frequency_label].filter(Boolean).join(' · ');

const status = computed(() => {
    const w = week.value;

    return {
        checked_in: w.checked_in_on ? `Checked in · ${formatDay(w.checked_in_on, short)}` : 'Checked in',
        ready: 'Ready for your check-in',
        in_progress: 'This week, in progress',
        missed: 'No check-in given',
        upcoming: 'Not started yet',
    }[w.state];
});

const closedNote = computed(() => {
    const w = week.value;

    return {
        upcoming: `This week hasn't started yet. Its check-in opens on ${formatDay(w.end, short)}.`,
        missed: 'No check-in was given for this week, and it can no longer be filled in.',
    }[w.state as 'upcoming' | 'missed'];
});
</script>

<template>
    <section class="space-y-4 rounded-2xl border border-[#f2d3c1] bg-[#fdf8f4] p-4 dark:border-[#5a3a28] dark:bg-[#3a2418]/20">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h3 class="text-base font-semibold text-[#5c2f18] dark:text-[#f6c9ae]">{{ prescription.title }}</h3>
                <p class="text-xs text-muted-foreground">
                    Week {{ prescription.current_week }} of {{ prescription.total_weeks }} ·
                    {{ formatDay(prescription.starts_on, short) }}<template v-if="prescription.ends_on"> – {{ formatDay(prescription.ends_on, short) }}</template>
                </p>
            </div>
            <span class="rounded-full bg-[#fbeee6] px-2.5 py-1 text-xs text-[#8a4a2b]">
                {{ prescription.checked_count }} of {{ prescription.total_weeks }} weeks checked in
            </span>
        </div>

        <div class="flex flex-wrap gap-2" role="group" aria-label="Weeks of the protocol">
            <button
                v-for="w in prescription.weeks"
                :key="w.number"
                type="button"
                class="flex size-8 items-center justify-center rounded-md border text-xs font-medium transition focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                :class="[box[w.state], selected === w.number && 'ring-2 ring-[#8a4a2b] ring-offset-2']"
                :aria-pressed="selected === w.number"
                :aria-label="`Week ${w.number}, ${range(w)}`"
                @click="selected = w.number"
            >
                {{ w.number }}
            </button>
        </div>

        <ul class="flex flex-wrap gap-x-4 gap-y-1 text-[11px] text-muted-foreground">
            <li v-for="item in legend" :key="item.state" class="flex items-center gap-1.5">
                <span class="size-3 rounded-sm border" :class="box[item.state]" /> {{ item.label }}
            </li>
        </ul>

        <div class="space-y-3 rounded-xl border bg-white p-4 dark:bg-card">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h4 class="text-sm font-semibold">Week {{ week.number }} · {{ range(week) }}</h4>
                <span class="text-xs text-muted-foreground">{{ status }}</span>
            </div>

            <template v-if="week.state === 'checked_in' || week.state === 'ready' || week.state === 'in_progress'">
                <p v-if="week.state === 'in_progress'" class="rounded-md bg-[#fbeee6] px-3 py-2 text-sm text-[#8a4a2b]">
                    This week is still under way. You can rate each part from {{ formatDay(week.end, short) }}, the last day of the week.
                </p>
                <p v-else-if="week.open" class="text-sm text-muted-foreground">
                    Looking back over the whole week, how well did you follow each part of your protocol?
                </p>

                <div v-for="group in rated" :key="group.type" class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-[#faf6f2] px-3 py-3 dark:bg-muted/30">
                    <div class="min-w-0">
                        <p class="flex items-center gap-2 text-sm font-medium">
                            <span class="flex size-6 items-center justify-center rounded-full" :class="[styleFor(group.type).row, styleFor(group.type).text]">
                                <component :is="styleFor(group.type).icon" class="size-3.5" aria-hidden="true" />
                            </span>
                            {{ group.label }}
                        </p>
                        <p v-for="item in group.items" :key="item.id" class="text-xs text-muted-foreground">{{ sub(item) }}</p>
                    </div>
                    <div class="flex flex-wrap gap-1.5" role="radiogroup" :aria-label="`${group.label}, how well followed`">
                        <button
                            v-for="choice in choices"
                            :key="choice.value"
                            type="button"
                            role="radio"
                            :aria-checked="draft[group.type] === choice.value"
                            :disabled="readOnly || !week.open"
                            class="rounded-full border px-3 py-1 text-xs font-medium transition focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-default"
                            :class="draft[group.type] === choice.value ? choice.on : 'bg-white text-foreground hover:bg-muted disabled:opacity-60 dark:bg-card'"
                            @click="draft[group.type] = choice.value"
                        >
                            {{ choice.label }}
                        </button>
                    </div>
                </div>

                <p v-if="error" class="text-xs text-destructive">{{ error }}</p>
                <Button v-if="!readOnly && week.open" type="button" size="sm" class="bg-gradient-to-br from-[#d98862] to-[#8a4a2b] text-white" :disabled="!complete || saving" @click="submit">
                    {{ week.state === 'checked_in' ? 'Update check-in' : 'Submit check-in' }}
                </Button>
            </template>
            <p v-else class="text-sm text-muted-foreground">{{ closedNote }}</p>
        </div>

        <details :open="openByType" class="group">
            <summary class="flex cursor-pointer items-center gap-1.5 text-sm text-blue-700 select-none dark:text-blue-400">
                <span class="text-[10px] transition group-open:rotate-90">▶</span> Your protocol by type
            </summary>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <div v-for="group in groups" :key="group.type" class="rounded-lg border bg-white p-3 dark:bg-card">
                    <p class="flex items-center gap-1.5 text-[11px] font-semibold tracking-wide uppercase" :class="styleFor(group.type).text">
                        <component :is="styleFor(group.type).icon" class="size-3.5" aria-hidden="true" />
                        {{ group.label }}
                    </p>
                    <div v-for="item in group.items" :key="item.id" class="mt-1.5">
                        <p class="text-sm font-medium">
                            {{ item.name }}<span v-if="item.dosage" class="font-normal text-muted-foreground"> · {{ item.dosage }}</span>
                        </p>
                        <p class="text-xs whitespace-pre-line text-muted-foreground">
                            {{ [group.type === 'sample_diet_plan' ? null : item.frequency_label, item.instructions].filter(Boolean).join(' · ') }}
                        </p>
                    </div>
                </div>
            </div>
        </details>
    </section>
</template>

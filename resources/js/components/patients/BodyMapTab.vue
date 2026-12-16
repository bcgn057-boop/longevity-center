<script setup lang="ts">
import { Armchair, BatteryCharging, ChevronDown, Pause, Play, Flame, Footprints, Hand, Heart, HeartPulse, Info, Pencil, Ruler, Salad, Scale, ShieldAlert, Target, TrendingUp, Zap } from '@lucide/vue';
import { router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import type { Component } from 'vue';
import BodyFigure from '@/components/patients/BodyFigure.vue';
import MetricHistory from '@/components/patients/MetricHistory.vue';
import Sparkline from '@/components/patients/Sparkline.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import type { BodyMetric } from '@/types';

// The latest body measurements and strength tests as cards with their trend,
// and a body map to read them from. Values come from the assessments, so
// recording a new one (Assessments tab) updates every number and trend here.
const props = defineProps<{
    metrics: BodyMetric[];
    canEdit: boolean;
    // Measurements to leave off the cards and the figure.
    hidden?: string[];
    // Offer a button that shows the ideal range for each measurement on the figure.
    idealToggle?: boolean;
    // Let a clinician correct the ideal range of a measurement for this patient.
    editIdealFor?: number;
}>();

// Showing the ideal ranges, rather than the patient's own readings.
const showIdeal = ref(false);

// Which view of the figure: the measurements, or the four scores on their organs.
const view = ref<'body' | 'organs'>('body');
const viewOptions: { value: 'body' | 'organs'; label: string }[] = [
    { value: 'body', label: 'Body' },
    { value: 'organs', label: 'Organs' },
];

// The point the pointer is over, on the figure or on a card, lights up in the other.
const hoverKey = ref<string | null>(null);

// Replaying the map as it stood on an earlier day: every date anything was
// recorded, and the one being shown. The last is the latest, as it is now.
const dates = computed(() => [...new Set(props.metrics.flatMap((metric) => metric.series.map((point) => point.date)))].sort());
const step = ref<number | null>(null);
const stepIndex = computed(() => Math.min(step.value ?? dates.value.length - 1, dates.value.length - 1));
const replaying = computed(() => dates.value.length > 1 && stepIndex.value < dates.value.length - 1);
const asOf = computed(() => dates.value[stepIndex.value] ?? null);

// Each measurement as it was on that day: its last reading up to then, with the status it had. Those not yet recorded drop out.
const pastMetrics = computed<BodyMetric[]>(() => {
    if (!replaying.value || asOf.value === null) {
        return props.metrics;
    }

    const limit = asOf.value;

    return props.metrics.flatMap((metric) => {
        const upTo = metric.series.filter((point) => point.date <= limit);
        const last = upTo.at(-1);

        return last ? [{ ...metric, value: last.value, date: last.date, status: last.status, series: upTo }] : [];
    });
});

const playing = ref(false);
let timer: ReturnType<typeof setInterval> | null = null;

function stopPlaying(): void {
    playing.value = false;

    if (timer !== null) {
        clearInterval(timer);
        timer = null;
    }
}

function togglePlay(): void {
    if (playing.value) {
        stopPlaying();

        return;
    }

    // From the start, unless it is already part-way through.
    step.value = stepIndex.value >= dates.value.length - 1 ? 0 : stepIndex.value;
    playing.value = true;
    timer = setInterval(() => {
        if (stepIndex.value >= dates.value.length - 1) {
            stopPlaying();

            return;
        }

        step.value = stepIndex.value + 1;
    }, 1100);
}

function scrub(index: number): void {
    stopPlaying();
    step.value = index;
}

onBeforeUnmount(stopPlaying);

// The ideal ranges a clinician can correct, and the text being typed for each.
const editableKeys = ['bmi', 'weight_kg', 'waist_cm', 'systolic_bp', 'diastolic_bp', 'grip_left_kg', 'grip_right_kg', 'chair_stand_reps', 'walk_6min_m'];
const editable = computed(() => props.metrics.filter((metric) => editableKeys.includes(metric.key) && !props.hidden?.includes(metric.key)));
const drafts = reactive<Record<string, string>>({});
const saving = ref<string | null>(null);
const errors = reactive<Record<string, string>>({});

const draftOf = (metric: BodyMetric): string => drafts[metric.key] ?? metric.ideal ?? '';

function saveIdeal(metric: BodyMetric, value: string | null): void {
    if (props.editIdealFor === undefined) {
        return;
    }

    saving.value = metric.key;
    delete errors[metric.key];

    router.put(
        `/patients/${props.editIdealFor}/ideal-ranges/${metric.key}`,
        { range: value },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['bodyMap'],
            onSuccess: () => delete drafts[metric.key],
            onError: (bag) => (errors[metric.key] = bag.range ?? 'Could not save.'),
            onFinish: () => (saving.value = null),
        },
    );
}

defineEmits<{ edit: [] }>();

const BLUE = '#3b82f6';
const GREEN = '#10b981';
const PEACH = '#d98862';

const sections = [
    { group: 'Scores' as const, color: PEACH, tint: 'border-[#f2d3c1] bg-[#fbeee6]/70 dark:border-[#5a3a28] dark:bg-[#3a2418]/40', value: 'text-[#8a4a2b] dark:text-[#f2b594]', dot: 'bg-[#d98862]', ring: 'ring-[#d98862]', badge: 'bg-[#f9dccb] text-[#c2693f] dark:bg-[#d98862]/20 dark:text-[#f2b594]' },
    { group: 'Body measurements' as const, color: BLUE, tint: 'border-blue-200 bg-blue-50/60 dark:border-blue-900 dark:bg-blue-950/30', value: 'text-blue-800 dark:text-blue-200', dot: 'bg-blue-500', ring: 'ring-blue-500', badge: 'bg-blue-100 text-blue-600 dark:bg-blue-500/20 dark:text-blue-300' },
    { group: 'Strength and mobility' as const, color: GREEN, tint: 'border-emerald-200 bg-emerald-50/60 dark:border-emerald-900 dark:bg-emerald-950/30', value: 'text-emerald-800 dark:text-emerald-200', dot: 'bg-emerald-500', ring: 'ring-emerald-500', badge: 'bg-emerald-100 text-emerald-600 dark:bg-emerald-500/20 dark:text-emerald-300' },
];

const filters = ['All', 'Upper body', 'Lower body', 'Cardio'] as const;
const filter = ref<(typeof filters)[number]>('All');

const regions: Record<string, (typeof filters)[number][]> = {
    grip_left_kg: ['Upper body'],
    grip_right_kg: ['Upper body'],
    chair_stand_reps: ['Lower body'],
    walk_6min_m: ['Lower body', 'Cardio'],
};

// These are on the body figure; click one there to see its trend.
const onFigure = ['height_cm', 'weight_kg', 'waist_cm', 'bmi'];
const shownSections = sections.filter((section) => section.group !== 'Strength and mobility');

const cards = (group: string) =>
    props.metrics.filter(
        (metric) =>
            metric.group === group &&
            !props.hidden?.includes(metric.key) &&
            !onFigure.includes(metric.key) &&
            (group !== 'Strength and mobility' || filter.value === 'All' || regions[metric.key]?.includes(filter.value)),
    );

// Choosing a card (or a label on the figure) opens that reading's trend in a pop-up.
const selectedKey = ref<string | null>(null);
const open = ref(false);
const selected = computed(() => props.metrics.find((metric) => metric.key === selectedKey.value) ?? null);
const selectedColor = computed(() => sections.find((section) => section.group === selected.value?.group)?.color ?? BLUE);

const tones = {
    good: 'bg-accent-lime-soft text-accent-lime-ink',
    warn: 'bg-accent-yellow-soft text-accent-yellow-ink',
    bad: 'bg-accent-pink-soft text-accent-pink-ink',
};

function day(date: string): string {
    return new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
}

// How the latest reading compares with the one before it.
function movement(metric: BodyMetric): string {
    const [previous, latest] = metric.series.slice(-2).map((point) => point.value);

    if (latest === undefined || previous === undefined) {
        return 'First reading';
    }

    return latest > previous ? 'Rising' : latest < previous ? 'Falling' : 'Stable';
}

// The four health scores are read against fixed bands. The risk score is not:
// whether high or low is good is for the clinician to say.
const zones = ['metabolic_score', 'inflammatory_score', 'recovery_score', 'liver_gut_score'];

const subtitles: Record<string, string> = {
    metabolic_score: 'Metabolic health',
    inflammatory_score: 'Inflammation',
    recovery_score: 'Energy & recovery',
    liver_gut_score: 'Gut & metabolic health',
    risk_score: 'Risk and notes',
};

const subtitle = (metric: BodyMetric): string => subtitles[metric.key] ?? metric.group;

// "No change since 26 Nov 2026", or how far it has moved.
function sinceFirst(metric: BodyMetric): string {
    if (metric.series.length < 2) {
        return 'First reading';
    }

    const diff = Math.round((metric.value - metric.series[0].value) * 100) / 100;
    const since = day(metric.series[0].date);

    return diff === 0 ? `No change since ${since}` : `${diff > 0 ? '+' : ''}${diff} ${metric.group === 'Scores' ? 'points' : metric.unit} since ${since}`;
}

// An odd card out on the last row stretches across it, so no slot sits empty.
function isLoneLast(group: string, index: number): boolean {
    const total = cards(group).length;

    return total % 2 === 1 && index === total - 1;
}

// One icon per measurement, shown on its card.
const metricIcons: Record<string, Component> = {
    metabolic_score: Zap,
    inflammatory_score: Flame,
    recovery_score: BatteryCharging,
    liver_gut_score: Salad,
    risk_score: ShieldAlert,
    height_cm: Ruler,
    weight_kg: Scale,
    waist_cm: Ruler,
    systolic_bp: HeartPulse,
    diastolic_bp: Heart,
    grip_left_kg: Hand,
    grip_right_kg: Hand,
    chair_stand_reps: Armchair,
    walk_6min_m: Footprints,
};

function select(key: string): void {
    selectedKey.value = key;
    open.value = true;
}
</script>

<template>
    <section class="space-y-4">
        <template v-if="metrics.length === 0">
            <p class="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                No measurements yet. Record a functional assessment and they will appear here, with their trend.
            </p>
            <slot name="after-scores" />
        </template>

        <div v-else class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)]">
            <div class="space-y-5">
                <template v-for="section in shownSections" :key="section.group">
                <section class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="flex items-center gap-2 text-sm font-semibold tracking-wide uppercase">
                            <span class="size-2 rounded-full" :class="section.dot" />
                            {{ section.group === 'Scores' ? 'Biological Score' : section.group }}
                            <Info class="size-3.5 text-muted-foreground" aria-hidden="true" />
                        </h2>
                        <Button v-if="section.group === 'Body measurements' && canEdit" type="button" size="sm" variant="outline" @click="$emit('edit')">
                            <Pencil class="size-3.5" /> Edit
                        </Button>
                        <div v-if="section.group === 'Strength and mobility'" class="flex flex-wrap gap-1" role="group" aria-label="Body region">
                            <button
                                v-for="item in filters"
                                :key="item"
                                type="button"
                                class="rounded-md border px-2 py-0.5 text-xs transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :class="filter === item ? 'border-emerald-500 bg-emerald-500 text-white' : 'text-muted-foreground hover:bg-muted'"
                                :aria-pressed="filter === item"
                                @click="filter = item"
                            >
                                {{ item }}
                            </button>
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <button
                            v-for="(metric, index) in cards(section.group)"
                            :key="metric.key"
                            type="button"
                            class="group rounded-lg border p-3 text-left transition-shadow hover:shadow-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="[section.tint, (selectedKey === metric.key || hoverKey === metric.key) && 'ring-2 ring-offset-1', (selectedKey === metric.key || hoverKey === metric.key) && section.ring, isLoneLast(section.group, index) && 'sm:col-span-2']"
                            :aria-pressed="selectedKey === metric.key"
                            @pointerenter="hoverKey = metric.key"
                            @pointerleave="hoverKey = null"
                            @click="select(metric.key)"
                        >
                            <div class="flex items-center justify-between text-xs text-muted-foreground">
                                <span class="flex min-w-0 items-center gap-2">
                                    <span v-if="metricIcons[metric.key]" class="flex size-6 shrink-0 items-center justify-center rounded-full" :class="section.badge">
                                        <component :is="metricIcons[metric.key]" class="size-3.5" aria-hidden="true" />
                                    </span>
                                    <span class="truncate text-foreground/80">{{ metric.label }}</span>
                                </span>
                                <ChevronDown class="size-3.5 shrink-0" aria-hidden="true" />
                            </div>
                            <div class="mt-1 flex items-end justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="font-semibold tabular-nums" :class="section.value">
                                        <span class="text-2xl">{{ metric.value }}</span>
                                        <span class="ml-1 text-sm font-medium">{{ metric.unit }}</span>
                                    </div>
                                    <span
                                        class="mt-1 inline-block rounded-full px-2 py-0.5 text-[11px]"
                                        :class="metric.status ? tones[metric.status.tone] : 'bg-background/80 text-muted-foreground'"
                                    >
                                        {{ metric.status ? metric.status.text : movement(metric) }}
                                    </span>
                                </div>
                                <Sparkline :values="metric.series.map((point) => point.value)" :color="section.color" />
                            </div>
                            <div class="mt-2 flex items-center justify-between text-[11px] text-muted-foreground">
                                <span>Updated {{ day(metric.date) }}</span>
                                <span class="flex items-center gap-1 opacity-70 group-hover:opacity-100">
                                    <TrendingUp class="size-3" aria-hidden="true" /> View trend
                                </span>
                            </div>
                        </button>
                    </div>
                    <p v-if="cards(section.group).length === 0" class="text-sm text-muted-foreground">Nothing recorded here yet.</p>
                </section>
                <!-- Extra content shown between the scores and the body measurements. -->
                <slot v-if="section.group === 'Scores'" name="after-scores" />
                </template>
            </div>

            <section class="space-y-3 self-start rounded-lg border p-4 lg:sticky lg:top-4">
                <h2 class="text-center text-sm font-semibold tracking-wide uppercase">Interactive body map and metrics overview</h2>

                <div v-if="idealToggle" class="flex justify-center">
                    <Button type="button" size="sm" :variant="showIdeal ? 'default' : 'outline'" :aria-pressed="showIdeal" @click="showIdeal = !showIdeal">
                        <Target class="size-4" aria-hidden="true" />
                        {{ showIdeal ? 'Back to current values' : 'Ideal values' }}
                    </Button>
                </div>

                <div class="flex justify-center" role="group" aria-label="Which view of the body">
                    <div class="inline-flex rounded-md border p-0.5 text-xs">
                        <button
                            v-for="option in viewOptions"
                            :key="option.value"
                            type="button"
                            class="rounded px-3 py-1 font-medium transition focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="view === option.value ? 'bg-[#d98862] text-white' : 'text-muted-foreground hover:text-foreground'"
                            :aria-pressed="view === option.value"
                            @click="view = option.value"
                        >
                            {{ option.label }}
                        </button>
                    </div>
                </div>

                <div class="p-2">
                    <BodyFigure
                        :metrics="pastMetrics"
                        :selected="selectedKey"
                        :hidden="hidden"
                        :ideal="showIdeal"
                        :view="view"
                        :highlight="hoverKey"
                        @select="select"
                        @hover="hoverKey = $event"
                    />

                    <!-- Scrub back through every date something was recorded. -->
                    <div v-if="dates.length > 1" class="mx-2 mb-2 space-y-1 rounded-md border bg-muted/30 px-3 py-2">
                        <div class="flex items-center gap-3">
                            <Button type="button" size="icon" variant="outline" class="size-7 shrink-0" :aria-label="playing ? 'Pause the replay' : 'Replay the readings over time'" @click="togglePlay">
                                <Pause v-if="playing" class="size-3.5" aria-hidden="true" />
                                <Play v-else class="size-3.5" aria-hidden="true" />
                            </Button>
                            <input
                                type="range"
                                class="h-1.5 flex-1 cursor-pointer accent-[#d98862]"
                                min="0"
                                :max="dates.length - 1"
                                :value="stepIndex"
                                aria-label="Show the body map as it was on"
                                :aria-valuetext="asOf ? day(asOf) : ''"
                                @input="scrub(Number(($event.target as HTMLInputElement).value))"
                            />
                            <Button v-if="replaying" type="button" size="sm" variant="ghost" class="h-7 px-2 text-xs" @click="scrub(dates.length - 1)">Latest</Button>
                        </div>
                        <p class="text-center text-[11px] text-muted-foreground">
                            <template v-if="replaying && asOf">As it stood on {{ day(asOf) }}</template>
                            <template v-else>Latest · drag back to see how it changed ({{ dates.length }} dates)</template>
                        </p>
                    </div>
                    <div v-if="view === 'body'" class="flex justify-center gap-4 pb-1 text-xs text-muted-foreground">
                        <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-blue-500" /> Body measurements</span>
                        <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-emerald-500" /> Strength &amp; mobility</span>
                    </div>
                    <!-- The colour of each point and number says where the reading sits. -->
                    <div v-if="showIdeal && editIdealFor !== undefined" class="mx-2 mb-2 space-y-2 rounded-md border bg-muted/30 p-3">
                        <p class="text-xs font-medium">Correct the ideal range for this patient</p>
                        <p class="text-[11px] text-muted-foreground">Type a limit such as &lt;120 or ≥27, or a range such as 58–76. Clear the box and save to go back to the calculated range.</p>
                        <form
                            v-for="metric in editable"
                            :key="metric.key"
                            class="grid grid-cols-[1fr_7rem_auto] items-center gap-2 text-xs"
                            @submit.prevent="saveIdeal(metric, draftOf(metric).trim() || null)"
                        >
                            <label :for="`ideal-${metric.key}`" class="truncate">
                                {{ metric.label }}
                                <span v-if="metric.ideal_custom" class="ml-1 rounded-full bg-[#fbeee6] px-1.5 py-0.5 text-[10px] text-[#8a4a2b]">edited</span>
                            </label>
                            <Input :id="`ideal-${metric.key}`" :model-value="draftOf(metric)" class="h-8 text-xs" maxlength="40" @update:model-value="drafts[metric.key] = String($event)" />
                            <Button type="submit" size="sm" variant="outline" class="h-8" :disabled="saving === metric.key">Save</Button>
                            <p v-if="errors[metric.key]" class="col-span-3 text-[11px] text-destructive">{{ errors[metric.key] }}</p>
                        </form>
                    </div>
                    <p v-if="showIdeal" class="px-4 pb-1 text-center text-xs text-muted-foreground">
                        The range worth aiming for at each point, for this person's height, sex and age, with the current reading underneath.
                    </p>
                    <div v-else class="flex flex-wrap justify-center gap-x-4 gap-y-1 pb-1 text-xs text-muted-foreground">
                        <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-[#2fa37a]" /> Within range</span>
                        <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-[#e8a020]" /> Worth watching</span>
                        <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-[#e0483e]" /> Needs attention</span>
                    </div>
                </div>
            </section>
        </div>

        <Dialog v-model:open="open">
            <DialogContent v-if="selected" class="gap-5 sm:max-w-2xl">
                <DialogHeader class="gap-1 text-left">
                    <DialogTitle class="flex items-center gap-2 text-xl">
                        {{ selected.label }}
                        <Info class="size-4 text-muted-foreground" aria-hidden="true" />
                    </DialogTitle>
                    <DialogDescription>{{ subtitle(selected) }}</DialogDescription>
                </DialogHeader>

                <div>
                    <div class="flex items-baseline gap-1.5">
                        <span class="text-4xl font-semibold tabular-nums">{{ selected.value }}</span>
                        <span class="text-lg text-muted-foreground">{{ selected.group === 'Scores' ? '/100' : selected.unit }}</span>
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">• Updated {{ day(selected.date) }}</p>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <span
                        class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                        :class="selected.status ? tones[selected.status.tone] : 'bg-[#fbeee6] text-[#8a4a2b]'"
                    >
                        {{ selected.status ? selected.status.text : movement(selected) }}
                    </span>
                    <span>{{ sinceFirst(selected) }}</span>
                </div>

                <div v-if="zones.includes(selected.key)" class="space-y-1.5">
                    <div class="relative h-2.5 rounded-full bg-muted">
                        <div
                            class="absolute inset-y-0 left-0 rounded-full bg-gradient-to-r from-[#fbe0c8] to-[#f2b594]"
                            :style="{ width: `${Math.min(selected.value, 100)}%` }"
                        />
                        <span
                            class="absolute top-1/2 size-3.5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-[#d98862] bg-white"
                            :style="{ left: `${Math.min(selected.value, 100)}%` }"
                        />
                    </div>
                    <div class="relative h-8 text-[11px] text-muted-foreground">
                        <span class="absolute left-0">0</span>
                        <span class="absolute left-[35%] -translate-x-1/2">35</span>
                        <span class="absolute left-[70%] -translate-x-1/2">70</span>
                        <span class="absolute right-0">100</span>
                        <span class="absolute top-4 left-0">Needs attention</span>
                        <span class="absolute top-4 left-[52.5%] -translate-x-1/2">Fair / moderate</span>
                        <span class="absolute top-4 right-0">Optimal</span>
                    </div>
                </div>

                <div class="space-y-2 rounded-lg border bg-muted/30 p-3">
                    <h3 class="text-sm font-semibold">What is being done about this</h3>
                    <p v-if="selected.ideal" class="text-xs text-muted-foreground">
                        Aim for <span class="font-medium text-foreground">{{ selected.ideal }} {{ selected.group === 'Scores' ? '/100' : selected.unit }}</span>
                        <span v-if="selected.ideal_custom"> (set by the care team for this patient)</span>.
                    </p>
                    <ul v-if="selected.focus && selected.focus.length > 0" class="space-y-1.5">
                        <li v-for="group in selected.focus" :key="group.type" class="text-sm">
                            <span class="text-xs font-semibold tracking-wide text-muted-foreground uppercase">{{ group.label }}</span>
                            <span class="block">{{ group.items.join(', ') }}</span>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">
                        {{ canEdit ? 'No item in this patient\'s protocols bears on this yet. Add one under Protocols.' : 'Your care team has not linked a protocol item to this yet.' }}
                    </p>
                </div>

                <MetricHistory :key="selected.key" :metric="selected" :color="selectedColor" />
            </DialogContent>
        </Dialog>
    </section>
</template>

<script setup lang="ts">
import { ChevronDown, Info, Pencil, TrendingUp } from '@lucide/vue';
import { computed, ref } from 'vue';
import BodyFigure from '@/components/patients/BodyFigure.vue';
import MetricHistory from '@/components/patients/MetricHistory.vue';
import Sparkline from '@/components/patients/Sparkline.vue';
import { Button } from '@/components/ui/button';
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
}>();

defineEmits<{ edit: [] }>();

const BLUE = '#3b82f6';
const GREEN = '#10b981';
const PEACH = '#d98862';

const sections = [
    { group: 'Scores' as const, color: PEACH, tint: 'border-[#f2d3c1] bg-[#fbeee6]/70 dark:border-[#5a3a28] dark:bg-[#3a2418]/40', value: 'text-[#8a4a2b] dark:text-[#f2b594]', dot: 'bg-[#d98862]', ring: 'ring-[#d98862]' },
    { group: 'Body measurements' as const, color: BLUE, tint: 'border-blue-200 bg-blue-50/60 dark:border-blue-900 dark:bg-blue-950/30', value: 'text-blue-800 dark:text-blue-200', dot: 'bg-blue-500', ring: 'ring-blue-500' },
    { group: 'Strength and mobility' as const, color: GREEN, tint: 'border-emerald-200 bg-emerald-50/60 dark:border-emerald-900 dark:bg-emerald-950/30', value: 'text-emerald-800 dark:text-emerald-200', dot: 'bg-emerald-500', ring: 'ring-emerald-500' },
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

function select(key: string): void {
    selectedKey.value = key;
    open.value = true;
}
</script>

<template>
    <section class="space-y-4">
        <p v-if="metrics.length === 0" class="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
            No measurements yet. Record a functional assessment and they will appear here, with their trend.
        </p>

        <div v-else class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)]">
            <div class="space-y-5">
                <section v-for="section in shownSections" :key="section.group" class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="flex items-center gap-2 text-sm font-semibold tracking-wide uppercase">
                            <span class="size-2 rounded-full" :class="section.dot" />
                            {{ section.group }}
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
                            v-for="metric in cards(section.group)"
                            :key="metric.key"
                            type="button"
                            class="group rounded-lg border p-3 text-left transition-shadow hover:shadow-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="[section.tint, selectedKey === metric.key && 'ring-2 ring-offset-1', selectedKey === metric.key && section.ring]"
                            :aria-pressed="selectedKey === metric.key"
                            @click="select(metric.key)"
                        >
                            <div class="flex items-center justify-between text-xs text-muted-foreground">
                                <span class="truncate text-foreground/80">{{ metric.label }}</span>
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
            </div>

            <section class="space-y-3 self-start rounded-lg border p-4 lg:sticky lg:top-4">
                <h2 class="text-center text-sm font-semibold tracking-wide uppercase">Interactive body map and metrics overview</h2>

                <div class="p-2">
                    <BodyFigure :metrics="metrics" :selected="selectedKey" :hidden="hidden" @select="select" />
                    <div class="flex justify-center gap-4 pb-1 text-xs text-muted-foreground">
                        <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-blue-500" /> Body measurements</span>
                        <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-emerald-500" /> Strength &amp; mobility</span>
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

                <MetricHistory :key="selected.key" :metric="selected" :color="selectedColor" />
            </DialogContent>
        </Dialog>
    </section>
</template>

<script setup lang="ts">
import { ChevronDown, Info, Pencil, TrendingUp } from '@lucide/vue';
import { computed, ref } from 'vue';
import BodyFigure from '@/components/patients/BodyFigure.vue';
import MetricHistory from '@/components/patients/MetricHistory.vue';
import Sparkline from '@/components/patients/Sparkline.vue';
import { Button } from '@/components/ui/button';
import type { BodyMetric } from '@/types';

// The latest body measurements and strength tests as cards with their trend,
// and a body map to read them from. Values come from the assessments, so
// recording a new one (Assessments tab) updates every number and trend here.
const props = defineProps<{
    metrics: BodyMetric[];
    canEdit: boolean;
}>();

defineEmits<{ edit: [] }>();

const BLUE = '#3b82f6';
const GREEN = '#10b981';

const sections = [
    { group: 'Body measurements' as const, color: BLUE, tint: 'border-blue-200 bg-blue-50/60 dark:border-blue-900 dark:bg-blue-950/30', value: 'text-blue-800 dark:text-blue-200', dot: 'bg-blue-500' },
    { group: 'Strength and mobility' as const, color: GREEN, tint: 'border-emerald-200 bg-emerald-50/60 dark:border-emerald-900 dark:bg-emerald-950/30', value: 'text-emerald-800 dark:text-emerald-200', dot: 'bg-emerald-500' },
];

const filters = ['All', 'Upper body', 'Lower body', 'Cardio'] as const;
const filter = ref<(typeof filters)[number]>('All');

const regions: Record<string, (typeof filters)[number][]> = {
    grip_left_kg: ['Upper body'],
    grip_right_kg: ['Upper body'],
    chair_stand_reps: ['Lower body'],
    walk_6min_m: ['Lower body', 'Cardio'],
};

const cards = (group: string) =>
    props.metrics.filter(
        (metric) =>
            metric.group === group &&
            (group !== 'Strength and mobility' || filter.value === 'All' || regions[metric.key]?.includes(filter.value)),
    );

const selectedKey = ref<string | null>(props.metrics[0]?.key ?? null);
const selected = computed(() => props.metrics.find((metric) => metric.key === selectedKey.value) ?? null);
const selectedColor = computed(() => (selected.value?.group === 'Strength and mobility' ? GREEN : BLUE));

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

function change(metric: BodyMetric): string | null {
    if (metric.series.length < 2) {
        return null;
    }

    const first = metric.series[0].value;
    const diff = Math.round((metric.value - first) * 100) / 100;

    return `${diff > 0 ? '+' : ''}${diff} ${metric.unit} since ${day(metric.series[0].date)}`;
}

function select(key: string): void {
    selectedKey.value = key;
}
</script>

<template>
    <section class="space-y-4">
        <p v-if="metrics.length === 0" class="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
            No measurements yet. Record a functional assessment and they will appear here, with their trend.
        </p>

        <div v-else class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)]">
            <div class="space-y-5">
                <section v-for="section in sections" :key="section.group" class="space-y-3">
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
                            :class="[section.tint, selectedKey === metric.key && 'ring-2 ring-offset-1', selectedKey === metric.key && (section.group === 'Strength and mobility' ? 'ring-emerald-500' : 'ring-blue-500')]"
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

            <section class="space-y-3 rounded-lg border p-4">
                <h2 class="text-sm font-semibold tracking-wide uppercase">Interactive body map and metrics overview</h2>

                <div
                    v-if="selected"
                    class="grid gap-3 rounded-lg border bg-background p-3 shadow-soft sm:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)] sm:items-center"
                >
                    <div>
                        <div class="text-[11px] text-muted-foreground">Selected metric</div>
                        <div class="text-base font-semibold">{{ selected.label }}</div>
                        <div class="text-sm">
                            <span class="font-semibold tabular-nums">{{ selected.value }}</span> {{ selected.unit }}
                            <span class="text-xs text-muted-foreground">· {{ day(selected.date) }}</span>
                        </div>
                        <p v-if="change(selected)" class="mt-1 text-xs text-muted-foreground">{{ change(selected) }}</p>
                    </div>
                    <MetricHistory :key="selected.key" :metric="selected" :color="selectedColor" />
                </div>

                <div class="rounded-lg bg-[#f5f8fc] p-2 dark:bg-[#f5f8fc]">
                    <BodyFigure :metrics="metrics" :selected="selectedKey" @select="select" />
                    <div class="flex justify-center gap-4 pb-1 text-xs text-slate-600">
                        <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-blue-500" /> Body measurements</span>
                        <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-emerald-500" /> Strength &amp; mobility</span>
                    </div>
                </div>
            </section>
        </div>
    </section>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue';
import type { BodyMetric } from '@/types';

// The history of one measurement as a line, over a chosen period.
const props = defineProps<{ metric: BodyMetric; color: string }>();

const ranges = [
    { key: 'week', label: 'Week', days: 7 },
    { key: 'month', label: 'Month', days: 31 },
    { key: 'year', label: 'Year', days: 366 },
    { key: 'all', label: 'All', days: null },
] as const;

const range = ref<(typeof ranges)[number]['key']>('all');

const time = (date: string) => new Date(`${date}T00:00:00Z`).getTime();

const shown = computed(() => {
    const days = ranges.find((item) => item.key === range.value)?.days;
    const latest = time(props.metric.series.at(-1)!.date);

    return days === null || days === undefined
        ? props.metric.series
        : props.metric.series.filter((point) => latest - time(point.date) <= days * 86_400_000);
});

const W = 220;
const H = 96;
const PAD = { top: 8, right: 10, bottom: 8, left: 10 };

const plotted = computed(() => {
    const data = shown.value;
    const values = data.map((p) => p.value);
    const min = Math.min(...values);
    const max = Math.max(...values);
    const t0 = time(data[0].date);
    const t1 = time(data.at(-1)!.date);

    return data.map((point) => ({
        ...point,
        x: t1 === t0 ? W / 2 : PAD.left + ((time(point.date) - t0) / (t1 - t0)) * (W - PAD.left - PAD.right),
        y: max === min ? H / 2 : H - PAD.bottom - ((point.value - min) / (max - min)) * (H - PAD.top - PAD.bottom),
    }));
});

const line = computed(() => plotted.value.map((p) => `${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' '));

function day(date: string): string {
    return new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
}
</script>

<template>
    <div class="space-y-2">
        <svg :viewBox="`0 0 ${W} ${H}`" class="h-20 w-full" role="img" :aria-label="`${metric.label} history`">
            <line :x1="PAD.left" :x2="W - PAD.right" :y1="H - PAD.bottom" :y2="H - PAD.bottom" stroke="currentColor" class="text-border" stroke-width="1" />
            <polyline v-if="plotted.length > 1" :points="line" fill="none" :stroke="color" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
            <circle v-for="p in plotted" :key="p.date" :cx="p.x" :cy="p.y" r="3" :fill="color">
                <title>{{ day(p.date) }}: {{ p.value }} {{ metric.unit }}</title>
            </circle>
        </svg>
        <p v-if="shown.length < 2" class="text-xs text-muted-foreground">
            {{ metric.series.length < 2 ? 'Record this again at the next assessment to see a trend.' : 'Only one reading in this period.' }}
        </p>
        <div class="grid grid-cols-4 rounded-md border bg-muted/40 p-0.5 text-xs" role="group" aria-label="Period">
            <button
                v-for="item in ranges"
                :key="item.key"
                type="button"
                class="rounded px-2 py-1 transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                :class="range === item.key ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground'"
                :aria-pressed="range === item.key"
                @click="range = item.key"
            >
                {{ item.label }}
            </button>
        </div>
    </div>
</template>

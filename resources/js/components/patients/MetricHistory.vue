<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { BodyMetric } from '@/types';

// The history of one measurement as an area chart with a labelled axis, over a
// chosen period. Hover (or focus) a point to see its value, change and date.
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

const H = 230;
const PAD = { top: 38, right: 30, bottom: 48, left: 42 };
const STEP = 60; // room each reading needs for its value and date

// The chart widens with the number of readings; past a point it scrolls.
const W = computed(() => Math.max(480, PAD.left + PAD.right + (shown.value.length - 1) * STEP));
const base = H - PAD.bottom;

// Scores run 0–100; everything else fits its own readings.
const axis = computed(() => {
    if (props.metric.group === 'Scores') {
        return { lo: 0, hi: 100, ticks: [0, 25, 50, 75, 100] };
    }

    const values = shown.value.map((point) => point.value);
    const min = Math.min(...values);
    const max = Math.max(...values);
    const pad = (max - min) * 0.25 || Math.abs(max) * 0.1 || 1;
    const lo = Math.floor((min - pad) * 10) / 10;
    const hi = Math.ceil((max + pad) * 10) / 10;

    return { lo, hi, ticks: Array.from({ length: 5 }, (_, i) => lo + ((hi - lo) * i) / 4) };
});

const yFor = (value: number) =>
    PAD.top + (1 - (value - axis.value.lo) / (axis.value.hi - axis.value.lo)) * (base - PAD.top);

const tick = (value: number) => String(Math.round(value * 10) / 10);

const plotted = computed(() => {
    const data = shown.value;

    // Readings are spaced evenly, in date order, so every value and date has room.
    return data.map((point, index) => ({
        ...point,
        index,
        x: data.length === 1 ? W.value / 2 : PAD.left + (index / (data.length - 1)) * (W.value - PAD.left - PAD.right),
        y: yFor(point.value),
    }));
});

const line = computed(() => plotted.value.map((p) => `${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' '));
const area = computed(() => {
    const points = plotted.value;

    return points.length < 2
        ? ''
        : `M${points[0].x},${base} ${points.map((p) => `L${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' ')} L${points.at(-1)!.x},${base} Z`;
});

// Dots from the same day share one date, centred under them; tight
// neighbours alternate between two rows.
const dates = computed(() => {
    const groups: { date: string; xs: number[] }[] = [];

    for (const p of plotted.value) {
        const group = groups.at(-1);

        if (group && group.date === p.date) {
            group.xs.push(p.x);
        } else {
            groups.push({ date: p.date, xs: [p.x] });
        }
    }

    const centres = groups.map((g) => ({ date: g.date, x: g.xs.reduce((a, b) => a + b, 0) / g.xs.length }));
    const tight = centres.some((c, i) => i > 0 && c.x - centres[i - 1].x < 50);

    return centres.map((c, i) => ({ ...c, row: tight && i % 2 === 1 ? 1 : 0 }));
});

const multiYear = computed(() => new Set(shown.value.map((p) => p.date.slice(0, 4))).size > 1);
const short = (date: string) =>
    new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
        ...(multiYear.value ? { year: '2-digit' } : {}),
        timeZone: 'UTC',
    });

const day = (date: string) =>
    new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });

// The point whose details are showing; the latest until another is hovered.
const active = ref(0);
watch(shown, (data) => (active.value = data.length - 1), { immediate: true });

function movement(index: number): string {
    if (index === 0) {
        return 'First reading';
    }

    const diff = shown.value[index].value - shown.value[index - 1].value;

    return diff > 0 ? 'Rising' : diff < 0 ? 'Falling' : 'Stable';
}

const tip = computed(() => {
    const p = plotted.value[Math.min(active.value, plotted.value.length - 1)];
    const unit = props.metric.group === 'Scores' ? ' / 100' : ` ${props.metric.unit}`;
    const text = `${p.value}${unit} • ${movement(p.index)} • ${day(p.date)}`;
    const w = Math.ceil(text.length * 6.3 + 24);
    const above = p.y - 46 > 2;

    return {
        text,
        w,
        x: Math.min(Math.max(p.x - w / 2, 4), W.value - w - 4),
        y: above ? p.y - 46 : p.y + 14,
        index: p.index,
    };
});
</script>

<template>
    <div class="space-y-3">
        <div class="overflow-x-auto">
            <svg :viewBox="`0 0 ${W} ${H}`" class="w-full" :style="{ minWidth: `${W}px` }" role="img" :aria-label="`${metric.label} history`">
                <defs>
                    <linearGradient :id="`fill-${metric.key}`" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" :stop-color="color" stop-opacity="0.28" />
                        <stop offset="100%" :stop-color="color" stop-opacity="0.02" />
                    </linearGradient>
                </defs>

                <g v-for="t in axis.ticks" :key="t">
                    <line :x1="PAD.left" :x2="W - PAD.right" :y1="yFor(t)" :y2="yFor(t)" stroke="currentColor" class="text-border" stroke-width="1" />
                    <text :x="PAD.left - 10" :y="yFor(t) + 4" text-anchor="end" font-size="11" fill="currentColor" class="text-muted-foreground">{{ tick(t) }}</text>
                </g>

                <path v-if="area" :d="area" :fill="`url(#fill-${metric.key})`" />
                <polyline v-if="plotted.length > 1" :points="line" fill="none" :stroke="color" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />

                <g v-for="p in plotted" :key="`${p.date}-${p.index}`">
                    <text v-if="p.index !== tip.index" :x="p.x" :y="p.y - 12" text-anchor="middle" font-size="13" font-weight="700" fill="currentColor">{{ p.value }}</text>
                    <circle :cx="p.x" :cy="p.y" r="5" fill="white" :stroke="color" stroke-width="2.5" />
                    <circle :cx="p.x" :cy="p.y" r="2.5" :fill="color" />
                    <circle
                        :cx="p.x"
                        :cy="p.y"
                        r="14"
                        fill="transparent"
                        tabindex="0"
                        class="cursor-pointer outline-none"
                        :aria-label="`${day(p.date)}: ${p.value} ${metric.unit}`"
                        @pointerenter="active = p.index"
                        @focus="active = p.index"
                    />
                </g>

                <text v-for="d in dates" :key="`date-${d.date}-${d.x}`" :x="d.x" :y="base + 18 + d.row * 14" text-anchor="middle" font-size="11" fill="currentColor" class="text-muted-foreground">{{ short(d.date) }}</text>

                <g v-if="plotted.length" class="pointer-events-none">
                    <rect :x="tip.x" :y="tip.y" :width="tip.w" height="28" rx="8" fill="white" stroke="currentColor" class="text-border" />
                    <text :x="tip.x + tip.w / 2" :y="tip.y + 18" text-anchor="middle" font-size="11.5" fill="#1f2937">{{ tip.text }}</text>
                </g>
            </svg>
        </div>

        <p v-if="shown.length < 2" class="text-xs text-muted-foreground">
            {{ metric.series.length < 2 ? 'Record this again at the next assessment to see a trend.' : 'Only one reading in this period.' }}
        </p>

        <div class="grid grid-cols-4 rounded-md border bg-muted/40 p-0.5 text-sm" role="group" aria-label="Period">
            <button
                v-for="item in ranges"
                :key="item.key"
                type="button"
                class="rounded px-2 py-1.5 transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                :class="range === item.key ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground'"
                :aria-pressed="range === item.key"
                @click="range = item.key"
            >
                {{ item.label }}
            </button>
        </div>
    </div>
</template>

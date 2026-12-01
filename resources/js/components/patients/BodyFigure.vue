<script setup lang="ts">
import { computed } from 'vue';
import type { BodyMetric } from '@/types';

// A front view of the body (public/images/body-map.png) with the latest
// readings called out at the part of the body each comes from. Click a
// callout to select that measurement.
const props = defineProps<{
    metrics: BodyMetric[];
    selected: string | null;
    // Measurements to leave off the figure.
    hidden?: string[];
}>();

defineEmits<{ select: [key: string] }>();

const BLUE = '#4a86e0';
const GREEN = '#3bb89a';

// Everything is placed on the artwork's own pixel grid (864 wide), the image
// sitting at x=224. `dot` is the marked point on the body; `box` is the
// callout's [x, y, width] with a fixed height.
const BOX_H = 78;

const allCallouts = [
    { key: 'height_cm', label: 'Height', box: [215, 12, 100], dot: [432, 50], color: BLUE },
    { key: 'weight_kg', label: 'Weight', box: [162, 185, 96], dot: [326, 286], color: BLUE },
    { key: 'waist_cm', label: 'Waist circumference', box: [60, 352, 172], dot: [431, 360], color: BLUE },
    { key: 'grip_right_kg', label: 'Grip strength, right hand', box: [36, 455, 184], dot: [271, 473], color: BLUE },
    { key: 'chair_stand_reps', label: '30-second chair stand', box: [93, 585, 172], dot: [379, 550], color: GREEN },
    { key: 'bp', label: 'Blood pressure', box: [596, 183, 232], dot: [541, 286], color: BLUE },
    { key: 'bmi', label: 'Body mass index', box: [652, 330, 176], dot: [490, 428], color: BLUE, ownDot: true },
    { key: 'grip_left_kg', label: 'Grip strength, left hand', box: [652, 455, 176], dot: [592, 473], color: BLUE },
    { key: 'walk_6min_m', label: '6-minute walk distance', box: [617, 600, 196], dot: [485, 550], color: GREEN },
] as const;

// Each callout is at least as wide as its text, so nothing runs past the box.
const callouts = computed(() =>
    allCallouts
        .filter((item) => !props.hidden?.includes(item.key))
        .map((item) => {
            const { number, unit, note } = reading(item.key);
            const needed =
                Math.max(item.label.length * 8.6, number.length * 16 + unit.length * 10.5 + 8, note.length * 6.6) + 32;

            return { ...item, box: [item.box[0], item.box[1], Math.max(item.box[2], Math.ceil(needed))] as const };
        }),
);

const byKey = computed(() => Object.fromEntries(props.metrics.map((metric) => [metric.key, metric])));

function day(date: string): string {
    return new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
}

function reading(key: string): { number: string; unit: string; note: string } {
    if (key === 'bp') {
        const sys = byKey.value.systolic_bp;
        const dia = byKey.value.diastolic_bp;

        return sys && dia
            ? { number: `${sys.value}/${dia.value}`, unit: 'mmHg', note: day(sys.date) }
            : { number: '—', unit: '', note: 'Not recorded' };
    }

    const metric = byKey.value[key];

    return metric
        ? { number: String(metric.value), unit: metric.unit, note: day(metric.date) }
        : { number: '—', unit: '', note: 'Not recorded' };
}

// Selecting blood pressure shows the systolic reading's history.
const target = (key: string) => (key === 'bp' ? 'systolic_bp' : key);
const isSelected = (key: string) => props.selected === target(key);

// The leader runs from the callout's near edge to the dot, stopping at the ring.
function leader(item: { box: readonly number[]; dot: readonly number[] }): { x1: number; y1: number; x2: number; y2: number } {
    const [bx, by, bw] = item.box;
    const x1 = item.dot[0] < bx ? bx : bx + bw;
    const y1 = by + BOX_H / 2;
    const [dx, dy] = [item.dot[0] - x1, item.dot[1] - y1];
    const length = Math.hypot(dx, dy);
    const stop = 20;

    return { x1, y1, x2: item.dot[0] - (dx / length) * stop, y2: item.dot[1] - (dy / length) * stop };
}
</script>

<template>
    <svg viewBox="0 0 864 925" class="h-auto w-full" role="group" aria-label="Body map">
        <defs>
            <filter id="callout-shadow" x="-10%" y="-10%" width="120%" height="130%">
                <feDropShadow dx="0" dy="3" stdDeviation="5" flood-color="#5b7394" flood-opacity="0.18" />
            </filter>
        </defs>

        <image
            href="/images/body-map.png"
            x="224"
            y="0"
            width="424"
            height="925"
            style="
                mask-image: linear-gradient(to right, transparent, #000 10%, #000 90%, transparent),
                    linear-gradient(to bottom, transparent, #000 4%, #000 94%, transparent);
                mask-composite: intersect;
            "
        />

        <g v-for="item in callouts" :key="`line-${item.key}`">
            <line
                :x1="leader(item).x1"
                :y1="leader(item).y1"
                :x2="leader(item).x2"
                :y2="leader(item).y2"
                :stroke="item.color"
                stroke-width="2.2"
                stroke-dasharray="7 6"
                stroke-linecap="round"
                opacity="0.75"
            />
            <!-- Every point is drawn here; the cuff on the arm is part of the artwork and carries blood pressure's own. -->
            <template v-if="item.key !== 'bp'">
                <circle :cx="item.dot[0]" :cy="item.dot[1]" r="21" :fill="item.color" opacity="0.2" />
                <circle :cx="item.dot[0]" :cy="item.dot[1]" r="11" :fill="item.color" stroke="white" stroke-width="5" />
            </template>
            <circle
                v-if="isSelected(item.key)"
                :cx="item.dot[0]"
                :cy="item.dot[1]"
                r="24"
                fill="none"
                :stroke="item.color"
                stroke-width="3"
            />
        </g>

        <g
            v-for="item in callouts"
            :key="item.key"
            class="cursor-pointer outline-none"
            role="button"
            tabindex="0"
            :aria-label="`${item.label}: ${reading(item.key).number} ${reading(item.key).unit}`"
            :aria-pressed="isSelected(item.key)"
            @click="$emit('select', target(item.key))"
            @keydown.enter.prevent="$emit('select', target(item.key))"
            @keydown.space.prevent="$emit('select', target(item.key))"
        >
            <rect
                :x="item.box[0]"
                :y="item.box[1]"
                :width="item.box[2]"
                :height="BOX_H"
                rx="14"
                fill="white"
                filter="url(#callout-shadow)"
                :stroke="isSelected(item.key) ? item.color : '#d9e1ec'"
                :stroke-width="isSelected(item.key) ? 3 : 1.5"
            />
            <text :x="item.box[0] + 14" :y="item.box[1] + 25" font-size="16.5" fill="#44546a">{{ item.label }}</text>
            <text :x="item.box[0] + 14" :y="item.box[1] + 54" fill="#111c33">
                <tspan font-size="27" font-weight="700">{{ reading(item.key).number }}</tspan>
                <tspan v-if="reading(item.key).unit" font-size="19" font-weight="500" dx="5">{{ reading(item.key).unit }}</tspan>
            </text>
            <text :x="item.box[0] + 14" :y="item.box[1] + 71" font-size="13" fill="#7a8799">{{ reading(item.key).note }}</text>
        </g>
    </svg>
</template>

<script setup lang="ts">
import { computed } from 'vue';

// Twelve monthly counts, as bars or as a smooth area line.
const props = defineProps<{ values: number[]; kind: 'bar' | 'line'; label: string }>();

const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const W = 400;
const H = 150;
const left = 24;
const top = 8;
const bottom = 20;
const plotH = H - top - bottom;
const step = (W - left - 6) / 12;

const ceiling = computed(() => {
    const max = Math.max(...props.values, 1);

    return Math.max(4, Math.ceil(max / 2) * 2);
});
const ticks = computed(() => [0, 1, 2, 3, 4].map((i) => Math.round((ceiling.value / 4) * i)));
const y = (value: number) => top + plotH - (value / ceiling.value) * plotH;
const x = (index: number) => left + step * index + step / 2;

const points = computed(() => props.values.map((value, index) => `${x(index)},${y(value)}`));
const area = computed(() => `${x(0)},${y(0)} ${points.value.join(' ')} ${x(11)},${y(0)}`);
</script>

<template>
    <svg :viewBox="`0 0 ${W} ${H}`" class="h-auto w-full" role="img" :aria-label="label">
        <g v-for="tick in ticks" :key="tick">
            <line :x1="left" :x2="W" :y1="y(tick)" :y2="y(tick)" stroke="#f2d3c1" stroke-dasharray="3 3" stroke-width="1" />
            <text :x="left - 6" :y="y(tick) + 3" text-anchor="end" font-size="8" fill="#a8896f">{{ tick }}</text>
        </g>
        <template v-if="kind === 'bar'">
            <rect
                v-for="(value, index) in values"
                :key="index"
                :x="x(index) - step * 0.28"
                :y="y(value)"
                :width="step * 0.56"
                :height="Math.max(0, y(0) - y(value))"
                rx="2"
                fill="#d98862"
            />
        </template>
        <template v-else>
            <polygon :points="area" fill="#fbeee6" opacity="0.8" />
            <polyline :points="points.join(' ')" fill="none" stroke="#d98862" stroke-width="1.5" stroke-linejoin="round" />
            <circle v-for="(value, index) in values" :key="index" :cx="x(index)" :cy="y(value)" r="1.6" fill="#d98862" />
        </template>
        <text v-for="(month, index) in months" :key="month" :x="x(index)" :y="H - 6" text-anchor="middle" font-size="7.5" fill="#a8896f">{{ month }}</text>
    </svg>
</template>

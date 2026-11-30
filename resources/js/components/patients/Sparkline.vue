<script setup lang="ts">
import { computed } from 'vue';

// A small trend line with a dot on the latest value.
const props = defineProps<{ values: number[]; color: string }>();

const W = 120;
const H = 36;
const PAD = 4;

const points = computed(() => {
    const v = props.values;
    const min = Math.min(...v);
    const max = Math.max(...v);
    const span = max - min || 1;

    return v.map((value, i) => ({
        x: v.length === 1 ? W / 2 : PAD + (i / (v.length - 1)) * (W - PAD * 2),
        y: max === min ? H / 2 : H - PAD - ((value - min) / span) * (H - PAD * 2),
    }));
});

const line = computed(() => points.value.map((p) => `${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' '));
const last = computed(() => points.value.at(-1)!);
</script>

<template>
    <svg :viewBox="`0 0 ${W} ${H}`" class="h-9 w-28 shrink-0" aria-hidden="true">
        <polyline v-if="values.length > 1" :points="line" fill="none" :stroke="color" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
        <circle :cx="last.x" :cy="last.y" r="3.5" :fill="color" />
    </svg>
</template>

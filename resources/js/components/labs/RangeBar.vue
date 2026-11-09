<script setup lang="ts">
import { computed } from 'vue';

// Where a value sits against the lab's printed range. A visual aid only:
// the flag and the numbers next to it carry the same information.
const props = defineProps<{
    value: number | null;
    low: number | null;
    high: number | null;
    flag: 'low' | 'normal' | 'high' | null;
}>();

const scale = computed(() => {
    const { low, high, value } = props;

    if (value === null || (low === null && high === null)) {
        return null;
    }

    const a = low ?? value;
    const b = high ?? value;
    const span = Math.max(b - a, Math.abs(b) * 0.2, 1e-6);
    const min = Math.min(a - span * 0.6, value - span * 0.1);
    const max = Math.max(b + span * 0.6, value + span * 0.1);
    const pct = (n: number) => ((n - min) / (max - min)) * 100;

    return {
        zoneStart: low === null ? 0 : pct(low),
        zoneEnd: high === null ? 100 : pct(high),
        marker: Math.min(98, Math.max(2, pct(value))),
    };
});
</script>

<template>
    <div v-if="scale" class="space-y-1" aria-hidden="true">
        <div class="relative h-2.5 rounded-pill bg-white/70">
            <div
                class="absolute inset-y-0 rounded-pill bg-accent-lime-soft"
                :style="{
                    left: `${scale.zoneStart}%`,
                    width: `${scale.zoneEnd - scale.zoneStart}%`,
                }"
            />
            <div
                class="absolute top-1/2 size-4 -translate-x-1/2 -translate-y-1/2 rounded-pill border-2 border-white shadow-soft"
                :class="flag === 'normal' ? 'bg-accent-lime' : 'bg-amber-500'"
                :style="{ left: `${scale.marker}%` }"
            />
        </div>
        <div class="flex justify-between text-[11px] text-ink-muted tabular-nums">
            <span>{{ low ?? '' }}</span>
            <span>{{ high ?? '' }}</span>
        </div>
    </div>
</template>

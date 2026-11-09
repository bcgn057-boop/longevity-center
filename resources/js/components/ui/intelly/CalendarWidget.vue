<script setup lang="ts">
import { cn } from '@/lib/utils';
import { computed } from 'vue';
import type { HTMLAttributes } from 'vue';
import { toneDot } from './tones';
import type { Tone } from './tones';

const props = withDefaults(
    defineProps<{
        /** Full year, e.g. 2026 */
        year: number;
        /** 0-based month (0 = January) */
        month: number;
        /** Selected day as YYYY-MM-DD */
        selected?: string | null;
        /** Days with events, YYYY-MM-DD */
        markers?: Record<string, Tone>;
        class?: HTMLAttributes['class'];
    }>(),
    { selected: null, markers: () => ({}) },
);

const emit = defineEmits<{
    select: [date: string];
    prev: [];
    next: [];
}>();

const weekdays = ['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU'];

const pad = (n: number) => String(n).padStart(2, '0');

const title = computed(() =>
    new Date(props.year, props.month, 1).toLocaleDateString('en-US', {
        month: 'long',
        year: 'numeric',
    }),
);

const cells = computed(() => {
    const offset = (new Date(props.year, props.month, 1).getDay() + 6) % 7;
    const total = new Date(props.year, props.month + 1, 0).getDate();
    const out: ({ day: number; iso: string } | null)[] = Array(offset).fill(null);

    for (let day = 1; day <= total; day++) {
        out.push({ day, iso: `${props.year}-${pad(props.month + 1)}-${pad(day)}` });
    }

    return out;
});
</script>

<template>
    <section
        :class="
            cn('flex flex-col gap-4 rounded-card bg-surface p-card shadow-soft', $props.class)
        "
    >
        <header class="flex items-center justify-between">
            <button
                type="button"
                class="flex size-8 items-center justify-center rounded-pill text-ink-muted hover:bg-white"
                aria-label="Previous month"
                @click="emit('prev')"
            >
                ←
            </button>
            <h3 class="text-sm font-semibold">{{ title }}</h3>
            <button
                type="button"
                class="flex size-8 items-center justify-center rounded-pill text-ink-muted hover:bg-white"
                aria-label="Next month"
                @click="emit('next')"
            >
                →
            </button>
        </header>

        <div class="grid grid-cols-7 gap-y-1 text-center">
            <span
                v-for="d in weekdays"
                :key="d"
                class="pb-1 text-[11px] font-medium text-ink-muted"
                >{{ d }}</span
            >

            <template v-for="(cell, i) in cells" :key="i">
                <span v-if="!cell" />
                <button
                    v-else
                    type="button"
                    :class="
                        cn(
                            'relative mx-auto flex size-8 items-center justify-center rounded-pill text-sm text-ink-muted transition-colors hover:bg-white',
                            selected === cell.iso && 'bg-ink font-semibold text-white hover:bg-ink',
                        )
                    "
                    @click="emit('select', cell.iso)"
                >
                    {{ cell.day }}
                    <span
                        v-if="markers[cell.iso]"
                        :class="cn('absolute bottom-0.5 size-1 rounded-pill', toneDot[markers[cell.iso]])"
                    />
                </button>
            </template>
        </div>

        <slot />
    </section>
</template>

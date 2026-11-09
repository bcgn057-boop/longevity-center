<script setup lang="ts">
import { cn } from '@/lib/utils';
import type { HTMLAttributes } from 'vue';
import { toneDot, toneSurface } from './tones';
import type { Tone } from './tones';

export interface TimelineItem {
    id: string | number;
    /** Display time, e.g. "07:00" */
    time: string;
    title: string;
    subtitle?: string;
    tone?: Tone;
    /** Marks the "now" entry */
    current?: boolean;
}

withDefaults(
    defineProps<{
        title?: string;
        items: TimelineItem[];
        class?: HTMLAttributes['class'];
    }>(),
    { title: "Today's timeline" },
);
</script>

<template>
    <section
        :class="cn('flex flex-col gap-4 rounded-card bg-surface p-card shadow-soft', $props.class)"
    >
        <header class="flex items-baseline justify-between">
            <span class="text-xs font-medium text-ink-muted">Time</span>
            <h3 class="text-sm font-semibold">{{ title }}</h3>
        </header>

        <ol class="relative flex flex-col gap-4">
            <li
                v-for="item in items"
                :key="item.id"
                class="grid grid-cols-[3rem_1fr] items-start gap-3"
            >
                <span
                    :class="
                        cn(
                            'text-xs text-ink-muted',
                            item.current && 'w-fit rounded-pill bg-accent-pink px-2 py-0.5 font-semibold text-ink',
                        )
                    "
                    >{{ item.time }}</span
                >

                <slot name="item" :item="item">
                    <div
                        :class="
                            cn(
                                'flex items-center gap-3 rounded-card px-3 py-2',
                                toneSurface[item.tone ?? 'neutral'],
                            )
                        "
                    >
                        <span :class="cn('size-2 shrink-0 rounded-pill', toneDot[item.tone ?? 'neutral'])" />
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium">{{ item.title }}</p>
                            <p v-if="item.subtitle" class="truncate text-xs opacity-70">
                                {{ item.subtitle }}
                            </p>
                        </div>
                    </div>
                </slot>
            </li>
        </ol>
    </section>
</template>

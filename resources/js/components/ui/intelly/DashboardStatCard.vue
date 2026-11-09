<script setup lang="ts">
import { cn } from '@/lib/utils';
import type { HTMLAttributes } from 'vue';
import { toneSurface } from './tones';
import type { Tone } from './tones';

withDefaults(
    defineProps<{
        title: string;
        tone?: Tone;
        metric?: string | number;
        metricLabel?: string;
        class?: HTMLAttributes['class'];
    }>(),
    { tone: 'neutral' },
);
</script>

<template>
    <section
        :class="
            cn(
                'relative flex flex-col gap-3 overflow-hidden rounded-card p-card shadow-soft',
                toneSurface[tone],
                $props.class,
            )
        "
    >
        <!-- Decorative shape (cross, heart, star…) sitting behind content -->
        <div
            v-if="$slots.decoration"
            class="pointer-events-none absolute -top-2 -right-2 opacity-70"
            aria-hidden="true"
        >
            <slot name="decoration" />
        </div>

        <header class="relative flex items-start justify-between gap-2">
            <h3 class="text-lg font-semibold tracking-tight">{{ title }}</h3>
            <slot name="action" />
        </header>

        <div v-if="metric !== undefined" class="relative flex flex-col">
            <span class="text-3xl leading-none font-semibold">{{ metric }}</span>
            <span
                v-if="metricLabel"
                class="mt-1 text-[11px] font-medium tracking-wide uppercase opacity-70"
                >{{ metricLabel }}</span
            >
        </div>

        <!-- Icons, sparklines, bars, pills -->
        <div class="relative flex-1">
            <slot />
        </div>

        <footer v-if="$slots.footer" class="relative">
            <slot name="footer" />
        </footer>
    </section>
</template>

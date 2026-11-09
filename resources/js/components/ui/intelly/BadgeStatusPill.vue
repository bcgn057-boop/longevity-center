<script setup lang="ts">
import { cn } from '@/lib/utils';
import type { HTMLAttributes } from 'vue';
import { tonePill } from './tones';
import type { Tone } from './tones';

withDefaults(
    defineProps<{
        tone?: Tone;
        size?: 'sm' | 'md';
        class?: HTMLAttributes['class'];
    }>(),
    { tone: 'neutral', size: 'md' },
);
</script>

<template>
    <span
        :class="
            cn(
                'inline-flex items-center gap-1 rounded-pill font-medium whitespace-nowrap',
                size === 'sm' ? 'px-2 py-0.5 text-[11px]' : 'px-3 py-1 text-xs',
                tonePill[tone],
                $props.class,
            )
        "
    >
        <slot />
    </span>
</template>

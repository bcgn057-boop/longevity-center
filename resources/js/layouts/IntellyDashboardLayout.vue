<script setup lang="ts">
import { cn } from '@/lib/utils';
import type { HTMLAttributes } from 'vue';

defineProps<{
    class?: HTMLAttributes['class'];
}>();
</script>

<template>
    <div class="min-h-full rounded-card bg-white text-ink dark:bg-background">
        <div
            :class="
                cn(
                    'mx-auto flex w-full max-w-[1600px] flex-col gap-card-gap p-card md:p-8',
                    $props.class,
                )
            "
        >
            <header v-if="$slots.header" class="flex flex-col gap-1">
                <slot name="header" />
            </header>

            <div
                class="grid grid-cols-1 gap-card-gap xl:grid-cols-[minmax(0,1fr)_20rem]"
            >
                <main class="flex min-w-0 flex-col gap-card-gap">
                    <slot />
                </main>
                <aside
                    v-if="$slots.sidebar"
                    class="flex flex-col gap-card-gap"
                >
                    <slot name="sidebar" />
                </aside>
            </div>
        </div>
    </div>
</template>

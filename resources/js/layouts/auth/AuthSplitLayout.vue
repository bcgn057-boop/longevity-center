<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div class="grid min-h-dvh bg-background lg:grid-cols-2">
        <div class="relative hidden overflow-hidden bg-zinc-900 lg:block">
            <img
                src="/images/login-hero.jpg"
                alt=""
                class="absolute inset-0 size-full object-cover object-center"
            />
            <div
                class="absolute inset-0 bg-linear-to-t from-black/50 via-transparent to-black/20"
            />
        </div>

        <div class="flex items-center justify-center p-6 md:p-10">
            <div class="flex w-full max-w-sm flex-col gap-8">
                <div class="flex flex-col items-center gap-4">
                    <Link :href="home()">
                        <img
                            src="/images/be-the-one-logo.svg"
                            alt="Be The One"
                            class="size-28 rounded-card shadow-soft"
                        />
                    </Link>
                    <div class="space-y-2 text-center">
                        <h1
                            v-if="title"
                            class="text-xl font-medium tracking-tight"
                        >
                            {{ title }}
                        </h1>
                        <p
                            v-if="description"
                            class="text-sm text-muted-foreground"
                        >
                            {{ description }}
                        </p>
                    </div>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>

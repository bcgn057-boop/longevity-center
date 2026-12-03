<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import GoalList from '@/components/patients/GoalList.vue';
import type { Goal } from '@/types';

defineProps<{ linked: boolean; goals: Goal[] }>();
</script>

<template>
    <Head title="My goals" />

    <div class="flex h-full max-w-4xl flex-1 flex-col gap-6 p-4">
        <p v-if="!linked" class="rounded-lg border px-4 py-3 text-sm text-muted-foreground">
            Your account isn't linked to a patient record yet. Please contact the clinic.
        </p>
        <GoalList
            v-else
            readonly
            framed
            :goals="goals"
            intro="The goals you and your care team are working towards, with the dates and how far you have come. Your doctor keeps these up to date at your visits."
        />
    </div>
</template>
